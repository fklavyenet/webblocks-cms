<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockMedia;
use WebBlocks\Cms\Models\BlockTextTranslation;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Models\MediaFolder;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageSlot;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\Blocks\CoreBlockTypeCatalogSyncer;
use WebBlocks\Cms\Support\Catalog\CoreLayoutCatalogSyncer;
use WebBlocks\Cms\Support\SharedSlots\SharedSlotSourcePageManager;
use WebBlocks\Cms\Support\Sites\ExportImport\SiteExportDataBuilder;
use WebBlocks\Cms\Support\Sites\ExportImport\SiteExportManager;
use WebBlocks\Cms\Support\Sites\ExportImport\SiteImportManager;
use WebBlocks\Cms\Support\Sites\ExportImport\SiteImportOptions;
use WebBlocks\Cms\Support\Sites\ExportImport\SiteTransferPackage;
use WebBlocks\Cms\Support\Sites\ExportImport\TransferQuery;
use WebBlocks\Cms\Tests\CmsSqlTestUser;
use WebBlocks\Cms\Tests\TestCase;
use ZipArchive;

class StreamingSiteTransferTest extends TestCase
{
  private string $directory;

  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    if ($socket = getenv('CMS_IMPORT_MYSQL_SOCKET')) {
      $database = getenv('CMS_IMPORT_MYSQL_DATABASE');
      if (! is_string($database) || ! preg_match('/^cms_import_test_[a-z0-9_]+$/D', $database)) {
        throw new \RuntimeException('A dedicated cms_import_test_ database is required.');
      }
      $app['config']->set('database.default', 'mysql');
      $app['config']->set('database.connections.mysql', [
        'driver' => 'mysql', 'unix_socket' => $socket, 'database' => $database,
        'username' => 'root', 'password' => '', 'charset' => 'utf8mb4',
        'collation' => 'utf8mb4_unicode_ci', 'prefix' => '', 'strict' => true,
      ]);
    }
  }

  protected function defineDatabaseMigrations(): void
  {
    $mysql = $this->app['config']->get('database.default') === 'mysql';
    if ($mysql) {
      $this->app['db']->connection()->getSchemaBuilder()->dropAllTables();
    }
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
    if ($mysql) {
      array_shift($this->cachedTestMigratorProcessors);
      $this->beforeApplicationDestroyed(fn () => DB::disconnect());
    }
  }

  protected function setUp(): void
  {
    parent::setUp();
    if (! class_exists('App\\Models\\User')) {
      class_alias(CmsSqlTestUser::class, 'App\\Models\\User');
    }
    $this->directory = sys_get_temp_dir().'/cms-streaming-transfer-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($this->directory);
    $this->app->usePublicPath($this->directory.'/public');
    config(['filesystems.disks.site-transfers' => ['driver' => 'local', 'root' => $this->directory.'/archives']]);
    Storage::fake('public');
  }

  protected function tearDown(): void
  {
    File::deleteDirectory($this->directory);
    parent::tearDown();
  }

  public function test_oversized_compressed_json_is_rejected_before_any_site_is_created(): void
  {
    $path = $this->directory.'/oversized.zip';
    $archive = new ZipArchive;
    $archive->open($path, ZipArchive::CREATE);
    $archive->addFromString('manifest.json', json_encode(['product' => SiteTransferPackage::PRODUCT, 'package_type' => SiteTransferPackage::PACKAGE_TYPE, 'format_version' => 2]));
    foreach (SiteTransferPackage::ALL_DATA_FILES as $file) {
      $data = $file === 'data/site.json' ? ['name' => 'Must not be created', 'handle' => 'oversized'] : [];
      if ($file === 'data/blocks.json') {
        $data = [['id' => 1, 'content' => str_repeat('x', 9437184)]];
      }
      $archive->addFromString($file, json_encode($data));
    }
    $archive->close();
    $before = Site::count();
    try {
      app(SiteImportManager::class)->inspectUpload(new UploadedFile($path, 'oversized.zip', 'application/zip', null, true));
      $this->fail('An oversized record must be rejected before importing content.');
    } catch (\RuntimeException $error) {
      $this->assertStringContainsString('memory budget', $error->getMessage());
      $this->assertSame($before, Site::count());
    }
  }

  public function test_export_admission_rejects_a_large_database_row_before_model_hydration(): void
  {
    $site = Site::create(['name' => 'Synthetic', 'handle' => 'size-check']);
    $page = Page::create(['site_id' => $site->id, 'slug' => 'large']);
    DB::table('wbcms_blocks')->insert(['page_id' => $page->id, 'type' => 'plain_text', 'content' => str_repeat('x', 9437184)]);
    $hydrations = 0;
    DB::listen(function ($query) use (&$hydrations): void {
      if (preg_match('/select \* from ["`]?wbcms_blocks/i', $query->sql)) {
        $hydrations++;
      }
    });
    try {
      TransferQuery::rows(Block::query());
      $this->fail('Oversized source row accepted.');
    } catch (\RuntimeException $error) {
      $this->assertStringContainsString('memory budget', $error->getMessage());
      $this->assertSame(0, $hydrations);
      $this->assertSame(1, Block::count());
    }
  }

  public function test_streamed_package_matches_fields_and_round_trips_selected_pages_and_shared_slots(): void
  {
    app(CoreBlockTypeCatalogSyncer::class)->sync();
    app(CoreLayoutCatalogSyncer::class)->sync();
    $locale = Locale::firstOrCreate(['code' => 'en'], ['name' => 'English', 'is_default' => true, 'is_enabled' => true]);
    $site = Site::create(['name' => 'Synthetic transfer', 'handle' => 'source', 'brand_accent' => '#123456']);
    $site->locales()->sync([$locale->id => ['is_enabled' => true]]);
    $main = SlotType::firstOrCreate(['slug' => 'main'], ['name' => 'Main']);
    $pages = [];
    for ($i = 0; $i < 3; $i++) {
      $page = Page::create(['site_id' => $site->id, 'title' => 'Synthetic '.$i, 'slug' => 'synthetic-'.$i, 'status' => 'draft']);
      PageSlot::create(['page_id' => $page->id, 'slot_type_id' => $main->id]);
      $pages[] = $page;
    }
    for ($i = 0; $i < 40; $i++) {
      $block = Block::create(['page_id' => $pages[$i % 2]->id, 'slot_type_id' => $main->id, 'type' => 'rich-text', 'slot' => 'main', 'sort_order' => $i, 'content' => 'Synthetic '.$i]);
      BlockTextTranslation::create(['block_id' => $block->id, 'locale_id' => $locale->id, 'content' => 'Translated synthetic '.$i]);
    }
    Storage::disk('public')->put('media/synthetic.txt', 'synthetic bytes');
    $folder = MediaFolder::create(['name' => 'Synthetic parent', 'slug' => 'synthetic-parent']);
    $child = MediaFolder::create(['name' => 'Synthetic child', 'slug' => 'synthetic-child', 'parent_id' => $folder->id]);
    $media = Media::create(['folder_id' => $child->id, 'disk' => 'public', 'path' => 'media/synthetic.txt', 'filename' => 'synthetic.txt', 'kind' => 'other', 'visibility' => 'public']);
    BlockMedia::create(['block_id' => $block->id, 'media_id' => $media->id, 'role' => 'gallery', 'position' => 3]);
    $shared = SharedSlot::create(['site_id' => $site->id, 'name' => 'Shared header', 'handle' => 'header', 'slot_name' => 'header', 'is_active' => true]);
    $source = app(SharedSlotSourcePageManager::class)->ensureFor($shared);
    Block::create(['page_id' => $source->id, 'type' => 'rich-text', 'content' => 'Common synthetic header', 'slot' => 'header', 'slot_type_id' => $source->slots()->first()->slot_type_id]);
    foreach (array_slice($pages, 0, 2) as $page) {
      PageSlot::create(['page_id' => $page->id, 'slot_type_id' => $source->slots()->first()->slot_type_id, 'source_type' => PageSlot::SOURCE_TYPE_SHARED_SLOT, 'shared_slot_id' => $shared->id]);
    }
    File::ensureDirectoryExists(public_path('site/source/css'));
    file_put_contents(public_path('site/source/css/site.css'), "body{background:url('/site/source/img/background.png')}");
    $ids = [$pages[0]->id, $pages[1]->id];
    $expected = app(SiteExportDataBuilder::class)->build($site->fresh(), true, $ids);
    $export = app(SiteExportManager::class)->export($site->fresh(), true, pageIds: $ids);
    $archivePath = Storage::disk('site-transfers')->path($export->archive_path);
    $archive = new ZipArchive;
    $archive->open($archivePath);
    try {
      foreach (SiteTransferPackage::ALL_DATA_FILES as $path) {
        $key = pathinfo($path, PATHINFO_FILENAME);
        $this->assertSame($expected[$key] ?? [], json_decode($archive->getFromName($path), true, flags: JSON_THROW_ON_ERROR), $path);
      }
      $this->assertSame(2, $expected['counts']['media_folders']);
    $this->assertSame($expected['counts'], json_decode($archive->getFromName('manifest.json'), true)['counts_summary']);
    } finally {
      $archive->close();
    }
    $manager = app(SiteImportManager::class);
    $import = $manager->inspectUpload(new UploadedFile($archivePath, 'package.zip', 'application/zip', null, true));
    $import = $manager->import($import, new SiteImportOptions('Imported synthetic', 'imported', null));
    $this->assertTrue($import->isCompleted());
    $target = Site::findOrFail($import->target_site_id);
    $this->assertSame('#123456', $target->brand_accent);
    $this->assertSame(2, $target->pages()->where('page_type', '!=', Page::TYPE_SHARED_SLOT_SOURCE)->count());
    $this->assertSame(41, Block::whereIn('page_id', $target->pages()->select('id'))->count());
    $bindings = PageSlot::whereIn('page_id', $target->pages()->select('id'))->where('source_type', PageSlot::SOURCE_TYPE_SHARED_SLOT)->get();
    $this->assertCount(2, $bindings);
    $this->assertCount(1, $bindings->pluck('shared_slot_id')->unique());
    $this->assertNotSame($shared->id, $bindings->first()->shared_slot_id);
    $this->assertSame(1, DB::table('wbcms_shared_slots')->where('site_id', $target->id)->count());
    $this->assertSame("body{background:url('/site/imported/img/background.png')}", file_get_contents(public_path('site/imported/css/site.css')));
  }
}

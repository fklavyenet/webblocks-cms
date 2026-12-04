<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SiteImport;
use WebBlocks\Cms\Support\Blocks\CoreBlockTypeCatalogSyncer;
use WebBlocks\Cms\Support\Catalog\CoreLayoutCatalogSyncer;
use WebBlocks\Cms\Support\Pages\PageJsonImporter;
use WebBlocks\Cms\Support\Sites\ExportImport\ImportArchiveInspector;
use WebBlocks\Cms\Support\Sites\ExportImport\ImportDataMapper;
use WebBlocks\Cms\Support\Sites\ExportImport\ImportOrderValidator;
use WebBlocks\Cms\Support\Sites\ExportImport\SiteImportManager;
use WebBlocks\Cms\Support\Sites\ExportImport\SiteImportOptions;
use WebBlocks\Cms\Support\Sites\ExportImport\SiteTransferPackage;
use WebBlocks\Cms\Tests\CmsSqlTestUser;
use WebBlocks\Cms\Tests\TestCase;
use ZipArchive;

class ImportOrderValidationTest extends TestCase
{
  private string $directory;

  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    // Opt in only against a disposable, dedicated MySQL database.
    if ($socket = getenv('CMS_IMPORT_MYSQL_SOCKET')) {
      $database = getenv('CMS_IMPORT_MYSQL_DATABASE');
      if (! is_string($database) || ! preg_match('/^cms_import_test_[a-z0-9_]+$/D', $database)) {
        throw new RuntimeException('A dedicated cms_import_test_ database is required.');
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
      Schema::dropAllTables();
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
    $this->directory = sys_get_temp_dir().'/cms-import-order-'.bin2hex(random_bytes(6));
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

  public static function invalidOrders(): iterable
  {
    foreach (['page_slots' => 'sort_order', 'page_assets' => 'sort_order', 'blocks' => 'sort_order', 'site_variables' => 'sort_order', 'block_media' => 'position', 'navigation_items' => 'position'] as $entry => $field) {
      foreach ([-10, 4294967296, '18446744073709551616', 1.5, '1.5', true, [], 'invalid'] as $index => $value) {
        yield $entry.'-'.$index => [$entry, $field, $value];
      }
    }
  }

  #[Test]
  #[DataProvider('invalidOrders')]
  public function upload_rejects_bad_orders_at_the_end_before_any_content_is_written(string $entry, string $field, mixed $value): void
  {
    $payload = $this->payload();
    $payload[$entry][] = ['id' => 999, $field => $value];
    $before = $this->contentSnapshot();
    try {
      app(SiteImportManager::class)->inspectUpload($this->upload($this->archive($payload)));
      $this->fail('Invalid ordering was accepted.');
    } catch (RuntimeException $exception) {
      $this->assertStringContainsString('data/'.$entry.'.json['.(count($payload[$entry]) - 1).'].'.$field, $exception->getMessage());
      $this->assertStringContainsString('999', $exception->getMessage());
    }
    $this->assertSame($before, $this->contentSnapshot());
    $this->assertSame([], Storage::disk('public')->allFiles());
    $this->assertFileDoesNotExist(public_path('site/source/order.css'));
  }

  #[Test]
  public function legacy_alias_reports_the_actual_archive_entry(): void
  {
    $payload = $this->payload();
    $payload['block_assets'] = [['id' => 77, 'position' => -1]];
    unset($payload['block_media']);
    $this->expectException(RuntimeException::class);
    $this->expectExceptionMessage('data/block_assets.json[0].position');
    app(ImportArchiveInspector::class)->inspect($this->archive($payload));
  }

  #[Test]
  public function a_direct_mapper_call_also_preflights_the_whole_payload(): void
  {
    $payload = $this->payload();
    $payload['blocks'][250]['sort_order'] = -10;
    $archive = new ZipArchive;
    $archive->open($this->archive($payload));
    try {
      $import = SiteImport::create(['status' => SiteImport::STATUS_VALIDATED]);
      $before = $this->contentSnapshot();
      $result = app(ImportDataMapper::class)->step($import, $this->importOptions(), $archive, $payload);
      $this->assertTrue($result->isFailed());
      $this->assertStringContainsString('data/blocks.json[250].sort_order', $result->failureMessage);
      $this->assertSame($before, $this->contentSnapshot());
      $this->assertSame([], Storage::disk('public')->allFiles());
    } finally {
      $archive->close();
    }
  }

  #[Test]
  public function valid_defaults_and_unsigned_upper_bounds_import_successfully(): void
  {
    $payload = $this->payload();
    foreach (['page_slots' => 'sort_order', 'page_assets' => 'sort_order', 'blocks' => 'sort_order', 'site_variables' => 'sort_order', 'block_media' => 'position', 'navigation_items' => 'position'] as $entry => $field) {
      $payload[$entry][0][$field] = '4294967295';
    }
    // Native missing/null fields default to zero, including older packages.
    unset($payload['blocks'][1]['sort_order']);
    $payload['blocks'][2]['sort_order'] = null;
    $manager = app(SiteImportManager::class);
    $import = $manager->inspectUpload($this->upload($this->archive($payload)));
    $import = $manager->import($import, $this->importOptions());
    $this->assertTrue($import->isCompleted());
    foreach (['page_slots' => 'sort_order', 'page_assets' => 'sort_order', 'blocks' => 'sort_order', 'site_variables' => 'sort_order', 'block_media' => 'position', 'navigation_items' => 'position'] as $table => $field) {
      $this->assertSame(4294967295, (int) DB::table('wbcms_'.$table)->max($field), $table);
    }
    $this->assertSame(2, Block::where('sort_order', 0)->count());
    $this->assertSame('synthetic media', Storage::disk('public')->get('order.txt'));
    $this->assertFileExists(public_path('site/source/order.css'));
  }

  #[Test]
  public function corrupted_resume_preserves_committed_content_and_files_and_can_resume_after_repair(): void
  {
    $payload = $this->payload();
    $manager = app(SiteImportManager::class);
    $import = $manager->inspectUpload($this->upload($this->archive($payload)));
    $blockWrites = 0;
    DB::listen(function ($query) use (&$blockWrites): void {
      if (str_starts_with(strtolower($query->sql), 'insert into') && str_contains($query->sql, 'wbcms_blocks') && ++$blockWrites === 251) {
        throw new RuntimeException('Synthetic interruption after the first committed block chunk.');
      }
    });
    try {
      $manager->import($import, $this->importOptions());
      $this->fail('Expected a partial import.');
    } catch (RuntimeException) {
      $import->refresh();
      $this->assertTrue($import->isResumable());
      $this->assertSame('blocks', $import->resume_phase);
      $this->assertSame(250, $import->resume_offset);
    }
    $this->assertSame(250, Block::count());
    $before = $this->contentSnapshot();
    $state = $import->resume_state;
    $target = $import->target_site_id;
    $storedArchive = Storage::disk('site-transfers')->path($import->archive_path);
    $payload['blocks'][250]['sort_order'] = -10;
    $this->archive($payload, $storedArchive);
    try {
      $manager->step($import, $manager->resumeOptions($import));
      $this->fail('Corrupted resume was accepted.');
    } catch (RuntimeException $exception) {
      $this->assertStringContainsString('data/blocks.json[250].sort_order', $exception->getMessage());
    }
    $this->assertSame($before, $this->contentSnapshot());
    $this->assertSame($state, $import->fresh()->resume_state);
    $this->assertSame(250, $import->fresh()->resume_offset);
    $this->assertSame('synthetic media', Storage::disk('public')->get('order.txt'));
    $this->assertSame('/* synthetic */', file_get_contents(public_path('site/source/order.css')));
    $payload['blocks'][250]['sort_order'] = 250;
    $this->archive($payload, $storedArchive);
    $completed = $manager->import($import, $manager->resumeOptions($import));
    $this->assertTrue($completed->isCompleted());
    $this->assertSame($target, $completed->target_site_id);
    $this->assertSame(251, Block::count());
    $this->assertSame(1, DB::table('wbcms_media')->count());
  }

  #[Test]
  public function integer_strings_and_existing_missing_defaults_are_preserved(): void
  {
    app(ImportOrderValidator::class)->validateRows([[], ['sort_order' => null], ['sort_order' => 0], ['sort_order' => '0004294967295']], 'rows');
    $this->addToAssertionCount(1);
  }

  #[Test]
  public function single_page_json_preflights_every_ordering_list_without_writes(): void
  {
    $site = Site::create(['name' => 'Existing site', 'handle' => 'existing']);
    $before = $this->contentSnapshot();
    foreach (['slots', 'blocks', 'page_assets'] as $entry) {
      $path = $this->directory.'/page.json';
      file_put_contents($path, json_encode(['schema' => 'webblocks.cms.page.v1', $entry => [[], ['id' => 'last', 'sort_order' => -10]]]));
      try {
        app(PageJsonImporter::class)->import($site->id, new UploadedFile($path, 'page.json', 'application/json', null, true), new User);
        $this->fail('Invalid page ordering was accepted.');
      } catch (ValidationException $exception) {
        $message = $exception->errors()['json_file'][0];
        $this->assertStringContainsString($entry.'[1].sort_order', $message);
        $this->assertStringContainsString('last', $message);
      }
      $this->assertSame($before, $this->contentSnapshot());
    }
  }

  #[Test]
  public function single_page_json_keeps_index_defaults_and_valid_upper_bounds(): void
  {
    app(CoreLayoutCatalogSyncer::class)->sync();
    app(CoreBlockTypeCatalogSyncer::class)->sync();
    $site = Site::create(['name' => 'Existing site', 'handle' => 'existing']);
    $locale = Locale::firstOrCreate(['code' => 'en'], ['name' => 'English', 'is_default' => true, 'is_enabled' => true]);
    $site->locales()->sync([$locale->id => ['is_enabled' => true]]);
    $payload = [
      'schema' => 'webblocks.cms.page.v1',
      'translations' => ['en' => ['name' => 'Imported page', 'slug' => 'imported-page']],
      'slots' => [['slot' => 'main', 'sort_order' => 4294967295]],
      'blocks' => [
        ['id' => 'one', 'slot' => 'main', 'type' => 'rich-text', 'sort_order' => 4294967295],
        ['id' => 'two', 'slot' => 'main', 'type' => 'rich-text'],
        ['id' => 'three', 'slot' => 'main', 'type' => 'rich-text', 'sort_order' => null],
      ],
      'page_assets' => [['type' => 'css', 'path' => '/site/existing/example.css', 'sort_order' => 4294967295]],
    ];
    $path = $this->directory.'/page.json';
    file_put_contents($path, json_encode($payload));
    $page = app(PageJsonImporter::class)->import($site->id, new UploadedFile($path, 'page.json', 'application/json', null, true), new User);
    $this->assertSame([1, 2, 4294967295], $page->blocks()->orderBy('sort_order')->pluck('sort_order')->map(fn ($value) => (int) $value)->all());
    $this->assertSame(4294967295, (int) $page->slots()->whereHas('slotType', fn ($query) => $query->where('slug', 'main'))->value('sort_order'));
    $this->assertSame(4294967295, (int) $page->pageAssets()->value('sort_order'));
  }

  private function payload(): array
  {
    $payload = array_fill_keys(array_map(fn ($file) => pathinfo($file, PATHINFO_FILENAME), SiteTransferPackage::ALL_DATA_FILES), []);
    $payload['site'] = ['name' => 'Synthetic transfer', 'handle' => 'source'];
    $payload['locales'] = [['id' => 1, 'code' => 'en', 'name' => 'English', 'is_active' => true]];
    $payload['site_locales'] = [['locale_id' => 1, 'is_default' => true]];
    $payload['pages'] = [['id' => 1, 'title' => 'Synthetic page', 'slug' => 'synthetic']];
    $payload['page_slots'] = [['id' => 1, 'page_id' => 1, 'slot_type_slug' => 'main']];
    $payload['blocks'] = array_map(fn ($i) => ['id' => $i + 1, 'page_id' => 1, 'type' => 'rich-text', 'block_type_slug' => 'rich-text', 'slot' => 'main', 'sort_order' => $i], range(0, 250));
    $payload['media'] = [['id' => 1, 'path' => 'order.txt', 'disk' => 'public']];
    $payload['block_media'] = [['id' => 1, 'block_id' => 1, 'media_id' => 1]];
    $payload['page_assets'] = [['id' => 1, 'page_id' => 1, 'type' => 'css', 'path' => '/site/source/order.css']];
    $payload['site_variables'] = [['key' => 'synthetic_value', 'label' => 'Synthetic value', 'value' => 'example']];
    $payload['navigation_items'] = [['id' => 1, 'title' => 'Synthetic link', 'url' => '/synthetic']];

    return $payload;
  }

  private function archive(array $payload, ?string $path = null): string
  {
    $path ??= $this->directory.'/package.zip';
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('manifest.json', json_encode(['product' => SiteTransferPackage::PRODUCT, 'package_type' => SiteTransferPackage::PACKAGE_TYPE, 'format_version' => SiteTransferPackage::FORMAT_VERSION]));
    foreach ($payload as $key => $rows) {
      $zip->addFromString('data/'.$key.'.json', json_encode($rows));
    }
    $zip->addFromString('files/public/order.txt', 'synthetic media');
    $zip->addFromString('files/public/site/source/order.css', '/* synthetic */');
    $zip->close();

    return $path;
  }

  private function upload(string $path): UploadedFile
  {
    return new UploadedFile($path, 'package.zip', 'application/zip', null, true);
  }

  private function importOptions(): SiteImportOptions
  {
    return new SiteImportOptions('Synthetic transfer', 'import-test', null);
  }

  private function contentSnapshot(): array
  {
    $snapshot = [];
    $importDocuments = DB::table('wbcms_persistent_documents')->whereNotNull('site_import_id')->pluck('id');
    foreach (DB::connection()->getSchemaBuilder()->getTableListing() as $table) {
      $name = substr($table, (int) strrpos('.'.$table, '.'));
      if (str_starts_with($name, 'wbcms_site_import')) {
        continue;
      }
      $query = DB::table($table);
      if ($name === 'wbcms_persistent_documents') {
        $query->whereNull('site_import_id');
      } elseif (in_array($name, ['wbcms_persistent_nodes', 'wbcms_persistent_items', 'wbcms_persistent_metadata'], true)) {
        $query->whereNotIn('document_id', $importDocuments);
      }
      $rows = $query->get()->map(fn ($row) => json_encode($row))->all();
      sort($rows);
      $snapshot[$table] = $rows;
    }

    $files = [];
    foreach (Storage::disk('public')->allFiles() as $path) {
      $files['media/'.$path] = hash('sha256', Storage::disk('public')->get($path));
    }
    if (is_dir(public_path())) {
      foreach (File::allFiles(public_path()) as $file) {
        $files['public/'.$file->getRelativePathname()] = hash_file('sha256', $file->getPathname());
      }
    }
    ksort($files);
    $snapshot['@transferred_files'] = $files;

    return $snapshot;
  }
}

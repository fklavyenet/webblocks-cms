<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use WebBlocks\Cms\Actions\Installation\AdoptInstallationIdentity;
use WebBlocks\Cms\Actions\SystemBackups\CreateManagedBackup;
use WebBlocks\Cms\Actions\SystemBackups\StartAdminBackup;
use WebBlocks\Cms\Http\Controllers\Admin\SystemBackupController;
use WebBlocks\Cms\Http\Requests\Admin\RunSystemBackupRestoreRequest;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\CmsApiToken;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageRevision;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Models\SharedSlotRevision;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Models\SystemBackup;
use WebBlocks\Cms\Models\SystemBackupRestore;
use WebBlocks\Cms\Support\Installation\InstallationIdentityRepository;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenAuthenticator;
use WebBlocks\Cms\Support\Media\MediaTransformService;
use WebBlocks\Cms\Support\Pages\PageRevisionManager;
use WebBlocks\Cms\Support\SharedSlots\SharedSlotRevisionManager;
use WebBlocks\Cms\Support\System\AdminBackupLauncher;
use WebBlocks\Cms\Support\System\BackupArchiveValidation;
use WebBlocks\Cms\Support\System\BackupOperations;
use WebBlocks\Cms\Support\System\BackupRestoreArchiveExtractor;
use WebBlocks\Cms\Support\System\BackupRestoreArchiveInspector;
use WebBlocks\Cms\Support\System\BackupRetentionSchema;
use WebBlocks\Cms\Support\System\CountRetentionSettings;
use WebBlocks\Cms\Support\System\DatabaseRestoreRunner;
use WebBlocks\Cms\Support\System\MaintenanceCleanupState;
use WebBlocks\Cms\Support\System\SystemBackupArchiveResolver;
use WebBlocks\Cms\Support\System\SystemBackupManager;
use WebBlocks\Cms\Support\System\SystemBackupRestoreManager;
use WebBlocks\Cms\Support\System\SystemSettings;
use WebBlocks\Cms\Support\System\UploadedSystemBackupManager;
use WebBlocks\Cms\Tests\Support\MaintenanceTestUser;
use WebBlocks\Cms\Tests\TestCase;
use ZipArchive;

/** Real SQL export/import, ZIP extraction, file replacement and restore maintenance. */
class StorageBackupRestoreTest extends TestCase
{
  protected bool $cacheFreshDatabaseSchema = false;

  private string $root;

  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set('webblocks-cms.routes.admin', true);
    // Optional local integration profile: an isolated socket-only fixture server.
    $socket = getenv('WEBBLOCKS_STORAGE_TEST_SOCKET');
    if (is_string($socket) && $socket !== '') {
      $app['config']->set('database.default', 'mysql');
      $app['config']->set('database.connections.mysql', [
        'driver' => 'mysql', 'unix_socket' => $socket,
        'database' => getenv('WEBBLOCKS_STORAGE_TEST_DATABASE') ?: 'wbcms_storage_restore_test', 'username' => 'root', 'password' => '',
        'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '', 'strict' => true,
      ]);
    }
  }

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
    if (getenv('WEBBLOCKS_STORAGE_TEST_SOCKET')) {
      // The disposable native database is dropped by its integration launcher.
      // Do not replay unrelated historical down migrations after restore.
      array_shift($this->cachedTestMigratorProcessors);
      $this->beforeApplicationDestroyed(fn () => DB::disconnect());
    }
  }

  protected function setUp(): void
  {
    parent::setUp();
    $this->root = sys_get_temp_dir().'/wb-restore-'.bin2hex(random_bytes(8));
    $this->app->useStoragePath($this->root.'/storage');
    $this->app->usePublicPath($this->root.'/public');
    config()->set('filesystems.disks.public', ['driver' => 'local', 'root' => $this->root.'/uploads', 'url' => '/storage', 'throw' => true]);
    config()->set('filesystems.disks.backups', ['driver' => 'local', 'root' => $this->root.'/backups', 'throw' => true]);
    config()->set('filesystems.links', [$this->root.'/public/storage' => $this->root.'/uploads']);
    config()->set('media_transforms.variants', ['content' => ['width' => 64, 'height' => null, 'fit' => 'contain', 'quality' => 84]]);
    Storage::forgetDisk('public');
    Storage::forgetDisk('backups');
    File::ensureDirectoryExists(public_path('site/northstar'));
  }

  protected function tearDown(): void
  {
    $this->travelBack();
    app()->maintenanceMode()->deactivate();
    // Testbench rolls the entire fresh schema back in teardown. The isolated
    // native fixture drops cross-referenced tables rather than restoring data.
    if (getenv('WEBBLOCKS_STORAGE_TEST_SOCKET')) {
      Schema::disableForeignKeyConstraints();
    }
    File::deleteDirectory($this->root);
    parent::tearDown();
  }

  #[Test]
  public function a_full_backup_preserves_every_revision_translation_and_structural_row(): void
  {
    $site = Site::create(['name' => 'Revision archive', 'handle' => 'revision-archive', 'is_primary' => true]);
    $main = SlotType::create(['name' => 'Main', 'slug' => 'main', 'status' => 'published']);
    $header = SlotType::create(['name' => 'Header', 'slug' => 'header', 'status' => 'published']);
    $page = Page::create(['site_id' => $site->id, 'title' => 'Version one', 'status' => 'draft']);
    $type = BlockType::create(['name' => 'Text', 'slug' => 'text', 'status' => 'published']);
    $block = Block::create(['page_id' => $page->id, 'block_type_id' => $type->id, 'slot_type_id' => $main->id,
      'type' => 'text', 'content' => 'Current content', 'meta' => '{"nested":{"exact":null,"enabled":true,"items":[1,"1",false]}}']);
    foreach (['en', 'tr', 'de', 'fr', 'es', 'it'] as $code) {
      $locale = Locale::create(['code' => $code, 'name' => strtoupper($code), 'is_default' => $code === 'en', 'is_enabled' => true]);
      $site->locales()->syncWithoutDetaching([$locale->id => ['is_enabled' => true]]);
      $block->textTranslations()->create(['locale_id' => $locale->id, 'title' => $code.' title',
        'content' => str_repeat($code." immutable İ😀 \\ ' quoted\n", 200)]);
    }
    $manager = app(PageRevisionManager::class);
    $manager->capture($page, source: 'system', event: 'first');
    $page->update(['title' => 'Version two']);
    $manager->capture($page->fresh(), source: 'system', event: 'second');
    $shared = SharedSlot::create(['site_id' => $site->id, 'name' => 'Shared header', 'handle' => 'shared-header', 'slot_name' => 'header', 'slot_type_id' => $header->id, 'is_active' => true]);
    app(SharedSlotRevisionManager::class)->capture($shared, source: 'system');

    $snapshots = fn (string $model) => $model::query()->orderBy('id')->get()->map(fn ($row) => [$row->id, $row->snapshot_hash, $row->snapshot])->all();
    $expectedPages = $snapshots(PageRevision::class);
    $expectedShared = $snapshots(SharedSlotRevision::class);
    $counts = function (): array {
      $documents = DB::table('wbcms_persistent_documents')->where(fn ($query) => $query->whereNotNull('page_revision_id')->orWhereNotNull('shared_slot_revision_id'));
      $result = ['components' => DB::table('wbcms_revision_components')->count(), 'manifests' => DB::table('wbcms_revision_manifests')->count(), 'translation_records' => DB::table('wbcms_rev_text_translations')->count(), 'persistent_documents' => $documents->count(), 'revision_capture_events' => DB::table('wbcms_revision_capture_events')->count()];
      foreach (['persistent_nodes', 'snapshot_text_translations'] as $table) {
        $result[$table] = DB::table('wbcms_'.$table)->whereIn('document_id', (clone $documents)->select('id'))->count();
      }

      return $result;
    };
    $expectedCounts = $counts();
    $this->assertSame(0, $expectedCounts['snapshot_text_translations']);
    $this->assertSame(6, $expectedCounts['translation_records'], 'Unchanged locale content is shared between the two revisions.');
    $this->assertSame(3, $expectedCounts['manifests']);
    $backup = app(SystemBackupManager::class)->createManualBackup(label: 'All revisions');
    $this->assertTrue($backup->isSuccessful());

    // Simulate content and history loss only in this disposable database.
    PageRevision::query()->delete();
    SharedSlotRevision::query()->delete();
    $block->update(['content' => 'After backup']);
    app(SystemBackupRestoreManager::class)->restoreFromBackup($backup);

    $this->assertSame('Current content', $block->fresh()->content);
    $this->assertSame($expectedPages, $snapshots(PageRevision::class));
    $this->assertSame($expectedShared, $snapshots(SharedSlotRevision::class));
    $this->assertSame($expectedCounts, $counts(), 'All revision storage rows and capture events must remain complete.');
  }

  #[Test]
  public function a_changed_archive_checksum_is_rejected_before_backup_or_database_mutation(): void
  {
    $site = Site::create(['name' => 'Current content', 'handle' => 'checksum-preservation']);
    $backup = app(SystemBackupManager::class)->createManualBackup();
    $archive = Storage::disk('backups')->path($backup->archive_path);
    $zip = new ZipArchive;
    $this->assertTrue($zip->open($archive));
    $zip->setArchiveComment('Synthetic change to an otherwise valid ZIP');
    $zip->close();
    $before = SystemBackup::count();
    try {
      app(SystemBackupRestoreManager::class)->restoreFromBackup($backup);
      $this->fail('Changed archive was imported.');
    } catch (\RuntimeException) {
      $this->assertSame('Current content', $site->fresh()->name);
      $this->assertSame($before, SystemBackup::count());
      $this->assertFalse(app()->isDownForMaintenance());
    }
  }

  #[Test]
  public function a_partial_sql_failure_stays_in_maintenance_and_recovers_from_the_safety_archive(): void
  {
    $uuid = app(AdoptInstallationIdentity::class)->execute();
    $site = Site::create(['name' => 'Source backup content', 'handle' => 'partial-sql-recovery']);
    $backup = app(SystemBackupManager::class)->createManualBackup();
    $site->update(['name' => 'Destination before restore']);
    $this->mock(DatabaseRestoreRunner::class)->shouldReceive('restoreFrom')->once()
      ->andReturnUsing(function () use ($site): void {
        DB::table('wbcms_sites')->where('id', $site->id)->update(['name' => 'Partially imported']);
        throw new \RuntimeException('Synthetic partial SQL failure');
      });
    try {
      app(SystemBackupRestoreManager::class)->restoreFromBackup($backup);
      $this->fail('Partial import reported success.');
    } catch (\RuntimeException $exception) {
      $this->assertStringContainsString('Synthetic partial SQL failure', $exception->getMessage());
    }
    $this->assertTrue(app()->isDownForMaintenance());
    $this->assertFileExists(storage_path('framework/down'));
    $identity = app(InstallationIdentityRepository::class);
    $this->assertFalse($identity->mayReport());
    $this->assertFalse($identity->mayUseConnection('private-catalog'));
    $safety = SystemBackup::where('type', SystemBackup::TYPE_RESTORE_SAFETY)->latest('id')->firstOrFail();
    $this->assertFalse($safety->is_protected);
    $this->assertFileExists(Storage::disk('backups')->path($safety->archive_path));
    $this->app->forgetInstance(DatabaseRestoreRunner::class);
    $this->app->forgetInstance(SystemBackupRestoreManager::class);
    app(SystemBackupRestoreManager::class)->restoreReference($safety->archive_path);
    $this->assertSame('Destination before restore', $site->fresh()->name);
    $this->assertSame($uuid, $identity->id());
    // Recovery does not release maintenance mode entered by a failed prior process.
    $this->assertTrue(app()->isDownForMaintenance());
  }

  #[Test]
  public function bearer_backup_upload_and_download_use_the_same_real_validated_archive(): void
  {
    if (! class_exists('App\\Models\\User')) {
    class_alias(MaintenanceTestUser::class, 'App\\Models\\User');
    }
    $actor = $this->cmsActor((new User)->forceFill(['role' => 'super_admin', 'is_active' => true]), []);
    $token = CmsApiToken::create(['name' => 'Synthetic', 'token_hash' => hash('sha256', random_bytes(20)), 'token_preview' => 'test', 'token_type' => 'system', 'created_by_user_id' => $actor->id,
      'capabilities' => ['backups.read', 'backups.upload', 'backups.download', 'backups.restore']]);
    $token->setRelation('creator', $actor);
    $this->withoutMiddleware('install.required');
    $this->mock(CmsApiTokenAuthenticator::class)->shouldReceive('authenticate')->andReturn($token);
    $site = Site::create(['name' => 'Before recovery', 'handle' => 'recovery-api']);
    $page = Page::create(['site_id' => $site->id, 'status' => 'draft']);
    $type = BlockType::create(['name' => 'HTML', 'slug' => 'html', 'status' => 'published']);
    $html = Block::create(['page_id' => $page->id, 'block_type_id' => $type->id, 'type' => 'html', 'content' => '<p>Immutable recovery HTML</p>']);
    $backup = app(SystemBackupManager::class)->createManualBackup($actor->id, 'Synthetic archive');
    $path = Storage::disk('backups')->path($backup->archive_path);
    $file = new UploadedFile($path, 'synthetic.zip', 'application/zip', null, true);
    $upload = $this->post('/webadmin/api/system/backups/upload', ['archive' => $file], ['Accept' => 'application/json'])->assertCreated();
    $id = $upload->json('backup.id');
    $checksum = hash_file('sha256', $path);
    $body = $this->getJson('/webadmin/api/system/backups/'.$id)->assertOk()->assertJsonPath('checksum_sha256', $checksum)->getContent();
    $this->assertStringNotContainsString('archive_path', $body);
    $this->get('/webadmin/api/system/backups/'.$id.'/download')->assertOk()->assertDownload();
    $this->assertSame($checksum, hash_file('sha256', Storage::disk('backups')->path(SystemBackup::findOrFail($id)->archive_path)));
    $this->assertTrue(Route::has('internal-content-api.system.backups.restore'));
    $site->update(['name' => 'After backup']);
    $this->withHeader('X-WebBlocks-Confirm', '1')->postJson('/webadmin/api/system/backups/'.$id.'/restore', ['acknowledge_restore_risk' => true, 'expected_checksum' => str_repeat('0', 64)])->assertConflict();
    $this->assertSame('After backup', $site->fresh()->name);
    $this->mock(SystemBackupRestoreManager::class)->shouldReceive('restoreFromBackup')->once()->andThrow(new \RuntimeException('private SQL password=synthetic-secret'));
    Route::getRoutes()->getByName('internal-content-api.system.backups.restore')->flushController();
    $this->postJson('/webadmin/api/system/backups/'.$id.'/restore', ['acknowledge_restore_risk' => true, 'expected_checksum' => $checksum])
      ->assertConflict()->assertJsonPath('state', 'requires_attention')->assertJsonPath('effects_may_have_committed', true)->assertDontSee('synthetic-secret');
    $this->app->forgetInstance(SystemBackupRestoreManager::class);
    Route::getRoutes()->getByName('internal-content-api.system.backups.restore')->flushController();

    $this->postJson('/webadmin/api/system/backups/'.$id.'/restore', ['acknowledge_restore_risk' => true, 'expected_checksum' => $checksum])->assertOk()->assertJsonPath('restored', true);
    $this->assertSame('Before recovery', $site->fresh()->name);
    $this->assertSame('<p>Immutable recovery HTML</p>', $html->fresh()->content);
  }

  #[Test]
  public function lean_backup_restores_database_originals_and_site_files_then_rebuilds_the_same_variant_url(): void
  {
    if (! extension_loaded('gd')) {
      $this->markTestSkipped('GD is optional; this round trip additionally verifies image regeneration.');
    }
    $this->travelTo(now()->startOfSecond());
    $site = Site::create(['name' => 'Northstar Studio', 'handle' => 'northstar', 'is_primary' => true]);
    $image = imagecreatetruecolor(128, 80);
    imagefill($image, 0, 0, imagecolorallocate($image, 34, 120, 210));
    ob_start();
    imagepng($image);
    $original = ob_get_clean();
    imagedestroy($image);
    Storage::disk('public')->put('media/images/synthetic.png', $original);
    Storage::disk('public')->put('documents/synthetic.txt', 'Synthetic attachment');
    // Prefix lookalikes are ordinary uploads and must not be excluded.
    Storage::disk('public')->put('media/transforms-other/keep.txt', 'Keep this upload');
    File::put(public_path('site/northstar/site.css'), 'body { color: navy; }');
    $media = Media::create(['disk' => 'public', 'path' => 'media/images/synthetic.png', 'filename' => 'synthetic.png', 'original_name' => 'synthetic.png', 'kind' => 'image', 'extension' => 'png', 'mime_type' => 'image/png', 'size' => strlen($original), 'width' => 128, 'height' => 80, 'visibility' => 'public']);
    $variant = app(MediaTransformService::class)->result($media, 'content');
    $this->assertSame('generated', $variant->status);
    $variantFiles = Storage::disk('public')->allFiles('media/transforms');
    $this->assertCount(1, $variantFiles);
    $variantBytes = Storage::disk('public')->get($variantFiles[0]);
    Storage::disk('public')->put('media/transforms/obsolete/orphan.png', 'obsolete cache');

    $manager = app(SystemBackupManager::class);
    $backup = $manager->createManualBackup();
    $databaseStages = DB::connection()->getDriverName() === 'sqlite'
      ? ['SQLite SQL export']
      : ['MySQL dump', 'Raw SQL validation'];
    foreach ([...$databaseStages, 'File scan and ZIP entry registration', 'ZIP writing', 'Archive contents and SQL validation', 'Archive SHA-256', 'Final archive validation'] as $stage) {
      $this->assertMatchesRegularExpression('/^'.preg_quote($stage, '/').': [0-9]+ ms$/m', $backup->output);
    }
    $source = Storage::disk('backups')->path($backup->archive_path);
    $sourceHash = hash_file('sha256', $source);
    $zip = new ZipArchive;
    $this->assertTrue($zip->open($source));
    try {
      $this->assertFalse($zip->locateName('uploads/public/'.$variantFiles[0]));
      $this->assertFalse($zip->locateName('uploads/public/media/transforms/obsolete/orphan.png'));
      $this->assertSame($original, $zip->getFromName('uploads/public/'.$media->path));
      $this->assertSame('Keep this upload', $zip->getFromName('uploads/public/media/transforms-other/keep.txt'));
      $this->assertSame(['media/transforms/'], json_decode($zip->getFromName('manifest.json'), true)['excluded_upload_paths']);
    } finally {
      $zip->close();
    }
    $inspection = app(BackupRestoreArchiveInspector::class)->inspect($source);
    $this->assertTrue($inspection->includesDatabase);
    $this->assertTrue($inspection->includesUploads);
    $this->assertTrue($inspection->includesSitePublic);

    $site->update(['name' => 'Changed after backup']);
    Storage::disk('public')->put($media->path, 'changed');
    Storage::disk('public')->put('after-backup.txt', 'remove on restore');
    File::put(public_path('site/northstar/site.css'), 'changed');
    $result = app(SystemBackupRestoreManager::class)->restoreFromBackup($backup);
    $this->assertSame($sourceHash, hash_file('sha256', $source), 'Safety backup must not overwrite the source archive in the same second.');
    $this->assertNotSame($backup->archive_path, $result->safetyBackup->archive_path);
    $this->assertFileExists(Storage::disk('backups')->path($result->safetyBackup->archive_path));
    $this->assertSame('Northstar Studio', Site::findOrFail($site->id)->name);
    $this->assertSame($original, Storage::disk('public')->get($media->path));
    $this->assertSame('Synthetic attachment', Storage::disk('public')->get('documents/synthetic.txt'));
    Storage::disk('public')->assertMissing('after-backup.txt');
    $this->assertSame('body { color: navy; }', File::get(public_path('site/northstar/site.css')));
    $this->assertSame([], Storage::disk('public')->allFiles('media/transforms'));
    $regenerated = app(MediaTransformService::class)->result(Media::findOrFail($media->id), 'content');
    $this->assertSame('generated', $regenerated->status);
    $this->assertSame($variant->url, $regenerated->url);
    $this->assertSame($variantBytes, Storage::disk('public')->get($variantFiles[0]));
    $this->assertSame('reused', app(MediaTransformService::class)->result($media->fresh(), 'content')->status);
    $this->assertSame(SystemBackupRestore::STATUS_COMPLETED, $result->restoreRecord->status);
    $this->assertSame($backup->id, $result->restoreRecord->source_backup_id);
    $this->assertSame(SystemBackup::STATUS_COMPLETED, $backup->fresh()->status);
    $this->assertSame($backup->output, $backup->fresh()->output);
    $this->assertSame(['database', 'uploads', 'site_public'], $result->inspection->restoredParts());
    $this->assertSame([], File::directories(storage_path('app/temp/system-backup-restores')));
    $this->assertTrue(is_link(public_path('storage')));
    $this->assertDatabaseIntegrity();
    // The pre-restore safety archive must itself recover the replaced state.
    $safety = app(SystemBackupRestoreManager::class)->restoreReference($result->safetyBackup->archive_path);
    $this->assertSame('Changed after backup', Site::findOrFail($site->id)->name);
    $this->assertSame('changed', Storage::disk('public')->get($media->path));
    $this->assertSame('remove on restore', Storage::disk('public')->get('after-backup.txt'));
    $this->assertSame('changed', File::get(public_path('site/northstar/site.css')));
    $this->assertSame(SystemBackupRestore::STATUS_COMPLETED, $safety->restoreRecord->status);
    $this->assertDatabaseIntegrity();

  }

  #[Test]
  public function a_failed_final_inspection_keeps_the_timings_in_the_failed_backup_log(): void
  {
    $this->mock(BackupRestoreArchiveInspector::class)->shouldReceive('inspect')->once()
      ->andReturnUsing(function (string $archivePath): never {
        $backup = SystemBackup::query()->sole();
        $this->assertSame(SystemBackup::STATUS_RUNNING, $backup->status);
        $this->assertNull($backup->finished_at);
        $this->assertFileExists($archivePath);
        $this->assertFalse(app(SystemBackupManager::class)->archiveResolution($backup)->isAvailable());

        throw new \RuntimeException('Synthetic validation failure.');
      });
    Schema::dropIfExists(BackupArchiveValidation::TABLE);

    try {
      app(SystemBackupManager::class)->createPreUpdateBackup();
      $this->fail('The backup should fail when its final inspection fails.');
    } catch (\RuntimeException $exception) {
      $this->assertSame('Synthetic validation failure.', $exception->getMessage());
    }

    $backup = SystemBackup::query()->sole();
    $this->assertSame(SystemBackup::STATUS_FAILED, $backup->status);
    $this->assertMatchesRegularExpression('/^ZIP writing: [0-9]+ ms$/m', $backup->output);
    $this->assertMatchesRegularExpression('/^Archive contents and SQL validation: [0-9]+ ms$/m', $backup->output);
    $this->assertStringNotContainsString('Archive SHA-256:', $backup->output);
    $this->assertMatchesRegularExpression('/^Final archive validation: [0-9]+ ms$/m', $backup->output);
    $this->assertStringContainsString('Backup failed: Synthetic validation failure.', $backup->output);
    Storage::disk('backups')->assertMissing($backup->archive_path);
  }

  #[Test]
  public function preinspected_archives_record_only_hash_and_total_validation_timings(): void
  {
    $backup = app(SystemBackupManager::class)->createManualBackup();
    $path = Storage::disk('backups')->path($backup->archive_path);
    $this->mock(BackupRestoreArchiveInspector::class)->shouldNotReceive('inspect');
    $output = [];

    app(BackupArchiveValidation::class)->validate($backup, alreadyInspected: true, output: $output);

    $this->assertCount(2, $output);
    $this->assertMatchesRegularExpression('/^Archive SHA-256: [0-9]+ ms$/', $output[0]);
    $this->assertMatchesRegularExpression('/^Final archive validation: [0-9]+ ms$/', $output[1]);
    $record = app(BackupArchiveValidation::class)->records([$backup->id])->get($backup->id);
    $this->assertSame('valid', $record->status);
    $this->assertSame(hash_file('sha256', $path), $record->sha256);
  }

  #[Test]
  public function changed_archives_retain_substage_timings_and_invalid_provenance(): void
  {
    $backup = app(SystemBackupManager::class)->createManualBackup();
    $inspector = app(BackupRestoreArchiveInspector::class);
    $this->mock(BackupRestoreArchiveInspector::class)->shouldReceive('inspect')->once()
      ->andReturnUsing(function (string $path) use ($inspector) {
        $inspection = $inspector->inspect($path);
        file_put_contents($path, 'Synthetic concurrent change.', FILE_APPEND);

        return $inspection;
      });
    $output = [];

    try {
      app(BackupArchiveValidation::class)->validate($backup, output: $output);
      $this->fail('Concurrent archive changes must still fail validation.');
    } catch (\RuntimeException $exception) {
      $this->assertSame(__('webblocks-cms::admin-feedback.backup_archive.archive_changed'), $exception->getMessage());
    }

    $this->assertCount(3, $output);
    foreach (['Archive contents and SQL validation', 'Archive SHA-256', 'Final archive validation'] as $index => $stage) {
      $this->assertMatchesRegularExpression('/^'.preg_quote($stage, '/').': [0-9]+ ms$/', $output[$index]);
    }
    $record = app(BackupArchiveValidation::class)->records([$backup->id])->get($backup->id);
    $this->assertSame('invalid', $record->status);
    $this->assertNull($record->sha256);
  }

  #[Test]
  public function a_panel_backup_is_admitted_before_the_worker_and_progress_only_reads_the_record(): void
  {
    $actorId = DB::table('users')->insertGetId([
      'name' => 'Backup operator', 'email' => 'backup@example.test', 'password' => 'fixture',
    ]);
    $this->mock(AdminBackupLauncher::class)->shouldReceive('launch')->once()
      ->andReturnUsing(function (int $id, string $filename): void {
        $pending = SystemBackup::findOrFail($id);
        $this->assertEquals($filename, $pending->archive_filename);
        $this->assertTrue($pending->isRunning());
        $this->assertNull($pending->started_at);
        $this->assertFalse(app(BackupOperations::class)->isBusy());
        Storage::disk('backups')->assertMissing($filename);
      });

    $backup = app(StartAdminBackup::class)->execute(['is_protected' => true, 'retention_mode' => 'never'], $actorId);
    $controller = app(SystemBackupController::class);
    $this->assertSame('running', $controller->progress($backup)->getData()->state);
    $this->assertNull($backup->fresh()->started_at);
    $this->assertFalse($backup->is_protected);
    $this->assertSame($actorId, $backup->triggered_by_user_id);

    $this->artisan('system:backups:work', ['backup' => $backup->id, 'filename' => $backup->archive_filename])->assertSuccessful();
    $this->assertSame('completed', $controller->progress($backup->fresh())->getData()->state);
    $this->assertSame('valid', app(BackupArchiveValidation::class)->records([$backup->id])->first()->status);
    $this->artisan('system:backups:work', ['backup' => $backup->id, 'filename' => $backup->archive_filename])->assertFailed();
    $this->assertSame(1, SystemBackup::count());
  }

  #[Test]
  public function abandoned_backups_are_reconciled_under_the_lease_and_valid_legacy_records_are_kept(): void
  {
    $manager = app(SystemBackupManager::class);
    $valid = $manager->createManualBackup();
    $marker = 'Backup record marked as completed before database snapshot.';
    $valid->update(['output' => $marker, 'archive_size_bytes' => null]);
    $legacy = SystemBackup::create([
      'type' => SystemBackup::TYPE_MANUAL, 'status' => SystemBackup::STATUS_COMPLETED,
      'archive_disk' => 'backups', 'archive_path' => 'missing.zip', 'archive_filename' => 'missing.zip',
      'output' => $marker, 'finished_at' => now(),
    ]);
    $pending = SystemBackup::create(['type' => SystemBackup::TYPE_MANUAL, 'status' => SystemBackup::STATUS_RUNNING]);
    $this->travel(2)->minutes();

    app(BackupOperations::class)->run(function () use ($manager, $pending): void {
      $manager->markStaleBackupsAsFailed();
      $this->assertTrue($pending->fresh()->isRunning());
    });
    $this->assertSame('interrupted', app(SystemBackupController::class)->progress($pending)->getData()->state);
    $this->assertTrue($pending->fresh()->isRunning());
    $manager->markStaleBackupsAsFailed();
    $this->assertTrue($valid->fresh()->isSuccessful());
    $this->assertTrue($legacy->fresh()->isFailed());
    $this->assertTrue($pending->fresh()->isFailed());
  }

  #[Test]
  public function legacy_archives_with_cached_variants_still_restore_without_new_manifest_metadata(): void
  {
    Storage::disk('public')->put('media/images/old.jpg', 'legacy original');
    $backup = app(SystemBackupManager::class)->createManualBackup();
    $archivePath = Storage::disk('backups')->path($backup->archive_path);
    $zip = new ZipArchive;
    $zip->open($archivePath);
    $manifest = json_decode($zip->getFromName('manifest.json'), true);
    unset($manifest['excluded_upload_paths'], $manifest['product'], $manifest['package_type'], $manifest['format_version'], $manifest['feature_version']);
    $zip->addFromString('manifest.json', json_encode($manifest));
    $zip->addFromString('uploads/public/media/transforms/1/old/content.jpg', 'legacy cached variant');
    $zip->close();
    // A genuinely old artifact has no checksum recorded by the current validator.
    DB::table(BackupArchiveValidation::TABLE)->where('backup_id', $backup->id)->delete();
    Storage::disk('public')->delete('media/images/old.jpg');
    $result = app(SystemBackupRestoreManager::class)->restoreFromBackup($backup);
    $this->assertSame('legacy original', Storage::disk('public')->get('media/images/old.jpg'));
    $this->assertSame('legacy cached variant', Storage::disk('public')->get('media/transforms/1/old/content.jpg'));
    $this->assertSame(SystemBackupRestore::STATUS_COMPLETED, $result->restoreRecord->status);
  }

  #[Test]
  public function canonical_disk_root_handling_still_rejects_traversal_and_external_symlinks(): void
  {
    $backup = app(SystemBackupManager::class)->createManualBackup();
    $resolver = app(SystemBackupArchiveResolver::class);
    $this->assertTrue($resolver->resolvePath($backup->archive_path)->isAvailable());
    $this->assertTrue($resolver->resolvePath(Storage::disk('backups')->path($backup->archive_path))->isAvailable());
    File::put($this->root.'/outside.zip', 'outside');
    symlink($this->root.'/outside.zip', $this->root.'/backups/escape.zip');
    $this->assertTrue($resolver->resolvePath('escape.zip')->isUnsafe());
    $this->assertTrue($resolver->resolvePath('../outside.zip')->isUnsafe());
    $this->assertTrue($resolver->resolvePath($this->root.'/outside.zip')->isUnsafe());
  }

  #[Test]
  public function a_snapshot_before_retention_columns_restores_and_repairs_the_additive_schema(): void
  {
    $site = Site::create(['name' => 'Before retention', 'handle' => 'northstar', 'is_primary' => true]);
    Storage::disk('public')->put('documents/synthetic.txt', 'Legacy content');
    foreach (['is_protected', 'retention_mode', 'expires_at'] as $column) {
      Schema::table('wbcms_system_backups', fn ($table) => $table->dropColumn($column));
    }
    Schema::dropIfExists(MaintenanceCleanupState::TABLE);
    $backup = app(SystemBackupManager::class)->createManualBackup();
    BackupRetentionSchema::migrate();
    MaintenanceCleanupState::migrate();
    $site->update(['name' => 'After retention']);
    Storage::disk('public')->put('documents/synthetic.txt', 'Changed content');
    $result = app(SystemBackupRestoreManager::class)->restoreFromBackup($backup);
    $this->assertSame('Before retention', Site::findOrFail($site->id)->name);
    $this->assertSame('Legacy content', Storage::disk('public')->get('documents/synthetic.txt'));
    $this->assertTrue(BackupRetentionSchema::ready());
    $this->assertTrue(app(MaintenanceCleanupState::class)->ready());
    $this->assertSame(SystemBackupRestore::STATUS_COMPLETED, $result->restoreRecord->status);
    $this->assertDatabaseIntegrity();
    app(SystemBackupRestoreManager::class)->restoreReference($result->safetyBackup->archive_path);
    $this->assertSame('After retention', Site::findOrFail($site->id)->name);
    $this->assertSame('Changed content', Storage::disk('public')->get('documents/synthetic.txt'));
    $this->assertTrue(BackupRetentionSchema::ready());
    $this->assertDatabaseIntegrity();
  }

  #[Test]
  public function legacy_creation_fields_cannot_restore_permanent_retention_exemptions(): void
  {
    $backup = app(CreateManagedBackup::class)->execute(['is_protected' => true, 'retention_mode' => 'never']);
    $this->assertFalse($backup->is_protected);
    $backup->update(['is_protected' => false, 'retention_mode' => 'policy']);
    app(SystemBackupRestoreManager::class)->restoreFromBackup($backup);
    $restored = $backup->fresh();
    $this->assertFalse($restored->is_protected);
    $this->assertSame('policy', $restored->retention_mode);
    $this->assertDatabaseIntegrity();
  }

  #[Test]
  public function every_successful_backup_type_prunes_the_same_count_after_completion(): void
  {
    $settings = app(SystemSettings::class);
    $settings->save([CountRetentionSettings::BACKUPS => 2]);
    $manager = app(SystemBackupManager::class);
    $previous = [];
    foreach (['createManualBackup', 'createPreUpdateBackup', 'createContentApplyRestorePoint', 'createRestoreSafetyBackup'] as $method) {
      $backup = $manager->$method();
      $previous[] = $backup;
      $this->assertTrue($backup->fresh()->isSuccessful());
      $this->assertSame(min(2, count($previous)), SystemBackup::where('status', 'completed')->count());
      foreach (array_slice($previous, 0, -2) as $old) {
        $this->assertNull($old->fresh());
        Storage::disk('backups')->assertMissing($old->archive_path);
      }
    }
    $source = Storage::disk('backups')->path($backup->archive_path);
    $uploaded = app(UploadedSystemBackupManager::class)->import(new UploadedFile($source, 'synthetic.zip', test: true));
    $this->assertSame('uploaded', $uploaded->type);
    $this->assertSame(2, SystemBackup::where('status', 'completed')->count());
    $this->assertNotNull($backup->fresh());
    $this->assertDatabaseIntegrity();
  }

  #[Test]
  public function failed_new_backup_never_prunes_existing_healthy_archives(): void
  {
    $manager = app(SystemBackupManager::class);
    $old = [$manager->createManualBackup(), $manager->createManualBackup()];
    app(SystemSettings::class)->save([CountRetentionSettings::BACKUPS => 1]);
    $this->mock(BackupRestoreArchiveInspector::class)->shouldReceive('inspect')->once()->andThrow(new \RuntimeException('Synthetic inspection failure'));
    try {
      $manager->createManualBackup();
      $this->fail('Invalid archive reported success.');
    } catch (\RuntimeException) {
      $this->assertSame(2, SystemBackup::where('status', 'completed')->count());
      foreach ($old as $backup) {
        $this->assertNotNull($backup->fresh());
        Storage::disk('backups')->assertExists($backup->archive_path);
      }
    }
  }

  #[Test]
  public function n_one_restore_reads_its_source_before_retiring_it_and_keeps_the_safety_archive(): void
  {
    app(SystemSettings::class)->save([CountRetentionSettings::BACKUPS => 1]);
    $site = Site::create(['name' => 'Original', 'handle' => 'n-one']);
    $source = app(SystemBackupManager::class)->createManualBackup();
    $site->update(['name' => 'Changed']);
    $result = app(SystemBackupRestoreManager::class)->restoreFromBackup($source);
    $this->assertSame('Original', $site->fresh()->name);
    $this->assertSame(SystemBackupRestore::STATUS_COMPLETED, $result->restoreRecord->status);
    $this->assertNull($source->fresh());
    Storage::disk('backups')->assertMissing($source->archive_path);
    $safety = SystemBackup::sole();
    $this->assertSame($result->safetyBackup->archive_path, $safety->archive_path);
    app(BackupRestoreArchiveInspector::class)->inspect(Storage::disk('backups')->path($safety->archive_path));
    $this->assertDatabaseIntegrity();
  }

  #[Test]
  public function cleanup_failure_keeps_the_new_backup_successful_and_records_retryable_health(): void
  {
    $old = app(SystemBackupManager::class)->createManualBackup();
    app(SystemSettings::class)->save([CountRetentionSettings::BACKUPS => 1]);
    Event::listen('eloquent.deleting: '.SystemBackup::class, fn () => throw new \RuntimeException('Synthetic delete failure'));
    try {
      $new = app(SystemBackupManager::class)->createManualBackup();
      $this->assertTrue($new->fresh()->isSuccessful());
      Storage::disk('backups')->assertExists($new->archive_path);
      $this->assertSame(1, app(MaintenanceCleanupState::class)->overview()['categories']['backups']['failure_count']);
    } finally {
      Event::forget('eloquent.deleting: '.SystemBackup::class);
    }
    $next = app(SystemBackupManager::class)->createManualBackup();
    $this->assertSame([$next->id], SystemBackup::pluck('id')->all());
    $this->assertSame(0, app(MaintenanceCleanupState::class)->overview()['categories']['backups']['failure_count']);
  }

  #[Test]
  public function a_reserved_older_row_finishing_last_survives_timestamp_ties_at_n_one(): void
  {
    $this->travelTo(now()->startOfSecond());
    app(SystemSettings::class)->save([CountRetentionSettings::BACKUPS => 1]);
    $actor = DB::table('users')->insertGetId(['name' => 'Synthetic', 'email' => 'reserved@example.test', 'password' => 'unused']);
    $manager = app(SystemBackupManager::class);
    $reserved = $manager->reserveManualBackup([], $actor);
    $first = $manager->createManualBackup();
    $this->assertTrue($manager->runReservedManualBackup($reserved->id, $reserved->archive_filename));
    $this->assertSame([$reserved->id], SystemBackup::pluck('id')->all());
    $this->assertTrue($reserved->fresh()->isSuccessful());
    $this->assertNull($first->fresh());
    Storage::disk('backups')->assertExists($reserved->archive_path);
    Storage::disk('backups')->assertMissing($first->archive_path);
  }

  #[Test]
  public function failed_n_one_panel_restore_redirects_to_the_list_when_its_source_was_retired(): void
  {
    app(SystemSettings::class)->save([CountRetentionSettings::BACKUPS => 1]);
    $source = app(SystemBackupManager::class)->createManualBackup();
    $this->mock(BackupRestoreArchiveExtractor::class)->shouldReceive('extractTo')->once()
      ->andThrow(new \RuntimeException('Synthetic extraction failure'));
    $request = \Mockery::mock(RunSystemBackupRestoreRequest::class);
    $request->shouldReceive('user')->andReturn(null);
    $request->shouldReceive('validated')->with('identity_mode', 'recover')->andReturn('recover');
    $response = app(SystemBackupController::class)->restore($source, $request);
    $this->assertSame(route('admin.system.backups.index'), $response->getTargetUrl());
    $this->assertTrue(session('errors')->has('system_restore'));
    $this->assertNull($source->fresh());
    $this->assertSame(SystemBackup::TYPE_RESTORE_SAFETY, SystemBackup::sole()->type);
    $this->assertDatabaseIntegrity();
  }

  private function assertDatabaseIntegrity(): void
  {
    if (DB::connection()->getDriverName() === 'sqlite') {
      $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
    } else {
      $this->assertSame(1, (int) DB::selectOne('SELECT @@FOREIGN_KEY_CHECKS AS enabled')->enabled);
    }
  }
}

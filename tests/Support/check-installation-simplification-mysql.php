<?php

/** Disposable MySQL 8.0 verification for UUID retirement; no live configuration is loaded. */
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Orchestra\Testbench\Foundation\Application;
use WebBlocks\Cms\Actions\Installation\AdoptInstallationIdentity;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageRevision;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Models\SystemBackup;
use WebBlocks\Cms\Support\Installation\InstallationIdentityRepository;
use WebBlocks\Cms\Support\Installation\InstallationSchema;
use WebBlocks\Cms\Support\Pages\PageRevisionManager;
use WebBlocks\Cms\Support\System\BackupArchiveValidation;
use WebBlocks\Cms\Support\System\SystemBackupManager;
use WebBlocks\Cms\Support\System\SystemBackupRestoreManager;
use WebBlocks\Cms\Tests\Support\LegacyInstallationSchema;
use WebBlocks\Cms\WebBlocksCmsServiceProvider;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$socket = getenv('IDENTITY_TEST_SOCKET');
if (! is_string($socket) || $socket === '') {
  throw new RuntimeException('An explicit disposable MySQL socket is required.');
}
$pdo = new PDO('mysql:unix_socket='.$socket, getenv('IDENTITY_TEST_USER') ?: 'root', getenv('IDENTITY_TEST_PASSWORD') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$version = $pdo->query('SELECT VERSION()')->fetchColumn();
if (! str_starts_with($version, '8.0.') || str_contains($version, 'MariaDB')) {
  throw new RuntimeException('MySQL 8.0 is required.');
}
$database = 'wbcms_identity_'.bin2hex(random_bytes(6));
$root = sys_get_temp_dir().'/'.$database;
$created = false;
$assert = static function (bool $ok, string $message): void {
  if (! $ok) {
    throw new RuntimeException($message);
  }
};
try {
  $pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
  $created = true;
  mkdir($root.'/storage/app', 0700, true);
  mkdir($root.'/public', 0700, true);
  $app = Application::create(options: ['load_environment_variables' => false, 'enabled_package_discoveries' => false]);
  $app->useStoragePath($root.'/storage');
  $app->usePublicPath($root.'/public');
  config(['database.default' => 'identity', 'database.connections.identity' => [
    'driver' => 'mysql', 'unix_socket' => $socket, 'database' => $database,
    'username' => getenv('IDENTITY_TEST_USER') ?: 'root', 'password' => getenv('IDENTITY_TEST_PASSWORD') ?: '',
    'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'strict' => true],
    'cache.default' => 'array', 'webblocks-cms.routes.admin' => false, 'webblocks-cms.routes.public' => false,
    'webblocks-cms.migrations.load' => false, 'webblocks-cms.install.load_routes' => false]);
  $app->register(WebBlocksCmsServiceProvider::class);
  $app->boot();
  foreach (glob(dirname(__DIR__, 2).'/database/migrations/fresh/*.php') as $path) {
    (require $path)->up();
  }
  foreach (InstallationSchema::retiredTables() as $table) {
    $assert(! Schema::hasTable($table), 'Fresh install created a retired table.');
  }
  $id = app(AdoptInstallationIdentity::class)->execute(true);
  $assert(is_string($id) && $id === app(AdoptInstallationIdentity::class)->execute(), 'Fresh UUID changed.');
  $site = Site::create(['name' => 'Preservation fixture', 'handle' => 'preservation-fixture']);
  $page = Page::create(['site_id' => $site->id, 'title' => 'First revision', 'status' => 'draft']);
  $type = BlockType::create(['name' => 'Text', 'slug' => 'text', 'status' => 'published']);
  $slot = SlotType::create(['name' => 'Main', 'slug' => 'main', 'status' => 'published']);
  $block = Block::create(['page_id' => $page->id, 'block_type_id' => $type->id, 'slot_type_id' => $slot->id, 'type' => 'text', 'content' => 'Immutable İ😀 content']);
  foreach (['en', 'tr'] as $code) {
    $locale = Locale::create(['code' => $code, 'name' => $code, 'is_enabled' => true]);
    $site->locales()->syncWithoutDetaching([$locale->id => ['is_enabled' => true]]);
    $block->textTranslations()->create(['locale_id' => $locale->id, 'title' => $code.' title', 'content' => $code.' immutable revision']);
  }
  app(PageRevisionManager::class)->capture($page, source: 'system', event: 'first');
  $page->update(['title' => 'Second revision']);
  app(PageRevisionManager::class)->capture($page->fresh(), source: 'system', event: 'second');
  $tables = ['wbcms_pages', 'wbcms_blocks', 'wbcms_page_revisions', 'wbcms_persistent_documents',
    'wbcms_persistent_nodes', 'wbcms_snapshot_text_translations', 'wbcms_revision_capture_events'];
  $read = fn () => collect($tables)->mapWithKeys(fn ($table) => [$table => DB::table($table)->get()->map(fn ($row) => (array) $row)->sort()->values()->all()])->all();
  $before = $read();
  $snapshots = PageRevision::query()->orderBy('id')->get()->map(fn ($row) => $row->snapshot)->all();
  $assert(count($snapshots) === 2, 'Revision fixture missing.');
  LegacyInstallationSchema::ensure();
  DB::table('wbcms_installations')->insert(['id' => 1, 'installation_id' => $id, 'adopted_at' => now(), 'state' => 'bound']);
  DB::table('wbcms_system_settings')->where('key', InstallationIdentityRepository::KEY)->delete();
  InstallationSchema::migrate();
  $assert(app(InstallationIdentityRepository::class)->id() === $id, 'Upgrade lost UUID.');
  $assert($before === $read(), 'Migration changed content/revision rows.');
  $assert($snapshots === PageRevision::query()->orderBy('id')->get()->map(fn ($row) => $row->snapshot)->all(), 'Migration changed revision snapshots.');
  // Force a real MySQL DDL failure after earlier DROP statements have committed.
  LegacyInstallationSchema::ensure();
  DB::table('wbcms_installations')->insert(['id' => 1, 'installation_id' => $id, 'adopted_at' => now(), 'state' => 'bound']);
  Schema::create('identity_retry_probe', function (Blueprint $table): void {
    $table->unsignedBigInteger('event_id');
    $table->foreign('event_id', 'wb_identity_retry_fk')->references('id')->on('wbcms_installation_events');
  });
  $failed = false;
  try {
    InstallationSchema::migrate();
  } catch (QueryException) {
    $failed = true;
  }
  $assert($failed, 'Expected committed partial DDL failure was not exercised.');
  $assert(! Schema::hasTable('wbcms_ir_credentials') && Schema::hasTable('wbcms_installations'), 'Unexpected partial-DDL boundary.');
  $assert(app(InstallationIdentityRepository::class)->id() === $id, 'Partial DDL lost UUID.');
  Schema::drop('identity_retry_probe');
  InstallationSchema::migrate();
  InstallationSchema::migrate();
  foreach (InstallationSchema::retiredTables() as $table) {
    $assert(! Schema::hasTable($table), 'Retry retained a retired table.');
  }
  $assert($before === $read(), 'Retry changed content/revision rows.');
  $assert(app(InstallationIdentityRepository::class)->id() === $id, 'Retry changed UUID.');
  // Exercise native MySQL dump, ZIP, checksum, full import and failed-import recovery.
  config(['filesystems.disks.public' => ['driver' => 'local', 'root' => $root.'/uploads', 'throw' => true],
    'filesystems.disks.backups' => ['driver' => 'local', 'root' => $root.'/backups', 'throw' => true],
    'filesystems.links' => [], 'app.maintenance.driver' => 'file']);
  Storage::forgetDisk('public');
  Storage::forgetDisk('backups');
  (new Filesystem)->ensureDirectoryExists($root.'/public/site');
  $backups = app(SystemBackupManager::class);
  $restore = app(SystemBackupRestoreManager::class);
  $backup = $backups->createManualBackup(label: 'Native preservation fixture');
  $page->update(['title' => 'Changed after full backup']);
  $block->update(['content' => 'Changed after full backup']);
  $restore->restoreFromBackup($backup);
  $assert(app(InstallationIdentityRepository::class)->id() === $id, 'Native restore changed UUID.');
  $assert($page->fresh()->title === 'Second revision' && $block->fresh()->content === 'Immutable İ😀 content', 'Native restore changed content.');
  $assert($snapshots === PageRevision::query()->orderBy('id')->get()->map(fn ($row) => $row->snapshot)->all(), 'Native restore changed revision snapshots.');
  $assert(! app()->isDownForMaintenance(), 'Successful native restore left owned maintenance active.');
  // Deliberately malformed trailing SQL passes format preflight, then native MySQL rejects it.
  $archivePath = $backups->archiveDisk()->path($backup->archive_path);
  $zip = new ZipArchive;
  $assert($zip->open($archivePath) === true, 'Fixture ZIP unavailable.');
  $sql = $zip->getFromName('database/database.sql');
  $assert(is_string($sql), 'Fixture SQL unavailable.');
  $zip->addFromString('database/database.sql', $sql."\nTHIS_IS_SYNTHETIC_INVALID_SQL;\n");
  $zip->close();
  app(BackupArchiveValidation::class)->validate($backup);
  $failed = false;
  try {
    $restore->restoreFromBackup($backup);
  } catch (RuntimeException) {
    $failed = true;
  }
  $assert($failed && app()->isDownForMaintenance(), 'Partial native import did not retain maintenance.');
  $assert(! app(InstallationIdentityRepository::class)->mayReport(), 'Partial import allowed reporting.');
  $safety = SystemBackup::where('type', SystemBackup::TYPE_RESTORE_SAFETY)->where('is_protected', true)->latest('id')->firstOrFail();
  $assert(is_file($backups->archiveDisk()->path($safety->archive_path)), 'Protected safety archive lost.');
  $restore->restoreReference($safety->archive_path);
  $assert(app(InstallationIdentityRepository::class)->id() === $id, 'Safety recovery changed UUID.');
  $assert($snapshots === PageRevision::query()->orderBy('id')->get()->map(fn ($row) => $row->snapshot)->all(), 'Safety recovery changed revisions.');
  $assert(app()->isDownForMaintenance(), 'Recovery released maintenance owned by the earlier failed import.');
  app()->maintenanceMode()->deactivate();
  echo 'PASS MySQL '.$version.'; fresh install, UUID adoption, upgrade, exact content/revision preservation, real partial-DDL retry, native dump/ZIP/restore, checksum, partial SQL failure with maintenance retained and safety-archive recovery.'.PHP_EOL;
} catch (Throwable $exception) {
  $failure = $exception;
} finally {
  if ($created) {
    DB::disconnect();
    $pdo->exec('DROP DATABASE `'.$database.'`');
    (new Filesystem)->deleteDirectory($root);
  }
}

if (isset($failure)) {
  fwrite(STDERR, 'FAIL '.$failure->getMessage().PHP_EOL);
  exit(1);
}

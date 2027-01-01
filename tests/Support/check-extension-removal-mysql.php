<?php

/** Exclusively created disposable database; never accepts a database name. */
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Orchestra\Testbench\Foundation\Application;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use WebBlocks\Cms\Support\Extensions\Ownership\OwnershipLedger;
use WebBlocks\Cms\Support\Extensions\Ownership\PilotPolicy;
use WebBlocks\Cms\Support\Extensions\Ownership\PilotRemoval;
use WebBlocks\Cms\Support\Extensions\Ownership\PilotSnapshot;
use WebBlocks\Cms\Support\Extensions\Ownership\ResidualInventory;
use WebBlocks\Cms\Support\Plugins\InstalledPluginRepository;
use WebBlocks\Cms\Support\Plugins\PluginZipInstaller;
use WebBlocks\Cms\WebBlocksCmsServiceProvider;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$socket = getenv('CMS_REMOVAL_SOCKET');
if (! $socket || ! str_starts_with($socket, '/') || ! file_exists($socket) || str_contains($socket, ';')) {
  throw new RuntimeException('Supply a disposable MySQL socket.');
}
$user = getenv('CMS_REMOVAL_USER') ?: 'root';
$password = getenv('CMS_REMOVAL_PASSWORD') ?: '';
$pdo = new PDO('mysql:unix_socket='.$socket, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$version = $pdo->query('SELECT VERSION()')->fetchColumn();
if (! str_starts_with($version, '8.0.')) {
  throw new RuntimeException('MySQL 8.0 required.');
}
$child = defined('PILOT_CHILD');
$database = $child ? PILOT_DATABASE : 'wbcms_c1_'.bin2hex(random_bytes(6));
$root = realpath(sys_get_temp_dir()).'/'.$database;
$created = false;
try {
  if (! $child) {
    $pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $created = true;
    mkdir($root, 0700);
    foreach (['storage/framework', 'storage/app/private', 'public', 'plugins'] as $dir) {
      mkdir($root.'/'.$dir, 0700, true);
    }
    file_put_contents($root.'/artisan', '<?php const PILOT_CHILD = true; const PILOT_DATABASE = '.var_export($database, true).'; require '.var_export(__FILE__, true).';');
    $_SERVER['CMS_TEST_KEY'] = $_ENV['CMS_TEST_KEY'] = 'base64:'.base64_encode(random_bytes(32));
    putenv('CMS_TEST_KEY='.$_ENV['CMS_TEST_KEY']);
  }
  $app = Application::create(options: ['load_environment_variables' => false, 'enabled_package_discoveries' => false]);
  $app->useStoragePath($root.'/storage');
  $app->usePublicPath($root.'/public');
  config([
    'app.key' => getenv('CMS_TEST_KEY'),
    'filesystems.disks.local' => ['driver' => 'local', 'root' => $root.'/storage/app/private'],
    'webblocks-plugins.removal_cli_uid' => posix_geteuid(),
    'database.default' => 'removal_probe',
    'database.connections.removal_probe' => ['driver' => 'mysql', 'host' => 'localhost', 'unix_socket' => $socket, 'database' => $database, 'username' => $user, 'password' => $password, 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'strict' => true],
    'webblocks-plugins.install.root' => $root.'/plugins',
    'cache.default' => 'array', 'webblocks-cms.routes.admin' => true, 'webblocks-cms.routes.public' => false,
    'webblocks-cms.migrations.load' => false, 'webblocks-cms.install.load_routes' => false,
  ]);
  $app->register(WebBlocksCmsServiceProvider::class);
  $app->boot();
  $app->setBasePath($root);
  if ($child) {
    config(['webblocks-plugins.removal_pilot' => true]);
    exit($app->make(Kernel::class)->handle(
      new ArgvInput, new ConsoleOutput));
  }
  $check = static function (bool $ok, string $reason): void {
    if (! $ok) {
      throw new RuntimeException($reason);
    }
  };
  foreach (glob(dirname(__DIR__, 2).'/database/migrations/fresh/*.php') as $path) {
    (require $path)->up();
  }
  app('migration.repository')->createRepository();
  DB::table('wbcms_sites')->insert([['handle' => 'one', 'name' => 'One'], ['handle' => 'two', 'name' => 'Two']]);
  DB::table('wbcms_pages')->insert(['site_id' => 2]);
  DB::table('wbcms_contact_messages')->insert(['name' => 'Control', 'email' => 'control@example.test', 'message' => 'Keep']);
  DB::table('wbcms_media')->insert(['filename' => 'keep', 'path' => 'keep']);
  DB::table('migrations')->insert(['migration' => 'other_plugin', 'batch' => 1]);
  $cut = false;
  DB::connection()->beforeExecuting(function ($sql, $bindings) use (&$cut): void {
    if ($cut && str_contains($sql, 'insert into `wbcms_ext_steps`') && in_array($cut, $bindings, true)
      && in_array('verified', $bindings, true)) {
      $cut = false;
      throw new RuntimeException('Simulated stop after physical change, before receipt');
    }
  });
  $reject = static function (callable $call) {
    try {
      $call();
    } catch (Throwable) {
      return;
    }
    throw new RuntimeException('Expected refusal');
  };
  $pilot = app(PilotRemoval::class);
  $installer = app(PluginZipInstaller::class);
  $repo = app(InstalledPluginRepository::class);
  $check(! OwnershipLedger::allowsPermanentRemoval(), 'default');
  config(['webblocks-plugins.removal_pilot' => true]);
  $app->maintenanceMode()->activate(['time' => time()]);
  foreach (['polls' => '6576c47613f012ddbc4006cf8bff552b8b8277d12e1de25fe23684b35fb209e2',
    'forms' => 'c4f7a645ac6bde843bf516a0bb6cdc20f42eb3e8392bb3464c87115619ce753b'] as $name => $sha) {
    $zip = getenv('CMS_'.strtoupper($name).'_ZIP');
    $check($zip && hash_file('sha256', $zip) === $sha, 'Supply the pinned local release ZIP.');
    $handle = 'webblocks-'.$name;
    $installed = $installer->install($zip);
    $item = OwnershipLedger::installs('plugin', $handle)->first();
    $id = $item->id;
    $check(DB::table('wbcms_ext_steps')->where(['stage' => 'pilot_origin', 'target' => $item->generation])->exists(), 'seal');
    if ($name === 'polls') {
      DB::table('webblocks_polls_polls')->insert(['site_id' => 1, 'handle' => 'demo', 'name' => 'Private']);
      DB::table('webblocks_polls_poll_translations')->insert(['poll_id' => 1, 'locale' => 'tr', 'question' => 'Private']);
      DB::table('webblocks_polls_options')->insert(['poll_id' => 1]);
      DB::table('webblocks_polls_option_translations')->insert(['option_id' => 1, 'locale' => 'tr', 'label' => 'Private']);
      DB::table('webblocks_polls_ballots')->insert(['poll_id' => 1, 'voter_hash' => str_repeat('a', 64)]);
      DB::table('webblocks_polls_votes')->insert(['poll_id' => 1, 'ballot_id' => 1, 'option_id' => 1]);
    } else {
      foreach ([1, 2] as $site) {
        DB::table('webblocks_forms_forms')->insert(['site_id' => $site, 'handle' => 'demo', 'name' => 'Private']);
        DB::table('webblocks_forms_submissions')->insert(['form_id' => $site, 'site_id' => $site, 'schema_snapshot' => '{}']);
      }
      $relative = 'webblocks-forms/submissions/1/'.Str::uuid().'.txt';
      $file = $root.'/storage/app/private/'.$relative;
      mkdir(dirname($file), 0700, true);
      file_put_contents($file, 'Private');
      DB::table('webblocks_forms_files')->insert(['submission_id' => 1, 'field_key' => 'cv', 'disk' => 'local',
        'path' => $relative, 'size' => 7, 'original_name' => 'private.txt']);
    }
    $repo->uninstall($handle, $installed['version']);
    $item = OwnershipLedger::installs('plugin', $handle)->first();
    if ($name === 'polls') {
      foreach (['poll', 'results'] as $slug) {
        $type = DB::table('wbcms_block_types')->insertGetId(['name' => 'Used', 'slug' => $handle.'-'.$slug]);
        $block = DB::table('wbcms_blocks')->insertGetId(['type' => $handle.'::'.$slug, 'block_type_id' => $type, 'page_id' => 1]);
        $check($pilot->plan($id)['blocked'] === ['blocks'], 'block reference');
        DB::table('wbcms_blocks')->where('id', $block)->delete();
      }
      DB::statement('CREATE TABLE external_consumer (poll_id BIGINT UNSIGNED, FOREIGN KEY (poll_id) REFERENCES webblocks_polls_polls(id))');
      $check($pilot->plan($id)['blocked'] === ['dependency'], 'foreign key');
      Schema::drop('external_consumer');
    } else {
      symlink($file, $file.'.link');
      $check($pilot->plan($id)['blocked'] === ['storage'], 'link');
      unlink($file.'.link');
      file_put_contents($file.'.partial', 'unfinished');
      $check($pilot->plan($id)['blocked'] === ['storage'], 'stray upload');
      unlink($file.'.partial');
      $media = DB::table('wbcms_media')->insertGetId(['path' => $relative, 'filename' => 'shared']);
      $check($pilot->plan($id)['blocked'] === ['storage'], 'media');
      DB::table('wbcms_media')->where('id', $media)->delete();
      $run = DB::table('wbcms_job_runs')->insertGetId(['job_key' => $handle.':retention', 'source' => 'manual', 'state' => 'queued']);
      $check($pilot->plan($id)['blocked'] === ['jobs'], 'worker');
      DB::table('wbcms_job_runs')->where('id', $run)->update(['state' => 'completed']);
    }
    $collision = DB::table('migrations')->insertGetId(['migration' => DB::table('migrations')->where('migration', 'like', '%webblocks_'.$name.'%')->value('migration'), 'batch' => 999]);
    $check($pilot->plan($id)['blocked'] === ['history'], 'duplicate migration');
    DB::table('migrations')->where('id', $collision)->delete();
    $before = PilotSnapshot::capture($item);
    $claim = DB::table('wbcms_ext_owners')->where('install_id', $id)->where('declaration_id', 'like', 'observed:%')->first();
    DB::table('wbcms_ext_owners')->where('id', $claim->id)->update(['sharing' => 'shared']);
    $check($pilot->plan($id)['blocked'] === ['ownership'], 'shared claim');
    DB::table('wbcms_ext_owners')->where('id', $claim->id)->update(['sharing' => $claim->sharing]);
    $plan = $pilot->plan($id);
    $check($plan['executable'] && ! str_contains(serialize($plan), 'Private'), 'plan');
    $lock = Cache::lock('webblocks-plugin-install-'.hash('sha256', $repo->rootPath().'/'.$handle), 30);
    $check($lock->get(), 'test lock');
    $reject(fn () => $pilot->execute($id, ['action' => 'execute', 'confirm' => true] + $plan));
    $lock->release();
    $check($plan['site_ids'] === ($name === 'polls' ? [1] : [1, 2]), 'site list');
    $check($pilot->plan($id)['idempotency_key'] !== $plan['idempotency_key'], 'independent plans');
    $cli = Artisan::call('cms:extension-removal', ['action' => 'plan', 'id' => $id]);
    $check($cli === 0 && json_decode(Artisan::output(), true)['tables'] === $plan['tables'], 'CLI parity');
    $execute = fn ($plan, $action = 'execute') => $pilot->execute($id, ['action' => $action, 'confirm' => true] + $plan);
    $reject(fn () => $execute(['package' => 'wrong'] + $plan));
    $reject(fn () => $execute(['idempotency_key' => (string) Str::uuid()] + $plan));
    Carbon::setTestNow(now()->addMinutes(6));
    $reject(fn () => $execute($plan));
    Carbon::setTestNow();
    $main = array_key_first($before['tables']);
    DB::table($main)->where('id', 1)->update(['name' => 'Different']);
    $reject(fn () => $execute($plan));
    DB::table($main)->where('id', 1)->update(['name' => 'Private']);
    $check(PilotSnapshot::capture($item) === $before, 'stale approval');
    $unchanged = DB::table('migrations')->orderBy('id')->get()->all();
    $stale = $pilot->plan($id);
    $cut = 'drop';
    $stopped = $execute($plan);
    $check(! $cut && $stopped['status'] === 'partial' && ! Schema::hasTable(array_key_last($before['tables'])), 'interruption');
    $check(DB::table('migrations')->orderBy('id')->get()->all() == $unchanged, 'partial history');
    $reject(fn () => $repo->enable($handle, $installed['version']));
    $reject(fn () => $installer->install($zip));
    $check($execute($plan)['operation'] === $stopped['operation'], 'replay');
    $result = $execute($stopped, 'restore');
    $check($result['status'] === 'restored' && PilotSnapshot::capture($item) === $before, 'restore '.($result['last_stage'] ?? ''));
    $reject(fn () => $execute($stale));
    if ($name === 'forms') {
      $cut = 'purge';
      $interrupted = $execute($pilot->plan($id));
      $check($interrupted['status'] === 'partial' && ! file_exists($file) && $interrupted['quarantined'] === 0, 'purge interruption');
      $other = new PDO('mysql:unix_socket='.$socket.';dbname='.$database, $user, $password);
      $other->exec("UPDATE wbcms_sites SET name='Changed independently' WHERE id=2");
      $restored = $execute($interrupted, 'restore');
      $check($restored['status'] === 'restored' && file_get_contents($file) === 'Private'
        && DB::table('wbcms_sites')->where('id', 2)->value('name') === 'Changed independently', 'restore after purge');
      $before['controls'] = PilotSnapshot::controls();
      $check(PilotSnapshot::capture($item) === $before, 'full restore');
    }
    $cut = $name === 'forms' ? 'purge' : 'drop';
    $plan = $pilot->plan($id);
    $stopped = $execute($plan);
    $check(! $cut && $stopped['status'] === 'partial', 'second stop');
    $result = $execute($pilot->result($stopped['operation']), 'resume');
    $check($result['status'] === 'complete', 'failed at '.$result['last_stage'].' '.implode(',', $result['blocked']));
    $check(app(ResidualInventory::class)
      ->preview($id, 'cli:test', [])['summary']['removal_status'] === 'complete', 'inventory receipt');
    $check($execute($plan) === $result && count($result['removed']) === count($before['tables']) + count($before['history']), 'receipt');
    $check(DB::table('migrations')->where('migration', 'other_plugin')->exists() && PilotSnapshot::controls() === $before['controls'], 'controls');
    if ($name === 'forms') {
      $check(! file_exists($file) && $result['files_removed'] === 1, 'attachment');
    }
    $installer->install($zip);
    foreach ($before['tables'] as $table => $state) {
      $check(Schema::hasTable($table) && ! DB::table($table)->exists()
        && PilotPolicy::structure($table) === hash('sha256', preg_replace('/ AUTO_INCREMENT=\d+/', '', $state['ddl'])), 'clean reinstall');
    }
    DB::table($main)->insert(['site_id' => 1, 'handle' => 'normal', 'name' => 'Keep']);
    $repo->uninstall($handle, $installed['version']);
    $installer->install($zip);
    $check(DB::table($main)->where('name', 'Keep')->exists(), 'normal reinstall');
    echo "PASS MySQL $version $name\n";
  }
} catch (Throwable $e) {
  fwrite(STDERR, basename($e->getFile()).':'.$e->getLine().' '.get_class($e).' '.$e->getCode()
    .(get_class($e) === RuntimeException && $e->getFile() === __FILE__ ? ' '.$e->getMessage() : '').PHP_EOL);
  $failed = true;
} finally {
  if ($created) {
    $pdo->exec('DROP DATABASE '.$database);
    File::deleteDirectory($root);
  }
}
exit(isset($failed) ? 1 : 0);

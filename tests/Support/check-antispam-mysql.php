<?php

/** Creates and removes its own disposable database; never accepts an existing name. */
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\Foundation\Application;
use WebBlocks\Cms\Support\Antispam\AntispamSchema;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$database = 'wbcms_antispam_'.bin2hex(random_bytes(6));
$host = getenv('CMS_ANTISPAM_TEST_HOST') ?: '127.0.0.1';
$port = getenv('CMS_ANTISPAM_TEST_PORT') ?: '3306';
$user = getenv('CMS_ANTISPAM_TEST_USER') ?: 'root';
$password = getenv('CMS_ANTISPAM_TEST_PASSWORD') ?: '';
$pdo = new PDO('mysql:host='.$host.';port='.$port, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$version = $pdo->query('SELECT VERSION()')->fetchColumn();
if (! str_starts_with($version, '8.') && ! in_array('--allow-mariadb', $argv, true)) {
  throw new RuntimeException('MySQL 8 required; available engine: '.$version.'. --allow-mariadb checks additional compatibility only.');
}
$created = false;
try {
  $pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
  $created = true;
  $app = Application::create(options: ['load_environment_variables' => false, 'enabled_package_discoveries' => false]);
  config(['database.default' => 'antispam', 'database.connections.antispam' => ['driver' => 'mysql', 'host' => $host, 'port' => $port,
    'database' => $database, 'username' => $user, 'password' => $password, 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'strict' => true]]);
  $assert = static function (bool $ok, string $message): void {
  if (! $ok) {
  throw new RuntimeException($message);
  }
  };
  // Existing parent identities are untouched by this additive schema.
  Schema::create('wbcms_sites', fn (Blueprint $t) => $t->id());
  Schema::create('wbcms_contact_messages', fn (Blueprint $t) => $t->id());
  DB::table('wbcms_sites')->insert(['id' => 1]);
  DB::table('wbcms_contact_messages')->insert(['id' => 1]);
  (require dirname(__DIR__, 2).'/database/migrations/updates/2026_12_16_150000_create_contact_antispam.php')->up();
  DB::table('wbcms_antispam_sites')->insert(['site_id' => 1, 'origin' => 'https://synthetic.example.test', 'api_key' => 'synthetic ciphertext', 'enabled' => 1]);
  DB::table('wbcms_contact_antispam')->insert(['contact_message_id' => 1, 'site_id' => 1, 'reference' => '3c638893-e89b-4a56-a445-0c1489d77ebc',
    'binding_hash' => str_repeat('b', 64), 'input_hash' => str_repeat('i', 64), 'local_score' => 0]);
  DB::table('wbcms_antispam_feedback')->insert(['contact_message_id' => 1, 'revision' => 1, 'label' => 'spam']);
  $before = DB::table('wbcms_antispam_feedback')->get()->toArray();
  DB::statement('ALTER TABLE wbcms_antispam_feedback DROP FOREIGN KEY as_feedback_msg_fk');
  DB::statement('ALTER TABLE wbcms_antispam_feedback DROP INDEX as_feedback_revision_uq');
  AntispamSchema::ensure();
  AntispamSchema::ensure();
  $assert($before == DB::table('wbcms_antispam_feedback')->get()->toArray(), 'Partial-DDL retry altered saved feedback.');
  $assert(collect(Schema::getForeignKeys('wbcms_antispam_feedback'))->contains(fn ($key) => $key['columns'] === ['contact_message_id']), 'Foreign key was not repaired.');
  $assert(collect(Schema::getIndexes('wbcms_antispam_feedback'))->contains(fn ($key) => $key['unique'] && $key['columns'] === ['contact_message_id', 'revision']), 'Unique key was not repaired.');
  try {
  DB::table('wbcms_antispam_feedback')->insert(['contact_message_id' => 999, 'revision' => 1, 'label' => 'ham']);
  throw new RuntimeException('Orphan accepted.');
  } catch (QueryException) {
  }
  try {
  DB::table('wbcms_antispam_feedback')->insert(['contact_message_id' => 1, 'revision' => 1, 'label' => 'ham']);
  throw new RuntimeException('Duplicate revision accepted.');
  } catch (QueryException) {
  }
  (require dirname(__DIR__, 2).'/database/migrations/updates/2026_12_16_150000_create_contact_antispam.php')->down();
  $assert(DB::table('wbcms_antispam_feedback')->count() === 1, 'Rollback erased feedback.');
  DB::table('wbcms_contact_messages')->where('id', 1)->delete();
  $assert(DB::table('wbcms_contact_antispam')->count() === 0 && DB::table('wbcms_antispam_feedback')->count() === 0, 'Message deletion did not cascade.');
  foreach (['wbcms_antispam_feedback', 'wbcms_contact_antispam', 'wbcms_antispam_sites'] as $table) {
  Schema::drop($table);
  }
  (require dirname(__DIR__, 2).'/database/migrations/fresh/2026_12_16_150000_create_contact_antispam.php')->up();
  AntispamSchema::ensure();
  AntispamSchema::rollbackUnused();
  $assert(! Schema::hasTable('wbcms_contact_antispam'), 'Empty fresh rollback retained foreign-key children.');
  AntispamSchema::ensure();
  echo 'PASS '.$version.'; fresh/additive upgrade, repeated migration, partial-FK/index retry, orphan/duplicate rejection, retained rollback and message cascade.'.PHP_EOL;
} finally {
  if ($created) {
  DB::purge('antispam');
  $pdo->exec('DROP DATABASE `'.$database.'`');
  }
}

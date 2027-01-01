<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use WebBlocks\Cms\Support\Extensions\Ownership\FileObservation;
use WebBlocks\Cms\Support\Extensions\Ownership\OwnershipLedger;
use WebBlocks\Cms\Support\Extensions\Ownership\OwnershipSchema;
use WebBlocks\Cms\Support\Extensions\Ownership\PluginObservation;
use WebBlocks\Cms\Support\Plugins\PluginZipInstaller;
use WebBlocks\Cms\Tests\TestCase;
use ZipArchive;

final class ExtensionOwnershipTest extends TestCase
{
  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  public function test_colliding_claims_and_rollback_preserve_the_history(): void
  {
    $first = OwnershipLedger::begin('plugin', 'alpha', '1.0.0', null, 'install');
    $table = ['type' => 'table', 'id' => 'logs', 'sharing' => 'exclusive'];
    OwnershipLedger::observe($first, $table, 'alpha_logs', 'created');
    OwnershipLedger::finish($first);
    $second = OwnershipLedger::begin('plugin', 'alpha', '2.0.0', null, 'update');
    OwnershipLedger::observe($second, $table, 'unrelated_logs', 'created');
    OwnershipLedger::finish($second);
    $this->assertDatabaseHas('wbcms_ext_resources', ['locator' => 'unrelated_logs', 'verification' => 'conflict']);
    OwnershipLedger::transition('plugin', 'alpha', '1.0.0', 'active');
    $this->assertDatabaseHas('wbcms_ext_operations', ['action' => 'rollback', 'install_id' => $first->id]);
    $this->assertDatabaseHas('wbcms_ext_owners', ['install_id' => $first->id, 'valid_until' => null]);
    $other = OwnershipLedger::begin('plugin', 'beta', '1.0.0', null, 'install');
    OwnershipLedger::observe($other, $table, 'alpha_logs', 'created');
    OwnershipLedger::finish($other);
    $this->assertDatabaseHas('wbcms_ext_resources', ['locator' => 'alpha_logs', 'verification' => 'conflict']);
    $this->assertDatabaseMissing('wbcms_ext_owners', ['role' => 'owner']);
    OwnershipLedger::transition('plugin', 'alpha', '1.0.0', 'removed');
    $third = OwnershipLedger::begin('plugin', 'alpha', '1.0.0', null, 'install');
    $this->assertNotSame($first->generation, $third->generation);
    OwnershipLedger::observe($third, ['sharing' => 'shared'] + $table, 'other_logs', 'created');
    OwnershipLedger::finish($third);
    $this->assertDatabaseHas('wbcms_ext_resources', ['locator' => 'other_logs', 'verification' => 'shared']);
    $this->assertFalse(OwnershipLedger::allowsPermanentRemoval());
  }

  public function test_legacy_history_is_root_specific_and_archive_inspection_is_passive(): void
  {
    Storage::fake('local');
    $disk = Storage::disk('local');
    $path = $disk->path('earlier.zip');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE);
    $zip->addFromString('webblocks-plugin.json', '{"handle":"earlier","version":"1.0.0","provider":"NeverLoaded"}');
    $migration = '2026_01_01_000000_create_logs';
    $zip->addFromString('database/migrations/'.$migration.'.php', '<?php throw new Exception;');
    $zip->close();
    Schema::create('earlier_logs', fn ($t) => $t->id());
    DB::table('migrations')->insert(['migration' => $migration, 'batch' => 99]);
    DB::table('wbcms_plugin_lifecycles')->insert([
      ['root_hash' => OwnershipLedger::root('plugin'), 'handle' => 'earlier', 'version' => '1.0.0'],
      ['root_hash' => hash('sha256', 'other'), 'handle' => 'foreign', 'version' => '1.0.0'],
    ]);
    OwnershipSchema::up();
    OwnershipSchema::up();
    $this->assertDatabaseCount('wbcms_ext_installs', 1);
    $this->assertDatabaseHas('wbcms_ext_resources', ['locator' => 'earlier_logs', 'verification' => 'candidate']);
    try {
      PluginObservation::archive('earlier', '1.0.0', $path, str_repeat('0', 64));
      $this->fail('Accepted an unverified ZIP');
    } catch (RuntimeException $exception) {
      $this->assertStringNotContainsString($path, $exception->getMessage());
    }
    for ($i = 0; $i < 2; $i++) {
      PluginObservation::archive('earlier', '1.0.0', $path, hash_file('sha256', $path));
    }
    $this->assertDatabaseCount('wbcms_ext_installs', 2);
    $this->assertDatabaseHas('wbcms_ext_installs', ['status' => 'legacy', 'handle' => 'earlier']);
    $this->assertDatabaseHas('wbcms_ext_resources', ['locator' => $migration, 'verification' => 'candidate']);
    $this->assertDatabaseMissing('wbcms_ext_owners', ['role' => 'owner']);
    $this->assertFalse(class_exists('NeverLoaded', false));
  }

  public function test_preexisting_tables_and_changed_files_never_prove_ownership(): void
  {
    Storage::fake('local');
    $disk = Storage::disk('local');
    $path = 'plugins/sample/docs/private.pdf';
    $disk->put($path, 'Original body');
    $file = ['id' => 'file', 'type' => 'file', 'directory' => 'docs', 'file_id' => 'private.pdf', 'disk' => 'local', 'record' => 'records'];
    $table = ['type' => 'table', 'name' => 'sample_records', 'id' => 'records', 'columns' => ['id'], 'previous_names' => [],
      'migration' => '2026_01_01_000000_create_records', 'sharing' => 'exclusive'];
    Schema::create('sample_records', fn ($t) => $t->id());
    $common = ['scope' => 'installation', 'sensitivity' => 'personal', 'retention' => 'keep',
      'sharing' => 'exclusive', 'since' => '1.0.0', 'until' => null, 'action' => 'observe'];
    $manifest = ['handle' => 'sample', 'version' => '1.0.0', 'removal' => ['schema_version' => 1,
      'resources' => [$file + $common, $table + $common]]];
    $probe = PluginObservation::start('sample', '1.0.0', __FILE__, [
      'file' => $file, 'records' => $table, 'core' => ['id' => 'core', 'name' => 'migrations'] + $table,
      'absent' => ['id' => 'absent', 'name' => 'never_created'] + $table,
    ], false);
    $disk->put($path, 'Changed body');
    $probe->finish(true);
    $this->assertDatabaseHas('wbcms_ext_resources', ['kind' => 'file', 'locator' => null, 'verification' => 'mismatch']);
    $this->assertDatabaseHas('wbcms_ext_resources', ['locator' => 'sample_records', 'verification' => 'preexisting']);
    $this->assertDatabaseHas('wbcms_ext_resources', ['locator' => 'migrations', 'verification' => 'protected']);
    $this->assertDatabaseHas('wbcms_ext_resources', ['locator' => 'never_created', 'verification' => 'missing']);
    foreach (['steps', 'resources', 'operations', 'bindings'] as $name) {
      $log = DB::table('wbcms_ext_'.$name)->get()->toJson();
      $this->assertStringNotContainsString('private.pdf', $log);
      $this->assertStringNotContainsString('Changed body', $log);
    }
    FileObservation::recheck('sample', '1.0.0', $manifest);
    $this->assertDatabaseHas('wbcms_ext_steps', ['stage' => 'recheck', 'status' => 'unchanged']);
    $disk->put($path, 'Another change');
    FileObservation::recheck('sample', '1.0.0', $manifest);
    $this->assertDatabaseHas('wbcms_ext_steps', ['stage' => 'recheck', 'status' => 'mismatch']);
    $id = DB::table('wbcms_media')->insertGetId(['disk' => 'local', 'path' => $path, 'filename' => 'private.pdf']);
    FileObservation::recheck('sample', '1.0.0', $manifest);
    $this->assertDatabaseHas('wbcms_ext_bindings', ['kind' => 'media', 'reference' => (string) $id]);
    $this->assertDatabaseHas('wbcms_ext_resources', ['kind' => 'file', 'verification' => 'shared']);
    link($disk->path($path), $disk->path('second.pdf'));
    $this->assertSame('unreadable', FileObservation::inspect('sample', $file)[1]);
    symlink($disk->path($path), $disk->path('plugins/sample/docs/link.pdf'));
    $this->assertSame('unreadable', FileObservation::inspect('sample', ['file_id' => 'link.pdf'] + $file)[1]);
    $this->assertSame('Another change', $disk->get($path));
  }

  public function test_invalid_declaration_fails_before_extraction_or_probe(): void
  {
    Storage::fake('local');
    $file = Storage::disk('local')->path('bad.zip');
    $zip = new ZipArchive;
    $zip->open($file, ZipArchive::CREATE);
    $zip->addFromString('webblocks-plugin.json', '{"handle":"sample","version":"1.0.0","removal":{"sql":"secret-value"}}');
    $zip->close();
    try {
      app(PluginZipInstaller::class)->install($file);
      $this->fail('Invalid declaration accepted.');
    } catch (RuntimeException $exception) {
      $this->assertStringContainsString('Invalid removal declaration', $exception->getMessage());
      $this->assertStringNotContainsString('secret-value', $exception->getMessage());
    }
    $this->assertDatabaseCount('wbcms_ext_installs', 0);
  }
}

<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use WebBlocks\Cms\Actions\Installation\AdoptInstallationIdentity;
use WebBlocks\Cms\Support\Installation\InstallationIdentityRepository;
use WebBlocks\Cms\Support\Installation\InstallationRestoreContext;
use WebBlocks\Cms\Support\Installation\InstallationSchema;
use WebBlocks\Cms\Support\System\DatabaseDumpWriter;
use WebBlocks\Cms\Support\System\DatabaseRestoreRunner;
use WebBlocks\Cms\Support\System\SqlDumpContentValidator;
use WebBlocks\Cms\Tests\TestCase;

class InstallationRestoreContextTest extends TestCase
{
  private string $root;

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function setUp(): void
  {
    parent::setUp();
    $this->root = sys_get_temp_dir().'/identity-restore-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($this->root);
    config(['webblocks-updates.installer.workspace_root' => 'app/missing-identity-test-source']);
  }

  protected function tearDown(): void
  {
    File::deleteDirectory($this->root);
    parent::tearDown();
  }

  public function test_clone_survives_dump_import_and_resume_without_generating_a_second_uuid(): void
  {
    $source = app(AdoptInstallationIdentity::class)->execute();
    $file = $this->root.'/source.sql';
    app(DatabaseDumpWriter::class)->dumpTo($file);
    $context = app(InstallationRestoreContext::class);
    $plan = $context->prepare('clone', hash_file('sha256', $file));
    $context->importing($plan, 'synthetic-safety.zip');
    app(DatabaseRestoreRunner::class)->restoreFrom($file);
    $this->assertSame('restore_pending', app(InstallationIdentityRepository::class)->environmentState());
    $retry = $context->prepare('clone', hash_file('sha256', $file));
    $this->assertSame($plan->selected_uuid, $retry->selected_uuid);
    $context->finish($retry);
    $context->finish($retry);
    $this->assertSame($plan->selected_uuid, app(InstallationIdentityRepository::class)->id());
    $this->assertNotSame($source, $plan->selected_uuid);
    $this->assertFalse(app(InstallationIdentityRepository::class)->mayUseConnection('publisher-test'));
    $this->assertStringNotContainsString('wbcms_identity_recovery', File::get($file));
  }

  public function test_replace_content_preserves_destination_identity_and_private_connection_state(): void
  {
    $identity = app(AdoptInstallationIdentity::class)->execute();
    DB::table('wbcms_system_settings')->insert(['key' => 'private_catalog.credential', 'value' => 'synthetic-protected-value']);
    $context = app(InstallationRestoreContext::class);
    $plan = $context->prepare('replace-content', str_repeat('a', 64));
    DB::table('wbcms_installations')->where('id', 1)->update(['installation_id' => (string) Str::uuid()]);
    DB::table('wbcms_system_settings')->where('key', 'private_catalog.credential')->update(['value' => 'source-credential']);
    $context->finish($plan);
    $this->assertSame($identity, app(InstallationIdentityRepository::class)->id());
    $this->assertSame('synthetic-protected-value', DB::table('wbcms_system_settings')->where('key', 'private_catalog.credential')->value('value'));
  }

  public function test_changed_resume_source_is_rejected_without_overwriting_recovery(): void
  {
    app(AdoptInstallationIdentity::class)->execute();
    $context = app(InstallationRestoreContext::class);
    $plan = $context->prepare('clone', str_repeat('a', 64));
    try {
    $context->prepare('recover', str_repeat('b', 64));
    $this->fail('Different source accepted.');
    } catch (RuntimeException) {
    $this->assertSame($plan->operation_id, DB::table(InstallationSchema::RECOVERY)->value('operation_id'));
    }
  }

  public function test_safety_archive_is_pinned_until_seven_days_after_completion_and_cleanup_is_explicit(): void
  {
    app(AdoptInstallationIdentity::class)->execute();
    $context = app(InstallationRestoreContext::class);
    $plan = $context->prepare('replace-content', str_repeat('a', 64));
    $context->importing($plan, 'synthetic-safety.zip');
    $this->travel(8)->days();
    $context->pruneCompleted();
    $this->assertSame('synthetic-safety.zip', $context->protectedArchive());
    $context->finish($plan);
    $this->travel(6)->days();
    $context->pruneCompleted();
    $this->assertSame('synthetic-safety.zip', $context->protectedArchive());
    $this->travel(2)->days();
    $this->assertNull($context->protectedArchive());
    $this->assertSame(1, DB::table(InstallationSchema::RECOVERY)->count());
    $context->pruneCompleted();
    foreach (InstallationSchema::protectedTables() as $table) {
    $this->assertSame(0, DB::table($table)->count());
    }
    $this->assertNotNull(app(InstallationIdentityRepository::class)->id());
  }

  public function test_legacy_recovery_adopts_only_restored_sql_uuid_and_resumes_when_canonical_row_is_missing(): void
  {
    $target = app(AdoptInstallationIdentity::class)->execute();
    $source = (string) Str::uuid();
    $context = app(InstallationRestoreContext::class);
    $plan = $context->prepare('recover', str_repeat('b', 64));
    $context->importing($plan, 'legacy-safety.zip');
    $this->assertNull(app(InstallationIdentityRepository::class)->id());
    $this->assertSame('restore_pending', app(InstallationIdentityRepository::class)->environmentState());
    DB::table('wbcms_system_settings')->updateOrInsert(['key' => 'telemetry.installation_id'], ['value' => $source]);
    // Update maintenance must not bind target files or derive target-key aliases.
    $this->assertNull(app(AdoptInstallationIdentity::class)->execute());
    $retry = $context->prepare('recover', str_repeat('b', 64));
    $this->assertSame($plan->operation_id, $retry->operation_id);
    $context->finish($retry);
    $this->assertSame($source, app(InstallationIdentityRepository::class)->id());
    $this->assertNotSame($target, $source);
    $this->assertSame([$source], DB::table('wbcms_installation_aliases')->pluck('value')->all());
    $this->assertSame($source, DB::table(InstallationSchema::RECOVERY)->value('selected_uuid'));
  }

  public function test_legacy_recovery_without_reliable_uuid_fails_without_inventing_identity(): void
  {
    app(AdoptInstallationIdentity::class)->execute();
    $context = app(InstallationRestoreContext::class);
    $plan = $context->prepare('recover', str_repeat('c', 64));
    $context->importing($plan, 'legacy-safety.zip');
    try {
      $context->finish($plan);
      $this->fail('Recovery invented a source UUID.');
    } catch (RuntimeException) {
      $this->assertNull(app(InstallationIdentityRepository::class)->id());
      $this->assertNull(DB::table(InstallationSchema::RECOVERY)->value('completed_at'));
    }
  }

  public function test_sql_guard_rejects_protected_controls_across_lines_quotes_and_executable_comments(): void
  {
    foreach ([
      'DROP TABLE wbcms_identity_recovery;',
      "INSERT INTO\n`wbcms_ir_credentials` VALUES ('x','y');",
      '/*!40101 DELETE FROM wbcms_identity_recovery */;',
      'DROP TABLE "WBCMS_IDENTITY_RECOVERY";',
      'USE another_database;',
      "INSERT INTO example VALUES ('a\\'); DROP TABLE wbcms_identity_recovery;",
    ] as $sql) {
      $file = $this->root.'/unsafe.sql';
      File::put($file, $sql);
      try {
      app(SqlDumpContentValidator::class)->assertValidFile($file);
      $this->fail('Protected SQL accepted.');
      } catch (RuntimeException) {
      $this->assertTrue(true);
      }
    }
    $safe = $this->root.'/safe.sql';
    File::put($safe, "INSERT INTO content VALUES ('Mentioning wbcms_identity_recovery is content.');\n");
    app(SqlDumpContentValidator::class)->assertValidFile($safe);
  }
}

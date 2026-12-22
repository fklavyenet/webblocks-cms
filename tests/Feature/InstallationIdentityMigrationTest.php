<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use WebBlocks\Cms\Actions\Installation\AdoptInstallationIdentity;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageRevision;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\Installation\InstallationIdentityRepository;
use WebBlocks\Cms\Support\Installation\InstallationSchema;
use WebBlocks\Cms\Support\Pages\PageRevisionManager;
use WebBlocks\Cms\Tests\Support\LegacyInstallationSchema;
use WebBlocks\Cms\Tests\TestCase;

class InstallationIdentityMigrationTest extends TestCase
{
  private const UUID = '95278d96-d8a5-4c43-b2c1-8a643ff4d750';

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  private function legacy(): void
  {
    LegacyInstallationSchema::ensure();
    DB::table('wbcms_installations')->insert(['id' => 1, 'installation_id' => self::UUID,
      'installed_on' => '2026-01-02', 'adopted_at' => now(), 'state' => 'bound', 'revision' => 1]);
    DB::table('wbcms_installation_events')->insert(['operation_id' => '09a5872e-f11d-4c90-bb3d-a010a5fca249',
      'kind' => 'adopt', 'result_uuid' => self::UUID, 'occurred_at' => now()]);
    DB::table('wbcms_system_settings')->insert(['key' => 'private_catalog.credential', 'value' => 'synthetic-encrypted-credential']);
  }

  private function migrate(): void
  {
    (require dirname(__DIR__, 2).'/database/migrations/updates/2026_12_22_000000_simplify_installation_identity.php')->up();
  }

  public function test_fresh_install_has_no_identity_or_recovery_tables(): void
  {
    foreach (InstallationSchema::retiredTables() as $table) {
      $this->assertFalse(Schema::hasTable($table), $table);
    }
    $this->assertNull(app(InstallationIdentityRepository::class)->id());
    $uuid = app(AdoptInstallationIdentity::class)->execute(true);
    $this->assertSame($uuid, app(AdoptInstallationIdentity::class)->execute(true));
    $this->assertSame(1, DB::table('wbcms_system_settings')->where('key', InstallationIdentityRepository::KEY)->count());
  }

  public function test_upgrade_copies_uuid_before_retiring_all_fourteen_tables_and_is_repeatable(): void
  {
    $this->legacy();
    $this->migrate();
    $this->migrate();
    $this->assertSame(self::UUID, app(InstallationIdentityRepository::class)->id());
    $this->assertSame(self::UUID, app(AdoptInstallationIdentity::class)->execute());
    $this->assertSame('2026-01-02', app(InstallationIdentityRepository::class)->record()->installed_on);
    $this->assertSame('synthetic-encrypted-credential', DB::table('wbcms_system_settings')->where('key', 'private_catalog.credential')->value('value'));
    foreach (InstallationSchema::retiredTables() as $table) {
      $this->assertFalse(Schema::hasTable($table), $table);
    }
  }

  public function test_retry_after_a_subset_of_tables_has_already_been_dropped_keeps_the_uuid(): void
  {
    $this->legacy();
    DB::table('wbcms_system_settings')->insert(['key' => InstallationIdentityRepository::KEY, 'value' => self::UUID]);
    foreach (['wbcms_ir_credentials', 'wbcms_ir_installations', 'wbcms_installation_aliases'] as $table) {
      Schema::drop($table);
    }
    $this->migrate();
    $this->assertSame(self::UUID, app(InstallationIdentityRepository::class)->id());
    $this->assertFalse(Schema::hasTable('wbcms_installations'));
  }

  public function test_migration_preserves_content_revisions_translations_and_their_typed_storage_exactly(): void
  {
    $this->legacy();
    $site = Site::create(['name' => 'Preserved content', 'handle' => 'preserved-content']);
    $page = Page::create(['site_id' => $site->id, 'title' => 'First revision', 'status' => 'draft']);
    $type = BlockType::create(['name' => 'Text', 'slug' => 'text', 'status' => 'published']);
    $slot = SlotType::create(['name' => 'Main', 'slug' => 'main', 'status' => 'published']);
    $block = Block::create(['page_id' => $page->id, 'block_type_id' => $type->id,
      'slot_type_id' => $slot->id, 'type' => 'text', 'content' => 'Immutable İ😀 content']);
    foreach (['en', 'tr'] as $code) {
      $locale = Locale::create(['code' => $code, 'name' => $code, 'is_enabled' => true]);
      $site->locales()->syncWithoutDetaching([$locale->id => ['is_enabled' => true]]);
      $block->textTranslations()->create(['locale_id' => $locale->id, 'title' => $code.' title', 'content' => $code.' revision content']);
    }
    $revisions = app(PageRevisionManager::class);
    $revisions->capture($page, source: 'system', event: 'first');
    $page->update(['title' => 'Second revision']);
    $revisions->capture($page->fresh(), source: 'system', event: 'second');
    $tables = ['wbcms_sites', 'wbcms_pages', 'wbcms_blocks', 'wbcms_page_revisions',
      'wbcms_persistent_documents', 'wbcms_persistent_nodes', 'wbcms_snapshot_text_translations', 'wbcms_revision_capture_events'];
    $read = fn () => collect($tables)->mapWithKeys(fn ($table) => [$table => DB::table($table)->get()->map(fn ($row) => (array) $row)->sort()->values()->all()])->all();
    $before = $read();
    $snapshots = PageRevision::query()->orderBy('id')->get()->map(fn ($row) => $row->snapshot)->all();
    $this->assertCount(2, $snapshots);
    $this->migrate();
    $this->assertSame($before, $read());
    $this->assertSame($snapshots, PageRevision::query()->orderBy('id')->get()->map(fn ($row) => $row->snapshot)->all());
    $this->assertSame(self::UUID, app(InstallationIdentityRepository::class)->id());
  }

  public function test_a_conflicting_setting_stops_before_any_table_or_credential_is_removed(): void
  {
    $this->legacy();
    $other = '1749e748-15b7-4c33-9ef4-c07f834c6ccd';
    DB::table('wbcms_system_settings')->insert(['key' => InstallationIdentityRepository::KEY, 'value' => $other]);
    try {
      $this->migrate();
      $this->fail('Conflicting UUID silently replaced.');
    } catch (RuntimeException) {
      $this->assertSame($other, app(InstallationIdentityRepository::class)->id());
      $this->assertSame(self::UUID, DB::table('wbcms_installations')->value('installation_id'));
      foreach (InstallationSchema::retiredTables() as $table) {
        $this->assertTrue(Schema::hasTable($table), $table);
      }
      $this->assertSame(1, DB::table('wbcms_installation_events')->count());
    }
  }

  public function test_pending_legacy_recovery_is_not_deleted_or_adopted(): void
  {
    $this->legacy();
    DB::table('wbcms_identity_recovery')->insert(['id' => 1, 'operation_id' => '09a5872e-f11d-4c90-bb3d-a010a5fca249',
      'mode' => 'replace-content', 'source_checksum' => str_repeat('a', 64), 'selected_uuid' => self::UUID,
      'stage' => 'importing', 'prepared_at' => now(), 'safety_archive' => 'synthetic-safety.zip']);
    $this->assertNull(app(AdoptInstallationIdentity::class)->execute());
    try {
      $this->migrate();
      $this->fail('Pending restore was discarded.');
    } catch (RuntimeException) {
      $this->assertSame('synthetic-safety.zip', DB::table('wbcms_identity_recovery')->value('safety_archive'));
      $this->assertSame(1, DB::table('wbcms_installation_events')->count());
      $this->assertFalse(DB::table('wbcms_system_settings')->where('key', InstallationIdentityRepository::KEY)->exists());
    }
  }

  public function test_invalid_legacy_uuid_does_not_generate_a_replacement_or_drop_tables(): void
  {
    $this->legacy();
    DB::table('wbcms_installations')->update(['installation_id' => 'invalid']);
    $this->assertNull(app(AdoptInstallationIdentity::class)->execute());
    try {
      $this->migrate();
      $this->fail('Invalid legacy UUID discarded.');
    } catch (RuntimeException) {
      $this->assertSame('invalid', DB::table('wbcms_installations')->value('installation_id'));
      $this->assertSame(1, DB::table('wbcms_installation_events')->count());
    }
  }

  public function test_existing_quarantined_private_connection_stays_blocked_without_losing_its_credential(): void
  {
    $this->legacy();
    DB::table('wbcms_installation_connections')->insert(['service' => 'private-catalog', 'state' => 'quarantined']);
    $this->migrate();
    $this->assertFalse(app(InstallationIdentityRepository::class)->mayUseConnection('private-catalog'));
    $this->assertSame('synthetic-encrypted-credential', DB::table('wbcms_system_settings')->where('key', 'private_catalog.credential')->value('value'));
    $this->assertSame(self::UUID, app(InstallationIdentityRepository::class)->id());
  }
}

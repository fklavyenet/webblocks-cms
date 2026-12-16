<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Support\Facades\Schema;
use RuntimeException;
use WebBlocks\Cms\Models\AntispamSite;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Antispam\AntispamSchema;
use WebBlocks\Cms\Tests\TestCase;

class ContactAntispamMigrationTest extends TestCase
{
  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  public function test_empty_fresh_rollback_removes_children_but_saved_connection_data_blocks_it(): void
  {
    $site = Site::create(['name' => 'Synthetic site', 'handle' => 'synthetic']);
    $settings = AntispamSite::create(['site_id' => $site->id, 'origin' => 'https://site.example.test', 'api_key' => str_repeat('k', 32), 'enabled' => false]);
    try {
      AntispamSchema::rollbackUnused();
      $this->fail('Saved connection data must block schema rollback.');
    } catch (RuntimeException $exception) {
      $this->assertStringContainsString('saved data', $exception->getMessage());
      $this->assertSame(str_repeat('k', 32), $settings->fresh()->api_key);
    }
    $settings->delete();
    AntispamSchema::rollbackUnused();
    foreach (['wbcms_antispam_feedback', 'wbcms_contact_antispam', 'wbcms_antispam_sites'] as $table) {
    $this->assertFalse(Schema::hasTable($table));
    }
    $this->assertTrue(Schema::hasTable('wbcms_sites'));
    $this->assertTrue(Schema::hasTable('wbcms_contact_messages'));
    AntispamSchema::ensure();
    AntispamSchema::ensure();
    $this->assertTrue(Schema::hasTable('wbcms_contact_antispam'));
  }
}

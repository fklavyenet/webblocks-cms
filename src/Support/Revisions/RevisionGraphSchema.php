<?php

namespace WebBlocks\Cms\Support\Revisions;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use WebBlocks\Cms\Models\SystemSetting;
use WebBlocks\Cms\Support\Relational\SettingScalar;
use WebBlocks\Cms\Support\Relational\SnapshotFields;
use WebBlocks\Cms\Support\System\SystemSettings;

/** Immutable, owner-local SQL components; manifests never depend on another revision. */
final class RevisionGraphSchema
{
  public const TABLES = ['revision_components', 'revision_component_links', 'revision_manifests', 'revision_owner_states'];

  public const PLACEMENT_FIELDS = ['snapshot_id', 'parent_snapshot_id', 'slot', 'slot_type_id', 'sort_order'];

  public static function definitions(): array
  {
    $tables = SnapshotFields::tables();
    $tables['snapshot_placements'] = array_intersect_key($tables['snapshot_blocks'], array_flip(self::PLACEMENT_FIELDS));
    $tables['snapshot_blocks'] = array_diff_key($tables['snapshot_blocks'], array_flip(self::PLACEMENT_FIELDS));

    return $tables;
  }

  public static function table(string $family): string
  {
    if (! array_key_exists($family, self::definitions())) {
      throw new \RuntimeException('Unknown revision component schema.');
    }

    return 'wbcms_rev_'.substr($family, strlen('snapshot_'));
  }

  public static function ensure(bool $fresh = false): void
  {
    RevisionMaintenanceSchema::ensure();
    if (! Schema::hasTable('wbcms_revision_owner_states')) {
      Schema::create('wbcms_revision_owner_states', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('page_id')->nullable()->unique('rev_state_page_unique')->constrained('wbcms_pages', indexName: 'rev_state_page')->cascadeOnDelete();
        $table->foreignId('shared_slot_id')->nullable()->unique('rev_state_shared_unique')->constrained('wbcms_shared_slots', indexName: 'rev_state_shared')->cascadeOnDelete();
        $table->unsignedBigInteger('last_sequence')->default(0);
      });
    }
    foreach (['wbcms_page_revisions' => 'page_id', 'wbcms_shared_slot_revisions' => 'shared_slot_id'] as $name => $owner) {
      if (! Schema::hasColumn($name, 'revision_sequence')) {
        Schema::table($name, fn (Blueprint $table) => $table->unsignedBigInteger('revision_sequence')->nullable());
      }
      $index = 'rev_sequence_'.$owner;
      if (! Schema::hasIndex($name, $index)) {
        Schema::table($name, fn (Blueprint $table) => $table->unique([$owner, 'revision_sequence'], $index));
      }
    }
    if (! Schema::hasTable('wbcms_revision_components')) {
      Schema::create('wbcms_revision_components', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('page_id')->nullable()->constrained('wbcms_pages', indexName: 'rev_part_page')->cascadeOnDelete();
        $table->foreignId('shared_slot_id')->nullable()->constrained('wbcms_shared_slots', indexName: 'rev_part_shared')->cascadeOnDelete();
        $table->char('identity_key', 64);
        $table->char('content_hash', 64);
        $table->string('kind', 16);
        $table->string('record_family', 64)->nullable();
        $table->unsignedBigInteger('payload_bytes');
        SettingScalar::columns($table, 'value', 'variant');
        $table->unique(['page_id', 'identity_key', 'content_hash'], 'rev_part_page_content');
        $table->unique(['shared_slot_id', 'identity_key', 'content_hash'], 'rev_part_shared_content');
      });
    }
    foreach (self::definitions() as $family => $fields) {
      $name = self::table($family);
      if (! Schema::hasTable($name)) {
        Schema::create($name, function (Blueprint $table) use ($family, $fields): void {
          $table->foreignId('component_id')->constrained('wbcms_revision_components', indexName: 'rev_data_'.substr(md5($family), 0, 16))->cascadeOnDelete();
          $table->primary('component_id');
          foreach ($fields as $field => $type) {
            SettingScalar::columns($table, $field, $type);
            $table->unsignedInteger($field.'_position')->nullable();
            $table->text($field.'_key')->nullable();
          }
        });
      } else {
        $columns = Schema::getColumnListing($name);
        foreach ($fields as $field => $type) {
          if (! in_array($field, $columns, true)) {
            Schema::table($name, function (Blueprint $table) use ($field, $type): void {
              SettingScalar::columns($table, $field, $type);
              $table->unsignedInteger($field.'_position')->nullable();
              $table->text($field.'_key')->nullable();
            });
          }
        }
      }
    }
    if (! Schema::hasTable('wbcms_revision_component_links')) {
      Schema::create('wbcms_revision_component_links', function (Blueprint $table): void {
        $table->foreignId('parent_id')->constrained('wbcms_revision_components', indexName: 'rev_link_parent')->cascadeOnDelete();
        $table->unsignedInteger('position');
        $table->foreignId('child_id')->constrained('wbcms_revision_components', indexName: 'rev_link_child')->restrictOnDelete();
        $table->string('key_kind', 12);
        $table->longText('key_text')->nullable();
        $table->bigInteger('key_integer')->nullable();
        $table->primary(['parent_id', 'position'], 'rev_link_identity');
      });
    }
    if (! Schema::hasTable('wbcms_revision_manifests')) {
      Schema::create('wbcms_revision_manifests', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('page_revision_id')->nullable()->unique('rev_manifest_page_unique')->constrained('wbcms_page_revisions', indexName: 'rev_manifest_page')->cascadeOnDelete();
        $table->foreignId('shared_slot_revision_id')->nullable()->unique('rev_manifest_shared_unique')->constrained('wbcms_shared_slot_revisions', indexName: 'rev_manifest_shared')->cascadeOnDelete();
        $table->foreignId('root_id')->constrained('wbcms_revision_components', indexName: 'rev_manifest_root')->restrictOnDelete();
        $table->unsignedSmallInteger('format_version')->default(1);
        $table->unsignedBigInteger('payload_bytes');
      });
    }
    foreach (['wbcms_page_revision_candidates', 'wbcms_automatic_page_adoptions'] as $table) {
      self::nullableRevisionReference($table);
    }
    foreach (RevisionRetention::MODE_KEYS as $kind => $key) {
      SystemSetting::query()->firstOrCreate(['key' => $key], ['value' => $fresh ? RevisionRetention::COUNT : RevisionRetention::LEGACY]);
      if ($fresh) {
        $limitKey = $kind === 'page' ? SystemSettings::CLEANUP_KEEP_LATEST_PAGE_REVISIONS : SystemSettings::CLEANUP_KEEP_LATEST_SHARED_SLOT_REVISIONS;
        SystemSetting::query()->firstOrCreate(['key' => $limitKey], ['value' => '3']);
      }
    }
    app(RevisionGraphStore::class)->clear();
  }

  private static function nullableRevisionReference(string $table): void
  {
    if (! Schema::hasTable($table)) {
      return;
    }
    foreach (Schema::getForeignKeys($table) as $foreign) {
      if ($foreign['columns'] === ['page_revision_id']) {
        if (strtolower($foreign['on_delete']) === 'set null') {
          return;
        }
        $key = Schema::getConnection()->getDriverName() === 'sqlite' ? ['page_revision_id'] : $foreign['name'];
        Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropForeign($key));
      }
    }
    Schema::table($table, fn (Blueprint $blueprint) => $blueprint->unsignedBigInteger('page_revision_id')->nullable()->change());
    Schema::table($table, fn (Blueprint $blueprint) => $blueprint->foreign('page_revision_id', $table === 'wbcms_page_revision_candidates' ? 'rev_candidate_source' : 'rev_adoption_source')->references('id')->on('wbcms_page_revisions')->nullOnDelete());
  }
}

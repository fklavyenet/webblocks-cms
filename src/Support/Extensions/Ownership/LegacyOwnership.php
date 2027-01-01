<?php

namespace WebBlocks\Cms\Support\Extensions\Ownership;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use WebBlocks\Cms\Support\Plugins\PluginDefinition;

/** Backfill only native identities and facts local to this installation. Never boot historical code. */
final class LegacyOwnership
{
  public static function backfill(): void
  {
    if (Schema::hasTable('wbcms_theme_versions')) {
      foreach (DB::table('wbcms_theme_versions')->get(['id', 'handle', 'version', 'checksum']) as $row) {
        OwnershipLedger::native('theme', $row->handle, $row->version, $row->checksum, (string) $row->id);
      }
      if (Schema::hasTable('wbcms_site_theme_changes')) {
        foreach (DB::table('wbcms_site_theme_changes')->whereNotNull('theme_version_id')->distinct()->get(['theme_version_id', 'site_id']) as $change) {
          OwnershipLedger::bindTheme($change->theme_version_id, $change->site_id);
        }
      }
    }
    if (Schema::hasTable('wbcms_native_language_packs')) {
      foreach (DB::table('wbcms_native_language_packs')->get(['code', 'release_version', 'source_version', 'checksum']) as $row) {
        OwnershipLedger::native('language', $row->code, $row->release_version ?: $row->source_version, $row->checksum, $row->code);
      }
    }
    if (! Schema::hasTable('wbcms_plugin_lifecycles')) {
      return;
    }
    $tables = Schema::getTableListing(null, false);
    $history = DB::table('wbcms_plugin_lifecycles')->where('root_hash', OwnershipLedger::root('plugin'))
      ->orderBy('id')->get(['handle', 'version', 'enabled_version',
        ...(Schema::hasColumn('wbcms_plugin_lifecycles', 'package_digest') ? ['package_digest'] : []),
      ])->groupBy('handle');
    foreach ($history as $handle => $rows) {
      $handle = (string) $handle;
      if (! PluginDefinition::isValidHandle($handle) || strlen($handle) > 190) {
        continue;
      }
      $enabled = $rows->firstWhere('version', '')?->enabled_version;
      $versions = $rows->filter(fn ($row) => $row->version !== '' && strlen($row->version) <= 190);
      if ($versions->isEmpty()) {
        $versions = [(object) ['version' => $enabled ?: 'unknown']];
      }
      foreach ($versions as $row) {
        DB::transaction(function () use ($handle, $row, $tables, $enabled): void {
          if (OwnershipLedger::installs('plugin', $handle)->where('version', $row->version)->where('status', '<>', 'archive')->exists()) {
            return;
          }
          $item = OwnershipLedger::begin('plugin', $handle, $row->version, null, 'legacy');
          OwnershipLedger::step($item->operation, 'lifecycle', $handle, $enabled === $row->version ? 'enabled' : 'unknown',
            observed: $row->package_digest ?? null);
          $prefix = str_replace('-', '_', $handle).'_';
          foreach ($tables as $table) {
            if (str_starts_with($table, $prefix) && ! str_starts_with($table, 'wbcms_') && preg_match('/\A[a-z][a-z0-9_]{0,63}\z/', $table)) {
              OwnershipLedger::observe($item, ['id' => 'legacy:'.$table, 'type' => 'table'], $table, 'candidate');
            }
          }
          if (Schema::hasTable('wbcms_plugin_block_owners')) {
            foreach (DB::table('wbcms_plugin_block_owners')->where('plugin_handle', $handle)->where('plugin_version', $row->version)->get() as $block) {
              if (preg_match('/\A[a-zA-Z0-9:_.-]{1,190}\z/', $block->block_handle)) {
                OwnershipLedger::observe($item, ['id' => 'block:'.$block->block_type_id, 'type' => 'block'], $block->block_handle,
                  'reference', ['block_type' => $block->block_type_id]);
              }
            }
          }
          OwnershipLedger::finish($item, 'legacy');
        });
      }
    }
  }
}

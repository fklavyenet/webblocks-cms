<?php

namespace WebBlocks\Cms\Support\Plugins;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use WebBlocks\Cms\Models\CmsApiToken;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\Site;

/** Read actual constraint actions even when the owning package is no longer installed. */
final class PluginReferences
{
  private const TABLES = [
    'webblocks-memberships' => ['billing_plans', 'members', 'memberships', 'packages', 'subscriptions'],
    'webblocks-commerce' => ['connections', 'carts', 'orders', 'products', 'product_translations'],
    'webblocks-redirect-manager' => ['redirects'],
    'webblocks-quiztem' => ['pages'],
    'herne-hosting-catalog' => ['checks', 'connections', 'panels'],
  ];

  public static function site(Site $site): array
  {
    return self::inspect(['wbcms_sites' => [$site->id],
      'wbcms_pages' => Page::query()->where('site_id', $site->id)->select('id')]);
  }

  public static function deleteToken(CmsApiToken $token, bool $personal = false): array
  {
    return DB::transaction(function () use ($token, $personal): array {
      $locked = CmsApiToken::query()->lockForUpdate()->findOrFail($token->id);
      if ($personal) {
        abort_unless($locked->isPersonal() && (int) $locked->created_by_user_id === (int) request()->user()->id, 404);
      }
      $report = self::inspect(['wbcms_cms_api_tokens' => [$locked->id]]);
      if ($report['blockers']) {
        return $personal ? [__('webblocks-cms::plugin-removal.token')] : $report['blockers'];
      }
      $locked->delete();

      return [];
    });
  }

  private static function inspect(array $targets): array
  {
    $blockers = $warnings = [];
    $tables = Schema::getTableListing(null, false);
    $prefix = DB::connection()->getTablePrefix();
    foreach (self::TABLES as $handle => $suffixes) {
      foreach ($suffixes as $suffix) {
        $table = str_replace('-', '_', $handle).'_'.$suffix;
        if (! in_array($prefix.$table, $tables, true)) {
          continue;
        }
        foreach (Schema::getForeignKeys($table) as $fk) {
          // Locale and media records survive site deletion. Their references are unaffected.
          $target = $fk['foreign_table'];
          if ($prefix !== '' && str_starts_with($target, $prefix)) {
            $target = substr($target, strlen($prefix));
          }
          if (! isset($targets[$target]) || $fk['foreign_columns'] !== ['id'] || count($fk['columns']) !== 1) {
            continue;
          }
          $column = $fk['columns'][0];
          $count = DB::table($table)->whereIn($column, $targets[$target])->count();
          if (! $count) {
            continue;
          }
          $action = match (strtolower($fk['on_delete'])) {
            'cascade' => 'cascade', 'set null' => 'detach', default => 'restrict',
          };
          $message = __('webblocks-cms::plugin-removal.'.$action, [
            'package' => $handle, 'count' => $count, 'field' => $suffix.'.'.$column,
          ]);
          if ($action === 'restrict') {
            $blockers[] = $message;
          } else {
            $warnings[] = $message;
          }
        }
      }
    }

    return compact('blockers', 'warnings');
  }
}

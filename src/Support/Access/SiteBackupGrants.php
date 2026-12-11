<?php

namespace WebBlocks\Cms\Support\Access;

use Illuminate\Support\Facades\DB;

/** One-time grants for standard site roles; later revocations are never re-added. */
final class SiteBackupGrants
{
  public function migrate(): void
  {
    DB::transaction(function (): void {
      DB::table('wbcms_acl_locks')->where('id', 1)->lockForUpdate()->first();
      if (DB::table('wbcms_acl_locks')->where('id', 3)->exists()) {
        return;
      }
      foreach (DB::table('wbcms_acl_roles')->where('is_protected', true)->whereIn('handle', ['site_admin', 'editor'])->pluck('id') as $id) {
        $changed = 0;
        foreach (['cms.site-backups.read', 'cms.site-backups.create'] as $permission) {
          $changed += DB::table('wbcms_acl_role_permissions')->insertOrIgnore(['role_id' => $id, 'permission' => $permission]);
        }
        if ($changed > 0) {
          DB::table('wbcms_acl_roles')->where('id', $id)->increment('version', 1, ['updated_at' => now()]);
        }
      }
      DB::table('wbcms_acl_locks')->insert(['id' => 3]);
    });
  }
}

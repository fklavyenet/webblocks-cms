<?php

namespace WebBlocks\Cms\Support\Access;

use Illuminate\Support\Facades\DB;

/** Adopt design grants once, without re-granting later revocations. */
final class AppearanceGrants
{
  public function migrate(): void
  {
    DB::transaction(function (): void {
      DB::table('wbcms_acl_locks')->where('id', 1)->lockForUpdate()->first();
      if (DB::table('wbcms_acl_locks')->where('id', 4)->exists()) {
        return;
      }
      foreach (DB::table('wbcms_acl_roles')->get() as $role) {
        $standard = $role->is_protected && in_array($role->handle, ['site_admin', 'editor'], true);
        $grants = DB::table('wbcms_acl_role_permissions')->where('role_id', $role->id)->pluck('permission');
        $changed = 0;
        foreach (['read', 'update'] as $action) {
          if ($standard || $grants->contains('cms.site-settings.'.$action)) {
            $changed += DB::table('wbcms_acl_role_permissions')->insertOrIgnore(['role_id' => $role->id, 'permission' => 'cms.appearance.'.$action]);
          }
        }
        if ($changed > 0) {
          DB::table('wbcms_acl_roles')->where('id', $role->id)->increment('version', 1, ['updated_at' => now()]);
        }
      }
      DB::table('wbcms_acl_locks')->insert(['id' => 4]);
    });
  }
}

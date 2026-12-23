<?php

namespace WebBlocks\Cms\Policies;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Models\JobRun;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Access\CmsAuthorization;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenCapabilities;
use WebBlocks\Cms\Support\Revisions\RevisionMaintenance;

final class RevisionMaintenancePolicy
{
  public function scope(Request $request, string $type, ?int $siteId): bool
  {
    $token = $request->attributes->get('cms_api_token');
    if ($token && ! app(CmsApiTokenCapabilities::class)->has($token, CmsApiTokenCapabilities::CONTENT_HISTORY_DELETE)) {
      return false;
    }
    $user = $token?->creator ?? $request->user();
    if (! $user || ! $user->is_active) {
      return false;
    }
    $acl = app(CmsAuthorization::class);
    $allowed = $token?->allowed_site_ids;
    if ($type === 'installation') {
      return $acl->isSuperAdmin($user) && ($token === null || $allowed === null);
    }

    return $siteId !== null && Site::query()->whereKey($siteId)->exists()
      && ($allowed === null || in_array($siteId, array_map('intval', $allowed), true))
      && $acl->allows($user, 'cms.revisions.delete', $siteId);
  }

  public function run(Request $request, JobRun $run): bool
  {
    if ($run->job_key !== RevisionMaintenance::JOB) {
      return false;
    }
    $scope = DB::table('wbcms_revision_maintenance')->where('run_id', $run->id)->first();
    if ($scope !== null && $scope->scope_type !== 'installation' && ! Site::query()->whereKey($scope->site_id)->exists()) {
      // Only installation authority may close orphaned work; its stored scope stays unchanged.
      return $this->scope($request, 'installation', null);
    }

    return $scope !== null && $this->scope($request, $scope->scope_type, $scope->site_id === null ? null : (int) $scope->site_id);
  }
}

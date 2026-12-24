<?php

namespace WebBlocks\Cms\Actions\System;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use WebBlocks\Cms\Models\AdminUpdateOperation;
use WebBlocks\Cms\Support\System\Updates\AdminUpdateLauncher;
use WebBlocks\Cms\Support\System\Updates\CmsChainAdmission;
use WebBlocks\Cms\Support\System\Updates\CmsPublisherClientConfigurator;
use WebBlocks\Cms\Support\System\Updates\DependencyAuditResult;
use WebBlocks\Cms\Support\System\Updates\DependencyAuditStore;
use WebBlocks\Cms\Support\System\Updates\DependencyInventory;
use WebBlocks\Cms\Support\Updates\Client\Updates\SystemUpdater;
use WebBlocks\Cms\Support\Updates\CmsUpdateMaintenance;
use WebBlocks\Cms\Support\WebBlocks;

class StartDependencySecurityUpdate
{
  public function execute(?int $actorId, bool $background = true): AdminUpdateOperation
  {
    app(CmsPublisherClientConfigurator::class)->configure();
    app(CmsPublisherClientConfigurator::class)->assertUpdatesEnabled();
    app(DependencyAuditStore::class)->assertReady();
    $lock = Cache::lock('system-updates:admission', 30);
    if (! $lock->get()) {
      throw DependencyAuditResult::unverified();
    }
    try {
      app(CmsChainAdmission::class)->assertAllowed();
      if (app(SystemUpdater::class)->isLocked()) {
        throw DependencyAuditResult::unverified();
      }
      if (CmsUpdateMaintenance::active() || glob(base_path('.publisher-recovery-*')) !== []) {
        throw DependencyAuditResult::unverified();
      }
      $operation = AdminUpdateOperation::create([
        'id' => (string) Str::uuid(), 'user_id' => $actorId, 'operation_kind' => 'dependencies',
        'from_version' => WebBlocks::version(), 'target_version' => WebBlocks::version(),
        'checksum_sha256' => null, 'input_fingerprint' => DependencyInventory::fingerprint(base_path()),
        'status' => 'queued', 'started_at' => now(),
      ]);
      if ($background) {
        try {
          app(AdminUpdateLauncher::class)->launch($operation->id);
        } catch (\Throwable $failure) {
          $operation->update(['status' => 'failed', 'finished_at' => now()]);
          throw $failure;
        }
      }

      return $operation;
    } finally {
      $lock->release();
    }
  }
}

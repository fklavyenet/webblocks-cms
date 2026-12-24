<?php

namespace WebBlocks\Cms\Support\System\Updates;

use Illuminate\Support\Facades\Schema;

/** Transient audit adapter. Legacy rows are read only by the adoption verifier. */
class DependencyAuditStore
{
  public function assertReady(): void
  {
    foreach ([
      'wbcms_system_update_runs' => ['operation_kind'],
      'wbcms_admin_update_operations' => ['operation_kind', 'input_fingerprint', 'dependency_snapshot_state', 'dependency_original_manifest_sha256', 'dependency_original_lock_sha256', 'dependency_original_installed_sha256', 'dependency_original_vendor_sha256'],
    ] as $table => $columns) {
      if (! Schema::hasTable($table) || ! Schema::hasColumns($table, $columns)) {
        throw new DependencySecurityException(__('webblocks-cms::dependency_security.schema_required'));
      }
    }
  }

  public function check(string $stage, string $root, bool $locked = true): array
  {
    $this->assertReady();

    return [app(DependencySecurityAudit::class)->check($root, $locked)];
  }
}

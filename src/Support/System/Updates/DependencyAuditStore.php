<?php

namespace WebBlocks\Cms\Support\System\Updates;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DependencyAuditStore
{
  public function assertReady(): void
  {
    foreach ([
      'wbcms_dependency_checks' => ['operation_id', 'system_update_run_id', 'stage', 'scope', 'status', 'failure_code', 'composer_sha256', 'manifest_sha256', 'lock_sha256', 'inventory_sha256', 'actor_type', 'actor_id', 'reason', 'finding_count', 'abandoned_count', 'checked_at'],
      'wbcms_dependency_findings' => ['check_id', 'package_name', 'package_version', 'scope', 'advisory_id', 'finding_kind', 'severity', 'affected_versions'],
      'wbcms_dependency_changes' => ['check_id', 'package_name', 'scope', 'from_version', 'to_version', 'reason'],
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
    try {
      $result = app(DependencySecurityAudit::class)->check($root, $locked);
    } catch (\Throwable $failure) {
      $this->save($stage, $root, $locked, null, $failure instanceof DependencySecurityException ? $failure->reasonCode : 'audit_incomplete');
      throw $failure;
    }

    return [$result, $this->save($stage, $root, $locked, $result)];
  }

  private function save(string $stage, string $root, bool $locked, ?DependencyAuditResult $result, ?string $failureCode = null): int
  {
    return DB::transaction(function () use ($stage, $root, $locked, $result, $failureCode): int {
      $id = DB::table('wbcms_dependency_checks')->insertGetId([
        'operation_id' => app(CmsUpdateAdmissionContext::class)->operationId,
        'system_update_run_id' => app(DependencySecurityContext::class)->runId,
        'stage' => $stage, 'scope' => $locked ? 'lock' : 'installed',
        'status' => $result === null ? 'unverified' : ($result->findings === [] ? 'clean' : 'issues'),
        'failure_code' => $failureCode,
        'composer_version' => $result?->composerVersion,
        'composer_sha256' => app(DependencySecurityContext::class)->toolHash,
        'manifest_sha256' => hash_file('sha256', $root.'/composer.json'),
        'lock_sha256' => hash_file('sha256', $root.'/composer.lock'),
        'inventory_sha256' => is_file($root.'/vendor/composer/installed.json') ? hash_file('sha256', $root.'/vendor/composer/installed.json') : null,
        'finding_count' => count($result?->findings ?? []),
        'abandoned_count' => count($result?->abandoned ?? []), 'checked_at' => now(),
      ]);
      foreach ($result?->findings ?? [] as $finding) {
        DB::table('wbcms_dependency_findings')->insert([
          'check_id' => $id, 'package_name' => $finding['package'], 'package_version' => $finding['version'],
          'scope' => $finding['scope'], 'advisory_id' => $finding['advisory_id'],
          'severity' => $finding['severity'], 'affected_versions' => $finding['affected_versions'],
        ]);
      }
      if ($result?->abandoned !== null && $result->abandoned !== []) {
        $packages = DependencyInventory::lock($root);
        foreach ($result->abandoned as $name) {
          DB::table('wbcms_dependency_findings')->insert([
            'check_id' => $id, 'package_name' => $name, 'package_version' => $packages[$name]['version'],
            'scope' => $packages[$name]['scope'], 'advisory_id' => '', 'finding_kind' => 'abandoned',
            'severity' => 'unknown', 'affected_versions' => '',
          ]);
        }
      }

      return $id;
    });
  }

  public function changes(int $id, array $before, array $after, array $securityTargets): void
  {
    foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $name) {
      $left = $before[$name] ?? null;
      $right = $after[$name] ?? null;
      if ($left === $right) {
        continue;
      }
      DB::table('wbcms_dependency_changes')->insert([
        'check_id' => $id, 'package_name' => $name, 'scope' => ($right ?? $left)['scope'],
        'from_version' => $left['version'] ?? null, 'to_version' => $right['version'] ?? null,
        'reason' => $name === CmsPublisherComposerPlan::PACKAGE ? 'cms' : (in_array($name, $securityTargets, true) ? 'security' : 'required'),
      ]);
    }
  }
}

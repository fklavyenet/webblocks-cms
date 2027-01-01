<?php

namespace WebBlocks\Cms\Support\Jobs;

use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Models\JobRun;
use WebBlocks\Cms\Support\InternalContentApi\NativeManagementResponse;
use WebBlocks\Cms\Support\Revisions\RevisionMaintenance;
use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;

/** Read-only presentation of one authorized run; never advances work. */
final class JobProgress
{
  public static function payload(JobRun $run): array
  {
    $locale = app(AdminLocaleResolver::class)->locale();

    $extra = [];
    $message = self::stateLabel($run, $locale);
    if ($run->job_key === RevisionMaintenance::JOB && ($scope = DB::table('wbcms_revision_maintenance')->where('run_id', $run->id)->first())) {
      $extra = ['phase_label' => trans('webblocks-cms::revision-storage.working', ['count' => $scope->deleted_revisions, 'converted' => $scope->converted_revisions], $locale),
        'deleted_revisions' => (int) $scope->deleted_revisions, 'converted_revisions' => (int) $scope->converted_revisions];
      if ($run->state === 'complete') {
        $message = trans('webblocks-cms::revision-storage.completed', ['count' => $scope->deleted_revisions, 'converted' => $scope->converted_revisions], $locale);
      }
    }

    return [...$extra, 'run_id' => $run->id, 'subject_id' => $run->subject_id, 'state' => $run->state, 'processed' => $run->processed, 'total' => $run->total,
      'requested_state' => $run->requested_state,
      'message' => $message,
      'notice' => self::notice($run, $locale),
      'pause_url' => route((NativeManagementResponse::active() ? 'internal-content-api.' : 'admin.').'jobs.transition', $run), 'progress_url' => route((NativeManagementResponse::active() ? 'internal-content-api.' : 'admin.').'jobs.progress', $run)];
  }

  public static function notice(JobRun $run, string $locale): ?string
  {
    if ($run->job_key === RevisionMaintenance::JOB) {
      if ($run->reason === 'revision_preview_expired') {
        return trans('webblocks-cms::revision-storage.resume_preview', [], $locale);
      }
    }
    $key = match ($run->reason) {
      'partial' => 'seo_workspace.incomplete', 'stale' => 'seo.stale_report',
      'plugin_disabled' => 'plugin-removal.retired',
      'policy_changed' => 'jobs.policy_changed', 'manual_limit' => 'jobs.manual_limit',
      'busy', 'policy_disabled', 'nothing_to_do' => 'maintenance_workspace.outcomes.'.$run->reason,
      null => null, default => 'jobs.error',
    };

    return $key ? trans('webblocks-cms::'.$key, [], $locale) : null;
  }

  public static function progressLabel(JobRun $run, string $locale): string
  {
    if (in_array($run->reason, ['busy', 'policy_disabled', 'nothing_to_do'], true)) {
      return '—';
    }
    if ($run->total === null) {
      return in_array($run->state, ['queued', 'running'], true) ? trans('webblocks-cms::jobs.preparing', [], $locale) : '—';
    }

    return $run->processed.' / '.$run->total;
  }

  public static function stateLabel(JobRun $run, string $locale): string
  {
    $key = in_array($run->reason, ['busy', 'policy_disabled', 'nothing_to_do'], true)
      ? 'maintenance_workspace.result_states.'.$run->reason : 'jobs.states.'.$run->state;

    return trans('webblocks-cms::'.$key, [], $locale);
  }
}

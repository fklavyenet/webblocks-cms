<?php

namespace WebBlocks\Cms\Support\Jobs;

use WebBlocks\Cms\Models\JobRun;
use WebBlocks\Cms\Support\InternalContentApi\NativeManagementResponse;
use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;

/** Read-only presentation of one authorized run; never advances work. */
final class JobProgress
{
  public static function payload(JobRun $run): array
  {
    $locale = app(AdminLocaleResolver::class)->locale();

    return ['run_id' => $run->id, 'subject_id' => $run->subject_id, 'state' => $run->state, 'processed' => $run->processed, 'total' => $run->total,
      'requested_state' => $run->requested_state,
      'message' => self::stateLabel($run, $locale),
      'notice' => self::notice($run, $locale),
      'pause_url' => route((NativeManagementResponse::active() ? 'internal-content-api.' : 'admin.').'jobs.transition', $run), 'progress_url' => route((NativeManagementResponse::active() ? 'internal-content-api.' : 'admin.').'jobs.progress', $run)];
  }

  public static function notice(JobRun $run, string $locale): ?string
  {
    $key = match ($run->reason) {
      'partial' => 'seo_workspace.incomplete', 'stale' => 'seo.stale_report',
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

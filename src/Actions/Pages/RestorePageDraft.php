<?php

namespace WebBlocks\Cms\Actions\Pages;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use WebBlocks\Cms\Models\CmsApiToken;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Policies\PageDraftRestorePolicy;
use WebBlocks\Cms\Support\Pages\PageRevisionManager;
use WebBlocks\Cms\Support\Pages\PageWorkflowManager;

final class RestorePageDraft
{
  public function execute(Page $page, CmsApiToken $token): array
  {
    return DB::transaction(function () use ($page, $token): array {
      $locked = Page::query()->lockForUpdate()->findOrFail($page->id);
      $actor = app(PageDraftRestorePolicy::class)->authorize($token, $locked);
      abort_if($locked->setting('staged_update.type') === 'published_page_update', 409);
      $fromStatus = $locked->status;
      if ($fromStatus === Page::STATUS_DRAFT) {
        return ['page' => $locked, 'from_status' => $fromStatus, 'changed' => false, 'revision_id' => null];
      }
      if (! app(PageWorkflowManager::class)->transitionAuthorizedPage($locked,
        PageWorkflowManager::ACTION_RESTORE_DRAFT, $actor, source: 'internal-api')) {
        throw ValidationException::withMessages(['action' => __('webblocks-cms::admin.page_workflow.invalid_transition')]);
      }
      $revision = app(PageRevisionManager::class)->capture($locked->fresh(), $actor,
        label: __('webblocks-cms::admin.page_workflow.draft_restored'),
        reason: __('webblocks-cms::admin.page_workflow.draft_restored'),
        event: 'workflow_changed', source: 'internal-api');

      return ['page' => $locked->fresh(), 'from_status' => $fromStatus, 'changed' => true, 'revision_id' => $revision->id];
    });
  }
}

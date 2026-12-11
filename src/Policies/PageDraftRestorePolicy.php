<?php

namespace WebBlocks\Cms\Policies;

use App\Models\User;
use WebBlocks\Cms\Models\CmsApiToken;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Support\Pages\PageWorkflowManager;

final class PageDraftRestorePolicy
{
  /** System tokens retain content authority; personal tokens retain native roles. */
  public function authorize(CmsApiToken $token, Page $page): ?User
  {
    abort_if($page->isSharedSlotSourcePage() || $page->isRevisionRestoreCandidate(), 404);
    abort_unless($token->allowed_site_ids === null || in_array((int) $page->site_id, array_map('intval', $token->allowed_site_ids), true), 403);
    if (! $token->isPersonal()) {
      return null; // Never borrow a logged-in browser actor for a system token.
    }

    $actor = $token->creator;
    abort_unless($actor && $actor->is_active && $actor->canAccessAdmin() && $actor->hasSiteAccess($page->site_id), 403);
    app(PageWorkflowManager::class)->authorizeAction($page, $actor, PageWorkflowManager::ACTION_RESTORE_DRAFT);

    return $actor;
  }
}

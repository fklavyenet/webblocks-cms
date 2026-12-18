<?php

namespace WebBlocks\Cms\Support\Pages;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageSlot;
use WebBlocks\Cms\Policies\CmsResourcePolicy;
use WebBlocks\Cms\Support\Access\CmsAuthorization;
use WebBlocks\Cms\Support\Audit\CurrentActorResolver;
use WebBlocks\Cms\Support\Contact\ContactConsentRequirements;

class PageWorkflowManager
{
  public function __construct(
    private readonly CurrentActorResolver $currentActorResolver,
  ) {}

  public const ACTION_SUBMIT_REVIEW = 'submit_review';

  public const ACTION_PUBLISH = 'publish';

  public const ACTION_RESTORE_DRAFT = 'restore_draft';

  public const ACTION_ARCHIVE = 'archive';

  public function allowedStatuses(): array
  {
    return Page::workflowStatuses();
  }

  public function canEditContent(User $user, ?Page $page = null): bool
  {
    $acl = app(CmsAuthorization::class);
    if ($acl->ready()) {
      if ($page?->isSharedSlotSourcePage()) {
      return $acl->allows($user, 'cms.shared-slots.update-content', $page->site_id);
      }

      return $acl->allows($user, 'cms.pages.'.($page && $page->status !== Page::STATUS_DRAFT ? 'update-live' : 'update-draft'), $page?->site_id);
    }
    if ($page === null) {
    return true;
    }

    return $user->isSuperAdmin() || $user->isSiteAdmin() || ($user->isEditor() && $page->status === Page::STATUS_DRAFT);
  }

  public function workflowActionsFor(User $user, Page $page): array
  {
    $actions = [];

    foreach ([
      self::ACTION_SUBMIT_REVIEW,
      self::ACTION_PUBLISH,
      self::ACTION_RESTORE_DRAFT,
      self::ACTION_ARCHIVE,
    ] as $action) {
      if ($this->canRunAction($user, $page, $action)) {
        $actions[] = $this->actionDefinition($action);
      }
    }

    return $actions;
  }

  public function apply(Page $page, User $user, string $action, bool $includePageOwnedBlocks = false): string
  {
    $normalizedAction = trim($action);

    if (! in_array($normalizedAction, array_column($this->actionDefinitions(), 'value'), true)) {
      throw ValidationException::withMessages([
        'action' => __('webblocks-cms::admin.page_workflow.invalid_action'),
      ]);
    }

    $this->authorizeAction($page, $user, $normalizedAction);

    if (! $this->transitionAuthorizedPage($page, $normalizedAction, $user, includePageOwnedBlocks: $includePageOwnedBlocks)) {
      throw ValidationException::withMessages([
        'action' => __('webblocks-cms::admin.page_workflow.invalid_transition'),
      ]);
    }

    return match ($normalizedAction) {
      self::ACTION_SUBMIT_REVIEW => __('webblocks-cms::admin.page_workflow.review_submitted'),
      self::ACTION_PUBLISH => __('webblocks-cms::admin.page_workflow.published'),
      self::ACTION_RESTORE_DRAFT => __('webblocks-cms::admin.page_workflow.draft_restored'),
      self::ACTION_ARCHIVE => __('webblocks-cms::admin.page_workflow.archived'),
    };
  }

  public function authorizeAction(Page $page, User $user, string $action): void
  {
    abort_unless($this->roleAllowsAction($user, $action, $page), 403, __('webblocks-cms::admin.page_workflow.action_forbidden'));
  }

  public function canRunAction(User $user, Page $page, string $action): bool
  {
    return $this->roleAllowsAction($user, $action, $page) && $this->statusAllowsAction($page, $action);
  }

  /** Apply a transition to a locked page after the caller authorizes the action. */
  public function transitionAuthorizedPage(
    Page $page,
    string $action,
    ?User $user = null,
    ?string $source = null,
    bool $allowRepeat = false,
    bool $includePageOwnedBlocks = false,
  ): bool {
    $status = match ($action) {
      self::ACTION_SUBMIT_REVIEW => Page::STATUS_IN_REVIEW,
      self::ACTION_PUBLISH => Page::STATUS_PUBLISHED,
      self::ACTION_RESTORE_DRAFT => Page::STATUS_DRAFT,
      self::ACTION_ARCHIVE => Page::STATUS_ARCHIVED,
      default => null,
    };

    if ($status === null || (! $this->statusAllowsAction($page, $action) && ! ($allowRepeat && $status === $page->status))) {
      return false;
    }

    if ($status === Page::STATUS_PUBLISHED) {
      PageSlot::assertMainForPublication($page);
      app(ContactConsentRequirements::class)->assertPage($page, $includePageOwnedBlocks);
    }
    if ($status === $page->status) {
      return true;
    }

    $actor = $this->currentActorResolver->resolve($user, $source);
    $attributes = [
      'status' => $status,
      'review_requested_at' => $status === Page::STATUS_IN_REVIEW ? now() : null,
      'updated_by_user_id' => $actor['user_id'],
    ];

    if ($status !== Page::STATUS_ARCHIVED) {
      $attributes['published_at'] = $status === Page::STATUS_PUBLISHED ? now() : null;
    }

    if ($status === Page::STATUS_IN_REVIEW) {
      $attributes['review_requested_by_user_id'] = $actor['user_id'];
    }

    if ($status === Page::STATUS_PUBLISHED) {
      $attributes['published_by_user_id'] = $actor['user_id'];
    }

    if ($status === Page::STATUS_ARCHIVED) {
      $attributes['archived_by_user_id'] = $actor['user_id'];
    }

    $page->forceFill($attributes)->save();

    return true;
  }

  private function roleAllowsAction(User $user, string $action, Page $page): bool
  {
    $acl = app(CmsAuthorization::class);
    if ($acl->ready()) {
      return $acl->allows($user, app(CmsResourcePolicy::class)->workflowPermission($page, $action), $page->site_id);
    }
    if ($user->isSuperAdmin() || $user->isSiteAdmin()) {
    return true;
    }

    return $user->isEditor() && in_array($action, [
      self::ACTION_SUBMIT_REVIEW,
      self::ACTION_RESTORE_DRAFT,
    ], true);
  }

  private function statusAllowsAction(Page $page, string $action): bool
  {
    return match ($page->status) {
      Page::STATUS_DRAFT => in_array($action, [self::ACTION_SUBMIT_REVIEW, self::ACTION_PUBLISH], true),
      Page::STATUS_IN_REVIEW => in_array($action, [self::ACTION_RESTORE_DRAFT, self::ACTION_PUBLISH, self::ACTION_ARCHIVE], true),
      Page::STATUS_PUBLISHED => in_array($action, [self::ACTION_RESTORE_DRAFT, self::ACTION_ARCHIVE], true),
      Page::STATUS_ARCHIVED => in_array($action, [self::ACTION_RESTORE_DRAFT, self::ACTION_PUBLISH], true),
      default => false,
    };
  }

  private function actionDefinition(string $action): array
  {
    return collect($this->actionDefinitions())
      ->firstWhere('value', $action);
  }

  private function actionDefinitions(): array
  {
    return [
      [
        'value' => self::ACTION_SUBMIT_REVIEW,
        'label' => __('webblocks-cms::admin.page_workflow.submit_review'),
        'class' => 'wb-btn wb-btn--outline wb-btn--neutral',
      ],
      [
        'value' => self::ACTION_PUBLISH,
        'label' => __('webblocks-cms::admin.page_workflow.publish'),
        'class' => 'wb-btn wb-btn--solid wb-btn--primary',
      ],
      [
        'value' => self::ACTION_RESTORE_DRAFT,
        'label' => __('webblocks-cms::admin.page_workflow.restore_draft'),
        'class' => 'wb-btn wb-btn--outline wb-btn--neutral',
      ],
      [
        'value' => self::ACTION_ARCHIVE,
        'label' => __('webblocks-cms::admin.page_workflow.archive'),
        'class' => 'wb-btn wb-btn--outline wb-btn--warning',
      ],
    ];
  }
}

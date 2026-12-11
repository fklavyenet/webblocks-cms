<?php

namespace WebBlocks\Cms\Actions\Pages;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Support\Audit\CurrentActorResolver;
use WebBlocks\Cms\Support\Pages\PageRevisionManager;

/** Atomic owner audit and revision for an authorized page mutation. */
final class MutatePage
{
  public function execute(Page $page, Closure $write, ?User $actor = null, string $source = 'admin', string $event = 'page_updated', ?string $label = null, ?string $reason = null): mixed
  {
    $actor = app(CurrentActorResolver::class)->resolve($actor, $source)['user'];

    return DB::transaction(function () use ($page, $write, $actor, $source, $event, $label, $reason): mixed {
      $owner = Page::query()->lockForUpdate()->findOrFail($page->id);
      $result = $write($owner);
      if ($result === false) {
        return false;
      }
      $owner->forceFill(['updated_by_user_id' => $actor?->id])->touch();
      app(PageRevisionManager::class)->capture($owner->fresh(), $actor, $label, $reason, event: $event, source: $source);

      return $result;
    });
  }
}

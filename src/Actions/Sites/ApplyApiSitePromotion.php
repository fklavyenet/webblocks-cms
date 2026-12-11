<?php

namespace WebBlocks\Cms\Actions\Sites;

use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Models\SitePromotionRecord;
use WebBlocks\Cms\Support\SitePromotion\SitePromotionApplier;
use WebBlocks\Cms\Support\SitePromotion\SitePromotionPlan;
use WebBlocks\Cms\Support\SitePromotion\SitePromotionResult;

/** A durable one-use admission; an unknown outcome is never blindly replayed. */
final class ApplyApiSitePromotion
{
  public function execute(string $token, ?int $actor): SitePromotionResult
  {
    $plan = DB::transaction(function () use ($token): SitePromotionPlan {
      $record = SitePromotionRecord::query()->where('token', $token)->lockForUpdate()->firstOrFail();
      $plan = SitePromotionPlan::fromArray($record->plan);
      abort_unless($plan->canApply(), 409);
      // Consume before side effects. A failure requires a new reviewed dry run,
      // including when the transaction committed but a later search step failed.
      $record->delete();

      return $plan;
    });

    return app(SitePromotionApplier::class)->applyPlan($plan, $actor);
  }
}

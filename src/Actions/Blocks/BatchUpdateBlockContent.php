<?php

namespace WebBlocks\Cms\Actions\Blocks;

use App\Models\User;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Support\Database\ContentVersionUpdates;
use WebBlocks\Cms\Support\Revisions\BlockMutationBatch;
use WebBlocks\Cms\Support\Search\PublicSearchIndexer;

final class BatchUpdateBlockContent
{
  /** Each patch uses the same validated write path as the single-block endpoint. */
  public function execute(Page $page, array $updates, Closure $patch, ?User $actor = null): array
  {
    return DB::transaction(function ($connection) use ($page, $updates, $patch, $actor): array {
      return app(ContentVersionUpdates::class)->during($connection, fn () => PublicSearchIndexer::coalescing(function () use ($page, $updates, $patch, $actor): array {
        // Match ordinary Shared Slot writes: lock the Shared Slot before its source page.
        if ($page->isSharedSlotSourcePage()) {
          SharedSlot::query()->lockForUpdate()->findOrFail($page->setting('shared_slot_id'));
        }
        $page = Page::query()->lockForUpdate()->findOrFail($page->id);
        $ids = array_values(array_unique(array_map('intval', array_column($updates, 'block_id'))));
        $blocks = Block::query()->where('page_id', $page->id)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        abort_unless($blocks->count() === count($ids), 404);

        return app(MutatePageBlocks::class)->execute($page, function () use ($page, $updates, $patch, $ids): array {
          return app(BlockMutationBatch::class)->during($page, function () use ($page, $updates, $patch, $ids): array {
            foreach ($updates as $index => $update) {
              $block = Block::query()->where('page_id', $page->id)->findOrFail((int) $update['block_id']);
              $response = $patch($block, $update['patch']);
              if ($response->getStatusCode() !== 200 || $response->getData(true)['ok'] !== true) {
                $data = $response->getData(true);
                $data['failed_update'] = $index;
                $response->setData($data);
                throw new HttpResponseException($response);
              }
            }

            return ['updates_applied' => count($updates), 'updated_block_ids' => $ids];
          });
        }, $actor, source: 'internal-content-api', event: 'blocks_updated', beforeEvent: 'blocks_update_started', label: 'Block batch updated', reason: 'Existing block content and translations were updated atomically.');
      }));
    });
  }
}

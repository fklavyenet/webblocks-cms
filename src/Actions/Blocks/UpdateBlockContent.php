<?php

namespace WebBlocks\Cms\Actions\Blocks;

use App\Models\User;
use Closure;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\Page;

final class UpdateBlockContent
{
  /** Channel adapters authorize and validate their payload; this owns the atomic write lifecycle. */
  public function execute(Block $block, Page $page, Closure $write, ?User $actor = null, string $source = 'admin', string $event = 'block_updated', ?string $beforeEvent = null): void
  {
    app(MutatePageBlocks::class)->execute($page, function () use ($block, $write): void {
      $locked = Block::query()->lockForUpdate()->findOrFail($block->id);
      abort_unless($locked->page_id === $block->page_id, 409);
      $write($locked);
    }, $actor, $source, $event, $beforeEvent);
    $block->refresh();
  }
}

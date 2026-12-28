<?php

namespace WebBlocks\Cms\Actions\Blocks;

use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Support\Blocks\DarkLogo;
use WebBlocks\Cms\Support\Blocks\MobileBlockMedia;

final class SetBlockImage
{
  public function execute(Block $block, string $role, ?int $mediaId): void
  {
    if (! in_array($role, [MobileBlockMedia::ROLE, DarkLogo::ROLE], true)) {
      throw new \InvalidArgumentException('Unsupported single image role.');
    }

    $relation = $block->blockMedia()->where('role', $role);

    if ($mediaId === null) {
      $relation->delete();
    } else {
      $relation->updateOrCreate(
        ['role' => $role],
        ['media_id' => $mediaId, 'position' => 0],
      );
    }

    $block->unsetRelation('blockAssets');
    $block->unsetRelation('blockMedia');
  }
}

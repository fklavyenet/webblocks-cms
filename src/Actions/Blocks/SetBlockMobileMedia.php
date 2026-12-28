<?php

namespace WebBlocks\Cms\Actions\Blocks;

use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Support\Blocks\MobileBlockMedia;

class SetBlockMobileMedia
{
  public function execute(Block $block, ?int $mediaId): void
  {
    app(SetBlockImage::class)->execute($block, MobileBlockMedia::ROLE, $mediaId);
  }
}

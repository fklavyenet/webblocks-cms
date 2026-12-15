<?php

namespace WebBlocks\Cms\Support\Plugins\Contracts;

use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\Site;

interface PluginBlockStyleSample
{
  /** Return an unsaved fixed scene. No persistence, visitor action or remote data loading. */
  public function block(Site $site, BlockType $type, string $variant): Block;
}

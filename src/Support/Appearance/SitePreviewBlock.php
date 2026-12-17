<?php

namespace WebBlocks\Cms\Support\Appearance;

use WebBlocks\Cms\Models\Block;

/** Detached published content: retain static media/text, never resolve providers. */
final class SitePreviewBlock extends Block
{
  public array $sampleSettings = [];

  public function getForeignKey()
  {
    return (new Block)->getForeignKey();
  }

  public function decodedSettings(): array
  {
    return $this->sampleSettings;
  }

  public function boundPublicValue(string $field, mixed $fallback = null): mixed
  {
    return $fallback;
  }
}

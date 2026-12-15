<?php

namespace WebBlocks\Cms\Support\Appearance;

use WebBlocks\Cms\Models\Media;

/** Local fixture, without uploads, transformation jobs or storage writes. */
final class PreviewMedia extends Media
{
  public function url(): ?string
  {
    return asset('cms/images/appearance-sample.svg');
  }

  public function transformUrl(string $variant): ?string
  {
    return $this->url();
  }

  public function responsiveCandidates(array $variants = ['content-small', 'content', 'content-large']): array
  {
    return [];
  }
}

<?php

namespace WebBlocks\Cms\Support\Appearance;

use Illuminate\Support\Collection;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Support\Applications\ApplicationDefinition;
use WebBlocks\Cms\Support\Pages\PageListItem;

/** In-memory sample data. This model is never saved and never resolves a remote provider. */
final class PreviewBlock extends Block
{
  public array $sampleSettings = [];

  public function decodedSettings(): array
  {
    return $this->sampleSettings;
  }

  public function boundPublicValue(string $field, mixed $fallback = null): mixed
  {
    return $field === 'image_source' && in_array($this->typeSlug(), ['image', 'card_media'], true)
      ? asset('cms/images/appearance-sample.svg') : $fallback;
  }

  public function publicTocHeadingBlocks(?string $localeCode = null): Collection
  {
    $heading = clone $this;
    $heading->type = 'header';
    $heading->setRelation('blockType', null);
    $heading->variant = 'h2';
    $heading->sampleSettings = ['anchor' => 'sample-heading'];

    return collect([$heading]);
  }

  public function pageListItems(): Collection
  {
    return collect([new PageListItem(-1, $this->title, '#sample', $this->content, null)]);
  }

  public function readyApplicationDefinition(): ?ApplicationDefinition
  {
    return new ApplicationDefinition('appearance-sample', __('webblocks-cms::appearance.sample_title'), null, '1.0.0', 1,
      'mount', ['element' => 'div'], [], [], [], null, 'preview', str_repeat('0', 64));
  }
}

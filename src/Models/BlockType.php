<?php

namespace WebBlocks\Cms\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use WebBlocks\Cms\Support\Blocks\CoreBlockTypeCatalogSyncer;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;
use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
use WebBlocks\Cms\Support\Translations\CmsTranslator;

class BlockType extends CmsModel
{
  use HasFactory;

  protected $fillable = [
    'name',
    'slug',
    'description',
    'category',
    'source_type',
    'is_system',
    'is_container',
    'sort_order',
    'status',
  ];

  protected function casts(): array
  {
    return [
      'is_system' => 'boolean',
      'is_container' => 'boolean',
    ];
  }

  public function blocks(): HasMany
  {
    return $this->hasMany(Block::class);
  }

  public function kindLabel(): string
  {
    return __('webblocks-cms::admin.inline_blocks.'.($this->is_system ? 'system_block' : 'content_block'));
  }

  public function displayName(?string $locale = null): string
  {
    $coreNames = app(RequestMemo::class)->remember('block-types.core-names', [], fn () => array_column(
      app(CoreBlockTypeCatalogSyncer::class)->definitions(), 'name', 'slug',
    ));

    // Installation and plugin labels remain authored data, including renamed core rows.
    if (($coreNames[$this->slug] ?? null) !== $this->name) {
      return $this->name;
    }

    return app(CmsTranslator::class)->getOrDefault(
      'block-types.'.$this->slug,
      $this->name,
      $locale ?? app(AdminLocaleResolver::class)->locale(),
    );
  }

  public function displayDescription(?string $locale = null): string
  {
    $coreDescriptions = app(RequestMemo::class)->remember('block-types.core-descriptions', [], fn () => array_column(
      app(CoreBlockTypeCatalogSyncer::class)->definitions(), 'description', 'slug',
    ));

    // Custom descriptions, including edits to core rows, remain authored data.
    if (($coreDescriptions[$this->slug] ?? null) !== $this->description) {
      return (string) $this->description;
    }

    return app(CmsTranslator::class)->getOrDefault(
      'admin.page_slot_block_picker.block_types.'.$this->slug.'.description',
      (string) $this->description,
      $locale ?? app(AdminLocaleResolver::class)->locale(),
    );
  }
}

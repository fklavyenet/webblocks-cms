<?php

namespace WebBlocks\Cms\Support\Blocks;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Support\BlockTypes\BlockSettingsSchema;

final class CardMedia
{
  public const LAYOUTS = ['none', 'top', 'header-first', 'body', 'header', 'footer', 'bottom', 'start', 'end', 'overlay'];

  public static function rules(): array
  {
    return [
      'card_media_legacy_copy' => ['bool'],
      'card_media_layout' => ['enum', self::LAYOUTS],
      'card_media_fit' => ['enum', ['contain', 'cover']],
      'card_media_aspect' => ['enum', ['natural', 'wide', '16-10', 'square', 'portrait']],
      'card_media_size' => ['enum', ['sm', 'md', 'lg']],
      'card_media_surface' => ['enum', ['default', 'muted', 'dark']],
      'card_media_focus_x' => ['int', 0, 100],
      'card_media_focus_y' => ['int', 0, 100],
      'card_media_width' => ['int', 15, 85],
      'viewer_enabled' => ['bool'],
      'viewer_group' => ['viewer_group'],
    ];
  }

  public static function layout(Block $media): string
  {
    $value = $media->setting('card_media_layout', 'top');

    return in_array($value, self::LAYOUTS, true) ? $value : 'none';
  }

  public static function card(Block $media): ?Block
  {
    $parent = $media->parent;
    if ($parent?->typeSlug() === 'card') {
      return $parent;
    }

    return in_array($parent?->typeSlug(), ['card_header', 'card_body', 'card_footer'], true)
      && $parent->parent?->typeSlug() === 'card' ? $parent->parent : null;
  }

  public static function media(Block $card): ?Block
  {
    foreach ($card->children as $child) {
      if ($child->typeSlug() === 'card_media') {
        return $child;
      }
      if (in_array($child->typeSlug(), ['card_header', 'card_body', 'card_footer'], true)) {
        $media = $child->children->first(fn (Block $item) => $item->typeSlug() === 'card_media');
        if ($media) {
          return $media;
        }
      }
    }

    return null;
  }

  public static function forRendering(Block $card): ?Block
  {
    $media = self::media($card);
    if ($media || ! $card->setting('card_media_legacy_copy', false)) {
      return $media;
    }
    $fallback = new Block(['type' => 'card_media', 'settings' => ['card_media_layout' => 'none', 'card_media_legacy_copy' => true]]);
    $fallback->setRelation('parent', $card);

    return $fallback;
  }

  public static function hasImage(Block $media): bool
  {
    $source = $media->boundPublicValue('image_source');

    return $media->media_id !== null || (is_string($source) && preg_match('/^(https?:\/\/|\/)/i', $source) === 1);
  }

  /** All transports use Block::save, so moving media and saving remain atomic. */
  public static function persist(Block $media, callable $save): bool
  {
    return DB::transaction(function () use ($media, $save): bool {
      $card = self::card($media);
      if (! $card || (int) $card->page_id !== (int) $media->page_id || (int) $card->slot_type_id !== (int) $media->slot_type_id) {
        self::fail('parent_id', 'parent_error');
      }
      Block::query()->whereKey($card->id)->lockForUpdate()->firstOrFail();
      $other = self::media($card->load('children.children'));
      if ($other && $other->id !== $media->id) {
        self::fail('parent_id', 'duplicate_error');
      }
      foreach (self::rules() as $key => $rule) {
        $value = $media->setting($key);
        $valid = true;
        BlockSettingsSchema::normalizeValue($value, $rule, $valid);
        if (! $valid) {
          self::fail($key, 'value_error');
        }
      }
      if ($card->setting('card_media_legacy_copy', false) || (! $media->exists && $card->children->every(fn (Block $child) => $child->typeSlug() === 'card_media')
        && collect([$card->title, $card->subtitle, $card->content, $card->meta])->contains(fn ($value) => trim((string) $value) !== ''))) {
        $media->settings = array_replace($media->decodedSettings(), ['card_media_legacy_copy' => true]);
        if (! $card->setting('card_media_legacy_copy', false)) {
          $card->settings = array_replace($card->decodedSettings(), ['card_media_legacy_copy' => true]);
          $card->save();
        }
      }
      if (! $media->setting('card_media_legacy_copy', false) && $card->cardUrl() !== null && ($media->url || $media->setting('viewer_enabled', false))) {
        self::fail('url', 'link_error');
      }
      $result = $save();
      self::place($media, $card);

      return $result;
    });
  }

  private static function place(Block $media, Block $card): void
  {
    $layout = self::layout($media);
    if ($layout === 'none') {
      return;
    }
    $regionType = ['header' => 'card_header', 'body' => 'card_body', 'footer' => 'card_footer'][$layout] ?? null;
    $parent = $card;
    if ($regionType) {
      $regions = $card->children()->where('type', $regionType)->get();
      if ($regions->count() > 1) {
        self::fail('card_media_layout', 'region_error');
      }
      $parent = $regions->first();
      if (! $parent) {
        $parent = Block::create([
          'page_id' => $card->page_id, 'slot_type_id' => $card->slot_type_id, 'slot' => $card->slot,
          'parent_id' => $card->id, 'type' => $regionType,
          'block_type_id' => BlockType::query()->where('slug', $regionType)->value('id'),
          'source_type' => 'static', 'status' => $card->status,
          'sort_order' => (int) $card->children()->max('sort_order') + 1,
        ]);
        $regions = $card->children()->whereKeyNot([$parent->id, $media->id])->orderBy('sort_order')->orderBy('id')->get()->all();
        $position = count($regions);
        foreach ($regions as $index => $sibling) {
          if (($regionType === 'card_header') || ($regionType === 'card_body' && $sibling->typeSlug() === 'card_footer')) {
            $position = $index;
            break;
          }
        }
        array_splice($regions, $position, 0, [$parent]);
        foreach ($regions as $index => $region) {
          $region->newQuery()->whereKey($region->id)->update(['sort_order' => $index]);
        }

      }
    }
    $siblings = $parent->children()->whereKeyNot($media->id)->orderBy('sort_order')->orderBy('id')->get();
    $position = $layout === 'bottom' ? $siblings->count() : 0;
    if ($layout === 'header-first') {
      foreach ($siblings as $index => $sibling) {
        if ($sibling->typeSlug() === 'card_header') {
          $position = $index + 1;
        }
      }
    }
    $ordered = $siblings->all();
    array_splice($ordered, $position, 0, [$media]);
    foreach ($ordered as $index => $sibling) {
      // sort_order is unsigned on MySQL. Never use negative or sentinel positions.
      $sibling->newQuery()->whereKey($sibling->id)->update(['sort_order' => $index]);
    }
    $media->parent_id = $parent->id;
    $media->sort_order = $position;
    $media->newQuery()->whereKey($media->id)->update(['parent_id' => $media->parent_id]);
    $media->syncOriginalAttributes(['parent_id', 'sort_order']);
    $media->unsetRelation('parent');
  }

  public static function frameClass(Block $media): string
  {
    $classes = ['wb-card-media', 'wb-card-media--frame'];
    foreach (['fit' => 'contain', 'aspect' => 'wide', 'surface' => 'default'] as $key => $default) {
      $value = $media->setting('card_media_'.$key, $default);
      if ($value !== 'default' && in_array($value, self::rules()['card_media_'.$key][1], true)) {
        $classes[] = 'wb-card-media--'.$key.'-'.$value;
      }
    }
    if (in_array(self::layout($media), ['header', 'footer'], true)) {
      $size = $media->setting('card_media_size', 'md');
      $classes[] = 'wb-card-media--size-'.(in_array($size, ['sm', 'md', 'lg'], true) ? $size : 'md');
    }

    return implode(' ', $classes);
  }

  public static function focusStyle(Block $media): string
  {
    $x = max(0, min(100, (int) $media->setting('card_media_focus_x', 50)));
    $y = max(0, min(100, (int) $media->setting('card_media_focus_y', 50)));

    return "--wb-card-media-focus-x: {$x}%; --wb-card-media-focus-y: {$y}%;";
  }

  private static function fail(string $field, string $message): never
  {
    throw ValidationException::withMessages([$field => __('webblocks-cms::card-media.'.$message)]);
  }
}

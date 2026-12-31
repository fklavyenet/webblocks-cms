<?php

namespace WebBlocks\Cms\Support\ContentSources;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Throwable;
use WebBlocks\Cms\Models\Block;

class ContentCollectionRenderer
{
  public function __construct(
    private readonly ContentSourceRegistry $sources,
    private readonly ContentSourceRuntime $runtime,
    private readonly ContentSourceEditor $editor,
  ) {}

  /** @return Collection<int, Block> */
  public function sliderSlides(Block $slider): Collection
  {
    return $this->children($slider)
      ->filter(fn (Block $child): bool => $child->typeSlug() === 'slide')
      ->values();
  }

  /** Resolve requested collections before the head and reuse the same window in the body. */
  public function paginationQuery(Collection $slots): string
  {
    $requested = [];
    foreach (request()->query() as $key => $value) {
      if (preg_match('/^wb_collection_[1-9][0-9]*_page$/D', $key)
        && is_scalar($value) && filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 2]]) !== false) {
        $requested[$key] = (int) $value;
      }
    }
    if ($requested === []) {
      return '';
    }
    $pages = [];
    foreach ($slots as $slot) {
      $this->collectPages($slot['blocks'], $requested, $pages);
    }
    ksort($pages);

    return http_build_query($pages, '', '&', PHP_QUERY_RFC3986);
  }

  private function collectPages(Collection $blocks, array $requested, array &$pages): void
  {
    foreach ($blocks as $block) {
      $key = 'wb_collection_'.$block->getKey().'_page';
      if (isset($requested[$key]) && ($block->setting('content_collection')['paginate'] ?? false) === true
        && $block->typeSlug() !== 'slider') {
        $block->setAttribute('content_source_pagination', null);
        $children = $this->children($block);
        $block->setRelation('preparedCollectionChildren', $children);
        $current = $block->getAttribute('content_source_pagination')['current_page'] ?? 1;
        if ($current === $requested[$key]) {
          $pages[$key] = $current;
        }
      } else {
        $children = $block->relationLoaded('children') ? $block->getRelation('children') : null;
      }
      if ($children instanceof Collection) {
        $this->collectPages($children, $requested, $pages);
      }
    }
  }

  /** @return Collection<int, Block> */
  public function children(Block $container): Collection
  {
    if ($container->relationLoaded('preparedCollectionChildren')) {
      $children = $container->getRelation('preparedCollectionChildren');
      $container->unsetRelation('preparedCollectionChildren');

      return $children;
    }
    $children = $container->children->values();
    $configuration = $container->setting('content_collection');

    if (! is_array($configuration)) {
      return $children;
    }

    $source = $this->sources->find(trim((string) ($configuration['source'] ?? '')));
    $templateId = (int) ($configuration['template_block_id'] ?? 0);
    $template = $children->first(fn (Block $child): bool => (int) $child->id === $templateId);
    $resolverClass = $source?->resolverClass();

    if (! $this->editor->supportsCollection($container)
      || $source?->isCollection() !== true
      || ! $template instanceof Block
      || ! $this->editor->collectionTemplateIsAllowed($container, (string) $template->typeSlug())
      || $resolverClass === null) {
      $this->runtime->previewIssue('invalid');

      return $children;
    }

    try {
      $result = app(ContentCollectionLoader::class)->load($container, $configuration, (bool) $container->getAttribute('render_preview'));
      $records = collect($result->records);
      if (($configuration['paginate'] ?? false) === true && $container->typeSlug() !== 'slider') {
        $this->setPagination($container, 'wb_collection_'.$container->getKey().'_page', $result->currentPage, $result->perPage, $result->total);
      } else {
        $container->setAttribute('content_source_pagination', null);
      }
    } catch (AuthorizationException) {
      return $children;
    } catch (Throwable $exception) {
      $this->runtime->previewIssue('unavailable');
      report($exception);

      return ($configuration['error_behavior'] ?? 'keep_template') === 'hide_template'
        ? $this->replaceTemplate($children, $template, collect(), $container, [...$configuration, 'empty_behavior' => 'hide_template'])
        : $children;
    }

    return $this->replaceTemplate($children, $template, $records, $container, $configuration);
  }

  private function replaceTemplate(Collection $children, Block $template, Collection $records, Block $container, array $configuration): Collection
  {
    if ($records->isEmpty() && ($configuration['empty_behavior'] ?? 'hide_template') === 'keep_template') {
      return $children;
    }

    $keyField = $this->sources->find((string) ($configuration['source'] ?? ''))?->contract()['record_key'] ?? 'id';

    return $children->flatMap(function (Block $child) use ($template, $records, $container, $configuration, $keyField): array {
      if ((int) $child->id !== (int) $template->id) {
        return [$child];
      }

      $occurrences = [];

      return $records
        ->map(function (array $record, int $index) use ($template, $container, $configuration, $keyField, &$occurrences): Block {
          $key = data_get($record, $keyField);
          // Legacy providers need no new field. Without an identity, only the
          // current result window/position can identify their rendered items.
          $identity = (is_string($key) && $key !== '') || is_int($key)
            ? ['key', $key]
            : ['position', $container->getAttribute('content_source_pagination')['current_page'] ?? 1, $index];
          $recordIdentity = hash('sha256', serialize($identity));
          $occurrence = $occurrences[$recordIdentity] ?? 0;
          $occurrences[$recordIdentity] = $occurrence + 1;
          $instance = hash('sha256', serialize([
            $container->getAttribute('content_source_instance'),
            $container->page_id, $container->getKey(), $template->getKey(),
            $configuration['source'] ?? '', $recordIdentity, $occurrence,
          ]));

          return $this->cloneTreeForItem($template, $record, $instance, $container);
        })
        ->all();
    })->values();
  }

  private function setPagination(Block $container, string $parameter, int $page, int $perPage, int $total): void
  {
    $lastPage = max((int) ceil($total / max($perPage, 1)), 1);
    $page = min(max($page, 1), $lastPage);
    $container->setAttribute('content_source_pagination', [
      'current_page' => $page,
      'last_page' => $lastPage,
      'previous_url' => $page > 1 ? request()->fullUrlWithQuery([$parameter => $page - 1]) : null,
      'next_url' => $page < $lastPage ? request()->fullUrlWithQuery([$parameter => $page + 1]) : null,
    ]);
  }

  private function cloneTreeForItem(Block $block, array $record, string $instance, ?Block $parent = null): Block
  {
    $clone = clone $block;
    $clone->setAttribute('content_source_item', $record);
    $clone->setAttribute('content_source_instance', $instance);

    if ($parent instanceof Block) {
      $clone->setRelation('parent', $parent);
    }

    $children = $block->relationLoaded('children') ? $block->getRelation('children') : collect();
    $clone->setRelation('children', $children
      ->map(fn (Block $child): Block => $this->cloneTreeForItem($child, $record, $instance, $clone))
      ->values());

    return $clone;
  }
}

<?php

namespace WebBlocks\Cms\Queries;

use Illuminate\Database\Eloquent\Builder;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Support\Blocks\CoreBlockTypeCatalogSyncer;

final class BlockTypeNameSearch
{
  /** Append localized core labels to an existing name/slug search group. */
  public function appendMatches(Builder $query, string $search): void
  {
    $search = mb_strtolower(trim($search));
    if ($search === '') {
      return;
    }

    foreach (app(CoreBlockTypeCatalogSyncer::class)->definitions() as $definition) {
      $type = new BlockType($definition);
      if (! str_contains(mb_strtolower($type->displayName()), $search)) {
        continue;
      }

      $query->orWhere(fn (Builder $candidate) => $candidate
        ->where('slug', $definition['slug'])
        ->where('name', $definition['name']));
    }
  }
}

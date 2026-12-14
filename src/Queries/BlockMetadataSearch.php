<?php

namespace WebBlocks\Cms\Queries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as SqlBuilder;
use Illuminate\Database\Query\JoinClause;
use WebBlocks\Cms\Support\Relational\PersistentFields;

final class BlockMetadataSearch
{
  /** Append a metadata search using the current relational text/list storage. */
  public function appendMatches(Builder $query, string $pattern): void
  {
    $model = $query->getModel();
    $owner = PersistentFields::definition($model)[0];
    $query->orWhereExists(function (SqlBuilder $metadata) use ($model, $owner, $pattern): void {
      $metadata->selectRaw('1')->from('wbcms_persistent_documents as md')
        ->join('wbcms_persistent_nodes as mn', 'mn.document_id', '=', 'md.id')
        ->leftJoin('wbcms_persistent_items as mi', function (JoinClause $join): void {
          $join->on('mi.document_id', '=', 'md.id')->on('mi.item_index', '=', 'mn.ref_index')
            ->where('mn.ref_table', 'persistent_items');
        })
        ->whereColumn('md.'.$owner, $model->qualifyColumn('id'))
        ->where('md.attribute', 'meta')
        ->where(fn (SqlBuilder $values) => $values->where('mn.value', 'like', $pattern)->orWhere('mi.value', 'like', $pattern));
    });
  }
}

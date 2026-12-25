<?php

namespace WebBlocks\Cms\Queries;

use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\SeoAudit;
use WebBlocks\Cms\Support\Seo\SeoFindingTarget;
use WebBlocks\Cms\Support\Translations\CmsTranslator;

/** One summary row per correction type; details count each page/language once. */
final class SeoAuditRepairsQuery
{
  public function run(SeoAudit $audit, array $filters, string $locale): array
  {
    $topics = collect();
    $selected = null;
    $pages = null;
    foreach (['f' => 'code', 'l' => 'state'] as $type => $column) {
      $base = app(SeoAuditTopicsQuery::class)->repairEvidence($audit, $filters, $type);
      $facts = (clone $base)->selectRaw("e.$column as topic, COUNT(DISTINCT CASE WHEN p.page_id > 0 THEN p.page_id END) as pages_count, COUNT(DISTINCT CASE WHEN p.page_id > 0 THEN p.id END) as variants, COUNT(DISTINCT CASE WHEN p.page_id = 0 THEN e.navigation_item_id END) as navigation_count")
        ->groupBy('e.'.$column)->orderBy('e.'.$column)->get();
      $requested = $filters['topic'] ?? '';
      if ($requested !== '' && ! $facts->contains('topic', $requested) && app(SeoAuditTopicsQuery::class)->repairEvidence($audit, [], $type)->where('e.'.$column, $requested)->exists()) {
        $facts->push((object) ['topic' => $requested, 'pages_count' => 0, 'variants' => 0, 'navigation_count' => 0]);
      }
      foreach ($facts as $fact) {
        $fact->label = app(CmsTranslator::class)->get('seo_summary.topics.'.$fact->topic, $locale);
        $topics->push($fact);
        if (($filters['topic'] ?? '') !== $fact->topic) {
          continue;
        }
        $selected = $fact;
        $pages = (clone $base)->where('e.'.$column, $fact->topic)
          ->select('p.id', 'p.page_id', 'p.locale', 'p.public_url')->selectRaw('MIN(e.id) as evidence_id, COUNT(DISTINCT e.block_id) as block_sources, COUNT(DISTINCT e.navigation_item_id) as navigation_sources, MIN(e.navigation_item_id) as navigation_item_id')
          ->selectRaw('CASE WHEN p.page_id = 0 THEN e.navigation_item_id ELSE 0 END as navigation_key')
          ->groupBy('p.id', 'p.page_id', 'p.locale', 'p.public_url', 'navigation_key')->orderBy('p.page_id')->orderBy('p.locale')
          ->paginate($filters['per_page'] ?? 25, ['*'], 'pages_page')->withQueryString();
        app(SeoAuditTopicsQuery::class)->namePages($pages->getCollection(), $audit->site_id);
        $models = Page::query()->where('site_id', $audit->site_id)->whereIn('id', $pages->pluck('page_id'))->get()->keyBy('id');
        foreach ($pages as $row) {
          $evidence = (clone $base)->where('e.id', $row->evidence_id)->select('e.*')->first();
          $page = $models->get($row->page_id);
          $row->action = $evidence->navigation_item_id && (int) $row->navigation_sources === 1
            ? ['href' => route('admin.navigation.edit', ['navigation' => $evidence->navigation_item_id, 'locale' => $row->locale])]
            : ($page ? app(SeoFindingTarget::class)->for($page, $row->locale, $fact->topic, (int) $row->block_sources === 1 ? $evidence->block_id : null, $evidence->origin ?? null) : null);
          if ((int) $row->page_id === 0) {
            $row->name = $evidence->text;
          }
          // Public links come from the saved evidence, never arbitrary request input.
          $row->view_href = filter_var($row->public_url, FILTER_VALIDATE_URL) && in_array(strtolower((string) parse_url($row->public_url, PHP_URL_SCHEME)), ['http', 'https'], true)
            ? $row->public_url : null;
        }
      }
    }

    return ['repair_topics' => $topics, 'repair_topic' => $selected, 'repair_pages' => $pages];
  }
}

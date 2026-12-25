<?php

namespace WebBlocks\Cms\Queries;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\NavigationItem;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\SeoAudit;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Support\Seo\SeoFindingTarget;
use WebBlocks\Cms\Support\Seo\SeoSourceVersion;
use WebBlocks\Cms\Support\Translations\CmsTranslator;

/** Read-only, source-aware projections of immutable audit evidence. */
final class SeoAuditTopicsQuery
{
  private const IDENTITY = ['evidence_type', 'topic', 'locale', 'source_kind', 'source_id', 'signature', 'location_key'];

  private const LINK_REVIEW = ['missing_page', 'unpublished_target', 'protected_target', 'wrong_locale', 'old_url', 'missing_target_translation'];

  private const LIMITATIONS = ['live_delivery', 'performance', 'scripts', 'links', 'cross_page'];

  public function run(SeoAudit $audit, array $filters, string $locale): array
  {
    $compare = $filters['compare'] ?? $audit->comparison_audit_id;
    $baseline = $compare ? SeoAudit::query()->where('site_id', $audit->site_id)->find($compare) : null;
    $eligible = $baseline && $baseline->id < $audit->id && $audit->state === 'complete'
      && $audit->content_scope === $baseline->content_scope && $audit->cms_version === $baseline->cms_version
      && hash_equals($audit->source_version, app(SeoSourceVersion::class)->current())
      && DB::table('wbcms_seo_audit_locales')->where('audit_id', $audit->id)->orderBy('locale')->pluck('locale')->all()
        === DB::table('wbcms_seo_audit_locales')->where('audit_id', $baseline->id)->orderBy('locale')->pluck('locale')->all();
    $current = $this->groups($audit->id, $filters);
    $rows = DB::query()->fromSub($current, 'c')->select('c.*')->selectRaw("'observed' as verification");
    if ($baseline) {
      $old = $this->groups($baseline->id, $filters, $audit->id);
      $rows = DB::query()->fromSub(clone $current, 'c')->leftJoinSub(clone $old, 'b', $this->identityJoin('c', 'b'))
        ->select('c.*')->selectRaw($eligible ? "CASE WHEN b.id IS NULL THEN 'new' ELSE 'persists' END as verification" : "'unverified' as verification");
      $removed = DB::query()->fromSub($old, 'b')->leftJoinSub($current, 'c', $this->identityJoin('b', 'c'))
        ->whereNull('c.id')->select('b.*')->selectRaw($eligible ? "CASE WHEN b.covered = 1 THEN 'absent' ELSE 'unverified' END as verification" : "'unverified' as verification");
      $rows->unionAll($removed);
    }
    $projected = DB::query()->fromSub($rows, 'r');
    $topics = (clone $projected)->select('topic', 'evidence_type', 'priority')->selectRaw('COUNT(*) as sources')->selectRaw('SUM(CASE WHEN audit_id = ? THEN 1 ELSE 0 END) as current_sources', [$audit->id])
      ->selectRaw("SUM(CASE WHEN verification = 'absent' THEN 1 ELSE 0 END) as absent")
      ->selectRaw("SUM(CASE WHEN verification = 'unverified' THEN 1 ELSE 0 END) as unverified")
      ->groupBy('topic', 'evidence_type', 'priority')->orderBy('priority')->orderByDesc('sources')->orderBy('topic')->get();
    $counts = [];
    foreach (['f', 'l'] as $type) {
      $code = $type === 'f' ? 'e.code' : 'e.state';
      $facts = $this->base($audit->id, $filters, $type)->selectRaw($code.' as topic, COUNT(DISTINCT CASE WHEN p.page_id > 0 THEN p.page_id END) as pages_count, COUNT(DISTINCT CASE WHEN p.page_id > 0 THEN p.id END) as variants')->groupBy($code)->get();
      foreach ($facts as $fact) {
        $counts[$type.':'.$fact->topic] = $fact;
      }
    }
    foreach ($topics as $topic) {
      $topic->pages_count = $counts[$topic->evidence_type.':'.$topic->topic]->pages_count ?? 0;
      $topic->variants = $counts[$topic->evidence_type.':'.$topic->topic]->variants ?? 0;
      $topic->message = $this->message($topic->topic, $topic->evidence_type, $locale);
    }
    $sources = $affected = $selected = null;
    if (! empty($filters['topic'])) {
      $sources = (clone $projected)->where('topic', $filters['topic'])->orderBy('verification')->orderByDesc('variants')->orderBy('locale')->orderBy('source_id')->orderBy('id')
        ->paginate($filters['per_page'] ?? 25, ['*'], 'sources_page')->withQueryString();
      $sources->through(fn ($row) => $this->describe($row, $audit, $locale));
      if (! empty($filters['source'])) {
        [$type, $id] = explode('-', $filters['source']);
        $selected = (clone $projected)->where('topic', $filters['topic'])->where('evidence_type', $type)->where('id', (int) $id)->first();
        abort_unless($selected, 404);
        $evidence = $this->matchingEvidence($selected, $filters);
        $affected = $evidence->select('p.*')->distinct()->orderBy('p.page_id')->orderBy('p.locale')->paginate($filters['per_page'] ?? 25, ['*'], 'affected_page')->withQueryString();
        $this->namePages($affected->getCollection(), $audit->site_id);
        $selected = $this->describe($selected, $audit, $locale);
      }
    }

    return ['topics' => $topics, 'sources' => $sources, 'affected_pages' => $affected, 'selected_source' => $selected,
      'comparison' => $compare ? ['audit_id' => (int) $compare, 'eligible' => (bool) $eligible] : null,
      'summary' => [
        'pages' => DB::table('wbcms_seo_audit_pages')->where('audit_id', $audit->id)->where('page_id', '>', 0)->distinct()->count('page_id'),
        'variants' => DB::table('wbcms_seo_audit_pages')->where('audit_id', $audit->id)->where('page_id', '>', 0)->count(),
        'unavailable' => DB::table('wbcms_seo_audit_pages')->where('audit_id', $audit->id)->whereIn('state', ['pending', 'partial', 'unavailable'])->count(),
      ]];
  }

  private function identityJoin(string $left, string $right): \Closure
  {
    return function ($join) use ($left, $right): void {
      foreach (self::IDENTITY as $field) {
        $join->on($left.'.'.$field, '=', $right.'.'.$field);
      }
    };
  }

  private function base(int $auditId, array $filters, string $type): Builder
  {
    $table = $type === 'f' ? 'findings' : 'links';
    $query = DB::table('wbcms_seo_audit_'.$table.' as e')->join('wbcms_seo_audit_pages as p', 'p.id', '=', 'e.audit_page_id')->where('e.audit_id', $auditId);
    foreach (['locale' => 'locale', 'page_id' => 'page_id', 'status' => 'page_status'] as $filter => $column) {
      if (isset($filters[$filter]) && $filters[$filter] !== '') {
        $query->where('p.'.$column, $filters[$filter]);
      }
    }

    return $query;
  }

  private function expressions(string $type): array
  {
    $kind = "CASE WHEN e.navigation_item_id IS NOT NULL THEN 'navigation' WHEN e.block_id IS NOT NULL THEN 'block' ".($type === 'f' ? "WHEN e.origin = 'site_head' THEN 'site_head' " : '')."ELSE 'page' END";
    $id = 'CASE WHEN e.navigation_item_id IS NOT NULL THEN e.navigation_item_id WHEN e.block_id IS NOT NULL THEN e.block_id '.($type === 'f' ? "WHEN e.origin = 'site_head' THEN 0 " : '').'ELSE p.page_id END';
    $signature = $type === 'f' ? "COALESCE(e.example, '')" : 'e.href';
    // Shared block DOM paths depend on the page layout. Unknown sources stay page-owned.
    $location = $type === 'f' ? "CASE WHEN e.block_id IS NOT NULL OR e.navigation_item_id IS NOT NULL OR e.origin = 'site_head' THEN '' ELSE COALESCE(e.target, '') END" : "COALESCE(e.suggested_url, '')";
    $collation = DB::connection()->getDriverName() === 'sqlite' ? 'BINARY' : 'utf8mb4_bin';

    return ['source_kind' => $kind, 'source_id' => $id, 'signature' => $signature.' COLLATE '.$collation, 'location_key' => $location.' COLLATE '.$collation];
  }

  private function groups(int $auditId, array $filters, ?int $coverageAuditId = null): Builder
  {
    $queries = [];
    foreach (['f', 'l'] as $type) {
      $query = $this->base($auditId, $filters, $type);
      if ($type === 'f') {
        $query->whereNotIn('e.code', self::LIMITATIONS);
        if (! empty($filters['category'])) {
          $query->where('e.category', $filters['category']);
        }
        if (! empty($filters['code'])) {
          $query->where('e.code', $filters['code']);
        }
        $topic = 'e.code';
        $priority = "CASE WHEN e.category = 'technical' THEN 1 WHEN e.category = 'not_checked' THEN 4 WHEN e.code IN ('noindex_present', 'translation_missing', 'block_translation_fallback', 'duplicate_title', 'duplicate_description', 'no_incoming_links') THEN 2 ELSE 3 END";
      } else {
        $query->whereIn('e.state', self::LINK_REVIEW);
        if (! empty($filters['link_state'])) {
          $query->where('e.state', $filters['link_state']);
        }
        if (! empty($filters['category']) || ! empty($filters['code'])) {
          $query->whereRaw('1 = 0');
        }
        $topic = 'e.state';
        $priority = '2';
      }
      $query->selectRaw("e.id, ? as evidence_type, e.audit_id, $topic as topic, $priority as priority, p.locale, p.id as audit_page_id, p.page_id", [$type]);
      foreach ($this->expressions($type) as $alias => $expression) {
        $query->selectRaw($expression.' as '.$alias);
      }
      if ($coverageAuditId) {
        $query->leftJoin('wbcms_seo_audit_pages as checked', function ($join) use ($coverageAuditId): void {
          $join->on('checked.page_id', '=', 'p.page_id')->on('checked.locale', '=', 'p.locale')->where('checked.audit_id', $coverageAuditId);
        })->selectRaw("CASE WHEN checked.state = 'complete' AND checked.page_status = p.page_status THEN 1 ELSE 0 END as covered");
      } else {
        $query->selectRaw('1 as covered');
      }
      // Project expressions before grouping so strict MySQL/MariaDB and SQLite
      // agree on the exact source identity, including case-sensitive URLs.
      $groupColumns = ['evidence_type', 'audit_id', 'topic', 'priority', 'locale', 'source_kind', 'source_id', 'signature', 'location_key'];
      $queries[] = DB::query()->fromSub($query, 'evidence')->select($groupColumns)
        ->selectRaw('MIN(id) as id, COUNT(*) as uses_count, COUNT(DISTINCT audit_page_id) as variants, COUNT(DISTINCT CASE WHEN page_id > 0 THEN page_id END) as pages_count, MIN(covered) as covered')
        ->groupBy($groupColumns);
    }

    return $queries[0]->unionAll($queries[1]);
  }

  private function matchingEvidence(object $row, array $filters): Builder
  {
    $query = $this->base($row->audit_id, $filters, $row->evidence_type)->where($row->evidence_type === 'f' ? 'e.code' : 'e.state', $row->topic)->where('p.locale', $row->locale);
    foreach ($this->expressions($row->evidence_type) as $alias => $expression) {
      $query->whereRaw('('.$expression.') = ?', [$row->$alias]);
    }

    return $query;
  }

  private function describe(object $row, SeoAudit $audit, string $locale): object
  {
    $evidence = $this->base($row->audit_id, [], $row->evidence_type)->where('e.id', $row->id)->select('e.*', 'p.page_id')->first();
    $row->message = $this->message($row->topic, $row->evidence_type, $locale);
    $row->example = $row->evidence_type === 'l' ? $evidence->href : $evidence->example;
    $row->source = $row->evidence_type.'-'.$row->id;
    $row->action = null;
    $page = $evidence->page_id ? Page::query()->where('site_id', $audit->site_id)->find($evidence->page_id) : null;
    $row->name = $page?->translationForLocale($row->locale)?->name ?: $page?->title;
    if ($evidence->navigation_item_id) {
      $item = NavigationItem::query()->where('site_id', $audit->site_id)->find($evidence->navigation_item_id);
      $row->name = $item ? ($evidence->text ?: $item->title) : null;
      $row->action = $item ? ['href' => route('admin.navigation.edit', ['navigation' => $item->id, 'locale' => $row->locale])] : null;
    } elseif ($page) {
      if (($evidence->origin ?? null) === 'site_head') {
        $row->name = $audit->site?->name;
      }
      $row->action = app(SeoFindingTarget::class)->for($page, $row->locale, $row->topic, $evidence->block_id, $evidence->origin ?? null);
      if ($evidence->block_id) {
        $block = Block::query()->with('page')->whereHas('page', fn ($query) => $query->where('site_id', $audit->site_id))->find($evidence->block_id);
        if (! $block) {
          $row->name = null;
          $row->action = null;

          return $row;
        }
        $row->name = $block?->page?->title ?: $row->name;
        if ($block?->page?->isSharedSlotSourcePage()) {
          $shared = SharedSlot::query()->where('site_id', $audit->site_id)->find($block->page->setting('shared_slot_id'));
          $row->name = $shared?->name ?: $row->name;
        }
      }
    }

    return $row;
  }

  public function namePages(Collection $rows, int $siteId): void
  {
    $pages = Page::query()->where('site_id', $siteId)->with('translations.locale')->whereIn('id', $rows->pluck('page_id')->filter()->unique())->get()->keyBy('id');
    foreach ($rows as $row) {
      $page = $pages->get($row->page_id);
      $row->available = $page !== null;
      $row->name = $page?->translations->first(fn ($translation) => $translation->locale?->code === $row->locale)?->name ?: $page?->title;
    }
  }

  private function message(string $code, string $type, string $locale): string
  {
    $namespace = $type === 'l' ? 'link_states' : (in_array($code, ['html_unavailable', 'main_content_missing', 'dynamic_content_incomplete', 'render_failed', 'links_truncated', 'navigation_truncated', 'automatic_pages'], true) ? 'not_checked' : 'findings');

    return app(CmsTranslator::class)->get('seo.'.$namespace.'.'.$code, $locale);
  }
}

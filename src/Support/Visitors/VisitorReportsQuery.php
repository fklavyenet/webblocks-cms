<?php

namespace WebBlocks\Cms\Support\Visitors;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\VisitorEvent;
use WebBlocks\Cms\Support\Access\CmsAuthorization;
use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
use WebBlocks\Cms\Support\Translations\CmsTranslator;
use WebBlocks\Cms\Support\Users\AdminAuthorization;

class VisitorReportsQuery
{
  private const DIRECT_LABEL = 'Direct / Unknown';

  private const FULL_TRACKING_MODE = 'full';

  private ?array $eventColumns = null;

  public function __construct(private readonly AdminAuthorization $authorization) {}

  public function filters(Request $request, ?User $user = null): array
  {
    $dateRange = $this->normalizeDateRange($request);
    $site = $this->normalizeSite($request->query('site'), $user);
    $locale = $this->normalizeLocale($request->query('locale'));
    $traffic = $this->normalizeTraffic($request->query('traffic'));

    return [
      'date_range' => $dateRange['preset'],
      'from' => $dateRange['from']?->toDateString(),
      'to' => $dateRange['to']?->toDateString(),
      'site' => $site,
      'locale' => $locale,
      'traffic' => $traffic,
      'range_label' => $this->rangeLabel($dateRange['preset'], $dateRange['from'], $dateRange['to']),
      'user' => $user,
    ];
  }

  public function build(array $filters): array
  {
    return $this->withEventColumns(fn () => DB::transaction(function () use ($filters): array {
      $query = $this->filteredQuery($filters);
      $summary = $this->summary(clone $query);
      $insights = $this->insights($filters, clone $query, $summary);
      foreach (['total_page_views', 'human_page_views', 'bot_page_views'] as $metric) {
        $summary[$metric] += $insights['archived'][$metric];
      }
      $supportsUtmBreakdowns = $this->supportsUtmBreakdowns();
      $locale = app(AdminLocaleResolver::class)->locale();
      $translator = app(CmsTranslator::class);
      $campaigns = [];
      foreach (['top_campaigns' => 'utm_campaign', 'source_breakdown' => 'utm_source', 'medium_breakdown' => 'utm_medium'] as $key => $column) {
        $campaigns[$key] = $supportsUtmBreakdowns
          ? $this->utmBreakdown(clone $query, $column, 10)
          : ['rows' => collect(), 'flagged_rows' => collect(), 'flagged_page_views' => 0];
      }

      return [
        'insights' => $insights,
        'summary' => $summary,
        'metric_states' => $this->metricStates($summary),
        'top_pages' => $this->topPages(clone $query),
        'top_entry_pages' => $this->topEntryPages(clone $query),
        'top_referrers' => $this->topReferrers(clone $query),
        'top_campaigns' => $campaigns['top_campaigns']['rows'],
        'source_breakdown' => $campaigns['source_breakdown']['rows'],
        'medium_breakdown' => $campaigns['medium_breakdown']['rows'],
        'campaign_quality' => $campaigns,
        'locale_summary' => $this->localeSummary(clone $query),
        'device_summary' => $this->deviceSummary(clone $query, $locale),
        'bot_summary' => collect([
          ['label' => $translator->admin('visitor_reports.human_only', $locale), 'page_views' => $summary['human_page_views']],
          ['label' => $translator->admin('visitor_reports.bots_only', $locale), 'page_views' => $summary['bot_page_views']],
        ])->map(fn ($row) => [...$row, 'share' => $summary['total_page_views'] > 0 ? round($row['page_views'] / $summary['total_page_views'] * 100, 1) : 0.0]),
      ];
    }));
  }

  public function hasEventsTable(): bool
  {
    return $this->eventColumns !== null ? $this->eventColumns !== [] : Schema::hasTable('wbcms_visitor_events');
  }

  public function utmTrackingEnabled(): bool
  {
    return (bool) config('cms.visitor_reports.utm_enabled', true);
  }

  public function supportsUtmBreakdowns(): bool
  {
    return $this->supportsColumn('utm_source') && $this->supportsColumn('utm_medium') && $this->supportsColumn('utm_campaign');
  }

  public function supportsTrackingMode(): bool
  {
    return $this->supportsColumn('tracking_mode');
  }

  public function supportsBotBreakdowns(): bool
  {
    return $this->supportsColumn('is_bot');
  }

  public function dashboardSummary(?User $user = null): array
  {
    return $this->withEventColumns(fn () => $this->buildDashboardSummary($user));
  }

  private function buildDashboardSummary(?User $user): array
  {
    $from = CarbonImmutable::today()->subDays(6)->startOfDay();
    $to = CarbonImmutable::today()->endOfDay();
    $summary = [
      'is_enabled' => (bool) config('cms.visitor_reports.enabled', true),
      'table_exists' => $this->hasEventsTable(),
      'range_label' => 'Last 7 days',
      'total_page_views' => 0,
      'unique_visitors' => 0,
      'top_page_path' => null,
      'top_page_views' => 0,
      'buckets' => collect(range(0, 6))->map(fn (int $offset): array => [
        'from' => $from->addDays($offset)->toDateString(),
        'to' => $from->addDays($offset)->toDateString(),
        'views' => 0,
      ])->all(),
    ];

    if (! $summary['is_enabled'] || ! $summary['table_exists']) {
      return $summary;
    }

    $query = $this->filteredVisitorEvents($user)
      ->whereBetween('visited_at', [$from, $to]);
    $totals = $this->summary(clone $query);
    $topPage = $this->topPages(clone $query, 1)->first();
    $daily = (clone $query)
      ->selectRaw('DATE(visited_at) as day, COUNT(*) as views')
      ->groupByRaw('DATE(visited_at)')
      ->pluck('views', 'day')
      ->map(fn ($views): int => (int) $views)
      ->all();

    if (Schema::hasTable('wbcms_visitor_daily_totals')) {
      foreach ($this->archivedQuery(['from' => $from->toDateString(), 'to' => $to->toDateString(), 'site' => 'all', 'locale' => 'all', 'traffic' => 'all', 'user' => $user])
        ->select('day')
        ->selectRaw('SUM(page_views) as views')
        ->groupBy('day')
        ->get() as $row) {
        $daily[$row->day] = (int) ($daily[$row->day] ?? 0) + (int) $row->views;
      }
    }

    $buckets = collect($summary['buckets'])->map(function (array $bucket) use ($daily): array {
      $bucket['views'] = $daily[$bucket['from']] ?? 0;

      return $bucket;
    })->all();

    return [
      ...$summary,
      'total_page_views' => $totals['total_page_views'] + $this->archivedTotals(['from' => $from->toDateString(), 'to' => $to->toDateString(), 'site' => 'all', 'locale' => 'all', 'traffic' => 'all', 'user' => $user])['total_page_views'],
      'unique_visitors' => $totals['unique_visitors'] ?? 0,
      'top_page_path' => $topPage['path'] ?? null,
      'top_page_views' => $topPage['page_views'] ?? 0,
      'buckets' => $buckets,
    ];
  }

  private function archivedQuery(array $filters): \Illuminate\Database\Query\Builder
  {
    $query = DB::table('wbcms_visitor_daily_totals')
      ->whereBetween('day', [$filters['from'], $filters['to']]);
    $user = $filters['user'] ?? null;
    if ($user && ! $user->isSuperAdmin()) {
      $query->whereIn('site_id', (app(CmsAuthorization::class)->ready() ? app(CmsAuthorization::class)->siteIds($user, 'cms.reports.read') : $user->accessibleSiteIds()));
    }

    return $query
      ->when($filters['site'] !== 'all', fn ($q) => $q->where('site_id', (int) $filters['site']))
      ->when($filters['locale'] !== 'all', fn ($q) => $q->where('locale_id', (int) $filters['locale']));
  }

  private function archivedTotals(array $filters): array
  {
    $totals = ['total_page_views' => 0, 'human_page_views' => 0, 'bot_page_views' => 0];
    if (! Schema::hasTable('wbcms_visitor_daily_totals')) {
      return $totals;
    }
    $row = $this->archivedQuery($filters)->selectRaw('SUM(page_views) as views, SUM(bot_page_views) as bots')->first();
    $totals['human_page_views'] = ($filters['traffic'] ?? 'all') === 'bots' ? 0 : (int) $row->views - (int) $row->bots;
    $totals['bot_page_views'] = ($filters['traffic'] ?? 'all') === 'human' ? 0 : (int) $row->bots;
    $totals['total_page_views'] = $totals['human_page_views'] + $totals['bot_page_views'];

    return $totals;
  }

  private function insights(array $filters, Builder $query, array $summary): array
  {
    $from = CarbonImmutable::parse($filters['from'])->startOfDay();
    $to = CarbonImmutable::parse($filters['to'])->startOfDay();
    $days = (int) $from->diffInDays($to) + 1;
    $previousFilters = [...$filters, 'from' => $from->subDays($days)->toDateString(), 'to' => $from->subDay()->toDateString()];
    $archived = $this->archivedTotals($filters);
    $previous = $this->filteredQuery($previousFilters)->count() + $this->archivedTotals($previousFilters)['total_page_views'];
    $current = $summary['total_page_views'] + $archived['total_page_views'];
    $daily = (clone $query)->selectRaw('DATE(visited_at) as day, COUNT(*) as views')
      ->groupByRaw('DATE(visited_at)')->orderBy('day')->get()->pluck('views', 'day')->all();
    if (Schema::hasTable('wbcms_visitor_daily_totals')) {
      $expression = match ($filters['traffic'] ?? 'all') {
        'human' => 'page_views - bot_page_views',
        'bots' => 'bot_page_views',
        default => 'page_views',
      };
      foreach ($this->archivedQuery($filters)->select('day')->selectRaw('SUM('.$expression.') as views')->groupBy('day')->get() as $row) {
        $daily[$row->day] = (int) ($daily[$row->day] ?? 0) + (int) $row->views;
      }
    }
    // Keep custom multi-year charts bounded, without changing report filters.
    $bucketDays = max(1, (int) ceil($days / 90));
    $buckets = [];
    for ($offset = 0; $offset < $days; $offset += $bucketDays) {
      $start = $from->addDays($offset);
      $end = $start->addDays($bucketDays - 1)->min($to);
      $buckets[] = ['from' => $start->toDateString(), 'to' => $end->toDateString(), 'views' => 0];
    }
    foreach ($daily as $day => $views) {
      $index = intdiv((int) $from->diffInDays(CarbonImmutable::parse($day)), $bucketDays);
      $buckets[$index]['views'] += (int) $views;
    }
    $lastQuery = $this->filteredVisitorEvents($filters['user'] ?? null)
      ->when($filters['site'] !== 'all', fn ($q) => $q->where('site_id', (int) $filters['site']));

    return [
      'archived' => $archived,
      'previous_from' => $previousFilters['from'],
      'previous_to' => $previousFilters['to'],
      'previous_views' => $previous,
      'change' => $previous > 0 ? round(($current - $previous) / $previous * 100, 1) : null,
      'buckets' => $buckets,
      'bucket_days' => $bucketDays,
      'coverage' => $current > 0 ? round($summary['tracked_page_views'] / $current * 100, 1) : null,
      'last_record' => $lastQuery->max('visited_at'),
      'retention' => app(VisitorReportRetention::class)->policy(),
      'includes_today' => $to->greaterThanOrEqualTo(CarbonImmutable::today()),
    ];
  }

  private function pageDetails(Builder $query, Collection $pages): array
  {
    if ($pages->isEmpty()) {
      return [];
    }
    $query->where(function (Builder $scoped) use ($pages): void {
      foreach ($pages as $page) {
        $scoped->orWhere(function (Builder $match) use ($page): void {
          $match->where('site_id', $page->site_id)->where('path', $page->path);
          $page->locale_id === null ? $match->whereNull('locale_id') : $match->where('locale_id', $page->locale_id);
        });
      }
    });
    $pageColumns = ['site_id', 'locale_id', 'path'];
    $devices = (clone $query)->select([...$pageColumns, 'device_type'])->selectRaw('COUNT(*) as page_views')
      ->groupBy([...$pageColumns, 'device_type'])->toBase()->get()->groupBy(fn ($row) => $this->pageKey($row));
    $columns = [...$pageColumns, 'referrer'];
    foreach (['referrer_host', 'referrer_type'] as $column) {
      if ($this->supportsColumn($column)) {
        $columns[] = $column;
      }
    }
    $referrers = (clone $query)->with('site.siteDomains')->select($columns)
      ->selectRaw('COUNT(*) as page_views')->groupBy($columns)->get()
      ->groupBy(fn ($row) => $this->pageKey($row));
    $details = [];
    foreach ($pages as $page) {
      $key = $this->pageKey($page);
      $deviceGroups = ($devices[$key] ?? collect())->map(fn ($row) => [
        'label' => in_array($row->device_type, ['desktop', 'mobile', 'tablet', 'bot'], true) ? $row->device_type : 'unknown',
        'views' => (int) $row->page_views,
      ]);
      $referrerGroups = ($referrers[$key] ?? collect())
        ->groupBy(fn ($row) => $this->referrerLabel($row))
        ->map(fn ($rows, $label) => ['label' => $label, 'views' => (int) $rows->sum('page_views')])->values();
      // Suppress the entire dimension when a small cell exists, including cells outside the top 10.
      $details[$key] = collect(['devices' => $deviceGroups, 'referrers' => $referrerGroups])
        ->map(fn ($rows) => $rows->contains(fn ($row) => $row['views'] < 5) ? [] : $rows->sortByDesc('views')->take(10)->values()->all())->all();
    }

    return $details;
  }

  private function pageKey(object $page): string
  {
    return serialize([(int) $page->site_id, $page->locale_id === null ? null : (int) $page->locale_id, (string) $page->path]);
  }

  private function filteredQuery(array $filters): Builder
  {
    return $this->filteredVisitorEvents($filters['user'] ?? null)
      ->with(['site', 'locale'])
      ->when($filters['site'] !== 'all', fn (Builder $query) => $query->where('site_id', (int) $filters['site']))
      ->when($filters['locale'] !== 'all', fn (Builder $query) => $query->where('locale_id', (int) $filters['locale']))
      ->when($this->supportsBotBreakdowns() && ($filters['traffic'] ?? 'all') === 'human', fn (Builder $query) => $query->where(function (Builder $query) {
        $query->where('is_bot', false)->orWhereNull('is_bot');
      }))
      ->when($this->supportsBotBreakdowns() && ($filters['traffic'] ?? 'all') === 'bots', fn (Builder $query) => $query->where('is_bot', true))
      ->whereBetween('visited_at', [
        CarbonImmutable::parse($filters['from'])->startOfDay(),
        CarbonImmutable::parse($filters['to'])->endOfDay(),
      ]);
  }

  private function summary(Builder $query): array
  {
    $summary = $query
      ->selectRaw('COUNT(*) as total_page_views')
      ->selectRaw($this->totalSessionsExpression().' as total_sessions')
      ->selectRaw($this->uniqueVisitorsExpression().' as unique_visitors')
      ->selectRaw($this->trackedPageViewsExpression().' as tracked_page_views')
      ->selectRaw($this->humanPageViewsExpression().' as human_page_views')
      ->selectRaw($this->botPageViewsExpression().' as bot_page_views')
      ->first();

    $totalPageViews = (int) ($summary?->total_page_views ?? 0);
    $totalSessions = (int) ($summary?->total_sessions ?? 0);
    $trackedPageViews = (int) ($summary?->tracked_page_views ?? 0);

    return [
      'total_page_views' => $totalPageViews,
      'human_page_views' => (int) ($summary?->human_page_views ?? $totalPageViews),
      'bot_page_views' => (int) ($summary?->bot_page_views ?? 0),
      'tracked_page_views' => $trackedPageViews,
      'unique_visitors' => $trackedPageViews > 0 ? (int) ($summary?->unique_visitors ?? 0) : null,
      'total_sessions' => $trackedPageViews > 0 ? $totalSessions : null,
      'average_pages_per_session' => $trackedPageViews > 0 && $totalSessions > 0 ? round($trackedPageViews / $totalSessions, 1) : null,
    ];
  }

  private function metricStates(array $summary): array
  {
    $trackingState = $summary['total_page_views'] > 0 && $summary['tracked_page_views'] === 0
      ? 'not_tracked'
      : ($summary['total_page_views'] === 0 ? 'no_data' : 'tracked');

    return [
      'unique_visitors' => $trackingState,
      'total_sessions' => $trackingState,
      'average_pages_per_session' => $trackingState,
    ];
  }

  private function topPages(Builder $query, int $limit = 15): Collection
  {
    $detailQuery = clone $query;

    $pages = $query
      ->select('site_id', 'locale_id', 'path')
      ->selectRaw('COUNT(*) as page_views')
      ->selectRaw($this->uniqueVisitorsExpression().' as unique_visitors')
      ->selectRaw($this->trackedPageViewsExpression().' as tracked_page_views')
      ->groupBy('site_id', 'locale_id', 'path')
      ->orderByDesc('page_views')
      ->orderBy('path')
      ->limit($limit)
      ->get();
    $details = $limit > 1 ? $this->pageDetails($detailQuery, $pages) : [];

    return $pages->map(fn (VisitorEvent $event) => [
        'details' => $details[$this->pageKey($event)] ?? [],
        'site_name' => $event->site?->name ?? 'Unknown site',
        'locale_code' => $event->locale?->code ?? 'default',
        'path' => $event->path,
        'page_views' => (int) $event->page_views,
        'unique_visitors' => (int) $event->tracked_page_views > 0 ? (int) $event->unique_visitors : null,
        'unique_visitors_state' => (int) $event->tracked_page_views > 0 ? 'tracked' : 'not_tracked',
      ]);
  }

  private function topEntryPages(Builder $query): Collection
  {
    $query = $this->fullTrackingQuery($query)
      ->whereNotNull('session_key')
      ->where('session_key', '!=', '');
    $table = $query->getModel()->getTable();
    $ranked = (clone $query)->select($table.'.id')
      ->selectRaw('ROW_NUMBER() OVER (PARTITION BY session_key ORDER BY visited_at, id) as entry_position');
    $firstIds = $query->getQuery()->getConnection()->query()
      ->fromSub($ranked->toBase(), 'session_entries')->select('id')->where('entry_position', 1);

    return $query->whereIn($table.'.id', $firstIds)
      ->select(['site_id', 'locale_id', 'path'])
      ->selectRaw('COUNT(*) as sessions')
      ->groupBy('site_id', 'locale_id', 'path')
      ->orderByDesc('sessions')->orderBy('path')->orderBy('site_id')->orderBy('locale_id')
      ->limit(10)->get()->map(fn (VisitorEvent $event) => [
        'site_name' => $event->site?->name ?? 'Unknown site',
        'locale_code' => $event->locale?->code ?? 'default',
        'path' => $event->path,
        'sessions' => (int) $event->sessions,
      ]);
  }

  private function topReferrers(Builder $query): Collection
  {
    $columns = array_values(array_filter([
      'referrer',
      $this->supportsColumn('referrer_host') ? 'referrer_host' : null,
      $this->supportsColumn('referrer_type') ? 'referrer_type' : null,
      'site_id',
    ]));

    return $query
      ->with('site.siteDomains')
      ->select($columns)->selectRaw('COUNT(*) as visits')->groupBy($columns)
      ->get()
      ->groupBy(fn (VisitorEvent $event) => $this->referrerLabel($event))
      ->map(fn ($rows, $label) => [
        'label' => $label,
        'visits' => (int) $rows->sum('visits'),
      ])
      ->sortByDesc('visits')
      ->take(10)
      ->values();
  }

  private function localeSummary(Builder $query): Collection
  {
    $locales = Locale::query()->get(['id', 'code', 'name'])->keyBy('id');

    return $query
      ->select('locale_id')
      ->selectRaw('COUNT(*) as page_views')
      ->selectRaw($this->uniqueVisitorsExpression().' as unique_visitors')
      ->selectRaw($this->trackedPageViewsExpression().' as tracked_page_views')
      ->groupBy('locale_id')
      ->orderByDesc('page_views')
      ->get()
      ->map(function (VisitorEvent $event) use ($locales) {
        $locale = $locales->get($event->locale_id);

        return [
          'label' => $locale?->code ? strtoupper($locale->code) : 'Default',
          'name' => $locale?->name ?? ($event->locale_id ? 'Unknown locale' : 'Default locale'),
          'page_views' => (int) $event->page_views,
          'unique_visitors' => (int) $event->tracked_page_views > 0 ? (int) $event->unique_visitors : null,
          'unique_visitors_state' => (int) $event->tracked_page_views > 0 ? 'tracked' : 'not_tracked',
        ];
      });
  }

  private function deviceSummary(Builder $query, string $locale): Collection
  {
    $total = (int) (clone $query)->count();

    return $query
      ->select('device_type')
      ->selectRaw('COUNT(*) as page_views')
      ->selectRaw($this->totalSessionsExpression().' as sessions')
      ->groupBy('device_type')
      ->orderByDesc('page_views')
      ->get()
      ->map(fn (VisitorEvent $event) => [
        'label' => app(CmsTranslator::class)->get('visitor_insights.'.(in_array($event->device_type, ['desktop', 'mobile', 'tablet', 'bot'], true) ? $event->device_type : 'unknown'), $locale),
        'page_views' => (int) $event->page_views,
        'sessions' => (int) $event->sessions > 0 ? (int) $event->sessions : null,
        'share' => $total > 0 ? round(((int) $event->page_views / $total) * 100, 1) : 0.0,
      ]);
  }

  private function utmBreakdown(Builder $query, string $column, int $limit): array
  {
    $result = ['rows' => collect(), 'flagged_rows' => collect(), 'flagged_page_views' => 0];
    $groups = $query
      ->select($column)
      ->selectRaw('COUNT(*) as page_views')
      ->selectRaw($this->uniqueVisitorsExpression().' as unique_visitors')
      ->selectRaw($this->totalSessionsExpression().' as sessions')
      ->selectRaw($this->trackedPageViewsExpression().' as tracked_page_views')
      ->groupBy($column)
      ->orderByDesc('page_views')
      ->orderBy($column)
      ->toBase()
      ->cursor();

    // Classify SQL groups before applying either top-N limit. Do not load events,
    // sum distinct visitor/session counts across labels, or rewrite historical data.
    foreach ($groups as $event) {
      $flagged = VisitorCampaignValue::containsMarkup($event->{$column});
      $key = $flagged ? 'flagged_rows' : 'rows';
      if ($flagged) {
        $result['flagged_page_views'] += (int) $event->page_views;
      }
      if ($result[$key]->count() >= $limit) {
        continue;
      }
      $result[$key]->push([
        'label' => $flagged ? $event->{$column} : $this->utmLabel($event->{$column}),
        'page_views' => (int) $event->page_views,
        'unique_visitors' => (int) $event->tracked_page_views > 0 ? (int) $event->unique_visitors : null,
        'sessions' => (int) $event->tracked_page_views > 0 ? (int) $event->sessions : null,
        'tracking_state' => (int) $event->tracked_page_views > 0 ? 'tracked' : 'not_tracked',
      ]);
    }

    return $result;
  }

  private function normalizeDateRange(Request $request): array
  {
    $preset = (string) $request->query('date_range', 'last_30_days');
    $allowed = ['today', 'last_7_days', 'last_30_days', 'this_month', 'custom'];
    $preset = in_array($preset, $allowed, true) ? $preset : 'last_30_days';
    $today = CarbonImmutable::today();

    $range = match ($preset) {
      'today' => ['from' => $today, 'to' => $today],
      'last_7_days' => ['from' => $today->subDays(6), 'to' => $today],
      'this_month' => ['from' => $today->startOfMonth(), 'to' => $today],
      'custom' => [
        'from' => $this->parseDate($request->query('from')) ?? $today->subDays(29),
        'to' => $this->parseDate($request->query('to')) ?? $today,
      ],
      default => ['from' => $today->subDays(29), 'to' => $today],
    };

    if ($range['from']->greaterThan($range['to'])) {
      [$range['from'], $range['to']] = [$range['to'], $range['from']];
    }

    return [
      'preset' => $preset,
      'from' => $range['from'],
      'to' => $range['to'],
    ];
  }

  private function normalizeSite(mixed $site, ?User $user = null): string
  {
    $normalized = is_string($site) ? trim($site) : (string) $site;

    if ($normalized === '' || $normalized === 'all') {
      return 'all';
    }

    if (! ctype_digit($normalized) || ! $this->allowedSitesQuery($user)->whereKey((int) $normalized)->exists()) {
      return 'all';
    }

    return $normalized;
  }

  private function filteredVisitorEvents(?User $user = null): Builder
  {
    $query = VisitorEvent::query();

    if ($user) {
      $siteIds = (app(CmsAuthorization::class)->ready() ? app(CmsAuthorization::class)->siteIds($user, 'cms.reports.read') : $user->accessibleSiteIds());

      if (! $user->isSuperAdmin()) {
        $query->whereIn('site_id', $siteIds);
      }
    }

    return $query;
  }

  private function allowedSitesQuery(?User $user): Builder
  {
    $query = Site::query();

    if (! $user) {
      return $query;
    }

    return $this->authorization->scopeSitesForUser($query, $user);
  }

  private function normalizeLocale(mixed $locale): string
  {
    $normalized = is_string($locale) ? trim($locale) : (string) $locale;

    if ($normalized === '' || $normalized === 'all') {
      return 'all';
    }

    if (! ctype_digit($normalized) || ! Locale::query()->whereKey((int) $normalized)->exists()) {
      return 'all';
    }

    return $normalized;
  }

  private function normalizeTraffic(mixed $traffic): string
  {
    $normalized = is_string($traffic) ? trim($traffic) : (string) $traffic;

    return in_array($normalized, ['all', 'human', 'bots'], true) ? $normalized : 'all';
  }

  private function parseDate(mixed $value): ?CarbonImmutable
  {
    $normalized = trim((string) $value);

    if ($normalized === '') {
      return null;
    }

    try {
      return CarbonImmutable::parse($normalized);
    } catch (\Throwable) {
      return null;
    }
  }

  private function rangeLabel(string $preset, ?CarbonImmutable $from, ?CarbonImmutable $to): string
  {
    return match ($preset) {
      'today' => 'Today',
      'last_7_days' => 'Last 7 days',
      'last_30_days' => 'Last 30 days',
      'this_month' => 'This month',
      default => ($from?->format('Y-m-d') ?? '?').' to '.($to?->format('Y-m-d') ?? '?'),
    };
  }

  private function referrerLabel(VisitorEvent $event): ?string
  {
    $type = trim((string) ($event->referrer_type ?? ''));
    $value = trim((string) ($event->referrer_host ?: $event->referrer));
    $host = VisitorReferrer::host($value);

    // Validate modern and historical metadata before trusting stored types.
    if ($type === 'invalid' || ($value !== '' && $host === null)) {
      return 'Invalid referrer';
    }

    if ($type === 'direct') {
      return self::DIRECT_LABEL;
    }

    if ($type === 'internal') {
      return 'Internal';
    }

    if ($host !== null && trim((string) $event->referrer_host) !== '') {
      return $host;
    }

    $legacyHost = $this->normalizedHost($event->referrer);

    if ($legacyHost !== null) {
      return $this->isInternalReferrer($legacyHost, $event) ? 'Internal' : $legacyHost;
    }

    return self::DIRECT_LABEL;
  }

  private function utmLabel(?string $value): string
  {
    $normalized = trim((string) $value);

    return $normalized !== '' ? $normalized : self::DIRECT_LABEL;
  }

  private function fullTrackingQuery(Builder $query): Builder
  {
    if (! $this->supportsTrackingMode()) {
      return $query;
    }

    return $query->where('tracking_mode', self::FULL_TRACKING_MODE);
  }

  private function totalSessionsExpression(): string
  {
    if (! $this->supportsTrackingMode()) {
      return "COUNT(DISTINCT NULLIF(session_key, ''))";
    }

    return "COUNT(DISTINCT CASE WHEN tracking_mode = '".self::FULL_TRACKING_MODE."' THEN NULLIF(session_key, '') END)";
  }

  private function uniqueVisitorsExpression(): string
  {
    if (! $this->supportsTrackingMode()) {
      return "COUNT(DISTINCT COALESCE(NULLIF(ip_hash, ''), NULLIF(session_key, '')))";
    }

    return "COUNT(DISTINCT CASE WHEN tracking_mode = '".self::FULL_TRACKING_MODE."' THEN COALESCE(NULLIF(ip_hash, ''), NULLIF(session_key, '')) END)";
  }

  private function trackedPageViewsExpression(): string
  {
    if (! $this->supportsTrackingMode()) {
      return "SUM(CASE WHEN COALESCE(NULLIF(ip_hash, ''), NULLIF(session_key, '')) IS NOT NULL THEN 1 ELSE 0 END)";
    }

    return "SUM(CASE WHEN tracking_mode = '".self::FULL_TRACKING_MODE."' AND COALESCE(NULLIF(ip_hash, ''), NULLIF(session_key, '')) IS NOT NULL THEN 1 ELSE 0 END)";
  }

  private function humanPageViewsExpression(): string
  {
    if (! $this->supportsBotBreakdowns()) {
      return 'COUNT(*)';
    }

    return 'SUM(CASE WHEN is_bot = 1 THEN 0 ELSE 1 END)';
  }

  private function botPageViewsExpression(): string
  {
    if (! $this->supportsBotBreakdowns()) {
      return '0';
    }

    return 'SUM(CASE WHEN is_bot = 1 THEN 1 ELSE 0 END)';
  }

  private function normalizedHost(?string $referrer): ?string
  {
    $host = VisitorReferrer::host($referrer);

    // Preserve the established www grouping for legacy referrer-only rows.
    return $host !== null ? preg_replace('/^www\./', '', $host) : null;
  }

  private function isInternalReferrer(string $host, VisitorEvent $event): bool
  {
    $site = $event->site;

    if (! $site) {
      return false;
    }

    $canonical = $this->normalizedHost($site->canonicalDomain());

    if ($canonical !== null && $host === $canonical) {
      return true;
    }

    if ($site->relationLoaded('siteDomains')) {
      return $site->siteDomains->contains(fn ($domain) => $domain->domain === $host);
    }

    return $site->siteDomains()->where('domain', $host)->exists();
  }

  private function supportsColumn(string $column): bool
  {
    if ($this->eventColumns !== null) {
      return in_array($column, $this->eventColumns, true);
    }

    return $this->hasEventsTable() && Schema::hasColumn('wbcms_visitor_events', $column);
  }

  private function withEventColumns(callable $callback): array
  {
    $previous = $this->eventColumns;
    $this->eventColumns = Schema::hasTable('wbcms_visitor_events') ? Schema::getColumnListing('wbcms_visitor_events') : [];
    try {
      return $callback();
    } finally {
      $this->eventColumns = $previous;
    }
  }
}

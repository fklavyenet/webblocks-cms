@php
  use WebBlocks\Cms\Support\Admin\AdminScreenTitle as ScreenTitle;

  $adminLocale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale();
  $adminTranslator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
  $seoText = static fn (string $key, array $replace = []) => $adminTranslator->get('seo.'.$key, $adminLocale, $replace);
  $workspaceText = static fn (string $key) => $adminTranslator->get('seo_workspace.'.$key, $adminLocale);
  $reviewText = static fn (string $key, array $replace = []) => $adminTranslator->get('seo_review.'.$key, $adminLocale, $replace);
  $adminText = static fn (string $key) => $adminTranslator->admin($key, $adminLocale);
  $j = static fn (string $key) => $adminTranslator->get('jobs.'.$key, $adminLocale);
  $repairText = static fn (string $key, array $replace = []) => $adminTranslator->get('seo_repairs.'.$key, $adminLocale, $replace);
  $seoTab = 'findings';
  $screenTitle = ScreenTitle::workspace('seo_audits', $site);
  $seoContext = array_diff_key($filters, array_flip(['sources_page', 'affected_page', 'source', 'pages_page', 'links_page', 'findings_page']));
  $reviewUrl = static fn (array $extra = []) => route('admin.sites.seo-audits.index', ['site' => $site->id, ...$seoContext, ...$extra]);
  $activeRun = $audit && in_array($audit['state'], ['queued', 'running', 'paused'], true);
@endphp
@extends('webblocks-cms::layouts.admin', ['title' => $screenTitle, 'heading' => $screenTitle])
@section('content')
  @include('webblocks-cms::admin.partials.page-header', [
    'title' => $screenTitle,
    'description' => $repairText('intro'),
    'actions' => '<a class="wb-btn wb-btn--outline wb-btn--neutral" href="'.e(route('admin.sites.edit', $site)).'">'.e($workspaceText('back_to_site')).'</a>',
  ])
  @include('webblocks-cms::admin.partials.flash')
  <div class="wb-stack wb-stack-4" data-wb-seo-workspace>
    @if ($errors->any())<div class="wb-alert wb-alert--soft wb-alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <section class="wb-card" aria-labelledby="seo-audit-summary">
      <div class="wb-card-header wb-cluster wb-cluster-between wb-flex-wrap">
        <h2 id="seo-audit-summary" class="wb-m-0 wb-text-base">{{ $reviewText('latest') }}</h2>
        <form method="POST" action="{{ route('admin.sites.seo-audits.store', $site) }}" class="wb-cluster wb-cluster-2 wb-flex-wrap">
          @csrf
          <div class="wb-field">
            <label for="seo-new-scope">{{ $reviewText('scope') }}</label>
            <select class="wb-select" id="seo-new-scope" name="content_scope">
              @foreach (['published', 'preparation', 'all'] as $scope)<option value="{{ $scope }}" @selected(($filters['content_scope'] ?? 'published') === $scope)>{{ $reviewText('scopes.'.$scope) }}</option>@endforeach
            </select>
          </div>
          <button class="wb-btn wb-btn--solid wb-btn--primary" type="submit" data-wb-action-label="{{ __('webblocks-cms::modal-submit.starting') }}" @disabled($activeRun && ! $audit['stale'])>{{ $workspaceText('start') }}</button>
        </form>
      </div>
      <div class="wb-card-body wb-stack wb-stack-2">
        @if (! $audit)
          <p class="wb-m-0">{{ $reviewText('idle') }}</p>
        @else
          @include('webblocks-cms::admin.partials.date-timezone')
          <div class="wb-table-wrap"><table class="wb-table wb-table-sm" aria-label="{{ $reviewText('latest') }}"><tbody>
            <tr><th scope="row" class="wb-table-key">{{ $j('state') }}</th><td>{{ $workspaceText('states.'.$audit['state']) }}</td></tr>
            <tr><th scope="row" class="wb-table-key">{{ $reviewText('scope') }}</th><td>{{ $reviewText('scopes.'.$audit['content_scope']) }} · {{ $reviewText('scope_counts', ['pages' => $summary['pages'], 'variants' => $summary['variants']]) }} · {{ $audit['locales']->implode(', ') }}</td></tr>
            <tr><th scope="row" class="wb-table-key">{{ $reviewText('finished') }}</th><td>@include('webblocks-cms::admin.partials.date-time', ['dateValue' => $audit['completed_at'], 'dateSeconds' => true, 'dateMissing' => 'not_finished'])</td></tr>
          </tbody></table></div>
          @if ($audit['stale'] || $audit['state'] === 'stale')
            <p class="wb-alert wb-alert--soft wb-alert-warning" role="status">{{ $seoText('stale_report') }}</p>
          @elseif (! $audit['complete'])
            <p class="wb-alert wb-alert--soft wb-alert-info" role="status">{{ $repairText($audit['phase'] === 'finished' ? 'finished_limited' : 'running') }}</p>
          @endif
          @if ($activeRun || in_array($audit['state'], ['partial', 'failed'], true))
            <div class="wb-cluster wb-cluster-2 wb-flex-wrap" data-wb-job-controls data-wb-job-summary>
              <span data-wb-job-state>{{ $workspaceText('phases.'.$audit['phase']) }}</span>
              <span data-wb-job-progress>{{ $audit['phase'] === 'inventory' ? $j('preparing') : $audit['processed'].' / '.$audit['total'] }}</span>
              @if (in_array($audit['state'], ['queued', 'running'], true) && \WebBlocks\Cms\Support\Jobs\JobSchema::ready())
                <div data-wb-job-runner data-subject-id="{{ $audit['id'] }}" data-label="{{ $j('seo') }} · {{ $site->name }}" data-autostart="{{ (int) session('seo_manual_run') === $audit['id'] ? 'true' : 'false' }}" data-error="{{ $j('error') }}">
                  <button class="wb-btn wb-btn--solid wb-btn--primary" type="button" data-wb-job-start data-url="{{ route('admin.sites.seo-audits.work', ['site' => $site, 'seoAudit' => $audit['id']]) }}">{{ $j('run') }}</button><p role="status" aria-live="polite" data-wb-job-status></p>
                </div>
              @endif
              @foreach (match ($audit['state']) { 'queued', 'running' => ['pause'], 'paused' => ['resume'], 'partial' => $summary['retryable'] > 0 ? ['retry'] : [], 'failed' => ['retry'], default => [] } as $seoAction)
                <form data-wb-job-transition method="POST" action="{{ route('admin.sites.seo-audits.transition', ['site' => $site, 'seoAudit' => $audit['id'], 'action' => $seoAction]) }}">
                  @csrf
                  @foreach (array_intersect_key($seoContext, array_flip(['compare', 'topic', 'locale'])) as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
                  <input type="hidden" name="tab" value="{{ $seoTab }}" data-wb-seo-tab>
                  <button class="wb-btn wb-btn--outline wb-btn--neutral" type="submit" data-wb-action-label="{{ __('webblocks-cms::modal-submit.' . ['pause' => 'pausing', 'resume' => 'resuming', 'retry' => 'starting'][$seoAction]) }}">{{ $workspaceText($seoAction) }}</button>
                </form>
              @endforeach
              <a class="wb-link" data-wb-seo-refresh href="{{ $reviewUrl() }}">{{ $workspaceText('refresh') }}</a>
            </div>
          @endif
        @endif
        <details class="wb-collapse-panel">
          <summary class="wb-collapse-trigger">{{ $reviewText('limitations') }}</summary>
          <div class="wb-collapse-body wb-stack wb-stack-2">
            <p>{{ $seoText('saved_scope') }}</p>
            <p>{{ $reviewText('limitations_help') }}</p>
            <p>{{ $seoText('nonblocking') }}</p>
            <p>{{ $j('seo_help') }}</p>
            <a class="wb-link" href="{{ route('admin.jobs.index', ['tab' => 'automation']) }}">{{ $j('title') }}</a>
            @if ($audit && $history->count() > 1)
              <form method="GET" action="{{ route('admin.sites.seo-audits.index', $site) }}" class="wb-cluster wb-cluster-2 wb-flex-wrap">
                <div class="wb-field"><label for="seo-history">{{ $reviewText('history') }}</label><select class="wb-select" name="audit" id="seo-history">@foreach ($history as $previous)<option value="{{ $previous->id }}" @selected($previous->id === $audit['id'])>#{{ $previous->id }} · {{ $reviewText('scopes.'.$previous->content_scope) }}</option>@endforeach</select></div>
                <button class="wb-btn wb-btn--outline wb-btn--neutral" type="submit">{{ $reviewText('review') }}</button>
              </form>
            @endif
          </div>
        </details>
      </div>
    </section>
    @if ($audit)
      <form method="GET" action="{{ route('admin.sites.seo-audits.index', $site) }}" class="wb-filter-bar wb-filter-bar--fields">
        @foreach (array_intersect_key($seoContext, array_flip(['audit', 'compare', 'per_page'])) as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
        <div class="wb-filter-bar-fields">
          <div class="wb-field {{ ! empty($filters['locale']) ? 'is-filtered' : '' }}">
            <label for="seo-filter-locale">{{ $seoText('language') }}</label>
            <select class="wb-select" id="seo-filter-locale" name="locale"><option value="">{{ $workspaceText('all') }}</option>@foreach ($audit['locales'] as $locale)<option value="{{ $locale }}" @selected(($filters['locale'] ?? '') === $locale)>{{ $locale }}</option>@endforeach</select>
          </div>
          <div class="wb-field {{ ! empty($filters['topic']) ? 'is-filtered' : '' }}">
            <label for="seo-filter-topic">{{ $repairText('problem') }}</label>
            <select class="wb-select" id="seo-filter-topic" name="topic"><option value="">{{ $workspaceText('all') }}</option>@foreach ($topics as $topic)<option value="{{ $topic->topic }}" @selected(($filters['topic'] ?? '') === $topic->topic)>{{ $topic->message }}</option>@endforeach</select>
          </div>
          <div class="wb-filter-bar-actions"><div class="wb-action-group"><button class="wb-btn wb-btn--outline wb-btn--neutral" type="submit">{{ $adminText('common.filter') }}</button>@if (! empty($filters['locale']) || ! empty($filters['topic']))<a class="wb-btn wb-btn--ghost wb-btn--neutral" href="{{ $reviewUrl(['locale' => null, 'topic' => null]) }}">{{ $adminText('common.reset') }}</a>@endif</div></div>
        </div>
      </form>
      <section class="wb-card" id="seo-findings" aria-labelledby="seo-repairs-heading">
        <div class="wb-card-header"><h2 id="seo-repairs-heading" class="wb-m-0 wb-text-base">{{ $repairText('title') }} ({{ $sources->total() }})</h2></div>
        <div class="wb-card-body">
          <p class="wb-text-sm wb-text-muted">{{ $repairText('help') }}</p>
          <div class="wb-table-wrap"><table class="wb-table"><thead><tr>
            <th scope="col">{{ $repairText('problem') }}</th><th scope="col">{{ $repairText('where') }}</th><th scope="col">{{ $seoText('language') }}</th><th scope="col">{{ $reviewText('affected_pages') }}</th><th scope="col">{{ $adminText('common.actions') }}</th>
          </tr></thead><tbody>
            @forelse ($sources as $row)
              <tr>
                <td>{{ $row->message }}@if ($row->example)<br><span class="wb-text-sm wb-text-muted">{{ $row->example }}</span>@endif</td>
                <td>{{ $row->name }}<br><span class="wb-text-sm wb-text-muted">{{ $reviewText('source_kinds.'.$row->source_kind) }}</span></td>
                <td>{{ $row->locale }}</td><td>{{ $row->pages_count }}</td>
                <td class="wb-table-actions"><div class="wb-action-group">
                  @if ($row->action)@include('webblocks-cms::admin.sites.partials.seo-action', ['href' => $row->action['href'], 'label' => $reviewText('edit_new_tab'), 'context' => $row->name.' · '.$row->locale, 'icon' => 'pencil', 'newTab' => true])@endif
                  @if ($row->pages_count > 1)@include('webblocks-cms::admin.sites.partials.seo-action', ['href' => $reviewUrl(['source' => $row->source]), 'label' => $reviewText('view_uses'), 'context' => $row->name.' · '.$row->locale, 'icon' => 'eye', 'newTab' => false])@endif
                </div></td>
              </tr>
            @empty<tr><td colspan="5">{{ $repairText('empty') }}</td></tr>@endforelse
          </tbody></table></div>
        </div>
        @include('webblocks-cms::admin.partials.pagination', ['paginator' => $sources])
      </section>
      @if ($selected_source)
        <section class="wb-card" aria-labelledby="seo-uses-heading">
          <div class="wb-card-header"><h2 id="seo-uses-heading" class="wb-m-0 wb-text-base">{{ $reviewText('uses') }} ({{ $affected_pages->total() }})</h2></div>
          <div class="wb-card-body"><div class="wb-table-wrap"><table class="wb-table"><thead><tr><th scope="col">{{ $reviewText('page') }}</th><th scope="col">{{ $seoText('language') }}</th><th scope="col">{{ $reviewText('address') }}</th><th scope="col">{{ $adminText('common.actions') }}</th></tr></thead><tbody>
            @foreach ($affected_pages as $row)<tr><td>{{ $row->name ?: $reviewText('unavailable_source') }}</td><td>{{ $row->locale }}</td><td class="wb-table-wrap-text">{{ $row->public_url }}</td><td class="wb-table-actions">@if ($row->available)<div class="wb-action-group">@include('webblocks-cms::admin.sites.partials.seo-action', ['href' => route('admin.pages.edit', ['page' => $row->page_id, 'tab' => 'seo', 'seo_locale' => $row->locale]), 'label' => $reviewText('page_check'), 'context' => $row->name.' · '.$row->locale, 'icon' => 'search', 'newTab' => true])</div>@endif</td></tr>@endforeach
          </tbody></table></div></div>
          @include('webblocks-cms::admin.partials.pagination', ['paginator' => $affected_pages])
        </section>
      @endif
      <form method="POST" action="{{ route('admin.sites.seo-audits.store', $site) }}">
        @csrf<input type="hidden" name="content_scope" value="{{ $audit['content_scope'] }}"><input type="hidden" name="compare" value="{{ $audit['id'] }}">
        @if (! empty($filters['locale']))<input type="hidden" name="locale" value="{{ $filters['locale'] }}">@endif
        <button class="wb-btn wb-btn--outline wb-btn--neutral" type="submit" data-wb-action-label="{{ __('webblocks-cms::modal-submit.checking') }}" @disabled($activeRun && ! $audit['stale'])>{{ $repairText('recheck') }}</button>
      </form>
      @if ($comparison)<p class="wb-text-sm wb-text-muted">{{ $reviewText('comparison_with', ['id' => $comparison['audit_id']]) }} {{ $reviewText($comparison['eligible'] ? 'comparison_help' : 'comparison_unavailable') }}</p>@endif
    @endif
  </div>
@endsection
@push('scripts')<script src="{{ asset('cms/js/admin/jobs.js') }}?v={{ \WebBlocks\Cms\Support\WebBlocks::VERSION }}" defer></script>@endpush
@push('overlays')@include('webblocks-cms::admin.partials.job-progress')@endpush

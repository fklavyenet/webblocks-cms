@php
  use WebBlocks\Cms\Support\Admin\AdminScreenTitle as ScreenTitle;

  $adminLocale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale();
  $adminTranslator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
  $seoText = static fn (string $key, array $replace = []) => $adminTranslator->get('seo.'.$key, $adminLocale, $replace);
  $workspaceText = static fn (string $key) => $adminTranslator->get('seo_workspace.'.$key, $adminLocale);
  $reviewText = static fn (string $key, array $replace = []) => $adminTranslator->get('seo_review.'.$key, $adminLocale, $replace);
  $adminText = static fn (string $key) => $adminTranslator->admin($key, $adminLocale);
  $j = static fn (string $key) => $adminTranslator->get('jobs.'.$key, $adminLocale);
  $seoTab = $filters['tab'] ?? 'findings';
  $screenTitle = ScreenTitle::workspace('seo_audits', $site);
  $seoContext = array_diff_key($filters, array_flip(['sources_page', 'affected_page', 'source', 'pages_page', 'links_page', 'findings_page']));
  $reviewUrl = static fn (array $extra = []) => route('admin.sites.seo-audits.index', ['site' => $site->id, ...$seoContext, ...$extra]);
  $filterDefaults = ['locale' => null, 'page_id' => null, 'status' => null, 'category' => null, 'code' => null, 'link_state' => null];
  $hasSeoFilters = count(array_filter(array_intersect_key($filters, $filterDefaults), static fn ($value) => $value !== null && $value !== '')) > 0;
  $activeRun = $audit && in_array($audit['state'], ['queued', 'running', 'paused'], true);
@endphp
@extends('webblocks-cms::layouts.admin', ['title' => $screenTitle, 'heading' => $screenTitle])
@section('content')
  @include('webblocks-cms::admin.partials.page-header', [
    'title' => $screenTitle,
    'description' => $reviewText('intro'),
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
            <p class="wb-alert wb-alert--soft wb-alert-info" role="status">{{ $reviewText('incomplete') }}</p>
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
              @foreach (match ($audit['state']) { 'queued', 'running' => ['pause'], 'paused' => ['resume'], 'partial', 'failed' => ['retry'], default => [] } as $seoAction)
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
          </div>
        </details>
      </div>
    </section>
    @if ($audit)
      <div class="wb-tabs" data-wb-tabs>
        <div class="wb-tabs-nav" role="tablist" aria-label="{{ $seoText('audit_title') }}">
          @foreach (['findings' => 'topics', 'pages' => 'pages', 'links' => 'evidence', 'history' => 'history'] as $panel => $label)
            <button class="wb-tabs-btn {{ $seoTab === $panel ? 'is-active' : '' }}" type="button" data-wb-tab="seo-{{ $panel }}" role="tab" aria-selected="{{ $seoTab === $panel ? 'true' : 'false' }}">{{ $reviewText($label) }}</button>
          @endforeach
        </div>
        <div class="wb-tabs-panels">
          <section class="wb-tabs-panel {{ $seoTab === 'findings' ? 'is-active' : '' }}" id="seo-findings" role="tabpanel" @if ($seoTab !== 'findings') hidden @endif>
            <div class="wb-stack wb-stack-4">
              <form method="GET" action="{{ route('admin.sites.seo-audits.index', $site) }}" class="wb-filter-bar wb-filter-bar--fields">
                @foreach (array_diff_key($seoContext, array_flip(['locale', 'tab'])) as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
                <input type="hidden" name="tab" value="findings">
                <div class="wb-filter-bar-fields">
                  <div class="wb-field {{ ! empty($filters['locale']) ? 'is-filtered' : '' }}">
                    <label for="seo-filter-locale">{{ $seoText('language') }}</label>
                    <select class="wb-select" id="seo-filter-locale" name="locale"><option value="">{{ $workspaceText('all') }}</option>@foreach ($audit['locales'] as $locale)<option value="{{ $locale }}" @selected(($filters['locale'] ?? '') === $locale)>{{ $locale }}</option>@endforeach</select>
                  </div>
                  <div class="wb-filter-bar-actions"><div class="wb-action-group"><button class="wb-btn wb-btn--outline wb-btn--neutral" type="submit">{{ $adminText('common.filter') }}</button>@if ($hasSeoFilters)<a class="wb-btn wb-btn--ghost wb-btn--neutral" href="{{ $reviewUrl($filterDefaults) }}">{{ $adminText('common.reset') }}</a>@endif</div></div>
                </div>
              </form>
              @if ($comparison)
                <p class="wb-alert wb-alert--soft wb-alert-info" role="status">{{ $reviewText('comparison_with', ['id' => $comparison['audit_id']]) }} {{ $reviewText($comparison['eligible'] ? 'comparison_help' : 'comparison_unavailable') }}</p>
              @endif
              @if (! empty($filters['topic']))
                <a class="wb-link" href="{{ $reviewUrl(['topic' => null, 'source' => null]) }}">{{ $reviewText('back_topics') }}</a>
                <p class="wb-m-0">{{ $topics->firstWhere('topic', $filters['topic'])?->message ?? $reviewText('empty') }}</p>
                <p class="wb-text-sm wb-text-muted">{{ $reviewText('editing_help') }}</p>
                @if (in_array($filters['topic'], ['translation_missing', 'block_translation_fallback'], true))<p class="wb-alert wb-alert--soft wb-alert-info">{{ $reviewText('translation_review') }}</p>@endif
                <section class="wb-card" aria-labelledby="seo-sources-heading">
                  <div class="wb-card-header"><h2 id="seo-sources-heading" class="wb-m-0 wb-text-base">{{ $reviewText('sources') }} ({{ $sources->total() }})</h2></div>
                  <div class="wb-card-body"><div class="wb-table-wrap"><table class="wb-table"><thead><tr><th scope="col">{{ $reviewText('source') }}</th><th scope="col">{{ $seoText('language') }}</th><th scope="col">{{ $reviewText('example') }}</th><th scope="col">{{ $reviewText('affected_pages') }}</th>@if ($comparison)<th scope="col">{{ $reviewText('verification') }}</th>@endif<th scope="col">{{ $adminText('common.actions') }}</th></tr></thead><tbody>
                    @forelse ($sources as $row)
                      <tr><td class="wb-table-nowrap">{{ $row->name ?: $reviewText('unavailable_source') }}<br><span class="wb-text-sm wb-text-muted">{{ $reviewText('source_kinds.'.$row->source_kind) }}</span></td><td>{{ $row->locale }}</td><td>{{ $row->example }}</td><td>{{ $row->pages_count }}</td>@if ($comparison)<td>{{ $reviewText('verification_states.'.$row->verification) }}</td>@endif<td class="wb-table-actions"><div class="wb-action-group">
                        @include('webblocks-cms::admin.sites.partials.seo-action', ['href' => $reviewUrl(['source' => $row->source]), 'label' => $reviewText('view_uses'), 'context' => ($row->name ?: $reviewText('unavailable_source')).' · '.$row->locale, 'icon' => 'eye'])
                        @if ($row->action)@include('webblocks-cms::admin.sites.partials.seo-action', ['href' => $row->action['href'], 'label' => $reviewText('edit_new_tab'), 'context' => ($row->name ?: $reviewText('unavailable_source')).' · '.$row->locale, 'icon' => 'pencil', 'newTab' => true])@endif
                      </div></td></tr>
                    @empty<tr><td colspan="{{ $comparison ? 6 : 5 }}">{{ $reviewText('empty') }}</td></tr>@endforelse
                  </tbody></table></div></div>
                  @include('webblocks-cms::admin.partials.pagination', ['paginator' => $sources->appends(['tab' => 'findings'])])
                </section>
                @if ($selected_source)
                  <section class="wb-card" aria-labelledby="seo-uses-heading">
                    <div class="wb-card-header"><h2 id="seo-uses-heading" class="wb-m-0 wb-text-base">{{ $reviewText('uses') }} ({{ $affected_pages->total() }})</h2></div>
                    <div class="wb-card-body"><div class="wb-table-wrap"><table class="wb-table"><thead><tr><th scope="col">{{ $reviewText('page') }}</th><th scope="col">{{ $seoText('language') }}</th><th scope="col">{{ $seoText('page_status') }}</th><th scope="col">{{ $reviewText('address') }}</th><th scope="col">{{ $adminText('common.actions') }}</th></tr></thead><tbody>
                      @foreach ($affected_pages as $row)<tr><td>{{ $row->name ?: ($row->page_id ? $reviewText('unavailable_source') : $workspaceText('navigation_definition')) }}</td><td>{{ $row->locale }}</td><td>{{ $workspaceText('page_states.'.$row->page_status) }}</td><td>{{ $row->public_url }}</td><td class="wb-table-actions">@if ($row->available)<div class="wb-action-group">@include('webblocks-cms::admin.sites.partials.seo-action', ['href' => route('admin.pages.edit', ['page' => $row->page_id, 'tab' => 'seo', 'seo_locale' => $row->locale]), 'label' => $reviewText('page_check'), 'context' => ($row->name ?: $reviewText('unavailable_source')).' · '.$row->locale, 'icon' => 'search', 'newTab' => true])</div>@endif</td></tr>@endforeach
                    </tbody></table></div></div>
                    @include('webblocks-cms::admin.partials.pagination', ['paginator' => $affected_pages->appends(['tab' => 'findings'])])
                  </section>
                @endif
              @else
                <section class="wb-card" aria-labelledby="seo-topics-heading">
                  <div class="wb-card-header"><h2 id="seo-topics-heading" class="wb-m-0 wb-text-base">{{ $reviewText('topics') }} ({{ $topics->count() }})</h2></div>
                  <div class="wb-card-body">
                    <p class="wb-text-sm wb-text-muted">{{ $reviewText('topics_help') }}</p>
                    <div class="wb-table-wrap"><table class="wb-table"><thead><tr><th scope="col">{{ $reviewText('priority') }}</th><th scope="col">{{ $reviewText('topic') }}</th><th scope="col">{{ $reviewText('sources') }}</th><th scope="col">{{ $reviewText('affected_pages') }}</th><th scope="col">{{ $reviewText('variants') }}</th>@if ($comparison)<th scope="col">{{ $reviewText('verification') }}</th>@endif<th scope="col">{{ $adminText('common.actions') }}</th></tr></thead><tbody>
                      @forelse ($topics as $topic)<tr><td>{{ $reviewText('priorities.'.$topic->priority) }}</td><td>{{ $topic->message }}</td><td>{{ $topic->current_sources }}</td><td>{{ $topic->pages_count }}</td><td>{{ $topic->variants }}</td>@if ($comparison)<td>{{ $reviewText('comparison_counts', ['absent' => $topic->absent, 'unverified' => $topic->unverified]) }}</td>@endif<td class="wb-table-actions"><div class="wb-action-group">@include('webblocks-cms::admin.sites.partials.seo-action', ['href' => $reviewUrl(['topic' => $topic->topic]), 'label' => $reviewText('review'), 'context' => $topic->message, 'icon' => 'eye'])</div></td></tr>
                      @empty<tr><td colspan="{{ $comparison ? 7 : 6 }}">{{ $reviewText('empty') }}</td></tr>@endforelse
                    </tbody></table></div>
                  </div>
                </section>
              @endif
              <section class="wb-card" aria-labelledby="seo-verify-heading">
                <div class="wb-card-header"><h2 id="seo-verify-heading" class="wb-m-0 wb-text-base">{{ $reviewText('verification') }}</h2></div>
                <div class="wb-card-body"><p>{{ $reviewText('verify_help') }}</p></div>
                <div class="wb-card-footer"><form method="POST" action="{{ route('admin.sites.seo-audits.store', $site) }}">
                  @csrf<input type="hidden" name="content_scope" value="{{ $audit['content_scope'] }}"><input type="hidden" name="compare" value="{{ $audit['id'] }}">
                  @if (! empty($filters['topic']))<input type="hidden" name="topic" value="{{ $filters['topic'] }}">@endif
                  @if (! empty($filters['locale']))<input type="hidden" name="locale" value="{{ $filters['locale'] }}">@endif
                  <button class="wb-btn wb-btn--solid wb-btn--primary" type="submit" data-wb-action-label="{{ __('webblocks-cms::modal-submit.checking') }}" @disabled($activeRun && ! $audit['stale'])>{{ $reviewText('verify') }}</button>
                </form></div>
              </section>
            </div>
          </section>
          <section class="wb-tabs-panel {{ $seoTab === 'pages' ? 'is-active' : '' }}" id="seo-pages" role="tabpanel" @if ($seoTab !== 'pages') hidden @endif>
            <section class="wb-card" aria-labelledby="seo-pages-heading"><div class="wb-card-header"><h2 id="seo-pages-heading" class="wb-m-0 wb-text-base">{{ $reviewText('page_language_checks') }} ({{ $pages->total() }})</h2></div>
              <div class="wb-card-body">@include('webblocks-cms::admin.partials.date-timezone')<div class="wb-table-wrap"><table class="wb-table"><thead><tr><th scope="col">{{ $reviewText('page') }}</th><th scope="col">{{ $seoText('language') }}</th><th scope="col">{{ $seoText('page_status') }}</th><th scope="col">{{ $workspaceText('result') }}</th><th scope="col">{{ $seoText('checked_at') }}</th><th scope="col">{{ $adminText('common.actions') }}</th></tr></thead><tbody>
                @foreach ($pages as $row)<tr><td>{{ $row->name ?: ($row->page_id ? $reviewText('unavailable_source') : $workspaceText('navigation_definition')) }}</td><td>{{ $row->locale }}</td><td>{{ $workspaceText('page_states.'.$row->page_status) }}</td><td>{{ $workspaceText('results.'.$row->state) }}</td><td>@include('webblocks-cms::admin.partials.date-time', ['dateValue' => $row->checked_at, 'dateSeconds' => true, 'dateMissing' => 'not_recorded'])</td><td class="wb-table-actions">@if ($row->available)<div class="wb-action-group">@include('webblocks-cms::admin.sites.partials.seo-action', ['href' => route('admin.pages.edit', ['page' => $row->page_id, 'tab' => 'seo', 'seo_locale' => $row->locale]), 'label' => $reviewText('page_check'), 'context' => ($row->name ?: $reviewText('unavailable_source')).' · '.$row->locale, 'icon' => 'search', 'newTab' => true])</div>@endif</td></tr>@endforeach
              </tbody></table></div></div>@include('webblocks-cms::admin.partials.pagination', ['paginator' => $pages->appends(['tab' => 'pages'])])
            </section>
          </section>
          <section class="wb-tabs-panel {{ $seoTab === 'links' ? 'is-active' : '' }}" id="seo-links" role="tabpanel" @if ($seoTab !== 'links') hidden @endif>
            <section class="wb-card" aria-labelledby="seo-evidence-heading"><div class="wb-card-header"><h2 id="seo-evidence-heading" class="wb-m-0 wb-text-base">{{ $reviewText('link_evidence') }} ({{ $links->total() }})</h2></div>
              <div class="wb-card-body"><p class="wb-text-sm wb-text-muted">{{ $reviewText('evidence_help') }}</p><div class="wb-table-wrap"><table class="wb-table"><thead><tr><th scope="col">{{ $seoText('language') }}</th><th scope="col">{{ $reviewText('address') }}</th><th scope="col">{{ $workspaceText('result') }}</th><th scope="col">{{ $reviewText('source') }}</th><th scope="col">{{ $adminText('common.actions') }}</th></tr></thead><tbody>
                @foreach ($links as $link)<tr><td>{{ $link->locale }}</td><td>{{ $link->href }}</td><td>{{ $link->message }}</td><td>{{ $workspaceText($link->source === 'rendered' ? 'rendered' : 'navigation_definition') }}@unless ($link->is_public_source)<br>{{ $workspaceText('saved_only') }}@endunless</td><td class="wb-table-actions">@if ($link->source_href)<div class="wb-action-group">@include('webblocks-cms::admin.sites.partials.seo-action', ['href' => $link->source_href, 'label' => $reviewText('edit_new_tab'), 'context' => $link->href.' · '.$link->locale, 'icon' => 'pencil', 'newTab' => true])</div>@endif</td></tr>@endforeach
              </tbody></table></div></div>@include('webblocks-cms::admin.partials.pagination', ['paginator' => $links->appends(['tab' => 'links'])])
            </section>
          </section>
          <section class="wb-tabs-panel {{ $seoTab === 'history' ? 'is-active' : '' }}" id="seo-history" role="tabpanel" @if ($seoTab !== 'history') hidden @endif>
            <section class="wb-card" aria-labelledby="seo-history-heading"><div class="wb-card-header"><h2 id="seo-history-heading" class="wb-m-0 wb-text-base">{{ $reviewText('history') }}</h2></div>
              <div class="wb-card-body">@include('webblocks-cms::admin.partials.date-timezone')<div class="wb-table-wrap"><table class="wb-table"><thead><tr><th scope="col">{{ $reviewText('started') }}</th><th scope="col">{{ $reviewText('finished') }}</th><th scope="col">{{ $reviewText('scope') }}</th><th scope="col">{{ $j('state') }}</th><th scope="col">{{ $adminText('common.actions') }}</th></tr></thead><tbody>
                @foreach ($history as $previous)<tr><td>@include('webblocks-cms::admin.partials.date-time', ['dateValue' => $previous->created_at, 'dateSeconds' => true])</td><td>@include('webblocks-cms::admin.partials.date-time', ['dateValue' => $previous->completed_at, 'dateSeconds' => true, 'dateMissing' => 'not_finished'])</td><td>{{ $reviewText('scopes.'.$previous->content_scope) }}</td><td>{{ $workspaceText('states.'.$previous->state) }}</td><td class="wb-table-actions"><div class="wb-action-group">@include('webblocks-cms::admin.sites.partials.seo-action', ['href' => route('admin.sites.seo-audits.index', ['site' => $site, 'audit' => $previous->id]), 'label' => $reviewText('review'), 'context' => '#'.$previous->id, 'icon' => 'eye'])@if ($previous->id < $audit['id'])@include('webblocks-cms::admin.sites.partials.seo-action', ['href' => route('admin.sites.seo-audits.index', ['site' => $site, 'audit' => $audit['id'], 'compare' => $previous->id]), 'label' => $reviewText('compare'), 'context' => '#'.$previous->id, 'icon' => 'columns2'])@endif</div></td></tr>@endforeach
              </tbody></table></div></div>
            </section>
          </section>
        </div>
      </div>
    @endif
  </div>
@endsection
@push('scripts')<script src="{{ asset('cms/js/admin/jobs.js') }}?v={{ \WebBlocks\Cms\Support\WebBlocks::VERSION }}" defer></script>@endpush
@push('overlays')@include('webblocks-cms::admin.partials.job-progress')@endpush

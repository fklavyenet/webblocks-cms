@php
  $adminLocale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale();
  $translator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
  $text = static fn (string $key, array $replace = []) => $translator->get('seo_summary.'.$key, $adminLocale, $replace);
  $reviewText = static fn (string $key) => $translator->get('seo_review.'.$key, $adminLocale);
  $screenTitle = \WebBlocks\Cms\Support\Admin\AdminScreenTitle::siteRecord($site, $text('details_title', ['issue' => $repair_topic->label]));
  $backUrl = route('admin.sites.seo-audits.index', ['site' => $site, 'audit' => $audit['id'], 'locale' => $filters['locale'] ?? null]);
@endphp
@extends('webblocks-cms::layouts.admin', ['title' => $screenTitle, 'heading' => $screenTitle])
@section('content')
  @include('webblocks-cms::admin.partials.page-header', [
    'title' => $screenTitle,
    'description' => $text('details_help'),
    'actions' => '<a class="wb-btn wb-btn--outline wb-btn--neutral" href="'.e($backUrl).'">'.e($text('back')).'</a>',
  ])
  <div class="wb-stack wb-stack-4">
    @if ($audit['stale'])<p class="wb-alert wb-alert--soft wb-alert-warning" role="status">{{ $translator->get('seo.stale_report', $adminLocale) }}</p>@elseif (! $audit['complete'])<p class="wb-alert wb-alert--soft wb-alert-info" role="status">{{ $translator->get('seo_repairs.'.($audit['phase'] === 'finished' ? 'finished_limited' : 'running'), $adminLocale) }}</p>@endif
    <form method="GET" action="{{ route('admin.sites.seo-audits.issues', ['site' => $site, 'topic' => $repair_topic->topic]) }}" class="wb-filter-bar wb-filter-bar--fields">
      <input type="hidden" name="audit" value="{{ $audit['id'] }}">
      @if (isset($filters['per_page']))<input type="hidden" name="per_page" value="{{ $filters['per_page'] }}">@endif
      <div class="wb-filter-bar-fields"><div class="wb-field {{ ! empty($filters['locale']) ? 'is-filtered' : '' }}">
        <label for="seo-issue-locale">{{ $translator->get('seo.language', $adminLocale) }}</label>
        <select class="wb-select" id="seo-issue-locale" name="locale"><option value="">{{ $translator->get('seo_workspace.all', $adminLocale) }}</option>@foreach ($audit['locales'] as $locale)<option value="{{ $locale }}" @selected(($filters['locale'] ?? '') === $locale)>{{ $locale }}</option>@endforeach</select>
      </div><div class="wb-filter-bar-actions"><div class="wb-action-group"><button class="wb-btn wb-btn--outline wb-btn--neutral" type="submit">{{ $translator->admin('common.filter', $adminLocale) }}</button>@if (! empty($filters['locale']))<a class="wb-btn wb-btn--ghost wb-btn--neutral" href="{{ route('admin.sites.seo-audits.issues', ['site' => $site, 'topic' => $repair_topic->topic, 'audit' => $audit['id']]) }}">{{ $translator->admin('common.reset', $adminLocale) }}</a>@endif</div></div></div>
    </form>
    <section class="wb-card" aria-labelledby="seo-issue-pages">
      <div class="wb-card-header"><h2 id="seo-issue-pages" class="wb-m-0 wb-text-base">{{ $text('pages') }} ({{ $repair_pages->total() }})</h2></div>
      <div class="wb-card-body"><div class="wb-table-wrap"><table class="wb-table"><thead><tr><th scope="col">{{ $reviewText('page') }}</th><th scope="col">{{ $translator->get('seo.language', $adminLocale) }}</th><th scope="col">{{ $reviewText('address') }}</th><th scope="col">{{ $translator->admin('common.actions', $adminLocale) }}</th></tr></thead><tbody>
        @forelse ($repair_pages as $row)
          <tr><td>{{ $row->name ?: $reviewText('unavailable_source') }}@if ((int) $row->page_id === 0)<br><span class="wb-text-sm wb-text-muted">{{ $reviewText('source_kinds.navigation') }}</span>@endif</td><td>{{ $row->locale }}</td><td class="wb-table-wrap-text">{{ $row->public_url }}</td><td class="wb-table-actions"><div class="wb-action-group">
            @if ($row->view_href)@include('webblocks-cms::admin.sites.partials.seo-action', ['href' => $row->view_href, 'label' => $text('view'), 'context' => $row->name.' · '.$row->locale, 'icon' => 'external-link', 'newTab' => true])@endif
            @if ($row->action)@include('webblocks-cms::admin.sites.partials.seo-action', ['href' => $row->action['href'], 'label' => $reviewText('edit_new_tab'), 'context' => $row->name.' · '.$row->locale, 'icon' => 'pencil', 'newTab' => true])@endif
          </div></td></tr>
        @empty<tr><td colspan="4">{{ $translator->get('seo_repairs.empty', $adminLocale) }}</td></tr>@endforelse
      </tbody></table></div></div>
      @include('webblocks-cms::admin.partials.pagination', ['paginator' => $repair_pages])
    </section>
  </div>
@endsection

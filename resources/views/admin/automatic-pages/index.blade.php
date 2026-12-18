@php
  use WebBlocks\Cms\Support\Admin\AdminScreenTitle as ScreenTitle;

  $apLocale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale();
  $ap = fn ($key, $replace = []) => app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class)->get('automatic-pages.'.$key, $apLocale, $replace);
  $screenTitle = ScreenTitle::make('automatic_pages');
@endphp

@extends('webblocks-cms::layouts.admin', ['title' => $screenTitle, 'heading' => $screenTitle])
@section('content')
@php
    $tableSort = \WebBlocks\Cms\Queries\AdminTableSort::for('automatic-pages');
@endphp
@include('webblocks-cms::admin.partials.page-header', ['title' => $screenTitle, 'description' => null])
<div class="wb-alert wb-alert--soft wb-alert-info">{{ $ap('draft_notice') }}</div>
<nav class="wb-cluster wb-cluster-2 wb-flex-wrap wb-mb-4" aria-label="{{ $ap('title') }}">
  <a class="wb-btn wb-btn--outline wb-btn--neutral" href="{{ route('admin.dynamic-content.index', ['site' => $siteId]) }}">{{ app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class)->get('dynamic-content.title', $apLocale) }}</a>
  <a class="wb-btn wb-btn--solid wb-btn--primary" href="{{ route('admin.automatic-pages.index', ['site' => $siteId]) }}" aria-current="page">{{ $ap('title') }}</a>
</nav>
<form method="GET" class="wb-filter-bar" action="{{ route('admin.automatic-pages.index') }}">
  @foreach ($tableSort->filterFields() as $sortField => $sortValue)<input type="hidden" name="{{ $sortField }}" value="{{ $sortValue }}">@endforeach
  <div @class(['wb-field', 'is-filtered' => (string) ($siteId ?? '') !== ''])><label for="ap-site">{{ $ap('site') }}</label><select id="ap-site" data-wb-filter-default="" name="site" class="wb-select"><option value="">{{ app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class)->get('dynamic-content.all_sites', $apLocale) }}</option>@foreach ($sites as $site)<option value="{{ $site->id }}" @selected($siteId === $site->id)>{{ $site->name }}</option>@endforeach</select></div>
  <button type="submit" class="wb-btn wb-btn--outline wb-btn--neutral">{{ $ap('choose_site') }}</button>
  @if ($ready && $sites->isNotEmpty())<a class="wb-btn wb-btn--solid wb-btn--primary" href="{{ route('admin.automatic-pages.create', ['site' => $siteId]) }}">{{ $ap('create') }}</a>@endif
</form>
@if (! $ready)<div class="wb-alert wb-alert--soft wb-alert-warning">{{ $ap('schema_missing') }}</div>@else
<section class="wb-card"><div class="wb-card-header"><div><h2 class="wb-card-title">{{ $ap('title') }}</h2><p class="wb-card-description">{{ $ap('intro') }}</p></div></div><div class="wb-card-body"><div class="wb-table-wrap"><table class="wb-table" @include('webblocks-cms::admin.partials.table-sort-attributes')>
<thead><tr>@include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'name', 'label' => $ap('name')])@include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'status', 'label' => $ap('status')])<th>{{ $ap('site') }}</th>@include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'source_handle', 'label' => $ap('source')])@include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'base_path', 'label' => $ap('base_path')])<th>{{ __('webblocks-cms::admin.common.actions') }}</th></tr></thead>
<tbody>@forelse ($rules as $rule)<tr><td><a href="{{ route('admin.automatic-pages.records', $rule) }}">{{ $rule->name }}</a></td><td><span class="wb-status-pill wb-status-info">{{ $ap($rule->status) }}</span></td><td>{{ $rule->site->name }}</td><td><code dir="ltr">{{ $rule->source_handle }}</code></td><td><code dir="ltr">{{ $rule->base_path }}/{slug}</code></td><td><a class="wb-btn wb-btn--outline wb-btn--neutral wb-btn-sm" href="{{ route('admin.automatic-pages.records', $rule) }}">{{ $ap('inspect') }}</a></td></tr>@empty<tr><td colspan="6">{{ $ap('no_rules') }}</td></tr>@endforelse</tbody>
</table></div></div>@include('webblocks-cms::admin.partials.pagination', ['paginator' => $rules])</section>
@endif
@endsection

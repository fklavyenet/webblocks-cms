@extends('webblocks-cms::layouts.admin', ['title' => __('webblocks-cms::system_pages.title'), 'heading' => __('webblocks-cms::system_pages.title')])

@section('content')
    @include('webblocks-cms::admin.partials.page-header', ['title' => __('webblocks-cms::system_pages.title')])
    @include('webblocks-cms::admin.partials.flash')

    @if ($activeSite)
        <section class="wb-card wb-card-muted">
            <div class="wb-card-body">
                @include('webblocks-cms::admin.partials.listing-filters', [
                    'action' => route('admin.system-pages.index'),
                    'selects' => [[
                        'id' => 'system_pages_site',
                        'name' => 'site',
                        'label' => __('webblocks-cms::admin.sites.singular'),
                        'selected' => $activeSite->id,
                        'placeholder' => null,
                        'options' => $sites->pluck('name', 'id')->all(),
                    ]],
                ])
            </div>
        </section>

        <section class="wb-card">
            <div class="wb-card-header">
                <h2 class="wb-card-title">{{ $activeSite->name }}</h2>
                <p class="wb-card-description">{{ __('webblocks-cms::system_pages.help') }}</p>
            </div>
            <div class="wb-card-body">
                <div class="wb-table-wrap">
                    <table class="wb-table" aria-label="{{ __('webblocks-cms::system_pages.title') }}">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('webblocks-cms::system_pages.screen') }}</th>
                                <th scope="col">{{ __('webblocks-cms::system_pages.state') }}</th>
                                <th scope="col">{{ __('webblocks-cms::admin.common.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($systemPageDefinitions as $definition)
                                @php
                                    $design = $systemPageBindings->get($definition->key)?->page;
                                    $canEditDesign = in_array($definition->key, $editableSystemPageKeys, true);
                                    $editUrl = $design ? route('admin.pages.edit', ['page' => $design, 'return_url' => route('admin.system-pages.index', ['site' => $activeSite->id])]) : null;
                                @endphp
                                <tr>
                                    <th scope="row">
                                        @if ($canEditDesign)
                                            <a class="wb-link" href="{{ $editUrl }}">{{ $definition->label() }}</a>
                                        @else
                                            {{ $definition->label() }}
                                        @endif
                                        @if ($definition->key === 'core:error-503')
                                            <p class="wb-text-sm wb-text-muted">{{ __('webblocks-cms::system_pages.maintenance_help') }}</p>
                                        @endif
                                    </th>
                                    <td>{{ $design ? $design->workflowLabel() : __('webblocks-cms::system_pages.default') }}</td>
                                    <td class="wb-table-actions">
                                        <div class="wb-action-group">
                                            @if ($canEditDesign)
                                                <a class="wb-btn wb-btn--outline wb-btn--neutral wb-btn-sm" href="{{ $editUrl }}">{{ __('webblocks-cms::system_pages.edit') }}</a>
                                            @elseif (! $design && $canCreatePage)
                                                <form method="POST" action="{{ route('admin.pages.system.store') }}">
                                                    @csrf
                                                    <input type="hidden" name="site_id" value="{{ $activeSite->id }}">
                                                    <input type="hidden" name="key" value="{{ $definition->key }}">
                                                    <button class="wb-btn wb-btn--outline wb-btn--neutral wb-btn-sm" type="submit" data-wb-action-label="{{ __('webblocks-cms::modal-submit.preparing') }}">{{ __('webblocks-cms::system_pages.prepare') }}</button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    @else
        <div class="wb-alert wb-alert--soft wb-alert-info" role="status">{{ __('webblocks-cms::admin.pages.converter.no_sites_title') }}</div>
    @endif
@endsection

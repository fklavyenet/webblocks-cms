@php
    $formSiteId = old('site_id', $page->site_id ?: ($selectedSiteId ?? $sites->first()?->id));
    $canEditContent = $canEditContent ?? true;
    $pageFormLocale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale();
    $pageFormText = fn (string $key, array $replace = []) => app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class)->admin('page_form.'.$key, $pageFormLocale, $replace);
@endphp

<div class="wb-stack wb-gap-4">
    @if ($page->isSystemPage())
        <div class="wb-alert wb-alert--soft wb-alert-info" role="status">{{ __('webblocks-cms::system_pages.editor_help') }}</div>
        @if ($systemPageKey ?? null)
            <table class="wb-table wb-table-break"><tbody><tr><th scope="row">{{ __('webblocks-cms::system_pages.screen') }}</th><td>{{ $systemPageLabel ?? $page->title }}</td></tr></tbody></table>
            <div class="wb-accordion" data-wb-accordion>
                <details class="wb-accordion-item">
                    <summary class="wb-accordion-trigger" id="system-page-details-trigger">
                        <span>{{ __('webblocks-cms::system_pages.technical_details') }}</span>
                    </summary>
                    <div class="wb-accordion-body">
                    <div id="system-page-details-panel" role="region" aria-labelledby="system-page-details-trigger">
                        <table class="wb-table wb-table-break"><tbody><tr><th scope="row">{{ __('webblocks-cms::system_pages.technical_identifier') }}</th><td><code dir="ltr">{{ $systemPageKey }}</code></td></tr></tbody></table>
                    </div>
                </div>
                </details>
            </div>
        @endif
    @endif
    <div class="wb-grid wb-grid-2">
        <div class="wb-stack-4 wb-gap-1">
            <div class="wb-stack-2 wb-field">
                @if ($page->exists)
                    <label>{{ $pageFormText('site') }}</label>
                    <input class="wb-input" type="text" value="{{ $page->site?->name ?? $pageFormText('site') }}" readonly>
                    <input type="hidden" name="site_id" value="{{ $page->site_id }}">
                    <span class="wb-text-sm wb-text-muted">{{ $pageFormText('existing_site_help') }}</span>
                @else
                    <label for="site_id">{{ $pageFormText('site') }}</label>
                    <select id="site_id" name="site_id" class="wb-select" required>
                        @foreach ($sites as $site)
                            <option value="{{ $site->id }}" @selected((string) $formSiteId === (string) $site->id)>{{ $site->name }}</option>
                        @endforeach
                    </select>
                @endif
            </div>
            <div class="wb-stack-2 wb-field">
                <label for="title">{{ $pageFormText('title') }}</label>
                <input dir="{{ isset($activeLocale) ? \WebBlocks\Cms\Support\Translations\LocaleDirection::for($activeLocale->code) : 'auto' }}" id="title" name="title" @disabled(! $canEditContent) class="wb-input" type="text" value="{{ old('title', $page->title) }}" required>
            </div>
            <div class="wb-stack-2 wb-field">
                <label for="slug">{{ $pageFormText('slug') }}</label>
                <input dir="ltr" id="slug" name="slug" @readonly($page->isSystemPage()) @disabled(! $canEditContent) class="wb-input" type="text" value="{{ old('slug', $page->slug) }}">
            </div>
        </div>
        <div class="wb-stack wb-gap-2">
            <div class="wb-stack-2 wb-field">
                <label>{{ $pageFormText('locale') }}</label>
                <input class="wb-input" type="text" value="{{ $pageFormText('default_locale') }}" disabled>
            </div>
            @if ($page->exists)
                <div class="wb-stack-2 wb-field">
                    <label>{{ $pageFormText('workflow') }}</label>
                    <input class="wb-input" type="text" value="{{ $page->workflowLabel() }}" disabled>
                </div>
            @endif
        </div>
    </div>

    @if (! $canEditContent)
        <div class="wb-alert wb-alert--soft wb-alert-info">
            {{ __('webblocks-cms::acl.edit_locked') }}
        </div>
    @endif
</div>

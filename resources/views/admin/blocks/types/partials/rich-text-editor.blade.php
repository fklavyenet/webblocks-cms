@php
    $adminLocale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale(request()->user());
    $adminTranslator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
    $adminText = fn (string $key, array $replace = []) => $adminTranslator->get('admin.blocks.partials.rich_text_editor.'.$key, $adminLocale, $replace);
    $translationNotice = $translationNotice ?? null;
    $inputName = $inputName ?? 'content';
    $inputId = $inputId ?? 'content';
    $value = old($inputName, $value ?? '');
    $contentDirection = isset($activeLocale) ? \WebBlocks\Cms\Support\Translations\LocaleDirection::for($activeLocale->code) : 'auto';
    $surfaceId = $inputId.'__surface';
@endphp

@include('webblocks-cms::admin.blocks.types.partials.rich-text-editor-assets')

<div class="wb-stack wb-gap-3">
    @if ($translationNotice)
        <div class="wb-alert wb-alert--soft wb-alert-info">
            <div>{{ $translationNotice }}</div>
        </div>
    @endif

    <div class="wb-stack wb-gap-1">
        <label for="{{ $surfaceId }}">{{ $adminText('rich_text') }}</label>

        <div class="wb-admin-rich-text-editor" data-wb-rich-text-editor data-wb-content-direction="{{ $contentDirection }}" data-word-count-singular="{{ $adminText('word_count_singular') }}" data-word-count-plural="{{ $adminText('word_count_plural') }}">
            <div class="wb-toolbar wb-toolbar-sm wb-admin-rich-text-toolbar" role="toolbar" aria-label="{{ $adminText('formatting') }}">
                <div class="wb-toolbar-start">
                    <div class="wb-action-group" role="group" aria-label="{{ $adminText('history') }}">
                        <button type="button" class="wb-btn wb-btn-sm wb-btn--ghost wb-btn--neutral" data-wb-rich-text-action="undo" aria-label="{{ $adminText('undo') }}" data-wb-tooltip="{{ $adminText('undo_shortcut') }}" disabled><i class="wb-icon wb-icon-rotate-ccw" aria-hidden="true"></i></button>
                        <button type="button" class="wb-btn wb-btn-sm wb-btn--ghost wb-btn--neutral" data-wb-rich-text-action="redo" aria-label="{{ $adminText('redo') }}" data-wb-tooltip="{{ $adminText('redo_shortcut') }}" disabled><i class="wb-icon wb-icon-rotate-cw" aria-hidden="true"></i></button>
                    </div>

                    <span class="wb-toolbar-divider" aria-hidden="true"></span>

                    <div class="wb-action-group" role="group" aria-label="{{ $adminText('inline_formatting') }}">
                        <button type="button" class="wb-btn wb-btn-sm wb-btn--ghost wb-btn--neutral" data-wb-rich-text-action="bold" aria-pressed="false" aria-label="{{ $adminText('bold') }}" data-wb-tooltip="{{ $adminText('bold_title') }}">B</button>
                        <button type="button" class="wb-btn wb-btn-sm wb-btn--ghost wb-btn--neutral" data-wb-rich-text-action="italic" aria-pressed="false" aria-label="{{ $adminText('italic') }}" data-wb-tooltip="{{ $adminText('italic_title') }}">I</button>
                        <button type="button" class="wb-btn wb-btn-sm wb-btn--ghost wb-btn--neutral" data-wb-rich-text-action="strikethrough" aria-pressed="false" aria-label="{{ $adminText('strikethrough') }}" data-wb-tooltip="{{ $adminText('strikethrough') }}"><s>S</s></button>
                        <button type="button" class="wb-btn wb-btn-sm wb-btn--ghost wb-btn--neutral" data-wb-rich-text-action="code" aria-pressed="false" aria-label="{{ $adminText('code') }}" data-wb-tooltip="{{ $adminText('code') }}"><i class="wb-icon wb-icon-code" aria-hidden="true"></i></button>
                    </div>

                    <span class="wb-toolbar-divider" aria-hidden="true"></span>

                    <div class="wb-action-group" role="group" aria-label="{{ $adminText('links') }}">
                        <button type="button" class="wb-btn wb-btn-sm wb-btn--ghost wb-btn--neutral" data-wb-rich-text-action="link" aria-pressed="false" aria-label="{{ $adminText('link') }}" data-wb-tooltip="{{ $adminText('link_title_shortcut') }}"><i class="wb-icon wb-icon-link" aria-hidden="true"></i></button>
                    </div>

                    <span class="wb-toolbar-divider" aria-hidden="true"></span>

                    <div class="wb-action-group" role="group" aria-label="{{ $adminText('lists') }}">
                        <button type="button" class="wb-btn wb-btn-sm wb-btn--ghost wb-btn--neutral" data-wb-rich-text-action="bullet-list" aria-pressed="false" aria-label="{{ $adminText('bullet_list') }}" data-wb-tooltip="{{ $adminText('bullet_list') }}"><i class="wb-icon wb-icon-list" aria-hidden="true"></i></button>
                        <button type="button" class="wb-btn wb-btn-sm wb-btn--ghost wb-btn--neutral" data-wb-rich-text-action="numbered-list" aria-pressed="false" aria-label="{{ $adminText('numbered_list') }}" data-wb-tooltip="{{ $adminText('numbered_list') }}"><i class="wb-icon wb-icon-list-ordered" aria-hidden="true"></i></button>
                        <button type="button" class="wb-btn wb-btn-sm wb-btn--ghost wb-btn--neutral" data-wb-rich-text-action="outdent" aria-label="{{ $adminText('outdent') }}" data-wb-tooltip="{{ $adminText('outdent') }}"><i class="wb-icon wb-icon-chevron-left wb-cms-rich-text-indent-icon" aria-hidden="true"></i></button>
                        <button type="button" class="wb-btn wb-btn-sm wb-btn--ghost wb-btn--neutral" data-wb-rich-text-action="indent" aria-label="{{ $adminText('indent') }}" data-wb-tooltip="{{ $adminText('indent') }}"><i class="wb-icon wb-icon-chevron-right wb-cms-rich-text-indent-icon" aria-hidden="true"></i></button>
                    </div>

                    <span class="wb-toolbar-divider" aria-hidden="true"></span>

                    <div class="wb-action-group" role="group" aria-label="{{ $adminText('blocks') }}">
                        <button type="button" class="wb-btn wb-btn-sm wb-btn--ghost wb-btn--neutral" data-wb-rich-text-action="quote" aria-pressed="false" aria-label="{{ $adminText('quote') }}" data-wb-tooltip="{{ $adminText('quote') }}"><i class="wb-icon wb-icon-quote" aria-hidden="true"></i></button>
                    </div>

                    <span class="wb-toolbar-divider" aria-hidden="true"></span>

                    <div class="wb-action-group" role="group" aria-label="{{ $adminText('cleanup') }}">
                        <button type="button" class="wb-btn wb-btn-sm wb-btn--ghost wb-btn--neutral" data-wb-rich-text-action="clear" aria-label="{{ $adminText('clear_formatting') }}" data-wb-tooltip="{{ $adminText('clear_formatting') }}">{{ $adminText('clear') }}</button>
                    </div>
                </div>
                <div class="wb-toolbar-end">
                    <button type="button" class="wb-btn wb-btn-sm wb-btn--ghost wb-btn--neutral" data-wb-rich-text-action="focus" aria-pressed="false" aria-label="{{ $adminText('focus_mode') }}" data-wb-tooltip="{{ $adminText('focus_mode') }}"><i class="wb-icon wb-icon-maximize2" aria-hidden="true"></i></button>
                </div>
            </div>

            <div
                id="{{ $surfaceId }}"
                class="wb-admin-rich-text-surface"
                contenteditable="true"
                dir="{{ $contentDirection }}"
                role="textbox"
                aria-label="{{ $adminText('rich_text') }}"
                aria-multiline="true"
                data-placeholder="{{ $adminText('placeholder') }}"
                data-wb-rich-text-surface
            ></div>

            <div class="wb-admin-rich-text-status wb-text-sm wb-text-muted"><span data-wb-rich-text-word-count></span></div>

            <textarea
                id="{{ $inputId }}"
                name="{{ $inputName }}"
                class="wb-textarea wb-admin-rich-text-input"
                rows="8"
                autocomplete="off"
                data-wb-rich-text-input
                hidden
            >{{ $value }}</textarea>
        </div>
        <div class="wb-text-sm wb-text-muted">{{ $adminText('help') }}</div>
        <div class="wb-text-sm wb-text-muted">{{ $adminText('shortcuts_help') }}</div>
    </div>
</div>

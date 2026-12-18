@php
  $text = fn (string $key, array $replace = []) => app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class)->get('appearance.'.$key, app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale(), $replace);
  $appearanceContext = ['site' => $site?->id, 'block_type_id' => $type?->id, 'edit_mode' => $mode, 'state' => $state, 'variant' => $variant, 'section' => $section];
  $formRoute = $type ? 'admin.appearance.types.update' : 'admin.appearance.update';
  $previewRoute = $type ? 'admin.appearance.types.preview' : 'admin.appearance.preview';
  $routeArgs = $site ? ['site' => $site, 'blockType' => $type] : [];
  $pageActions = $site && app(\WebBlocks\Cms\Policies\CmsNavigationPolicy::class)->visible(auth()->user(), 'admin.site-assets.index')
    ? '<a class="wb-btn wb-btn--outline wb-btn--neutral" href="'.e(route('admin.site-assets.index', ['site' => $site->id, 'tab' => 'fonts'])).'" data-appearance-navigation>'.e($text('manage_assets')).'</a>' : null;
@endphp

@extends('webblocks-cms::layouts.admin', ['title' => $text('title'), 'heading' => $text('title')])

@section('content')
  @include('webblocks-cms::admin.partials.page-header', ['title' => $text('title'), 'description' => $text('description'), 'actions' => $pageActions])
  @include('webblocks-cms::admin.partials.flash')
  @if (! $site)
    <div class="wb-alert wb-alert--soft wb-alert-info">{{ $text('no_site') }}</div>
  @else
    <div class="wb-tabs" data-wb-tabs data-wb-tabs-field="[name=appearance_section]" data-appearance-has-type="{{ $type ? '1' : '0' }}" data-wb-appearance data-preview-enabled="{{ $previewSupported ? '1' : '0' }}" data-preview-url="{{ route($previewRoute, $routeArgs) }}" data-preview-error="{{ $text('preview_error') }}" data-inherit-label="{{ $text('inherit') }}" data-inherited-label="{{ $text('inherited') }}" data-changed-label="{{ $text('changed') }}" data-unchanged-label="{{ $text('unchanged') }}" data-unknown-label="{{ $text('unmeasured') }}" data-pass-label="{{ $text('contrast_pass') }}" data-low-label="{{ $text('contrast_low') }}">
      <section class="wb-card wb-mb-4">
        <div class="wb-card-body wb-cluster wb-cluster-between wb-flex-wrap wb-appearance-context">
          @if ($sites->count() > 1)
            <form method="GET" action="{{ route('admin.appearance.index') }}" class="wb-cluster wb-cluster-2 wb-appearance-site" data-appearance-context-form data-appearance-site-form>
              <input type="hidden" name="section" value="{{ $section }}"><label for="appearance-site">{{ $text('site') }}</label>
              <select id="appearance-site" name="site" class="wb-input" data-appearance-site>@foreach ($sites as $option)<option value="{{ $option->id }}" @selected($site->id === $option->id)>{{ $option->name }}@if (($option->domain ?: $option->handle) !== $option->name) · {{ $option->domain ?: $option->handle }}@endif</option>@endforeach</select>
              <noscript><button class="wb-btn wb-btn--outline wb-btn--neutral" type="submit">{{ $text('select') }}</button></noscript>
            </form>
          @else
            <div class="wb-cluster wb-cluster-2 wb-appearance-site"><span>{{ $text('site') }}</span><strong>{{ $site->name }}@if (($site->domain ?: $site->handle) !== $site->name) · {{ $site->domain ?: $site->handle }}@endif</strong></div>
          @endif
          @if (! $type)
            <div class="wb-cluster wb-cluster-2"><label for="appearance-preset">{{ $text('preset') }}</label><select id="appearance-preset" class="wb-input" name="public_theme_preset" form="appearance-design-form" data-appearance-preset @disabled(! $canWrite)>@foreach (\WebBlocks\Cms\Models\Site::PUBLIC_THEME_PRESETS as $preset)<option value="{{ $preset }}" @selected(old('public_theme_preset', $site->resolvedPublicThemePreset()) === $preset)>{{ ucfirst($preset) }}</option>@endforeach</select>@error('public_theme_preset')<span class="wb-text-danger wb-text-sm">{{ $message }}</span>@enderror</div>
          @else
            <a class="wb-link" href="{{ route('admin.appearance.index', ['site' => $site->id, 'section' => 'site']) }}" data-appearance-navigation>{{ $text('preset') }}: {{ ucfirst($site->resolvedPublicThemePreset()) }}</a>
          @endif
          @if ($currentTheme?->name)
            <div class="wb-cluster wb-cluster-2"><span>{{ $text('theme') }}:</span><strong>{{ $currentTheme->name }} · {{ $currentTheme->version }}</strong></div>
          @endif
        </div>
      </section>
      <div class="wb-mb-4">
        <div class="wb-tabs-nav" role="tablist" aria-label="{{ $text('title') }}">
          @foreach (['site' => 'site_design', 'header' => 'header', 'footer' => 'footer', 'blocks' => 'block_styles'] as $tab => $label)
            <button type="button" class="wb-tabs-btn {{ $section === $tab ? 'is-active' : '' }}" id="appearance-tab-{{ $tab }}" role="tab" aria-selected="{{ $section === $tab ? 'true' : 'false' }}" aria-controls="appearance-section-{{ $tab }}" data-wb-tab="appearance-section-{{ $tab }}" data-appearance-url="{{ route('admin.appearance.index', ['site' => $site->id, 'section' => $tab]) }}">{{ $text($label) }}</button>
          @endforeach
        </div>

      </div>
      @if ($retainedValues->isNotEmpty())
        <div class="wb-alert wb-alert--soft wb-alert-warning wb-mb-4">
          <p>{{ $text('retained_help') }}</p>
          <details class="wb-collapse-panel"><summary class="wb-collapse-trigger">{{ $text('values') }}</summary><div class="wb-collapse-body"><div class="wb-table-wrap"><table class="wb-table"><thead><tr><th scope="col">{{ $text('setting') }}</th><th scope="col">{{ $text('saved_value') }}</th></tr></thead><tbody>@foreach ($retainedValues as $retained)<tr><th scope="row">{{ $retained->slug }} · {{ $retained->property_key }}</th><td>{{ $styles->value($retained) }}</td></tr>@endforeach</tbody></table></div></div></details>
        </div>
      @endif
      @if ($type)
        <form method="GET" action="{{ route('admin.appearance.index') }}" class="wb-filter-bar wb-filter-bar--fields wb-mb-4" data-appearance-context-form>
          <input type="hidden" name="site" value="{{ $site->id }}"><input type="hidden" name="block_type_id" value="{{ $type->id }}">
          <div class="wb-filter-bar-fields">
            <div class="wb-field"><label class="wb-label" for="appearance-edit-mode">{{ $text('colour_mode') }}</label><select class="wb-input" name="edit_mode" id="appearance-edit-mode">@foreach (['all','light','dark'] as $option)<option value="{{ $option }}" @selected($mode === $option)>{{ $text('modes.'.$option) }}</option>@endforeach</select></div>
            <div class="wb-field"><label class="wb-label" for="appearance-state">{{ $text('state') }}</label><select class="wb-input" name="state" id="appearance-state">@foreach (['normal','hover','focus-visible','active'] as $option)<option value="{{ $option }}" @selected($state === $option)>{{ $text('states.'.$option) }}</option>@endforeach</select></div>
            @if ($type->slug === 'header')<div class="wb-field"><label class="wb-label" for="appearance-variant">{{ $text('heading_level') }}</label><select class="wb-input" name="variant" id="appearance-variant">@foreach (range(1,6) as $level)<option value="h{{ $level }}" @selected($variant === 'h'.$level)>H{{ $level }}</option>@endforeach</select></div>
            @elseif ($variants->count() > 1)<div class="wb-field"><label class="wb-label" for="appearance-variant">{{ $text('variant') }}</label><select class="wb-input" name="variant" id="appearance-variant">@foreach ($variants as $option)<option value="{{ $option }}" @selected($variant === $option)>{{ $text('variants.'.$option) }}</option>@endforeach</select></div>@endif
            <div class="wb-filter-bar-actions"><button class="wb-btn wb-btn--outline wb-btn--neutral" type="submit">{{ $text('select') }}</button></div>
          </div>
        </form>
      @endif
      <form id="appearance-design-form" method="POST" action="{{ route($formRoute, $routeArgs + ['edit_mode' => $mode, 'state' => $state, 'variant' => $variant]) }}" data-appearance-form>
        @csrf @method('PATCH')
        <input type="hidden" name="appearance_section" value="appearance-section-{{ $section }}">
        <input type="hidden" name="expected_revision" value="{{ $revision }}"><input type="hidden" name="dependencies" value="{{ $dependencies }}">
        <div class="wb-appearance-workspace">
          <section class="wb-card wb-appearance-settings">
            <div class="wb-card-header wb-cluster wb-cluster-between wb-flex-wrap"><strong id="appearance-settings-title">{{ $type ? $text('type_settings') : $text('settings') }}</strong>@include('webblocks-cms::admin.appearance.actions')</div>
            <div class="wb-card-body wb-stack wb-stack-4" tabindex="0" role="region" aria-labelledby="appearance-settings-title">
              @if ($type)<p class="wb-text-sm wb-text-muted">{{ $text('type_scope') }}</p>@endif
              @if (! $canWrite)<div class="wb-alert wb-alert--soft wb-alert-info">{{ $text('read_only') }}</div>@endif
              @if ($type)
                @if ($canWrite)<div><button type="button" class="wb-btn wb-btn-sm wb-btn--outline wb-btn--neutral" data-appearance-reset-all>{{ $text('reset_type') }}</button></div>@endif
                <div class="wb-tabs-panel is-active" id="appearance-section-blocks" role="tabpanel" aria-labelledby="appearance-tab-blocks"><div class="wb-stack wb-stack-4">
                <div class="wb-cluster wb-cluster-between wb-flex-wrap"><strong>{{ $type->displayName() }}</strong><a class="wb-btn wb-btn--outline wb-btn--neutral" href="{{ route('admin.appearance.index', $appearanceContext + ['picker' => 1]) }}" data-appearance-navigation>{{ $text('choose_type') }}</a></div>
                @forelse ($fields->groupBy('part_key') as $part => $partFields)
                  <div class="wb-stack wb-stack-3" role="group" aria-labelledby="appearance-part-{{ $part }}">
                    <h2 class="wb-text-lg" id="appearance-part-{{ $part }}">{{ $text('parts.'.$part) }}</h2>
                    @foreach ($partFields as $field)
                      @php
                        $saved = $styles->value($values->get($field->context_id));
                        $value = old('values.'.$field->context_id, $saved);
                        $label = app(\WebBlocks\Cms\Support\Appearance\BlockStyleCatalog::class)->label($field);
                        $id = 'appearance-value-'.$field->context_id;
                      @endphp
                      <div class="wb-field wb-stack wb-stack-1" data-appearance-field data-context-id="{{ $field->context_id }}" data-part="{{ $part }}" data-kind="{{ $field->value_kind }}" data-binding="{{ $field->binding_key }}" data-unit="{{ $field->unit }}" data-css-property="{{ \WebBlocks\Cms\Support\Appearance\BlockStyleCatalog::BINDINGS[$field->binding_key][0] }}" data-saved="{{ $saved }}">
                        <label class="wb-label" for="{{ $id }}">{{ $label }}@if ($field->unit) ({{ $field->unit }})@endif</label>
                        <div class="wb-appearance-field-row {{ $field->value_kind === 'colour' ? 'has-colour' : '' }}">
                          @if ($field->value_kind === 'colour')<input type="color" class="wb-color" value="{{ $value ?: '#000000' }}" aria-label="{{ $label }}" data-appearance-colour @disabled(! $canWrite)>@endif
                          @if (in_array($field->value_kind, ['font','option'], true))
                            <select class="wb-input" id="{{ $id }}" name="values[{{ $field->context_id }}]" data-appearance-value @disabled(! $canWrite)>
                              <option value="">{{ $text('inherit') }}</option>
                              @if ($field->value_kind === 'font')
                                @if ($value && ! array_key_exists($value, $fonts))<option value="{{ $value }}" selected>{{ $text('font_unavailable', ['font' => $value]) }}</option>@endif
                                @foreach ($fonts as $stack => $fontLabel)<option value="{{ $stack }}" @selected($value === $stack)>{{ $fontLabel }}</option>@endforeach
                              @else @foreach ($field->options as $option)<option value="{{ $option->value }}" @selected($value === $option->value)>{{ app(\WebBlocks\Cms\Support\Appearance\BlockStyleCatalog::class)->label($option) }}</option>@endforeach @endif
                            </select>
                          @else
                            <input class="wb-input" id="{{ $id }}" type="{{ $field->value_kind === 'number' ? 'number' : 'text' }}" name="values[{{ $field->context_id }}]" value="{{ $value }}" placeholder="{{ $text('inherit') }}" @if ($field->value_kind === 'number') min="{{ $field->minimum }}" max="{{ $field->maximum }}" step="{{ $field->step }}" @endif data-appearance-value @disabled(! $canWrite)>
                          @endif
                          <button type="button" class="wb-action-btn" data-appearance-reset aria-label="{{ $text('reset_field', ['field' => $label]) }}" @disabled(! $canWrite)><i class="wb-icon wb-icon-rotate-ccw" aria-hidden="true"></i></button>
                        </div>
                        @error('values.'.$field->context_id)<div class="wb-text-danger wb-text-sm">{{ $message }}</div>@enderror
                      </div>
                    @endforeach
                  </div>
                @empty
                  <div class="wb-alert wb-alert--soft wb-alert-info">{{ $text($previewSupported ? 'no_state_fields' : 'unsupported_help') }}</div>
                @endforelse
                </div></div>
              @else
                <div class="wb-tabs-panel {{ $section === 'site' ? 'is-active' : '' }}" id="appearance-section-site" role="tabpanel" aria-labelledby="appearance-tab-site" @if ($section !== 'site') hidden aria-hidden="true" @endif><div class="wb-stack wb-stack-4">
                <p class="wb-text-sm wb-text-muted">{{ $text('site_scope') }}</p>
                @if ($canManageTheme)<a class="wb-link" href="{{ route('admin.sites.themes.index', $site) }}" data-appearance-navigation>{{ $text('manage_theme') }}</a>@endif
                @foreach (['brand_accent','brand_accent_secondary','brand_surface','brand_text'] as $key)
                  <div class="wb-field wb-stack wb-stack-1" data-appearance-field data-kind="colour" data-site-token="{{ ['brand_accent' => '--wb-public-accent', 'brand_accent_secondary' => '--wb-public-tone-accent-value', 'brand_surface' => '--wb-public-page-bg', 'brand_text' => '--wb-public-text'][$key] }}" data-saved="{{ $site->{$key} }}"><label class="wb-label" for="appearance-{{ $key }}">{{ app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class)->admin('site_form.'.$key) }}</label><div class="wb-appearance-field-row has-colour"><input type="color" class="wb-color" value="{{ old($key, $site->{$key}) ?: '#000000' }}" data-appearance-colour aria-label="{{ app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class)->admin('site_form.'.$key) }}" @disabled(! $canWrite)><input class="wb-input" type="text" id="appearance-{{ $key }}" name="{{ $key }}" value="{{ old($key, $site->{$key}) }}" placeholder="{{ $text('inherit') }}" data-appearance-value @disabled(! $canWrite)><button type="button" class="wb-btn wb-btn--outline wb-btn--neutral" data-appearance-reset @disabled(! $canWrite)>{{ $text('reset') }}</button></div></div>
                @endforeach
                @foreach (['brand_font_heading','brand_font_body'] as $key)
                  <div class="wb-field" data-appearance-field data-kind="font" data-site-font="{{ $key }}" data-saved="{{ $site->{$key} }}"><label class="wb-label" for="appearance-{{ $key }}">{{ app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class)->admin('site_form.'.$key) }}</label><select id="appearance-{{ $key }}" name="{{ $key }}" class="wb-input" data-appearance-value @disabled(! $canWrite)><option value="">{{ $text('inherit') }}</option>@if ($site->{$key} && ! array_key_exists($site->{$key}, $fonts))<option value="{{ $site->{$key} }}" selected>{{ $site->{$key} }}</option>@endif @foreach ($fonts as $stack => $fontLabel)<option value="{{ $stack }}" @selected(old($key, $site->{$key}) === $stack)>{{ $fontLabel }}</option>@endforeach</select></div>
                @endforeach
                @if ($slotColorsReady)
                  @include('webblocks-cms::admin.appearance.slot-colors', ['appearanceSlots' => $appearanceSlots->whereNotIn('slug', ['header', 'footer'])->values()])
                @endif
                </div></div>
                @foreach (['header', 'footer'] as $region)
                  <div class="wb-tabs-panel {{ $section === $region ? 'is-active' : '' }}" id="appearance-section-{{ $region }}" role="tabpanel" aria-labelledby="appearance-tab-{{ $region }}" @if ($section !== $region) hidden aria-hidden="true" @endif><div class="wb-stack wb-stack-4">
                    @include('webblocks-cms::admin.appearance.region')
                  </div></div>
                @endforeach
                <div class="wb-tabs-panel {{ $section === 'blocks' ? 'is-active' : '' }}" id="appearance-section-blocks" role="tabpanel" aria-labelledby="appearance-tab-blocks" @if ($section !== 'blocks') hidden aria-hidden="true" @endif><div class="wb-stack wb-stack-4">
                  <p>{{ $text('picker_help') }}</p>
                  <div><a class="wb-btn wb-btn--outline wb-btn--neutral" href="{{ route('admin.appearance.index', ['site' => $site->id, 'section' => 'blocks', 'picker' => 1]) }}" data-appearance-navigation>{{ $text('choose_type') }}</a></div>
                </div></div>
              @endif
              @if ($type)
                @foreach (['site' => 'site_design', 'header' => 'header', 'footer' => 'footer'] as $tab => $label)
                  <div class="wb-tabs-panel" id="appearance-section-{{ $tab }}" role="tabpanel" aria-labelledby="appearance-tab-{{ $tab }}" hidden aria-hidden="true"><a href="{{ route('admin.appearance.index', ['site' => $site->id, 'section' => $tab]) }}" data-appearance-navigation>{{ $text($label) }}</a></div>
                @endforeach
              @endif
            </div>
            <div class="wb-card-footer wb-stack wb-stack-2"><p class="wb-text-sm wb-text-muted">{{ $text('save_help') }}</p>@include('webblocks-cms::admin.appearance.actions')</div>
          </section>
            <section class="wb-card wb-appearance-preview" id="appearance-preview">
              <div class="wb-card-header wb-cluster wb-cluster-between wb-flex-wrap"><strong>{{ $text('preview') }}</strong><div class="wb-cluster wb-cluster-2 wb-appearance-preview-controls">
                <button type="button" class="wb-btn wb-btn--outline wb-btn--neutral wb-btn-icon" data-wb-toggle="modal" data-wb-target="#appearance-values" aria-haspopup="dialog" aria-label="{{ $text('values') }}" data-wb-tooltip="{{ $text('values') }}"><i class="wb-icon wb-icon-list-checks" aria-hidden="true"></i></button>
                <button type="button" class="wb-btn wb-btn--outline wb-btn--neutral wb-btn-icon" data-wb-toggle="modal" data-wb-target="#appearance-contrast" aria-haspopup="dialog" aria-label="{{ $text('contrast') }}" data-wb-tooltip="{{ $text('contrast') }}"><i class="wb-icon wb-icon-palette" aria-hidden="true"></i></button>
                @include('webblocks-cms::admin.appearance.preview-control', ['control' => 'mode', 'label' => $text('preview_mode'), 'selected' => in_array($mode, ['light','dark','auto'], true) ? $mode : 'light', 'choices' => ['light' => ['sun', $text('modes.light')], 'dark' => ['moon', $text('modes.dark')], 'auto' => ['sun-moon', $text('modes.auto')]]])
                @include('webblocks-cms::admin.appearance.preview-control', ['control' => 'width', 'label' => $text('width'), 'selected' => 'wide', 'choices' => ['wide' => ['monitor', $text('wide')], 'narrow' => ['smartphone', $text('narrow')]]])
              </div></div>
              <div class="wb-card-body">
                <div class="wb-alert wb-alert--soft wb-alert-danger wb-mb-3" data-appearance-error role="alert" hidden></div>
                @if ($previewSupported)
                <div class="wb-appearance-comparison" data-appearance-comparison>
                  @foreach (['current','candidate'] as $side)<div class="wb-stack wb-stack-2"><strong>{{ $text($side) }}</strong><div class="wb-appearance-viewport"><iframe class="wb-appearance-frame" title="{{ $text($side) }}" sandbox="allow-same-origin" data-appearance-frame="{{ $side }}"></iframe></div></div>@endforeach
                </div>
                @else
                  <div class="wb-alert wb-alert--soft wb-alert-info">{{ $text('unsupported_help') }}</div>
                @endif
                <p class="wb-text-sm wb-text-muted wb-mt-3">{{ $text($type ? 'preview_help' : 'site_preview_help') }}</p>
              </div>
            </section>
        </div>
      </form>
      <dialog class="wb-modal wb-modal-xl" id="appearance-contrast" aria-labelledby="appearance-contrast-title">
        <div class="wb-modal-dialog">
          <div class="wb-modal-header"><h2 class="wb-modal-title" id="appearance-contrast-title">{{ $text('contrast') }}</h2></div>
          <div class="wb-modal-body wb-stack wb-stack-3">
            <p class="wb-text-sm wb-text-muted">{{ $text('contrast_help') }}</p>
            <div class="wb-table-wrap"><table class="wb-table" aria-labelledby="appearance-contrast-title">
                <thead><tr><th scope="col">{{ $text('pair') }}</th><th scope="col">{{ $text('current') }}</th><th scope="col">{{ $text('candidate') }}</th></tr></thead>
                <tbody>
                  @if ($type)
                    @foreach (['text','link','button'] as $pair)
                      <tr data-appearance-contrast="{{ $pair }}"><th scope="row" class="wb-table-key">{{ $text('pairs.'.$pair) }}</th><td data-side="current">{{ $text('unmeasured') }}</td><td data-side="candidate">{{ $text('unmeasured') }}</td></tr>
                    @endforeach
                  @else
                    @foreach ($appearanceSlots as $slot)
                      <tr data-appearance-slot-contrast="{{ $slot->slug }}"><th scope="row" class="wb-table-key">{{ $slot->name }} · {{ $text('pairs.text') }}</th><td data-side="current">{{ $text('unmeasured') }}</td><td data-side="candidate">{{ $text('unmeasured') }}</td></tr>
                    @endforeach
                  @endif
                </tbody>
            </table></div>
          </div>
          <div class="wb-modal-footer"><button type="button" class="wb-btn wb-btn--outline wb-btn--neutral" data-wb-dismiss="modal">{{ app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class)->admin('common.close') }}</button></div>
        </div>
      </dialog>
        <dialog class="wb-modal wb-modal-xl" id="appearance-values" aria-labelledby="appearance-values-title">
          <div class="wb-modal-dialog">
            <div class="wb-modal-header"><h2 class="wb-modal-title" id="appearance-values-title">{{ $text('values') }}</h2></div>
            <div class="wb-modal-body">
              <div class="wb-table-wrap">
                <table class="wb-table" aria-labelledby="appearance-values-title">
                  <thead><tr><th scope="col">{{ $text('setting') }}</th><th scope="col">{{ $text('saved_value') }}</th><th scope="col">{{ $text('current') }}</th><th scope="col">{{ $text('candidate') }}</th><th scope="col">{{ $text('status') }}</th></tr></thead>
                  <tbody>
                    @if ($type)
                    @foreach ($fields as $field)
                      @include('webblocks-cms::admin.appearance.value-row', ['rowKey' => $field->context_id, 'rowLabel' => $text('parts.'.$field->part_key).' · '.app(\WebBlocks\Cms\Support\Appearance\BlockStyleCatalog::class)->label($field), 'savedValue' => $styles->value($values->get($field->context_id))])
                    @endforeach
                    @else
                      @include('webblocks-cms::admin.appearance.value-row', ['rowKey' => 'preset', 'rowLabel' => $text('preset'), 'savedValue' => $site->resolvedPublicThemePreset()])
                      @foreach (['brand_accent','brand_accent_secondary','brand_surface','brand_text','brand_font_heading','brand_font_body'] as $key)
                        @include('webblocks-cms::admin.appearance.value-row', ['rowKey' => 'appearance-'.$key, 'rowLabel' => app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class)->admin('site_form.'.$key), 'savedValue' => $site->{$key}])
                      @endforeach
                      @if ($slotColorsReady)
                        @foreach ($appearanceSlots as $slot)
                          @foreach (\WebBlocks\Cms\Support\Appearance\SlotColors::MODES as $slotMode)
                            @foreach (\WebBlocks\Cms\Support\Appearance\SlotColors::PROPERTIES as $property => $cssProperty)
                              @include('webblocks-cms::admin.appearance.value-row', ['rowKey' => 'appearance-slot-'.$slot->id.'-'.$slotMode.'-'.$property, 'rowLabel' => $text('slot_field', ['slot' => $slot->name, 'mode' => $text('modes.'.$slotMode), 'field' => $text('fields.'.$property)]), 'savedValue' => $slotColors[$slot->id][$slotMode][$property] ?? null])
                            @endforeach
                          @endforeach
                        @endforeach
                      @endif
                    @endif
                  </tbody>
                </table>
              </div>
            </div>
            <div class="wb-modal-footer"><button type="button" class="wb-btn wb-btn--outline wb-btn--neutral" data-wb-dismiss="modal">{{ app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class)->admin('common.close') }}</button></div>
          </div>
        </dialog>
      <dialog class="wb-modal" id="appearance-unsaved" aria-labelledby="appearance-unsaved-title"><div class="wb-modal-dialog"><div class="wb-modal-header"><h2 class="wb-modal-title" id="appearance-unsaved-title">{{ $text('unsaved') }}</h2></div><div class="wb-modal-body" data-appearance-unsaved-message data-navigation-help="{{ $text('unsaved_help') }}" data-preset-help="{{ $text('preset_unsaved_help') }}">{{ $text('unsaved_help') }}</div><div class="wb-modal-footer"><button type="button" class="wb-btn wb-btn--outline wb-btn--neutral" data-wb-dismiss="modal">{{ $text('keep_editing') }}</button><button type="button" class="wb-btn wb-btn--solid wb-btn--primary" data-appearance-discard>{{ $text('discard') }}</button></div></div></dialog>
    </div>
    @include('webblocks-cms::admin.pages.partials.slot-block-picker', [
      'pickerPurpose' => 'design', 'pickerSearch' => request('block_type_search', ''), 'isPickerOpen' => request()->boolean('picker'), 'slotModalMode' => 'select', 'pickerParentBlock' => null,
      'pickerBlockTypes' => $types, 'blockTypes' => $types, 'activeLocale' => (object) ['is_default' => true],
      'slotBlockRoute' => function (array $params = []) use ($site, $type) { if (isset($params['block_type_id'])) { unset($params['picker']); } return route('admin.appearance.index', array_merge(['site' => $site->id, 'section' => 'blocks', 'block_type_id' => $type?->id], $params)); },
      'slotBlockBaseRoute' => fn (array $params = []) => route('admin.appearance.index', ['site' => $site->id, 'section' => 'blocks'] + $params),
    ])
  @endif
@endsection

@push('admin-scripts')
  @include('webblocks-cms::admin.partials.admin-script', ['path' => 'cms/js/admin/appearance.js'])
@endpush

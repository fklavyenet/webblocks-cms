@php
    $adminLocale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale(request()->user());
    $adminTranslator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
    $adminText = fn (string $key) => $adminTranslator->get('admin.blocks.layout_shell.'.$key, $adminLocale);
@endphp

<div class="wb-stack wb-gap-3">
    <div class="wb-stack wb-gap-1">
        <label for="name">{{ $adminText('name') }}</label>
        <input id="name" name="name" class="wb-input" type="text" maxlength="100" value="{{ old('name', $block->layoutAdminName()) }}">
        <div class="wb-text-sm wb-text-muted">{{ $adminText('admin_name_help') }}</div>
    </div>

    <div class="wb-stack wb-gap-1">
        <label for="variant">{{ $adminText('variant_label') }}</label>
        <select id="variant" name="variant" class="wb-select">
            @foreach ([
                '' => $adminText('variant_default'),
                'flat' => $adminText('variant_flat'),
                'muted' => $adminText('variant_muted'),
                'highlight' => $adminText('variant_highlight'),
                'accent' => $adminText('variant_accent'),
            ] as $value => $label)
                <option value="{{ $value }}" @selected(old('variant', (string) ($block->variant ?? '')) === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <div class="wb-text-sm wb-text-muted">{{ $adminText('variant_help') }}</div>
    </div>

    @include('webblocks-cms::admin.blocks.types.partials.background-media-fields')

    <div class="wb-grid wb-grid-2">
        <div class="wb-stack wb-gap-1">
            <label for="card_url">{{ $adminText('card_url_label') }}</label>
            <input id="card_url" name="card_url" class="wb-input" type="text" maxlength="2048" value="{{ old('card_url', $block->cardUrl()) }}" placeholder="/page">
            <div class="wb-text-sm wb-text-muted">{{ $adminText('card_url_help') }}</div>
        </div>

        <div class="wb-stack wb-gap-1">
            <label for="card_target">{{ $adminText('card_target_label') }}</label>
            <select id="card_target" name="card_target" class="wb-select">
                <option value="_self" @selected(old('card_target', $block->cardTarget()) === '_self')>{{ $adminText('card_target_self') }}</option>
                <option value="_blank" @selected(old('card_target', $block->cardTarget()) === '_blank')>{{ $adminText('card_target_blank') }}</option>
            </select>
            <div class="wb-text-sm wb-text-muted">{{ $adminText('card_target_help') }}</div>
        </div>
    </div>

    <div class="wb-text-sm wb-text-muted">{{ $adminText('card_help') }}</div>
</div>

@if ($block->exists)
    @php
        $managedCardMedia = \WebBlocks\Cms\Support\Blocks\CardMedia::media($block);
        $cardMediaType = \WebBlocks\Cms\Models\BlockType::query()->where('slug', 'card_media')->first();
    @endphp
    @if ($cardMediaType)
        <div class="wb-card"><div class="wb-card-header">{{ __('webblocks-cms::card-media.title') }}</div><div class="wb-card-body">
            @if ($managedCardMedia)
                <a class="wb-btn wb-btn--outline wb-btn--neutral" href="{{ route('admin.blocks.edit', $managedCardMedia) }}">{{ __('webblocks-cms::card-media.edit') }}</a>
            @else
                <a class="wb-btn wb-btn--outline wb-btn--neutral" href="{{ route('admin.blocks.create', ['page_id' => $block->page_id, 'slot_type_id' => $block->slot_type_id, 'parent_id' => $block->id, 'block_type_id' => $cardMediaType->id]) }}">{{ __('webblocks-cms::card-media.add') }}</a>
            @endif
        </div></div>
    @endif
@endif

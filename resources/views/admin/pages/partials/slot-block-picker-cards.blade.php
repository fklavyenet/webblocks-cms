<div class="wb-grid wb-grid-3 wb-gap-3">
  @foreach ($cardBlockTypes as $blockType)
    @php
      $cardId = 'slot-block-picker-'.$cardScope.'-'.$blockType->id;
    @endphp
    <a
      href="{{ $slotBlockRoute($cardStateRouteParams + ['block_type_id' => $blockType->id]) }}"
      class="wb-card wb-slot-block-picker-card"
      aria-labelledby="{{ $cardId }}-name"
      aria-describedby="{{ $cardId }}-description"
      data-block-type-slug="{{ $blockType->slug }}"
      data-wb-slot-block-link
      data-base-url="{{ $slotBlockBaseRoute($cardStateRouteParams + ['block_type_id' => $blockType->id]) }}"
      @if ($cardScope === 'search')
        data-wb-slot-block-picker-search-text="{{ $searchTextFor($blockType) }}"
        @if (! $matchesSearch($blockType)) hidden @endif
      @endif
    >
      @if ($nativePreview = $blockTypePreviews->nativeView($blockType))
        <div class="wb-card-body" aria-hidden="true" inert>@include($nativePreview)</div>
      @else
      <div class="wb-slot-block-picker-preview" data-block-preview="{{ $blockTypePreviews->key($blockType) }}" aria-hidden="true">
        <img src="{{ $blockTypePreviews->url($blockType) }}" width="1448" height="1086" alt="" loading="lazy" decoding="async">
      </div>
      @endif
      <div class="wb-card-body wb-stack wb-gap-2">
        <strong id="{{ $cardId }}-name">{{ $blockType->displayName($slotBlockPickerAdminLocale) }}</strong>
        <div class="wb-cluster wb-cluster-2 wb-flex-wrap">
          <span class="wb-badge {{ $kindBadgeClass($blockType) }}">{{ $kindText($blockType) }}</span>
          @if (($pickerPurpose ?? '') === 'design' && ! $blockType->appearance_supported)
            <span class="wb-badge wb-badge-warning">{{ __('webblocks-cms::appearance.unsupported_badge') }}</span>
          @endif
          @if ($blockType->is_system && in_array($blockType->category, ['layout', 'content', 'navigation', 'advanced'], true))
            <span class="wb-badge">{{ $slotBlockPickerText('tabs.'.$blockType->category) }}</span>
          @endif
        </div>
        <span class="wb-text-sm wb-text-muted" id="{{ $cardId }}-description">{{ $blockType->displayDescription($slotBlockPickerAdminLocale) ?: $descriptionFor($blockType) }}</span>
      </div>
    </a>
  @endforeach
</div>

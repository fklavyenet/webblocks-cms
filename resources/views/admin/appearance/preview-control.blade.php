@php($selectedLabel = $label.': '.$choices[$selected][1])
<div class="wb-dropdown wb-dropdown-end" data-appearance-preview-control="{{ $control }}" data-label="{{ $label }}">
  <input type="hidden" id="appearance-preview-{{ $control }}" data-appearance-{{ $control }} value="{{ $selected }}">
  <button type="button" class="wb-btn wb-btn--outline wb-btn--neutral wb-theme-switcher-trigger" data-wb-toggle="dropdown" data-wb-target="#appearance-preview-{{ $control }}-menu" aria-controls="appearance-preview-{{ $control }}-menu" aria-expanded="false" aria-label="{{ $selectedLabel }}" data-wb-tooltip="{{ $selectedLabel }}" data-appearance-preview-trigger>
    <i class="wb-icon wb-icon-{{ $choices[$selected][0] }}" data-appearance-preview-icon aria-hidden="true"></i>
    <i class="wb-icon wb-icon-chevron-down wb-theme-switcher-chevron" aria-hidden="true"></i>
  </button>
  <div class="wb-dropdown-menu" id="appearance-preview-{{ $control }}-menu" popover="manual" role="menu" aria-label="{{ $label }}">
    @foreach ($choices as $value => [$icon, $choiceLabel])
      <button type="button" class="wb-dropdown-item {{ $selected === $value ? 'is-active' : '' }}" role="menuitemradio" aria-checked="{{ $selected === $value ? 'true' : 'false' }}" data-appearance-preview-choice="{{ $value }}" data-icon="{{ $icon }}" data-label="{{ $choiceLabel }}"><i class="wb-icon wb-icon-{{ $icon }}" aria-hidden="true"></i><span>{{ $choiceLabel }}</span></button>
    @endforeach
  </div>
</div>

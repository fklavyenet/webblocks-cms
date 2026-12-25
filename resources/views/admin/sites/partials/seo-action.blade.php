@php($actionLabel = $label . (! empty($context) ? ' · ' . $context : ''))
<a class="wb-btn wb-btn--ghost wb-btn--neutral wb-btn-sm wb-btn-icon" href="{{ $href }}" aria-label="{{ $actionLabel }}" data-wb-tooltip="{{ $actionLabel }}" data-wb-tooltip-wrap @if ($newTab ?? false) target="_blank" rel="noopener" @endif><i class="wb-icon wb-icon-{{ $icon }}" aria-hidden="true"></i></a>

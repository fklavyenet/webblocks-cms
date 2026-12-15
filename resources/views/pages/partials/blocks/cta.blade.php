@php
  $variant = $block->variant ?: 'default';
  $variant = in_array($variant, ['default', 'muted', 'soft', 'accent'], true) ? $variant : 'default';
  $ctaClasses = ['wb-card', 'wb-promo', 'wb-public-cta--'.$variant];
  $backgroundClass = $block->publicBackgroundMediaClass();
  $backgroundStyle = $block->publicBackgroundMediaStyle();

  if ($backgroundClass !== null) {
    $ctaClasses[] = $backgroundClass;
  }

  // `button_link` keeps its link in settings while the legacy `button` type uses
  // the url column, so an action needs whichever of the two its type owns.
  $actionBlocks = $block->children
    ->filter(fn ($child) => in_array($child->typeSlug(), ['button', 'button_link', 'cookie-settings'], true))
    ->filter(fn ($child) => $child->typeSlug() === 'cookie-settings'
      ? ($child->renderSite() && app(\WebBlocks\Cms\Support\Consent\ConsentConfiguration::class)->settings($child->renderSite())['enabled'])
      : filled($child->buttonLinkUrl() ?: $child->url) && filled($child->title))
    ->values();
@endphp

<section class="{{ implode(' ', $ctaClasses) }}" data-wb-public-block-type="{{ $block->publicBlockTypeAttribute() }}" {{ $block->publicStyleAttributes() }}@if ($backgroundStyle !== null) style="{{ $backgroundStyle }}"@endif>
  <div class="wb-card-body wb-promo-copy wb-stack wb-gap-3">
    @if ($block->subtitle)
      <p {{ $block->publicStyleAttributes('body') }} class="wb-eyebrow">{{ $block->subtitle }}</p>
    @endif

    @if ($block->title)
      <h2 {{ $block->publicStyleAttributes('title') }} class="wb-promo-title">{{ $block->title }}</h2>
    @endif

    @if ($block->content)
      <p {{ $block->publicStyleAttributes('body') }} class="wb-promo-text">{{ $block->content }}</p>
    @endif

    @include('webblocks-cms::pages.partials.blocks._actions', [
      'buttons' => $actionBlocks,
      'wrapperClass' => 'wb-promo-actions wb-cluster wb-cluster-2',
    ])
  </div>
</section>

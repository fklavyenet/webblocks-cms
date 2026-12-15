@php
  $settings = $block->decodedSettings();
  $eyebrow = $block->subtitle ?: trim((string) ($settings['eyebrow'] ?? $settings['subtitle'] ?? $settings['label'] ?? ''));
  $title = $block->title ?: trim((string) ($settings['headline'] ?? $settings['title'] ?? ''));
  $content = $block->content ?: trim((string) ($settings['body'] ?? $settings['content'] ?? $settings['copy'] ?? ''));
  $variant = $block->variant ?: 'default';
  $layout = trim((string) ($settings['layout'] ?? ($variant === 'centered' ? 'centered' : 'left')));
  $headingTag = in_array($settings['title_tag'] ?? null, ['h1', 'h2', 'h3'], true) ? $settings['title_tag'] : 'h1';
  $isFullBleed = $layout === 'full-bleed';
  $heroClasses = $isFullBleed ? ['wb-promo', 'wb-public-hero--full-bleed'] : ['wb-card', 'wb-promo'];
  $copyClasses = $isFullBleed
    ? ['wb-promo-copy', 'wb-stack', 'wb-gap-3']
    : ['wb-card-body', 'wb-promo-copy', 'wb-stack', 'wb-gap-3'];
  $mediaUrl = $block->publicBackgroundMediaUrl();
  // The split layout renders the hero media as a foreground image beside the
  // copy, so the same media is never also painted as a background.
  $isSplit = $layout === 'split' && $mediaUrl !== null;
  $backgroundClass = $isSplit ? null : $block->publicBackgroundMediaClass();
  $backgroundStyle = $isSplit ? null : $block->publicBackgroundMediaStyle();

  if ($isSplit) {
    $heroClasses[] = 'wb-promo--split';
    if (\WebBlocks\Cms\Support\Blocks\MobileContentOrder::reverses($block->appearanceSetting('mobile_order'), false)) {
      $heroClasses[] = 'wb-public-hero--media-first-mobile';
    }
  }

  if ($isFullBleed) {
    $copyClasses[] = 'wb-public-hero__copy';
  }

  if (in_array($variant, ['muted', 'soft'], true)) {
    $heroClasses[] = 'wb-card-muted';
  }

  if ($variant === 'accent') {
    $heroClasses[] = 'wb-card-accent';
  }

  if ($layout === 'centered') {
    $copyClasses[] = 'wb-text-center';
  }

  if ($backgroundClass !== null) {
    $heroClasses[] = $backgroundClass;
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

<section class="{{ implode(' ', $heroClasses) }}" data-wb-public-block-type="{{ $block->publicBlockTypeAttribute() }}" {{ $block->publicStyleAttributes() }}@if ($backgroundStyle !== null) style="{{ $backgroundStyle }}"@endif>
  <div class="{{ implode(' ', $copyClasses) }}">
    @if ($eyebrow !== '')
      <p {{ $block->publicStyleAttributes('body') }} class="wb-eyebrow">{{ $eyebrow }}</p>
    @endif

    @if ($title !== '')
      <{{ $headingTag }} {{ $block->publicStyleAttributes('title') }} class="wb-promo-title">{{ $title }}</{{ $headingTag }}>
    @endif

    @if ($content !== '')
      <p {{ $block->publicStyleAttributes('body') }} class="wb-promo-text">{{ $content }}</p>
    @endif

    @include('webblocks-cms::pages.partials.blocks._actions', [
      'buttons' => $actionBlocks,
      'wrapperClass' => 'wb-promo-actions wb-cluster wb-cluster-2',
    ])
  </div>

  @if ($isSplit)
    <figure class="wb-promo-media">
      @if ($block->publicMobileMediaUrl() !== null)
        <picture>
          @include('webblocks-cms::pages.partials.blocks._mobile-image-source', ['mobileVariant' => null])
      @endif
      <img src="{{ $mediaUrl }}" alt="" loading="lazy" decoding="async">
      @if ($block->publicMobileMediaUrl() !== null)
        </picture>
      @endif
    </figure>
  @endif
</section>

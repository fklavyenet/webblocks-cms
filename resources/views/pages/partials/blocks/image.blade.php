@php
  $image = $block->media;
  $boundImageSource = $block->boundPublicValue('image_source');
  $imageSource = is_string($boundImageSource) && preg_match('/^(https?:\/\/|\/)/i', $boundImageSource)
    ? $boundImageSource
    : $image?->transformUrl('content');
  $responsiveCandidates = $image?->responsiveCandidates() ?? [];
  $srcset = count($responsiveCandidates) >= 2
    ? collect($responsiveCandidates)->map(fn ($candidate) => $candidate->url.' '.$candidate->width.'w')->implode(', ')
    : null;
  $caption = trim((string) $block->boundPublicValue('title', $block->title ?? ''));
  $altText = trim((string) $block->boundPublicValue('subtitle', $block->subtitle ?? ''));
  $fallbackAltText = trim((string) ($image?->alt_text ?: $image?->title ?: $caption ?: 'Image'));
  $resolvedAltText = $altText !== '' ? $altText : $fallbackAltText;
  $href = trim((string) $block->boundPublicValue('url', $block->url ?? ''));
  if (! ($cardMediaInteractive ?? true)) { $href = ''; }
  $linkAttributes = '';
  $viewerEnabled = ($cardMediaInteractive ?? true) && (bool) $block->setting('viewer_enabled', false);
  $viewerGroup = trim((string) $block->setting('viewer_group', 'page-images')) ?: 'page-images';
  $viewerRegistry = app(\WebBlocks\Cms\Support\Blocks\PublicOverlayRegistry::class);
  $viewerId = $viewerRegistry->imageViewerId($viewerGroup);
  $fullImageSource = $image?->url() ?: $imageSource;

  if ($href !== '' && preg_match('/^(https?:\/\/|\/|#|mailto:|tel:)/i', $href)) {
    $linkAttributes = ' href="'.e($href).'"';
  } else {
    $href = '';
  }

  $opensViewer = $viewerEnabled && $href === '' && $fullImageSource;

  if ($opensViewer) {
    $viewerRegistry->registerImageViewerItem($viewerGroup, (int) $block->id, [
      'thumbnail_url' => $imageSource,
      'full_url' => $fullImageSource,
      'alt' => $resolvedAltText,
      'caption' => $caption,
      'meta' => '',
      'width' => $image?->width,
      'height' => $image?->height,
      'srcset' => $srcset,
    ], $block->renderLocaleCode());
  }
@endphp

@if ($imageSource)
  <figure @if($cardMediaFrame ?? false) class="{{ \WebBlocks\Cms\Support\Blocks\CardMedia::frameClass($block) }}" style="{{ \WebBlocks\Cms\Support\Blocks\CardMedia::focusStyle($block) }}" @else class="wb-stack wb-gap-2" @endif data-wb-public-block-type="{{ $block->publicBlockTypeAttribute() }}">
    @if ($cardMediaFrame ?? false)<div class="wb-card-media-viewport">@endif
    @if ($href !== '' || $opensViewer)
      <a
        @if ($opensViewer)
          href="{{ $fullImageSource }}"
          class="wb-gallery-trigger"
          data-wb-gallery-target="#{{ $viewerId }}"
          data-wb-gallery-group="{{ $viewerGroup }}"
          data-wb-gallery-full="{{ $fullImageSource }}"
          data-wb-gallery-alt="{{ $resolvedAltText }}"
          @if ($caption !== '') data-wb-gallery-caption="{{ $caption }}" @endif
          @if ($image?->width) data-wb-gallery-width="{{ $image->width }}" @endif
          @if ($image?->height) data-wb-gallery-height="{{ $image->height }}" @endif
        @else
          {!! $linkAttributes !!}
        @endif
      >
    @endif
    @if ($block->publicMobileMediaUrl('content') !== null)
      <picture>
        @include('webblocks-cms::pages.partials.blocks._mobile-image-source', ['mobileVariant' => 'content'])
    @endif
    <img
      src="{{ $imageSource }}"
      @if ($srcset) srcset="{{ $srcset }}" sizes="(max-width: 800px) 100vw, 1280px" @endif
      alt="{{ $resolvedAltText }}"
      loading="lazy"
      decoding="async"
      @if ($image?->width) width="{{ $image->width }}" @endif
      @if ($image?->height) height="{{ $image->height }}" @endif
    >
    @if ($block->publicMobileMediaUrl('content') !== null)
      </picture>
    @endif
    @if ($href !== '' || $opensViewer)
      </a>
    @endif

    @if (($cardMediaFrame ?? false) && isset($cardMediaOverlayContent))<div class="wb-card-content">{!! $cardMediaOverlayContent !!}</div>@endif
    @if ($cardMediaFrame ?? false)</div>@endif
    @if ($caption !== '')
      <figcaption>{{ $caption }}</figcaption>
    @endif
  </figure>
@endif

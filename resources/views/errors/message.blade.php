<div class="wb-error-shell">
    <main class="wb-error-content wb-stack wb-stack-4">
        @if ($brand !== '')
            <p class="wb-error-brand">
                @if ($code === 404)
                    <a href="{{ $destination }}" class="wb-error-brand-link">{{ $brand }}</a>
                @else
                    {{ $brand }}
                @endif
            </p>
        @endif
        @include('webblocks-cms::errors.landscape', ['errorCode' => $code])
        <h1>{{ $text('title') }}</h1>
        <p class="wb-error-description">{{ $text('body') }}</p>
        {{-- The empty 503 link retries this URL, including its query, even in pre-rendered HTML. --}}
        <p>
            <a href="{{ $destination }}" class="wb-btn wb-btn--solid wb-btn--primary">
                @unless ($code === 413 && $panel)
                    <i class="wb-icon {{ $code === 503 ? 'wb-icon-refresh-cw' : 'wb-icon-home' }}" aria-hidden="true"></i>
                @endunless
                {{ $text('cta') }}
            </a>
        </p>
        <small class="wb-sr-only">@if ($code !== 413){{ $text('eyebrow') }} · @endif{{ $code }}</small>
    </main>
</div>

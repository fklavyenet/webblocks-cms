@php
    $navbarArrangement = app(\WebBlocks\Cms\Support\Blocks\NavbarLogo::class)->composition(collect($navbarChildren), $blockStyleCandidate ?? []);
@endphp

@if ($navbarArrangement)
    @php($navbarDirection = \WebBlocks\Cms\Support\Translations\LocaleDirection::for($navbarArrangement['brand']->renderLocaleCode() ?? app()->getLocale()))
    @php($navbarLeading = $navbarArrangement['position'] === 'center' ? $navbarArrangement['others']->filter(fn ($child) => $child->typeSlug() === 'navbar-navigation') : collect())
    @php($navbarTrailing = $navbarArrangement['others']->reject(fn ($child) => $navbarLeading->contains($child)))
    <div class="wb-cms-navbar-placement" data-wb-logo-position="{{ $navbarArrangement['position'] }}">
        @if ($navbarArrangement['position'] === 'center')
            <div class="wb-cms-navbar-leading wb-cluster wb-cluster-3" dir="{{ $navbarDirection }}">
                @foreach ($navbarLeading as $navbarChild)
                    @include('webblocks-cms::pages.partials.block', ['block' => $navbarChild])
                @endforeach
            </div>
        @endif
        <div class="wb-cms-navbar-logo" dir="{{ $navbarDirection }}">
            @include('webblocks-cms::pages.partials.block', ['block' => $navbarArrangement['brand']])
        </div>
        <div class="wb-cms-navbar-content wb-cluster wb-cluster-3" dir="{{ $navbarDirection }}">
            @foreach ($navbarTrailing as $navbarChild)
                @include('webblocks-cms::pages.partials.block', ['block' => $navbarChild])
            @endforeach
        </div>
    </div>
@else
    @foreach ($navbarChildren as $navbarChild)
        @include('webblocks-cms::pages.partials.block', ['block' => $navbarChild])
    @endforeach
@endif

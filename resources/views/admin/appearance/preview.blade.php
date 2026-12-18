@extends('webblocks-cms::layouts.public')

@section('content')
  <main class="wb-container wb-py-6" data-wb-appearance-scene>
    @if ($block->typeSlug() === 'navbar-brand')
      <nav class="wb-navbar">
        @include('webblocks-cms::pages.partials.navbar-children', ['navbarChildren' => collect([$block])])
      </nav>
    @else
      @include('webblocks-cms::pages.partials.block', ['block' => $block])
    @endif
  </main>
@endsection

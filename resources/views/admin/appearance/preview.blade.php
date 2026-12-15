@extends('webblocks-cms::layouts.public')

@section('content')
  <main class="wb-container wb-py-6" data-wb-appearance-scene>
    @include('webblocks-cms::pages.partials.block', ['block' => $block])
  </main>
@endsection

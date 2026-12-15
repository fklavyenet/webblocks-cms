@php
    $class = $block->plainTextAlignmentClass();
    $classAttribute = $class ? ' class="'.$class.'"' : '';
@endphp

<p{!! $classAttribute !!} {{ $block->publicStyleAttributes() }} >{{ (string) $block->boundPublicValue('content', $block->content ?? '') }}</p>

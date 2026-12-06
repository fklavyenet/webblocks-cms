@php($feedbackCssPath = public_path('cms/css/feedback.css'))
@if (is_file($feedbackCssPath))
    <link rel="stylesheet" href="{{ asset('cms/css/feedback.css') }}?v={{ filemtime($feedbackCssPath) }}">
@endif

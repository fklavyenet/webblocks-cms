<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \WebBlocks\Cms\Support\Translations\LocaleDirection::for(app()->getLocale()) }}">
<head><meta charset="utf-8"></head>
<body>
@foreach ($messages as $message)
<section>
<h2 dir="auto">{{ $message->subject }}</h2>
<p><bdi>{{ $message->name }}</bdi> &lt;<bdi dir="ltr">{{ $message->email }}</bdi>&gt;</p>
<p dir="auto">{!! nl2br(e($message->message)) !!}</p>
</section>
@endforeach
</body>
</html>

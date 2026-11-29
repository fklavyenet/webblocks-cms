@php
  $scriptPath = public_path($path);
  $scriptTranslationKeys = \WebBlocks\Cms\Support\Translations\AdminScriptTranslations::keys($path);
  if ($scriptTranslationKeys !== []) {
    $scriptLocale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale();
    $scriptTranslator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
  }
@endphp

@if (is_file($scriptPath))
  <script src="{{ asset($path) }}?v={{ filemtime($scriptPath) }}" defer
    @foreach ($scriptTranslationKeys as $scriptTranslationKey)
      data-wb-i18n-{{ str_replace('_', '-', $scriptTranslationKey) }}="{{ $scriptTranslator->admin('javascript.'.$scriptTranslationKey, $scriptLocale) }}"
    @endforeach
  ></script>
@endif

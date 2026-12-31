<?php

namespace WebBlocks\Cms\Support;

final class WebBlocks
{
  public const NAME = 'WebBlocks CMS';

  public const SLOGAN = 'A modern block-based CMS';

  public const HANDLE = 'webblocks-cms';

  public const VERSION = '1.172.4';

  public const UI_VERSION = 'v2.52.1';

  public const UI_CREDIT_TOKEN = '{{ webblocks.ui_credit }}';

  public const UI_PUBLIC_BASE = '/cms/webblocks-ui/'.self::UI_VERSION;

  public const UI_CSS_URL = self::UI_PUBLIC_BASE.'/webblocks-ui.css';

  public const ICONS_CSS_URL = self::UI_PUBLIC_BASE.'/webblocks-icons.css';

  public const UI_JS_URL = self::UI_PUBLIC_BASE.'/webblocks-ui.js';

  public const ICONS_MANIFEST_URL = self::UI_PUBLIC_BASE.'/webblocks-icons.json';

  public static function name(): string
  {
    return self::NAME;
  }

  public static function slogan(): string
  {
    return self::SLOGAN;
  }

  public static function handle(): string
  {
    return self::HANDLE;
  }

  public static function version(): string
  {
    return self::VERSION;
  }

  public static function uiVersion(): string
  {
    return self::UI_VERSION;
  }

  /** Compose a raw, localized screen title; authored record names stay intact. */
  public static function browserTitle(?string $screenTitle = null): string
  {
    $screenTitle = trim((string) $screenTitle);

    return $screenTitle === '' || $screenTitle === self::name()
      ? self::name()
      : $screenTitle.' - '.self::name();
  }

  public static function faviconUrl(string $filename, bool $rootRelative = false): string
  {
    $assetPath = 'cms/brand/'.$filename;
    $url = $rootRelative ? '/'.$assetPath : asset($assetPath);
    $path = dirname(__DIR__, 2).'/public/'.$assetPath;
    // The built-in error pages must still render if an asset is unavailable.
    $hash = @hash_file('sha256', $path);

    return $hash === false ? $url : $url.'?v='.substr($hash, 0, 12);
  }

  public static function uiCssUrl(): string
  {
    return self::UI_CSS_URL;
  }

  public static function iconsCssUrl(): string
  {
    return self::ICONS_CSS_URL;
  }

  public static function uiJsUrl(): string
  {
    return self::UI_JS_URL;
  }

  public static function iconsManifestUrl(): string
  {
    return self::ICONS_MANIFEST_URL;
  }
}

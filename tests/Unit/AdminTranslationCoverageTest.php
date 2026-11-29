<?php

namespace WebBlocks\Cms\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenCapabilities;
use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
use WebBlocks\Cms\Support\Translations\AdminScriptTranslations;
use WebBlocks\Cms\Support\Translations\PanelLanguageSource;

class AdminTranslationCoverageTest extends TestCase
{
  public function test_each_editor_script_receives_all_and_only_its_used_translation_keys(): void
  {
    foreach (['inline-block-builder', 'slot-block-tree', 'builder-items', 'asset-picker', 'gallery-items'] as $module) {
      $path = 'cms/js/admin/'.$module.'.js';
      $source = file_get_contents(dirname(__DIR__, 2).'/public/'.$path);
      preg_match_all('/i18n\(([^)]*)\)/', $source, $calls);
      preg_match_all("/'([^']+)'/", implode(' ', $calls[1]), $labels);
      $used = array_values(array_unique($labels[1]));
      $provided = array_map(static fn ($key) => str_replace('_', '-', $key), AdminScriptTranslations::keys($path));
      sort($used);
      sort($provided);
      $this->assertSame($used, $provided, $module);
    }
  }

  public function test_dynamic_admin_javascript_does_not_embed_english_ui_fallbacks(): void
  {
    $root = dirname(__DIR__, 2).'/public/cms/js/admin';
    $files = ['media-copy.js', 'inline-block-builder.js', 'slot-block-tree.js', 'builder-items.js', 'asset-picker.js', 'gallery-items.js'];
    $forbidden = ['Public URL copied.', 'Copy failed.', 'New Block', 'No blocks yet', 'Collapse child blocks', 'No items yet', 'New Item', 'Collapse item', 'Selected asset', 'Choose a file before uploading.', 'No overlay title', 'Selected image'];

    foreach ($files as $file) {
      $source = (string) file_get_contents($root.'/'.$file);
      foreach ($forbidden as $literal) {
        $this->assertStringNotContainsString($literal, $source, $file.' embeds an English UI fallback.');
      }
    }
  }

  public function test_every_admin_locale_has_every_english_key_and_placeholder(): void
  {
    $root = dirname(__DIR__, 2).'/resources/lang';
    $english = $this->flatten(require $root.'/en/admin.php');

    foreach (AdminLocaleResolver::SUPPORTED_LOCALES as $locale) {
      $catalogue = $this->flatten(require $root.'/'.$locale.'/admin.php');

      $this->assertSame([], array_keys(array_diff_key($english, $catalogue)), $locale.' is missing English admin translation keys.');
      foreach ($english as $key => $source) {
        preg_match_all('/:[A-Za-z_][A-Za-z0-9_]*/', (string) $source, $sourcePlaceholders);
        preg_match_all('/:[A-Za-z_][A-Za-z0-9_]*/', (string) $catalogue[$key], $translatedPlaceholders);
        sort($sourcePlaceholders[0]);
        sort($translatedPlaceholders[0]);
        $this->assertSame($sourcePlaceholders[0], $translatedPlaceholders[0], $locale.'.'.$key.' does not preserve placeholders.');
      }
    }
  }

  public function test_storage_report_locales_preserve_keys_and_placeholders(): void
  {
    $root = dirname(__DIR__, 2).'/resources/lang';
    $source = require $root.'/en/storage.php';
    foreach (AdminLocaleResolver::SUPPORTED_LOCALES as $locale) {
      $translated = require $root.'/'.$locale.'/storage.php';
      $this->assertSame(array_keys($source), array_keys($translated));
      foreach ($source as $key => $text) {
        preg_match_all('/:[A-Za-z_][A-Za-z0-9_]*/', $text, $expected);
        preg_match_all('/:[A-Za-z_][A-Za-z0-9_]*/', $translated[$key], $actual);
        sort($expected[0]);
        sort($actual[0]);
        $this->assertSame($expected[0], $actual[0], $locale.'.storage.'.$key);
      }
    }
  }

  public function test_panel_feedback_has_all_placeholders_and_core_token_permissions_have_localized_labels(): void
  {
    $root = dirname(__DIR__, 2).'/resources/lang';
    $feedback = $this->flatten(require $root.'/en/admin-feedback.php');
    $source = new PanelLanguageSource;

    foreach (AdminLocaleResolver::SUPPORTED_LOCALES as $locale) {
      $translations = $this->flatten(require $root.'/'.$locale.'/admin-feedback.php');
      $this->assertSame(array_keys($feedback), array_keys($translations), $locale);
      foreach ($feedback as $key => $english) {
        $this->assertNotSame('', trim($translations[$key]), $locale.'.'.$key);
        $this->assertSame($source->placeholders($english), $source->placeholders($translations[$key]), $locale.'.'.$key);
      }

      $admin = require $root.'/'.$locale.'/admin.php';
      foreach (CmsApiTokenCapabilities::LABELS as $capability => $english) {
        $key = str_replace(['.', '-'], '_', $capability);
        $this->assertArrayHasKey($key, $admin['api_tokens']['capabilities']['labels'], $locale.'.'.$key);
        if ($locale !== 'en') {
          $this->assertNotSame($english, $admin['api_tokens']['capabilities']['labels'][$key], $locale.'.'.$key);
        }
      }
    }
  }

  public function test_backup_retention_locales_preserve_keys_and_placeholders(): void
  {
    $root = dirname(__DIR__, 2).'/resources/lang';
    $source = require $root.'/en/backup-retention.php';
    foreach (AdminLocaleResolver::SUPPORTED_LOCALES as $locale) {
      $translated = require $root.'/'.$locale.'/backup-retention.php';
      $this->assertSame(array_keys($source), array_keys($translated));
      foreach ($source as $key => $text) {
        preg_match_all('/:[A-Za-z_][A-Za-z0-9_]*/', $text, $expected);
        preg_match_all('/:[A-Za-z_][A-Za-z0-9_]*/', $translated[$key], $actual);
        sort($expected[0]);
        sort($actual[0]);
        $this->assertSame($expected[0], $actual[0], $locale.'.backup-retention.'.$key);
      }
    }
  }

  /** @return array<string, mixed> */
  private function flatten(array $items, string $prefix = ''): array
  {
    $flattened = [];

    foreach ($items as $key => $value) {
      $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;
      $flattened += is_array($value) ? $this->flatten($value, $path) : [$path => $value];
    }

    return $flattened;
  }
}

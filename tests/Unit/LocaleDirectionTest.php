<?php

namespace WebBlocks\Cms\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WebBlocks\Cms\Support\Translations\LocaleDirection;

class LocaleDirectionTest extends TestCase
{
  #[DataProvider('locales')]
  public function test_direction_is_deterministic_without_a_language_pack_or_intl(?string $locale, string $direction): void
  {
    $this->assertSame($direction, LocaleDirection::for($locale));
  }

  public static function locales(): array
  {
    return [
      [null, 'ltr'], ['', 'ltr'], ['en', 'ltr'], ['tr-TR', 'ltr'], ['de', 'ltr'],
      [' ar_EG ', 'rtl'], ['ar', 'rtl'], ['ar-SA', 'rtl'], ['fa', 'rtl'],
      ['he', 'rtl'], ['iw', 'rtl'], ['ur', 'rtl'], ['ps', 'rtl'], ['dv', 'rtl'],
      ['yi', 'rtl'], ['ckb', 'rtl'], ['syr', 'rtl'], ['nqo', 'rtl'],
      ['ar-Latn', 'ltr'], ['en-Arab', 'rtl'], ['ff-Adlm-GN', 'rtl'],
      ['ku', 'ltr'], ['ku-Arab', 'rtl'], ['ku-IQ', 'rtl'], ['ku-Latn-IQ', 'ltr'],
      ['pa-IN', 'ltr'], ['pa-PK', 'rtl'], ['az-IR', 'rtl'], ['sd-IN', 'ltr'],
      ['sd-Arab-IN', 'rtl'], ['zz', 'ltr'], ['zz-Hebr', 'rtl'],
      ['ar<script>', 'ltr'], ["ar\n", 'rtl'], ['ar-Latn-extra-more', 'ltr'],
    ];
  }
}

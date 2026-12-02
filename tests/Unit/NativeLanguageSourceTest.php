<?php

namespace WebBlocks\Cms\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WebBlocks\Cms\Support\Translations\NativeLanguageSource;

final class NativeLanguageSourceTest extends TestCase
{
  public function test_the_shared_source_protocol_fixture_has_the_expected_fingerprint(): void
  {
    $fixture = json_decode(file_get_contents(__DIR__.'/../Support/Fixtures/native-language-source-sha256-v1.json'), true, flags: JSON_THROW_ON_ERROR);
    $this->assertSame($fixture['format'], NativeLanguageSource::CATALOG_FORMAT);
    $this->assertSame($fixture['sha256'], NativeLanguageSource::fingerprintForGroups($fixture['groups']));

    $reordered = array_reverse($fixture['groups'], true);
    foreach ($reordered as &$group) {
      $group = array_reverse($group, true);
    }
    unset($group);
    $this->assertSame($fixture['sha256'], NativeLanguageSource::fingerprintForGroups($reordered));
  }

  public function test_text_keys_groups_and_exact_whitespace_are_part_of_the_source_identity(): void
  {
    $groups = ['cms::source' => ['a' => 'A / B', 'b' => 'Café']];
    $hash = NativeLanguageSource::fingerprintForGroups($groups);
    foreach ([
      ['cms::source' => ['a' => 'A / B ', 'b' => 'Café']],
      ['cms::source' => ['a' => 'A / B', 'b' => 'Café', 'c' => '']],
      ['cms::source' => ['a' => 'A / B']],
      ['cms::other' => ['a' => 'A / B', 'b' => 'Café']],
      ['cms::source' => ['renamed' => 'A / B', 'b' => 'Café']],
    ] as $changed) {
      $this->assertNotSame($hash, NativeLanguageSource::fingerprintForGroups($changed));
    }
  }
}

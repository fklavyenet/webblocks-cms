<?php

namespace WebBlocks\Cms\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use WebBlocks\Cms\Support\Extensions\Ownership\RemovalManifest;

final class RemovalManifestTest extends TestCase
{
  public function test_optional_strict_data_only_contract(): void
  {
    $base = ['handle' => 'sample', 'version' => '1.2.0', 'label' => 'A "quoted" {label}'];
    $this->assertSame([], RemovalManifest::read(json_encode($base)));
    $common = ['scope' => 'installation', 'sensitivity' => 'personal', 'retention' => 'review',
      'sharing' => 'exclusive', 'since' => '1.0.0', 'until' => '2.0.0', 'action' => 'observe'];
    $name = '2026_12_10_000000_create_records';
    $table = ['id' => 'records', 'type' => 'table', 'name' => 'sample_records', 'migration' => $name,
      'columns' => ['id'], 'previous_names' => ['sample_archive']] + $common;
    $file = ['id' => 'export', 'type' => 'file', 'record' => 'records', 'directory' => 'exports',
      'file_id' => 'report.pdf', 'disk' => 'local'] + $common;
    $external = ['type' => 'external', 'id' => 'notify', 'service' => 'webhook', 'responsible' => 'operator',
      'check' => 'review_endpoints', 'action' => 'manual', 'scope' => 'external'] + $common;
    $items = [$table, $file, $external, ['type' => 'migration', 'name' => $name, 'id' => 'create'] + $common];
    foreach (['block', 'setting', 'permission', 'job', 'system_page', 'content_source'] as $type) {
      $items[] = ['id' => $type, 'type' => $type, 'key' => 'sample::records', 'action' => 'reference'] + $common;
    }
    $encode = fn ($items) => json_encode($base + ['removal' => ['schema_version' => 1, 'resources' => $items]]);
    $valid = $encode($items);
    $this->assertCount(10, RemovalManifest::read($valid, 'sample', '1.2.0'));
    $invalid = [
      ['{"removal":null}'], [$valid, 'sample', '1.2.1'], [$valid, 'another'], [$valid, 'sample', '1.2.0', 'herne'],
      [str_replace('"schema_version":1', '"schema_version":2', $valid)],
      [str_replace('"schema_version":1', '"schema_version":2,"schema_versi\u006fn":1', $valid)],
      [$encode([])], [$encode([$file])], [$encode([$table, $table])],
      [$encode([$table, ['id' => 'alias', 'name' => 'sample_archive'] + $table])],
      [$encode([$table, ['directory' => '../outside'] + $file])], [$encode([$table, ['file_id' => '*.pdf'] + $file])],
      [$encode([['token' => 'secret-value'] + $external])], [$encode([['check' => 'phpinfo()'] + $external])],
    ];
    foreach (['type' => 'command', 'action' => 'delete', 'since' => '1.3.0', 'until' => '1.2.0', 'name' => 'users;DROP',
      'callback' => 'exec', 'where' => '1=1', 'sql' => 'secret-value', 'columns' => ['*']] as $field => $value) {
      $invalid[] = [$encode([[$field => $value] + $table])];
    }
    foreach ($invalid as $i => $args) {
      try {
        RemovalManifest::read(...$args);
        $this->fail("Accepted malformed declaration $i");
      } catch (RuntimeException $exception) {
        $this->assertStringNotContainsString('secret-value', $exception->getMessage());
      }
    }
  }
}

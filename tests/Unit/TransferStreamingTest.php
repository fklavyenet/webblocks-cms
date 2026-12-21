<?php

namespace WebBlocks\Cms\Tests\Unit;

use JsonException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use WebBlocks\Cms\Support\Sites\ExportImport\TransferFile;
use WebBlocks\Cms\Support\Sites\ExportImport\TransferJson;

class TransferStreamingTest extends TestCase
{
  public function test_json_round_trip_keeps_unicode_escapes_nested_values_and_scalar_types(): void
  {
    $expected = [['text' => str_repeat('a', 65520).'["quoted"]\\İ😀', 'nested' => [null, true, false, 1, 1.5, ['x' => ']']]], []];
    $file = tmpfile();
    try {
      TransferJson::write($file, (function () use ($expected) {
      yield from $expected;
      })());
      rewind($file);
      $this->assertSame($expected, iterator_to_array((new TransferJson($file))->rows()));
    } finally {
      fclose($file);
    }
  }

  public static function invalidJson(): array
  {
    return array_map(fn ($value) => [$value], ['[{},]', '[{}', '[] junk', '[{]}]', '["unterminated]', '[true false]', '{"not":"list"}', '[,]']);
  }

  #[DataProvider('invalidJson')]
  public function test_malformed_input_is_rejected_even_at_the_end(string $json): void
  {
    $file = tmpfile();
    fwrite($file, $json);
    rewind($file);
    try {
      $this->expectException(JsonException::class);
      iterator_to_array((new TransferJson($file))->rows());
    } finally {
      fclose($file);
    }
  }

  public function test_file_rebasing_crosses_buffer_boundaries_and_binary_copies_stay_exact(): void
  {
    $source = tmpfile();
    $target = tempnam(sys_get_temp_dir(), 'cms-transfer-test-');
    $original = str_repeat('x', 65530).'/site/source/fonts/a.woff2'.str_repeat('y', 65530).'/site/source/end';
    fwrite($source, $original);
    rewind($source);
    try {
      TransferFile::copy($source, $target, '/site/source/', '/site/imported/');
      $this->assertSame(str_replace('/site/source/', '/site/imported/', $original), file_get_contents($target));
      rewind($source);
      TransferFile::copy($source, $target);
      $this->assertSame($original, file_get_contents($target));
    } finally {
      fclose($source);
      unlink($target);
    }
  }

  public function test_the_eight_mebibyte_record_boundary_excludes_spool_framing(): void
  {
    $script = tempnam(sys_get_temp_dir(), 'cms-transfer-boundary-');
    $autoload = var_export(dirname(__DIR__, 2).'/vendor/autoload.php', true);
    file_put_contents($script, '<?php require '.$autoload.';'.<<<'PHP_SCRIPT'
$rows = new \WebBlocks\Cms\Support\Sites\ExportImport\TransferRows(function () {
  yield ['body' => str_repeat('x', 8388608 - 11)];
});
if (count($rows) !== 1 || strlen($rows->slice(0, 1)[0]['body']) !== 8388608 - 11) { exit(2); }
foreach ($rows as $row) {
  if (strlen(json_encode($row)) !== 8388608) { exit(3); }
}
echo 'boundary preserved';
PHP_SCRIPT);
    try {
      $process = new Process([PHP_BINARY, '-d', 'memory_limit=1G', $script]);
      $process->setTimeout(30);
      $process->mustRun();
      $this->assertSame('boundary preserved', $process->getOutput());
    } finally {
      unlink($script);
    }
  }

  public function test_an_eighty_megabyte_json_list_reads_and_writes_under_a_48m_limit(): void
  {
    $script = tempnam(sys_get_temp_dir(), 'cms-transfer-memory-');
    $autoload = var_export(dirname(__DIR__, 2).'/vendor/autoload.php', true);
    file_put_contents($script, '<?php require '.$autoload.';'.<<<'PHP_SCRIPT'
$file = tmpfile();
$rows = function () { for ($i = 0; $i < 20000; $i++) { yield ['id' => $i, 'text' => str_repeat('x', 4096)]; } };
\WebBlocks\Cms\Support\Sites\ExportImport\TransferJson::write($file, $rows());
$bytes = ftell($file);
rewind($file);
$count = 0;
foreach ((new \WebBlocks\Cms\Support\Sites\ExportImport\TransferJson($file))->rows() as $row) {
  if ($row['id'] !== $count || strlen($row['text']) !== 4096) { exit(2); }
  $count++;
}
echo json_encode([$count, $bytes, memory_get_peak_usage(true)]);
fclose($file);
PHP_SCRIPT);
    try {
      $process = new Process([PHP_BINARY, '-d', 'memory_limit=48M', $script]);
      $process->setTimeout(90);
      $process->mustRun();
      [$count, $bytes, $peak] = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
      $this->assertSame(20000, $count);
      $this->assertGreaterThan(80000000, $bytes);
      $this->assertLessThan(16777216, $peak);
    } finally {
      unlink($script);
    }
  }
}

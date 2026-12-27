<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use WebBlocks\Cms\Models\PluginLifecycle;
use WebBlocks\Cms\Support\Plugins\InstalledPluginRepository;
use WebBlocks\Cms\Support\Plugins\PluginRegistry;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;
use WebBlocks\Cms\Tests\TestCase;

class PluginStateMemoTest extends TestCase
{
  private string $root;

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function setUp(): void
  {
    parent::setUp();
    $this->root = sys_get_temp_dir().'/wb-plugin-memo-'.bin2hex(random_bytes(8));
    File::ensureDirectoryExists($this->root.'/example/1.0.0');
    config(['webblocks-plugins.install.root' => $this->root]);
  }

  protected function tearDown(): void
  {
    File::deleteDirectory($this->root);
    parent::tearDown();
  }

  #[Test]
  public function scalar_checks_are_bounded_by_coordinates_and_never_hydrate_documents(): void
  {
    $this->state();
    $this->state('1.0.0');
    $repository = app(InstalledPluginRepository::class);
    $queries = $this->queries(function () use ($repository): void {
      for ($index = 0; $index < 50; $index++) {
        $this->assertFalse($repository->isDisabled('example'));
        $this->assertSame('1.0.0', $repository->enabledVersion('example'));
        $this->assertFalse($repository->runtimeFailed('example', '1.0.0'));
        $this->assertFalse($repository->isDisabled('absent'));
      }
    });
    $selects = array_filter($queries, fn ($query) => str_contains($query['query'], 'from "wbcms_plugin_lifecycles"'));
    $this->assertCount(3, $selects); // Two present coordinates and one absent key.
    $this->assertSame([], array_values(array_filter($queries, fn ($q) => str_contains($q['query'], 'wbcms_persistent_'))));
    app()->instance('request', Request::create('/next'));
    $this->assertNotEmpty($this->queries(fn () => $repository->enabledVersion('example')));
    app()->forgetScopedInstances();
    $this->assertNotEmpty($this->queries(fn () => $repository->enabledVersion('example')));
  }

  #[Test]
  public function payloads_remain_complete_and_database_writes_and_rollback_invalidate_reads(): void
  {
    $state = $this->state('1.0.0');
    $repository = app(InstalledPluginRepository::class);
    $expected = ['status' => 'success', 'details' => ['nested' => ['kept', 'intact']]];
    $this->assertSame($expected, $repository->setupResult('example', '1.0.0'));
    $this->assertSame([], $this->queries(fn () => $repository->setupResult('example', '1.0.0')));
    DB::beginTransaction();
    $state->forceFill(['setup_result' => ['status' => 'failed']])->save();
    $this->assertSame('failed', $repository->setupResult('example', '1.0.0')['status']);
    DB::rollBack();
    $this->assertSame($expected, $repository->setupResult('example', '1.0.0'));
    $this->assertFalse($repository->isDisabled('new-example'));
    PluginLifecycle::query()->create(['root_hash' => hash('sha256', realpath($this->root)), 'handle' => 'new-example', 'version' => '', 'disabled_at' => now()]);
    $this->assertTrue($repository->isDisabled('new-example'));
  }

  #[Test]
  public function roots_versions_and_mutating_repository_operations_are_isolated(): void
  {
    $this->state();
    $this->state('1.0.0');
    $repository = app(InstalledPluginRepository::class);
    $this->assertSame('1.0.0', $repository->enabledVersion('example'));
    File::ensureDirectoryExists($this->root.'/other');
    config(['webblocks-plugins.install.root' => $this->root.'/other']);
    $this->assertNull($repository->enabledVersion('example'));
    config(['webblocks-plugins.install.root' => $this->root]);
    $repository->disable('example', force: true);
    $this->assertNull($repository->enabledVersion('example'));
    $repository->enable('example', '2.0.0');
    $this->assertSame('2.0.0', $repository->enabledVersion('example'));
    $repository->recordSetupResult('example', '2.0.0', ['status' => 'failed']);
    $this->assertSame('failed', $repository->setupResult('example', '2.0.0')['status']);
    $this->assertSame('success', $repository->setupResult('example', '1.0.0')['status']);
  }

  #[Test]
  public function emergency_files_take_effect_even_after_successful_cached_reads(): void
  {
    $this->state();
    $this->state('1.0.0');
    $repository = app(InstalledPluginRepository::class);
    $this->assertFalse($repository->isDisabled('example'));
    $this->assertFalse($repository->runtimeFailed('example', '1.0.0'));
    File::put($this->root.'/example/.disabled', 'disabled');
    File::put($this->root.'/example/1.0.0/.runtime-failure', 'failed');
    $this->assertTrue($repository->isDisabled('example'));
    $this->assertNull($repository->enabledVersion('example'));
    $this->assertTrue($repository->runtimeFailed('example', '1.0.0'));
  }

  #[Test]
  public function database_errors_fail_closed_and_are_not_memoized_as_success_or_absence(): void
  {
    $this->state();
    $fail = true;
    app('events')->listen(QueryExecuted::class, function (QueryExecuted $query) use (&$fail): void {
      if ($fail && str_contains($query->sql, 'from "wbcms_plugin_lifecycles"')) {
        throw new RuntimeException('Synthetic database failure');
      }
    });
    $repository = app(InstalledPluginRepository::class);
    $this->assertTrue($repository->isDisabled('example'));
    $this->assertNull($repository->enabledVersion('example'));
    $this->assertTrue($repository->runtimeFailed('example', '1.0.0'));
    $fail = false;
    $this->assertFalse($repository->isDisabled('example'));
    $this->assertSame('1.0.0', $repository->enabledVersion('example'));
  }

  #[Test]
  public function native_boot_gate_reads_only_status_and_reuses_version_health_without_loading_documents(): void
  {
    $state = $this->state('1.0.0');
    $state->forceFill(['previous_state' => ['large' => array_fill(0, 100, 'Retained history')]])->save();
    $repository = app(InstalledPluginRepository::class);
    $queries = $this->queries(function () use ($repository): void {
      for ($i = 0; $i < 25; $i++) {
        $this->assertFalse($repository->setupBlocksBoot('example', '1.0.0'));
        $this->assertFalse($repository->runtimeFailed('example', '1.0.0'));
      }
    });
    $this->assertCount(1, array_filter($queries, fn ($q) => str_contains($q['query'], 'from "wbcms_plugin_lifecycles"')));
    $this->assertCount(0, array_filter($queries, fn ($q) => preg_match('/from "wbcms_persistent_(documents|nodes|metadata)"/', $q['query'])));
    $this->assertSame(['status' => 'success', 'details' => ['nested' => ['kept', 'intact']]], $repository->setupResult('example', '1.0.0'));
    $this->assertCount(100, $state->fresh()->previous_state['large']);
  }

  #[Test]
  public function boot_gate_matches_full_decoding_for_status_values_and_refreshes_after_raw_writes_and_rollback(): void
  {
    $state = $this->state('1.0.0');
    $repository = app(InstalledPluginRepository::class);
    foreach (['success', 'running', 'failed', '', null, false, 1, ['failed'], (object) ['value' => 'failed']] as $status) {
      $state->forceFill(['setup_result' => ['status' => $status, 'details' => ['status' => 'failed']]])->save();
      $this->assertSame(in_array($status, ['running', 'failed'], true), $repository->setupBlocksBoot('example', '1.0.0'));
    }
    $state->forceFill(['setup_result' => ['status' => 'success']])->save();
    $this->assertFalse($repository->setupBlocksBoot('example', '1.0.0'));
    $document = DB::table('wbcms_persistent_documents')->where('plugin_lifecycle_id', $state->id)->where('attribute', 'setup_result')->value('id');
    DB::beginTransaction();
    DB::table('wbcms_persistent_metadata')->where('document_id', $document)->update(['status' => 'failed']);
    $this->assertTrue($repository->setupBlocksBoot('example', '1.0.0'));
    DB::rollBack();
    $this->assertFalse($repository->setupBlocksBoot('example', '1.0.0'));
    app()->instance('request', Request::create('/another-request'));
    $this->assertNotEmpty($this->queries(fn () => $repository->setupBlocksBoot('example', '1.0.0')));
    $this->assertFalse($repository->setupBlocksBoot('example', '2.0.0'));
  }

  #[Test]
  public function boot_gate_preserves_retrieved_observers_scopes_and_repository_overrides(): void
  {
    $this->state('1.0.0');
    $repository = app(InstalledPluginRepository::class);
    app('events')->listen('eloquent.retrieved: '.PluginLifecycle::class, function (PluginLifecycle $state): void {
      $state->setup_result = ['status' => 'failed'];
    });
    try {
      $this->assertTrue($repository->setupBlocksBoot('example', '1.0.0'));
    } finally {
      app('events')->forget('eloquent.retrieved: '.PluginLifecycle::class);
      app(RequestMemo::class)->clear();
    }
    $scopes = PluginLifecycle::getAllGlobalScopes();
    PluginLifecycle::addGlobalScope('hide-native', fn ($query) => $query->where('handle', 'other'));
    try {
      $this->assertFalse($repository->setupBlocksBoot('example', '1.0.0'));
    } finally {
      PluginLifecycle::setAllGlobalScopes($scopes);
    }
    $custom = new class extends InstalledPluginRepository
    {
      public function setupResult(string $handle, string $version): array
      {
        return ['status' => 'failed'];
      }
    };
    $this->assertTrue($custom->setupBlocksBoot('example', '1.0.0'));
  }

  #[Test]
  public function legacy_setup_files_are_reread_and_nested_status_does_not_block_boot(): void
  {
    $repository = app(InstalledPluginRepository::class);
    $path = $this->root.'/example/1.0.0/setup.json';
    $this->assertFalse($repository->setupBlocksBoot('example', '1.0.0'));
    File::put($path, json_encode(['setup' => ['status' => 'running']]));
    $this->assertTrue($repository->setupBlocksBoot('example', '1.0.0'));
    File::put($path, json_encode(['setup' => ['status' => 'success']]));
    $this->assertFalse($repository->setupBlocksBoot('example', '1.0.0'));
    $state = $this->state('1.0.0');
    $state->forceFill(['setup_result' => ['details' => ['status' => 'failed']]])->save();
    $this->assertFalse($repository->setupBlocksBoot('example', '1.0.0'));
    $this->assertFalse($repository->setupBlocksBoot('example', '1.0.0'));
  }

  #[Test]
  public function boot_projection_uses_canonical_scalar_kinds_and_preserved_text(): void
  {
    $state = $this->state('1.0.0');
    $repository = app(InstalledPluginRepository::class);
    $document = DB::table('wbcms_persistent_documents')->where('plugin_lifecycle_id', $state->id)->where('attribute', 'setup_result')->value('id');
    foreach ([['string', 'failed', true], [null, 'failed', false], ['null', null, false]] as [$kind, $text, $blocked]) {
      DB::table('wbcms_persistent_metadata')->where('document_id', $document)->update(['status' => 'success', 'status_kind' => $kind, 'status_text' => $text]);
      $this->assertSame($blocked, $repository->setupBlocksBoot('example', '1.0.0'));
      $this->assertSame($blocked, in_array($repository->setupResult('example', '1.0.0')['status'] ?? null, ['running', 'failed'], true));
    }
  }

  #[Test]
  public function non_native_duplicate_status_nodes_use_full_decoding(): void
  {
    $state = $this->state('1.0.0');
    $document = DB::table('wbcms_persistent_documents')->where('plugin_lifecycle_id', $state->id)->where('attribute', 'setup_result')->value('id');
    $row = (array) DB::table('wbcms_persistent_nodes')->where('document_id', $document)->where('key_text', 'status')->first();
    unset($row['id']);
    DB::table('wbcms_persistent_nodes')->insert(array_replace($row, [
      'node_index' => 999, 'ordinal' => 99, 'kind' => 'value', 'value' => 'failed', 'value_kind' => 'string',
      'ref_table' => null, 'ref_index' => null, 'ref_field' => null,
    ]));
    $repository = app(InstalledPluginRepository::class);
    $this->assertSame('failed', $repository->setupResult('example', '1.0.0')['status']);
    $this->assertTrue($repository->setupBlocksBoot('example', '1.0.0'));
  }

  #[Test]
  public function real_installed_registry_registration_uses_only_status_in_both_passes(): void
  {
    $this->state();
    $this->state('1.0.0');
    File::put($this->root.'/example/1.0.0/webblocks-plugin.json', json_encode([
      'handle' => 'example', 'label' => 'Synthetic example', 'version' => '1.0.0', 'provider' => '', 'required_cms_version' => '^1.92.1',
    ], JSON_THROW_ON_ERROR));
    app()->forgetInstance(PluginRegistry::class);
    app(RequestMemo::class)->clear();
    $queries = $this->queries(function (): void {
      $registry = app(PluginRegistry::class);
      $this->assertTrue($registry->isActive('example'));
      $this->assertFalse($registry->isActive('absent'));
      $this->assertTrue($registry->isActive('example'));
    });
    $documents = array_values(array_filter($queries, fn ($q) => preg_match('/from "wbcms_persistent_(documents|nodes|metadata)"/', $q['query'])));
    if ($report = getenv('CMS_PLUGIN_REGISTRY_REPORT')) {
      file_put_contents($report, json_encode(['queries' => count($queries), 'full_document_reads' => count($documents)], JSON_THROW_ON_ERROR)."\n", FILE_APPEND);
    }
    $this->assertSame([], $documents, 'Metadata registration and executable registration must share the scalar admission check.');
  }

  private function state(string $version = ''): PluginLifecycle
  {
    return PluginLifecycle::query()->create(['root_hash' => hash('sha256', realpath($this->root)), 'handle' => 'example', 'version' => $version, 'enabled_version' => '1.0.0', 'setup_result' => ['status' => 'success', 'details' => ['nested' => ['kept', 'intact']]], 'previous_state' => ['version' => '0.9.0']]);
  }

  private function queries(callable $work): array
  {
    DB::flushQueryLog();
    DB::enableQueryLog();
    try {
      $work();

      return DB::getQueryLog();
    } finally {
      DB::disableQueryLog();
    }
  }
}

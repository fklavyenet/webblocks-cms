<?php

namespace WebBlocks\Cms\Tests\Integration;

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageRevision;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Jobs\JobRunner;
use WebBlocks\Cms\Support\Pages\PageRevisionManager;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;
use WebBlocks\Cms\Support\Relational\PersistentDocuments;
use WebBlocks\Cms\Support\Relational\PersistentSchema;
use WebBlocks\Cms\Support\Revisions\RevisionCaptureRecorder;
use WebBlocks\Cms\Support\Revisions\RevisionGraphSchema;
use WebBlocks\Cms\Support\Revisions\RevisionGraphStore;
use WebBlocks\Cms\Support\Revisions\RevisionMaintenance;
use WebBlocks\Cms\Support\Revisions\RevisionRetention;
use WebBlocks\Cms\Support\Revisions\SnapshotContent;
use WebBlocks\Cms\Support\System\SystemSettings;
use WebBlocks\Cms\Support\WebBlocks;
use WebBlocks\Cms\Tests\TestCase;

/** Native MySQL check: all databases are uniquely named, disposable and locally isolated. */
class RevisionArchitectureDatabaseTest extends TestCase
{
  #[Test]
  public function mysql_fresh_upgrade_partial_retry_and_concurrent_writes_preserve_complete_history(): void
  {
    if (! $socket = getenv('WEBBLOCKS_CMS_TEST_MYSQL_SOCKET')) {
      $this->markTestSkipped('Set WEBBLOCKS_CMS_TEST_MYSQL_SOCKET for the native revision database check.');
    }
    $connection = ['driver' => 'mysql', 'unix_socket' => $socket, 'host' => 'localhost', 'database' => '',
      'username' => getenv('WEBBLOCKS_CMS_TEST_MYSQL_USER') ?: 'root', 'password' => getenv('WEBBLOCKS_CMS_TEST_MYSQL_PASSWORD') ?: '',
      'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '', 'strict' => true];
    $original = config('database.default');
    $databases = [];
    config(['database.connections.revision_admin' => $connection]);
    try {
      foreach (['upgrade', 'fresh'] as $scenario) {
        $database = 'cms_revisions_'.bin2hex(random_bytes(6));
        $databases[] = $database;
        DB::connection('revision_admin')->statement('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
        config(['database.connections.revision_probe' => [...$connection, 'database' => $database], 'database.default' => 'revision_probe']);
        DB::purge('revision_probe');
        app(PersistentDocuments::class)->clear();
        app(RevisionGraphStore::class)->clear();
        app(RequestMemo::class)->clear();
        $engine = DB::selectOne('SELECT VERSION() AS version')->version;
        $this->assertStringNotContainsString('MariaDB', $engine, 'Native MySQL is required for this migration check.');
        $files = glob(dirname(__DIR__, 2).'/database/migrations/fresh/*.php');
        sort($files);
        foreach ($files as $file) {
          if ($scenario === 'upgrade' && basename($file) === '2026_12_23_090000_create_revision_components.php') {
            continue;
          }
          (require $file)->up();
        }
        $site = Site::create(['name' => 'Synthetic', 'handle' => 'synthetic', 'is_primary' => true]);
        Locale::create(['code' => 'en', 'name' => 'English', 'is_default' => true, 'is_enabled' => true]);
        $page = Page::create(['site_id' => $site->id, 'title' => 'Original', 'status' => 'draft']);
        $saved = app(PageRevisionManager::class)->capture($page);
        $hash = SnapshotContent::hash($saved->snapshot);
        if ($scenario === 'upgrade') {
          $this->assertSame(1, DB::table('wbcms_persistent_documents')->where('page_revision_id', $saved->id)->count());
          $interrupted = false;
          DB::connection()->beforeExecuting(function ($sql) use (&$interrupted): void {
            if (! $interrupted && str_starts_with(strtolower($sql), 'create table') && str_contains($sql, 'wbcms_revision_component_links')) {
              $interrupted = true;
              throw new RuntimeException('Synthetic interrupted revision DDL');
            }
          });
          $migration = require dirname(__DIR__, 2).'/database/migrations/updates/2026_12_23_090000_create_revision_components.php';
          try {
            $migration->up();
            $this->fail('The synthetic DDL interruption must occur.');
          } catch (RuntimeException $exception) {
            $this->assertSame('Synthetic interrupted revision DDL', $exception->getMessage());
          }
          $this->assertTrue(Schema::hasTable('wbcms_revision_components'));
          $this->assertFalse(Schema::hasTable('wbcms_revision_component_links'));
          $migration->up();
          $migration->up();
          $this->assertSame($hash, SnapshotContent::hash($saved->fresh()->snapshot));
          $this->assertSame(RevisionRetention::LEGACY, app(RevisionRetention::class)->mode('page'));
          $this->convert($page);
          $this->assertSame($hash, SnapshotContent::hash($saved->fresh()->snapshot));
          $this->assertSame(0, DB::table('wbcms_persistent_documents')->where('page_revision_id', $saved->id)->count());
        } else {
          $this->assertSame(3, app(RevisionRetention::class)->limit($page));
          RevisionGraphSchema::ensure(fresh: true);
          Schema::table('wbcms_rev_block_content_settings', fn (Blueprint $table) => $table->dropColumn(['privacy_notice_url', 'privacy_notice_url_kind', 'privacy_notice_url_text', 'privacy_notice_url_position', 'privacy_notice_url_key']));
          PersistentSchema::ensure();
          PersistentSchema::ensure();
          $this->assertTrue(Schema::hasColumns('wbcms_rev_block_content_settings', ['privacy_notice_url', 'privacy_notice_url_kind', 'privacy_notice_url_text', 'privacy_notice_url_position', 'privacy_notice_url_key']));
          $this->assertSame($hash, SnapshotContent::hash($saved->fresh()->snapshot));
        }
        for ($i = 1; $i <= 8; $i++) {
          DB::transaction(function () use ($page, $i): void {
            $page->title = 'State '.$i;
            $page->save();
            app(PageRevisionManager::class)->capture($page);
          });
          $this->assertLessThanOrEqual(3, $page->revisions()->count());
        }
        $latest = $page->revisions()->first();
        $this->assertSame('State 8', $latest->snapshot['page']['title']);
        $root = DB::table('wbcms_revision_manifests')->where('page_revision_id', $latest->id)->value('root_id');
        try {
          DB::table('wbcms_revision_components')->where('id', $root)->delete();
          $this->fail('A referenced component must not be deleted.');
        } catch (QueryException $exception) {
          $this->assertSame(1451, (int) $exception->errorInfo[1]);
        }
        if ($scenario === 'fresh' && function_exists('pcntl_fork')) {
          $this->concurrentWriters((int) $page->id);
          $this->concurrentWriters((int) $page->id, separateOwners: true);
          $this->policyAcrossReadView($page);
        }
        if ($scenario === 'fresh' && getenv('WEBBLOCKS_CMS_REVISION_WORKLOAD')) {
          $receipt['workload'] = $this->workload($page->fresh());
        }
        $page->fresh()->delete();
        $this->assertSame(0, DB::table('wbcms_revision_components')->count());
        $this->assertSame(0, DB::table('wbcms_revision_manifests')->count());
        $this->assertSame(0, DB::table('wbcms_page_revisions')->count());
        $receipt[$scenario] = ['engine' => $engine, 'snapshot_preserved' => true, 'count_limit' => true, 'foreign_keys' => true,
          'partial_ddl_retry' => $scenario === 'upgrade', 'concurrent_writers' => $scenario === 'fresh' && function_exists('pcntl_fork'), 'current_policy_read' => $scenario === 'fresh' && function_exists('pcntl_fork')];
      }
      $receipt['version'] = WebBlocks::VERSION;
      foreach (['RevisionGraphStore', 'RevisionGraphSchema', 'RevisionMaintenance', 'RevisionMaintenanceSchema', 'RevisionRetention', 'RevisionCaptureRecorder'] as $source) {
        $receipt['source_sha256']['src/Support/Revisions/'.$source.'.php'] = hash_file('sha256', dirname(__DIR__, 2).'/src/Support/Revisions/'.$source.'.php');
      }
      if ($path = getenv('WEBBLOCKS_CMS_TEST_DB_RECEIPT')) {
        file_put_contents($path, json_encode($receipt, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n");
      }
    } finally {
      DB::purge('revision_probe');
      config(['database.default' => $original]);
      foreach ($databases as $database) {
        DB::connection('revision_admin')->statement('DROP DATABASE IF EXISTS `'.$database.'`');
      }
      DB::purge('revision_admin');
      app(PersistentDocuments::class)->clear();
      app(RevisionGraphStore::class)->clear();
      app(RequestMemo::class)->clear();
    }
  }

  private function workload(Page $page): array
  {
    app(SystemSettings::class)->save([SystemSettings::CLEANUP_KEEP_LATEST_PAGE_REVISIONS => 5]);
    $payload = app(PageRevisionManager::class)->snapshotForInspection($page);
    for ($block = 0; $block < 100; $block++) {
      $translations = [];
      for ($locale = 1; $locale <= 6; $locale++) {
        $translations[] = ['locale_id' => $locale, 'title' => 'Synthetic '.$block, 'content' => str_repeat('Synthetic content. ', 60)];
      }
      $payload['blocks'][] = ['snapshot_id' => $block + 1, 'revision_key' => 'synthetic-'.$block, 'type' => 'rich-text', 'slot' => 'main', 'sort_order' => $block, 'status' => 'draft', 'text_translations' => $translations];
    }
    $payload['blocks'][0]['settings'] = json_encode(['caption_tracks' => ['en' => '/en.vtt', 'tr' => '/tr.vtt'], 'gallery_weights' => [1, 2], 'application_settings' => ['enabled' => true, 'message' => 'Synthetic']], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $start = microtime(true);
    for ($i = 1; $i <= 1000; $i++) {
      $payload['captured_at'] = now()->toIso8601String();
      $payload['blocks'][0]['text_translations'][0]['content'] = 'Changed locale '.$i;
      app(RevisionCaptureRecorder::class)->record($page, PageRevision::class, 'page_id', fn () => $payload, ['event' => 'block_updated', 'source' => 'api']);
      $this->assertLessThanOrEqual(5, $page->revisions()->count());
      if ($i % 100 === 0) {
        fwrite(STDERR, 'Revision workload '.$i.'/1000'.PHP_EOL);
      }
    }
    $this->assertSame(5, $page->revisions()->count());
    $this->assertSame(100, DB::table('wbcms_rev_blocks')->count());
    $this->assertSame(604, DB::table('wbcms_rev_text_translations')->count());
    foreach (['block_video_caption_tracks', 'block_gallery_weights', 'application_values'] as $family) {
      $this->assertSame(2, DB::table('wbcms_rev_'.$family)->count(), $family);
    }
    $latest = $page->revisions()->first();
    $this->assertSame($payload, $latest->snapshot);
    $result = ['blocks' => 100, 'locales' => 6, 'writes' => 1000, 'limit' => 5,
      'retained' => $page->revisions()->count(), 'block_records' => 100, 'translation_records' => 604,
      'components' => DB::table('wbcms_revision_components')->count(), 'links' => DB::table('wbcms_revision_component_links')->count(),
      'seconds' => round(microtime(true) - $start, 3), 'full_snapshot_wire_bytes' => strlen(json_encode($payload, JSON_THROW_ON_ERROR)),
      'component_payload_bytes' => (int) DB::table('wbcms_revision_components')->sum('payload_bytes')];
    if ($data = getenv('WEBBLOCKS_CMS_TEST_MYSQL_DATADIR')) {
      $directory = $data.'/'.DB::connection()->getDatabaseName();
      $result['allocated_revision_ibd_bytes'] = array_sum(array_map('filesize', [...glob($directory.'/wbcms_rev_*.ibd'), ...glob($directory.'/wbcms_revision_*.ibd')]));
    }

    return $result;
  }

  private function convert(Page $page): void
  {
    $scope = ['scope_type' => 'installation', 'site_id' => null, 'owner_kind' => 'page', 'owner_id' => null,
      'page_keep' => 3, 'shared_keep' => null, 'activate_limit' => true];
    $maintenance = app(RevisionMaintenance::class);
    $run = $maintenance->start($scope, $maintenance->preview($scope)['preview_hash'], null, 'cli');
    for ($i = 0; $i < 25 && in_array($run->state, ['queued', 'running'], true); $i++) {
      $run = app(JobRunner::class)->advance($run, 'cli', 1);
    }
    $this->assertSame('complete', $run->state, $run->reason ?? '');
  }

  private function policyAcrossReadView(Page $page): void
  {
    config(['database.connections.revision_policy' => config('database.connections.revision_probe')]);
    try {
      DB::transaction(function () use ($page): void {
        $key = SystemSettings::CLEANUP_KEEP_LATEST_PAGE_REVISIONS;
        $this->assertSame('3', (string) DB::table('wbcms_system_settings')->where('key', $key)->value('value'));
        DB::connection('revision_policy')->table('wbcms_system_settings')->where('key', $key)->update(['value' => '1']);
        $page = Page::query()->lockForUpdate()->findOrFail($page->id);
        $page->title = 'Current policy despite older read view';
        $page->save();
        app(PageRevisionManager::class)->capture($page);
      });
      $this->assertSame(1, $page->revisions()->count());
      $this->assertSame('Current policy despite older read view', $page->revisions()->sole()->snapshot['page']['title']);
    } finally {
      DB::purge('revision_policy');
      app(SystemSettings::class)->save([SystemSettings::CLEANUP_KEEP_LATEST_PAGE_REVISIONS => 3]);
    }
  }

  private function concurrentWriters(int $pageId, bool $separateOwners = false): void
  {
    $other = $separateOwners ? Page::create(['site_id' => Page::findOrFail($pageId)->site_id, 'title' => 'Separate owner', 'status' => 'draft']) : null;
    $targets = [1 => $pageId, 2 => $other?->id ?? $pageId];
    // Disconnect before fork: no process may inherit and use another process's PDO socket.
    DB::disconnect('revision_probe');
    DB::disconnect('revision_admin');
    $children = [];
    foreach ([1, 2] as $worker) {
      $pid = pcntl_fork();
      if ($pid === -1) {
        throw new RuntimeException('Unable to fork a database test worker.');
      }
      if ($pid === 0) {
        $pageId = $targets[$worker];
        try {
          DB::purge('revision_probe');
          app(RequestMemo::class)->clear();
          for ($i = 0; $i < 12; $i++) {
            DB::transaction(function () use ($pageId, $worker, $i): void {
              // Deliberately establish a repeatable-read view before waiting for the owner.
              DB::table('wbcms_page_revisions')->count();
              usleep(1000);
              $page = Page::query()->lockForUpdate()->findOrFail($pageId);
              $page->title = 'Worker '.$worker.' state '.$i;
              $page->save();
              app(PageRevisionManager::class)->capture($page);
            }, 3);
            if (Page::findOrFail($pageId)->revisions()->count() > 3) {
              exit(2);
            }
          }
          DB::disconnect('revision_probe');
          exit(0);
        } catch (\Throwable $exception) {
          fwrite(STDERR, 'Revision worker failed: '.get_class($exception).': '.$exception->getMessage()."\n");
          exit(3);
        }
      }
      $children[] = $pid;
    }
    foreach ($children as $pid) {
      pcntl_waitpid($pid, $status);
      $this->assertTrue(pcntl_wifexited($status));
      $this->assertSame(0, pcntl_wexitstatus($status));
    }
    DB::purge('revision_probe');
    $this->assertSame(3, Page::findOrFail($pageId)->revisions()->count());
    if ($other) {
      $this->assertSame(3, $other->revisions()->count());
      $other->delete();
    }
  }
}

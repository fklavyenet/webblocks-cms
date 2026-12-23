<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use WebBlocks\Cms\Actions\Jobs\UpdateCountRetentionSettings;
use WebBlocks\Cms\Http\Middleware\RedirectIfNotInstalled;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Pages\PageRevisionManager;
use WebBlocks\Cms\Support\System\CountRetentionSettings;
use WebBlocks\Cms\Tests\Support\MaintenanceTestUser;
use WebBlocks\Cms\Tests\Support\RefreshDatabaseFromSnapshot;
use WebBlocks\Cms\Tests\TestCase;

class CleanupCountSettingsTest extends TestCase
{
  use RefreshDatabaseFromSnapshot;

  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set('webblocks-cms.routes.admin', true);
  }

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function setUp(): void
  {
    if (! class_exists(User::class)) {
      class_alias(MaintenanceTestUser::class, User::class);
    }
    parent::setUp();
    $this->withoutMiddleware(RedirectIfNotInstalled::class);
  }

  private function actor(string $role): void
  {
    $this->actingAs($this->cmsActor(User::forceCreate(['name' => 'Synthetic operator', 'email' => 'counts@example.test', 'password' => 'unused', 'role' => $role, 'is_active' => true])));
  }

  #[Test]
  public function only_system_operators_can_save_valid_counts_and_old_input_is_retained(): void
  {
    $url = '/webadmin/system/cleanup';
    $this->actor('site_admin');
    $this->put($url, ['backup_count' => 1, 'revision_count' => 1])->assertForbidden();
    $this->actor('super_admin');
    foreach ([0, 1001, 'invalid', 1.5] as $invalid) {
      $this->from($url)->put($url, ['backup_count' => $invalid, 'revision_count' => 7])->assertRedirect($url)->assertSessionHasErrors('backup_count');
      $this->assertSame(3, app(CountRetentionSettings::class)->backups());
    }
    $this->from($url)->put($url, ['backup_count' => 7, 'revision_count' => 0])->assertSessionHasErrors('revision_count');
    $this->get($url)->assertOk()->assertSee('value="7"', false)->assertSee('aria-invalid="true"', false);
    $this->put($url, ['backup_count' => 2, 'revision_count' => 4])->assertRedirect($url)->assertSessionHas('status');
    $this->assertSame(2, app(CountRetentionSettings::class)->backups());
    $this->assertSame(4, app(CountRetentionSettings::class)->revisions());
  }

  #[Test]
  public function lowering_a_limit_waits_for_capture_and_is_isolated_to_the_captured_owner(): void
  {
    Locale::create(['code' => 'en', 'name' => 'English', 'is_enabled' => true, 'is_default' => true]);
    $site = Site::create(['name' => 'Synthetic', 'handle' => 'counts']);
    $first = Page::create(['site_id' => $site->id, 'title' => 'First', 'status' => 'draft']);
    $other = Page::create(['site_id' => $site->id, 'title' => 'Other', 'status' => 'draft']);
    $capture = app(PageRevisionManager::class);
    foreach ([$first, $other] as $page) {
      for ($i = 0; $i < 3; $i++) {
        $page->update(['title' => 'State '.$i]);
        $capture->capture($page);
      }
    }
    app(UpdateCountRetentionSettings::class)->execute(1, 1);
    $this->assertSame(3, $first->revisions()->count());
    $this->assertSame(3, $other->revisions()->count());
    $before = $first->revisions()->pluck('id')->all();
    try {
      DB::transaction(function () use ($capture, $first): void {
        $first->update(['title' => 'Rolled back']);
        $capture->capture($first);
        throw new \RuntimeException('Synthetic save failure');
      });
    } catch (\RuntimeException) {
      $this->assertSame($before, $first->revisions()->pluck('id')->all());
    }
    $first->refresh()->update(['title' => 'Committed']);
    $latest = $capture->capture($first);
    $this->assertSame([$latest->id], $first->revisions()->pluck('id')->all());
    $this->assertSame('Committed', $latest->snapshot['page']['title']);
    $this->assertSame(3, $other->revisions()->count());
    $this->assertSame('State 2', $other->fresh()->title);
  }
}

<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use WebBlocks\Cms\Models\CmsRole;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SiteExport;
use WebBlocks\Cms\Support\Access\SiteBackupGrants;
use WebBlocks\Cms\Support\Admin\AdminPagination;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;
use WebBlocks\Cms\Support\Sites\SiteAssetStore;
use WebBlocks\Cms\Tests\Support\MaintenanceTestUser;
use WebBlocks\Cms\Tests\TestCase;
use ZipArchive;

class SiteBackupAccessTest extends TestCase
{
  private Site $site;

  private Site $other;

  private string $publicRoot;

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
    if (! class_exists('App\\Models\\User')) {
      class_alias(MaintenanceTestUser::class, 'App\\Models\\User');
    }
    parent::setUp();
    $locale = Locale::create(['code' => 'en', 'name' => 'English', 'is_enabled' => true, 'is_default' => true]);
    $this->site = Site::create(['name' => 'Alpha', 'handle' => 'alpha', 'is_primary' => true]);
    $this->other = Site::create(['name' => 'Beta', 'handle' => 'beta', 'is_primary' => false]);
    $this->publicRoot = sys_get_temp_dir().'/cms-backup-test-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($this->publicRoot);
    $this->app->usePublicPath($this->publicRoot);
    Storage::fake('site-transfers');
    $this->withoutMiddleware('install.required');
  }

  protected function tearDown(): void
  {
    File::deleteDirectory($this->publicRoot);
    parent::tearDown();
  }

  private function actor(string $role = 'editor'): User
  {
    return $this->cmsActor((new User)->forceFill(['role' => $role, 'is_active' => true]), [$this->site->id]);
  }

  private function resetAdoption(): void
  {
    DB::table('wbcms_acl_locks')->where('id', 3)->delete();
    DB::table('wbcms_acl_role_permissions')->whereIn('permission', ['cms.site-backups.read', 'cms.site-backups.create'])->delete();
  }

  #[Test]
  public function editor_can_export_and_download_only_its_site_without_system_or_import_authority(): void
  {
    $this->actingAs($actor = $this->actor());
    app(SiteAssetStore::class)->write($this->site, 'css', 'body { color: red; }', null);
    File::ensureDirectoryExists($this->publicRoot.'/site/alpha/fonts');
    File::put($this->publicRoot.'/site/alpha/fonts/example.woff2', 'synthetic font bytes');
    File::ensureDirectoryExists($this->publicRoot.'/site/beta');
    File::put($this->publicRoot.'/site/beta/private.txt', 'other site data');
    $base = '/webadmin/sites/'.$this->site->id.'/backups';
    $this->get('/webadmin/sites')->assertOk()->assertSee($base, false)->assertSee('Site backups');
    $this->post($base, ['includes_media' => 0, 'site_id' => $this->other->id])->assertRedirect($base);
    $export = SiteExport::firstOrFail();
    $this->assertSame((int) $actor->id, (int) $export->user_id);
    $this->assertSame((int) $this->site->id, (int) $export->site_id);
    $this->get($base)->assertOk()->assertSee('Ready');
    $this->get($base.'/'.$export->id.'/download')->assertOk()->assertDownload($export->archive_name);
    $zip = new ZipArchive;
    $this->assertTrue($zip->open(Storage::disk('site-transfers')->path($export->archive_path)));
    $this->assertSame('body { color: red; }', $zip->getFromName('files/public/site/alpha/css/site.css'));
    $this->assertSame('synthetic font bytes', $zip->getFromName('files/public/site/alpha/fonts/example.woff2'));
    $this->assertFalse($zip->locateName('files/public/site/beta/private.txt'));
    $zip->close();
    $this->get('/webadmin/system/backups')->assertForbidden();
    $this->get('/webadmin/site-transfers/exports')->assertForbidden();
    $this->get('/webadmin/site-transfers/imports')->assertForbidden();
    $this->post('/webadmin/sites/'.$this->other->id.'/backups', ['includes_media' => 1])->assertForbidden();
  }

  #[Test]
  public function a_foreign_archive_cannot_be_downloaded_through_an_allowed_site_route(): void
  {
    $this->actingAs($this->actor());
    $foreign = SiteExport::create(['site_id' => $this->other->id, 'status' => 'completed', 'archive_disk' => 'site-transfers', 'archive_path' => 'foreign.zip']);
    $this->get('/webadmin/sites/'.$this->site->id.'/backups/'.$foreign->id.'/download')->assertNotFound();
    $this->get('/webadmin/sites/'.$this->other->id.'/backups/'.$foreign->id.'/download')->assertForbidden();
  }

  #[Test]
  public function read_and_create_grants_can_be_revoked_independently(): void
  {
    $this->actingAs($actor = $this->actor());
    $role = CmsRole::where('handle', 'editor')->firstOrFail();
    DB::table('wbcms_acl_role_permissions')->where('role_id', $role->id)->where('permission', 'cms.site-backups.create')->delete();
    app(RequestMemo::class)->clear();
    $base = '/webadmin/sites/'.$this->site->id.'/backups';
    $this->get($base)->assertOk()->assertDontSee('Creating backup…');
    $this->post($base, ['includes_media' => 1])->assertForbidden();
    DB::table('wbcms_acl_role_permissions')->where('role_id', $role->id)->where('permission', 'cms.site-backups.read')->delete();
    app(RequestMemo::class)->clear();
    $this->get($base)->assertForbidden();
    $this->get('/webadmin/sites')->assertOk()->assertDontSee($base, false);
    $actor->forceFill(['is_active' => false]);
    DB::table('users')->where('id', $actor->id)->update(['is_active' => false]);
    $this->get($base)->assertForbidden();
  }

  #[Test]
  public function backup_filenames_do_not_collide_within_the_same_second(): void
  {
    $this->actingAs($this->actor('site_admin'));
    $this->travelTo(now()->startOfSecond());
    $base = '/webadmin/sites/'.$this->site->id.'/backups';
    $this->post($base, ['includes_media' => 0])->assertRedirect($base);
    $this->post($base, ['includes_media' => 0])->assertRedirect($base);
    $this->assertCount(2, SiteExport::pluck('archive_path')->unique());
  }

  #[Test]
  public function upgrade_adopts_protected_site_roles_once_and_preserves_later_revocations(): void
  {
    $this->resetAdoption();
    $custom = CmsRole::create(['handle' => 'custom-reader', 'name' => 'Custom reader', 'version' => 1, 'is_protected' => false]);
    $migration = require dirname(__DIR__, 2).'/database/migrations/updates/2026_12_11_230000_grant_site_backup_permissions.php';
    $migration->up();
    $this->assertSame(4, DB::table('wbcms_acl_role_permissions')->whereIn('permission', ['cms.site-backups.read', 'cms.site-backups.create'])->count());
    $this->assertFalse(DB::table('wbcms_acl_role_permissions')->where('role_id', $custom->id)->exists());
    DB::table('wbcms_acl_role_permissions')->where('permission', 'cms.site-backups.create')->delete();
    $migration->up();
    $this->assertSame(0, DB::table('wbcms_acl_role_permissions')->where('permission', 'cms.site-backups.create')->count());
  }

  #[Test]
  public function partial_adoption_rolls_back_and_can_be_retried_without_duplicate_grants(): void
  {
    $this->resetAdoption();
    $writes = 0;
    DB::connection()->beforeExecuting(function ($sql, $bindings) use (&$writes): void {
      if (str_starts_with($sql, 'insert') && str_contains($sql, 'wbcms_acl_role_permissions') && in_array('cms.site-backups.create', $bindings, true) && ++$writes === 1) {
        throw new RuntimeException('Synthetic interrupted adoption');
      }
    });
    try {
      app(SiteBackupGrants::class)->migrate();
      $this->fail('Interruption was not raised.');
    } catch (RuntimeException) {
      $this->assertDatabaseMissing('wbcms_acl_locks', ['id' => 3]);
      $this->assertSame(0, DB::table('wbcms_acl_role_permissions')->where('permission', 'cms.site-backups.read')->count());
    }
    app(SiteBackupGrants::class)->migrate();
    app(SiteBackupGrants::class)->migrate();
    $this->assertSame(4, DB::table('wbcms_acl_role_permissions')->whereIn('permission', ['cms.site-backups.read', 'cms.site-backups.create'])->count());
  }

  #[Test]
  public function backup_list_keeps_site_scope_on_first_middle_and_last_pages(): void
  {
    $this->actingAs($this->actor());
    $count = AdminPagination::perPage() * 2 + 1;
    for ($i = 0; $i < $count; $i++) {
      SiteExport::create(['site_id' => $this->site->id, 'status' => 'completed', 'archive_disk' => 'site-transfers', 'archive_path' => 'synthetic-'.$i.'.zip']);
    }
    $foreign = SiteExport::create(['site_id' => $this->other->id, 'status' => 'completed', 'archive_disk' => 'site-transfers', 'archive_path' => 'foreign.zip']);
    $base = '/webadmin/sites/'.$this->site->id.'/backups';
    $this->get($base)->assertOk()->assertSee('rel="next"', false)->assertDontSee('/backups/'.$foreign->id.'/download', false);
    $this->get($base.'?page=2')->assertOk()->assertSee('rel="prev"', false)->assertSee('rel="next"', false)->assertSee('aria-current="page">2', false);
    $this->get($base.'?page=3')->assertOk()->assertDontSee('rel="next"', false)->assertSee('aria-current="page">3', false);
    $this->get($base.'?page=4')->assertRedirect($base.'?page=3');
    if ($directory = getenv('WEBBLOCKS_SITE_BACKUPS_FIXTURE')) {
      File::ensureDirectoryExists($directory);
      file_put_contents($directory.'/backups.html', $this->get($base.'?page=2')->getContent());
      file_put_contents($directory.'/sites.html', $this->get('/webadmin/sites')->getContent());
    }
  }
}

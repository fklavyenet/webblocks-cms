<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use WebBlocks\Cms\Actions\Sites\ApplyApiSitePromotion;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\CmsApiToken;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageLayout;
use WebBlocks\Cms\Models\PageLayoutSlot;
use WebBlocks\Cms\Models\PageSlot;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SiteExport;
use WebBlocks\Cms\Models\SiteImport;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Models\SystemBackup;
use WebBlocks\Cms\Models\SystemSetting;
use WebBlocks\Cms\Support\Blocks\BlockTranslationResolver;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenAuthenticator;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenCapabilities as Caps;
use WebBlocks\Cms\Support\InternalContentApi\NativeManagementOperations;
use WebBlocks\Cms\Support\Mail\CmsTestEmailSender;
use WebBlocks\Cms\Support\Search\PublicSearchIndexer;
use WebBlocks\Cms\Support\SitePromotion\SitePromotionApplier;
use WebBlocks\Cms\Support\SitePromotion\SitePromotionPlan;
use WebBlocks\Cms\Support\SitePromotion\SitePromotionPlanStore;
use WebBlocks\Cms\Support\Sites\SitePublicDirectoryManager;
use WebBlocks\Cms\Support\System\SystemSettings;
use WebBlocks\Cms\Tests\Support\MaintenanceTestUser;
use WebBlocks\Cms\Tests\TestCase;

class NativeManagementApiTest extends TestCase
{
  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set('webblocks-cms.routes.admin', true);
    $app['config']->set('webblocks-cms.routes.public', true);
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
  }

  private function token(array $caps, array $overrides = [], string $role = 'super_admin', bool $active = true): CmsApiToken
  {
    $actor = $this->cmsActor((new User)->forceFill(['role' => $role, 'is_active' => $active]), []);
    $token = CmsApiToken::query()->create(array_replace([
      'name' => 'Synthetic management', 'token_hash' => hash('sha256', random_bytes(20)), 'token_preview' => 'synthetic',
      'token_type' => 'system', 'created_by_user_id' => $actor->id, 'capabilities' => $caps, 'allowed_site_ids' => null,
    ], $overrides));
    $token->setRelation('creator', $actor);
    $this->withoutMiddleware('install.required');
    $this->mock(CmsApiTokenAuthenticator::class)->shouldReceive('authenticate')->andReturn($token);

    return $token;
  }

  #[Test]
  public function maintenance_api_uses_common_counts_and_cannot_reenable_retired_jobs(): void
  {
    Storage::fake('backups');
    Storage::fake('public');
    $this->token([Caps::MAINTENANCE_READ, Caps::MAINTENANCE_SETTINGS_WRITE, Caps::BACKUPS_READ, Caps::BACKUPS_SETTINGS_WRITE]);
    app(SystemSettings::class)->save([SystemSettings::CLEANUP_AUTOMATIC_KEYS['asset-revisions'] => true]);
    DB::table('wbcms_job_settings')->insert(['job_key' => 'cleanup-asset-revisions', 'automatic' => true]);
    $policy = $this->getJson('/webadmin/api/system/cleanup')->assertOk()
      ->assertJsonPath('policy.automatic.asset-revisions', false)->assertJsonPath('effective_automatic.asset-revisions', false)->json('policy');
    $this->putJson('/webadmin/api/system/cleanup', ['revision_count' => 2])->assertOk()->assertJsonPath('policy.revision_count', 2);
    $policy['automatic'] = ['asset-revisions' => true];
    $this->putJson('/webadmin/api/system/cleanup', $policy)->assertOk()->assertJsonPath('effective_automatic.asset-revisions', false);
    $this->putJson('/webadmin/api/system/backup-cleanup', ['backup_count' => 1])->assertOk()
      ->assertJsonPath('effective_automatic', false)->assertJsonPath('policy.backup_count', 1);
    foreach ([0, 1001, 'invalid'] as $invalid) {
      $this->putJson('/webadmin/api/system/cleanup', ['revision_count' => $invalid])->assertUnprocessable();
      $this->putJson('/webadmin/api/system/backup-cleanup', ['backup_count' => $invalid])->assertUnprocessable();
    }
    $this->assertDatabaseMissing('wbcms_job_settings', ['job_key' => 'backups-cleanup']);
  }

  #[Test]
  public function a_failed_admitted_promotion_plan_is_not_replayed(): void
  {
    $plan = new SitePromotionPlan(str_repeat('a', 24), 'site-promotions', 'synthetic.zip', 'synthetic.zip', [], ['id' => 1], [], [], [], [], [], [], []);
    app(SitePromotionPlanStore::class)->save($plan);
    $this->mock(SitePromotionApplier::class)->shouldReceive('applyPlan')->once()->andThrow(new \RuntimeException('Synthetic failure'));
    try {
    app(ApplyApiSitePromotion::class)->execute($plan->token, null);
    $this->fail('Failure expected.');
    } catch (\RuntimeException $exception) {
    $this->assertSame('Synthetic failure', $exception->getMessage());
    }
    $this->assertDatabaseMissing('wbcms_site_promotion_plans', ['token' => $plan->token]);
    $this->expectException(ModelNotFoundException::class);
    app(ApplyApiSitePromotion::class)->execute($plan->token, null);
  }

  #[Test]
  public function an_admitted_promotion_failure_reports_possible_effects_without_allowing_replay(): void
  {
    $this->token([Caps::SITES_PROMOTE]);
    $plan = new SitePromotionPlan(str_repeat('b', 24), 'site-promotions', 'synthetic.zip', 'synthetic.zip', [], ['id' => 1], [], [], [], [], [], [], []);
    app(SitePromotionPlanStore::class)->save($plan);
    $this->mock(SitePromotionApplier::class)->shouldReceive('applyPlan')->once()->andThrow(new \RuntimeException('password=synthetic-secret'));
    $this->withHeader('X-WebBlocks-Confirm', '1')->postJson('/webadmin/api/sites/promote/apply', ['plan_token' => $plan->token])
      ->assertConflict()->assertJsonPath('code', 'site_promotion_requires_attention')
      ->assertJsonPath('state', 'requires_attention')->assertJsonPath('effects_may_have_committed', true)->assertDontSee('synthetic-secret');
    $this->postJson('/webadmin/api/sites/promote/apply', ['plan_token' => $plan->token])->assertNotFound();
  }

  #[Test]
  public function debug_hosts_cannot_leak_backend_exception_details_from_new_management_routes(): void
  {
    $this->token([Caps::SEARCH_REBUILD]);
    config(['app.debug' => true]);
    $indexer = $this->mock(PublicSearchIndexer::class);
    $indexer->shouldReceive('beginCoalescing')->andReturnNull();
    $indexer->shouldReceive('endCoalescing')->andReturnNull();
    $indexer->shouldReceive('rebuild')->once()->andThrow(new \RuntimeException('password=synthetic-secret /private/path'));
    $this->withHeader('X-WebBlocks-Confirm', '1')->postJson('/webadmin/api/system/search/rebuild')->assertStatus(500)
      ->assertJsonPath('code', 'native_management_failed')->assertDontSee('synthetic-secret')->assertDontSee('/private/path');
    $this->assertNull(Auth::user());
  }

  #[Test]
  public function real_export_import_steps_and_one_use_promotion_preserve_the_native_package_flow(): void
  {
    $this->token([Caps::SITE_TRANSFERS_READ, Caps::SITE_TRANSFERS_WRITE, Caps::SITE_TRANSFERS_DELETE, Caps::SITES_PROMOTE, Caps::DOMAINS_WRITE]);
    $root = sys_get_temp_dir().'/native-transfers-'.bin2hex(random_bytes(6));
    $this->app->useStoragePath($root.'/storage');
    $this->app->usePublicPath($root.'/public');
    foreach (['site-transfers', 'site-promotions', 'backups', 'public'] as $disk) {
      config(['filesystems.disks.'.$disk => ['driver' => 'local', 'root' => $root.'/'.$disk, 'throw' => true]]);
      Storage::forgetDisk($disk);
    }
    File::ensureDirectoryExists($root.'/public');
    try {
      $en = Locale::firstOrCreate(['code' => 'en'], ['name' => 'English', 'is_enabled' => true, 'is_default' => true]);
      $site = Site::create(['name' => 'Synthetic transfer', 'handle' => 'synthetic-transfer']);
      $site->locales()->sync([$en->id => ['is_enabled' => true]]);
      $main = SlotType::firstOrCreate(['slug' => 'main'], ['name' => 'Main', 'status' => 'published']);
      $page = Page::create(['site_id' => $site->id, 'status' => 'draft']);
      $page->translations()->create(['locale_id' => $en->id, 'name' => 'Existing HTML', 'slug' => 'existing-html', 'path' => '/existing-html']);
      PageSlot::create(['page_id' => $page->id, 'slot_type_id' => $main->id, 'source_type' => 'page']);
      $type = BlockType::create(['slug' => 'html', 'name' => 'HTML', 'source_type' => 'static', 'status' => 'published']);
      $html = Block::create(['page_id' => $page->id, 'block_type_id' => $type->id, 'type' => 'html', 'slot_type_id' => $main->id, 'slot' => 'main', 'status' => 'draft']);
      $html->textTranslations()->updateOrCreate(['locale_id' => $en->id], ['content' => '<p>Existing export HTML</p>']);
      $de = Locale::firstOrCreate(['code' => 'de'], ['name' => 'German', 'is_enabled' => true]);
      $site->locales()->syncWithoutDetaching([$de->id => ['is_enabled' => true]]);
      $page->translations()->create(['locale_id' => $de->id, 'name' => 'Vorhandenes HTML', 'slug' => 'bestehendes-html', 'path' => '/bestehendes-html']);
      $html->textTranslations()->create(['locale_id' => $de->id, 'content' => '<p>Vorhandenes Export-HTML</p>']);

      $exportId = $this->postJson('/webadmin/api/site-transfers/exports', ['site_id' => $site->id])->assertCreated()->json('export.id');
      $this->get('/webadmin/api/site-transfers/exports/'.$exportId.'/download')->assertOk()->assertDownload();
      $export = SiteExport::findOrFail($exportId);
      $path = Storage::disk($export->archive_disk)->path($export->archive_path);
      $file = fn () => new UploadedFile($path, 'synthetic.zip', 'application/zip', null, true);
      $importId = $this->post('/webadmin/api/site-transfers/imports/inspect', ['archive' => $file()], ['Accept' => 'application/json'])->assertCreated()->json('import.id');
      for ($step = 0; $step < 60 && ! SiteImport::findOrFail($importId)->isCompleted(); $step++) {
        $this->withHeader('X-WebBlocks-Confirm', '1')->postJson('/webadmin/api/site-transfers/imports/'.$importId.'/steps', ['site_name' => 'Imported synthetic', 'site_handle' => 'imported-synthetic'])->assertOk()->assertDontSee('archive_path');
      }
      $this->assertTrue(SiteImport::findOrFail($importId)->isCompleted());
      $this->assertDatabaseHas('wbcms_sites', ['handle' => 'imported-synthetic']);
      $importedSite = Site::where('handle', 'imported-synthetic')->sole();
      $importedHtml = Block::whereHas('page', fn ($query) => $query->where('site_id', $importedSite->id))->where('type', 'html')->sole();
      $this->assertSame('<p>Existing export HTML</p>', app(BlockTranslationResolver::class)->resolve($importedHtml, 'en', $importedSite)->content);
      $this->assertSame('<p>Vorhandenes Export-HTML</p>', app(BlockTranslationResolver::class)->resolve($importedHtml, 'de', $importedSite)->content);
      $plan = $this->post('/webadmin/api/sites/promote/dry-run', ['archive' => $file(), 'target_site_id' => $site->id], ['Accept' => 'application/json'])->assertOk()->json('plan');
      $this->assertTrue($plan['can_apply']);
      $this->getJson('/webadmin/api/sites/promote/plans/'.$plan['plan_token'])->assertOk();
      $result = $this->withHeader('X-WebBlocks-Confirm', '1')->postJson('/webadmin/api/sites/promote/apply', ['plan_token' => $plan['plan_token']])->assertOk()->assertJsonPath('site_id', $site->id);
      $this->assertNotNull($result->json('safety_backup_id'));
      $promotedHtml = Block::whereHas('page', fn ($query) => $query->where('site_id', $site->id))->where('type', 'html')->sole();
      $this->assertSame('<p>Existing export HTML</p>', app(BlockTranslationResolver::class)->resolve($promotedHtml, 'en', $site)->content);
      $this->assertSame('<p>Vorhandenes Export-HTML</p>', app(BlockTranslationResolver::class)->resolve($promotedHtml, 'de', $site)->content);
      $this->postJson('/webadmin/api/sites/promote/apply', ['plan_token' => $plan['plan_token']])->assertNotFound();
    } finally {
    File::deleteDirectory($root);
    }
  }

  #[Test]
  public function jobs_start_only_on_post_and_progress_reads_never_advance_the_run(): void
  {
    $this->token([Caps::JOBS_READ, Caps::JOBS_RUN, Caps::JOBS_AUTOMATION_WRITE]);
    $this->getJson('/webadmin/api/jobs')->assertOk();
    $this->assertDatabaseCount('wbcms_job_runs', 0);
    $id = $this->withHeader('X-WebBlocks-Confirm', '1')->postJson('/webadmin/api/jobs', ['job_key' => 'probe'])->assertAccepted()->json('run.run_id');
    $read = $this->getJson("/webadmin/api/jobs/$id/progress")->assertOk()->assertJsonPath('state', 'queued');
    $this->assertStringContainsString('/webadmin/api/jobs/', $read->json('progress_url'));
    $this->postJson("/webadmin/api/jobs/$id/step")->assertOk()->assertJsonPath('state', 'complete');
    $this->getJson("/webadmin/api/jobs/$id/progress")->assertOk()->assertJsonPath('processed', 1);
    $this->postJson('/webadmin/api/jobs/automation/rotate', ['confirmed' => true])->assertNotFound();
    $this->postJson('/webadmin/api/jobs', ['job_key' => 'backups-cleanup', 'confirmed' => true])->assertUnprocessable();
  }

  #[Test]
  public function sites_create_update_clone_dry_run_and_deletion_use_the_native_lifecycle(): void
  {
    $this->token([Caps::SITES_MANAGE, Caps::SITES_CLONE, Caps::SITES_DELETE]);
    $this->mock(SitePublicDirectoryManager::class)
      ->shouldReceive('ensureAssetDirectories')->andReturn([])->shouldReceive('relocateAssetDirectory')->andReturn([]);
    $en = Locale::firstOrCreate(['code' => 'en'], ['name' => 'English', 'is_enabled' => true, 'is_default' => true]);
    $data = ['name' => 'Synthetic site', 'handle' => 'synthetic-source', 'locale_ids' => [$en->id]];
    $id = $this->postJson('/webadmin/api/sites', $data)->assertCreated()->json('site.id');
    $this->putJson("/webadmin/api/sites/$id", array_replace($data, ['name' => 'Updated synthetic', 'maintenance_mode' => true]))
      ->assertOk()->assertJsonPath('site.name', 'Updated synthetic')->assertJsonPath('site.maintenance_mode', true);
    $this->putJson("/webadmin/api/sites/$id", $data)->assertOk()->assertJsonPath('site.maintenance_mode', true);
    $this->putJson("/webadmin/api/sites/$id", $data + ['domain' => 'restricted.example.test'])->assertForbidden()->assertJsonPath('code', 'domains_write_capability_required');
    $before = Site::count();
    $this->withHeader('X-WebBlocks-Confirm', '1')->postJson('/webadmin/api/sites/clone', ['source_site_id' => $id, 'target_identifier' => 'synthetic-target', 'dry_run' => true])
      ->assertOk()->assertJsonPath('dry_run', true);
    $this->assertSame($before, Site::count());
    $this->getJson("/webadmin/api/sites/$id/deletion")->assertOk();
    $this->deleteJson("/webadmin/api/sites/$id", ['confirm_delete' => true])->assertConflict()->assertJsonPath('code', 'site_delete_blocked');
    $this->assertNotNull(Site::find($id));
  }

  #[Test]
  public function native_site_clone_preserves_existing_html_and_delete_uses_its_own_authority(): void
  {
    $this->token([Caps::SITES_MANAGE, Caps::SITES_CLONE, Caps::SITES_DELETE]);
    $this->partialMock(SitePublicDirectoryManager::class)->shouldReceive('ensureAssetDirectories')->andReturn([]);
    $site = Site::create(['name' => 'Synthetic', 'handle' => 'html-source']);
    $page = Page::create(['site_id' => $site->id, 'status' => 'draft']);
    $type = BlockType::create(['slug' => 'html', 'name' => 'HTML', 'is_system' => true]);
    Block::create(['page_id' => $page->id, 'block_type_id' => $type->id, 'type' => 'html', 'content' => '<p>Native copy</p>']);
    $result = $this->withHeader('X-WebBlocks-Confirm', '1')->postJson('/webadmin/api/sites/clone', ['source_site_id' => $site->id, 'target_identifier' => 'html-copy'])
      ->assertOk();
    $copy = Site::findOrFail($result->json('target_site_id'));
    $this->assertSame('<p>Native copy</p>', Block::whereHas('page', fn ($query) => $query->where('site_id', $copy->id))->sole()->content);
    $this->deleteJson('/webadmin/api/sites/'.$copy->id, ['confirm_delete' => true])->assertOk();
    $this->assertNotNull($site->fresh());
    $this->assertSame('<p>Native copy</p>', $page->blocks()->sole()->content);
  }

  #[Test]
  public function verification_templates_and_mcp_settings_keep_the_native_validation(): void
  {
    $this->token([Caps::MAIL_READ, Caps::MAIL_WRITE, Caps::MCP_SETTINGS_WRITE]);
    $this->getJson('/webadmin/api/system/settings/mail/verification?locale=en')->assertOk()->assertJsonStructure(['templates']);
    $this->getJson('/webadmin/api/system/settings/mail/verification?locale=invalid')->assertUnprocessable();
    $this->postJson('/webadmin/api/system/settings/mail/verification', ['locale' => 'en', 'intent' => 'preview'])->assertUnprocessable();
    $this->withHeader('X-WebBlocks-Confirm', '1')->putJson('/webadmin/api/system/settings/mcp', ['mcp_enabled' => false])->assertOk();
    $this->putJson('/webadmin/api/system/settings/mcp', ['mcp_enabled' => true, 'manage_mcp_scopes' => true, 'mcp_scopes' => ['unknown']])->assertUnprocessable();
  }

  #[Test]
  public function backup_upload_and_full_restore_require_native_validation_checksum_and_confirmation(): void
  {
    $this->token([Caps::BACKUPS_UPLOAD, Caps::BACKUPS_RESTORE]);
    $this->postJson('/webadmin/api/system/backups/upload', [])->assertUnprocessable();
    $backup = SystemBackup::create(['type' => 'manual', 'status' => 'completed']);
    $this->postJson("/webadmin/api/system/backups/{$backup->id}/restore", [])->assertUnprocessable()->assertJsonPath('code', 'explicit_confirmation_required');
    $this->withHeader('X-WebBlocks-Confirm', '1')->postJson("/webadmin/api/system/backups/{$backup->id}/restore", [])->assertUnprocessable()->assertJsonValidationErrors(['expected_checksum', 'acknowledge_restore_risk']);
    $this->postJson("/webadmin/api/system/backups/{$backup->id}/restore", ['expected_checksum' => str_repeat('a', 64), 'acknowledge_restore_risk' => true])->assertConflict()->assertJsonPath('code', 'backup_restore_refused');
  }

  #[Test]
  public function default_tokens_and_foreign_session_authority_cannot_manage_the_installation(): void
  {
    $this->token(Caps::DEFAULT);
    $this->getJson('/webadmin/api/system/settings')->assertForbidden();
    $this->putJson('/webadmin/api/system/settings', ['section' => 'project', 'project_name' => 'Denied'])->assertForbidden();
    $this->assertSame(0, SystemSetting::where('key', SystemSettings::PROJECT_NAME)->count());
    $this->assertNull(Auth::user());
  }

  #[Test]
  public function site_scoped_personal_revoked_expired_inactive_and_non_system_owners_are_denied(): void
  {
    foreach ([['allowed_site_ids' => [999]], ['revoked_at' => now()], ['expires_at' => now()->subMinute()]] as $overrides) {
      $this->token([Caps::SYSTEM_SETTINGS_READ], $overrides);
      $this->getJson('/webadmin/api/system/settings')->assertForbidden();
    }
    foreach ([['editor', true], ['site_admin', true], ['super_admin', false]] as [$role, $active]) {
      $this->token([Caps::SYSTEM_SETTINGS_READ], [], $role, $active);
      $this->getJson('/webadmin/api/system/settings')->assertForbidden();
    }
    $token = $this->token([Caps::SYSTEM_SETTINGS_READ]);
    $token->token_type = 'personal';
    $this->assertFalse(app(Caps::class)->has($token, Caps::SYSTEM_SETTINGS_READ));
  }

  #[Test]
  public function general_settings_use_native_validation_and_never_accept_mail_authority(): void
  {
    $this->token([Caps::SYSTEM_SETTINGS_READ, Caps::SYSTEM_SETTINGS_WRITE]);
    $this->putJson('/webadmin/api/system/settings', ['section' => 'project', 'project_name' => 'Synthetic project'])->assertOk()->assertJsonPath('ok', true);
    $this->getJson('/webadmin/api/system/settings')->assertOk()->assertJsonPath('settings.project_name', 'Synthetic project')->assertJsonMissingPath('two_factor');
    $this->putJson('/webadmin/api/system/settings', ['section' => 'general', 'timezone' => 'invalid'])->assertUnprocessable();
    $this->putJson('/webadmin/api/system/settings', ['section' => 'media', 'image' => 1, 'document' => 2, 'audio' => 3, 'video' => 4])->assertForbidden();
    $this->putJson('/webadmin/api/system/settings', ['section' => 'mail_mode', 'cms_mail_mode' => 'env'])->assertUnprocessable()->assertJsonPath('code', 'settings_section_capability_mismatch');
  }

  #[Test]
  public function mail_secrets_are_write_only_and_failed_delivery_never_returns_exception_details(): void
  {
    $this->token([Caps::MAIL_READ, Caps::MAIL_WRITE, Caps::MAIL_TEST]);
    $input = ['section' => 'mail_custom', 'cms_mail_mailer' => 'smtp', 'cms_mail_host' => 'mail.example.test',
      'cms_mail_port' => 587, 'cms_mail_encryption' => 'tls', 'cms_mail_username' => 'private-login',
      'cms_mail_password' => 'synthetic-secret', 'cms_mail_from_address' => 'sender@example.test'];
    $this->putJson('/webadmin/api/system/settings/mail', $input)->assertOk();
    $body = $this->getJson('/webadmin/api/system/settings/mail')->assertOk()->assertJsonPath('custom.password_configured', true)->getContent();
    $this->assertStringNotContainsString('synthetic-secret', $body);
    $this->assertStringNotContainsString('private-login', $body);
    $this->putJson('/webadmin/api/system/settings/mail', ['section' => 'project'])->assertUnprocessable();
    $this->postJson('/webadmin/api/system/settings/mail/test', ['recipient_email' => 'test@example.test'])->assertUnprocessable()->assertJsonPath('code', 'explicit_confirmation_required');
    $this->mock(CmsTestEmailSender::class)->shouldReceive('send')->once()->andThrow(new \RuntimeException('smtp password=synthetic-secret'));
    $this->withHeader('X-WebBlocks-Confirm', '1')->postJson('/webadmin/api/system/settings/mail/test', ['recipient_email' => 'test@example.test'])
      ->assertUnprocessable()->assertJsonPath('code', 'mail_test_failed')->assertDontSee('synthetic-secret');
  }

  #[Test]
  public function layout_and_optional_slot_writes_share_native_validation_and_ownership_guards(): void
  {
    $this->token([Caps::DEFINITIONS_WRITE, Caps::DEFINITIONS_DELETE, Caps::CONTENT_READ]);
    $layout = $this->postJson('/webadmin/api/page-layouts', ['name' => 'API Layout', 'handle' => 'api-layout'])->assertCreated()->json('page_layout.id');
    $slot = SlotType::query()->firstOrCreate(['slug' => 'main'], ['name' => 'Main', 'status' => 'published']);
    $data = ['slot_type_id' => $slot->id, 'slot_name' => 'main', 'label' => 'API Main'];
    $id = $this->postJson("/webadmin/api/page-layouts/$layout/slots", $data)->assertCreated()->json('slot.id');
    $this->getJson("/webadmin/api/page-layouts/$layout")->assertOk()->assertJsonPath('page_layout.layout_slots.0.id', $id);
    $this->putJson("/webadmin/api/page-layouts/$layout/slots/$id", $data + ['before_html' => '<div>'])->assertUnprocessable()->assertJsonPath('code', 'human_only_html');
    PageLayoutSlot::findOrFail($id)->update(['before_html' => '<div class="human">']);
    $this->putJson("/webadmin/api/page-layouts/$layout/slots/$id", $data)->assertOk();
    $this->assertSame('<div class="human">', PageLayoutSlot::findOrFail($id)->before_html);
    $this->putJson("/webadmin/api/page-layouts/$layout/slots/$id", $data + ['before_html' => ''])->assertUnprocessable();
    $other = PageLayout::create(['name' => 'Other', 'handle' => 'other']);
    $this->putJson("/webadmin/api/page-layouts/{$other->id}/slots/$id", $data)->assertNotFound();
    PageLayoutSlot::findOrFail($id)->update(['is_required' => true]);
    $this->withHeader('X-WebBlocks-Confirm', '1')->deleteJson("/webadmin/api/page-layouts/$layout/slots/$id")->assertConflict();
    PageLayoutSlot::findOrFail($id)->update(['is_required' => false]);
    $this->deleteJson("/webadmin/api/page-layouts/$layout/slots/$id")->assertOk();
    $this->assertNull(PageLayoutSlot::find($id));
  }

  #[Test]
  public function custom_block_types_cannot_be_promoted_to_system_types_or_modify_core_types(): void
  {
    $this->token([Caps::DEFINITIONS_WRITE, Caps::DEFINITIONS_DELETE]);
    $data = ['name' => 'Custom', 'slug' => 'custom', 'sort_order' => 10, 'status' => 'draft', 'is_system' => true];
    $id = $this->postJson('/webadmin/api/block-types', $data)->assertCreated()->assertJsonPath('block_type.is_system', false)->json('block_type.id');
    $this->putJson("/webadmin/api/block-types/$id", $data)->assertOk()->assertJsonPath('block_type.is_system', false);
    BlockType::findOrFail($id)->update(['is_system' => true]);
    $this->putJson("/webadmin/api/block-types/$id", $data)->assertConflict();
    $this->withHeader('X-WebBlocks-Confirm', '1')->deleteJson("/webadmin/api/block-types/$id")->assertConflict();
    $this->assertNotNull(BlockType::find($id));
  }

  #[Test]
  public function security_limits_keep_native_validation_and_counter_independence(): void
  {
    $this->token([Caps::REQUEST_SECURITY_WRITE, Caps::SYSTEM_SETTINGS_READ]);
    $this->withHeader('X-WebBlocks-Confirm', '1')->putJson('/webadmin/api/system/settings/security', ['mode' => 'custom', 'api_per_minute' => 0])->assertUnprocessable();
    $this->putJson('/webadmin/api/system/settings/security', ['mode' => 'defaults'])->assertOk();
    $this->getJson('/webadmin/api/system/settings')->assertOk()->assertJsonPath('request_security.has_overrides', false);
  }

  #[Test]
  public function backup_reads_and_transfer_reads_omit_filesystem_paths_manifests_and_raw_logs(): void
  {
    $this->token([Caps::BACKUPS_READ, Caps::SITE_TRANSFERS_READ]);
    $backup = SystemBackup::create(['type' => 'manual', 'status' => 'failed', 'archive_path' => '/private/secret', 'output' => 'password=secret', 'error_message' => 'private error']);
    $site = Site::create(['name' => 'Synthetic', 'handle' => 'synthetic']);
    $export = SiteExport::create(['site_id' => $site->id, 'status' => 'failed', 'archive_path' => '/private/export', 'output_log' => 'password=secret']);
    $import = SiteImport::create(['status' => 'failed', 'archive_path' => '/private/import', 'failure_message' => 'password=secret']);
    foreach (['system/backups', "system/backups/{$backup->id}", 'site-transfers/exports', "site-transfers/exports/{$export->id}", 'site-transfers/imports', "site-transfers/imports/{$import->id}"] as $path) {
      $body = $this->getJson('/webadmin/api/'.$path)->assertOk()->getContent();
      $this->assertStringNotContainsString('/private/', $body);
      $this->assertStringNotContainsString('password=', $body);
      $this->assertStringNotContainsString('manifest', $body);
    }
    $this->getJson("/webadmin/api/system/backups/{$backup->id}/download")->assertForbidden();
    $this->withHeader('X-WebBlocks-Confirm', '1')->postJson("/webadmin/api/system/backups/{$backup->id}/restore", ['acknowledge_restore_risk' => true])->assertForbidden();
  }

  #[Test]
  public function openapi_includes_working_reads_palette_fields_and_native_operation_guards(): void
  {
    $this->token([Caps::CONTENT_READ]);
    $paths = $this->getJson('/webadmin/api/openapi.json')->assertOk()->json('paths');
    foreach (['/sites', '/sites/{site}/domains', '/page-layouts', '/block-types'] as $path) {
    $this->assertArrayHasKey('get', $paths[$path]);
    }
    $this->assertContains('brand_accent', $paths['/sites/{site}/branding']['patch']['x-supported-fields']);
    $this->assertSame('backups.restore', $paths['/system/backups/{backup}/restore']['post']['x-required-capability']);
    foreach (NativeManagementOperations::OPERATIONS as [$method,$path,$controller,$action,$capability,$name,$confirmed]) {
      $route = Route::getRoutes()->getByName('internal-content-api.'.$name);
      $this->assertSame('webadmin/api'.$path, $route->uri());
      $this->assertContains('internal-api.capability:'.$capability, $route->gatherMiddleware());
      $this->assertArrayHasKey($method, $paths[$path]);
    }
    foreach (['/users', '/roles', '/api-tokens', '/system/settings/two-factor'] as $path) {
    $this->assertArrayNotHasKey($path, $paths);
    }
  }

  #[Test]
  public function new_capabilities_are_opt_in_and_have_directly_authored_labels_in_all_six_languages(): void
  {
    foreach (Caps::MANAGEMENT as $capability) {
      $this->assertNotContains($capability, Caps::DEFAULT);
      $key = str_replace(['.', '-'], '_', $capability);
      foreach (['en', 'tr', 'de', 'fr', 'es', 'it'] as $locale) {
        $value = trans('webblocks-cms::management-api.'.$key, [], $locale);
        $this->assertNotSame('webblocks-cms::management-api.'.$key, $value);
        $this->assertNotSame('', $value);
      }
    }
  }
}

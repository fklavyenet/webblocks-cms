<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use WebBlocks\Cms\Models\AntispamSite;
use WebBlocks\Cms\Models\ContactAntispam;
use WebBlocks\Cms\Models\ContactMessage;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SystemSetting;
use WebBlocks\Cms\Support\Antispam\AntispamInstallationSettings;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;
use WebBlocks\Cms\Tests\Support\MaintenanceTestUser;
use WebBlocks\Cms\Tests\TestCase;

class ContactAntispamAccessTest extends TestCase
{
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
    $this->withoutMiddleware('install.required');
    Locale::firstOrCreate(['code' => 'en'], ['name' => 'English', 'is_enabled' => true, 'is_default' => true]);
    config(['contact-antispam.url' => 'https://antispam.example.test']);
    Http::preventStrayRequests();
    SystemSetting::updateOrCreate(['key' => AntispamInstallationSettings::CENTRAL], ['value' => '1']);
    SystemSetting::updateOrCreate(['key' => AntispamInstallationSettings::FEEDBACK], ['value' => '1']);
  }

  private function actor(Site $site, string $role = 'site_admin'): User
  {
    return $this->cmsActor((new User)->forceFill(['role' => $role, 'is_active' => true]), [$site->id]);
  }

  public function test_site_scoping_and_no_key_in_html_or_flashed_validation_input(): void
  {
    $site = Site::create(['name' => 'Synthetic site', 'handle' => 'synthetic']);
    $other = Site::create(['name' => 'Other site', 'handle' => 'other']);
    $this->actingAs($this->actor($site));
    $url = '/webadmin/system/settings/antispam/sites/'.$site->id;
    $this->get($url)->assertForbidden();
    $this->actingAs($this->actor($site, 'super_admin'));
    $this->get($url)->assertOk()->assertSee('Spam connection: Synthetic site')->assertSee('Registered site URL');
    $this->get('/webadmin/system/settings/antispam/sites/'.$other->id)->assertOk();
    $this->from($url)->put($url, ['enabled' => 1, 'origin' => 'https://site.example.test', 'password' => str_repeat('k', 32)])->assertRedirect('/webadmin/system/settings?tab=antispam');
    $this->get($url)->assertOk()->assertDontSee(str_repeat('k', 32));
    $this->from($url)->put($url, ['enabled' => 1, 'origin' => 'https://user:pass@site.example.test?query=1', 'password' => str_repeat('s', 32)])
      ->assertSessionHasErrors('origin')->assertSessionMissing('_old_input.password');
    $this->from($url)->put($url, ['enabled' => 1, 'origin' => ['invalid'], 'password' => str_repeat('s', 32)])
      ->assertSessionHasErrors('origin')->assertSessionMissing('_old_input.password');
    $this->get($url)->assertOk()->assertDontSee(str_repeat('s', 32));
    $this->assertSame(str_repeat('k', 32), AntispamSite::find($site->id)->api_key);
    Http::assertNothingSent();
  }

  public function test_reading_does_not_send_feedback_and_moderation_needs_the_site_permission(): void
  {
    $site = Site::create(['name' => 'Synthetic site', 'handle' => 'synthetic']);
    $page = Page::create(['site_id' => $site->id]);
    $message = ContactMessage::create(['page_id' => $page->id, 'status' => 'new', 'message' => 'Synthetic enquiry', 'email' => 'visitor@example.test']);
    $this->actingAs($this->actor($site));
    $base = '/webadmin/contact-messages/'.$message->id;
    $this->get($base)->assertOk();
    Http::assertNothingSent();
    $this->assertSame('read', $message->fresh()->status);
    $this->assertSame(0, DB::table('wbcms_antispam_feedback')->count());
    DB::table('wbcms_acl_role_permissions')->where('permission', 'cms.messages.update-status')->delete();
    app(RequestMemo::class)->clear();
    $this->post($base.'/antispam/feedback', ['label' => 'spam'])->assertForbidden();
    $this->post($base.'/antispam/retry')->assertForbidden();
    $this->patch($base.'/status', ['status' => 'spam'])->assertForbidden();
    $this->assertSame('read', $message->fresh()->status);
  }

  public function test_a_saved_local_decision_shows_an_honest_pending_result_and_can_be_retried(): void
  {
    $site = Site::create(['name' => 'Synthetic site', 'handle' => 'synthetic']);
    $page = Page::create(['site_id' => $site->id]);
    AntispamSite::create(['site_id' => $site->id, 'origin' => 'https://site.example.test', 'api_key' => str_repeat('k', 32), 'enabled' => true]);
    $message = ContactMessage::create(['page_id' => $page->id, 'status' => 'new', 'message' => 'Synthetic enquiry', 'email' => 'visitor@example.test']);
    $this->actingAs($this->actor($site));
    Http::fake(['*' => Http::response([], 503)]);
    $url = '/webadmin/contact-messages/'.$message->id;
    $this->from($url)->post($url.'/antispam/feedback', ['label' => 'spam'])->assertRedirect($url);
    $this->get($url)->assertOk()->assertSee(__('webblocks-cms::antispam.feedback_pending'))->assertSee('Retry pending operations');
    $this->assertSame('spam', $message->fresh()->status);
    $this->assertSame(1, DB::table('wbcms_antispam_feedback')->whereNull('delivered_at')->count());
    $this->get('/webadmin/contact-messages')->assertOk()->assertSee('Antispam pending');
  }

  public function test_older_messages_offer_an_explicit_assessment_without_training_on_read_or_changing_filed_status(): void
  {
    $site = Site::create(['name' => 'Synthetic site', 'handle' => 'synthetic']);
    $page = Page::create(['site_id' => $site->id]);
    AntispamSite::create(['site_id' => $site->id, 'origin' => 'https://site.example.test', 'api_key' => str_repeat('k', 32), 'enabled' => true]);
    $message = ContactMessage::create(['page_id' => $page->id, 'status' => 'archived', 'message' => 'Synthetic older enquiry', 'email' => 'visitor@example.test']);
    $this->actingAs($this->actor($site));
    $url = '/webadmin/contact-messages/'.$message->id;
    $this->get($url)->assertOk()->assertSee('Not assessed')->assertSee('Assess message')->assertSee('Mark as spam');
    Http::assertNothingSent();
    $this->assertSame(0, ContactAntispam::count());
    Http::fake(['*' => Http::response(['ok' => true, 'data' => ['assessment_id' => (string) Str::uuid(), 'score' => 80, 'decision' => 'spam',
      'engine_version' => '0.1.0', 'feature_version' => '1', 'model_version' => 'account-1-0', 'model_ready' => false, 'test_mode' => false]])]);
    $this->from($url)->post($url.'/antispam/retry')->assertRedirect($url);
    $this->assertSame('archived', $message->fresh()->status);
    $this->assertSame(80, $message->fresh()->spam_score);
    $this->assertSame(0, DB::table('wbcms_antispam_feedback')->count());
  }

  public function test_installation_preferences_apply_to_all_sites_and_are_super_admin_only(): void
  {
    $site = Site::create(['name' => 'Synthetic site', 'handle' => 'synthetic']);
    $other = Site::create(['name' => 'Second synthetic site', 'handle' => 'second']);
    $url = '/webadmin/system/settings/antispam';
    $this->actingAs($this->actor($site));
    $this->put($url, ['central_enabled' => 1, 'feedback_enabled' => 1])->assertForbidden();
    $this->put('/webadmin/system/settings/antispam/sites/'.$site->id, ['enabled' => 0])->assertForbidden();
    $this->actingAs($this->actor($site, 'super_admin'));
    SystemSetting::whereIn('key', [AntispamInstallationSettings::CENTRAL, AntispamInstallationSettings::FEEDBACK])->delete();
    $this->get('/webadmin/system/settings?tab=antispam')->assertOk()->assertSee('Spam protection')
      ->assertSee('Second synthetic site')->assertSee('Local protection')->assertSee('Share spam/normal feedback for learning')
      ->assertSee('id="system-settings-antispam-panel"', false);
    $this->put($url, ['central_enabled' => 1, 'feedback_enabled' => 0])->assertSessionHasNoErrors()
      ->assertRedirect('/webadmin/system/settings?tab=antispam');
    $this->assertSame(['central_enabled' => true, 'feedback_enabled' => false], app(AntispamInstallationSettings::class)->values());
    $this->put($url, ['central_enabled' => 1, 'feedback_enabled' => 1])->assertSessionHasNoErrors();
    $this->assertTrue(app(AntispamInstallationSettings::class)->feedbackEnabled());
    $this->put($url, ['central_enabled' => 0, 'feedback_enabled' => 1])->assertSessionHasNoErrors();
    $this->assertSame(['central_enabled' => false, 'feedback_enabled' => false], app(AntispamInstallationSettings::class)->values());
    $this->from('/webadmin/system/settings?tab=antispam')->put($url, ['central_enabled' => ['bad'], 'feedback_enabled' => 0])->assertSessionHasErrors('central_enabled');
    $this->get('/webadmin/system/settings?tab=antispam')->assertOk()->assertSee('id="system-settings-antispam-panel"', false);
    Http::assertNothingSent();
  }

  public function test_moderators_can_save_local_decisions_without_sharing_or_backfilling_them(): void
  {
    $site = Site::create(['name' => 'Synthetic site', 'handle' => 'synthetic']);
    $page = Page::create(['site_id' => $site->id]);
    AntispamSite::create(['site_id' => $site->id, 'origin' => 'https://site.example.test', 'api_key' => str_repeat('k', 32), 'enabled' => true]);
    SystemSetting::where('key', AntispamInstallationSettings::FEEDBACK)->update(['value' => '0']);
    $message = ContactMessage::create(['page_id' => $page->id, 'status' => 'read', 'message' => 'Synthetic enquiry', 'email' => 'visitor@example.test']);
    $this->actingAs($this->actor($site));
    $url = '/webadmin/contact-messages/'.$message->id;
    $this->from($url)->post($url.'/antispam/feedback', ['label' => 'spam'])->assertRedirect($url)
      ->assertSessionHas('status', __('webblocks-cms::antispam.local_only'));
    $this->assertSame('spam', $message->fresh()->status);
    $this->assertSame(0, DB::table('wbcms_antispam_feedback')->count());
    $this->assertSame(0, ContactAntispam::count());
    Http::assertNothingSent();
  }
}

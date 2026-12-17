<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use WebBlocks\Cms\Actions\ContactMessages\ModerateContactMessage;
use WebBlocks\Cms\Actions\ContactMessages\StoreContactMessage;
use WebBlocks\Cms\Actions\Sites\SaveAntispamSettings;
use WebBlocks\Cms\Http\Controllers\Public\ContactMessageController;
use WebBlocks\Cms\Http\Requests\ContactMessageRequest;
use WebBlocks\Cms\Models\AntispamSite;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\ContactAntispam;
use WebBlocks\Cms\Models\ContactMessage;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Models\SystemSetting;
use WebBlocks\Cms\Support\Antispam\AntispamInstallationSettings;
use WebBlocks\Cms\Support\Antispam\AntispamSchema;
use WebBlocks\Cms\Support\Antispam\ContactAntispamService;
use WebBlocks\Cms\Support\Contact\ContactFormCheck;
use WebBlocks\Cms\Support\Contact\ContactMessageNotificationResult;
use WebBlocks\Cms\Support\Contact\ContactMessageNotifier;
use WebBlocks\Cms\Support\PublicSubmissions\PublicSubmissionProtection;
use WebBlocks\Cms\Tests\TestCase;

class ContactAntispamTest extends TestCase
{
  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function setUp(): void
  {
    parent::setUp();
    config(['contact-antispam.url' => 'https://antispam.example.test']);
    Http::preventStrayRequests();
    SystemSetting::updateOrCreate(['key' => AntispamInstallationSettings::CENTRAL], ['value' => '1']);
    SystemSetting::updateOrCreate(['key' => AntispamInstallationSettings::FEEDBACK], ['value' => '1']);
  }

  private function settings(Site $site): AntispamSite
  {
    return AntispamSite::create(['site_id' => $site->id, 'origin' => 'https://site-'.$site->id.'.example.test', 'api_key' => str_repeat('k', 32), 'enabled' => true]);
  }

  private function message(bool $configure = true, int $score = 0): ContactMessage
  {
    $site = Site::create(['name' => 'Synthetic site', 'handle' => 'site-'.Str::random(8)]);
    $page = Page::create(['site_id' => $site->id, 'status' => 'published']);
    if ($configure) {
    $this->settings($site);
    }

    return ContactMessage::create(['page_id' => $page->id, 'email' => 'synthetic@example.test', 'name' => 'Synthetic sender',
      'subject' => 'Museum website enquiry', 'message' => 'Could we discuss a new exhibition website?', 'spam_score' => $score, 'status' => 'new', 'notification_status' => 'pending']);
  }

  private function assessment(int $score = 0, array $replace = []): array
  {
    return ['ok' => true, 'data' => array_replace(['assessment_id' => (string) Str::uuid(), 'score' => $score,
      'decision' => $score >= 60 ? 'spam' : ($score >= 20 ? 'review' : 'allow'), 'engine_version' => '0.1.0', 'feature_version' => '1',
      'model_version' => 'account-1-0', 'model_ready' => false, 'test_mode' => false], $replace)];
  }

  public function test_disabled_integration_keeps_local_behaviour_without_external_requests(): void
  {
    $message = $this->message(false);
    $service = app(ContactAntispamService::class);
    $this->assertNull($service->prepare($message));
    $this->assertTrue($service->sync($message));
    $this->assertSame('new', $message->fresh()->status);
    Http::assertNothingSent();
  }

  public function test_service_scores_are_saved_and_only_allowlisted_content_is_transmitted(): void
  {
    $message = $this->message();
    Http::fake(['*' => Http::response($this->assessment(91))]);
    $service = app(ContactAntispamService::class);
    $service->prepare($message, 12);
    $this->assertTrue($service->sync($message));
    $message->refresh();
    $this->assertSame('spam', $message->status);
    $this->assertSame(91, $message->spam_score);
    $this->assertSame(91, $message->antispam->remote_score);
    $this->assertFalse($message->antispam->model_ready);
    $this->assertTrue($service->sync($message));
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => array_keys($r->data()) === ['site', 'client_reference', 'subject', 'message', 'surface', 'elapsed_seconds']
      && $r['elapsed_seconds'] === 12 && $r['message'] === $message->message && $r->hasHeader('Authorization', 'Bearer '.str_repeat('k', 32)));
  }

  #[DataProvider('badResponses')]
  public function test_unavailable_invalid_and_test_results_remain_for_review(mixed $body, int $status, string $reason): void
  {
    $message = $this->message();
    Http::fake(['*' => Http::response($body === 'test' ? $this->assessment(0, ['test_mode' => true]) : $body, $status)]);
    $service = app(ContactAntispamService::class);
    $service->prepare($message);
    $this->assertFalse($service->sync($message));
    $this->assertSame('quarantined', $message->fresh()->status);
    $this->assertSame($reason, ContactAntispam::find($message->id)->error_code);
    $this->assertNull(ContactAntispam::find($message->id)->assessment_id);
  }

  public static function badResponses(): array
  {
    return [[str_repeat('x', 1048577), 200, 'invalid_response'], ['bad json', 200, 'invalid_response'], [[], 200, 'invalid_response'], [[], 401, 'credentials_rejected'],
      [[], 403, 'credentials_rejected'], [[], 429, 'rate_limited'], [[], 503, 'service_unavailable'], [[], 302, 'service_unavailable'], ['test', 200, 'test_key']];
  }

  public function test_timeout_retry_reuses_reference_and_preserves_a_manual_archive(): void
  {
    $message = $this->message();
    Http::fake(['*' => fn () => throw new ConnectionException('synthetic timeout')]);
    $service = app(ContactAntispamService::class);
    $state = $service->prepare($message, 15);
    $this->assertFalse($service->sync($message));
    app(ModerateContactMessage::class)->execute($message, 'archived');
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['*' => Http::response($this->assessment())]);
    $this->assertTrue($service->sync($message));
    $this->assertSame('archived', $message->fresh()->status);
    $this->assertSame($state->reference, ContactAntispam::find($message->id)->reference);
    Http::assertSent(fn ($r) => $r['client_reference'] === 'cms-contact:'.$state->reference);
  }

  public function test_acknowledgement_loss_and_a_label_correction_are_delivered_in_order_once(): void
  {
    $message = $this->message();
    $assessment = $this->assessment(85);
    $applied = [];
    $loseFirst = true;
    $calls = [];
    Http::fake(function ($request) use ($assessment, &$applied, &$loseFirst, &$calls) {
      if ($request->method() === 'POST') {
      return Http::response($assessment);
      }
      $revision = $request['revision'];
      $label = $request['label'];
      $calls[] = [$revision, $label];
      if (! isset($applied[$revision])) {
      $applied[$revision] = $label;
      }
      $this->assertSame($applied[$revision], $label);
      if ($loseFirst) {
      $loseFirst = false;
      throw new ConnectionException('synthetic lost acknowledgement');
      }

      return Http::response(['ok' => true, 'data' => ['assessment_id' => $assessment['data']['assessment_id'], 'label' => $label, 'revision' => $revision]]);
    });
    $service = app(ContactAntispamService::class);
    $service->prepare($message);
    $service->sync($message);
    $action = app(ModerateContactMessage::class);
    $this->assertFalse($action->execute($message, 'spam', 'spam'));
    $this->assertSame('spam', $message->fresh()->status);
    $this->assertTrue($action->execute($message, 'read', 'ham'));
    $this->assertTrue($action->execute($message, 'read', 'ham'));
    $this->assertSame([[1, 'spam'], [1, 'spam'], [2, 'ham']], $calls);
    $this->assertSame([1 => 'spam', 2 => 'ham'], $applied);
    $this->assertSame(2, DB::table('wbcms_antispam_feedback')->count());
    $this->assertSame(0, DB::table('wbcms_antispam_feedback')->whereNull('delivered_at')->count());
    $this->assertSame('read', $message->fresh()->status);
  }

  public function test_pending_feedback_waits_for_assessment_and_cannot_cross_site_or_origin_boundaries(): void
  {
    $message = $this->message();
    Http::fake(['*' => Http::response([], 503)]);
    $this->assertFalse(app(ModerateContactMessage::class)->execute($message, 'spam', 'spam'));
    $this->assertSame(1, DB::table('wbcms_antispam_feedback')->count());
    $this->assertSame('spam', $message->fresh()->status);
    $settings = AntispamSite::first();
    $settings->update(['origin' => 'https://different.example.test']);
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake();
    $this->assertFalse(app(ContactAntispamService::class)->sync($message));
    $this->assertSame('configuration_changed', ContactAntispam::find($message->id)->error_code);
    Http::assertNothingSent();
  }

  public function test_message_edits_and_moved_pages_never_reuse_the_original_assessment_scope(): void
  {
    $message = $this->message();
    $service = app(ContactAntispamService::class);
    $service->prepare($message);
    $message->update(['message' => 'A different synthetic enquiry']);
    $this->assertFalse($service->sync($message));
    $this->assertSame('content_changed', $message->fresh()->antispam->error_code);
    $other = Site::create(['name' => 'Other', 'handle' => 'other']);
    $this->settings($other);
    $message->page->update(['site_id' => $other->id]);
    $this->assertFalse($service->sync($message));
    $this->assertSame('not_configured', $message->fresh()->antispam->error_code);
    Http::assertNothingSent();
  }

  public function test_settings_encrypt_and_hide_keys_and_an_empty_replacement_preserves_the_key(): void
  {
    $message = $this->message(false);
    $site = $message->page->site;
    $action = app(SaveAntispamSettings::class);
    $action->execute($site, ['enabled' => true, 'origin' => 'https://synthetic.example.test/', 'password' => str_repeat('k', 32)]);
    $row = AntispamSite::find($site->id);
    $this->assertSame(str_repeat('k', 32), $row->api_key);
    $this->assertStringNotContainsString(str_repeat('k', 32), DB::table('wbcms_antispam_sites')->value('api_key'));
    $this->assertArrayNotHasKey('api_key', $row->toArray());
    $action->execute($site, ['enabled' => false, 'origin' => 'https://synthetic.example.test', 'password' => '']);
    $this->assertSame(str_repeat('k', 32), $row->fresh()->api_key);
    $this->assertFalse($row->fresh()->enabled);
  }

  #[DataProvider('notificationDecisions')]
  public function test_actual_contact_submission_only_notifies_after_an_allow_result(?int $remoteScore, string $expectedStatus, bool $notify, string $body = 'A synthetic public form enquiry', bool $repeat = false, int $localScore = 0): void
  {
    $message = $this->message();
    $site = $message->page->site;
    $locale = Locale::firstOrCreate(['code' => 'en'], ['name' => 'English', 'is_enabled' => true, 'is_default' => true]);
    $site->locales()->syncWithoutDetaching([$locale->id => ['is_enabled' => true]]);
    $page = $message->page;
    $page->translations()->create(['locale_id' => $locale->id, 'name' => 'Contact', 'slug' => 'contact', 'path' => '/contact']);
    $slot = SlotType::firstOrCreate(['slug' => 'main'], ['name' => 'Main', 'status' => 'published']);
    $block = Block::create(['page_id' => $page->id, 'type' => 'contact_form', 'slot_type_id' => $slot->id, 'status' => 'published', 'settings' => ['send_email_notification' => true, 'privacy_notice_url' => '/privacy']]);
    $check = app(ContactFormCheck::class);
    config(['contact.minimum_submit_seconds' => 0]);
    $request = ContactMessageRequest::create('/contact-messages', 'POST', ['block_id' => $block->id, 'name' => 'Synthetic visitor', 'email' => 'visitor@example.test', 'message' => $body,
      '_form_stamp' => $check->issueStamp($block), '_form_check_name' => $check->signedFieldName($block), $check->fieldName($block) => '']);
    $request->setContainer($this->app)->setRedirector($this->app->make('redirect'));
    $this->travel(14)->seconds();
    $request->validateResolved();
    if ($repeat) {
      $first = app(PublicSubmissionProtection::class)->inspect($site->id, 'contact', $block->id, ['message' => $body], null, 30);
      $this->assertSame(0, $first['score']);
    }
    Http::fake(['*' => Http::response($remoteScore === null ? [] : $this->assessment($remoteScore), $remoteScore === null ? 503 : 200)]);
    $notifier = \Mockery::mock(ContactMessageNotifier::class);
    if ($notify) {
      $notifier->shouldReceive('send')->once()->andReturn(ContactMessageNotificationResult::sent('operator@example.test'));
    } else {
    $notifier->shouldNotReceive('send');
    }
    $this->app->instance(ContactMessageNotifier::class, $notifier);
    app(ContactMessageController::class)->store($request);
    $saved = ContactMessage::latest('id')->first();
    $this->assertSame($expectedStatus, $saved->status);
    $this->assertSame($notify ? 'sent' : 'skipped', $saved->notification_status);
    $this->assertSame($notify, $saved->notification_sent_at !== null);
    $this->assertNotNull($saved->antispam);
    $this->assertSame($localScore, $saved->antispam->local_score);
    if ($repeat) {
      $this->assertSame(30, $saved->spam_score);
      $this->assertContains('repeated_content', $saved->spamReasonLabels());
      $this->assertNotContains('multiple_links', $saved->spamReasonLabels());
    }
  }

  public static function notificationDecisions(): array
  {
    return [
      [null, 'quarantined', false], [0, 'new', true], [35, 'quarantined', false], [92, 'spam', false],
      [0, 'new', true, 'See https://example.test/offer'],
      [0, 'quarantined', false, 'See https://example.test/offer', true, 30],
      [0, 'quarantined', false, 'See https://example.test/one https://other.test/two', false, 25],
      [0, 'quarantined', false, 'See https://example.test/one https://other.test/two https://third.test/three', false, 40],
    ];
  }

  public function test_local_risk_is_not_reduced_and_oversized_messages_remain_pending(): void
  {
    $message = $this->message(score: 80);
    Http::fake(['*' => Http::response($this->assessment())]);
    $service = app(ContactAntispamService::class);
    $service->prepare($message);
    $service->sync($message);
    $this->assertSame('spam', $message->fresh()->status);
    $this->assertSame(80, $message->fresh()->spam_score);
    $big = $this->message();
    $big->update(['message' => str_repeat('x', 20001)]);
    $service->prepare($big);
    $this->assertFalse($service->sync($big));
    $this->assertSame('input_too_large', $big->fresh()->antispam->error_code);
    Http::assertSentCount(1);
  }

  public function test_all_six_admin_languages_cover_the_new_panel_strings(): void
  {
    $keys = array_keys(require dirname(__DIR__, 2).'/resources/lang/en/antispam.php');
    sort($keys);
    foreach (['en', 'tr', 'de', 'es', 'fr', 'it'] as $locale) {
      $strings = require dirname(__DIR__, 2).'/resources/lang/'.$locale.'/antispam.php';
      $actual = array_keys($strings);
      sort($actual);
      $this->assertSame($keys, $actual, $locale);
      foreach ($strings as $value) {
      $this->assertNotSame('', trim($value));
      }
    }
  }

  public function test_message_and_required_assessment_identity_are_created_atomically(): void
  {
    $existing = $this->message();
    Schema::drop('wbcms_antispam_feedback');
    Schema::drop('wbcms_contact_antispam');
    $before = ContactMessage::count();
    try {
      app(StoreContactMessage::class)->execute([
        'page_id' => $existing->page_id, 'message' => 'Another synthetic enquiry', 'status' => 'new', 'spam_score' => 0,
      ], 15);
      $this->fail('An unavailable identity store must roll back message creation.');
    } catch (QueryException) {
      $this->assertSame($before, ContactMessage::count());
    } finally {
    AntispamSchema::ensure();
    }
    Http::assertNothingSent();
  }

  public function test_installation_defaults_keep_even_provisioned_sites_local_and_do_not_create_feedback(): void
  {
    SystemSetting::whereIn('key', [AntispamInstallationSettings::CENTRAL, AntispamInstallationSettings::FEEDBACK])->delete();
    $message = $this->message();
    $service = app(ContactAntispamService::class);
    $this->assertSame(['central_enabled' => false, 'feedback_enabled' => false], app(AntispamInstallationSettings::class)->values());
    $this->assertNull($service->prepare($message));
    $this->assertTrue(app(ModerateContactMessage::class)->execute($message, 'spam', 'spam'));
    $this->assertSame('spam', $message->fresh()->status);
    $this->assertSame(0, ContactAntispam::count());
    $this->assertSame(0, DB::table('wbcms_antispam_feedback')->count());
    Http::assertNothingSent();
  }

  public function test_central_scoring_without_feedback_keeps_moderation_and_learning_local(): void
  {
    SystemSetting::where('key', AntispamInstallationSettings::FEEDBACK)->update(['value' => '0']);
    $message = $this->message();
    $service = app(ContactAntispamService::class);
    Http::fake(['*' => Http::response($this->assessment(15))]);
    $service->prepare($message);
    $this->assertTrue($service->sync($message));
    $this->assertSame(15, $message->fresh()->spam_score);
    $this->assertTrue(app(ModerateContactMessage::class)->execute($message, 'spam', 'spam'));
    $this->assertSame(0, DB::table('wbcms_antispam_feedback')->count());
    $this->assertGreaterThan(0, app(PublicSubmissionProtection::class)->inspect(
      $message->page->site_id, 'contact', 1, ['subject' => $message->subject, 'message' => $message->message], null, 30
    )['score']);
    Http::assertSentCount(1);
    Http::assertNotSent(fn ($request) => $request->method() === 'PUT');
  }

  public function test_disabling_sharing_pauses_already_queued_feedback_even_on_explicit_retry(): void
  {
    $message = $this->message();
    $service = app(ContactAntispamService::class);
    Http::fake(['*' => Http::response([], 503)]);
    $this->assertFalse(app(ModerateContactMessage::class)->execute($message, 'spam', 'spam'));
    SystemSetting::where('key', AntispamInstallationSettings::FEEDBACK)->update(['value' => '0']);
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['*' => Http::response($this->assessment())]);
    $this->assertTrue($service->sync($message));
    $this->assertSame(1, DB::table('wbcms_antispam_feedback')->whereNull('delivered_at')->count());
    Http::assertSentCount(1);
    Http::assertNotSent(fn ($request) => $request->method() === 'PUT');
    SystemSetting::where('key', AntispamInstallationSettings::CENTRAL)->update(['value' => '0']);
    Http::swap(new Factory);
    Http::preventStrayRequests();
    $this->assertTrue($service->sync($message));
    $this->assertSame('spam', $message->fresh()->status);
    Http::assertNothingSent();
  }

  public function test_enabling_sharing_does_not_backfill_local_only_decisions(): void
  {
    SystemSetting::where('key', AntispamInstallationSettings::FEEDBACK)->update(['value' => '0']);
    $message = $this->message();
    app(ModerateContactMessage::class)->execute($message, 'spam', 'spam');
    $this->assertSame(0, DB::table('wbcms_antispam_feedback')->count());
    SystemSetting::where('key', AntispamInstallationSettings::FEEDBACK)->update(['value' => '1']);
    $this->assertTrue(app(ContactAntispamService::class)->sync($message));
    $this->assertSame(0, DB::table('wbcms_antispam_feedback')->count());
    Http::assertNothingSent();
  }

  public function test_local_only_settings_need_neither_remote_credentials_nor_an_endpoint(): void
  {
    config(['contact-antispam.url' => '']);
    $message = $this->message(false);
    app(SaveAntispamSettings::class)->execute($message->page->site, ['enabled' => false]);
    $this->assertSame(0, AntispamSite::count());
    Http::assertNothingSent();
  }
}

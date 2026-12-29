<?php

namespace WebBlocks\Cms\Tests\Feature;

use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use WebBlocks\Cms\Http\Controllers\Admin\SystemUpdateController;
use WebBlocks\Cms\Models\AdminUpdateOperation;
use WebBlocks\Cms\Models\SystemUpdateRun;
use WebBlocks\Cms\Support\System\SystemUpdateInspector;
use WebBlocks\Cms\Support\System\Updates\AdminUpdateIndicator;
use WebBlocks\Cms\Support\Translations\CmsTranslator;
use WebBlocks\Cms\Support\Updates\Client\Updates\ProgressAssets;
use WebBlocks\Cms\Support\WebBlocks;
use WebBlocks\Cms\Tests\TestCase;

/**
 * Renders the v3 fleet-standard System Updates screen in both states and pins
 * its key elements: single card, avatar header, one-click update button with
 * backup note + Backups-screen advisory, per-version changelog accordion,
 * permanent history accordion with eye-modal logs, and the interstitial
 * progress modal — with the retired two-phase surface absent.
 */
class SystemUpdatesScreenTest extends TestCase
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

  #[Test]
  public function installation_identity_is_no_longer_linked_from_the_updates_screen(): void
  {
    $html = $this->renderScreen($this->updateAvailableReport(), collect());
    $this->assertSame(0, $this->xpath($html)->query('//a[contains(@href,"/system/installation")]')->length);
  }

  #[Test]
  public function shared_confirmation_labels_name_the_operation_without_treating_every_post_as_deletion(): void
  {
    foreach ([['DELETE', null, 'deleting'], ['POST', null, 'applying'], ['POST', 'restoring', 'restoring']] as [$method, $pendingOperation, $label]) {
      $html = view('webblocks-cms::admin.partials.destructive-confirmation-modal', [
        'id' => 'synthetic-confirmation', 'title' => 'Synthetic action', 'action' => '/synthetic-action',
        'method' => $method, 'pendingOperation' => $pendingOperation, 'slot' => '',
      ])->render();
      $form = $this->xpath($html)->query('//form')->item(0);
      $this->assertSame(__('webblocks-cms::modal-submit.'.$label), $form->getAttribute('data-wb-action-label'));
    }
  }

  #[Test]
  public function explicit_check_results_survive_passive_polling_and_only_the_updates_screen_consumes_them(): void
  {
    $inspector = $this->mock(SystemUpdateInspector::class);
    foreach (['en', 'tr', 'de', 'fr', 'es', 'it'] as $locale) {
      app()->setLocale($locale);
      foreach (['update_available', 'up_to_date', 'incompatible', 'no_releases', 'unknown', 'error', 'local_newer'] as $state) {
        $report = $this->updateAvailableReport();
        $report['version']['state'] = $state === 'local_newer' ? 'up_to_date' : $state;
        $report['version']['update_available'] = $state === 'update_available';
        if ($state === 'local_newer') {
          $report['version']['latest_version'] = '1.39.0';
        }
        $inspector->shouldReceive('refreshReport')->once()->andReturn($report);
        $inspector->shouldReceive('report')->once()->andReturn($report);
        $controller = app(SystemUpdateController::class);
        $controller->check();
        $receipt = session('system_updates_check_result');
        $expected = match ($state) {
          'update_available' => __('webblocks-cms::admin-feedback.updates.available_version', ['version' => '1.41.0']),
          'up_to_date' => __('webblocks-cms::admin-feedback.updates.current'),
          'local_newer' => __('webblocks-cms::admin.updates.messages.local_newer'),
          'incompatible' => __('webblocks-cms::admin-feedback.updates.incompatible_version', ['version' => '1.41.0']),
          'no_releases' => __('webblocks-cms::admin-feedback.updates.no_releases'),
          default => __('webblocks-cms::admin-feedback.updates.check_failed'),
        };
        $this->assertSame($expected, $receipt['message']);
        $this->assertSame(in_array($state, ['unknown', 'error'], true), $receipt['tone'] === 'danger');
        // Simulate unrelated web requests aging global flash data, including both
        // topbar and operation polling. Neither may consume the explicit receipt.
        foreach ([[], ['active' => '1']] as $query) {
          $controller->indicator(Request::create('/indicator', 'GET', $query));
          session()->ageFlashData();
          $this->assertSame($receipt, session('system_updates_check_result'));
        }
        $html = $controller->index(Request::create('/updates'))->render();
        $xpath = $this->xpath($html);
        $result = $xpath->query('//*[@data-wb-update-check-result]')->item(0);
        $this->assertNotNull($result);
        $this->assertSame($expected, trim($result->textContent));
        $this->assertSame(1, $xpath->query('//*[@data-wb-update-check-result]/ancestor::section[contains(@class,"wb-card")]//a[@data-wb-action-link]')->length);
        $this->assertNull(session('system_updates_check_result'));
        $this->assertNull(session('status'));
      }
    }
  }

  #[Test]
  public function cms_owned_shells_localize_shared_feedback_without_replacing_detailed_updates(): void
  {
    $html = $this->renderScreen($this->updateAvailableReport(), collect());
    $xpath = $this->xpath($html);
    $this->assertSame(1, $xpath->query('//body[@data-wb-action-feedback and @data-wb-action-label]')->length);
    $this->assertSame(1, $xpath->query('//form[@data-pc-update-form and @data-wb-action-feedback="off"]')->length);
    $this->assertSame(1, $xpath->query('//*[@data-update-elapsed]')->length);
    $this->assertSame(1, $xpath->query('//*[@data-update-stage]')->length);
    $this->assertSame(0, $xpath->query('//template[@data-wb-modal-submit-feedback]')->length);
    foreach (['en', 'tr', 'de', 'fr', 'es', 'it'] as $locale) {
      $translator = app(CmsTranslator::class);
      $label = $translator->get('modal-submit.processing', $locale);
      $this->assertNotSame('modal-submit.processing', $label);
      $guest = view('webblocks-cms::layouts.guest', ['guestLocaleCode' => $locale])->render();
      $this->assertStringContainsString('data-wb-action-label="'.e($label).'"', $guest);
    }
  }

  #[Test]
  public function controller_restores_cached_modal_translations_in_every_panel_language(): void
  {
    $this->mock(SystemUpdateInspector::class)->shouldReceive('report')->andReturn($this->updateAvailableReport());

    foreach (['en', 'tr', 'de', 'fr', 'es', 'it'] as $locale) {
      app()->setLocale($locale);
      app('translator')->addLines([
        'updates.elapsed' => 'Foreign elapsed',
        'updates.progress.running' => 'publisher-client::updates.progress.running',
        'updates.progress.recheck' => 'Foreign recheck',
      ], $locale, 'publisher-client');

      $html = app(SystemUpdateController::class)->index(Request::create('/'))->render();
      $expected = require dirname(__DIR__, 2).'/src/Support/Updates/Client/Resources/lang/'.$locale.'/updates.php';
      $this->assertStringContainsString(e($expected['elapsed']), $html);
      $this->assertStringContainsString('data-progress-running="'.e($expected['progress']['running']).'"', $html);
      $this->assertStringContainsString(e($expected['progress']['recheck']), $html);
      $this->assertStringNotContainsString('publisher-client::updates.', $html);
      $this->assertStringNotContainsString('Foreign elapsed', $html);
      $this->assertStringNotContainsString('Foreign recheck', $html);
    }
  }

  #[Test]
  public function failed_receipts_show_the_summary_and_failure_after_long_command_output(): void
  {
    $run = $this->makeRun(12, '1.112.1', '1.112.2', SystemUpdateRun::STATUS_RESTORED,
      str_repeat("Package discovery completed.\n", 180)."\nMissing dependency rejected; backup restored. token=fixture-private-value");
    $run->summary = 'Package migration failed; backup restored.';
    $html = $this->renderScreen($this->updateAvailableReport(), collect([$run]));
    $this->assertStringContainsString('Package migration failed; backup restored.', $html);
    $this->assertStringContainsString('Missing dependency rejected; backup restored.', $html);
    $this->assertStringNotContainsString('fixture-private-value', $html);
  }

  #[Test]
  public function the_update_available_state_renders_the_v3_card(): void
  {
    $html = $this->renderScreen($this->updateAvailableReport(), runs: collect([
      $this->makeRun(1, '1.39.0', '1.40.0', SystemUpdateRun::STATUS_SUCCESS, output: "Applied 1.40.0\nDatabase migrated."),
      $this->makeRun(2, '1.38.0', '1.39.0', SystemUpdateRun::STATUS_SUCCESS),
    ]));

    if ($path = getenv('WEBBLOCKS_STACK_UPDATES_FIXTURE')) {
      file_put_contents($path, $html);
    }

    // Single-card header with avatar + icon.
    $this->assertStringContainsString('wb-avatar wb-avatar-lg wb-avatar-info', $html);
    $this->assertStringContainsString('wb-icon-arrow-up-circle', $html);
    $this->assertStringContainsString('1.40.0 → 1.41.0', $html);

    // One-click update button (no confirm step) + microcopy + backup advisory link.
    $this->assertStringContainsString('Update to 1.41.0', $html);
    $this->assertStringContainsString('data-pc-update-form', $html);
    $this->assertStringContainsString('Backed up first · restored automatically on failure', $html);
    $this->assertStringContainsString('open the backups screen', $html);
    $this->assertStringContainsString(route('admin.system.backups.index'), $html);

    // Cumulative per-version changelog accordion, version-only rows as wb-list-item.
    $this->assertStringContainsString('What&#039;s new since 1.40.0', $html);
    $this->assertStringContainsString('wb-accordion-trigger', $html);
    $this->assertStringContainsString('One-click self-updates.', $html);
    $this->assertStringContainsString('<h4 class="wb-text-sm"><strong>Highlights</strong></h4>', $html);
    $this->assertStringContainsString('wb-list-item', $html);

    // Progress modal wired to the indicator poll.
    $this->assertStringContainsString('data-pc-update-modal', $html);
    $this->assertStringContainsString(route('admin.system.updates.indicator'), $html);
    $this->assertStringContainsString('System update: 1.41.0', $html);

    // History accordion + eye-modal log.
    $this->assertStringContainsString('Update history', $html);
    $this->assertStringNotContainsString('href="'.route('admin.system.diagnostics.index').'"', $html);
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8" ?>'.$html);
    $xpath = new DOMXPath($document);
    $actions = $xpath->query('//div[@id="wb-update-history"]//td[@class="wb-table-actions"]/div[@class="wb-action-group"]/*');
    $this->assertSame(3, $actions->length);
    $this->assertSame('#wb-run-log-1', $actions->item(0)->getAttribute('data-wb-target'));
    $this->assertSame(1, $xpath->query('./i[@class="wb-icon wb-icon-eye"]', $actions->item(0))->length);
    $this->assertSame(route('admin.system.diagnostics.index', ['run_id' => 1]), $actions->item(1)->getAttribute('href'));
    $this->assertSame(route('admin.system.diagnostics.index', ['run_id' => 2]), $actions->item(2)->getAttribute('href'));
    $this->assertStringContainsString('wb-run-log-1', $html);
    $this->assertStringContainsString('Applied 1.40.0', $html);

    $this->assertRetiredSurfaceAbsent($html);
  }

  #[Test]
  public function the_update_screen_loads_the_shared_progress_asset_and_server_admission_contract(): void
  {
    $html = $this->renderScreen($this->updateAvailableReport(), runs: collect());
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8" ?>'.$html);
    $xpath = new DOMXPath($document);

    $scripts = $xpath->query('//script[@src="'.ProgressAssets::url().'?v='.WebBlocks::VERSION.'"]');
    $this->assertCount(1, $scripts);
    $script = $scripts->item(0);
    $this->assertInstanceOf(DOMElement::class, $script);
    $this->assertTrue($script->hasAttribute('defer'));

    $response = $this->get($script->getAttribute('src'));
    $response->assertOk()
      ->assertHeader('Content-Type', 'application/javascript; charset=UTF-8')
      ->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->assertInstanceOf(BinaryFileResponse::class, $response->baseResponse);
    $asset = dirname(__DIR__, 2).'/src/Support/Updates/Client/Resources/js/update-progress.js';
    $this->assertFileExists($asset);
    $this->assertSame(realpath($asset), $response->baseResponse->getFile()->getRealPath());
    $this->assertNotEmpty($response->baseResponse->getFile()->getContent());

    $opener = $xpath->query('//*[@id="pc-update-progress-open"]')->item(0);
    $this->assertInstanceOf(DOMElement::class, $opener);
    $this->assertSame('server', $opener->getAttribute('data-pc-admission'));
    $this->assertTrue($opener->hasAttribute('data-pc-refresh-on-success'));
    $this->assertSame(route('admin.system.updates.indicator', ['active' => 1]), $opener->getAttribute('data-pc-active-url'));
    $this->assertStringContainsString('checking again', $opener->getAttribute('data-progress-reconnecting'));
    $this->assertSame(route('admin.system.updates.indicator'), $opener->getAttribute('data-pc-health-url'));
    $this->assertSame('#pc-update-progress', $opener->getAttribute('data-wb-target'));
    $this->assertCount(1, $xpath->query('//*[@id="pc-update-progress" and @data-pc-update-modal]'));
    $status = $xpath->query('//button[@data-pc-update-status]')->item(0);
    $result = $xpath->query('//*[@data-pc-update-result]')->item(0);
    $this->assertInstanceOf(DOMElement::class, $status);
    $this->assertTrue($status->hasAttribute('hidden'));
    $this->assertSame('button', $status->getAttribute('type'));
    $this->assertCount(1, $xpath->query('//button[@data-pc-update-hide]'));
    $forms = $xpath->query('//form[@data-pc-update-form]');
    $this->assertCount(1, $forms);
    $this->assertSame(route('admin.system.updates.store'), $forms->item(0)->getAttribute('action'));

    $stage = $xpath->query('//*[@data-update-stage]')->item(0);
    $bar = $xpath->query('//*[@data-update-loading]//*[@role="progressbar"]')->item(0);
    $this->assertInstanceOf(DOMElement::class, $stage);
    $this->assertInstanceOf(DOMElement::class, $bar);
    $this->assertSame($stage->getAttribute('id'), $bar->getAttribute('aria-labelledby'));
    $this->assertStringContainsString('wb-progress-bar-indeterminate', $bar->getAttribute('class'));
    $this->assertFalse($bar->hasAttribute('aria-valuenow'));
    $this->assertCount(0, $xpath->query('//*[@data-update-steps]'));
    $this->assertCount(1, $xpath->query('//*[@data-update-elapsed and @role="timer" and @aria-live="off"]'));
    $modal = $xpath->query('//*[@id="pc-update-progress"]')->item(0);
    $this->assertCount(1, $xpath->query('//*[@data-update-loading]//*[@data-update-stage]'));
    $this->assertCount(1, $xpath->query('//*[@data-update-loading]//*[@data-update-running-help]'));
    $this->assertCount(0, $xpath->query('//*[@data-update-loading]//*[@data-update-elapsed or @data-update-message]'));
    $this->assertStringContainsString('System update:', $xpath->query('//*[@id="pc-update-progress-title"]')->item(0)->textContent);
    $this->assertStringNotContainsString('This can take a minute', $document->saveHTML($modal));
    $this->assertLessThan(strpos($document->saveHTML($modal), 'data-update-elapsed'), strpos($document->saveHTML($modal), 'data-update-loading'));

    if ($fixture = getenv('WEBBLOCKS_UPDATE_PROGRESS_FIXTURE')) {
      $forms->item(0)->setAttribute('action', '/update');
      $opener->setAttribute('data-pc-health-url', '/health');
      $opener->setAttribute('data-pc-active-url', '/health?active=1');
      $xpath->query('//*[@data-update-return]')->item(0)->setAttribute('href', '#completed');
      file_put_contents($fixture, '<!doctype html><html lang="en" data-wb-theme="light"><body>'.$document->saveHTML($forms->item(0)).$document->saveHTML($status).$document->saveHTML($result).$document->saveHTML($modal).$document->saveHTML($opener).'</body></html>');
    }
  }

  #[Test]
  public function status_lookup_and_screen_use_the_active_receipt_without_refreshing_release_metadata(): void
  {
    $operation = AdminUpdateOperation::create([
      'id' => 'b0a62a6a-ec80-4c35-866a-2dc056bc02b7',
      'user_id' => 1,
      'from_version' => '1.38.0',
      'target_version' => '1.39.0',
      'checksum_sha256' => str_repeat('a', 64),
      'status' => 'queued',
      'started_at' => now(),
    ]);
    $this->mock(AdminUpdateIndicator::class)->shouldNotReceive('payload');
    $controller = app(SystemUpdateController::class);
    $lookup = Request::create('/?active=1');
    $response = $controller->indicator($lookup);
    $this->assertSame($operation->id, $response->getData(true)['progress']['operation_id']);
    $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

    $report = $this->upToDateReport();
    $this->mock(SystemUpdateInspector::class)->shouldReceive('report')->once()->andReturn($report);
    $view = $controller->index(Request::create('/'));
    $this->assertSame($operation->id, $view->getData()['updateProgress']['operation_id']);

    auth()->guard()->setUser(new class(['id' => 1, 'name' => 'Synthetic administrator']) extends GenericUser
    {
      public function can(string $ability): bool
      {
        return $ability === 'access-system';
      }
    });
    $html = $view->render();
    $this->assertStringContainsString('data-active-operation="'.$operation->id.'"', $html);
    $this->assertStringContainsString('System update: 1.39.0', $html);
    $this->assertStringContainsString('Show status', $html);
    $this->assertStringNotContainsString('data-pc-update-form', $html);

    $operation->update(['status' => 'restored', 'finished_at' => now()]);
    $this->assertSame([], $controller->indicator($lookup)->getData(true)['progress']);
    $exact = $controller->indicator(Request::create('/?operation='.$operation->id))->getData(true)['progress'];
    $this->assertSame($operation->id, $exact['operation_id']);
    $this->assertTrue($exact['terminal']);
  }

  #[Test]
  public function the_completion_page_shows_the_verified_result_with_the_fresh_card(): void
  {
    $version = WebBlocks::version();
    $report = $this->upToDateReport();
    $report['installed_version'] = $report['version']['installed_version'] = $report['version']['latest_version'] = $version;
    $this->mock(SystemUpdateInspector::class)->shouldReceive('report')->andReturn($report);
    $operation = AdminUpdateOperation::create([
      'id' => 'b0a62a6a-ec80-4c35-866a-2dc056bc02b7',
      'user_id' => 1,
      'from_version' => '1.39.0',
      'target_version' => $version,
      'checksum_sha256' => str_repeat('a', 64),
      'status' => 'success',
      'started_at' => now()->subMinute(),
      'finished_at' => now(),
    ]);
    auth()->guard()->setUser(new class(['id' => 1, 'name' => 'Synthetic administrator']) extends GenericUser
    {
      public function can(string $ability): bool
      {
        return $ability === 'access-system';
      }
    });
    $controller = app(SystemUpdateController::class);
    $request = Request::create('/?completed_operation='.$operation->id);
    $html = $controller->index($request)->render();
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8" ?>'.$html);
    $xpath = new DOMXPath($document);
    $message = 'Updated to '.$version.' successfully.';
    $this->assertSame($message, trim($xpath->query('//*[@role="status" and contains(@class, "wb-alert-success")]')->item(0)->textContent));
    $this->assertStringContainsString('Up to date', $html);
    $this->assertStringContainsString('Installed version <strong>'.$version.'</strong>', $html);
    $this->assertCount(0, $xpath->query('//*[@data-pc-update-status and not(@hidden)] | //form[@data-pc-update-form]'));

    foreach (['/', '/?completed_operation[]=invalid', '/?completed_operation=00000000-0000-4000-8000-000000000099'] as $url) {
      $this->assertStringNotContainsString($message, $controller->index(Request::create($url))->render());
    }

    $operation->update(['status' => 'success_with_warnings']);
    $this->assertStringNotContainsString($message, $controller->index($request)->render());

    $operation->update(['status' => 'success', 'target_version' => '0.1.0']);
    $this->assertStringNotContainsString($message, $controller->index($request)->render());
  }

  #[Test]
  public function the_up_to_date_state_renders_the_quiet_card_with_current_notes(): void
  {
    $html = $this->renderScreen($this->upToDateReport(), runs: collect());

    // Success avatar + single "Installed version · Last checked" line.
    $this->assertStringContainsString('wb-avatar wb-avatar-lg wb-avatar-success', $html);
    $this->assertStringContainsString('Up to date', $html);
    $this->assertStringContainsString('Installed version', $html);
    $this->assertStringContainsString('Last checked', $html);
    $this->assertStringContainsString('2026-07-23 10:00', $html);

    // Folded "What's new in X" accordion for the current release.
    $this->assertStringContainsString('What&#039;s new in 1.40.0', $html);
    $this->assertStringContainsString('<h4 class="wb-text-sm"><strong>Highlights</strong></h4>', $html);

    // No update action in this state.
    $this->assertStringNotContainsString('data-pc-update-form', $html);
    $this->assertStringNotContainsString('data-pc-update-modal', $html);

    // No recorded runs → the history accordion is not rendered at all.
    $this->assertStringNotContainsString('Update history', $html);
    $this->assertStringNotContainsString('wb-update-history', $html);

    $this->assertRetiredSurfaceAbsent($html);
  }

  #[Test]
  public function failing_preflight_checks_render_as_a_warning_callout_without_the_update_button(): void
  {
    $report = $this->updateAvailableReport();
    $report['can_update'] = false;
    $report['checks'][] = [
      'label' => 'Free disk space',
      'status' => 'fail',
      'message' => 'Only 100 MB free; at least 500 MB is required.',
      'badge_class' => 'wb-status-danger',
    ];

    $html = $this->renderScreen($report, runs: collect());

    $this->assertStringContainsString('data-webblocks-updates-preflight', $html);
    $this->assertStringContainsString('Preflight checks need attention', $html);
    $this->assertStringContainsString('Only 100 MB free; at least 500 MB is required.', $html);
    $this->assertStringNotContainsString('data-pc-update-form', $html);
  }

  #[Test]
  public function history_keeps_start_and_finish_as_distinct_events_with_seconds(): void
  {
    config(['app.timezone' => 'UTC']);
    $finished = $this->makeRun(71, '1.39.0', '1.40.0', 'success');
    $unfinished = $this->makeRun(72, '1.40.0', '1.40.1', 'failed');
    $unfinished->finished_at = null;
    $html = $this->renderScreen($this->upToDateReport(), collect([$finished, $unfinished]));
    $xpath = $this->xpath($html);
    $table = '//div[@id="wb-update-history"]//table';
    $this->assertSame('Started on', trim($xpath->evaluate('string('.$table.'/thead/tr/th[5])')));
    $this->assertSame('Finished on', trim($xpath->evaluate('string('.$table.'/thead/tr/th[6])')));
    $this->assertSame('2026-07-20T09:00:00+00:00', $xpath->evaluate('string('.$table.'/tbody/tr[1]/td[5]/time/@datetime)'));
    $this->assertSame('2026-07-20T09:02:00+00:00', $xpath->evaluate('string('.$table.'/tbody/tr[1]/td[6]/time/@datetime)'));
    $this->assertSame('Not finished', trim($xpath->evaluate('string('.$table.'/tbody/tr[2]/td[6])')));
    $this->assertSame(0, $xpath->query($table.'/tbody/tr[2]/td[6]/time')->length);
    $this->assertStringContainsString('Time zone: UTC', $html);
  }

  #[Test]
  public function security_reports_and_separate_actions_are_absent_in_both_update_states(): void
  {
    $security = ['available' => true, 'can_start' => true, 'checks' => collect(), 'recoveries' => collect(), 'state' => 'unverified'];
    foreach ([$this->updateAvailableReport(), $this->upToDateReport()] as $report) {
      $html = $this->renderScreen($report, collect(), $security);
      $xpath = $this->xpath($html);
      $this->assertSame(0, $xpath->query('//*[@data-wb-dependency-security]')->length);
      $this->assertSame(0, $xpath->query('//button[@formaction]')->length);
      $this->assertStringNotContainsString('Dependency security', $html);
      $this->assertStringNotContainsString('dependency-security.js', $html);
    }
  }

  private function renderScreen(array $report, $runs, ?array $dependencySecurity = null): string
  {
    return view('webblocks-cms::admin.system.updates', [
      'report' => $report,
      'runs' => $runs,
      'preflight' => $report['checks'] ?? [],
      'checkedAt' => CarbonImmutable::parse('2026-07-23 10:00'),
      ...($dependencySecurity === null ? [] : ['dependencySecurity' => $dependencySecurity]),
    ])->render();
  }

  private function makeRun(int $id, string $from, string $to, string $status, ?string $output = null): SystemUpdateRun
  {
    $run = new SystemUpdateRun([
      'from_version' => $from,
      'to_version' => $to,
      'status' => $status,
      'output' => $output,
      'started_at' => '2026-07-20 09:00:00',
      'finished_at' => '2026-07-20 09:02:00',
    ]);
    $run->id = $id;

    return $run;
  }

  private function updateAvailableReport(): array
  {
    return [
      'checked_at' => CarbonImmutable::parse('2026-07-23 10:00'),
      'installed_version' => '1.40.0',
      'version' => [
        'state' => 'update_available',
        'label' => 'Update available',
        'message' => 'A newer published release is available.',
        'badge_class' => 'wb-status-info',
        'installed_version' => '1.40.0',
        'latest_version' => '1.41.0',
        'update_available' => true,
        'compatibility' => ['status' => 'compatible', 'reasons' => []],
        'error_message' => null,
        'release' => [
          'version' => '1.41.0',
          'download_url' => 'https://updates.example.test/webblocks-cms-1.41.0.zip',
          'changelog_entries' => [
            [
              'version' => '1.41.0',
              'name' => 'WebBlocks CMS 1.41.0',
              'summary' => 'One-click self-updates.',
              'groups' => [['key' => 'highlights', 'label' => 'Highlights', 'items' => ['Single update flow.']]],
              'fallback_notes' => [],
              'released_at' => '2026-07-22',
            ],
            [
              'version' => '1.40.5',
              'name' => 'WebBlocks CMS 1.40.5',
              'summary' => null,
              'groups' => [],
              'fallback_notes' => [],
              'released_at' => '2026-07-10',
            ],
          ],
        ],
      ],
      'checks' => [
        ['label' => 'Database connection', 'status' => 'pass', 'message' => 'OK', 'badge_class' => 'wb-status-active'],
      ],
      'can_update' => true,
    ];
  }

  private function upToDateReport(): array
  {
    return [
      'checked_at' => CarbonImmutable::parse('2026-07-23 10:00'),
      'installed_version' => '1.40.0',
      'version' => [
        'state' => 'up_to_date',
        'label' => 'Already up to date',
        'message' => 'This install is already on the latest published release.',
        'badge_class' => 'wb-status-active',
        'installed_version' => '1.40.0',
        'latest_version' => '1.40.0',
        'update_available' => false,
        'compatibility' => ['status' => 'compatible', 'reasons' => []],
        'error_message' => null,
        'release' => [
          'version' => '1.40.0',
          'release_details' => [
            'title' => 'WebBlocks CMS 1.40.0',
            'summary' => 'Admin polish and drift cleanup.',
            'groups' => [['key' => 'highlights', 'label' => 'Highlights', 'items' => ['Admin CSS cleanup.']]],
            'fallback_notes' => [],
            'has_notes' => true,
          ],
        ],
      ],
      'checks' => [
        ['label' => 'Database connection', 'status' => 'pass', 'message' => 'OK', 'badge_class' => 'wb-status-active'],
      ],
      'can_update' => false,
    ];
  }

  private function assertRetiredSurfaceAbsent(string $html): void
  {
    // Two-phase / blocker-era surface must be gone.
    $this->assertStringNotContainsString('Continue update', $html);
    $this->assertStringNotContainsString('support-report', $html);
    $this->assertStringNotContainsString('Download support report', $html);
    $this->assertStringNotContainsString('data-webblocks-updates-hero', $html);
    $this->assertStringNotContainsString('Package Safety Details', $html);
    $this->assertStringNotContainsString('Technical details and history', $html);
  }

  private function xpath(string $html): DOMXPath
  {
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8" ?>'.$html);

    return new DOMXPath($document);
  }
}

<?php

namespace WebBlocks\Cms\Tests\Support;

use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Process\Process;
use WebBlocks\Cms\Support\WebBlocks;

final class BrowserFixtureServer
{
  private const SCENARIOS = [
    'accessibility' => ['AccessibilityAuthoringTest', 'WEBBLOCKS_ACCESSIBILITY_FIXTURE', 'gallery_controls_and_contact_errors'],
    'feedback-controls' => ['BlockSettingsSchemaTest', 'WEBBLOCKS_FEEDBACK_CONTROLS_FIXTURE', 'feedback_controls_browser_fixture'],
    'sidebar' => ['AdminSidebarGroupingTest', 'WEBBLOCKS_SIDEBAR_FIXTURE', 'desktop_sidebar_toggle_and_preference'],
    'sidebar-recovery' => ['AdminSidebarGroupingTest', 'WEBBLOCKS_SIDEBAR_FIXTURE', 'desktop_sidebar_toggle_and_preference'],
    'accordion' => ['AccordionBlocksTest', 'WEBBLOCKS_ACCORDION_FIXTURE', 'browser_fixture_uses_real_editor'],
    'filter-fields' => ['ListingFiltersDatesTest', 'WEBBLOCKS_FILTER_FIELDS_FIXTURE', 'selected_fields_compare_explicit_defaults'],
    'slot-colors' => ['SlotColorsTest', 'WEBBLOCKS_SLOT_COLORS_FIXTURE', 'workspace_and_browser_fixture'],
    'appearance' => ['AppearanceTest', 'WEBBLOCKS_APPEARANCE_FIXTURE', 'appearance_browser_fixture'],
    'appearance-site-user' => ['AppearanceAccessTest', 'WEBBLOCKS_APPEARANCE_SITE_USER_FIXTURE', 'context_controls_share_the_settings_form'],
    'adjacent-feedback' => ['AdjacentActionFeedbackTest', 'WEBBLOCKS_ADJACENT_FEEDBACK_FIXTURE', 'short_actions_render'],
    'editor-save' => ['EditorRecoveryTest', 'WEBBLOCKS_EDITOR_SAVE_FIXTURE', 'editor_save_browser_fixture'],
    'two-factor-policy' => ['TwoFactorAuthenticationTest', 'WEBBLOCKS_TWO_FACTOR_POLICY_FIXTURE', 'policy_card_keeps_delivery_with_confirmation'],
    'consent-admin' => ['ConsentManagementTest', 'WEBBLOCKS_CONSENT_ADMIN_FIXTURE', 'authorized_panel_users_can_open_all_three_screens_and_preview'],
    'system-picker' => ['CookieSettingsBlockTest', 'WEBBLOCKS_SYSTEM_PICKER_FIXTURE', 'system_picker_uses_the_system_flag'],
    'block-picker' => ['CookieSettingsBlockTest', 'WEBBLOCKS_SYSTEM_PICKER_FIXTURE', 'system_picker_uses_the_system_flag'],
    'consent' => ['ConsentBrowserTest', 'WEBBLOCKS_CONSENT_FIXTURE', 'consent_browser_fixture'],
    'retention' => ['SchedulerSetupTest', 'WEBBLOCKS_RETENTION_FIXTURE', 'retention_table_browser_fixture'],
    'health' => ['SchedulerSetupTest', 'WEBBLOCKS_HEALTH_FIXTURE', 'retention_table_browser_fixture'],
    'scheduler' => ['SchedulerSetupTest', 'WEBBLOCKS_SCHEDULER_FIXTURE', 'retention_table_browser_fixture'],
    'parent' => ['SlotBlockEditorFragmentSafetyTest', 'WEBBLOCKS_PARENT_FIXTURE', 'full_and_fragment_parent_options'],
    'dirty-overlay' => ['SlotBlockEditorFragmentSafetyTest', 'WEBBLOCKS_PARENT_FIXTURE', 'full_and_fragment_parent_options'],
    'brand-media' => ['BrandMediaTest', 'WEBBLOCKS_BRAND_MEDIA_FIXTURE', 'picker_exports_brand_role'],
    'asset-picker' => ['AssetPickerViewTest', 'WEBBLOCKS_ASSET_PICKER_FIXTURE', 'picker_results_remain_inert'],
    'rich-text' => ['RichTextEditorViewTest', 'WEBBLOCKS_RICH_TEXT_FIXTURE', 'editor_controls_and_shared_dialogs'],
    'editor-preview' => ['EditorPreviewTest', 'WEBBLOCKS_EDITOR_PREVIEW_FIXTURE', 'editor_panel_browser_fixture'],
    'job-progress' => ['JobExecutionTest', 'WEBBLOCKS_JOB_PROGRESS_FIXTURE', 'job_progress_browser_fixture'],
    'seo-audit' => ['SiteSeoAuditTest', 'WEBBLOCKS_SEO_FIXTURE', 'shared_links_merge_by_real_source'],
    'jobs' => ['JobExecutionTest', 'WEBBLOCKS_JOBS_FIXTURE', 'jobs_browser_fixture'],
    'update-progress' => ['SystemUpdatesScreenTest', 'WEBBLOCKS_UPDATE_PROGRESS_FIXTURE', 'shared_progress_asset_and_server_admission'],
    'update-attention' => ['UnfinishedSystemUpdateTest', 'WEBBLOCKS_UPDATE_ATTENTION_FIXTURE', 'attention_browser_fixture'],
  ];

  public static function run(string $scenario): void
  {
    if (PHP_SAPI !== 'cli-server') {
      fwrite(STDERR, "Use PHP's local server: php -S 127.0.0.1:8089 tests/Browser/<fixture>.php\n");
      exit(1);
    }

    self::forRequest($scenario, Request::createFromGlobals())->send();
  }

  public static function forRequest(string $scenario, Request $request): Response
  {
    // PHP's built-in router can set SCRIPT_NAME to an existing requested file.
    // getPathInfo() then becomes "/"; route by the actual URI instead.
    $path = parse_url($request->getRequestUri(), PHP_URL_PATH) ?: '/';
    $response = in_array($request->getHost(), ['localhost', '127.0.0.1'], true)
      ? self::response($scenario, $request->getMethod(), $path)
      : new Response('Local fixtures only.', 403);
    $response->headers->set('Cache-Control', 'no-store');
    $response->headers->set('X-Content-Type-Options', 'nosniff');

    return $response->prepare($request);
  }

  public static function response(string $scenario, string $method, string $path): Response
  {
    if (! isset(self::SCENARIOS[$scenario])) {
      return new Response('Unknown fixture.', 404);
    }
    if (! in_array($method, ['GET', 'HEAD'], true)) {
      return new Response('Read-only fixture.', 405, ['Allow' => 'GET, HEAD']);
    }
    $consentScreen = $scenario === 'consent-admin' && in_array($path, ['/general', '/general-edit', '/texts', '/texts-edit'], true) ? ltrim($path, '/') : null;
    if ($scenario === 'seo-audit' && ($path === '/sources' || preg_match('~^/webadmin/sites/[0-9]+/seo/issues/[a-z_]+$~D', $path))) {
      $consentScreen = 'sources';
    }
    if ($path === '/' || $consentScreen !== null || ($scenario === 'seo-audit' && preg_match('~^/webadmin/sites/[0-9]+/seo$~D', $path))) {
      try {
        return new Response(self::document($scenario, $consentScreen), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
      } catch (RuntimeException) {
        return new Response('Fixture generation failed. Run its PHP test for details.', 500);
      }
    }

    if ($scenario === 'consent' && $path === '/synthetic-embed') {
      return new Response('<!doctype html><title>Synthetic embed</title><p>Local synthetic content</p>', 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }
    if ($scenario === 'consent' && $path === '/synthetic-script.js') {
      return new Response('window.syntheticConsentScriptLoads = (window.syntheticConsentScriptLoads || 0) + 1;', 200, ['Content-Type' => 'application/javascript']);
    }
    $root = dirname(__DIR__, 2);
    if (in_array($scenario, ['accordion', 'system-picker', 'block-picker'], true) && preg_match('~^/cms/block-previews/scenes/[a-z0-9-]+\.webp$~', $path) && is_file($root.'/public'.$path)) {
      return new BinaryFileResponse($root.'/public'.$path, 200, ['Content-Type' => 'image/webp']);
    }
    $version = WebBlocks::UI_VERSION;
    $assets = [
      "/cms/webblocks-ui/{$version}/webblocks-ui.css",
      "/cms/webblocks-ui/{$version}/webblocks-icons.css",
      "/cms/webblocks-ui/{$version}/webblocks-ui.js",
      '/cms/css/admin.css',
      '/cms/css/direction.css',
      '/cms/css/feedback.css',
      '/cms/css/public.css',
    ];
    if ($scenario === 'slot-colors') {
      foreach (['public-search-modal', 'sidebar-navigation', 'grouped-image-viewer'] as $script) {
        $assets[] = '/cms/js/public/'.$script.'.js';
      }
    }
    if ($scenario === 'accessibility') {
      $assets[] = '/cms/js/admin/gallery-items.js';
      $assets[] = '/cms/js/public/contact-form.js';
      $assets[] = '/cms/js/public/public-search-modal.js';
    }
    $script = match ($scenario) {
      'job-progress', 'jobs', 'seo-audit' => '/cms/js/admin/jobs.js',
      'sidebar', 'sidebar-recovery', 'accordion', 'filter-fields', 'consent-admin', 'system-picker', 'block-picker' => '/cms/js/admin/core.js',
      'consent' => '/cms/js/privacy-consent-sync.js',
      'dirty-overlay' => '/cms/js/admin/core.js',
      'asset-picker', 'brand-media' => '/cms/js/admin/asset-picker.js',
      'rich-text' => '/cms/js/admin/rich-text-editor.js',
      'editor-save' => '/cms/js/admin/editor-recovery.js',
      'editor-preview' => '/cms/js/admin/editor-preview.js',
      'appearance', 'slot-colors', 'appearance-site-user' => '/cms/js/admin/appearance.js',
      'two-factor-policy' => '/cms/js/admin/two-factor-policy.js',
      default => null,
    };
    if ($script !== null) {
      $assets[] = $script;
    }
    if ($scenario === 'brand-media') {
    $assets[] = '/cms/js/admin/core.js';
    }
    if ($scenario === 'consent-admin') {
      $assets[] = '/cms/js/admin/consent.js';
    }
    if ($scenario === 'block-picker') {
      $assets[] = '/cms/js/admin/page-builder-modals.js';
    }
    if (in_array($scenario, ['jobs', 'seo-audit'], true)) {
      $assets[] = '/cms/js/admin/core.js';
    }
    if ($scenario === 'job-progress') {
      $assets[] = '/cms/js/admin/block-list-actions.js';
    }
    if ($scenario === 'editor-save') {
      $assets[] = '/cms/js/admin/rich-text-editor.js';
    }
    if ($scenario === 'editor-preview') {
      $assets[] = '/cms/js/admin/editor-preview-frame.js';
    }
    $file = match (true) {
      $path === '/fixture-site.css' && $scenario === 'slot-colors' => $root.'/tests/Browser/slot-colors-site.css',
      $path === '/fixture.js' && in_array($scenario, ['sidebar', 'sidebar-recovery'], true) => $root.'/tests/Browser/sidebar-state-fixture.js',
      $path === '/fixture.js' && $scenario === 'feedback-controls' => $root.'/tests/Browser/feedback-controls-fixture.js',
      $path === '/fixture.js' && $scenario === 'accessibility' => $root.'/tests/Browser/accessibility-fixture.js',
      $path === '/fixture.js' && $scenario === 'filter-fields' => $root.'/tests/Browser/filter-fields-fixture.js',
      $path === '/fixture.js' && $scenario === 'slot-colors' => $root.'/tests/Browser/slot-colors-fixture.js',
      $path === '/fixture.js' && $scenario === 'appearance' => $root.'/tests/Browser/appearance-fixture.js',
      $path === '/fixture.js' && $scenario === 'block-picker' => $root.'/tests/Browser/block-picker-fixture.js',
      $path === '/fixture.js' && $scenario === 'brand-media' => $root.'/tests/Browser/brand-media-fixture.js',
      $path === '/fixture.js' && $scenario === 'job-progress' => $root.'/tests/Browser/job-progress-fixture.js',
      $path === '/fixture.js' && $scenario === 'two-factor-policy' => $root.'/tests/Browser/two-factor-policy-fixture.js',
      $path === '/fixture.js' && $scenario === 'adjacent-feedback' => $root.'/tests/Browser/adjacent-feedback-fixture.js',
      $path === '/progress.js' && $scenario === 'update-progress' => $root.'/src/Support/Updates/Client/Resources/js/update-progress.js',
      $path === '/fixture.js' && $scenario === 'consent-admin' => $root.'/tests/Browser/consent-admin-fixture.js',
      $path === '/fixture.js' && $scenario === 'consent' => $root.'/tests/Browser/consent-fixture.js',
      $path === '/fixture.js' && $scenario === 'update-progress' => $root.'/tests/Browser/update-progress-fixture.js',
      $path === '/fixture.js' && $scenario === 'update-attention' => $root.'/tests/Browser/update-attention-fixture.js',
      in_array($path, $assets, true) => $root.'/public'.$path,
      $path === '/fixture.js' && $scenario === 'editor-save' => $root.'/tests/Browser/editor-save-fixture.js',
      $path === '/fixture.js' && $scenario === 'editor-preview' => $root.'/tests/Browser/editor-preview-fixture.js',
      $path === '/fixture.js' && $scenario === 'dirty-overlay' => $root.'/tests/Browser/dirty-overlay-fixture.js',
      in_array($path, ['/fixture.css', '/fixture.js'], true) => $root.'/tests/Browser'.$path,
      default => null,
    };
    if ($file !== null && is_file($file)) {
      return new BinaryFileResponse($file, 200, [
        'Content-Type' => str_ends_with($file, '.css') ? 'text/css; charset=UTF-8' : 'application/javascript; charset=UTF-8',
      ]);
    }
    if ($scenario === 'brand-media' && str_starts_with($path, '/storage/')) {
      return new Response('<svg xmlns="http://www.w3.org/2000/svg" width="400" height="200"><rect width="400" height="200" fill="steelblue"/></svg>', 200, ['Content-Type' => 'image/svg+xml']);
    }
    if ($scenario === 'asset-picker' && preg_match('~^/storage/media/image-([1-9][0-9]{0,2})\.jpg$~', $path, $match) && (int) $match[1] <= 250) {
      return new Response('<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100"><rect width="100" height="100" fill="lightblue"/></svg>', 200, ['Content-Type' => 'image/svg+xml']);
    }

    return new Response('Not found.', 404);
  }

  private static function document(string $scenario, ?string $consentScreen = null): string
  {
    [$test, $environmentKey, $filter] = self::SCENARIOS[$scenario];
    $fixture = tempnam(sys_get_temp_dir(), 'wb-browser-');
    if ($fixture === false) {
      throw new RuntimeException('Cannot create fixture file.');
    }
    try {
      $environment = [$environmentKey => $fixture];
      if ($scenario === 'sidebar-recovery') {
        $environment['WEBBLOCKS_SIDEBAR_RECOVERY'] = '1';
      }
      if ($consentScreen !== null) {
        $environment[$scenario === 'seo-audit' ? 'WEBBLOCKS_SEO_FIXTURE_SCREEN' : 'WEBBLOCKS_CONSENT_ADMIN_SCREEN'] = $consentScreen;
      }
      $process = new Process([PHP_BINARY, 'vendor/bin/phpunit', 'tests/Feature/'.$test.'.php', '--filter', $filter], dirname(__DIR__, 2), $environment);
      $process->setTimeout(120)->mustRun();
      $html = file_get_contents($fixture);
      if ($html === false || $html === '') {
        throw new RuntimeException('The PHP test did not export a fixture.');
      }
    } finally {
      unlink($fixture);
    }

    if (in_array($scenario, ['sidebar', 'sidebar-recovery', 'consent-admin', 'block-picker'], true)) {
      $html = preg_replace('~<head>.*?</head>|<script\b[^>]*>.*?</script>~s', '', $html);
    }
    if (in_array($scenario, ['parent', 'dirty-overlay'], true)) {
      $html = '<!doctype html><html lang="en" data-wb-theme="light"><body><button type="button" class="wb-btn wb-btn-primary" data-wb-toggle="modal" data-wb-target="#slot-block-editor-modal">Open block</button>'.$html.'</body></html>';
    }
    if (in_array($scenario, ['appearance', 'slot-colors', 'appearance-site-user'], true)) {
      $html = preg_replace('~<head>.*?</head>|<script\b[^>]*src="[^"]+"[^>]*>.*?</script>~s', '', $html);
      $html = str_replace('http://localhost/', '/', $html);
    }
    $version = WebBlocks::UI_VERSION;
    $head = '<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>CMS browser fixture</title>';
    foreach (["/cms/webblocks-ui/{$version}/webblocks-ui.css", "/cms/webblocks-ui/{$version}/webblocks-icons.css", '/cms/css/admin.css', '/cms/css/direction.css', '/cms/css/feedback.css', '/fixture.css'] as $css) {
      $head .= '<link rel="stylesheet" href="'.$css.'">';
    }
    $head .= '<script src="/cms/webblocks-ui/'.$version.'/webblocks-ui.js" defer></script>';
    if (! in_array($scenario, ['accessibility', 'appearance', 'appearance-site-user', 'slot-colors', 'parent', 'job-progress', 'update-progress', 'update-attention', 'retention', 'scheduler', 'health', 'consent', 'asset-picker', 'brand-media', 'adjacent-feedback'], true)) {
      $script = match ($scenario) {
        'sidebar', 'sidebar-recovery', 'accordion', 'filter-fields', 'consent-admin', 'system-picker', 'block-picker', 'jobs', 'seo-audit' => 'core',
        'dirty-overlay' => 'core',
        'asset-picker' => 'asset-picker',
        'editor-save' => 'editor-recovery',
        'editor-preview' => 'editor-preview',
        'two-factor-policy' => 'two-factor-policy',
        default => 'rich-text-editor',
      };
      $head .= '<script src="/cms/js/admin/'.$script.'.js" defer></script>';
    }
    if ($scenario === 'consent-admin') {
      $head .= '<script src="/cms/js/admin/consent.js" defer></script>';
    }
    if ($scenario === 'block-picker') {
      $head .= '<script src="/cms/js/admin/page-builder-modals.js" defer></script>';
    }
    if ($scenario === 'accessibility') {
      $head .= '<link rel="stylesheet" href="/cms/css/public.css"><script src="/cms/js/admin/gallery-items.js" defer></script><script src="/cms/js/public/contact-form.js" defer></script><script src="/cms/js/public/public-search-modal.js" defer></script>';
    }
    if ($scenario === 'consent') {
      $head .= '<link rel="stylesheet" href="/cms/css/public.css">';
    }
    if ($scenario === 'editor-save') {
      $head .= '<script src="/cms/js/admin/rich-text-editor.js" defer></script>';
    }
    if ($scenario === 'brand-media') {
    $head .= '<script src="/cms/js/admin/core.js" defer></script>';
    }
    if (! in_array($scenario, ['accordion', 'jobs', 'seo-audit'], true)) {
      $head .= '<script src="/fixture.js" defer></script>';
    }
    $head .= '</head>';
    if (in_array($scenario, ['jobs', 'seo-audit'], true)) {
      $html = preg_replace('~<head>.*?</head>|<script[^>]+src="[^"]+"[^>]*></script>~s', '', $html);
      $html = str_replace('http://localhost/', '/', $html);
      $head = str_replace('</head>', '<script src="/cms/js/admin/jobs.js" defer></script></head>', $head);
    }
    if (in_array($scenario, ['appearance', 'slot-colors', 'appearance-site-user'], true)) {
      $head = str_replace('</head>', '<script src="/cms/js/admin/appearance.js" defer></script></head>', $head);
    }
    if ($scenario === 'job-progress') {
      $head = str_replace('</head>', '<script src="/cms/js/admin/jobs.js" defer></script><script src="/cms/js/admin/block-list-actions.js" defer></script></head>', $head);
      // Fixture responses stay inside the test page; production scripts render the real dialog.
      $html = preg_replace('~<head>.*?</head>|<script[^>]+src="[^"]+"[^>]*></script>~s', '', $html);
      $html = str_replace('http://localhost/', '/', $html);
    }
    if ($scenario === 'update-progress') {
      $head = str_replace('</head>', '<script src="/progress.js" defer></script></head>', $head);
    }
    $html = str_replace('<body', $head.'<body data-fixture-scenario="'.$scenario.'"', $html);
    $html = in_array($scenario, ['asset-picker', 'brand-media'], true)
      ? str_replace('http://localhost/', '/', $html)
      : str_replace('http://localhost/storage/', '/storage/', $html);

    return str_replace('</body>', '<output id="test-status" aria-live="off"></output></body>', $html);
  }
}

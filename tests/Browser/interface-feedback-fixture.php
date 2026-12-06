<?php

// Local synthetic controls only. Never starts a browser or writes CMS data.
require_once dirname(__DIR__, 2).'/vendor/autoload.php';

use WebBlocks\Cms\Support\WebBlocks;

if (PHP_SAPI !== 'cli-server' || ! in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
  http_response_code(403);
  exit;
}
header('Cache-Control: no-store');
$root = dirname(__DIR__, 2);
$version = WebBlocks::UI_VERSION;
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$assets = [
  '/cms/css/admin.css' => $root.'/public/cms/css/admin.css',
  '/cms/css/feedback.css' => $root.'/public/cms/css/feedback.css',
  '/fixture.js' => $root.'/tests/Browser/interface-feedback-fixture.js',
  '/cms/js/component-tooltips.js' => $root.'/public/cms/js/component-tooltips.js',
];
foreach (['webblocks-ui.js', 'webblocks-ui.css', 'webblocks-icons.css'] as $file) {
  $assets['/cms/webblocks-ui/'.$version.'/'.$file] = $root.'/public/cms/webblocks-ui/'.$version.'/'.$file;
}
if (isset($assets[$path])) {
  header('Content-Type: '.(str_ends_with($path, '.css') ? 'text/css' : 'application/javascript'));
  readfile($assets[$path]);
  exit;
}
if ($path !== '/' || ! in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
  http_response_code(404);
  exit;
}
?>
<!doctype html>
<html lang="en" data-mode="light"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>CMS interface feedback acceptance</title>
<link rel="stylesheet" href="/cms/webblocks-ui/<?= $version ?>/webblocks-ui.css">
<link rel="stylesheet" href="/cms/webblocks-ui/<?= $version ?>/webblocks-icons.css">
<link rel="stylesheet" href="/cms/css/admin.css">
<link rel="stylesheet" href="/cms/css/feedback.css">
<script src="/cms/webblocks-ui/<?= $version ?>/webblocks-ui.js" defer></script>
<script src="/cms/js/component-tooltips.js" defer></script>
<script src="/fixture.js" defer></script></head>
<body class="wb-cms-guest-page"><main class="wb-container wb-py-6 wb-stack wb-stack-4">
<h1>CMS interface feedback acceptance</h1>
<button type="button" class="wb-btn wb-btn-primary" id="run-tests">Run tests</button>
<output id="test-status" role="status">Ready</output>
<label for="display-mode">Display mode</label><select class="wb-select" id="display-mode"><option value="light">Light</option><option value="dark">Dark</option><option value="auto">System</option></select>
<details><summary>Test details</summary><pre id="test-details"></pre></details>
<label for="password">Synthetic password</label>
<div class="wb-input-group"><input class="wb-input" id="password" type="password" value="Synthetic-only-42">
<button type="button" class="wb-btn wb-btn-icon wb-input-addon-btn" id="toggle" data-wb-password-toggle data-wb-target="#password" data-wb-tooltip="Parolayı göster" aria-label="Parolayı göster" data-wb-password-label-show="Parolayı göster" data-wb-password-label-hide="Parolayı gizle"><i class="wb-icon wb-icon-eye" aria-hidden="true"></i></button></div>
<button type="button" class="wb-btn" id="other" data-wb-tooltip="Unrelated help">Other control</button>
<div id="dynamic"></div>
<section class="wb-auth-card wb-p-4" aria-label="Synthetic messages">
<div class="wb-stack wb-stack-3" id="messages">
<div class="wb-alert wb-alert-success" role="status"><div class="wb-alert-title">Success</div><div>We have emailed your password reset link.</div></div>
<div class="wb-alert wb-alert-danger" role="alert"><div class="wb-alert-title">Error</div><div>The code could not be verified. Please try again.</div></div>
<div class="wb-alert wb-alert-warning" role="status"><div class="wb-alert-title">Warning</div><div>Keep this tab open until the operation finishes.</div></div>
<div class="wb-alert wb-alert-info" role="status"><div class="wb-alert-title">Information</div><div>This synthetic message remains visible until navigation or another action.</div></div>
</div></section>
<section class="wb-card wb-p-4" aria-label="Other screen messages" id="other-messages">
<p class="wb-field-error" data-contrast>Field validation failed.</p>
<p class="wb-form-error" data-contrast>Form validation failed.</p>
<div class="wb-form-error-summary" data-contrast>Review the form errors.</div>
<p class="wb-text-danger" data-contrast>Saved revision cannot be restored.</p>
<p class="wb-text-success" data-contrast>Navigation order saved.</p>
<p class="wb-text-warning" data-contrast>The preview needs a refresh.</p>
<div class="wb-editor-preview-panel" data-preview-state="pending"><span data-preview-status data-contrast>Preview pending.</span></div>
<div class="wb-editor-preview-panel" data-preview-state="failed"><span data-preview-status data-contrast>Preview failed.</span></div>
<div class="wb-alert wb-cms-action-result" data-contrast>Token copied.</div>
<div class="wb-alert wb-cms-action-result" id="empty-result" role="status"></div>
</section>
<button type="button" class="wb-btn wb-btn-secondary" data-wb-toggle="modal" data-wb-target="#copy-modal">Open synthetic file details</button>
<div id="wb-overlay-root" class="wb-overlay-root">
<div id="copy-modal" class="wb-modal" role="dialog" aria-modal="true" aria-labelledby="copy-modal-title"><div class="wb-modal-dialog">
<div class="wb-modal-header"><h2 id="copy-modal-title" class="wb-modal-title">Synthetic file details</h2><button type="button" class="wb-modal-close" data-wb-dismiss="modal" aria-label="Close file details">×</button></div>
<div class="wb-modal-body"><code id="copy-value">https://example.test/synthetic.png</code>
<button id="copy-button" type="button" class="wb-btn" data-wb-copy data-wb-target="#copy-value" data-wb-copy-status="#copy-result" data-wb-copy-success="Synthetic URL copied." data-wb-copy-error="Synthetic copy failed.">Copy synthetic URL</button>
<div id="copy-result" class="wb-alert wb-cms-action-result" role="status" aria-live="polite" aria-atomic="true"></div></div></div></div></div>
</main></body></html>

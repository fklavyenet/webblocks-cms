<?php

// Synthetic local fixture. Transport is stubbed in its script; no CMS writes.
require_once dirname(__DIR__, 2).'/vendor/autoload.php';

use WebBlocks\Cms\Support\WebBlocks;

if (PHP_SAPI !== 'cli-server' || ! in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
  http_response_code(403);
  exit;
}
header('Cache-Control: no-store');
$requestPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($requestPath === '/native-target' && $_SERVER['REQUEST_METHOD'] === 'POST') {
  header('Content-Type: text/html; charset=UTF-8');
  echo '<!doctype html><title>Synthetic native receipt</title><h1>Received native payload</h1><pre>'.htmlspecialchars(json_encode([
    'title' => $_POST['title'] ?? null,
    'intent' => $_POST['intent'] ?? null,
    'method' => $_POST['_method'] ?? null,
    'disabled_field_present' => array_key_exists('excluded', $_POST),
    'file' => basename($_FILES['artifact']['name'] ?? ''),
  ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)).'</pre>';
  exit;
}
if (! in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
  http_response_code(405);
  exit;
}
$root = dirname(__DIR__, 2);
$version = WebBlocks::UI_VERSION;
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$assets = [
  '/cms/js/admin/media-upload.js' => $root.'/public/cms/js/admin/media-upload.js',
  '/fixture.js' => $root.'/tests/Browser/action-feedback-fixture.js',
  '/cms/js/admin/core.js' => $root.'/public/cms/js/admin/core.js',
  '/cms/js/admin-sortable-list.js' => $root.'/public/cms/js/admin-sortable-list.js',
  '/cms/js/admin/block-list-actions.js' => $root.'/public/cms/js/admin/block-list-actions.js',
  '/cms/js/admin/asset-picker.js' => $root.'/public/cms/js/admin/asset-picker.js',
];
foreach (['webblocks-ui.js', 'webblocks-ui.css', 'webblocks-icons.css'] as $file) {
  $assets['/cms/webblocks-ui/'.$version.'/'.$file] = $root.'/public/cms/webblocks-ui/'.$version.'/'.$file;
}
if (isset($assets[$path])) {
  header('Content-Type: '.(str_ends_with($path, '.css') ? 'text/css' : 'application/javascript'));
  readfile($assets[$path]);
  exit;
}
if ($path !== '/') {
  http_response_code(404);
  exit;
}
$copy = require $root.'/resources/lang/en/modal-submit.php';
header('Content-Type: text/html; charset=UTF-8');
?>
<!doctype html>
<html lang="en" data-mode="light"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>CMS Action Feedback acceptance</title>
<link rel="stylesheet" href="/cms/webblocks-ui/<?= $version ?>/webblocks-ui.css">
<link rel="stylesheet" href="/cms/webblocks-ui/<?= $version ?>/webblocks-icons.css">
<meta name="csrf-token" content="synthetic-fixture-token">
<script src="/cms/webblocks-ui/<?= $version ?>/webblocks-ui.js" defer></script>
<script src="/cms/js/admin/core.js" defer></script><script src="/cms/js/admin/asset-picker.js" defer data-wb-i18n-choose-file-before-upload="Choose a file"></script>
<script src="/cms/js/admin-sortable-list.js" defer></script><script src="/cms/js/admin/block-list-actions.js" defer></script>
<script src="/cms/js/admin/media-upload.js" defer></script>
<script src="/fixture.js?scenario=action-feedback" defer></script></head>
<body data-wb-action-progress="false" data-wb-action-feedback data-wb-action-label="<?= htmlspecialchars($copy['processing']) ?>">
<main class="wb-container wb-py-6 wb-stack wb-stack-4"><h1>CMS media upload acceptance</h1>
<button class="wb-btn wb-btn-primary" id="run-tests">Run media tests</button><output id="test-status">Ready</output>
<form method="post" action="/synthetic-library" data-wb-media-upload enctype="multipart/form-data">
<input type="file" name="file" aria-label="Library file" required>
<input name="title" value="Keep this title" aria-label="Library title">
<div role="alert" data-wb-upload-size-error tabindex="-1" hidden><?= htmlspecialchars($copy['upload_too_large']) ?></div>
<p role="alert" data-wb-upload-failure data-unknown="<?= htmlspecialchars($copy['unknown']) ?>" data-rejected="<?= htmlspecialchars($copy['upload_rejected']) ?>" tabindex="-1" hidden></p>
<button type="submit" class="wb-btn wb-btn--solid wb-btn--primary">Upload to library</button>
</form>
<ul data-admin-sortable-list data-admin-sortable-mode="slot-blocks" data-admin-sortable-reorder-url="/synthetic-reorder" data-wb-action-label="Saving…" data-wb-reorder-saved="Saved order" data-wb-reorder-unknown="Check saved order before retrying">
<li data-admin-sortable-item data-block-id="1">First <button type="button" class="wb-btn wb-btn-icon" aria-label="Move first down" data-wb-slot-block-move="down"><i class="wb-icon wb-icon-arrow-down" aria-hidden="true"></i></button></li>
<li data-admin-sortable-item data-block-id="2">Second</li></ul>
<form id="native-payload" method="POST" action="/native-target?scenario=action-feedback" enctype="multipart/form-data" data-wb-action-label="Saving native payload…">
<label for="native-title">Native title</label><input id="native-title" class="wb-input" name="title" value="Synthetic native title" required>
<input type="hidden" name="_method" value="PATCH"><input name="excluded" value="excluded" disabled>
<input type="file" name="artifact" aria-label="Synthetic native attachment">
</form><button type="submit" class="wb-btn wb-btn-primary" name="intent" value="external-save" form="native-payload">Save native payload</button>
<div class="wb-cluster wb-gap-1" id="status-switch-fixture"><form method="POST" action="/synthetic-status" data-wb-block-status-form data-wb-action-label="Saving…" data-published-label="Published" data-draft-label="Draft" data-published-message="Published saved" data-draft-message="Draft saved" data-error-message="Status not saved"><input type="checkbox" data-wb-block-status-toggle aria-label="Publish synthetic block"><span data-wb-block-status-label>Draft</span><p data-wb-block-status-message hidden></p></form><span data-wb-block-pending></span></div>
<output id="back-state">Ready for native navigation</output></main>
<div id="wb-overlay-root" class="wb-overlay-root">
<dialog class="wb-modal" id="upload-modal" aria-labelledby="upload-title" data-wb-picker-panel data-wb-upload-label="<?= htmlspecialchars($copy['uploading']) ?>">
<div class="wb-modal-dialog"><div class="wb-modal-header"><h2 id="upload-title" class="wb-modal-title">Synthetic media upload</h2>
<button class="wb-modal-close" data-wb-dismiss="modal" aria-label="Close" type="button"><i class="wb-icon wb-icon-x" aria-hidden="true"></i></button></div>
<div class="wb-modal-body wb-stack wb-stack-3"><label for="file">File</label><input type="file" id="file" class="wb-file" data-wb-picker-upload-input>
<label for="title">Title</label><input id="title" value="Synthetic file" class="wb-input" data-wb-picker-upload-title>
<p data-wb-picker-upload-status role="status">Select a file</p>
<p class="wb-alert wb-alert-danger" data-wb-picker-upload-error data-too-large="<?= htmlspecialchars($copy['upload_too_large']) ?>" data-rejected="<?= htmlspecialchars($copy['upload_rejected']) ?>" data-unknown="<?= htmlspecialchars($copy['unknown']) ?>" role="alert" hidden></p>
<button class="wb-btn wb-btn-secondary" type="button" data-wb-picker-upload-submit="/synthetic-upload">Upload</button></div>
<div class="wb-modal-footer"><button class="wb-btn wb-btn-secondary" type="button" data-wb-action-dismiss data-wb-picker-apply>Apply</button></div></div>
</dialog></div></body></html>

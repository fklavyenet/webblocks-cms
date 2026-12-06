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
<script src="/cms/webblocks-ui/<?= $version ?>/webblocks-ui.js" defer></script>
<script src="/cms/js/component-tooltips.js" defer></script>
<script src="/fixture.js" defer></script></head>
<body><main class="wb-container wb-py-6 wb-stack wb-stack-4">
<h1>CMS interface feedback acceptance</h1>
<button type="button" class="wb-btn wb-btn-primary" id="run-tests">Run tests</button>
<pre id="test-status" role="status">Ready</pre>
<label for="password">Synthetic password</label>
<div class="wb-input-group"><input class="wb-input" id="password" type="password" value="Synthetic-only-42">
<button type="button" class="wb-btn wb-btn-icon wb-input-addon-btn" id="toggle" data-wb-password-toggle data-wb-target="#password" data-wb-tooltip="Parolayı göster" aria-label="Parolayı göster" data-wb-password-label-show="Parolayı göster" data-wb-password-label-hide="Parolayı gizle"><i class="wb-icon wb-icon-eye" aria-hidden="true"></i></button></div>
<button type="button" class="wb-btn" id="other" data-wb-tooltip="Unrelated help">Other control</button>
<div id="dynamic"></div>
</main></body></html>

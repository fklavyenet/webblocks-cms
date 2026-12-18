<?php

require dirname(__DIR__, 2).'/vendor/autoload.php';

use Symfony\Component\Process\Process;
use WebBlocks\Cms\Tests\Support\BrowserFixtureServer;

// The public fixture exercises the native UI disclosure runtime in Chrome.
if (in_array(parse_url('http://'.($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST), ['127.0.0.1', 'localhost'], true) && $_SERVER['REQUEST_METHOD'] === 'GET' && in_array(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), ['/public', '/public-preview'], true)) {
  $output = tempnam(sys_get_temp_dir(), 'cms-mobile-nav-');
  try {
    (new Process([PHP_BINARY, 'vendor/bin/phpunit', 'tests/Feature/SlotColorsTest.php', '--filter', 'mobile_slot_surfaces'], dirname(__DIR__, 2), ['WEBBLOCKS_MOBILE_NAV_FIXTURE' => $output]))->setTimeout(60)->mustRun();
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store');
    echo file_get_contents($output.(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/public-preview' ? '.preview' : ''));
  } finally {
    unlink($output);
    if (is_file($output.'.preview')) {
      unlink($output.'.preview');
    }
  }

  return;
}
// Synthetic test databases only. No browser process is started by this router.
if (in_array(parse_url('http://'.($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST), ['127.0.0.1', 'localhost'], true) && $_SERVER['REQUEST_METHOD'] === 'POST' && preg_match('~^/webadmin/sites/\d+/appearance/preview$~', parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
  $output = tempnam(sys_get_temp_dir(), 'cms-slot-preview-');
  try {
    $process = new Process([PHP_BINARY, 'vendor/bin/phpunit', 'tests/Feature/SlotColorsTest.php', '--filter', 'slot_preview_browser_response'], dirname(__DIR__, 2), [
      'WEBBLOCKS_SLOT_PREVIEW_OUTPUT' => $output,
      'WEBBLOCKS_SLOT_PREVIEW_INPUT' => json_encode($_POST, JSON_THROW_ON_ERROR),
    ]);
    $process->setTimeout(60)->mustRun();
    $result = json_decode(file_get_contents($output), true, flags: JSON_THROW_ON_ERROR);
    http_response_code($result['status']);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo str_replace('http://localhost/', '/', json_encode($result['data'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
  } finally {
    unlink($output);
  }

  return;
}
BrowserFixtureServer::run('slot-colors');

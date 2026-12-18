<?php

use Symfony\Component\Process\Process;
use WebBlocks\Cms\Tests\Support\BrowserFixtureServer;

require dirname(__DIR__, 2).'/vendor/autoload.php';

if (in_array(parse_url('http://'.($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST), ['127.0.0.1', 'localhost'], true) && $_SERVER['REQUEST_METHOD'] === 'POST' && preg_match('~^/webadmin/sites/\d+/appearance/preview$~', parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
  $output = tempnam(sys_get_temp_dir(), 'cms-site-user-preview-');
  try {
    (new Process([PHP_BINARY, 'vendor/bin/phpunit', 'tests/Feature/AppearanceAccessTest.php', '--filter', 'site_user_browser_preview_response'], dirname(__DIR__, 2), [
      'WEBBLOCKS_SITE_USER_PREVIEW_OUTPUT' => $output,
      'WEBBLOCKS_SITE_USER_PREVIEW_INPUT' => json_encode($_POST, JSON_THROW_ON_ERROR),
    ]))->setTimeout(60)->mustRun();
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

BrowserFixtureServer::run('appearance-site-user');

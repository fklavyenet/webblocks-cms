<?php

require dirname(__DIR__, 2).'/vendor/autoload.php';

use Symfony\Component\Process\Process;

// Local synthetic fixtures only. This router never launches a browser.
$host = parse_url('http://'.($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST);
if (! in_array($host, ['127.0.0.1', 'localhost'], true)) {
  http_response_code(403);

  return;
}
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/storage/synthetic/logo.svg') {
  header('Content-Type: image/svg+xml');
  echo '<svg xmlns="http://www.w3.org/2000/svg" width="465" height="217" viewBox="0 0 465 217"><rect width="465" height="217" rx="24" fill="#263b32"/><path d="M50 150V67l90 83V67" fill="none" stroke="#a6c9af" stroke-width="18"/><text x="175" y="125" font-family="sans-serif" font-size="38" fill="#a6c9af">Northstar</text></svg>';

  return;
}
$public = realpath(dirname(__DIR__, 2).'/public');
$asset = realpath($public.$path);
if (str_starts_with($path, '/cms/') && $asset && str_starts_with($asset, $public.'/cms/') && is_file($asset) && in_array(pathinfo($asset, PATHINFO_EXTENSION), ['css', 'js', 'woff', 'woff2', 'svg', 'png'], true)) {
  header('Content-Type: '.match (pathinfo($asset, PATHINFO_EXTENSION)) {
  'css' => 'text/css', 'js' => 'application/javascript', 'svg' => 'image/svg+xml', 'png' => 'image/png', default => 'font/woff2'
  });
  readfile($asset);

  return;
}
$preview = $_SERVER['REQUEST_METHOD'] === 'POST' && preg_match('~^/webadmin/sites/\d+/appearance/block-types/\d+/preview$~', $path);
if (! $preview && ! in_array($path, ['/public', '/editor', '/appearance'], true)) {
  http_response_code(404);

  return;
}
$position = $_GET['position'] ?? 'left';
$source = $_GET['source'] ?? 'block';
$structure = $_GET['structure'] ?? 'direct';
if (! in_array($position, ['existing', 'left', 'center', 'right'], true) || ! in_array($source, ['block', 'appearance'], true) || ! in_array($structure, ['direct', 'nested'], true)) {
  http_response_code(422);

  return;
}
$output = tempnam(sys_get_temp_dir(), 'cms-logo-fixture-');
try {
  (new Process([PHP_BINARY, 'vendor/bin/phpunit', 'tests/Feature/NavbarLogoTest.php', '--filter', 'browser_fixture_exports'], dirname(__DIR__, 2), [
    'WEBBLOCKS_LOGO_BROWSER_FIXTURE' => $output, 'WEBBLOCKS_LOGO_POSITION' => $position,
    'WEBBLOCKS_LOGO_SOURCE' => $source, 'WEBBLOCKS_LOGO_STRUCTURE' => $structure, 'WEBBLOCKS_LOGO_SCREEN' => $preview ? 'preview' : ltrim($path, '/'),
    'WEBBLOCKS_LOGO_PREVIEW_INPUT' => $preview ? json_encode($_POST, JSON_THROW_ON_ERROR) : '',
  ]))->setTimeout(90)->mustRun();
  if ($preview) {
    $result = json_decode(file_get_contents($output), true, flags: JSON_THROW_ON_ERROR);
    http_response_code($result['status']);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo str_replace('http://localhost/', '/', json_encode($result['data'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

    return;
  }
  header('Content-Type: text/html; charset=UTF-8');
  header('Cache-Control: no-store');
  readfile($output);
} finally {
  unlink($output);
}

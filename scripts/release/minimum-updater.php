<?php

declare(strict_types=1);

return static function (string $version, ?string $requested = null): string {
  // The bridge itself must remain reachable by archive-based updaters.
  $floor = version_compare($version, '1.112.3', '>') ? '1.112.3' : '1.112.1';
  if (version_compare($version, '1.153.5', '>')) {
    $floor = '1.153.5';
  } elseif ($version === '1.153.5') {
    // This replacement preparation bridge is reachable without a framework upgrade.
    $floor = '1.112.3';
  } elseif (version_compare($version, '1.153.3', '>')) {
    $floor = '1.153.3';
  }
  if ($version === '1.169.8') {
    $floor = '1.169.4';
    if ($requested !== null && $requested !== '' && $requested !== $floor) {
      throw new RuntimeException('The source preparation release must remain reachable by the immutable 1.169.4/1.169.5 engines.');
    }
  } elseif (version_compare($version, '1.169.9', '>=')) {
    $floor = '1.169.6';
  }
  $minimum = $requested ?: $floor;
  if (preg_match('/^\d+\.\d+\.\d+$/D', $minimum) !== 1
    || version_compare($minimum, $floor, '<') || version_compare($minimum, $version, '>')) {
    throw new RuntimeException('Minimum updater version must preserve the applicable bridge floor and not exceed the release.');
  }

  return $minimum;
};

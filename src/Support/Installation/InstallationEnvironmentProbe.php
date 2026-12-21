<?php

namespace WebBlocks\Cms\Support\Installation;

class InstallationEnvironmentProbe
{
  /** Local-only signals. Never return raw host identifiers or paths. */
  public function signals(): array
  {
    $machine = PHP_OS_FAMILY === 'Linux' ? @file_get_contents('/etc/machine-id', false, null, 0, 256) : false;
    $machine = is_string($machine) ? trim($machine) : '';
    $root = realpath((string) config('webblocks-updates.identity.persistent_root', storage_path()));
    $hostname = gethostname();

    return [
      'sensor_version' => 1,
      'machine_digest' => preg_match('/\A[a-f0-9]{32}\z/', $machine) && $machine !== str_repeat('0', 32) ? $this->digest('machine', $machine) : null,
      'root_digest' => $root !== false ? $this->digest('root', str_replace('\\', '/', $root)) : null,
      'hostname_digest' => is_string($hostname) && $hostname !== '' ? $this->digest('hostname', $hostname) : null,
    ];
  }

  private function digest(string $kind, string $value): string
  {
    return hash_hmac('sha256', $kind.'|'.$value, 'webblocks-cms-local-environment-v1');
  }
}

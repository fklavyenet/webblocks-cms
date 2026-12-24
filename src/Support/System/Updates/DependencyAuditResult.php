<?php

namespace WebBlocks\Cms\Support\System\Updates;

/** Parsed public findings only; raw Composer output is never a durable receipt. */
final class DependencyAuditResult
{
  public function __construct(
    public readonly array $findings,
    public readonly array $abandoned,
    public readonly string $checkedAt,
    public readonly string $composerVersion,
  ) {}

  public static function parse(string $json, string $stderr, int $exitCode, array $packages, string $version): self
  {
    if (preg_match('/policies are disabled|skipping audit|no (installed|locked) packages/i', $stderr)) {
      throw self::unverified('audit_disabled');
    }
    if (preg_match('/curl error|could not resolve|timed out|unreachable|loaded from the local cache|may be out of date|network.*disabled/i', $stderr)) {
      throw self::unverified('audit_unreachable');
    }
    if (! in_array($exitCode, [0, 1], true) || strlen($json) > 4 * 1024 * 1024) {
      throw self::unverified('audit_incomplete');
    }
    try {
      $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
    } catch (\Throwable) {
      throw self::unverified('audit_incomplete');
    }
    foreach (['advisories', 'abandoned', 'filter', 'cooldown'] as $key) {
      if (! is_array($data[$key] ?? null)) {
        throw self::unverified('audit_incomplete');
      }
    }
    foreach (['ignored-advisories', 'unreachable-repositories', 'filter', 'cooldown'] as $key) {
      if (! empty($data[$key])) {
        throw self::unverified(match ($key) {
          'ignored-advisories' => 'audit_ignored', 'unreachable-repositories' => 'audit_unreachable', default => 'audit_policy',
        });
      }
    }
    $findings = [];
    foreach ($data['advisories'] as $name => $advisories) {
      if (! isset($packages[$name]) || ! is_array($advisories) || $advisories === []) {
        throw self::unverified();
      }
      foreach ($advisories as $advisory) {
        $id = $advisory['advisoryId'] ?? null;
        if (! is_string($id) || ! preg_match('/\A[A-Za-z0-9._:-]{1,190}\z/', $id)
          || ($advisory['packageName'] ?? $name) !== $name
          || ! is_string($advisory['affectedVersions'] ?? null) || mb_strlen($advisory['affectedVersions']) > 2000) {
          throw self::unverified();
        }
        $findings[$name.'|'.$id] = [
          'package' => $name, 'version' => $packages[$name]['version'],
          'scope' => $packages[$name]['scope'], 'advisory_id' => $id,
          'severity' => in_array($advisory['severity'] ?? null, ['critical', 'high', 'medium', 'low'], true) ? $advisory['severity'] : 'unknown',
          'affected_versions' => $advisory['affectedVersions'],
        ];
      }
    }
    foreach ($data['abandoned'] as $name => $replacement) {
      if (! isset($packages[$name]) || (! is_string($replacement) && $replacement !== null && $replacement !== true)) {
        throw self::unverified();
      }
    }
    // Code 1 without an explained finding is not evidence that checks completed.
    if ($exitCode !== 0 && $findings === [] && $data['abandoned'] === []) {
      throw self::unverified();
    }

    return new self(array_values($findings), array_keys($data['abandoned']), gmdate('c'), $version);
  }

  public function vulnerablePackages(): array
  {
    return array_values(array_unique(array_column($this->findings, 'package')));
  }

  public function assertClean(): void
  {
    if ($this->findings !== []) {
      throw new DependencySecurityException(__('webblocks-cms::dependency_security.unresolved'), implode(', ', $this->vulnerablePackages()));
    }
  }

  public static function unverified(string $reason = 'unverified'): DependencySecurityException
  {
    $failure = new DependencySecurityException(__('webblocks-cms::dependency_security.'.(str_starts_with($reason, 'audit_') ? 'error_codes.'.$reason : $reason)));
    $failure->reasonCode = $reason;

    return $failure;
  }
}

<?php

namespace WebBlocks\Cms\Support\System\Updates;

use Illuminate\Support\Str;

/** Process-to-process protocol. Never saved as audit history or a reusable receipt. */
final readonly class PreparedDependencyVerification
{
  public function __construct(
    public ?int $runId,
    public ?string $operationId,
    public string $manifestHash,
    public string $lockHash,
    public string $toolHash,
    public int $preparedAt,
  ) {}

  public static function capture(string $manifest, string $lock): self
  {
    return new self(app(DependencySecurityContext::class)->runId, app(CmsUpdateAdmissionContext::class)->operationId,
      hash('sha256', $manifest), hash('sha256', $lock), app(DependencySecurityContext::class)->toolHash ?? '', time());
  }

  public function encode(): string
  {
    return json_encode(get_object_vars($this), JSON_THROW_ON_ERROR);
  }

  public static function decode(string $input): self
  {
    if (strlen($input) > 4096) {
      throw DependencyAuditResult::unverified();
    }
    $value = json_decode($input, true, flags: JSON_THROW_ON_ERROR);
    if (! is_array($value) || array_keys($value) !== ['runId', 'operationId', 'manifestHash', 'lockHash', 'toolHash', 'preparedAt']
      || ! is_int($value['runId']) || $value['runId'] < 1
      || ($value['operationId'] !== null && (! is_string($value['operationId']) || ! Str::isUuid($value['operationId'])))
      || ! is_int($value['preparedAt'])) {
      throw DependencyAuditResult::unverified();
    }
    foreach (['manifestHash', 'lockHash', 'toolHash'] as $field) {
      if (! is_string($value[$field]) || ! preg_match('/\A[a-f0-9]{64}\z/', $value[$field])) {
        throw DependencyAuditResult::unverified();
      }
    }

    return new self(...$value);
  }
}

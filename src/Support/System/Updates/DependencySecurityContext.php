<?php

namespace WebBlocks\Cms\Support\System\Updates;

/** Process-owned state; durable receipts are relational and never held here alone. */
final class DependencySecurityContext
{
  public ?int $runId = null;

  public bool $prepared = false;

  public ?int $candidateCheckId = null;

  public ?PreparedDependencyVerification $verification = null;

  public ?string $toolHash = null;
}

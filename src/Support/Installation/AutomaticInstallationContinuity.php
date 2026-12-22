<?php

namespace WebBlocks\Cms\Support\Installation;

/** @deprecated Installation reporting uses the existing UUID without alias tracking. */
final class AutomaticInstallationContinuity
{
  public function claim(): ?array
  {
  return null;
  }

  public function verifiedDigests(array $claim, mixed $receipt): ?array
  {
  return null;
  }

  public function acknowledge(array $digests): void {}
}

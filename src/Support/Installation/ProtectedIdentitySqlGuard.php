<?php

namespace WebBlocks\Cms\Support\Installation;

/** @deprecated Recovery control tables are retired; SQL is not lexically scanned. */
final class ProtectedIdentitySqlGuard
{
  public function __construct(bool $mysql = false) {}

  public function inspect(string $chunk): void {}

  public function finish(): void {}
}

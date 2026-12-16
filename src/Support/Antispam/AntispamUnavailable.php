<?php

namespace WebBlocks\Cms\Support\Antispam;

final class AntispamUnavailable extends \RuntimeException
{
  public function __construct(public readonly string $reason = 'service_unavailable')
  {
    parent::__construct('Antispam request could not be completed.');
  }
}

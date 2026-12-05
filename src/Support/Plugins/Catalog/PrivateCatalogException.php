<?php

namespace WebBlocks\Cms\Support\Plugins\Catalog;

use RuntimeException;

final class PrivateCatalogException extends RuntimeException
{
  public function __construct(public readonly string $reason = 'unavailable')
  {
    parent::__construct('Private catalog request failed.');
  }
}

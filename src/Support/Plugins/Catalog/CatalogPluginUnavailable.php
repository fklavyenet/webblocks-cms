<?php

namespace WebBlocks\Cms\Support\Plugins\Catalog;

use RuntimeException;

final class CatalogPluginUnavailable extends RuntimeException
{
  public function __construct(public readonly int $status)
  {
    parent::__construct('Catalog plugin is unavailable.');
  }
}

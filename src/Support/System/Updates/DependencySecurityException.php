<?php

namespace WebBlocks\Cms\Support\System\Updates;

class DependencySecurityException extends UpdateException
{
  public string $reasonCode = 'unverified';
}

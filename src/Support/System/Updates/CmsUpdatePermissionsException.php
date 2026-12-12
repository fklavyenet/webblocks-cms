<?php

namespace WebBlocks\Cms\Support\System\Updates;

use WebBlocks\Cms\Support\Updates\Client\Updates\UpdateException;

final class CmsUpdatePermissionsException extends UpdateException
{
  public function __construct(string $detail)
  {
    parent::__construct(__('webblocks-cms::admin.update_cli.publisher_permissions'), $detail);
  }
}

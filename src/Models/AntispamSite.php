<?php

namespace WebBlocks\Cms\Models;

class AntispamSite extends CmsModel
{
  protected $primaryKey = 'site_id';

  public $incrementing = false;

  protected $guarded = [];

  protected $hidden = ['api_key'];

  protected function casts(): array
  {
    return ['api_key' => 'encrypted', 'enabled' => 'boolean'];
  }
}

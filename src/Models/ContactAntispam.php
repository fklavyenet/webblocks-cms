<?php

namespace WebBlocks\Cms\Models;

class ContactAntispam extends CmsModel
{
  protected $table = 'contact_antispam';

  protected $primaryKey = 'contact_message_id';

  public $incrementing = false;

  protected $guarded = [];

  protected function casts(): array
  {
    return ['remote_score' => 'integer', 'local_score' => 'integer', 'model_ready' => 'boolean', 'test_mode' => 'boolean'];
  }
}

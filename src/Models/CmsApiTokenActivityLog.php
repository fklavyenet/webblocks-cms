<?php

namespace WebBlocks\Cms\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use WebBlocks\Cms\Support\Admin\AdminDate;

class CmsApiTokenActivityLog extends CmsModel
{
  protected $fillable = [
    'cms_api_token_id',
    'occurred_at',
    'status',
    'method',
    'path',
    'route_name',
    'required_capability',
    'ip',
    'user_agent',
  ];

  protected function casts(): array
  {
    return [
      'occurred_at' => 'datetime',
    ];
  }

  public function token(): BelongsTo
  {
    return $this->belongsTo(CmsApiToken::class, 'cms_api_token_id');
  }

  public function occurredAtLabel(): string
  {
    return AdminDate::label($this->occurred_at, seconds: true);
  }

  public function statusLabel(): string
  {
    return match ($this->status) {
      'allowed' => __('webblocks-cms::admin-feedback.token_status.allowed'),
      'denied' => __('webblocks-cms::admin-feedback.token_status.denied'),
      default => __('webblocks-cms::admin-feedback.token_status.authenticated'),
    };
  }

  public function statusBadgeClass(): string
  {
    return match ($this->status) {
      'allowed' => 'wb-status-active',
      'denied' => 'wb-status-pending',
      default => 'wb-status-info',
    };
  }
}

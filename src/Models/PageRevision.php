<?php

namespace WebBlocks\Cms\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
use WebBlocks\Cms\Support\Translations\CmsTranslator;

class PageRevision extends CmsModel
{
  use HasFactory;

  protected $fillable = [
    'page_id',
    'site_id',
    'created_by',
    'created_by_user_id',
    'source',
    'event',
    'label',
    'reason',
    'snapshot',
    'snapshot_hash',
    'snapshot_bytes',
    'revision_sequence',
    'restored_from_page_revision_id',
  ];

  protected function casts(): array
  {
    return [
      'snapshot' => 'array',
      'snapshot_bytes' => 'integer',
    ];
  }

  public function page(): BelongsTo
  {
    return $this->belongsTo(Page::class);
  }

  public function site(): BelongsTo
  {
    return $this->belongsTo(Site::class);
  }

  public function actor(): BelongsTo
  {
    return $this->belongsTo(User::class, 'created_by_user_id');
  }

  public function createdByUser(): BelongsTo
  {
    return $this->belongsTo(User::class, 'created_by_user_id');
  }

  public function restoredFrom(): BelongsTo
  {
    return $this->belongsTo(self::class, 'restored_from_page_revision_id');
  }

  public function captureEvents(): HasMany
  {
    return $this->hasMany(RevisionCaptureEvent::class, 'page_revision_id')->orderByDesc('id');
  }

  public function labelText(): string
  {
    if ($this->label === 'Language restored') {
      return app(CmsTranslator::class)->admin('page_revisions.locale_restore.restored_label', app(AdminLocaleResolver::class)->locale());
    }

    return $this->label ?: 'Page revision';
  }

  public function eventText(): string
  {
    return $this->event
      ? str($this->event)->replace('_', ' ')->headline()->toString()
      : 'Not recorded';
  }

  public function sourceText(): string
  {
    return $this->source
      ? str($this->source)->replace('_', ' ')->headline()->toString()
      : 'Not recorded';
  }
}

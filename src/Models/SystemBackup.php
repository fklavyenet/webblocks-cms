<?php

namespace WebBlocks\Cms\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use WebBlocks\Cms\Support\System\BackupOperations;
use WebBlocks\Cms\Support\Translations\LocalizedLog;

class SystemBackup extends CmsModel
{
  use HasFactory;

  public const TYPE_MANUAL = 'manual';

  public const TYPE_UPLOADED = 'uploaded';

  public const TYPE_RESTORE_SAFETY = 'restore_safety';

  public const TYPE_PRE_UPDATE = 'pre_update';

  public const TYPE_CONTENT_APPLY = 'content_apply';

  public const STATUS_RUNNING = 'running';

  public const STATUS_COMPLETED = 'completed';

  public const STATUS_FAILED = 'failed';

  public const WORKER_START_TIMEOUT_SECONDS = 60;

  // Compatibility columns no longer create permanent retention exceptions.
  public function getIsProtectedAttribute(mixed $value): bool
  {
    return false;
  }

  public function getRetentionModeAttribute(mixed $value): string
  {
    return 'policy';
  }

  public function getExpiresAtAttribute(mixed $value): mixed
  {
    return null;
  }

  protected $fillable = [
    'is_protected',
    'retention_mode',
    'expires_at',
    'type',
    'status',
    'label',
    'includes_database',
    'includes_uploads',
    'archive_disk',
    'archive_path',
    'archive_filename',
    'archive_size_bytes',
    'started_at',
    'finished_at',
    'duration_ms',
    'summary',
    'output',
    'triggered_by_user_id',
    'error_message',
  ];

  protected $casts = [
    'is_protected' => 'bool',
    'expires_at' => 'datetime',
    'includes_database' => 'bool',
    'includes_uploads' => 'bool',
    'started_at' => 'datetime',
    'finished_at' => 'datetime',
  ];

  public function triggeredBy(): BelongsTo
  {
    return $this->belongsTo(User::class, 'triggered_by_user_id');
  }

  public function isSuccessful(): bool
  {
    return $this->status === self::STATUS_COMPLETED;
  }

  public function panelSummary(string $locale): ?string
  {
    return $this->type === self::TYPE_UPLOADED && $this->isSuccessful()
      ? __('webblocks-cms::admin-feedback.backups.uploaded_summary', [], $locale)
      : $this->displayLog($this->summary, $locale);
  }

  public function panelOutput(string $locale): ?string
  {
    if ($this->output === null || $this->type !== self::TYPE_UPLOADED) {
      return $this->displayLog($this->output, $locale);
    }

    $messages = [];
    foreach (['backups.uploaded', 'panel_copy.backup_validation_passed'] as $key) {
      $key = 'webblocks-cms::admin-feedback.'.$key;
      $messages[__($key, [], 'en')] = __($key, [], $locale);
    }

    $fields = [];
    foreach (['source_filename', 'manifest_app', 'manifest_version', 'manifest_created_at', 'contents'] as $field) {
      $key = 'webblocks-cms::admin-feedback.panel_copy.backup_log_'.$field;
      $fields[__($key, ['value' => ''], 'en')] = $field;
    }

    return implode('', array_map(
      fn (string $line): string => $messages[$line] ?? $this->translateUploadLogField($line, $fields, $locale),
      preg_split('/(\R)/', $this->output, -1, PREG_SPLIT_DELIM_CAPTURE),
    ));
  }

  public function panelError(string $locale): ?string
  {
    return $this->displayLog($this->error_message, $locale);
  }

  private function displayLog(?string $value, string $locale): ?string
  {
    return LocalizedLog::display(
      $value,
      $locale,
      LocalizedLog::templates('admin-feedback.backup_log') + LocalizedLog::templates('admin-feedback.backup_archive', [
        'archive_create', 'archive_add_database', 'archive_write', 'archive_store', 'storage_missing',
        'storage_unavailable', 'archive_changed', 'manifest_missing', 'manifest_invalid',
      ]),
    );
  }

  private function translateUploadLogField(string $line, array $fields, string $locale): string
  {
    [$label, $value] = array_pad(explode(': ', $line, 2), 2, null);
    $field = $fields[$label.': '] ?? null;
    if ($field === null || $value === null) {
      return $line;
    }

    if ($field === 'manifest_app' && $value === __('webblocks-cms::admin-feedback.panel_copy.backup_log_unknown', [], 'en')) {
      $value = __('webblocks-cms::admin-feedback.panel_copy.backup_log_unknown', [], $locale);
    }
    if ($field === 'contents') {
      $value = implode(' + ', array_map(
        fn (string $part): string => in_array($part, ['database', 'uploads', 'site_public'], true)
          ? __('webblocks-cms::admin-feedback.panel_copy.backup_part_'.$part, [], $locale)
          : $part,
        explode(' + ', $value),
      ));
    }

    return __('webblocks-cms::admin-feedback.panel_copy.backup_log_'.$field, ['value' => $value], $locale);
  }

  public function isFailed(): bool
  {
    return $this->status === self::STATUS_FAILED;
  }

  public function isRunning(): bool
  {
    return $this->status === self::STATUS_RUNNING;
  }

  public function isDeletable(): bool
  {
    return ! $this->isRunning() || $this->isStaleRunning();
  }

  public function isStaleRunning(): bool
  {
    if (! $this->isRunning()) {
      return false;
    }

    if ($this->finished_at !== null) {
      return false;
    }

    return $this->hasExceededStartOrRunWindow() && ! app(BackupOperations::class)->isBusy();
  }

  /** Call under the operations lease when deciding whether to claim or reconcile a row. */
  public function hasExceededStartOrRunWindow(): bool
  {
    if ($this->started_at === null && $this->type === self::TYPE_MANUAL) {
      return $this->created_at?->lt(now()->subSeconds(self::WORKER_START_TIMEOUT_SECONDS)) ?? false;
    }

    return ($this->started_at ?? $this->created_at)?->lt(now()->subMinutes((int) config('cms.backup.stale_after_minutes', 10))) ?? false;
  }

  public function archiveRelativePath(): ?string
  {
    return $this->archive_path;
  }

  public function isRecentSuccessful(int $hours = 24): bool
  {
    return $this->isSuccessful()
      && $this->finished_at !== null
      && $this->finished_at->gte(now()->subHours($hours));
  }

  public function statusLabel(): string
  {
    return str_replace('_', ' ', $this->status);
  }

  public function statusBadgeClass(): string
  {
    return match ($this->status) {
      self::STATUS_COMPLETED => 'wb-status-active',
      self::STATUS_RUNNING => 'wb-status-pending',
      default => 'wb-status-danger',
    };
  }

  public function contentsLabel(): string
  {
    return collect([
      $this->includes_database ? 'DB' : null,
      $this->includes_uploads ? 'Uploads' : null,
    ])->filter()->implode(' + ');
  }

  public function humanArchiveSize(): string
  {
    $bytes = $this->archive_size_bytes;

    if ($bytes === null) {
      return '-';
    }

    if ($bytes < 1024) {
      return $bytes.' B';
    }

    if ($bytes < 1048576) {
      return number_format($bytes / 1024, 1).' KB';
    }

    if ($bytes < 1073741824) {
      return number_format($bytes / 1048576, 1).' MB';
    }

    return number_format($bytes / 1073741824, 1).' GB';
  }

  public function durationLabel(): string
  {
    if ($this->duration_ms === null) {
      return '-';
    }

    if ($this->duration_ms < 1000) {
      return number_format($this->duration_ms).' ms';
    }

    return number_format($this->duration_ms / 1000, 1).' s';
  }
}

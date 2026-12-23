<?php

namespace WebBlocks\Cms\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class MaintenanceCleanupSettingsRequest extends FormRequest
{
  public function authorize(): bool
  {
    return $this->user()?->can('access-system') ?? false;
  }

  public function attributes(): array
  {
    return [
      'backup_count' => __('webblocks-cms::count-retention.backups'),
      'revision_count' => __('webblocks-cms::count-retention.revisions'),
    ];
  }

  public function rules(): array
  {
    return [
      'backup_count' => ['required', 'integer', 'min:1', 'max:1000'],
      'revision_count' => ['required', 'integer', 'min:1', 'max:1000'],
    ];
  }
}

<?php

namespace WebBlocks\Cms\Http\Requests\InternalContentApi;

use Illuminate\Foundation\Http\FormRequest;
use WebBlocks\Cms\Support\System\BackupRetentionSettings;
use WebBlocks\Cms\Support\System\CleanupSettingsFields;

class BackupCleanupSettingsRequest extends FormRequest
{
  public function authorize(): bool
  {
    return true; // Installation-wide capability middleware owns authorization.
  }

  public function rules(): array
  {
    if ($this->has('backup_count')) {
      return ['backup_count' => ['required', 'integer', 'min:1', 'max:1000']];
    }

    return BackupRetentionSettings::rules() + CleanupSettingsFields::backupRules();
  }
}

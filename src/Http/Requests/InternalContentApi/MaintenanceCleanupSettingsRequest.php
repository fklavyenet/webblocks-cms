<?php

namespace WebBlocks\Cms\Http\Requests\InternalContentApi;

use Illuminate\Foundation\Http\FormRequest;
use WebBlocks\Cms\Support\System\CleanupSettingsFields;

class MaintenanceCleanupSettingsRequest extends FormRequest
{
  public function authorize(): bool
  {
    return true; // Installation-wide API capability middleware owns authorization.
  }

  public function rules(): array
  {
    if ($this->has('revision_count')) {
      return ['revision_count' => ['required', 'integer', 'min:1', 'max:1000']];
    }

    return CleanupSettingsFields::maintenanceRules();
  }
}

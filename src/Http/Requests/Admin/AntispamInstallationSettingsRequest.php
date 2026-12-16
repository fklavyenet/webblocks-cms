<?php

namespace WebBlocks\Cms\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use WebBlocks\Cms\Policies\ContactAntispamPolicy;

final class AntispamInstallationSettingsRequest extends FormRequest
{
  public function authorize(): bool
  {
    return app(ContactAntispamPolicy::class)->installation($this->user());
  }

  protected function prepareForValidation(): void
  {
    $this->merge(['section' => 'antispam']);
  }

  public function rules(): array
  {
    return ['central_enabled' => ['required', 'boolean'], 'feedback_enabled' => ['required', 'boolean']];
  }

  public function attributes(): array
  {
    return ['central_enabled' => __('webblocks-cms::antispam.protection_method'), 'feedback_enabled' => __('webblocks-cms::antispam.share_feedback')];
  }
}

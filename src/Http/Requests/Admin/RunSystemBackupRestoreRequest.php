<?php

namespace WebBlocks\Cms\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use WebBlocks\Cms\Support\InternalContentApi\NativeManagementResponse;

class RunSystemBackupRestoreRequest extends FormRequest
{
  public function authorize(): bool
  {
    return $this->user() !== null;
  }

  public function rules(): array
  {
    return [
      'identity_mode' => ['sometimes', 'in:recover,replace-content,clone'],
      'acknowledge_restore_risk' => ['accepted'],
      ...(NativeManagementResponse::active() ? ['expected_checksum' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D']] : []),
    ];
  }

  public function messages(): array
  {
    return [
      'acknowledge_restore_risk.accepted' => __('webblocks-cms::admin-feedback.backups.restore_acknowledgement'),
    ];
  }
}

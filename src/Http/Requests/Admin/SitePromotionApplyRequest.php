<?php

namespace WebBlocks\Cms\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use WebBlocks\Cms\Support\InternalContentApi\NativeManagementResponse;

class SitePromotionApplyRequest extends FormRequest
{
  public function authorize(): bool
  {
    return (bool) $this->user()?->isSuperAdmin();
  }

  public function rules(): array
  {
    return [
      'plan_token' => ['required', 'string', 'max:255', ...(NativeManagementResponse::active() ? ['regex:/^[a-z0-9]{24}$/D'] : [])],
    ];
  }
}

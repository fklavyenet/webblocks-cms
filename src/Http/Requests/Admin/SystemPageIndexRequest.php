<?php

namespace WebBlocks\Cms\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use WebBlocks\Cms\Policies\SystemPagePolicy;

final class SystemPageIndexRequest extends FormRequest
{
  public function authorize(): bool
  {
    return app(SystemPagePolicy::class)->viewAny($this->user());
  }

  public function rules(): array
  {
    return ['site' => ['nullable', 'integer', 'exists:wbcms_sites,id']];
  }
}

<?php

namespace WebBlocks\Cms\Http\Requests\InternalContentApi;

use Illuminate\Foundation\Http\FormRequest;

class BatchUpdateBlockContentRequest extends FormRequest
{
  public const MAX_UPDATES = 500;

  public function authorize(): bool
  {
    return true; // Capability, delegated resource and site policies own authorization.
  }

  public function rules(): array
  {
    return [
      'updates' => ['required', 'array', 'list', 'min:1', 'max:'.self::MAX_UPDATES],
      'updates.*' => ['required', 'array:block_id,patch'],
      'updates.*.block_id' => ['required', 'integer', 'min:1'],
      'updates.*.patch' => ['required', 'array', 'min:1'],
    ];
  }
}

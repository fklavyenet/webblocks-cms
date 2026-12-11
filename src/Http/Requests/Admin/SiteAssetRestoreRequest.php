<?php

namespace WebBlocks\Cms\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class SiteAssetRestoreRequest extends FormRequest
{
  public function authorize(): bool
  {
    return true;
  }

  public function rules(): array
  {
    return [
      'expected_checksum' => ['present', 'nullable', 'string', 'size:64'],
      'confirmed' => ['required', 'accepted'],
    ];
  }
}

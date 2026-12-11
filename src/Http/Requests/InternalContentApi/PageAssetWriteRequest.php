<?php

namespace WebBlocks\Cms\Http\Requests\InternalContentApi;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use WebBlocks\Cms\Support\Pages\PageAssetPathValidator;

class PageAssetWriteRequest extends FormRequest
{
  public function authorize(): bool
  {
    return true; // Capability and delegated resource policy middleware.
  }

  public function rules(): array
  {
    return PageAssetPathValidator::rules($this->isMethod('PATCH'));
  }

  protected function failedValidation(Validator $validator): void
  {
    throw new HttpResponseException(response()->json([
      'ok' => false, 'code' => 'invalid_page_asset',
      'message' => 'The page asset request could not be validated.',
      'warnings' => [],
      'errors' => collect($validator->errors()->toArray())->map(fn ($messages, $field) => ['path' => $field, 'message' => $messages[0]])->values()->all(),
    ], 422));
  }
}

<?php

namespace WebBlocks\Cms\Http\Requests\Admin;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use WebBlocks\Cms\Support\Media\MediaUploadRules;

class MediaUploadRequest extends FormRequest
{
  public function authorize(): bool
  {
    return true;
  }

  public function rules(): array
  {
    return [
      'folder_id' => ['nullable', 'integer', 'exists:wbcms_media_folders,id'],
      'picker_kind' => ['nullable', Rule::in(['image'])],
      'file' => [...MediaUploadRules::file(), ...($this->input('picker_kind') === 'image' ? ['mimetypes:image/*'] : [])],
    ] + MediaUploadRules::metadata();
  }

  protected function failedValidation(Validator $validator): void
  {
    if (! $this->expectsJson()) {
      parent::failedValidation($validator);
    }

    // Both upload dialogs reject redirects. Hosts may render validation
    // errors as redirects for all web routes, even with Accept: application/json.
    $errors = $validator->errors();
    throw new HttpResponseException(response()->json([
      'message' => $errors->first(),
      'errors' => $errors->toArray(),
    ], 422));
  }

  public function messages(): array
  {
    $file = $this->file('file');
    $tooLarge = $file instanceof UploadedFile && in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);

    return [
      ...($tooLarge ? ['file.uploaded' => __('webblocks-cms::modal-submit.upload_too_large')] : []),
      'file.required' => __('webblocks-cms::admin-feedback.validation.media_file_required'),
      'file.mimetypes' => __('webblocks-cms::admin-feedback.validation.media_file_type'),
    ];
  }
}

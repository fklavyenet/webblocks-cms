<?php

namespace WebBlocks\Cms\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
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

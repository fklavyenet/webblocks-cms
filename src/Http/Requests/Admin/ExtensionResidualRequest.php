<?php

namespace WebBlocks\Cms\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use WebBlocks\Cms\Support\Extensions\Ownership\ResidualInventory;

final class ExtensionResidualRequest extends FormRequest
{
  public function authorize(): bool
  {
    return $this->user()?->can('access-system') === true;
  }

  public function rules(): array
  {
    return ResidualInventory::rules($this->isMethod('POST'));
  }

  public function after(): array
  {
    return [function (Validator $validator): void {
      $extra = array_diff(array_keys($this->all()), array_keys($this->rules()), ['_token']);
      if ($extra) {
        $validator->errors()->add('request', __('webblocks-cms::residuals.invalid'));
      }
    }];
  }
}

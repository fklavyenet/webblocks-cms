<?php

namespace WebBlocks\Cms\Http\Requests\InternalContentApi;

use Illuminate\Foundation\Http\FormRequest;

final class RestorePageDraftRequest extends FormRequest
{
  public function authorize(): bool
  {
    return true; // Token capability and the locked resource policy authorize the action.
  }

  public function validationData(): array
  {
    return ['confirmation' => $this->header('X-WebBlocks-Confirm')];
  }

  public function rules(): array
  {
    return ['confirmation' => ['required', 'in:1']];
  }
}

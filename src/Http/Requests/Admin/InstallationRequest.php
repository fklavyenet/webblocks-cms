<?php

namespace WebBlocks\Cms\Http\Requests\Admin;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use WebBlocks\Cms\Policies\InstallationPolicy;

final class InstallationRequest extends FormRequest
{
  public function authorize(): bool
  {
    return app(InstallationPolicy::class)->manage($this);
  }

  public function rules(): array
  {
    return match ($this->route('operation')) {
      'resolve' => ['mode' => ['required', 'in:relocate,fork'], 'expected_uuid' => ['required', 'uuid'], 'operation_id' => ['required', 'uuid']],
      'complete' => ['request_id' => ['required', 'uuid'], 'authorization' => ['required', 'string', 'size:64']],
      default => [],
    };
  }

  protected function failedValidation(Validator $validator): void
  {
    // Migration authorizations must never be flashed as old input.
    $message = __('webblocks-cms::installation.conflict');
    throw new HttpResponseException(($this->expectsJson() || $this->routeIs('internal-content-api.*'))
      ? response()->json(['ok' => false, 'code' => 'installation_invalid', 'message' => $message], 422)
      : redirect()->route('admin.system.installation.show')->withErrors(['installation' => $message]));
  }
}

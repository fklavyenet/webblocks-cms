<?php

namespace WebBlocks\Cms\Http\Requests\Plugins;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use WebBlocks\Cms\Policies\Plugins\PrivateCatalogPolicy;

final class PrivateCatalogRequest extends FormRequest
{
  public function authorize(): bool
  {
    return app(PrivateCatalogPolicy::class)->manage($this);
  }

  public function rules(): array
  {
    return $this->route('operation') === 'pair' ? ['code' => ['required', 'string', 'regex:/^wbpair_[a-f0-9]{64}$/D']] : [];
  }

  protected function failedValidation(Validator $validator): void
  {
    // Pairing codes must never enter flashed old input or validation output.
    $message = __('webblocks-cms::catalog-connection.pairing_invalid');
    throw new HttpResponseException(($this->route('api') || $this->expectsJson())
      ? response()->json(['ok' => false, 'code' => 'private_catalog_pairing_invalid', 'message' => $message], 422)
      : redirect()->route('admin.plugins.connection.show')->withErrors(['catalog_connection' => $message]));
  }
}

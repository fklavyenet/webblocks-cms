<?php

namespace WebBlocks\Cms\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use WebBlocks\Cms\Policies\ApplicationCatalogPolicy;
use WebBlocks\Cms\Support\Applications\ApplicationCatalog;

final class ApplicationCatalogRequest extends FormRequest
{
  public function authorize(ApplicationCatalogPolicy $policy): bool
  {
    return ApplicationCatalog::enabled() && $policy->allows($this);
  }

  public function rules(): array
  {
    if (! $this->isMethod('POST')) {
      return [];
    }

    return [
      'operation' => ['required', 'in:install,activate'],
      'handle' => ['required', 'string', 'max:63', 'regex:'.ApplicationCatalog::HANDLE],
      'version' => ['required', 'string', 'max:64', 'regex:'.ApplicationCatalog::VERSION],
      'sha256' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
      'adopt_application_id' => ['prohibited_unless:operation,install', 'integer', 'min:1'],
      'application_id' => ['required_if:operation,activate', 'integer', 'min:1'],
      'enable' => ['prohibited_unless:operation,activate', 'boolean'],
    ];
  }
}

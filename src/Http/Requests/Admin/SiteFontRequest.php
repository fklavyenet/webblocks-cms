<?php

namespace WebBlocks\Cms\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class SiteFontRequest extends FormRequest
{
  public function authorize(): bool
  {
    return true;
  }

  public function rules(): array
  {
    return ['file' => ['required', 'file', 'max:2048', 'extensions:woff2']];
  }

  protected function getRedirectUrl(): string
  {
    return route('admin.site-assets.index', ['site' => $this->route('site'), 'tab' => 'fonts']);
  }
}

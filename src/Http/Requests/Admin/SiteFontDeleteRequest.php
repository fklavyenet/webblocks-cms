<?php

namespace WebBlocks\Cms\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class SiteFontDeleteRequest extends FormRequest
{
  public function authorize(): bool
  {
    return true;
  }

  public function rules(): array
  {
    return ['confirmed' => ['required', 'accepted'], 'expected_checksum' => ['required', 'string', 'size:64']];
  }

  protected function getRedirectUrl(): string
  {
    return route('admin.site-assets.index', ['site' => $this->route('site'), 'tab' => 'fonts']);
  }
}

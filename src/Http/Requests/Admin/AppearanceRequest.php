<?php

namespace WebBlocks\Cms\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Policies\AppearancePolicy;

final class AppearanceRequest extends FormRequest
{
  public function authorize(): bool
  {
    return $this->route('site') instanceof Site && app(AppearancePolicy::class)->allows($this, $this->route('site'), ! $this->isMethod('GET') && ! $this->routeIs('*.preview', '*.types.preview'));
  }

  public function rules(): array
  {
    return [
      'expected_revision' => [$this->isMethod('GET') ? 'sometimes' : 'required', 'integer', 'min:0'],
      'dependencies' => [$this->isMethod('GET') ? 'sometimes' : 'required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
      'values' => ['sometimes', 'array', 'max:500'],
      'values.*' => ['nullable', 'string', 'max:180'],
      'reset_type' => ['sometimes', 'boolean'],
      'sample_state' => ['sometimes', Rule::in(['normal', 'hover', 'focus-visible', 'active'])],
      'mode' => ['sometimes', Rule::in(['light', 'dark', 'auto'])],
      'variant' => ['sometimes', 'string', 'regex:/\A[a-z0-9-]{1,32}\z/'],
      'public_theme_preset' => ['sometimes', Rule::in(Site::PUBLIC_THEME_PRESETS)],
      'brand_accent' => ['sometimes', 'nullable', 'regex:/\A#[0-9a-fA-F]{6}\z/'],
      'brand_accent_secondary' => ['sometimes', 'nullable', 'regex:/\A#[0-9a-fA-F]{6}\z/'],
      'brand_surface' => ['sometimes', 'nullable', 'regex:/\A#[0-9a-fA-F]{6}\z/'],
      'brand_text' => ['sometimes', 'nullable', 'regex:/\A#[0-9a-fA-F]{6}\z/'],
      'brand_font_heading' => ['sometimes', 'nullable', 'string', 'max:180'],
      'brand_font_body' => ['sometimes', 'nullable', 'string', 'max:180'],
    ];
  }
}

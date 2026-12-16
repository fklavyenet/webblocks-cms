<?php

namespace WebBlocks\Cms\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Policies\ContactAntispamPolicy;

final class AntispamSettingsRequest extends FormRequest
{
  public function authorize(): bool
  {
    return $this->route('site') instanceof Site && app(ContactAntispamPolicy::class)->settings($this->user(), $this->route('site'));
  }

  public function attributes(): array
  {
    return ['origin' => __('webblocks-cms::antispam.origin'), 'password' => __('webblocks-cms::antispam.key'), 'enabled' => __('webblocks-cms::antispam.connection')];
  }

  public function rules(): array
  {
    return ['enabled' => ['required', 'boolean'], 'origin' => ['required_if:enabled,1', 'nullable', 'string', 'max:255', 'url:https', function ($attribute, $value, $fail): void {
      $parts = is_string($value) ? parse_url($value) : false;
      if (! is_array($parts) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
      $fail(__('webblocks-cms::antispam.origin_invalid'));
      }
    }], 'password' => ['nullable', 'string', 'regex:/^[A-Za-z0-9_-]{24,256}$/D']];
  }
}

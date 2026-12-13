<?php

namespace WebBlocks\Cms\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use WebBlocks\Cms\Support\Media\BrandMedia;

final class PrepareBrandMediaRequest extends FormRequest
{
  public function authorize(): bool
  {
  return true;
  }

  public function rules(): array
  {
  return ['purpose' => ['required', Rule::in(BrandMedia::PURPOSES)]];
  }
}

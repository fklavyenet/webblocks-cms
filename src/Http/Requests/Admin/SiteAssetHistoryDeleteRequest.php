<?php

namespace WebBlocks\Cms\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Policies\SiteAssetPolicy;

class SiteAssetHistoryDeleteRequest extends FormRequest
{
  public function authorize(): bool
  {
    $site = $this->route('site');
    if (! $site instanceof Site) {
      return false;
    }
    $policy = app(SiteAssetPolicy::class);
    if ($this->attributes->has('cms_api_token')) {
      $policy->api($this, $site);

      return true;
    }

    return $policy->manage($this->user(), $site);
  }

  public function rules(): array
  {
    return [
      'confirmed' => ['required', 'accepted'],
      'revision_ids' => ['required', 'array', 'min:1', 'max:100'],
      'revision_ids.*' => ['required', 'string', 'distinct', 'regex:/\A\d{14}(?:\d{6})?-[a-f0-9]{64}\.(css|js)\z/'],
    ];
  }
}

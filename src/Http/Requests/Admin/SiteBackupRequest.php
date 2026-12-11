<?php

namespace WebBlocks\Cms\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Policies\SiteBackupPolicy;

class SiteBackupRequest extends FormRequest
{
  public function authorize(): bool
  {
    $site = $this->route('site');

    return $site instanceof Site && app(SiteBackupPolicy::class)->allows($this->user(), $site, 'create');
  }

  public function rules(): array
  {
    return [];
  }
}

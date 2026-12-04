<?php

namespace WebBlocks\Cms\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use WebBlocks\Cms\Queries\ExtensionListSearch;
use WebBlocks\Cms\Support\Translations\LanguagePackCatalog;

final class RemoveLanguagePackRequest extends FormRequest
{
  public function authorize(): bool
  {
    return (bool) $this->user()?->can('manage-panel-languages');
  }

  public function rules(): array
  {
    return [
      'checksum' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
      'release_version' => ['present', 'nullable', 'string', 'max:32', 'regex:/\A(?:'.LanguagePackCatalog::VERSION_PATTERN.')?\z/'],
    ];
  }

  protected function getRedirectUrl(): string
  {
    $search = ExtensionListSearch::term($this->input('search'));

    return route('admin.system.panel-languages.index', $search === '' ? [] : ['search' => $search]);
  }
}

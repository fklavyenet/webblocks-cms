<?php

namespace WebBlocks\Cms\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use WebBlocks\Cms\Queries\ExtensionListSearch;
use WebBlocks\Cms\Support\Theme\ThemeCatalog;
use WebBlocks\Cms\Support\Translations\LanguagePackCatalog;
use WebBlocks\Cms\Support\Translations\PanelLanguageSource;

final class UpdateCatalogPackageRequest extends FormRequest
{
  public function authorize(): bool
  {
    return (bool) $this->user()?->can($this->route('packageType') === 'theme' ? 'manage-public-themes' : 'manage-panel-languages');
  }

  public function rules(): array
  {
    $theme = $this->route('packageType') === 'theme';

    return [
      'identifier' => ['required', 'string', 'max:'.($theme ? 63 : 12), 'regex:/\A'.($theme ? ThemeCatalog::HANDLE_PATTERN : PanelLanguageSource::CODE_PATTERN).'\z/'],
      'version' => ['required', 'string', 'max:'.($theme ? 64 : 32), 'regex:/\A'.($theme ? ThemeCatalog::VERSION_PATTERN : LanguagePackCatalog::VERSION_PATTERN).'\z/'],
      'checksum' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
    ];
  }

  protected function getRedirectUrl(): string
  {
    $search = ExtensionListSearch::term($this->input('search'));

    return route($this->route('packageType') === 'theme' ? 'admin.system.themes.index' : 'admin.system.panel-languages.index', $search === '' ? [] : ['search' => $search]);
  }
}

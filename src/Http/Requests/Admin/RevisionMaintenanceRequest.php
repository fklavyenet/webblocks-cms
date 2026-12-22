<?php

namespace WebBlocks\Cms\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Policies\RevisionMaintenancePolicy;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenCapabilities;
use WebBlocks\Cms\Support\System\SystemSettings;

final class RevisionMaintenanceRequest extends FormRequest
{
  public function authorize(): bool
  {
    $token = $this->attributes->get('cms_api_token');
    if ($this->input('action') === 'activate' && $token && ! app(CmsApiTokenCapabilities::class)->has($token, 'maintenance.settings.write')) {
      return false;
    }

    return app(RevisionMaintenancePolicy::class)->scope($this, (string) $this->input('scope_type', 'installation'), $this->filled('site_id') ? $this->integer('site_id') : null);
  }

  protected function prepareForValidation(): void
  {
    $policy = app(SystemSettings::class)->maintenanceCleanupSettings();
    $this->mergeIfMissing(['scope_type' => 'installation', 'owner_kind' => 'both', 'action' => 'purge',
      'page_keep' => $policy['keep_latest_page_revisions'], 'shared_keep' => $policy['keep_latest_shared_slot_revisions']]);
  }

  public function rules(): array
  {
    return ['scope_type' => ['required', Rule::in(['installation', 'site', 'owner'])],
      'site_id' => ['nullable', 'required_unless:scope_type,installation', 'integer', 'min:1'],
      'owner_kind' => ['required', Rule::in(['page', 'shared_slot', 'both'])],
      'owner_id' => ['nullable', 'required_if:scope_type,owner', 'integer', 'min:1'],
      'action' => ['required', Rule::in(['purge', 'keep', 'activate'])],
      'page_keep' => ['required', 'integer', 'min:1', 'max:1000'],
      'shared_keep' => ['required', 'integer', 'min:1', 'max:1000'],
      'preview_hash' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'string', 'size:64'],
      'confirmed' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'accepted']];
  }

  public function after(): array
  {
    return [function ($validator): void {
      if ($this->input('action') === 'activate' && $this->input('scope_type') !== 'installation') {
        $validator->errors()->add('scope_type', __('webblocks-cms::revision-storage.installation_required'));
      }
      if ($this->input('scope_type') === 'owner') {
        $class = match ($this->input('owner_kind')) {
          'page' => Page::class, 'shared_slot' => SharedSlot::class, default => null,
        };
        if ($class === null || ! $class::query()->whereKey($this->integer('owner_id'))->where('site_id', $this->integer('site_id'))->exists()) {
          $validator->errors()->add('owner_id', __('webblocks-cms::revision-storage.invalid_owner'));
        }
      }
    }];
  }

  public function scopePayload(): array
  {
    $data = $this->validated();

    return ['scope_type' => $data['scope_type'], 'site_id' => $data['scope_type'] === 'installation' ? null : (int) $data['site_id'],
      'owner_kind' => $data['owner_kind'], 'owner_id' => $data['scope_type'] === 'owner' ? (int) $data['owner_id'] : null,
      'page_keep' => $data['owner_kind'] === 'shared_slot' ? null : ($data['action'] === 'purge' ? 0 : (int) $data['page_keep']),
      'shared_keep' => $data['owner_kind'] === 'page' ? null : ($data['action'] === 'purge' ? 0 : (int) $data['shared_keep']),
      'activate_limit' => $data['action'] === 'activate'];
  }
}

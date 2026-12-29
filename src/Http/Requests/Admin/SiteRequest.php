<?php

namespace WebBlocks\Cms\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SiteDomain;
use WebBlocks\Cms\Support\InternalContentApi\NativeManagementResponse;
use WebBlocks\Cms\Support\Locales\SiteLocaleAssignments;
use WebBlocks\Cms\Support\Media\BrandMedia;
use WebBlocks\Cms\Support\SiteNotifications\SiteNotificationPolicy;
use WebBlocks\Cms\Support\Sites\SiteDomainNormalizer;
use WebBlocks\Cms\Support\Sites\SiteHandle;
use WebBlocks\Cms\Support\Sites\SiteSettingsFields;
use WebBlocks\Cms\Support\System\SystemSettings;
use WebBlocks\Cms\Support\Theme\BrandPalette;
use WebBlocks\Cms\Support\Users\AdminAuthorization;

class SiteRequest extends FormRequest
{
  public function authorize(): bool
  {
    return true;
  }

  protected function prepareForValidation(): void
  {
    $site = $this->route('site');
    $site = $site instanceof Site ? $site : null;
    $domain = app(SiteDomainNormalizer::class)->normalize($this->input('domain'));
    $submittedLocaleIds = collect($this->input('locale_ids', []))
      ->map(fn ($id) => (int) $id)
      ->filter(fn ($id) => $id > 0);
    $authorization = app(AdminAuthorization::class);
    $user = $this->user();
    $rawHandle = trim((string) $this->input('handle'));
    $name = trim((string) $this->input('name'));
    $normalizedHandle = $rawHandle !== ''
          ? SiteHandle::normalize($rawHandle)
          : ($site?->exists ? (string) $site->handle : SiteHandle::normalize($name));

    // Appearance has its own form. An unrelated site edit must preserve omitted fields.
    $appearance = [];
    foreach (['brand_accent', 'brand_accent_secondary', 'brand_surface', 'brand_text', 'brand_font_heading', 'brand_font_body'] as $field) {
      if ($site && ! $this->has($field)) {
        $appearance[$field] = $site->{$field};
      }
    }

    $this->merge([
      'is_primary' => NativeManagementResponse::active() && $site && ! $this->has('is_primary') ? $site->is_primary : $this->boolean('is_primary'),
      'name' => $name,
      'handle' => $normalizedHandle,
      'domain' => NativeManagementResponse::active() && $site && ! $this->has('domain') ? $site->domain : $domain,
      'locale_ids' => $this->normalizedLocaleIds($submittedLocaleIds, $site)->all(),
      'display_name' => trim((string) $this->input('display_name')),
      'tagline' => trim((string) $this->input('tagline')),
      'contact_recipient_email' => trim((string) $this->input('contact_recipient_email')),
      'timezone' => trim((string) $this->input('timezone')),
      'seo_title' => trim((string) $this->input('seo_title')),
      'seo_description' => trim((string) $this->input('seo_description')),
      'seo_keywords' => trim((string) $this->input('seo_keywords')),
      ...(! $site || $this->has('public_theme_preset') ? [
        'public_theme_preset' => strtolower(trim((string) $this->input('public_theme_preset'))) ?: Site::PUBLIC_THEME_CANVAS,
      ] : []),
      'favicon_media_id' => $site && ! $this->hasAny(['favicon_media_id', 'favicon_asset_id'])
        ? $site->favicon_media_id
        : ($user ? $authorization->normalizeAllowedMediaId($user, $this->integer('favicon_media_id') ?: $this->integer('favicon_asset_id') ?: null) : null),
      'social_image_media_id' => $user ? $authorization->normalizeAllowedMediaId($user, $this->integer('social_image_media_id') ?: $this->integer('social_image_asset_id') ?: null) : null,
      'brand_accent' => BrandPalette::normalizeColour($this->input('brand_accent')),
      'brand_accent_secondary' => BrandPalette::normalizeColour($this->input('brand_accent_secondary')),
      'brand_surface' => BrandPalette::normalizeColour($this->input('brand_surface')),
      'brand_text' => BrandPalette::normalizeColour($this->input('brand_text')),
      'brand_font_heading' => BrandPalette::normalizeFontStack($this->input('brand_font_heading')),
      'brand_font_body' => BrandPalette::normalizeFontStack($this->input('brand_font_body')),
      '_site_tab' => trim((string) $this->input('_site_tab', 'site')),
    ]);
    $this->merge($appearance);
  }

  public function messages(): array
  {
    return [
      'name.required' => __('webblocks-cms::admin-feedback.panel_validation.name_required'),
      'handle.required' => __('webblocks-cms::admin-feedback.panel_validation.handle_required'),
    ];
  }

  public function rules(): array
  {
    $site = $this->route('site');
    $site = $site instanceof Site ? $site : null;

    return array_merge(SiteNotificationPolicy::rules('notification_settings.'), [
      'notification_settings' => ['sometimes', 'array:notification_mode,notification_frequency,batch_minutes,daily_summary,summary_hour'],
      'name' => ['required', 'string', 'max:255'],
      'handle' => ['required', 'string', 'max:255', 'regex:'.SiteHandle::validationPattern(), Rule::unique(Site::class, 'handle')->ignore($site?->id)],
      'domain' => ['nullable', 'string', 'max:255', Rule::unique(SiteDomain::class, 'domain')->ignore($site?->primaryDomain()?->id)],
      'is_primary' => ['nullable', 'boolean'],
      'maintenance_mode' => ['sometimes', 'boolean'],
      'display_name' => ['nullable', 'string', 'max:255'],
      'tagline' => ['nullable', 'string', 'max:255'],
      'dark_favicon_media_id' => BrandMedia::selectionRules($this->user()),
      'favicon_media_id' => ['nullable', 'integer', Rule::exists(Media::class, 'id')],
      'contact_recipient_email' => SiteSettingsFields::CONTACT_RECIPIENT_RULES,
      // Blank means "follow the install-wide system timezone", so this stays
      // optional; anything present must be a timezone the system offers.
      'timezone' => ['nullable', 'string', Rule::in(array_keys(app(SystemSettings::class)->timezoneOptions()))],
      ...SiteSettingsFields::seoRules(),
      'public_theme_preset' => ['sometimes', 'required', 'string', Rule::in(Site::PUBLIC_THEME_PRESETS)],
      // Raw operator-authored markup for the public <head>. Same cap as the API endpoint.
      'custom_head_html' => SiteSettingsFields::CUSTOM_HEAD_RULES,
      'social_image_media_id' => ['nullable', 'integer', Rule::exists(Media::class, 'id')],
      'locale_ids' => ['required', 'array', 'min:1'],
      'locale_ids.*' => ['integer', Rule::exists(Locale::class, 'id')],
      // Brand palette: normalizeColour/normalizeFontStack above turn anything
      // malformed into null, so the rules only guard shape and length.
      'brand_accent' => ['nullable', 'string', 'regex:/^#[0-9a-f]{6}$/'],
      'brand_accent_secondary' => ['nullable', 'string', 'regex:/^#[0-9a-f]{6}$/'],
      'brand_surface' => ['nullable', 'string', 'regex:/^#[0-9a-f]{6}$/'],
      'brand_text' => ['nullable', 'string', 'regex:/^#[0-9a-f]{6}$/'],
      'brand_font_heading' => ['nullable', 'string', 'max:180'],
      'brand_font_body' => ['nullable', 'string', 'max:180'],
      '_site_tab' => ['nullable', 'string', 'max:255'],
    ]);
  }

  protected function getRedirectUrl(): string
  {
    $site = $this->route('site');

    if ($site instanceof Site) {
      return route('admin.sites.edit', ['site' => $site, 'tab' => $this->input('_site_tab', 'site')]);
    }

    return parent::getRedirectUrl();
  }

  private function normalizedLocaleIds(Collection $submittedLocaleIds, ?Site $site): Collection
  {
    $fallbackLocaleIds = $site?->locales()->pluck((new Locale)->qualifyColumn('id')) ?? collect();

    $localeIds = $submittedLocaleIds->isNotEmpty()
          ? $submittedLocaleIds
          : $fallbackLocaleIds;

    return app(SiteLocaleAssignments::class)->withDefault($localeIds->filter(fn ($id) => (int) $id > 0));
  }
}

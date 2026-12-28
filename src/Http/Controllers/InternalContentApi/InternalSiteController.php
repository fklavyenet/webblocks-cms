<?php

namespace WebBlocks\Cms\Http\Controllers\InternalContentApi;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use WebBlocks\Cms\Actions\Sites\DeleteSiteAssetHistory;
use WebBlocks\Cms\Actions\Sites\DeleteSiteFont;
use WebBlocks\Cms\Actions\Sites\SaveSite;
use WebBlocks\Cms\Http\Requests\Admin\SiteAssetHistoryDeleteRequest;
use WebBlocks\Cms\Http\Requests\Admin\SiteAssetRestoreRequest;
use WebBlocks\Cms\Http\Requests\Admin\SiteFontDeleteRequest;
use WebBlocks\Cms\Http\Requests\Admin\SiteFontRequest;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Policies\SiteAssetPolicy;
use WebBlocks\Cms\Support\InternalContentApi\InternalContentApiPresenter;
use WebBlocks\Cms\Support\Locales\SiteLocaleSelection;
use WebBlocks\Cms\Support\Media\BrandMedia;
use WebBlocks\Cms\Support\Pages\PageLayoutSlotSyncer;
use WebBlocks\Cms\Support\Sites\SiteAssetStore;
use WebBlocks\Cms\Support\Sites\SiteAssetWriteException;
use WebBlocks\Cms\Support\Sites\SiteFontStore;
use WebBlocks\Cms\Support\Sites\SiteSettingsFields;
use WebBlocks\Cms\Support\System\SystemSettings;
use WebBlocks\Cms\Support\Theme\BrandPalette;

class InternalSiteController extends Controller
{
  public function __construct(
    private readonly InternalContentApiPresenter $presenter,
    private readonly PageLayoutSlotSyncer $slotSyncer,
    private readonly SiteAssetStore $siteAssets,
    private readonly SystemSettings $systemSettings,
  ) {}

  public function updatePublicTheme(Request $request, Site $site): JsonResponse
  {
    if (! Schema::hasColumn('wbcms_sites', 'public_theme_preset')) {
      return $this->validationError([
        ['path' => 'site.public_theme_preset', 'message' => 'Site public theme presets are not available until the latest site schema has been applied.'],
      ]);
    }

    $preset = trim((string) $request->input('public_theme_preset', $request->input('theme')));

    if (! in_array($preset, Site::PUBLIC_THEME_PRESETS, true)) {
      return $this->validationError([
        ['path' => 'site.public_theme_preset', 'message' => 'Public theme preset must be one of: '.implode(', ', Site::PUBLIC_THEME_PRESETS).'.'],
      ]);
    }

    app(SaveSite::class)->execute(['public_theme_preset' => $preset], $site);

    return response()->json([
      'ok' => true,
      'site' => $this->presenter->site($site->fresh(['locales'])),
      'writes' => [['type' => 'site_public_theme_preset', 'id' => $site->id]],
      'warnings' => [],
      'errors' => [],
    ]);
  }

  /**
   * The admin edit form could always change a site's timezone (blank falls back to
   * the install-wide system timezone from Admin -> System Settings). The Internal
   * Content API had no way to write it, only to read the *resolved* value baked
   * into rendered availability elsewhere — the same class of gap the page layout
   * and Shared Slot detachment endpoints closed: a field the admin UI can set with
   * no way back out through the API that manages everything else about a site.
   */
  public function updateTimezone(Request $request, Site $site): JsonResponse
  {
    if (! Schema::hasColumn('wbcms_sites', 'timezone')) {
      return $this->validationError([
        ['path' => 'site.timezone', 'message' => 'Site timezone is not available until the latest site schema has been applied.'],
      ]);
    }

    $timezone = trim((string) $request->input('timezone'));

    // Blank stores null, which reads as "follow the system timezone" — the same
    // convention the admin edit form uses, so the two surfaces cannot disagree
    // about what an empty value means.
    if ($timezone !== '' && ! array_key_exists($timezone, $this->systemSettings->timezoneOptions())) {
      return $this->validationError([
        ['path' => 'timezone', 'message' => 'Timezone must be a standard IANA identifier such as Europe/Berlin, or blank to follow the system timezone.'],
      ]);
    }

    app(SaveSite::class)->execute(['timezone' => SiteSettingsFields::blankToNull($timezone)], $site);

    return response()->json([
      'ok' => true,
      'site' => $this->presenter->site($site->fresh(['locales'])),
      'writes' => [['type' => 'site_timezone', 'id' => $site->id]],
      'warnings' => [],
      'errors' => [],
    ]);
  }

  /**
   * Site SEO defaults are the fallback title, description and keywords every
   * public page inherits when its own page translation has no override. The
   * branding endpoint deliberately does not carry them -- they are metadata,
   * not brand presentation -- so until now they were panel-only, and a tool
   * could build an entire site whose head metadata it could not touch.
   */
  public function updateSeoDefaults(Request $request, Site $site): JsonResponse
  {
    $fields = SiteSettingsFields::SEO_LENGTHS;

    foreach (array_keys($fields) as $column) {
      if (! Schema::hasColumn('wbcms_sites', $column)) {
        return $this->validationError([
          ['path' => 'site.'.$column, 'message' => 'Site SEO defaults are not available until the latest site schema has been applied.'],
        ]);
      }
    }

    $payload = $request->json()->all();
    $unknown = array_diff(array_keys($payload), array_keys($fields));

    if ($unknown !== []) {
      return $this->validationError(collect($unknown)
        ->map(fn (string $field) => ['path' => $field, 'message' => 'This endpoint only writes seo_title, seo_description, and seo_keywords.'])
        ->values()
        ->all());
    }

    if ($payload === []) {
      return $this->validationError([
        ['path' => 'site.seo', 'message' => 'Provide at least one of seo_title, seo_description, or seo_keywords (send null to clear one).'],
      ]);
    }

    $validator = Validator::make($payload, SiteSettingsFields::seoRules());

    if ($validator->fails()) {
      return $this->validationError(collect($validator->errors()->toArray())
        ->map(fn (array $messages, string $field) => ['path' => $field, 'message' => $messages[0] ?? 'Invalid value.'])
        ->values()
        ->all());
    }

    $updates = [];

    foreach (array_keys($fields) as $field) {
      if (array_key_exists($field, $payload)) {
        $value = trim((string) $payload[$field]);
        $updates[$field] = SiteSettingsFields::blankToNull($value);
      }
    }

    app(SaveSite::class)->execute($updates, $site);

    return response()->json([
      'ok' => true,
      'site' => $this->presenter->site($site->fresh(['locales'])),
      'writes' => [['type' => 'site_seo_defaults', 'id' => $site->id]],
      'warnings' => [],
      'errors' => [],
    ]);
  }

  /**
   * Where contact form submissions are mailed. The API could already assemble
   * a working contact form and had no way to say who receives it, so every
   * API-built form needed a panel visit before it did anything useful.
   */
  public function updateContactRecipient(Request $request, Site $site): JsonResponse
  {
    if (! Schema::hasColumn('wbcms_sites', 'contact_recipient_email')) {
      return $this->validationError([
        ['path' => 'site.contact_recipient_email', 'message' => 'The site contact recipient is not available until the latest site schema has been applied.'],
      ]);
    }

    if (! $request->has('contact_recipient_email')) {
      return $this->validationError([
        ['path' => 'contact_recipient_email', 'message' => 'Provide contact_recipient_email (send an empty value to fall back to the system recipient).'],
      ]);
    }

    $validator = Validator::make($request->json()->all(), [
      'contact_recipient_email' => SiteSettingsFields::CONTACT_RECIPIENT_RULES,
    ]);

    if ($validator->fails()) {
      return $this->validationError([
        ['path' => 'contact_recipient_email', 'message' => $validator->errors()->first('contact_recipient_email')],
      ]);
    }

    $value = trim((string) $validator->validated()['contact_recipient_email']);

    app(SaveSite::class)->execute(['contact_recipient_email' => $value !== '' ? $value : null], $site);

    return response()->json([
      'ok' => true,
      'site' => $this->presenter->site($site->fresh(['locales'])),
      'writes' => [['type' => 'site_contact_recipient', 'id' => $site->id]],
      'warnings' => [],
      'errors' => [],
    ]);
  }

  /**
   * Which locales a site publishes in. A page translation cannot be saved for
   * a locale the site has not enabled, so without this a tool could create
   * locales globally and still never use them on a site.
   *
   * This is stricter than the admin form in one way: it refuses to detach a
   * locale that still has page translations. The form lets a human do that
   * knowingly; an unattended tool would just orphan the content.
   */
  public function updateLocales(Request $request, Site $site): JsonResponse
  {
    $validator = Validator::make($request->json()->all(), [
      'locale_ids' => ['required', 'array', 'min:1'],
      'locale_ids.*' => ['integer', Rule::exists(Locale::class, 'id')],
    ]);

    if ($validator->fails()) {
      return $this->validationError(collect($validator->errors()->toArray())
        ->map(fn (array $messages, string $field) => ['path' => $field, 'message' => $messages[0] ?? 'Invalid value.'])
        ->values()
        ->all());
    }

    try {
      app(SaveSite::class)->execute([], $site, $validator->validated()['locale_ids'], SiteLocaleSelection::Automated);
    } catch (ValidationException $exception) {
      return $this->validationError(collect($exception->errors())->flatMap(fn ($messages, $field) => collect($messages)->map(fn ($message) => ['path' => $field, 'message' => $message]))->values()->all());
    }

    return response()->json([
      'ok' => true,
      'site' => $this->presenter->site($site->fresh(['locales'])),
      'writes' => [['type' => 'site_locales', 'id' => $site->id]],
      'warnings' => [],
      'errors' => [],
    ]);
  }

  public function updateCustomHead(Request $request, Site $site): JsonResponse
  {
    if (! Schema::hasColumn('wbcms_sites', 'custom_head_html')) {
      return $this->validationError([
        ['path' => 'site.custom_head_html', 'message' => 'Custom head HTML is not available until the latest site schema has been applied.'],
      ]);
    }

    if (! $request->has('custom_head_html')) {
      return $this->validationError([
        ['path' => 'custom_head_html', 'message' => 'Provide custom_head_html (send an empty value to clear it).'],
      ]);
    }

    $validator = Validator::make($request->all(), [
      // Raw operator-authored markup for the public <head> (verification meta, SEO,
      // analytics). Nullable/empty clears it. Capped so a single site cannot store an
      // unbounded blob; TEXT holds ~64 KB.
      'custom_head_html' => SiteSettingsFields::CUSTOM_HEAD_RULES,
    ]);

    if ($validator->fails()) {
      return $this->validationError([
        ['path' => 'custom_head_html', 'message' => $validator->errors()->first('custom_head_html')],
      ]);
    }

    $value = $validator->validated()['custom_head_html'] ?? null;
    $value = SiteSettingsFields::blankToNull($value);

    app(SaveSite::class)->execute(['custom_head_html' => $value], $site);

    return response()->json([
      'ok' => true,
      'site' => $this->presenter->site($site->fresh(['locales'])),
      'writes' => [['type' => 'site_custom_head_html', 'id' => $site->id]],
      'warnings' => [],
      'errors' => [],
    ]);
  }

  public function updateBranding(Request $request, Site $site): JsonResponse
  {
    if (! Schema::hasColumn('wbcms_sites', 'favicon_media_id') || ! Schema::hasColumn('wbcms_sites', 'social_image_media_id')) {
      return $this->validationError([
        ['path' => 'site.branding', 'message' => 'Site branding media fields are not available until the latest site schema has been applied.'],
      ]);
    }

    $validator = Validator::make($request->all(), [
      'display_name' => ['sometimes', 'nullable', 'string', 'max:255'],
      'tagline' => ['sometimes', 'nullable', 'string', 'max:255'],
      'dark_favicon_media_id' => BrandMedia::selectionRules($request->attributes->get('cms_api_user')),
      'favicon_media_id' => ['sometimes', 'nullable', 'integer', Rule::exists(Media::class, 'id')],
      'social_image_media_id' => ['sometimes', 'nullable', 'integer', Rule::exists(Media::class, 'id')],
      'brand_accent' => ['sometimes', 'nullable', 'string', 'max:7'],
      'brand_accent_secondary' => ['sometimes', 'nullable', 'string', 'max:7'],
      'brand_surface' => ['sometimes', 'nullable', 'string', 'max:7'],
      'brand_text' => ['sometimes', 'nullable', 'string', 'max:7'],
      'brand_font_heading' => ['sometimes', 'nullable', 'string', 'max:180'],
      'brand_font_body' => ['sometimes', 'nullable', 'string', 'max:180'],
    ]);

    if ($validator->fails()) {
      return $this->validationError(collect($validator->errors()->toArray())
        ->map(fn (array $messages, string $field) => [
          'path' => $field,
          'message' => $messages[0] ?? 'Invalid value.',
        ])
        ->values()
        ->all());
    }

    $data = $validator->validated();

    foreach (['favicon_media_id' => 'Favicon', 'social_image_media_id' => 'Social image'] as $field => $label) {
      if (! array_key_exists($field, $data) || $data[$field] === null) {
        continue;
      }

      $media = Media::query()->find((int) $data[$field]);

      if (! $media?->isImage()) {
        return $this->validationError([
          ['path' => $field, 'message' => $label.' media must be an image from Media.'],
        ]);
      }
    }

    foreach (['brand_accent', 'brand_accent_secondary', 'brand_surface', 'brand_text'] as $field) {
      if (! array_key_exists($field, $data) || $data[$field] === null || $data[$field] === '') {
        continue;
      }

      $colour = BrandPalette::normalizeColour($data[$field]);

      if ($colour === null) {
        return $this->validationError([
          ['path' => $field, 'message' => 'Brand colour must be a hex value such as #6a0f25.'],
        ]);
      }

      $data[$field] = $colour;
    }

    foreach (['brand_font_heading', 'brand_font_body'] as $field) {
      if (! array_key_exists($field, $data) || $data[$field] === null || $data[$field] === '') {
        continue;
      }

      $stack = BrandPalette::normalizeFontStack($data[$field]);

      if ($stack === null) {
        return $this->validationError([
          ['path' => $field, 'message' => 'Font stack may only contain font names, quotes and commas.'],
        ]);
      }

      $data[$field] = $stack;
    }

    if ($data === []) {
      return $this->validationError([
        ['path' => 'site.branding', 'message' => 'Provide at least one site branding field.'],
      ]);
    }

    app(SaveSite::class)->execute($data, $site);

    return response()->json([
      'ok' => true,
      'site' => $this->presenter->site($site->fresh(['locales', 'faviconMedia', 'darkFaviconMedia', 'socialImageMedia'])),
      'writes' => [['type' => 'site_branding', 'id' => $site->id]],
      'warnings' => [],
      'errors' => [],
    ]);
  }

  public function showAsset(Site $site, string $type): JsonResponse
  {
    return response()->json([
      'ok' => true,
      'site' => $this->presenter->site($site->fresh(['locales'])),
      'asset' => $this->apiAsset($this->siteAssets->read($site, $this->normalizeAssetType($type))),
      'warnings' => [],
      'errors' => [],
    ]);
  }

  public function fonts(Request $request, Site $site): JsonResponse
  {
    app(SiteAssetPolicy::class)->api($request, $site);

    return response()->json(['ok' => true, 'fonts' => app(SiteFontStore::class)->all($site)]);
  }

  public function uploadFont(SiteFontRequest $request, Site $site): JsonResponse
  {
    app(SiteAssetPolicy::class)->api($request, $site);
    try {
      $font = app(SiteFontStore::class)->upload($site, $request->file('file'));
    } catch (RuntimeException $exception) {
      return $this->validationError([['path' => 'file', 'message' => $exception->getMessage()]]);
    }

    return response()->json(['ok' => true, 'font' => $font], 201);
  }

  public function deleteFont(SiteFontDeleteRequest $request, Site $site, string $font): JsonResponse
  {
    app(SiteAssetPolicy::class)->api($request, $site);
    try {
      app(DeleteSiteFont::class)->execute($site, $font, $request->validated('expected_checksum'));
    } catch (HttpException $exception) {
      throw $exception;
    } catch (RuntimeException $exception) {
      return $this->validationError([['path' => 'font', 'message' => $exception->getMessage()]]);
    }

    return response()->json(['ok' => true]);
  }

  public function assetHistory(Request $request, Site $site, string $type): JsonResponse
  {
    app(SiteAssetPolicy::class)->api($request, $site);
    $type = $this->normalizeAssetType($type);
    $all = collect($this->siteAssets->revisions($site, $type));
    $page = max(1, $request->integer('page', 1));

    return response()->json(['ok' => true, 'revisions' => $all->forPage($page, 20)->values(), 'pagination' => ['page' => $page, 'per_page' => 20, 'total' => $all->count()]]);
  }

  public function deleteAssetHistory(SiteAssetHistoryDeleteRequest $request, Site $site, string $type): JsonResponse
  {
    try {
      $count = app(DeleteSiteAssetHistory::class)->execute($site, $this->normalizeAssetType($type), $request->validated('revision_ids'));
    } catch (HttpException $exception) {
      throw $exception;
    } catch (RuntimeException $exception) {
      return $this->validationError([['path' => 'revision_ids', 'message' => $exception->getMessage()]]);
    }

    return response()->json(['ok' => true, 'deleted' => $count]);
  }

  public function assetRevision(Request $request, Site $site, string $type, string $revision): JsonResponse
  {
    app(SiteAssetPolicy::class)->api($request, $site);
    try {
      $snapshot = $this->siteAssets->revision($site, $this->normalizeAssetType($type), $revision);
    } catch (HttpException $exception) {
      throw $exception;
    } catch (RuntimeException $exception) {
      return $this->validationError([['path' => 'revision', 'message' => $exception->getMessage()]]);
    }

    return response()->json(['ok' => true, 'revision' => $snapshot]);
  }

  public function restoreAsset(SiteAssetRestoreRequest $request, Site $site, string $type, string $revision): JsonResponse
  {
    app(SiteAssetPolicy::class)->api($request, $site);
    try {
      $asset = $this->siteAssets->restore($site, $this->normalizeAssetType($type), $revision, $request->validated('expected_checksum'));
    } catch (HttpException $exception) {
      throw $exception;
    } catch (RuntimeException $exception) {
      return $this->validationError([['path' => 'revision', 'message' => $exception->getMessage()]]);
    }

    return response()->json(['ok' => true, 'asset' => $this->apiAsset($asset)]);
  }

  public function updateAsset(Request $request, Site $site, string $type): JsonResponse
  {
    $type = $this->normalizeAssetType($type);

    $validator = Validator::make($request->all(), [
      'contents' => ['present', 'nullable', 'string', 'max:300000'],
      'expected_checksum' => ['nullable', 'string', 'size:64'],
    ]);

    if ($validator->fails()) {
      return $this->validationError(collect($validator->errors()->toArray())
        ->map(fn (array $messages, string $field) => [
          'path' => $field,
          'message' => $messages[0] ?? 'Invalid value.',
        ])
        ->values()
        ->all());
    }

    $data = $validator->validated();

    try {
      $asset = $this->siteAssets->write(
        $site,
        $type,
        (string) ($data['contents'] ?? ''),
        $data['expected_checksum'] ?? null
      );
    } catch (SiteAssetWriteException $exception) {
      return response()->json([
        'ok' => false,
        'asset' => [
          'type' => $type,
          'readiness' => $exception->readiness,
        ],
        'warnings' => [],
        'errors' => [
          ['path' => 'asset.write', 'message' => $exception->getMessage()],
        ],
      ], 422);
    } catch (RuntimeException $exception) {
      return $this->validationError([
        ['path' => 'expected_checksum', 'message' => $exception->getMessage()],
      ]);
    }

    return response()->json([
      'ok' => true,
      'site' => $this->presenter->site($site->fresh(['locales'])),
      'asset' => $this->apiAsset($asset),
      'writes' => [['type' => 'site_asset_'.$type, 'id' => $site->id]],
      'warnings' => [],
      'errors' => [],
    ]);
  }

  public function syncPageLayoutSlots(Page $page): JsonResponse
  {
    $result = $this->slotSyncer->syncMissingSlots($page, source: 'internal-content-api');
    $before = $result['before_count'];
    $added = $result['added_count'];
    $page = $page->fresh(['site.locales', 'translations.locale', 'slots.slotType', 'slots.sharedSlot']);

    return response()->json([
      'ok' => true,
      'page' => $this->presenter->page($page),
      'added_count' => $added,
      'before_count' => $before,
      'after_count' => $page->slots->count(),
      'writes' => $added > 0 ? [['type' => 'page_layout_slots_sync', 'id' => $page->id]] : [],
      'warnings' => [],
      'errors' => [],
    ]);
  }

  private function validationError(array $errors): JsonResponse
  {
    return response()->json([
      'ok' => false,
      'warnings' => [],
      'errors' => $errors,
    ], 422);
  }

  private function normalizeAssetType(string $type): string
  {
    if (in_array($type, SiteAssetStore::TYPES, true)) {
      return $type;
    }

    throw new HttpResponseException($this->validationError([
      ['path' => 'type', 'message' => 'Site asset type must be one of: '.implode(', ', SiteAssetStore::TYPES).'.'],
    ]));
  }

  private function apiAsset(array $asset): array
  {
    unset($asset['absolute_path']);

    $asset['guidance'] = $asset['type'] === SiteAssetStore::TYPE_CSS
      ? [
        'mode_aware_css' => 'Site CSS should be token-first and mode-aware. Prefer WebBlocks UI/CMS public theme custom properties and inherited wb-* component styles over hard-coded light or dark colors.',
        'mode_aware_contract' => [
          'Keep page, surface, text, muted text, border, and accent roles connected to --wb-public-* tokens.',
          'When brand colors are required, map them through semantic site variables and provide dark-mode values under html[data-mode="dark"] body[data-wb-public-theme].',
          'Use Kontakt-style native WebBlocks UI blocks such as wb-card, wb-input, wb-textarea, and wb-btn as the reference behavior for mode-aware custom CSS.',
        ],
        'avoid' => [
          'Do not hard-code page-wide light backgrounds, dark text, white cards, or one-off dark-mode override palettes unless the design truly cannot use existing public theme tokens.',
          'Do not solve block content or media fields with CSS when native CMS block settings or Media Library relationships exist.',
        ],
        'preferred' => [
          'Use native block structure and settings first.',
          'Use site.css for narrow layout refinements, token mapping, and site-specific composition.',
          'When custom colors are unavoidable, define semantic custom properties with both light and dark values tied to the active mode selectors or public theme tokens.',
        ],
      ]
      : [
        'site_js' => 'Site JS should enhance existing CMS-rendered markup and must not replace native block behavior or duplicate WebBlocks UI mode controls.',
      ];

    if ($asset['type'] === SiteAssetStore::TYPE_CSS) {
      $asset['analysis'] = [
        'mode_awareness' => $this->analyzeCssModeAwareness((string) ($asset['contents'] ?? '')),
      ];
    }

    return $asset;
  }

  private const CSS_LITERAL_COLOR = '(?:\#[0-9a-fA-F]{3,8}|rgba?\(|hsla?\()';

  private const CSS_BACKGROUND_DECLARATION = 'background(?:-color)?\s*:\s*'.self::CSS_LITERAL_COLOR;

  private const CSS_TEXT_COLOR_DECLARATION = '(?<![\w-])color\s*:\s*'.self::CSS_LITERAL_COLOR;

  /**
   * These checks are about page-wide paint, so the selector token has to be the
   * last compound of its selector: `body { background: #fff }` repaints the
   * page, `body .promo { background: #fff }` paints one element. The token also
   * has to end where the name ends -- `.wb-card-title` is not `.wb-card`, and
   * `.wb-public-body` is not `body`, which is what used to report a purely
   * local rule as a page-wide anti-pattern.
   */
  private function pageWideSelectorPattern(string $token, string $declaration): string
  {
    $compoundTail = '(?![\w-])(?:\.[\w-]+)*(?:\[[^\]]*\])*(?::{1,2}[\w-]+(?:\([^()]*\))?)*';

    return '/'.$token.$compoundTail.'\s*(?:,[^{}]*)?\{[^{}]*'.$declaration.'/is';
  }

  private function analyzeCssModeAwareness(string $contents): array
  {
    // Comments are documentation, not paint. A site.css that explains itself --
    // "WebBlocks UI declares .wb-slider-text-light { color: #fff }, which is why
    // this rule exists" -- was reported as carrying a literal color, so the more
    // carefully an author documented a token-only stylesheet the more likely it
    // was to warn. A dark-mode scope named only in a comment used to count as
    // present too, which hid the warning it should have raised.
    $css = trim((string) preg_replace('#/\*.*?\*/#s', ' ', $contents));
    $recommendedTokens = [
      '--wb-public-page-bg',
      '--wb-public-surface',
      '--wb-public-surface-muted',
      '--wb-public-text',
      '--wb-public-muted',
      '--wb-public-border',
      '--wb-public-accent',
    ];

    if ($css === '') {
      return [
        'status' => 'pass',
        'warnings' => [],
        'anti_patterns' => [],
        'signals' => [
          'literal_color_declarations' => 0,
          'uses_public_theme_tokens' => false,
          'has_dark_mode_scope' => false,
        ],
        'recommended_tokens' => $recommendedTokens,
      ];
    }

    preg_match_all('/(?<![\w-])(?:background(?:-color)?|color)\s*:\s*'.self::CSS_LITERAL_COLOR.'/i', $css, $literalColorMatches);

    $warnings = [];
    $antiPatterns = [];
    $literalColorCount = count($literalColorMatches[0] ?? []);
    $usesPublicTokens = str_contains($css, '--wb-public-');
    $hasDarkModeScope = preg_match('/html\s*\[\s*data-mode\s*=\s*["\']dark["\']\s*\]|@media\s*\(\s*prefers-color-scheme\s*:\s*dark\s*\)/i', $css) === 1;

    $pageWideChecks = [
      'body_theme_background' => [
        $this->pageWideSelectorPattern('(?<![\w.#-])body', self::CSS_BACKGROUND_DECLARATION),
        'Body/public-theme selectors set literal background colors; map page background through --wb-public-page-bg or a semantic site variable.',
      ],
      'body_theme_color' => [
        $this->pageWideSelectorPattern('(?<![\w.#-])body', self::CSS_TEXT_COLOR_DECLARATION),
        'Body/public-theme selectors set literal text colors; map page text through --wb-public-text or a semantic site variable.',
      ],
      'main_background' => [
        $this->pageWideSelectorPattern('(?<![\w.#-])\#main-content', self::CSS_BACKGROUND_DECLARATION),
        '#main-content sets a literal background; use --wb-public-page-bg or a semantic site page background variable.',
      ],
      'section_background' => [
        $this->pageWideSelectorPattern('\.wb-section', self::CSS_BACKGROUND_DECLARATION),
        '.wb-section sets a literal background; native public sections should inherit public theme surface/page tokens unless the override is paired with dark-mode values.',
      ],
      'card_background' => [
        $this->pageWideSelectorPattern('\.wb-card', self::CSS_BACKGROUND_DECLARATION),
        '.wb-card sets a literal background; card-like native blocks should usually keep WebBlocks UI surface tokens.',
      ],
    ];

    foreach ($pageWideChecks as $key => [$pattern, $message]) {
      if (preg_match($pattern, $css) === 1) {
        $antiPatterns[] = $key;
        $warnings[] = $message;
      }
    }

    if ($literalColorCount > 0 && ! $usesPublicTokens) {
      $warnings[] = 'CSS uses literal color declarations but no --wb-public-* tokens; this often freezes Light/Dark/Auto mode behavior.';
    }

    if ($literalColorCount > 0 && ! $hasDarkModeScope) {
      $warnings[] = 'CSS contains literal colors without an explicit dark-mode scope such as html[data-mode="dark"] body[data-wb-public-theme].';
    }

    return [
      'status' => $warnings === [] ? 'pass' : 'warning',
      'warnings' => array_values(array_unique($warnings)),
      'anti_patterns' => array_values(array_unique($antiPatterns)),
      'signals' => [
        'literal_color_declarations' => $literalColorCount,
        'uses_public_theme_tokens' => $usesPublicTokens,
        'has_dark_mode_scope' => $hasDarkModeScope,
      ],
      'recommended_tokens' => $recommendedTokens,
    ];
  }
}

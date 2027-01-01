<?php

namespace WebBlocks\Cms\Http\Controllers\InternalContentApi;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use WebBlocks\Cms\Http\Requests\InternalContentApi\BatchUpdateBlockContentRequest;
use WebBlocks\Cms\Http\Requests\NoteRequest;
use WebBlocks\Cms\Models\CmsApiToken;
use WebBlocks\Cms\Models\CommentEntry;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenAuthenticator;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenCapabilities;
use WebBlocks\Cms\Support\InternalContentApi\InternalApiRateLimit;
use WebBlocks\Cms\Support\InternalContentApi\NativeManagementOperations;
use WebBlocks\Cms\Support\Media\MediaSearchMode;
use WebBlocks\Cms\Support\Plugins\PluginApiDiscoveryRegistrar;
use WebBlocks\Cms\Support\System\MaintenanceCleanup;
use WebBlocks\Cms\Support\WebBlocks;

class InternalApiDiscoveryController extends Controller
{
  public function __construct(
    private readonly CmsApiTokenAuthenticator $authenticator,
    private readonly CmsApiTokenCapabilities $capabilities,
    private readonly PluginApiDiscoveryRegistrar $pluginDiscovery,
  ) {}

  public function index(Request $request): JsonResponse
  {
    $token = $this->authenticateOptional($request);

    if (! $token) {
      return response()->json([
        'product' => WebBlocks::NAME,
        'api_version' => '1',
        'authenticated' => false,
        'message' => 'Authenticate with a CMS API Bearer token to receive API discovery links.',
        '_links' => [
          'self' => '/webadmin/api',
        ],
      ]);
    }

    return response()->json([
      'product' => WebBlocks::NAME,
      'cms_version' => WebBlocks::version(),
      'product_version' => WebBlocks::version(),
      'api_version' => '1',
      'authenticated' => true,
      'token' => $this->capabilities->publicDescription($token),
      'recommended_next_steps' => [
        'Read GET /webadmin/api/inventory first. It is the per-block design and authoring contract: what each shipped block can look like, which fields stay CMS-editable, and which visual results need a capability-gap report instead of raw HTML.',
        'Read the OpenAPI schema, AI guide, content contract, and examples.',
        'For a translation pass or many existing-block field changes, use PATCH /webadmin/api/pages/{page}/blocks with updates: [{block_id, patch}] (at most 500 entries). This atomic batch keeps complete pre-change and final owner versions without a full-page revision per patch. Single-block PATCH requests remain independent operations.',
        'Validate content plans with POST /webadmin/api/content/validate before apply.',
        'Brand blocks accept top-level dark_logo_media_id for the dark theme. Content plans accept top-level mobile_media_id on blocks that support a mobile image. For cookie-settings, use variant on the block or settings.variant. If a page-owned block in a plan sends both, settings.variant takes precedence.',
        'Apply only after explicit user approval.',
        'Promote staged updates or publish only with explicit content.publish capability; page publishing does not publish draft blocks unless include_page_owned_blocks is true.',
        'Return a page to draft with POST /webadmin/api/pages/{page}/restore-draft (content.publish and X-WebBlocks-Confirm: 1), preserving content and block states.',
        'Take a page off the public site with POST /webadmin/api/pages/{page}/archive (content.publish). Archiving returns the page as 404 to visitors and drops its page-linked menu items from public menus; publish the page again to bring it back.',
        'For published-page staged updates, read GET /webadmin/api/pages/{staged_page}; follow page._actions.promote and do not call page publish on the staged page.',
        'Preview draft, in-review, published, and staged pages by fetching GET /webadmin/pages/{page}/preview with an authenticated admin browser session or an Authorization Bearer token that has content.read. This is the canonical HTML preview URL, not a JSON API endpoint.',
        'For allowlisted admin visual QA, use GET /webadmin/api/admin-render/system-updates with admin.render. The JSON response includes the rendered admin HTML; append ?format=html to receive text/html directly for local screenshot capture.',
        'Use navigation endpoints to create, update, hide, reorder, or delete menu items. Create, update, visibility, and reorder require navigation.write; delete requires explicit navigation.delete. To translate a menu label, PATCH the item with locale plus label; a non-default locale writes a locale-keyed translation row and leaves the canonical title untouched.',
        'Use GET /webadmin/api/locale-options to choose a standard locale_option, GET /webadmin/api/locales to inspect install locales, POST /webadmin/api/locales to create a locale, and PATCH /webadmin/api/locales/{locale} to update locale code, name, enabled state, or default status. Locale writes require site-settings.write.',
        'Use GET /webadmin/api/media with media.read, POST /webadmin/api/media with media.upload, POST /webadmin/api/media/fetch with media.upload for a single approved public file URL, PATCH /webadmin/api/media/{media} with media.write, POST /webadmin/api/media/{media}/replace with media.replace, POST /webadmin/api/media/{media}/move with media.move, and DELETE /webadmin/api/media/{media} with media.delete for Media Library work.',
        'For public site favicon and social image changes, upload or discover Media Library images, then use PATCH /webadmin/api/sites/{site}/branding with site-settings.write. Do not replace CMS product assets under /cms/brand.',
        'Use GET/PUT /webadmin/api/sites/{site}/assets/{css|js} with site-assets.read/write for canonical physical site.css and site.js edits; inspect readiness before writes and include expected_checksum on writes.',
        'When editing site.css, keep public page designs mode-aware: prefer WebBlocks UI/CMS public theme tokens and native wb-* component styles over hard-coded light or dark colors.',
        'When assigning block icons, read `GET /webadmin/api/icon-catalog?context=content` and use only returned slugs. Do not guess icon names; unknown or inactive icons are rejected by content validation or skipped by public rendering.',
        'Use PATCH /webadmin/api/blocks/{block} for supported existing block fields such as brand logo media; Shared Slot source blocks also require shared-slots.write.',
        'Notes are installation-wide and require a personal API token with notes.read, notes.write or notes.delete. Site scoping does not limit Notes. Notes visibility and ownership are checked separately.',
        'Use GET /webadmin/api/engagement/comments and GET /webadmin/api/engagement/ratings with engagement.read to analyze public feedback. Use PATCH /webadmin/api/engagement/comments/{comment} with engagement.moderate to approve, reject, hide, or mark comments as spam.',
        'System updates affect the entire installation. Obtain explicit operator approval for the exact target version and checksum, then use system-updates.run with a stable idempotency_key. Only installation-wide system tokens owned by an active system administrator can use these endpoints. Personal, site-scoped and public demo credentials are excluded. Use execution=background for the native detached worker and receipt-scoped progress. The legacy default remains synchronous; after a connection loss repeat the identical request/key or read the operation, never automatically submit a new key. Maintenance can temporarily return 503. A requires_attention result requires operator recovery; it is not proof of failure or rollback.',
        'GET /webadmin/api/extensions/residuals lists retained data. POST /webadmin/api/extensions/{id}/removal-plans returns a five-minute read-only preview. Both require extensions.residuals.read and an installation-wide system token from an active Super admin. Permanent removal is disabled by default. The separate maintenance pilot requires extensions.residuals.erase and extensions.residuals.read. POST /webadmin/api/extension-removal-plans/{id} before explicit confirmation and execution.',
        'Use plugin lifecycle endpoints only with explicit plugin capabilities: plugins.install uploads a plugin ZIP, plugins.manage enables/disables, plugins.setup runs plugin migrations, and plugins.uninstall removes disabled manually uploaded plugins without dropping plugin-owned tables.',
        'Use GET /webadmin/api/applications with applications.read to discover database-registered Embedded Applications and read each application settings schema before placing an Application Block. Registry writes require applications.write; deletion requires applications.delete. Manage host-owned executable CSS/JS under /sites/{site}/applications/{application}/assets so application code does not have to be merged into global site.css/site.js.',
        'Native management operations are opt-in and require an installation-wide system token owned by an active Super admin. Read the management request shapes in OpenAPI. Mail configuration/readiness/test, definitions, dynamic authoring, automatic pages, site lifecycle/transfers and jobs each have separate explicit capabilities. Confirm dangerous actions with X-WebBlocks-Confirm: 1 and retain the native dry-run, version/digest, step and recovery contracts. User/role/API key administration, sign-in/2FA/account recovery, scheduler credential rotation remain panel-only. Full backup recovery is a separate checksum/confirmation-protected backups.restore operation. AI-generated Trusted HTML content remains forbidden; authorized native lifecycle operations may preserve existing HTML.',
        ...$this->pluginDiscovery->guidance(),
        'Use JSON requests with Authorization, Accept, and Content-Type headers.',
      ],
      'workflows' => $this->workflows($token),
      '_links' => $this->links(),
    ]);
  }

  public function openapi(): JsonResponse
  {
    $rateLimits = InternalApiRateLimit::budgets();

    return response()->json([
      'openapi' => '3.1.0',
      'info' => [
        'title' => 'WebBlocks CMS Content API',
        'version' => '1',
      ],
      'servers' => [
        ['url' => '/webadmin/api'],
      ],
      'components' => [
        'securitySchemes' => [
          'BearerToken' => [
            'type' => 'http',
            'scheme' => 'bearer',
          ],
        ],
      ],
      'security' => [
        ['BearerToken' => []],
      ],
      'x-rate-limit' => [
        'requests_per_minute' => $rateLimits['per_minute'],
        'ip_requests_per_minute' => $rateLimits['ip_per_minute'],
        'scope' => 'client IP and bearer token, plus an independent client IP backstop',
        'exceeded_status' => 429,
        'note' => 'Hosting or CDN layers in front of the site may enforce a lower limit than this one. Back off on 429 and honour Retry-After.',
      ],
      'paths' => array_replace_recursive($this->openApiPaths(), NativeManagementOperations::paths()),
    ]);
  }

  public function aiGuide(): JsonResponse
  {
    $rateLimits = InternalApiRateLimit::budgets();

    return response()->json([
      'product' => WebBlocks::NAME,
      'format' => 'markdown',
      'content' => implode("\n\n", [
        '# WebBlocks CMS AI/API Guide',
        'For retained extension data, use extensions.residuals.read with an installation-wide system token. GET /webadmin/api/extensions/residuals lists installation IDs. POST /webadmin/api/extensions/{id}/removal-plans only previews resources. Never treat this response as permission to erase data.',
        'Use the CMS API base URL `/webadmin/api` with a CMS API Bearer token. The first call should be `GET /webadmin/api`.',
        'Read `GET /webadmin/api/inventory` before proposing or applying any page design. It is the per-block authoring contract: what each shipped block renders, which fields stay CMS-editable, and which visual results are not expressible yet.',
        'AI content authoring cannot create Trusted HTML or rewrite its contents: direct HTML payloads return 422 and block_type_not_api_writable. Use structured CMS blocks and report a genuine capability gap. Existing HTML remains readable; authorized native copy, assignment, ordering, staging, publication, deletion, transfer and full backup recovery use their own operation permissions and preserve the applicable native safety contracts. Do not manufacture an archive to bypass the content-authoring restriction.',
        "Send every request with:\n\n```http\nAuthorization: Bearer <token>\nAccept: application/json\nContent-Type: application/json\n```",
        'Do not use browser automation or admin UI clicks for content API work. Follow discovery, then OpenAPI/content-contract/examples, then validate, then apply after explicit user approval.',
        'Content writes use JSON-only API responses. Missing, invalid, or insufficient tokens return JSON `401` or `403`; invalid payloads return JSON `422` with discovery and documentation links.',
        'For many existing-block or multilingual edits on one page, prefer PATCH /webadmin/api/pages/{page}/blocks with updates: [{block_id, patch}]. Each patch has the same safe fields and locale rules as PATCH /blocks/{block}. Send at most 500 patches per request; the same block can appear in several languages. The batch is atomic and captures only complete pre-change and final owner states, never one full-page revision per patch. Shared Slot source pages also require shared-slots.write. Independent HTTP requests remain separate operations; use content validate/apply for creating or replacing block trees.',
        'Content plans reject fields the API does not understand. A plan carrying an unsupported key fails with `422` and code `unsupported_plan_fields`, and the error path names each one. The accepted key set is scoped to the plan `mode`, so a key that belongs to one mode is still rejected in another. Do not send extra fields alongside a valid plan: a rejected plan writes nothing at all.',
        "Page identity and page-level SEO live on the page translation row, not in the content plan. `POST /webadmin/api/content/apply` writes one translation for one locale when it creates the page and never touches it again; everything after that goes through `/webadmin/api/pages/{page}/translations` with `content.apply`:\n\n- `GET /webadmin/api/pages/{page}/translations` lists every translation with `name`, `slug`, `path`, `seo_title`, `seo_description`, `seo_keywords`, `list_excerpt`, `og_title`, `og_description`, and `og_image_media_id`.\n- `POST /webadmin/api/pages/{page}/translations/{locale}` adds a locale (code or ID) that the site already has enabled. Only `name` is required; omit `slug` and `path` to derive both from it.\n- `PATCH /webadmin/api/pages/{page}/translations/{translation}` writes only the fields it carries, so set `seo_description` without resending page identity. Send `null` to clear an optional field.\n\nSlug and path always move together: sending `path` re-derives the slug from its last segment, and sending `slug` alone moves the page to `/{slug}`. Renaming the default-locale translation renames the page itself. Do not try to set SEO through `page.seo_title` in a content plan; that key is rejected.",
        'Render a page before reporting it finished. `GET /webadmin/api/pages/{page}/render` requires `content.read` and renders it the way the browser admin preview does: draft blocks included, noindex, never through the public route. Add `?format=html` for the markup itself and `?locale=de` to render a specific translation; without it you get the site default locale. `GET /webadmin/pages/{page}/preview` accepts the same Bearer token and supports a locale code for an enabled site language with a page translation; omitting it retains the default translation. Content apply reports what was stored, which is not the same as what renders.',
        'Site-wide SEO defaults, which every page inherits unless its own translation overrides them, use `PATCH /webadmin/api/sites/{site}/seo` with `seo_title`, `seo_description`, or `seo_keywords` and `site-settings.write`. It is partial and `null` clears a field. This is separate from page-level SEO above and from `PATCH /webadmin/api/sites/{site}/head`, which injects raw head markup.',
        'Read GET /webadmin/api/sites/{site}/notifications and use PATCH with site-settings.write to set notification_mode (full or alert_only), notification_frequency (immediate, batched or daily), batch_minutes (1–60), daily_summary and summary_hour (0–23, site timezone). The policy covers contact forms and participating plugins. alert_only excludes visitor data from bodies, subjects, Reply-To, custom headers and attachments. Batched/daily delivery requires the Laravel scheduler. Daily summaries only carry counts and authenticated inbox links.',
        'A contact form does nothing until its recipient is set. After building one, use `PATCH /webadmin/api/sites/{site}/contact-recipient` with `contact_recipient_email` and `site-settings.write`; an empty value falls back to the install-wide system recipient.',
        'A page translation cannot be saved for a locale the site has not enabled, so adding a language is two steps: create or enable it globally with `POST`/`PATCH /webadmin/api/locales`, then assign it with `PUT /webadmin/api/sites/{site}/locales` and `locale_ids`. That call replaces the whole set and always keeps the default locale. Detaching a locale that still has page translations is refused rather than orphaning them.',
        'To organize uploads, use `GET`/`POST /webadmin/api/media/folders`; creating one requires `media.write`. A name that already exists under the same parent is refused with `media_folder_exists` and the existing folder in the response — reuse that id rather than retrying. Pass `folder_id` when uploading, and move existing media with `POST /webadmin/api/media/{media}/move`.',
        'Shared Slots can be corrected and removed, not only created. `PATCH /webadmin/api/shared-slots/{sharedSlot}` changes `label`, `handle`, `slot`, `layout`, or `is_active` with `shared-slots.write`. `DELETE` requires the explicit destructive `shared-slots.delete` and refuses to remove a Shared Slot any page slot still references, listing them so they can be detached first with `PUT /webadmin/api/pages/{page}/slots/{slot}/source`. Moving a Shared Slot between sites is browser-admin work and is rejected.',
        'Site domains are managed under `/webadmin/api/sites/{site}/domains`. Reads need `content.read`; adding, updating, and promoting to primary need the explicit `domains.write`; deleting needs the destructive `domains.delete`. The older `/admin-api` prefix still works and carries the same requirements. Domains decide which hostname resolves to which site, so a page-building token should not hold these capabilities.',
        'Navigation item create/update/visibility/reorder operations require `navigation.write`. Navigation item deletion requires explicit `navigation.delete`; child items are never cascaded by delete and must be moved or deleted first. To translate a menu label, `PATCH /webadmin/api/navigation-menus/{navigationMenu}/items/{item}` with `locale` (a non-default locale enabled for the site) and `label`: the value is stored as a locale-keyed translation row, the canonical title stays untouched, and stored translations are exposed as `title_translations` on item reads.',
        'Media uploads require `media.upload`; metadata writes require `media.write`; file replacement requires `media.replace`; folder moves require `media.move`; deletion requires `media.delete`. Destructive operations require explicit capabilities such as `navigation.delete`, `media.replace`, `media.delete`, `pages.delete`, or `content.publish`. Standard page-building tokens should not include upload or destructive capabilities unless the operator explicitly grants them.',
        'Canonical site CSS/JS file edits require explicit `site-assets.read` and `site-assets.write`. Read `GET /webadmin/api/sites/{site}/assets/css`, inspect `asset.readiness`, `asset.guidance`, and `asset.analysis.mode_awareness`, update the returned `contents`, then write with `PUT /webadmin/api/sites/{site}/assets/css` and the returned `expected_checksum` value. The same pattern works for `js`. Hosting permission failures return JSON `422` with `asset.write`; do not invent alternate public paths or database-backed CSS fallbacks.',
        'Embedded Application executable CSS/JS and its single managed HTML entry belong in application-scoped physical assets, not global site.css/site.js. Complete applications should use the package flow: PATCH `/applications/{application}` to increment its version, then POST a multipart ZIP in `package` to `/sites/{site}/applications/{application}/package`. The ZIP must contain root `index.html`; a successful install activates the returned immutable versioned `entry_url`. Use relative URLs inside the package. Installed versions cannot be overwritten. The legacy per-file endpoints remain available for CSS, JS, and one managed HTML entry.',
        'For site.css, use native block settings and WebBlocks UI/CMS public theme tokens first. Avoid hard-coded light backgrounds, dark text, white cards, or separate custom light/dark palettes unless existing tokens cannot express the design. CSS that bypasses public theme tokens can make Light/Dark/Auto mode look mixed. If `asset.analysis.mode_awareness.status` is `warning`, review, report, or fix the listed warnings before considering a migration or new site setup complete.',
        'For public content icons, read `GET /webadmin/api/icon-catalog?context=content` and use only returned slugs. Do not guess icon names from the WebBlocks UI manifest.',
        'For page creation plans, `page.path` is the canonical public Page Translation path and may include section segments such as `/games/fruit-train`. Do not flatten it to `/fruit-train` and do not generate `/p/...`; CMS derives the short slug from the final path segment.',
        "Published page updates use staged pages. The safe flow is:\n\n1. Read `GET /webadmin/api/pages/{source_page}` and reuse any existing draft staged update exposed by the page metadata/actions.\n2. Use `create_staged_update_for_published_page` only when no active staged draft exists; repeated create calls for the same source page return the existing draft staged update instead of creating another page.\n3. Use `replace_staged_page_update` for subsequent content revisions on that staged page.\n4. Render the staged page through `GET /webadmin/api/pages/{staged_page}/render` with `content.read`, adding `?locale=` for a non-default translation. `GET /webadmin/pages/{page}/preview` accepts the same token and an admin browser session; add ?locale= for an enabled site language with a page translation, or omit it for the default translation.\n5. After explicit approval, read `GET /webadmin/api/pages/{staged_page}` and follow page._actions.promote.\n6. Do not use `POST /webadmin/api/pages/{staged_page}/publish` to promote staged content; that endpoint is rejected for staged updates.",
        'POST /webadmin/api/media/{media}/prepare-branding with media.read and purpose logo, logo-large or favicon prepares derived copies without changing the original or selecting it. Image blocks can opt into compact logo copies with settings.image_usage=logo; content remains the default. settings.image_usage=decorative emits empty image alt text while linked images retain an accessible action name. Save branding or block selection through its normal write endpoint.',
        'For site favicon and public brand metadata, upload or discover image media, then use `PATCH /webadmin/api/sites/{site}/branding` with `favicon_media_id`, optional `dark_favicon_media_id`, `social_image_media_id`, `display_name`, or `tagline`. Public site branding must remain visible in the admin Site Branding tab; do not overwrite `/cms/brand/*`, which belongs to the CMS product/admin shell.',
        'For raw markup in the public <head> (site ownership/verification meta tags, SEO tags, analytics or tag-manager snippets), use `PATCH /webadmin/api/sites/{site}/head` with `custom_head_html` and `site-settings.write`. It is emitted verbatim into every public page <head> for that site; send an empty value to clear it. This is the only supported way to inject head markup — do not attempt it through content blocks or site CSS/JS assets.',
        'For a site\'s own timezone (what local wall-clock times like a booking availability window resolve against), use `PATCH /webadmin/api/sites/{site}/timezone` with `timezone` (a standard IANA identifier such as Europe/Berlin) and `site-settings.write`. Send an empty value to fall back to the install-wide system timezone.',
        'For existing structured blocks, do not use HTML fallbacks or invented URL settings to set native fields. Use slider -> slide for composable carousel sections; slide supports Media Library background media and nested content blocks. Discover or upload media, then use `PATCH /webadmin/api/blocks/{block}` for supported fields such as `media_id`, `dark_logo_media_id` (navbar-brand/sidebar-brand), `mobile_media_id` (optional image for screens up to 768px on slide/image/hero/section/card/cta/content_header/link-list-item; null clears), `settings.url`, `settings.target`, `settings.aria_label`, `settings.background_position`, `settings.background_overlay`, and text translations.',
        "Translated block text is written per translation family, and `PATCH /webadmin/api/blocks/{block}` accepts only the fields its family owns. Omit `locale` to use the default. An explicitly supplied unknown or malformed locale returns `422` with `invalid_block_translation_locale` before any write. The families are:\n\n- text (header, hero, rich-text, columns, cta, and most content blocks): `title`, `eyebrow`, `subtitle`, `content`, `meta`.\n- button: `title`.\n- image: `caption` and `alt_text` (the `title`/`subtitle` spellings are accepted as aliases).\n- contact_form: `title`, `content`, `submit_label`, `success_message`, `consent_label`, `name_label`, `email_label`, `subject_label`, `message_label`. Blank field labels use the standard visitor-language labels. Required consent refuses blank notice wording on creation or translation PATCH with `422` and code `contact_consent_notice_required`; omission preserves existing wording. Publication checks every enabled site locale, using default-row fallback only when the locale row is absent. This is the only way to translate a contact form's button and confirmation text; they are not settings.\n\nA field the family does not own is refused with `422` and code `unsupported_block_translation_fields` rather than stored where nothing reads it. Stored rows come back under `block.translations` keyed by family, so read the block first to see which locales already exist.",
        sprintf(
          'The API is rate limited to %d requests per minute per token and IP, with an independent backstop of %d requests per minute per IP across all tokens. Exceeding either budget returns `429` with a `Retry-After` header. Hosting or CDN layers in front of the site may enforce a lower limit than these budgets. Pace bulk work such as a full-site translation pass, and back off on `429` instead of retrying immediately.',
          $rateLimits['per_minute'],
          $rateLimits['ip_per_minute'],
        ),
        'For Media Library cleanup, use dedicated media endpoints and capabilities: metadata PATCH, replace, move, and delete are separate. Delete keeps the admin usage guard and returns a usage report instead of deleting media referenced by blocks, site branding, or page SEO. For approved public remote files, use only the discovered `POST /webadmin/api/media/fetch` endpoint; do not put remote URLs directly in content plans.',
        'For admin UI visual QA, use only allowlisted render snapshots. `GET /webadmin/api/admin-render/system-updates` requires `admin.render` and returns JSON with the rendered HTML. `GET /webadmin/api/admin-render/system-updates?format=html` returns direct `text/html` for local browser screenshot capture. This endpoint is read-only and does not click, install, publish, or mutate admin state.',
        'Public engagement feedback is separate from page-building. Reading comments and ratings requires `engagement.read`; changing comment status requires `engagement.moderate`. Engagement responses do not expose visitor hashes, IP hashes, or user-agent values.',
      ]),
      '_links' => $this->links(),
    ]);
  }

  public function examples(): JsonResponse
  {
    return response()->json([
      'ok' => true,
      'examples' => [
        [
          'handle' => 'contact-page',
          'label' => 'Contact Page',
          'url' => '/webadmin/api/examples/contact-page',
        ],
        [
          'handle' => 'landing-page',
          'label' => 'Landing Page',
          'url' => '/webadmin/api/examples/landing-page',
        ],
      ],
    ]);
  }

  public function contactPageExample(): JsonResponse
  {
    return response()->json([
      'ok' => true,
      'example' => [
        'handle' => 'contact-page',
        'description' => 'Generic draft contact page plan compatible with the Internal Content API content plan contract.',
        'flow' => [
          'GET /webadmin/api',
          'GET /webadmin/api/content-contract',
          'POST /webadmin/api/content/validate',
          'POST /webadmin/api/content/apply',
        ],
        'validate_url' => '/webadmin/api/content/validate',
        'apply_url' => '/webadmin/api/content/apply',
        'payload' => $this->contactPagePayload(),
      ],
    ]);
  }

  public function landingPageExample(): JsonResponse
  {
    $payload = $this->contactPagePayload();
    $payload['plan']['page'] = [
      'title' => 'Example Landing Page',
      'path' => '/campaigns/example-landing',
      'status' => 'draft',
    ];
    $payload['plan']['slots']['main'][0]['children'][0]['translations']['title'] = 'Build with WebBlocks CMS';
    $payload['plan']['slots']['main'][0]['children'][0]['translations']['subtitle'] = 'A generic draft landing page example.';

    return response()->json([
      'ok' => true,
      'example' => [
        'handle' => 'landing-page',
        'description' => 'Generic draft landing page plan.',
        'validate_url' => '/webadmin/api/content/validate',
        'apply_url' => '/webadmin/api/content/apply',
        'payload' => $payload,
      ],
    ]);
  }

  private function authenticateOptional(Request $request): ?CmsApiToken
  {
    $bearer = (string) $request->bearerToken();

    if ($bearer === '') {
      return null;
    }

    return $this->authenticator->authenticate($bearer, $request);
  }

  private function links(): array
  {
    return [
      'self' => '/webadmin/api',
      'openapi' => '/webadmin/api/openapi.json',
      'ai_guide' => '/webadmin/api/ai-guide',
      'inventory' => '/webadmin/api/inventory',
      'extension_residuals' => '/webadmin/api/extensions/residuals',
      'extension_removal_plan' => '/webadmin/api/extension-removal-plans/{id}',
      'extension_removal_execute' => '/webadmin/api/extension-removal-plans/{id}/execute',
      'extension_removal_result' => '/webadmin/api/extension-removals/{id}',
      'extension_removal_preview' => '/webadmin/api/extensions/{id}/removal-plans',
      'content_contract' => '/webadmin/api/content-contract',
      'content_sources' => '/webadmin/api/content-sources',
      'content_source_preview' => '/webadmin/api/content-sources/{source}/preview',
      'icon_catalog' => '/webadmin/api/icon-catalog?context=content',
      'examples' => '/webadmin/api/examples',
      'content_validate' => '/webadmin/api/content/validate',
      'content_apply' => '/webadmin/api/content/apply',
      'pages' => '/webadmin/api/pages',
      'locales' => '/webadmin/api/locales',
      'locale_options' => '/webadmin/api/locale-options',
      'locale_create' => '/webadmin/api/locales',
      'locale_update' => '/webadmin/api/locales/{locale}',
      'page' => '/webadmin/api/pages/{page}',
      'page_block_batch' => '/webadmin/api/pages/{page}/blocks',
      'page_seo_check' => '/webadmin/api/pages/{page}/seo-check',
      'site_seo_audits' => '/webadmin/api/sites/{site}/seo-audits',
      'page_render' => '/webadmin/api/pages/{page}/render',
      'page_render_html' => '/webadmin/api/pages/{page}/render?format=html',
      'page_versions' => '/webadmin/api/pages/{page}/versions',
      'page_version_review' => '/webadmin/api/pages/{page}/versions/{revision}',
      'page_version_candidate_prepare' => '/webadmin/api/pages/{page}/versions/{revision}/candidate',
      'page_version_candidate_apply' => '/webadmin/api/pages/{page}/version-candidates/{candidate}/apply',
      'page_version_candidate_discard' => '/webadmin/api/pages/{page}/version-candidates/{candidate}',
      'page_html_preview' => '/webadmin/pages/{page}/preview',
      'admin_render_system_updates' => '/webadmin/api/admin-render/system-updates',
      'admin_render_system_updates_html' => '/webadmin/api/admin-render/system-updates?format=html',
      'theme_packages' => '/webadmin/api/system/themes',
      'site_themes' => '/webadmin/api/sites/{site}/themes',
      'site_appearance' => '/webadmin/api/sites/{site}/appearance',
      'site_block_styles' => '/webadmin/api/sites/{site}/appearance/block-types/{blockType}',
      'panel_languages' => '/webadmin/api/system/panel-languages',
      'language_pack_install' => '/webadmin/api/system/panel-languages/packages',
      'system_updates_check' => '/webadmin/api/system/updates/check',
      'system_updates_run' => '/webadmin/api/system/updates',
      'system_updates_operation' => '/webadmin/api/system/updates/operations/{operation}',
      'backup_cleanup' => '/webadmin/api/system/backup-cleanup',
      'backup_cleanup_run' => '/webadmin/api/system/backup-cleanup/run',
      'backup_retention' => '/webadmin/api/system/backups/{backup}/retention',
      'revision_maintenance_preview' => '/webadmin/api/revisions/maintenance/preview',
      'revision_maintenance_start' => '/webadmin/api/revisions/maintenance',
      'revision_maintenance_progress' => '/webadmin/api/revisions/maintenance/{jobRun}/progress',
      'revision_maintenance_step' => '/webadmin/api/revisions/maintenance/{jobRun}/step',
      'revision_maintenance_transition' => '/webadmin/api/revisions/maintenance/{jobRun}/transition',
      'maintenance_cleanup' => '/webadmin/api/system/cleanup',
      'maintenance_cleanup_run' => '/webadmin/api/system/cleanup/{category}/run',
      'page_layout_slots_sync' => '/webadmin/api/pages/{page}/sync-layout-slots',
      'page_layout_update' => '/webadmin/api/pages/{page}/layout',
      'page_translations' => '/webadmin/api/pages/{page}/translations',
      'page_translation_create' => '/webadmin/api/pages/{page}/translations/{locale}',
      'page_translation_update' => '/webadmin/api/pages/{page}/translations/{translation}',
      'page_publish' => '/webadmin/api/pages/{page}/publish',
      'page_owned_blocks_publish' => '/webadmin/api/pages/{page}/publish-page-owned-blocks',
      'page_archive' => '/webadmin/api/pages/{page}/archive',
      'page_restore_draft' => '/webadmin/api/pages/{page}/restore-draft',
      'staged_update_discard' => '/webadmin/api/pages/{page}/staged-update',
      'page_delete' => '/webadmin/api/pages/{page}',
      'navigation_menus' => '/webadmin/api/navigation-menus',
      'shared_slots' => '/webadmin/api/shared-slots',
      'shared_slot_update' => '/webadmin/api/shared-slots/{sharedSlot}',
      'shared_slot_delete' => '/webadmin/api/shared-slots/{sharedSlot}',
      'shared_slot_blocks_publish' => '/webadmin/api/shared-slots/{sharedSlot}/publish-blocks',
      'page_slot_source' => '/webadmin/api/pages/{page}/slots/{slot}/source',
      'page_slot_shared_slot' => '/webadmin/api/pages/{page}/slots/{slot}/shared-slot',
      'site_public_theme' => '/webadmin/api/sites/{site}/public-theme',
      'site_branding' => '/webadmin/api/sites/{site}/branding',
      'site_custom_head' => '/webadmin/api/sites/{site}/head',
      'site_seo_defaults' => '/webadmin/api/sites/{site}/seo',
      'site_contact_recipient' => '/webadmin/api/sites/{site}/contact-recipient',
      'site_locales' => '/webadmin/api/sites/{site}/locales',
      'native_management' => '/webadmin/api/system/settings',
      'automatic_pages' => '/webadmin/api/automatic-pages',
      'site_transfers' => '/webadmin/api/site-transfers/exports',
      'jobs' => '/webadmin/api/jobs',
      'backups' => '/webadmin/api/system/backups',
      'site_domains' => '/webadmin/api/sites/{site}/domains',
      'site_timezone' => '/webadmin/api/sites/{site}/timezone',
      'site_asset' => '/webadmin/api/sites/{site}/assets/{css|js}',
      'site_fonts' => '/webadmin/api/sites/{site}/fonts',
      'site_font' => '/webadmin/api/sites/{site}/fonts/{font}',
      'site_asset_history' => '/webadmin/api/sites/{site}/assets/{type}/history',
      'site_asset_revision' => '/webadmin/api/sites/{site}/assets/{type}/history/{revision}',
      'site_asset_restore' => '/webadmin/api/sites/{site}/assets/{type}/history/{revision}/restore',
      'media' => '/webadmin/api/media',
      'media_upload' => '/webadmin/api/media',
      'media_folders' => '/webadmin/api/media/folders',
      'media_remote_fetch' => '/webadmin/api/media/fetch',
      'media_update' => '/webadmin/api/media/{media}',
      'media_replace' => '/webadmin/api/media/{media}/replace',
      'media_move' => '/webadmin/api/media/{media}/move',
      'media_delete' => '/webadmin/api/media/{media}',
      'block_update' => '/webadmin/api/blocks/{block}',
      'applications' => '/webadmin/api/applications',
      'application' => '/webadmin/api/applications/{application}',
      'application_catalog' => '/webadmin/api/sites/{site}/application-catalog',
      'application_schema' => '/webadmin/api/applications/{application}/schema',
      'notes' => '/webadmin/api/notes',
      'note' => '/webadmin/api/notes/{note}',
      'note_edit' => '/webadmin/api/notes/{note}/edit',
      'note_recipients' => '/webadmin/api/notes/recipients',
      'note_read_state' => '/webadmin/api/notes/{note}/read-state',
      'engagement_comments' => '/webadmin/api/engagement/comments',
      'engagement_comment_update' => '/webadmin/api/engagement/comments/{comment}',
      'engagement_ratings' => '/webadmin/api/engagement/ratings',
      'plugins' => '/webadmin/api/plugins',
      'plugin_install' => '/webadmin/api/plugins/install',
      'theme_catalog' => '/webadmin/api/themes/catalog',
      'theme_catalog_install' => '/webadmin/api/themes/catalog/{handle}/install',
      'theme_catalog_update' => '/webadmin/api/themes/catalog/{handle}/update',
      'language_pack_catalog' => '/webadmin/api/language-packs/catalog',
      'language_pack_catalog_install' => '/webadmin/api/language-packs/catalog/{handle}/install',
      'language_pack_catalog_update' => '/webadmin/api/language-packs/catalog/{handle}/update',
      'plugin_catalog_update' => '/webadmin/api/plugins/catalog/{plugin}/update',
      'plugin_enable' => '/webadmin/api/plugins/{plugin}/enable',
      'plugin_setup' => '/webadmin/api/plugins/{plugin}/setup',
      'plugin_disable' => '/webadmin/api/plugins/{plugin}/disable',
      'plugin_uninstall' => '/webadmin/api/plugins/{plugin}',
      // Enabled plugins advertise their own endpoints (e.g. WebBlocks Commerce).
      ...$this->pluginDiscovery->resources(),
    ];
  }

  private function extensionCatalogPaths(array $json): array
  {
    $paths = [];
    foreach (['themes' => 'themes.manage', 'language-packs' => 'panel-languages.manage'] as $type => $capability) {
      $paths['/'.$type.'/catalog'] = ['get' => ['summary' => 'List compatible catalog packages without installing', 'x-required-capability' => $capability,
        'responses' => ['200' => ['description' => 'Catalog JSON', 'content' => $json], '403' => ['description' => 'Requires an installation-wide system token owned by a Super admin'], '503' => ['description' => 'Catalog unavailable']]]];
      foreach (['install', 'update'] as $operation) {
        $paths['/'.$type.'/catalog/{handle}/'.$operation] = ['post' => [
          'summary' => ucfirst($operation).' a checksum-pinned catalog package without changing the selected theme/default language',
          'x-required-capability' => $capability,
          'parameters' => [['name' => 'handle', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']]],
          'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['type' => 'object', 'required' => ['version', 'checksum'], 'properties' => ['version' => ['type' => 'string'], 'checksum' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$']]]]]],
          'responses' => ['200' => ['description' => 'Updated package JSON', 'content' => $json], '201' => ['description' => 'Installed package JSON', 'content' => $json], '403' => ['description' => 'Missing capability or unauthorized actor'], '409' => ['description' => 'Installed package state conflicts with install/update'], '422' => ['description' => 'Invalid manifest, checksum, compatibility or package'], '503' => ['description' => 'Catalog unavailable']],
        ]];
      }
    }

    return $paths;
  }

  private function openApiPaths(): array
  {
    $json = ['application/json' => ['schema' => ['type' => 'object']]];
    $pathParameter = static fn (string $name, string $description): array => [
      'name' => $name,
      'in' => 'path',
      'required' => true,
      'description' => $description,
      'schema' => ['type' => 'string'],
    ];

    $noteParameter = ['name' => 'note', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer', 'minimum' => 1]];
    $noteFields = ['title' => ['type' => 'string', 'maxLength' => 180],
      'body' => ['type' => 'string', 'maxLength' => NoteRequest::MAX_BODY],
      'recipient_id' => ['type' => ['integer', 'null'], 'minimum' => 1],
      'visibility' => ['type' => 'string', 'enum' => ['general', 'private']],
    ];
    $noteBody = static fn (array $fields, array $required = []): array => [
      'required' => true,
      'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => $fields, 'required' => $required]]],
    ];
    $noteOperation = static fn (string $summary, string $capability, int $status = 200): array => [
      'summary' => $summary,
      'x-required-capability' => 'notes.'.$capability,
      'x-token-type' => 'personal',
      'responses' => [
        $status => ['description' => 'Notes JSON', 'content' => $json],
        '403' => ['description' => 'Personal actor or required capability unavailable'],
        '404' => ['description' => 'Note missing or unavailable for this operation'],
        '422' => ['description' => 'Invalid fields or recipient'],
      ],
    ];

    $panelLanguages = static fn (string $summary, string $status = '200'): array => [
      'summary' => $summary,
      'x-required-capability' => 'panel-languages.manage',
      'x-scope' => 'Installation-wide system token owned by an active Super admin',
      'responses' => [
        $status => ['description' => 'Language pack result', 'content' => $json],
        '403' => ['description' => 'Missing panel language authority', 'content' => $json],
        '422' => ['description' => 'Validation error', 'content' => $json],
      ],
    ];

    $themeOperation = static fn (string $summary, string $capability, int $status = 200): array => [
      'summary' => $summary,
      'x-required-capability' => $capability,
      'responses' => [
        $status => ['description' => 'Theme result', 'content' => $json],
        '403' => ['description' => 'Missing theme authority', 'content' => $json],
        '422' => ['description' => 'Validation or compatibility error', 'content' => $json],
      ],
    ];
    $themeBody = static fn (string $mime, array $properties, array $required): array => [
      'required' => true,
      'content' => [$mime => ['schema' => ['type' => 'object', 'properties' => $properties, 'required' => $required]]],
    ];
    $themeParameter = static fn (string $name, string $in, array $schema): array => [
      'name' => $name, 'in' => $in, 'required' => $in === 'path' || $name === 'version', 'schema' => $schema,
    ];
    $siteThemePath = [$themeParameter('site', 'path', ['type' => 'integer'])];
    $previewTheme = $themeOperation('Render a private theme preview on a page in this site', 'site-settings.write');
    $previewTheme['x-additional-required-capability'] = 'content.read';
    $previewTheme['responses'][200] = [
      'description' => 'Private HTML preview',
      'content' => ['text/html' => ['schema' => ['type' => 'string']]],
      'headers' => [
        'X-WebBlocks-Theme-Confirmation' => [
          'description' => 'Present for a compatible candidate. Send as confirmation when activating within 30 minutes.',
          'schema' => ['type' => 'string'],
        ],
      ],
    ];
    $previewTheme['parameters'] = [
      $themeParameter('version', 'query', ['type' => 'integer']),
      $themeParameter('page', 'query', ['type' => 'integer']),
      $themeParameter('side', 'query', ['type' => 'string', 'enum' => ['current', 'candidate']]),
      $themeParameter('mode', 'query', ['type' => 'string', 'enum' => ['light', 'dark', 'auto']]),
      $themeParameter('button_corners', 'query', ['type' => 'string', 'enum' => ['default', 'sharp', 'soft']]),
      $themeParameter('locale', 'query', ['type' => 'string']),
      $themeParameter('omit_site_css', 'query', ['type' => 'integer', 'enum' => [0, 1]]),
    ];

    return [
      '/installation' => ['get' => ['summary' => 'Read the canonical installation identity without creating it', 'x-required-capability' => 'installation.read', 'responses' => ['200' => ['description' => 'Installation state']]]],
      '/installation/adopt' => ['post' => ['summary' => 'Adopt the valid historical UUID once', 'x-required-capability' => 'installation.manage', 'x-destructive' => true, 'responses' => ['200' => ['description' => 'Adoption result'], '409' => ['description' => 'Review required']]]],
      '/installation/resolve' => ['post' => ['summary' => 'Resolve relocation or create an independent copy', 'x-required-capability' => 'installation.manage', 'x-destructive' => true, 'x-required-fields' => ['mode', 'expected_uuid', 'operation_id'], 'responses' => ['200' => ['description' => 'Identity result'], '409' => ['description' => 'Conflict']]]],
      '/installation/preview' => ['post' => ['summary' => 'Export local history candidates for separate Publisher approval', 'x-required-capability' => 'installation.manage', 'responses' => ['200' => ['description' => 'Private migration candidates']]]],
      '/installation/cleanup' => ['post' => ['summary' => 'Retire only acknowledged exact legacy sources', 'x-required-capability' => 'installation.manage', 'x-destructive' => true, 'responses' => ['200' => ['description' => 'Retirement result']]]],
      '/installation/complete' => ['post' => ['summary' => 'Complete and read back an operator-approved Publisher history migration', 'x-required-capability' => 'installation.manage', 'x-destructive' => true, 'x-required-fields' => ['request_id', 'authorization'], 'responses' => ['200' => ['description' => 'Confirmed migration'], '409' => ['description' => 'Unconfirmed migration']]]],
      '/sites' => ['get' => ['summary' => 'List accessible sites', 'x-required-capability' => 'content.read', 'responses' => ['200' => ['description' => 'Sites']]]],
      '/sites/{site}/domains' => ['get' => ['summary' => 'List site domains', 'x-required-capability' => 'content.read', 'parameters' => [['name' => 'site', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]], 'responses' => ['200' => ['description' => 'Domains']]]],
      '/page-layouts' => ['get' => ['summary' => 'List page layouts and slots', 'x-required-capability' => 'content.read', 'responses' => ['200' => ['description' => 'Page layouts']]]],
      '/block-types' => ['get' => ['summary' => 'List block types and authoring contracts', 'x-required-capability' => 'content.read', 'responses' => ['200' => ['description' => 'Block types']]]],
      '/system/themes' => [
        'get' => $themeOperation('List installed public theme versions', 'themes.manage'),
        'post' => $themeOperation('Validate and install a ZIP without changing site appearance', 'themes.manage', 201)
          + ['requestBody' => $themeBody('multipart/form-data', ['package' => ['type' => 'string', 'format' => 'binary']], ['package'])],
      ],
      '/system/themes/{version}' => [
        'parameters' => [$themeParameter('version', 'path', ['type' => 'integer'])],
        'delete' => $themeOperation('Remove an installed version unused in site theme history', 'themes.manage'),
      ],
      '/sites/{site}/appearance' => [
        'parameters' => $siteThemePath,
        'get' => $themeOperation('Read site style revision, dependencies, property schemas and saved values', 'site-settings.write'),
        'patch' => $themeOperation('Save site preset and brand fields with expected_revision and dependencies', 'site-settings.write'),
      ],
      '/sites/{site}/appearance/preview' => [
        'parameters' => $siteThemePath,
        'post' => $themeOperation('Render the same private sample with saved and unsaved site appearance; no persistence', 'site-settings.write'),
      ],
      '/sites/{site}/appearance/block-types/{blockType}' => [
        'parameters' => [...$siteThemePath, $themeParameter('blockType', 'path', ['type' => 'integer'])],
        'get' => $themeOperation('Read supported typed properties and saved site-wide defaults for this block type', 'site-settings.write'),
        'patch' => $themeOperation('Atomically set or inherit values keyed by context id; expected_revision and dependencies are required; reset_type removes this type overrides', 'site-settings.write'),
      ],
      '/sites/{site}/appearance/block-types/{blockType}/preview' => [
        'parameters' => [...$siteThemePath, $themeParameter('blockType', 'path', ['type' => 'integer'])],
        'post' => $themeOperation('Compare actual public block rendering with unsaved typed values; fixed content and no persistence', 'site-settings.write'),
      ],
      '/sites/{site}/themes' => [
        'parameters' => $siteThemePath,
        'get' => $themeOperation('Read installed versions and this site’s selected theme and history', 'site-settings.write'),
      ],
      '/sites/{site}/themes/preview' => ['parameters' => $siteThemePath, 'get' => $previewTheme],
      '/sites/{site}/themes/activate' => [
        'parameters' => $siteThemePath,
        'post' => $themeOperation('Activate the version and settings confirmed in preview', 'site-settings.write')
          + ['requestBody' => $themeBody('application/json', ['confirmation' => ['type' => 'string']], ['confirmation'])],
      ],
      '/sites/{site}/themes/restore' => [
        'parameters' => $siteThemePath,
        'post' => $themeOperation('Restore a previous theme configuration or the built-in preset', 'site-settings.write')
          + ['requestBody' => $themeBody('application/json', ['expected' => ['type' => 'integer'], 'revision' => ['type' => 'integer', 'nullable' => true]], ['expected'])],
      ],
      '/notes' => [
        'get' => $noteOperation('List visible notes, newest first', 'read') + [
          'x-filters' => ['search (title)', 'audience (general, private, administration)', 'status (read, unread)', 'page', 'per_page (1–50)'],
          'x-privacy' => 'Administration results are edit-only references for Super admins and ignore title and read status filters.',
        ],
        'post' => $noteOperation('Create an installation-wide plain-text note as the authenticated user', 'write', 201)
          + ['requestBody' => $noteBody($noteFields, ['title', 'body'])],
      ],
      '/notes/recipients' => [
        'get' => $noteOperation('List eligible recipients by ID and name', 'write'),
      ],
      '/notes/{note}' => [
        'parameters' => [$noteParameter],
        'get' => $noteOperation('Read one visible note without changing its read state', 'read'),
        'patch' => $noteOperation('Edit a note as its author or a Super admin', 'write') + [
          'requestBody' => $noteBody($noteFields),
          'x-privacy' => 'A null recipient leaves a private note private. Set visibility to general explicitly to share it with everyone.',
        ],
        'delete' => $noteOperation('Delete a note as its author', 'delete'),
      ],
      '/notes/{note}/edit' => [
        'parameters' => [$noteParameter],
        'get' => $noteOperation('Read a note for editing as its author or a Super admin', 'write'),
      ],
      '/notes/{note}/read-state' => [
        'parameters' => [$noteParameter],
        'patch' => $noteOperation('Set your own read state for a visible note', 'read')
          + ['requestBody' => $noteBody(['read' => ['type' => 'boolean']], ['read'])],
      ],
      '/' => ['get' => ['summary' => 'API discovery', 'responses' => ['200' => ['description' => 'Discovery JSON', 'content' => $json]]]],
      '/openapi.json' => ['get' => ['summary' => 'OpenAPI schema', 'responses' => ['200' => ['description' => 'OpenAPI JSON', 'content' => $json]]]],
      '/ai-guide' => ['get' => ['summary' => 'AI usage guide', 'responses' => ['200' => ['description' => 'AI guide JSON', 'content' => $json]]]],
      '/inventory' => ['get' => ['summary' => 'Read the packaged per-block AI authoring inventory as Markdown', 'x-note' => 'Read this before proposing or applying a page design. It documents what each shipped block can render, which fields stay CMS-editable, and when to report a capability gap instead of using raw HTML. The html block is never API-writable.', 'responses' => ['200' => ['description' => 'Inventory JSON with format=markdown and content', 'content' => $json], '404' => ['description' => 'Inventory document unavailable in this installation', 'content' => $json]]]],
      '/content-contract' => ['get' => ['summary' => 'Content contract', 'responses' => ['200' => ['description' => 'Content contract JSON', 'content' => $json]]]],
      '/content-sources' => ['get' => ['summary' => 'Discover accessible plugin content sources and fields', 'x-required-capability' => 'content.read', 'x-query-parameters' => ['block_id adds compatibility for one block', 'locale selects resolver context'], 'responses' => ['200' => ['description' => 'Content source contracts and entity record choices', 'content' => $json]]]],
      '/content-sources/{source}/preview' => ['post' => ['summary' => 'Preview one content source without saving a binding', 'x-required-capability' => 'content.read', 'x-supported-fields' => ['block_id', 'locale', 'record', 'limit', 'filter_field', 'filter_value', 'sort_field', 'sort_direction', 'source_settings'], 'responses' => ['200' => ['description' => 'Declared source fields only', 'content' => $json], '404' => ['description' => 'Source unavailable', 'content' => $json], '422' => ['description' => 'Invalid preview request', 'content' => $json]]]],
      '/icon-catalog' => ['get' => ['summary' => 'List active safe icon slugs for content or navigation fields', 'x-supported-contexts' => ['content', 'navigation'], 'parameters' => [['name' => 'context', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['content', 'navigation'], 'default' => 'content']]], 'responses' => ['200' => ['description' => 'Icon catalog JSON', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]]],
      '/examples' => ['get' => ['summary' => 'Example index', 'responses' => ['200' => ['description' => 'Examples JSON', 'content' => $json]]]],
      '/examples/contact-page' => ['get' => ['summary' => 'Contact page example', 'responses' => ['200' => ['description' => 'Example JSON', 'content' => $json]]]],
      '/examples/landing-page' => ['get' => ['summary' => 'Landing page example', 'responses' => ['200' => ['description' => 'Example JSON', 'content' => $json]]]],
      '/admin-render/system-updates' => ['get' => ['summary' => 'Render the allowlisted System Updates admin screen for visual QA', 'x-required-capability' => 'admin.render', 'x-query-parameters' => ['format=html returns text/html instead of JSON'], 'responses' => ['200' => ['description' => 'Rendered admin screen HTML snapshot', 'content' => $json], '403' => ['description' => 'Requires admin.render and a system-capable token creator', 'content' => $json]]]],
      '/system/panel-languages' => ['get' => $panelLanguages('List installed Full CMS language packs and panel language options')],
      '/system/panel-languages/packages' => ['post' => $panelLanguages('Install a Full CMS language pack ZIP', '201') + [
        'requestBody' => ['required' => true, 'content' => ['multipart/form-data' => ['schema' => [
          'type' => 'object', 'required' => ['package'], 'properties' => ['package' => ['type' => 'string', 'format' => 'binary']],
        ]]]],
      ]],
      '/system/panel-languages/default' => ['put' => $panelLanguages('Set the installation-wide default panel language') + [
        'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
          'type' => 'object', 'required' => ['code'], 'properties' => ['code' => ['type' => 'string']],
        ]]]],
      ]],
      '/system/updates/check' => ['get' => [
        'summary' => 'Check the offered system update without applying it',
        'x-required-capability' => 'system-updates.read',
        'x-scope' => 'Installation-wide system token with an active system administrator creator',
        'x-plugin-inventory' => 'This check only: plugin_inventory state accepted or duplicate includes Publisher sequence and accepted_at. not_sent, unconfirmed or not_available never confirms acceptance. No identity, handle, payload or historical receipt is exposed.',
        'responses' => ['200' => ['description' => 'Current version, offered target and checksum, compatibility, lock state and safe plugin inventory acknowledgement for this call', 'content' => $json], '403' => ['description' => 'Missing capability or installation authority', 'content' => $json]],
      ]],
      '/system/updates' => ['post' => [
        'summary' => 'Run an explicitly approved system update; prefer execution=background',
        'x-required-capability' => 'system-updates.run',
        'x-destructive' => true,
        'x-execution' => 'synchronous',
        'x-supported-executions' => ['synchronous', 'background'],
        'x-safety' => 'Preserves the shared update engine backup, signature/checksum, locking and recovery policy. Version/checksum approval is checked inside the engine lock before backup/apply. Replays never execute again; interrupted requests require operator attention.',
        'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
          'type' => 'object',
          'required' => ['idempotency_key', 'expected_current_version', 'target_version', 'checksum_sha256', 'confirmed'],
          'properties' => [
            'execution' => ['type' => 'string', 'enum' => ['synchronous', 'background'], 'default' => 'synchronous', 'description' => 'Use background to return 202 and poll this receipt through the native panel worker'],
            'idempotency_key' => ['type' => 'string', 'maxLength' => 128, 'pattern' => '^[A-Za-z0-9._:-]+$'],
            'expected_current_version' => ['type' => 'string', 'maxLength' => 60],
            'target_version' => ['type' => 'string', 'maxLength' => 60],
            'checksum_sha256' => ['type' => 'string', 'pattern' => '^[a-fA-F0-9]{64}$'],
            'confirmed' => ['type' => 'boolean', 'const' => true, 'description' => 'Caller attests explicit operator approval for this target'],
          ],
        ]]]],
        'responses' => [
          '202' => ['description' => 'Background worker admitted; poll operation id for progress and result', 'content' => $json],
          '200' => ['description' => 'Completed operation or replay of an existing operation; inspect operation.status and operation.code', 'content' => $json],
          '403' => ['description' => 'Missing capability or installation authority', 'content' => $json],
          '409' => ['description' => 'Target changed, idempotency conflict, update in progress, unresolved interruption or failed update', 'content' => $json],
          '422' => ['description' => 'Missing approval or invalid request fields', 'content' => $json],
          '503' => ['description' => 'Maintenance mode may temporarily prevent API access'],
        ],
      ]],
      '/system/updates/operations/{operation}/resolve-pre-apply' => ['post' => [
        'summary' => 'Explicitly resolve a verified stopped backup-phase interruption without applying an update',
        'x-required-capability' => 'system-updates.run',
        'x-required-fields' => ['confirmed', 'reason'],
        'x-safety' => 'Only non-chain work with dead same-host workers, ordinary acquired locks, backup-only journal and verified unchanged Composer/runtime checkpoint. Never forces locks, restores data or executes another update. Unknown or post-apply work is refused.',
        'responses' => ['200' => ['description' => 'Audit recorded; original interruption remains a failed receipt', 'content' => $json], '409' => ['description' => 'Recovery evidence insufficient or checkpoint changed', 'content' => $json]],
      ]],
      '/system/updates/operations/{operation}' => ['get' => [
        'summary' => 'Read a durable update operation and its sanitized result',
        'x-required-capability' => 'system-updates.read',
        'parameters' => [['name' => 'operation', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'uuid']]],
        'x-statuses' => ['queued', 'running', 'interrupted', 'success', 'success_with_warnings', 'failed', 'restored'],
        'responses' => ['200' => ['description' => 'Operation status, receipt-scoped progress phases/timings, worker state, attention reasons, stable code and sanitized result', 'content' => $json], '403' => ['description' => 'Missing capability or installation authority', 'content' => $json], '404' => ['description' => 'Unknown operation', 'content' => $json], '503' => ['description' => 'Temporary maintenance mode']],
      ]],
      '/system/backups/{backup}/retention' => [
        'get' => ['summary' => 'Read effective backup retention metadata and count decision', 'x-required-capability' => 'backups.read', 'responses' => ['200' => ['description' => 'Retention metadata and decision JSON', 'content' => $json]]],
        'put' => ['summary' => 'Accept legacy retention metadata without per-backup exceptions', 'x-required-capability' => 'backups.settings.write', 'x-required-fields' => ['is_protected', 'retention_mode'], 'x-safety' => 'Legacy fields are validated but effective protection is false, mode policy and expiry null. All backup types share the count in Cleanup.', 'responses' => ['200' => ['description' => 'Updated retention JSON', 'content' => $json], '409' => ['description' => 'Operation busy or schema unavailable', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]],
      ],
      '/system/backup-cleanup' => [
        'get' => ['summary' => 'Read automatic backup cleanup policy and current preview', 'x-required-capability' => 'backups.read', 'responses' => ['200' => ['description' => 'Policy and preview JSON', 'content' => $json], '403' => ['description' => 'Requires backups.read', 'content' => $json]]],
        'put' => ['summary' => 'Set the common backup count, applied after the next completed backup', 'x-optional-fields' => ['manual_enabled', 'manual_days', 'keep_latest_manual', 'keep_latest_restore_safety', 'keep_latest_content_apply', 'budget_gb'], 'x-required-capability' => 'backups.settings.write', 'x-required-fields' => ['backup_count'], 'x-count-range' => [1, 1000], 'x-legacy-payload-supported' => true, 'responses' => ['200' => ['description' => 'Updated policy and preview JSON', 'content' => $json], '403' => ['description' => 'Requires backups.settings.write', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]],
      ],
      '/system/backup-cleanup/run' => ['post' => ['summary' => 'Permanently delete backups eligible under the configured policy', 'x-required-capability' => 'backups.delete', 'x-destructive' => true, 'x-safety' => 'Running archives are excluded. The common count retains the newest usable archives across all backup types; protection, age, expiration and budget are retired.', 'responses' => ['200' => ['description' => 'Cleanup result JSON', 'content' => $json], '403' => ['description' => 'Requires backups.delete', 'content' => $json]]]],
      '/system/health' => ['get' => [
        'summary' => 'Read installation-wide health without running maintenance',
        'x-required-capability' => 'system-health.read',
        'parameters' => [['name' => 'site_id', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'integer'], 'description' => 'Filter site checks; installation checks remain visible']],
        'responses' => ['200' => ['description' => 'Timestamped health checks, stable message keys and safe parameters; capacity and site scans cached for five minutes', 'content' => $json], '403' => ['description' => 'Requires an installation-wide system token owned by an active system administrator', 'content' => $json], '422' => ['description' => 'Invalid site filter', 'content' => $json]],
      ]],
      '/system/cleanup' => [
        'get' => ['summary' => 'Read maintenance policy, category previews, physical file measurements and latest execution outcomes', 'x-required-capability' => 'maintenance.read', 'responses' => ['200' => ['description' => 'Policy and overview JSON', 'content' => $json]]],
        'put' => ['summary' => 'Set the common revision count, applied separately on the next owner capture', 'x-optional-fields' => ['automatic', 'page_revision_mode', 'shared_slot_revision_mode', 'temporary_workspace_hours'], 'x-automatic-categories' => [], 'x-runtime-owned-categories' => MaintenanceCleanup::DISPOSABLE, 'x-ignored-legacy-fields' => ['temporary_workspace_hours', 'automatic', 'page_revision_mode', 'shared_slot_revision_mode', 'asset_revision_days', 'page_revision_days', 'shared_slot_revision_days'], 'x-required-capability' => 'maintenance.settings.write', 'x-required-fields' => ['revision_count'], 'x-count-range' => [1, 1000], 'x-legacy-payload-supported' => true, 'responses' => ['200' => ['description' => 'Updated policy and overview JSON', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]],
      ],
      '/system/cleanup/{category}/run' => ['post' => ['summary' => 'Run one safe maintenance cleanup category', 'x-required-capability' => 'maintenance.delete', 'x-destructive' => true, 'x-supported-categories' => ['asset-revisions', 'media-variants', 'temporary-workspaces', 'page-revisions', 'shared-slot-revisions'], 'responses' => ['200' => ['description' => 'Cleanup result JSON', 'content' => $json], '404' => ['description' => 'Unsupported category', 'content' => $json]]]],
      '/revisions/maintenance/preview' => ['get' => ['summary' => 'Preview revision deletion or count-policy activation without writes', 'x-required-capability' => 'content.history.delete',
        'description' => 'Scope: installation, site or owner. Supply site_id for site/owner, owner_kind (page, shared_slot or both), owner_id for one owner, action (purge, keep or activate), page_keep and shared_keep (1–1000). Activation is installation-wide and additionally requires maintenance.settings.write. Existing role and token site limits apply. Logical bytes are not disk usage.',
        'responses' => ['200' => ['description' => 'Scope, counts and preview_hash', 'content' => $json], '403' => ['description' => 'Missing deletion authority', 'content' => $json]]]],
      '/revisions/maintenance' => ['post' => ['summary' => 'Confirm preview and create an idempotent bounded history job', 'x-required-capability' => 'content.history.delete', 'x-destructive' => true,
        'x-required-fields' => ['preview_hash', 'confirmed'], 'description' => 'Repeat the preview scope and confirm with confirmed=true. Purge removes all history while preserving current content. Keep reduces history once. Activate converts retained snapshots and saves the automatic maximum only after cleanup. Repeated confirmation returns the existing run. A changed history requires a fresh preview. Editing in scope pauses while admitted work runs.',
        'responses' => ['202' => ['description' => 'Run with progress_url, step_url and pause_url', 'content' => $json], '409' => ['description' => 'Stale preview or another active maintenance run', 'content' => $json], '422' => ['description' => 'Invalid scope or confirmation', 'content' => $json]]]],
      '/revisions/maintenance/{jobRun}/progress' => ['get' => ['summary' => 'Read saved maintenance progress without advancing work', 'x-required-capability' => 'content.history.delete', 'responses' => ['200' => ['description' => 'State, deleted/converted counts and endpoint URLs', 'content' => $json]]]],
      '/revisions/maintenance/{jobRun}/step' => ['post' => ['summary' => 'Advance one short maintenance step under the saved scope and lease', 'x-required-capability' => 'content.history.delete', 'x-destructive' => true, 'responses' => ['200' => ['description' => 'Saved progress', 'content' => $json]]]],
      '/revisions/maintenance/{jobRun}/transition' => ['post' => ['summary' => 'Pause or cancel revision maintenance', 'x-required-capability' => 'content.history.delete', 'x-required-fields' => ['action'], 'description' => 'action is pause or cancel. Continue from a newly reviewed preview; generic job resume is refused.', 'responses' => ['200' => ['description' => 'Saved transition state', 'content' => $json]]]],
      ...$this->extensionCatalogPaths($json),
      '/plugins' => ['get' => ['summary' => 'List installed and registered plugins', 'x-required-capability' => 'plugins.read', 'responses' => ['200' => ['description' => 'Plugin status JSON', 'content' => $json], '403' => ['description' => 'Requires plugins.read capability', 'content' => $json]]]],
      '/plugins/install' => ['post' => ['summary' => 'Install a plugin ZIP disabled and automatically apply its database changes', 'x-required-capability' => 'plugins.install', 'x-consumes' => 'multipart/form-data', 'x-required-fields' => ['plugin_zip'], 'responses' => ['201' => ['description' => 'Installed plugin JSON', 'content' => $json], '403' => ['description' => 'Requires plugins.install capability', 'content' => $json], '422' => ['description' => 'Invalid plugin package JSON', 'content' => $json]]]],
      '/plugins/catalog-connection' => ['get' => ['summary' => 'Private catalog connection: show', 'x-required-capability' => 'plugins.manage', 'description' => 'Requires an installation-wide system token created by an active Super admin. Stored credentials are never returned.', 'responses' => ['200' => ['description' => 'Safe connection status', 'content' => $json], '403' => ['description' => 'Installation authority required', 'content' => $json], '422' => ['description' => 'Invalid pairing code', 'content' => $json], '503' => ['description' => 'Private catalog unavailable', 'content' => $json]]]],
      '/plugins/catalog-connection/pair' => ['post' => ['summary' => 'Private catalog connection: pair', 'x-required-capability' => 'plugins.manage', 'description' => 'Requires an installation-wide system token created by an active Super admin. Stored credentials are never returned.', 'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['type' => 'object', 'required' => ['code'], 'properties' => ['code' => ['type' => 'string', 'writeOnly' => true, 'pattern' => '^wbpair_[a-f0-9]{64}$']]]]]], 'responses' => ['200' => ['description' => 'Safe connection status', 'content' => $json], '403' => ['description' => 'Installation authority required', 'content' => $json], '422' => ['description' => 'Invalid pairing code', 'content' => $json], '503' => ['description' => 'Private catalog unavailable', 'content' => $json]]]],
      '/plugins/catalog-connection/check' => ['post' => ['summary' => 'Private catalog connection: check', 'x-required-capability' => 'plugins.manage', 'description' => 'Requires an installation-wide system token created by an active Super admin. Stored credentials are never returned.', 'responses' => ['200' => ['description' => 'Safe connection status', 'content' => $json], '403' => ['description' => 'Installation authority required', 'content' => $json], '422' => ['description' => 'Invalid pairing code', 'content' => $json], '503' => ['description' => 'Private catalog unavailable', 'content' => $json]]]],
      '/plugins/catalog-connection/disconnect' => ['post' => ['summary' => 'Private catalog connection: disconnect', 'x-required-capability' => 'plugins.manage', 'description' => 'Requires an installation-wide system token created by an active Super admin. Stored credentials are never returned.', 'responses' => ['200' => ['description' => 'Safe connection status', 'content' => $json], '403' => ['description' => 'Installation authority required', 'content' => $json], '422' => ['description' => 'Invalid pairing code', 'content' => $json], '503' => ['description' => 'Private catalog unavailable', 'content' => $json]]]],
      '/plugins/catalog' => ['get' => ['summary' => 'List compatible Plugin Catalog packages', 'x-required-capability' => 'plugins.read', 'responses' => ['200' => ['description' => 'Plugin Catalog JSON', 'content' => $json], '403' => ['description' => 'Requires plugins.read capability', 'content' => $json], '503' => ['description' => 'Plugin Catalog unavailable', 'content' => $json]]]],
      '/plugins/catalog/{plugin}' => ['get' => ['summary' => 'Show Plugin Catalog package details', 'x-required-capability' => 'plugins.read', 'parameters' => [$pathParameter('plugin', 'Catalog plugin handle')], 'responses' => ['200' => ['description' => 'Catalog plugin JSON', 'content' => $json], '404' => ['description' => 'Catalog plugin not found', 'content' => $json], '403' => ['description' => 'Requires plugins.read capability', 'content' => $json]]]],
      '/plugins/catalog/{plugin}/install' => ['post' => ['summary' => 'Install a checksum-verified catalog package disabled and automatically apply its database changes', 'x-required-capability' => 'plugins.install', 'parameters' => [$pathParameter('plugin', 'Catalog plugin handle')], 'responses' => ['201' => ['description' => 'Installed plugin JSON', 'content' => $json], '403' => ['description' => 'Requires plugins.install capability', 'content' => $json], '404' => ['description' => 'Catalog plugin not found', 'content' => $json], '422' => ['description' => 'Catalog package could not be installed', 'content' => $json]]]],
      '/plugins/catalog/{plugin}/update' => ['post' => ['summary' => 'Update an installed plugin and automatically apply its database changes', 'x-required-capability' => 'plugins.install', 'parameters' => [$pathParameter('plugin', 'Catalog plugin handle')], 'responses' => ['200' => ['description' => 'Updated plugin version JSON', 'content' => $json], '403' => ['description' => 'Requires plugins.install capability', 'content' => $json], '404' => ['description' => 'Installed or catalog plugin not found', 'content' => $json], '422' => ['description' => 'No newer compatible release or catalog update failed', 'content' => $json]]]],
      '/plugins/{plugin}/enable' => ['post' => ['summary' => 'Apply pending database changes and enable an installed plugin version', 'x-required-capability' => 'plugins.manage', 'responses' => ['200' => ['description' => 'Enabled plugin JSON', 'content' => $json], '403' => ['description' => 'Requires plugins.manage capability', 'content' => $json], '409' => ['description' => 'Plugin CMS version is incompatible', 'content' => $json]]]],
      '/plugins/{plugin}/setup' => ['post' => ['summary' => 'Run plugin setup migrations', 'x-required-capability' => 'plugins.setup', 'responses' => ['200' => ['description' => 'Plugin setup JSON', 'content' => $json], '403' => ['description' => 'Requires plugins.setup capability', 'content' => $json], '409' => ['description' => 'Plugin CMS version is incompatible or plugin must be enabled first', 'content' => $json]]]],
      '/plugins/{plugin}/disable' => ['post' => ['summary' => 'Disable a plugin', 'x-required-capability' => 'plugins.manage', 'responses' => ['200' => ['description' => 'Disabled plugin JSON', 'content' => $json], '403' => ['description' => 'Requires plugins.manage capability', 'content' => $json]]]],
      '/plugins/{plugin}' => ['delete' => ['summary' => 'Uninstall a disabled manually uploaded plugin without dropping plugin-owned tables', 'x-required-capability' => 'plugins.uninstall', 'responses' => ['200' => ['description' => 'Uninstalled plugin JSON', 'content' => $json], '403' => ['description' => 'Requires plugins.uninstall capability', 'content' => $json], '409' => ['description' => 'Plugin must be disabled and manually uploaded', 'content' => $json]]]],
      '/applications' => [
        'get' => ['summary' => 'List registered Embedded Applications', 'x-required-capability' => 'applications.read', 'x-filters' => ['render_mode', 'readiness', 'search'], 'responses' => ['200' => ['description' => 'Application registry JSON', 'content' => $json], '403' => ['description' => 'Requires applications.read capability', 'content' => $json]]],
        'post' => ['summary' => 'Create an Embedded Application definition', 'x-required-capability' => 'applications.write', 'responses' => ['201' => ['description' => 'Created application JSON', 'content' => $json], '403' => ['description' => 'Requires applications.write capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]],
      ],
      '/applications/{application}' => [
        'get' => ['summary' => 'Read one Embedded Application definition', 'x-required-capability' => 'applications.read', 'parameters' => [$pathParameter('application', 'Application handle')], 'responses' => ['200' => ['description' => 'Application definition JSON', 'content' => $json], '404' => ['description' => 'Application not found', 'content' => $json]]],
        'patch' => ['summary' => 'Update an Embedded Application definition', 'x-required-capability' => 'applications.write', 'responses' => ['200' => ['description' => 'Updated application JSON', 'content' => $json], '403' => ['description' => 'Requires applications.write capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]],
        'delete' => ['summary' => 'Delete an unused Embedded Application definition', 'x-required-capability' => 'applications.delete', 'responses' => ['200' => ['description' => 'Deleted application JSON', 'content' => $json], '403' => ['description' => 'Requires applications.delete capability', 'content' => $json], '422' => ['description' => 'Application is in use', 'content' => $json]]],
      ],
      '/applications/{application}/schema' => ['get' => ['summary' => 'Read one Embedded Application settings schema', 'x-required-capability' => 'applications.read', 'parameters' => [$pathParameter('application', 'Application handle')], 'responses' => ['200' => ['description' => 'Application settings schema JSON', 'content' => $json], '404' => ['description' => 'Application not found', 'content' => $json]]]],
      '/sites/{site}/applications/{application}/assets' => ['get' => ['summary' => 'List physical CSS, JavaScript, and managed HTML entry assets owned by one application on one site', 'x-required-capability' => 'applications.read', 'x-public-root' => '/site/{site_handle}/applications/{application_handle}/', 'responses' => ['200' => ['description' => 'Application asset list without file contents', 'content' => $json], '403' => ['description' => 'Requires applications.read capability', 'content' => $json]]]],
      '/sites/{site}/application-catalog' => [
        'get' => ['summary' => 'List private and installed iframe releases in the local pilot. Check catalog_error for offline results.', 'x-required-capability' => 'applications.read', 'responses' => ['200' => ['description' => 'Catalog, compatibility and installed releases', 'content' => $json]]],
        'post' => ['summary' => 'Install a verified release or activate an installed version in the single-site local pilot', 'x-required-capability' => 'applications.write',
          'x-required-fields' => ['operation', 'handle', 'version', 'sha256'],
          'x-workflow' => ['Use an unrestricted system token', 'install requires adopt_application_id for local definitions', 'activate requires application_id and accepts enable. Select an earlier verified release to roll back.'],
          'responses' => ['200' => ['description' => 'Release result', 'content' => $json], '403' => ['description' => 'Pilot or access denied'], '422' => ['description' => 'Release rejected']]],
      ],
      '/sites/{site}/applications/{application}/package' => ['post' => [
        'summary' => 'Install and activate an immutable versioned Embedded Application ZIP package',
        'x-required-capability' => 'applications.write',
        'requestBody' => ['required' => true, 'content' => ['multipart/form-data' => ['schema' => ['type' => 'object', 'required' => ['package'], 'properties' => ['package' => ['type' => 'string', 'format' => 'binary']]]]]],
        'x-max-package-size' => '50 MB',
        'x-workflow' => ['Increment the application version with PATCH /applications/{application}', 'Create a ZIP with index.html at its root and relative asset URLs', 'Upload the ZIP as multipart field package', 'Use the activated entry_url returned by this response'],
        'responses' => ['200' => ['description' => 'Installed package and activated application definition', 'content' => $json], '403' => ['description' => 'Requires applications.write capability', 'content' => $json], '404' => ['description' => 'Application not found', 'content' => $json], '422' => ['description' => 'Missing, invalid, unsafe, oversized, or already-installed package version', 'content' => $json]],
      ]],
      '/sites/{site}/applications/{application}/assets/{type}/{filename}' => [
        'get' => ['summary' => 'Read one physical application asset', 'x-required-capability' => 'applications.read', 'x-supported-types' => ['css', 'js', 'html'], 'responses' => ['200' => ['description' => 'Application asset including contents and checksum', 'content' => $json], '403' => ['description' => 'Requires applications.read capability', 'content' => $json]]],
        'put' => ['summary' => 'Create or replace one physical application asset', 'x-required-capability' => 'applications.write', 'x-supported-types' => ['css', 'js', 'html'], 'x-required-fields' => ['contents', 'expected_checksum'], 'x-public-path' => '/site/{site_handle}/applications/{application_handle}/{type}/{filename}', 'x-managed-html-public-path' => '/webblocks-applications/{application_handle}/index.html', 'x-note' => 'Filename is a safe basename whose extension must match the type; html accepts only index.html and activates the stable managed iframe entry URL. Read first and send the returned checksum; null creates a missing file. Replaced files receive a revision snapshot.', 'responses' => ['200' => ['description' => 'Written application asset', 'content' => $json], '403' => ['description' => 'Requires applications.write capability', 'content' => $json], '422' => ['description' => 'Validation or stale checksum JSON', 'content' => $json]]],
        'delete' => ['summary' => 'Delete one unreferenced physical application asset', 'x-required-capability' => 'applications.delete', 'x-required-fields' => ['expected_checksum'], 'x-note' => 'Deletion preserves a revision and is refused while the Embedded Application definition references the public path.', 'responses' => ['200' => ['description' => 'Deleted application asset', 'content' => $json], '403' => ['description' => 'Requires applications.delete capability', 'content' => $json], '422' => ['description' => 'Referenced, missing, invalid, or stale asset JSON', 'content' => $json]]],
      ],
      // Enabled plugins advertise their own OpenAPI paths (e.g. WebBlocks Commerce).
      ...$this->pluginDiscovery->openApiPaths(),
      '/pages' => ['get' => ['summary' => 'List pages', 'responses' => ['200' => ['description' => 'Pages JSON', 'content' => $json]]]],
      '/pages/{page}' => [
        'get' => ['summary' => 'Read page', 'parameters' => [['name' => 'page', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]], 'responses' => ['200' => ['description' => 'Page JSON', 'content' => $json]]],
        'delete' => ['summary' => 'Delete page', 'x-required-capability' => 'pages.delete', 'responses' => ['200' => ['description' => 'Deleted page JSON', 'content' => $json], '403' => ['description' => 'Requires pages.delete capability', 'content' => $json]]],
      ],
      '/pages/{page}/blocks' => ['patch' => [
        'summary' => 'Atomically update existing blocks and translations with owner-level revision checkpoints',
        'x-required-capability' => 'content.apply; shared-slots.write also required for Shared Slot source blocks',
        'parameters' => [['name' => 'page', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]],
        'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
          'type' => 'object', 'required' => ['updates'], 'properties' => ['updates' => [
            'type' => 'array', 'minItems' => 1, 'maxItems' => BatchUpdateBlockContentRequest::MAX_UPDATES,
            'items' => ['type' => 'object', 'required' => ['block_id', 'patch'], 'additionalProperties' => false, 'properties' => [
              'block_id' => ['type' => 'integer', 'minimum' => 1],
              'patch' => ['type' => 'object', 'minProperties' => 1, 'description' => 'Same safe fields and locale semantics as PATCH /blocks/{block}; no topology or publication fields.'],
            ]],
          ]],
        ]]]],
        'x-note' => 'All blocks must belong to the bound page. Patches run in input order and may address the same block in different locales. The existing per-block validators, type restrictions and permissions apply. Failure rolls back all content, versions and capture events; patch errors include a zero-based failed_update index. At most two complete owner snapshots are created, with unchanged snapshots eligible for normal reuse. Shared Slot sources capture Shared Slot history. No automatic grouping across requests, publication, topology changes or history deletion.',
        'responses' => [
          '200' => ['description' => 'page_id, updates_applied and unique updated_block_ids', 'content' => $json],
          '403' => ['description' => 'Capability or resource authority denied', 'content' => $json],
          '404' => ['description' => 'Page or a block in that page was not found', 'content' => $json],
          '422' => ['description' => 'Invalid batch or patch; no updates committed', 'content' => $json],
        ],
      ]],
      '/pages/{page}/publish' => ['post' => ['summary' => 'Publish page', 'x-required-capability' => 'content.publish', 'x-defaults' => ['include_page_owned_blocks' => false], 'responses' => ['200' => ['description' => 'Published page JSON', 'content' => $json], '403' => ['description' => 'Requires content.publish capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]]],
      '/pages/{page}/publish-page-owned-blocks' => ['post' => ['summary' => 'Publish page-owned blocks without changing page status', 'x-required-capability' => 'content.publish', 'responses' => ['200' => ['description' => 'Published blocks JSON', 'content' => $json], '403' => ['description' => 'Requires content.publish capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]]],
      '/pages/{page}/restore-draft' => ['post' => ['summary' => 'Restore a page to draft without deleting content', 'x-required-capability' => 'content.publish', 'parameters' => [['name' => 'page', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']], ['name' => 'X-WebBlocks-Confirm', 'in' => 'header', 'required' => true, 'schema' => ['type' => 'string', 'const' => '1']]], 'x-note' => 'Published, archived and in-review pages become draft. Native unpublish or return-to-draft permission applies to delegated users. Content, block states and existing HTML remain intact; publication and review timestamps are cleared. An already-draft page returns changed=false with no new revision. Shared Slot sources, restore candidates and staged updates are refused.', 'responses' => ['200' => ['description' => 'Draft page, from_status, changed and nullable revision_id', 'content' => $json], '403' => ['description' => 'Capability, site or native workflow policy denied'], '404' => ['description' => 'Unsupported or missing page'], '409' => ['description' => 'Staged update cannot use ordinary workflow'], '422' => ['description' => 'Confirmation or native transition validation failed']]]],
      '/pages/{page}/archive' => ['post' => ['summary' => 'Archive page', 'x-required-capability' => 'content.publish', 'x-note' => 'Takes the page off the public site: archived pages return 404 and their page-linked menu items stop rendering. Allowed from in_review and published; draft pages are not archivable, re-archiving an archived page is a no-op success, and staged update pages are rejected (promote or delete those instead). Reverse with POST /pages/{page}/publish.', 'responses' => ['200' => ['description' => 'Archived page JSON', 'content' => $json], '403' => ['description' => 'Requires content.publish capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]]],
      '/pages/{page}/staged-update' => ['delete' => ['summary' => 'Discard an active draft staged update', 'x-required-capability' => 'content.apply', 'x-note' => 'Deletes only the technical staged page. The published source page and its versions are unchanged. Successful promotion deletes the staged page automatically.', 'responses' => ['200' => ['description' => 'Discarded staged update JSON', 'content' => $json], '403' => ['description' => 'Requires content.apply capability', 'content' => $json], '422' => ['description' => 'Page is not an active draft staged update', 'content' => $json]]]],
      '/pages/{page}/sync-layout-slots' => ['post' => ['summary' => 'Create missing starter slots (skips optional sidebars)', 'x-required-capability' => 'content.apply', 'responses' => ['200' => ['description' => 'Synced page slots JSON', 'content' => $json], '403' => ['description' => 'Requires content.apply capability', 'content' => $json]]]],
      '/pages/{page}/layout' => ['patch' => ['summary' => 'Change an existing page\'s Page Layout', 'x-required-capability' => 'content.apply', 'x-required-fields' => ['layout (Page Layout handle)'], 'x-note' => 'A page can retain its assigned inactive layout. For Columns, the optional column_sidebars array accepts sidebar-left and sidebar-right. An omitted list preserves existing sides. Resolve populated or bound slots before changing their placement. Call sync-layout-slots separately to add missing starter slots.', 'responses' => ['200' => ['description' => 'Updated page JSON', 'content' => $json], '403' => ['description' => 'Requires content.apply capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]]],
      '/pages/{page}/seo-check' => ['get' => [
        'summary' => 'Inspect a saved page in one enabled content language without blocking publication',
        'x-required-capability' => 'content.read',
        'parameters' => [
          ['name' => 'page', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']],
          ['name' => 'locale', 'in' => 'query', 'schema' => ['type' => 'string'], 'description' => 'Enabled site language with a page translation; omitted uses the site default.'],
        ],
        'x-note' => 'Same report as the panel SEO check. Saved preview includes page-owned draft blocks and published shared content. Report groups technical, editorial and not_checked, uses stable finding codes, and always has publication_blocked=false. No URL crawling, script execution, live HTTP/indexability test, performance measurement or cross-page comparison. Failed or incomplete renders are explicitly not_checked. No stored individual report or publication mutation. Findings include bounded examples and editing targets; metadata reports translation/site provenance, and source_version/stale identify saved-source freshness.',
        'responses' => ['200' => ['description' => 'SEO report JSON', 'content' => $json], '403' => ['description' => 'Capability or site permission denied'], '404' => ['description' => 'Page not renderable'], '422' => ['description' => 'Invalid or unavailable content language']],
      ]],
      '/pages/{page}/seo-check/freshness' => ['get' => [
        'summary' => 'Check saved SEO report freshness without rendering again',
        'x-required-capability' => 'content.read',
        'parameters' => [
          ['name' => 'locale', 'in' => 'query', 'schema' => ['type' => 'string']],
          ['name' => 'source_version', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$']],
        ],
        'x-note' => 'Returns stale=true when the conservative saved-content generation or runtime version changed. Does not verify external provider data or live HTTP. Same page/site access as seo-check.',
        'responses' => ['200' => ['description' => 'Freshness JSON', 'content' => $json]],
      ]],
      '/sites/{site}/seo-audits' => [
        'get' => [
          'summary' => 'Read a site saved-content SEO audit with grouped topics, editing sources, verification and raw evidence',
          'x-required-capability' => 'content.read',
          'x-query-parameters' => ['audit selects a run owned by this site; omission selects latest', 'locale, page_id, status, category, code and link_state filter results', 'topic selects a grouped finding code or reviewable link state; source selects a returned f-ID or l-ID', 'compare selects an earlier site-owned baseline; omission uses the saved comparison baseline', 'per_page accepts 1–100; pages_page, findings_page, links_page, sources_page and affected_page paginate independently'],
          'x-note' => 'Passive, private/no-store read. Session/personal access requires current cms.pages.read, cms.navigation.read and cms.shared-slots.read in this site; tokens retain their site upper bounds. Reports distinguish saved rendered links from unplaced navigation definitions. complete requires all supported checks finished against an unchanged source. Scope exclusions are explicit. No live HTTP, Google data, automatic content changes or publication.',
          'responses' => ['200' => ['description' => 'Audit, history and paginated evidence JSON', 'content' => $json], '403' => ['description' => 'Capability or site permission denied'], '404' => ['description' => 'Selected audit is not owned by this site']],
        ],
        'post' => [
          'summary' => 'Request a saved-content SEO audit',
          'x-optional-fields' => ['content_scope: published (default), preparation (draft/in_review), or all (includes archived)', 'compare: earlier audit ID in this site, retained as the comparison baseline'],
          'x-required-capability' => 'content.read',
          'x-note' => 'Queues evidence work only; does not scan in the request or edit content. Reuses an active current run with matching scope; a different active scope returns 409. Explicit panel steps need no cron; independent continuation is optional. Retains ten recent runs and protects the active comparison baseline during processing. Verification requires a complete current run, matching scope/languages/CMS version, and complete coverage of the affected page/language pairs. Absence describes saved content, not publication or live delivery. A source change invalidates the run.',
          'responses' => ['202' => ['description' => 'Queued or existing audit identity', 'content' => $json]],
        ],
      ],
      '/sites/{site}/seo-audits/{seoAudit}/{action}' => ['post' => [
        'summary' => 'Pause, resume or retry a site-owned SEO audit',
        'x-required-capability' => 'content.read',
        'parameters' => [['name' => 'action', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string', 'enum' => ['pause', 'resume', 'retry']]]],
        'x-note' => 'Pause/resume retain progress. Retry rechecks incomplete evidence and recomputes cross-page findings. Expiring SQL worker leases recover interrupted batches. Invalid transitions return 409; changed sources require a new run. Site/audit parent binding is enforced.',
        'responses' => ['202' => ['description' => 'Audit operation accepted', 'content' => $json], '404' => ['description' => 'Audit is not owned by this site'], '409' => ['description' => 'Transition not allowed']],
      ]],
      '/pages/{page}/render' => ['get' => ['summary' => 'Render a page the way the browser admin preview renders it', 'x-required-capability' => 'content.read', 'x-query-parameters' => ['format=html returns the markup itself instead of JSON', 'locale selects which translation to render; defaults to the site default locale'], 'x-note' => 'Draft blocks are included and the response is noindex, so this shows work in progress without publishing it. This is how a tool verifies what it built rather than trusting the JSON it just wrote.', 'responses' => ['200' => ['description' => 'Rendered page JSON, or HTML when format=html', 'content' => $json], '403' => ['description' => 'Requires content.read capability', 'content' => $json], '422' => ['description' => 'Page is not renderable, or has no translation for the requested locale', 'content' => $json]]]],
      '/pages/{page}/versions' => ['get' => ['summary' => 'List saved page versions with change summaries', 'x-required-capability' => 'content.read', 'x-query-parameters' => ['page selects the result page', 'per_page accepts 1–100 and defaults to 50'], 'responses' => ['200' => ['description' => 'Paginated version list JSON', 'content' => $json]]]],
      '/pages/{page}/versions/{revision}' => ['get' => ['summary' => 'Review one saved page version against the current page', 'x-required-capability' => 'content.read', 'parameters' => [['name' => 'restore_scope', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['full_page', 'page_fields', 'page_locale'], 'default' => 'full_page']], ['name' => 'locale_id', 'in' => 'query', 'schema' => ['type' => 'integer'], 'description' => 'Required for a language-specific scope.']], 'x-note' => 'Returns comparison, locale_plan with field changes and blocking issues, reference health, and the candidate for the selected scope/language.', 'responses' => ['200' => ['description' => 'Version review JSON', 'content' => $json], '404' => ['description' => 'Version does not belong to page', 'content' => $json]]]],
      '/pages/{page}/versions/{revision}/candidate' => ['post' => ['summary' => 'Prepare an isolated restore candidate for preview', 'x-required-capability' => 'content.apply', 'requestBody' => ['required' => false, 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['restore_scope' => ['type' => 'string', 'enum' => ['full_page', 'page_fields', 'page_locale'], 'default' => 'full_page'], 'locale_id' => ['type' => 'integer', 'description' => 'Required for page_fields and page_locale. Must be enabled for this site and present in the historical version.']]]]]], 'x-note' => 'Does not change the current page. Binds restore_scope and locale_id to the candidate and returns an authenticated noindex preview of the current structure with the selected-language overlay. Other languages and excluded shared/plugin/external/HTML content remain current.', 'responses' => ['201' => ['description' => 'Candidate JSON', 'content' => $json], '409' => ['description' => 'Version has missing required references', 'content' => $json]]]],
      '/pages/{page}/version-candidates/{candidate}/apply' => ['post' => ['summary' => 'Apply a reviewed restore candidate to the current page', 'x-required-capability' => 'content.apply + content.publish', 'x-destructive' => true, 'x-safety' => 'Refused when the source page changed after candidate preparation or translations would be removed without explicit confirmation for the exact affected locale IDs. Captures a pre-restore safety version before replacement.', 'requestBody' => ['required' => false, 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['confirm_locale_restore' => ['type' => 'boolean', 'description' => 'Must be true for a language-specific candidate. Scope and language are immutable and cannot be overridden on apply.'], 'confirm_translation_removal' => ['type' => 'boolean', 'description' => 'Must be true to authorize removal of the listed translations.'], 'translation_removal_locale_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Exact locale_id values from translation_removals returned by review or candidate preparation.']]]]]], 'responses' => ['200' => ['description' => 'Applied result JSON', 'content' => $json], '409' => ['description' => 'Candidate is stale, inactive, requires exact translation-removal confirmation, or language restore is blocked (locale_restore_blocked with issues). Language apply verifies source, history and preview fingerprints, updates selected rows transactionally, preserves current workflow status, and saves full safety/result versions.', 'content' => $json]]]],
      '/pages/{page}/version-candidates/{candidate}' => ['delete' => ['summary' => 'Discard an isolated restore candidate', 'x-required-capability' => 'content.apply', 'x-note' => 'Deletes only the technical preview page; the current page and saved version are unchanged.', 'responses' => ['200' => ['description' => 'Discarded result JSON', 'content' => $json]]]],
      '/pages/{page}/translations' => ['get' => ['summary' => 'List a page\'s translations with their SEO and Open Graph overrides', 'responses' => ['200' => ['description' => 'Page translations JSON', 'content' => $json]]]],
      '/pages/{page}/translations/{locale}' => ['post' => ['summary' => 'Add a page translation for a locale', 'x-required-capability' => 'content.apply', 'x-required-fields' => ['name'], 'x-supported-fields' => ['name', 'slug', 'path', 'seo_title', 'seo_description', 'seo_keywords', 'list_excerpt', 'og_title', 'og_description', 'og_image_media_id'], 'x-note' => 'The locale segment accepts a locale code or ID and must already be enabled for the page site. Omit slug and path to derive both from the name.', 'responses' => ['201' => ['description' => 'Created page translation JSON', 'content' => $json], '403' => ['description' => 'Requires content.apply capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]]],
      '/pages/{page}/translations/{translation}' => ['patch' => ['summary' => 'Update localized page identity and page-level SEO metadata', 'x-required-capability' => 'content.apply', 'x-supported-fields' => ['name', 'slug', 'path', 'seo_title', 'seo_description', 'seo_keywords', 'list_excerpt', 'og_title', 'og_description', 'og_image_media_id'], 'x-note' => 'Partial: only the fields present are written. Send null to clear an optional field. Slug and path always move together: sending path re-derives the slug from its last segment, and sending slug alone moves the page to /{slug}. Renaming the default-locale translation renames the page itself, because Page title and slug read through to it.', 'responses' => ['200' => ['description' => 'Updated page translation JSON', 'content' => $json], '403' => ['description' => 'Requires content.apply capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]]],
      '/sites/{site}/public-theme' => ['post' => ['summary' => 'Update safe site public theme preset', 'x-required-capability' => 'site-settings.write', 'responses' => ['200' => ['description' => 'Updated site JSON', 'content' => $json], '403' => ['description' => 'Requires site-settings.write capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]]],
      '/sites/{site}/branding' => ['patch' => ['summary' => 'Update safe site public branding fields such as favicon media', 'x-required-capability' => 'site-settings.write', 'x-supported-fields' => ['display_name', 'tagline', 'favicon_media_id', 'social_image_media_id', 'brand_accent', 'brand_accent_secondary', 'brand_surface', 'brand_text', 'brand_font_heading', 'brand_font_body'], 'x-public-site-branding-note' => 'Use Media Library image ids so changes remain visible in the admin Site Branding tab; do not overwrite /cms/brand product assets.', 'responses' => ['200' => ['description' => 'Updated site branding JSON', 'content' => $json], '403' => ['description' => 'Requires site-settings.write capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]]],
      '/sites/{site}/seo' => ['patch' => ['summary' => 'Set the site SEO defaults every page inherits without its own override', 'x-required-capability' => 'site-settings.write', 'x-supported-fields' => ['seo_title', 'seo_description', 'seo_keywords'], 'x-note' => 'Partial: only the fields present are written, and null clears one. Page-level overrides live on the page translation; see PATCH /pages/{page}/translations/{translation}.', 'responses' => ['200' => ['description' => 'Updated site JSON', 'content' => $json], '403' => ['description' => 'Requires site-settings.write capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]]],
      '/sites/{site}/notifications' => [
        'get' => ['summary' => 'Read shared site message notification policy, aggregate delivery status and recorded scheduler health', 'x-required-capability' => 'content.read', 'responses' => ['200' => ['description' => 'Site notification policy JSON', 'content' => $json]]],
        'patch' => ['summary' => 'Update shared site message notification policy', 'x-required-capability' => 'site-settings.write', 'x-supported-fields' => ['notification_mode', 'notification_frequency', 'batch_minutes', 'daily_summary', 'summary_hour'], 'x-supported-values' => ['notification_mode' => ['full', 'alert_only'], 'notification_frequency' => ['immediate', 'batched', 'daily']], 'x-note' => 'Participating plugins inherit this site policy. New sites default to alert_only, batched (10 minutes) and a 09:00 daily summary in the site timezone. Existing sites retain full/immediate without reminders. Daily summaries contain counts and protected inbox links only. Laravel scheduler must run every minute. CMS 1.95.1 exposes scheduler_health with actual scheduled heartbeat and completed-run timestamps; unverified/delayed execution is not healthy. The host administrator installs cron, and manual dispatch does not certify scheduling.', 'responses' => ['200' => ['description' => 'Updated policy JSON', 'content' => $json], '403' => ['description' => 'Capability or site access denied', 'content' => $json], '422' => ['description' => 'Invalid policy fields or values', 'content' => $json]]],
      ],
      '/sites/{site}/contact-recipient' => ['patch' => ['summary' => 'Set the address contact form submissions are mailed to', 'x-required-capability' => 'site-settings.write', 'x-supported-fields' => ['contact_recipient_email'], 'x-note' => 'Send an empty value to fall back to the system recipient. A contact form built through the API does nothing useful until this is set.', 'responses' => ['200' => ['description' => 'Updated site JSON', 'content' => $json], '403' => ['description' => 'Requires site-settings.write capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]]],
      '/sites/{site}/locales' => ['put' => ['summary' => 'Set which locales a site publishes in', 'x-required-capability' => 'site-settings.write', 'x-required-fields' => ['locale_ids'], 'x-note' => 'Replaces the whole set. The default locale is always kept. Locales must be globally enabled first via POST/PATCH /locales, and a locale that still has page translations on this site is refused rather than detached.', 'responses' => ['200' => ['description' => 'Updated site JSON', 'content' => $json], '403' => ['description' => 'Requires site-settings.write capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]]],
      '/sites/{site}/consent' => [
        'get' => ['summary' => 'Read site cookie/privacy settings, ready-made and custom services, cookie descriptions and locale text overrides', 'x-required-capability' => 'consent.read', 'responses' => ['200' => ['description' => 'Site consent configuration', 'content' => $json]]],
        'patch' => ['summary' => 'Update independent site consent settings', 'x-required-capability' => 'consent.write', 'x-supported-fields' => ['enabled', 'lifetime_days', 'privacy_url', 'position'], 'responses' => ['200' => ['description' => 'Updated consent configuration', 'content' => $json]]],
      ],
      '/sites/{site}/consent/services/{service}' => [
        'put' => ['summary' => 'Create/update a ready-made override or custom service. Executable source changes additionally require system-only consent.code.write.', 'x-required-capability' => 'consent.write', 'x-supported-fields' => ['provider', 'name', 'description', 'category', 'enabled', 'privacy_url', 'script_url', 'cookies'], 'responses' => ['200' => ['description' => 'Updated service and permission revision', 'content' => $json]]],
        'delete' => ['summary' => 'Remove custom service or disable a ready-made provider without restoring its default', 'x-required-capability' => 'consent.write', 'responses' => ['200' => ['description' => 'Service disabled or removed', 'content' => $json]]],
      ],
      '/sites/{site}/consent/texts' => ['put' => ['summary' => 'Update text overrides for an enabled site locale; blank values restore defaults', 'x-required-capability' => 'consent.write', 'x-supported-fields' => ['locale', 'texts'], 'responses' => ['200' => ['description' => 'Updated site/locale consent copy', 'content' => $json]]]],
      '/sites/{site}/head' => ['patch' => ['summary' => 'Set the site custom head HTML injected into the public <head>', 'x-required-capability' => 'site-settings.write', 'x-supported-fields' => ['custom_head_html'], 'x-head-html-note' => 'Raw operator-authored markup (verification meta tags, SEO tags, analytics snippets) emitted verbatim into every public page <head> for this site. Send an empty custom_head_html to clear it. Trusted operator input by design; never populate from untrusted sources.', 'responses' => ['200' => ['description' => 'Updated site JSON', 'content' => $json], '403' => ['description' => 'Requires site-settings.write capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]]],
      '/sites/{site}/timezone' => ['patch' => ['summary' => "Update a site's own timezone", 'x-required-capability' => 'site-settings.write', 'x-supported-fields' => ['timezone'], 'x-timezone-note' => 'A standard IANA identifier such as Europe/Berlin. Anything resolved as local wall-clock time for this site — for example a plugin\'s booking availability windows — is interpreted against this value, falling back to the install-wide system timezone when blank.', 'responses' => ['200' => ['description' => 'Updated site JSON', 'content' => $json], '403' => ['description' => 'Requires site-settings.write capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]]],
      '/sites/{site}/assets/{type}' => [
        'get' => ['summary' => 'Read canonical physical site CSS or JS override file', 'x-required-capability' => 'site-assets.read', 'x-supported-types' => ['css', 'js'], 'x-readiness' => 'asset.readiness reports whether CMS can create or write the canonical physical file', 'x-css-guidance' => 'asset.guidance explains token-first, mode-aware site.css expectations so Light/Dark/Auto mode remains consistent.', 'x-css-analysis' => 'asset.analysis.mode_awareness reports pass/warning status, literal color signals, detected anti-patterns, warning messages, and recommended --wb-public-* tokens for CSS assets.', 'responses' => ['200' => ['description' => 'Site asset JSON with contents, checksum, readiness, guidance, and CSS analysis', 'content' => $json], '403' => ['description' => 'Requires site-assets.read capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]],
        'put' => ['summary' => 'Write canonical physical site CSS or JS override file with checksum protection', 'x-required-capability' => 'site-assets.write', 'x-supported-types' => ['css', 'js'], 'x-required-fields' => ['contents', 'expected_checksum'], 'x-physical-paths' => ['public/site/{site_handle}/css/site.css', 'public/site/{site_handle}/js/site.js'], 'x-css-guidance' => 'For CSS writes, prefer native block settings and public theme/WebBlocks UI custom properties; avoid hard-coded light/dark page palettes that bypass mode behavior.', 'x-css-analysis' => 'CSS writes return asset.analysis.mode_awareness; warning status is advisory and should be reviewed or fixed by migration/new-site tools before completion.', 'x-permission-failure' => 'Returns JSON 422 with errors.0.path = asset.write and asset.readiness instead of an HTML server error', 'responses' => ['200' => ['description' => 'Updated site asset JSON', 'content' => $json], '403' => ['description' => 'Requires site-assets.write capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]],
      ],
      '/sites/{site}/fonts' => [
        'get' => ['summary' => 'List immutable WOFF2 fonts owned by this site', 'x-required-capability' => 'site-assets.read', 'responses' => ['200' => ['description' => 'Fonts with filename, size, checksum, public_path and portable css_url', 'content' => $json]]],
        'post' => ['summary' => 'Upload an immutable site font without changing CSS', 'x-required-capability' => 'site-assets.write', 'x-note' => 'System token owned by an active Super admin, respecting allowed_site_ids. Multipart file: WOFF2 only, at most 2097152 bytes. Filename and WOFF2 header are validated. Content-addressed files are not overwritten or deleted. Repeated binary uploads return the existing file. Use returned css_url relative to css/site.css; font files travel with site export and backup.', 'requestBody' => ['required' => true, 'content' => ['multipart/form-data' => ['schema' => ['type' => 'object', 'required' => ['file'], 'properties' => ['file' => ['type' => 'string', 'format' => 'binary']]]]]], 'responses' => ['201' => ['description' => 'Font metadata', 'content' => $json], '403' => ['description' => 'Capability, actor or site denied', 'content' => $json], '422' => ['description' => 'Invalid font or write failure', 'content' => $json]]],
      ],
      '/sites/{site}/fonts/{font}' => [
        'delete' => ['summary' => 'Delete an unused site font after confirmation and checksum validation', 'x-required-capability' => 'site-assets.write', 'x-required-fields' => ['expected_checksum', 'confirmed'], 'x-note' => 'Refused when current CSS/JS or retained asset history references the filename or checksum; corrupt history fails closed. System-token and site scope checks match font upload.', 'responses' => ['200' => ['description' => 'Font deleted', 'content' => $json], '404' => ['description' => 'Font not found in this site', 'content' => $json], '422' => ['description' => 'Missing confirmation, checksum mismatch, referenced font or deletion failure', 'content' => $json]]],
      ],
      '/sites/{site}/assets/{type}/history' => ['get' => ['summary' => 'List saved CSS/JS revisions newest first; page query, 20 per page', 'x-required-capability' => 'site-assets.read', 'responses' => ['200' => ['description' => 'Revision metadata and pagination; retention policy applies', 'content' => $json]]]],
      '/sites/{site}/assets/{type}/history/{revision}' => ['get' => ['summary' => 'Read a checksum-verified saved CSS/JS revision', 'x-required-capability' => 'site-assets.read', 'responses' => ['200' => ['description' => 'Revision contents, checksum and size', 'content' => $json], '404' => ['description' => 'Revision not found in this site and type', 'content' => $json]]]],
      '/sites/{site}/assets/{type}/history/{revision}/restore' => ['post' => ['summary' => 'Restore a saved CSS/JS file immediately, saving current contents first', 'x-required-capability' => 'site-assets.write', 'x-required-fields' => ['expected_checksum', 'confirmed'], 'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['type' => 'object', 'required' => ['expected_checksum', 'confirmed'], 'properties' => ['expected_checksum' => ['type' => ['string', 'null']], 'confirmed' => ['type' => 'boolean', 'const' => true]]]]]], 'responses' => ['200' => ['description' => 'Restored asset', 'content' => $json], '422' => ['description' => 'Confirmation missing, stale checksum, damaged revision or write failure', 'content' => $json]]]],
      '/locales' => [
        'get' => ['summary' => 'List locales', 'responses' => ['200' => ['description' => 'Locales JSON', 'content' => $json]]],
        'post' => ['summary' => 'Create a locale', 'x-required-capability' => 'site-settings.write', 'x-preferred-field' => 'locale_option from GET /webadmin/api/locale-options', 'x-supported-fields' => ['locale_option', 'code', 'name', 'is_default', 'is_enabled'], 'x-default-locale-behavior' => 'Setting is_default=true makes the locale enabled and demotes other default locales through the normal CMS locale invariant.', 'responses' => ['201' => ['description' => 'Created locale JSON', 'content' => $json], '403' => ['description' => 'Requires site-settings.write capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]],
      ],
      '/locale-options' => [
        'get' => ['summary' => 'List standard locale options for locale creation', 'responses' => ['200' => ['description' => 'Locale option catalog JSON', 'content' => $json]]],
      ],
      '/locales/{locale}' => [
        'patch' => ['summary' => 'Update safe locale fields', 'x-required-capability' => 'site-settings.write', 'x-preferred-field' => 'locale_option from GET /webadmin/api/locale-options when changing the locale identity', 'x-supported-fields' => ['locale_option', 'code', 'name', 'is_default', 'is_enabled'], 'x-default-locale-behavior' => 'The default locale must stay enabled; setting is_default=true demotes other default locales through the normal CMS locale invariant.', 'responses' => ['200' => ['description' => 'Updated locale JSON', 'content' => $json], '403' => ['description' => 'Requires site-settings.write capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]],
      ],
      '/engagement/comments' => ['get' => ['summary' => 'List public Comments block submissions for AI/operator feedback analysis', 'x-required-capability' => 'engagement.read', 'x-filters' => ['status', 'site_id', 'page_id', 'block_id', 'search', 'per_page'], 'x-privacy' => 'Visitor hash, IP hash, and user-agent values are not exposed.', 'responses' => ['200' => ['description' => 'Comments JSON', 'content' => $json], '403' => ['description' => 'Requires engagement.read capability', 'content' => $json]]]],
      '/engagement/comments/{comment}' => ['patch' => ['summary' => 'Moderate a public comment by changing its status', 'x-required-capability' => 'engagement.moderate', 'x-supported-statuses' => CommentEntry::statuses(), 'x-note' => 'Approving an already approved comment preserves the original approver and approval time.', 'responses' => ['200' => ['description' => 'Updated comment JSON', 'content' => $json], '403' => ['description' => 'Requires engagement.moderate capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]]],
      '/engagement/ratings' => ['get' => ['summary' => 'List public Rating block submissions and aggregate summaries', 'x-required-capability' => 'engagement.read', 'x-filters' => ['status', 'site_id', 'page_id', 'block_id', 'per_page'], 'x-privacy' => 'Visitor hash, IP hash, and user-agent values are not exposed.', 'responses' => ['200' => ['description' => 'Ratings JSON', 'content' => $json], '403' => ['description' => 'Requires engagement.read capability', 'content' => $json]]]],
      '/content/validate' => ['post' => ['summary' => 'Validate content plan', 'x-supported-modes' => $this->contentModes(), 'responses' => ['200' => ['description' => 'Valid plan JSON', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]]],
      '/content/apply' => ['post' => ['summary' => 'Apply content plan', 'x-supported-modes' => $this->contentModes(), 'x-mode-capabilities' => ['promote_staged_page_update' => 'content.publish plus content.apply'], 'x-optional-fields' => ['create_restore_point (boolean) takes a full system backup restore point before applying; requires backups.create and aborts the apply if the backup fails. The response includes a restore_point object on success.'], 'responses' => ['201' => ['description' => 'Applied plan JSON (includes restore_point when create_restore_point was requested)', 'content' => $json], '403' => ['description' => 'Promote requires content.publish; restore point requires backups.create', 'content' => $json], '409' => ['description' => 'Requested restore point could not be created; nothing was applied', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]]],
      '/navigation-menus' => ['get' => ['summary' => 'List navigation menus', 'responses' => ['200' => ['description' => 'Navigation JSON', 'content' => $json]]], 'post' => ['summary' => 'Create navigation menu items', 'x-required-capability' => 'navigation.write', 'responses' => ['201' => ['description' => 'Created navigation JSON', 'content' => $json], '403' => ['description' => 'Requires navigation.write capability', 'content' => $json]]]],
      '/navigation-menus/{navigationMenu}' => ['get' => ['summary' => 'Read navigation menu', 'responses' => ['200' => ['description' => 'Navigation JSON', 'content' => $json]]]],
      '/navigation-menus/{navigationMenu}/items' => ['post' => ['summary' => 'Create navigation item', 'x-required-capability' => 'navigation.write', 'responses' => ['201' => ['description' => 'Created navigation item JSON', 'content' => $json], '403' => ['description' => 'Requires navigation.write capability', 'content' => $json]]]],
      '/navigation-menus/{navigationMenu}/items/reorder' => ['patch' => ['summary' => 'Reorder navigation items', 'x-required-capability' => 'navigation.write', 'x-required-fields' => ['items'], 'x-note' => 'Payload must include every item in the selected site/menu exactly once.', 'responses' => ['200' => ['description' => 'Reordered navigation JSON', 'content' => $json], '403' => ['description' => 'Requires navigation.write capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]]],
      '/navigation-menus/{navigationMenu}/items/{item}' => [
        'patch' => ['summary' => 'Update navigation item', 'x-required-capability' => 'navigation.write', 'x-supported-fields' => ['label', 'title', 'url', 'link_type', 'page_id', 'target', 'visibility', 'sort_order', 'position', 'parent_id', 'icon', 'locale'], 'x-note' => 'Partial: untouched fields keep their stored values without re-validation. With a non-default locale (enabled for the item site), label/title is stored as a locale-keyed translation row and the canonical title stays untouched; other fields in the same request remain shared and apply to the item itself. Without locale, or with the site default locale, label/title writes the canonical title. Stored per-locale titles are exposed as title_translations on item reads.', 'responses' => ['200' => ['description' => 'Updated navigation item JSON', 'content' => $json], '403' => ['description' => 'Requires navigation.write capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]],
        'delete' => ['summary' => 'Delete navigation item', 'x-required-capability' => 'navigation.delete', 'x-child-policy' => 'Items with child items are rejected; delete or reorder children first.', 'responses' => ['200' => ['description' => 'Deleted navigation item JSON', 'content' => $json], '403' => ['description' => 'Requires navigation.delete capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]],
      ],
      '/shared-slots' => ['get' => ['summary' => 'List Shared Slots', 'responses' => ['200' => ['description' => 'Shared Slots JSON', 'content' => $json]]], 'post' => ['summary' => 'Create Shared Slot', 'responses' => ['201' => ['description' => 'Created Shared Slot JSON', 'content' => $json]]]],
      '/shared-slots/{sharedSlot}' => [
        'get' => ['summary' => 'Read Shared Slot', 'responses' => ['200' => ['description' => 'Shared Slot JSON', 'content' => $json]]],
        'patch' => ['summary' => 'Update Shared Slot label, handle, slot type, layout, or active status', 'x-required-capability' => 'shared-slots.write', 'x-supported-fields' => ['label', 'handle', 'slot', 'layout', 'is_active'], 'x-note' => 'Partial: only the fields present are written. Moving a Shared Slot to another site is a browser admin operation and is rejected here.', 'responses' => ['200' => ['description' => 'Updated Shared Slot JSON', 'content' => $json], '403' => ['description' => 'Requires shared-slots.write capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]],
        'delete' => ['summary' => 'Delete a Shared Slot no page slot references', 'x-required-capability' => 'shared-slots.delete', 'x-note' => 'Uses the browser admin guard: a Shared Slot still referenced by any page slot is never deleted, and the 422 response lists the referencing page slots.', 'responses' => ['200' => ['description' => 'Deletion JSON', 'content' => $json], '403' => ['description' => 'Requires shared-slots.delete capability', 'content' => $json], '409' => ['description' => 'Shared Slot reference columns are not migrated yet', 'content' => $json], '422' => ['description' => 'Shared Slot is still referenced by page slots', 'content' => $json]]],
      ],
      '/shared-slots/{sharedSlot}/blocks' => [
        'post' => ['summary' => 'Create Shared Slot block', 'x-required-capability' => 'shared-slots.write', 'x-supported-fields' => ['locale', 'type', 'settings', 'translations', 'children', 'media_id', 'mobile_media_id', 'parent_id', 'parent_block_id'], 'responses' => ['201' => ['description' => 'Created Shared Slot block JSON', 'content' => $json]]],
        'delete' => ['summary' => 'Clear every block from a Shared Slot (enables clear-and-replace)', 'x-required-capability' => 'shared-slots.write plus content.blocks.delete', 'x-note' => 'Rebuilds assignments on every page using the slot and captures a Shared Slot revision.', 'responses' => ['200' => ['description' => 'Cleared blocks JSON with deleted_blocks_count', 'content' => $json], '403' => ['description' => 'Requires shared-slots.write and content.blocks.delete capabilities', 'content' => $json]]],
      ],
      '/shared-slots/{sharedSlot}/blocks/reorder' => ['patch' => ['summary' => 'Reorder a Shared Slot block sibling group', 'x-required-capability' => 'shared-slots.write', 'x-required-fields' => ['blocks'], 'x-note' => 'blocks must contain every sibling id for one parent group exactly once, in the desired order.', 'responses' => ['200' => ['description' => 'Reordered blocks JSON', 'content' => $json], '403' => ['description' => 'Requires shared-slots.write capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]]],
      '/shared-slots/{sharedSlot}/blocks/{block}' => ['delete' => ['summary' => 'Delete a single Shared Slot block and its subtree', 'x-required-capability' => 'shared-slots.write plus content.blocks.delete', 'x-note' => 'Deleting an already-published Shared Slot block immediately affects every assigned page; a Shared Slot revision is captured.', 'parameters' => [['name' => 'block', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]], 'responses' => ['200' => ['description' => 'Deletion JSON with deleted_blocks_count', 'content' => $json], '403' => ['description' => 'Requires shared-slots.write and content.blocks.delete capabilities', 'content' => $json], '422' => ['description' => 'Block is not in this Shared Slot', 'content' => $json]]]],
      '/shared-slots/{sharedSlot}/publish-blocks' => ['post' => ['summary' => 'Publish Shared Slot blocks', 'x-required-capability' => 'shared-slots.write plus content.publish', 'responses' => ['200' => ['description' => 'Published Shared Slot blocks JSON', 'content' => $json], '403' => ['description' => 'Requires shared-slots.write and content.publish capabilities', 'content' => $json]]]],
      '/media' => [
        'get' => ['summary' => 'List Media items for API-safe media assignment', 'x-required-capability' => 'media.read; content.read accepted for transitional compatibility', 'parameters' => [
          ['name' => 'kind', 'in' => 'query', 'schema' => ['type' => 'string']],
          ['name' => 'search', 'in' => 'query', 'schema' => ['type' => 'string']],
          ['name' => 'search_mode', 'in' => 'query', 'description' => 'Literal mode treats % and _ as text. Pattern mode preserves legacy wildcard matching.', 'schema' => ['type' => 'string', 'enum' => array_column(MediaSearchMode::cases(), 'value'), 'default' => MediaSearchMode::Pattern->value]],
        ], 'responses' => ['200' => ['description' => 'Media JSON', 'content' => $json], '403' => ['description' => 'Requires media.read capability', 'content' => $json], '422' => ['description' => 'Invalid search mode', 'content' => $json]]],
        'post' => ['summary' => 'Upload a file into the Media Library', 'x-required-capability' => 'media.upload', 'x-consumes' => 'multipart/form-data', 'x-supported-kinds' => ['image', 'video', 'document', 'other'], 'responses' => ['201' => ['description' => 'Uploaded media JSON', 'content' => $json], '403' => ['description' => 'Requires media.upload capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]],
      ],
      '/media/folders' => [
        'get' => ['summary' => 'List Media Library folders', 'responses' => ['200' => ['description' => 'Media folders JSON', 'content' => $json]]],
        'post' => ['summary' => 'Create a Media Library folder', 'x-required-capability' => 'media.write', 'x-required-fields' => ['name'], 'x-supported-fields' => ['name', 'slug', 'parent_id'], 'x-note' => 'A folder whose name already exists under the same parent is refused with media_folder_exists and the existing folder in the response, so retries reuse it instead of piling up duplicates. File uploads into a folder with folder_id; move existing media with POST /media/{media}/move.', 'responses' => ['201' => ['description' => 'Created media folder JSON', 'content' => $json], '403' => ['description' => 'Requires media.write capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]],
      ],
      '/media/fetch' => ['post' => ['summary' => 'Fetch one approved public remote file into the Media Library', 'x-required-capability' => 'media.upload', 'x-required-fields' => ['source_url'], 'x-supported-fields' => ['folder_id', 'source_url', 'title', 'alt_text', 'caption', 'description'], 'x-safety-guards' => ['http/https only', 'private and reserved network targets rejected', 'redirect limit', 'remote fetch size limit', 'allowed media MIME types'], 'responses' => ['201' => ['description' => 'Fetched media JSON', 'content' => $json], '403' => ['description' => 'Requires media.upload capability', 'content' => $json], '422' => ['description' => 'Validation or fetch failure JSON', 'content' => $json]]]],
      '/media/{media}' => [
        'get' => ['summary' => 'Read Media Library item and usage summary', 'x-required-capability' => 'media.read; content.read accepted for transitional compatibility', 'responses' => ['200' => ['description' => 'Media JSON', 'content' => $json], '403' => ['description' => 'Requires media.read capability', 'content' => $json]]],
        'patch' => ['summary' => 'Update safe Media Library metadata', 'x-required-capability' => 'media.write', 'x-supported-fields' => ['title', 'alt_text', 'caption', 'description'], 'x-unsupported-fields' => ['file upload', 'delete', 'replace', 'folder moves', 'storage paths'], 'responses' => ['200' => ['description' => 'Updated media JSON', 'content' => $json], '403' => ['description' => 'Requires media.write capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]],
        'delete' => ['summary' => 'Delete unused Media Library item', 'x-required-capability' => 'media.delete', 'x-usage-guard' => 'Media in use by blocks, site branding, or page SEO is rejected with usage details.', 'responses' => ['200' => ['description' => 'Deleted media JSON', 'content' => $json], '403' => ['description' => 'Requires media.delete capability', 'content' => $json], '422' => ['description' => 'Media in use JSON', 'content' => $json]]],
      ],
      '/media/{media}/prepare-branding' => ['post' => [
        'summary' => 'Prepare cached logo or square favicon copies without changing editorial selections',
        'x-required-capability' => 'media.read',
        'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['type' => 'object', 'required' => ['purpose'], 'properties' => ['purpose' => ['type' => 'string', 'enum' => ['logo', 'logo-large', 'favicon']]]]]]],
        'responses' => ['200' => ['description' => 'Preparation metadata, output URLs, dimensions, bytes, vector and small-source flags', 'content' => $json], '422' => ['description' => 'Invalid purpose or brand_media_unavailable; existing bindings remain unchanged', 'content' => $json]],
      ]],
      '/media/{media}/replace' => ['post' => ['summary' => 'Replace a Media Library file while preserving the media id', 'x-required-capability' => 'media.replace', 'x-kind-guard' => 'Replacement file must resolve to the same media kind as the existing record.', 'responses' => ['200' => ['description' => 'Replaced media JSON', 'content' => $json], '403' => ['description' => 'Requires media.replace capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]]],
      '/media/{media}/move' => ['post' => ['summary' => 'Move a Media Library item to another folder or clear its folder', 'x-required-capability' => 'media.move', 'responses' => ['200' => ['description' => 'Moved media JSON', 'content' => $json], '403' => ['description' => 'Requires media.move capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]]],
      '/blocks/{block}' => [
        'get' => ['summary' => 'Read block', 'parameters' => [['name' => 'block', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]], 'responses' => ['200' => ['description' => 'Block JSON', 'content' => $json]]],
        'patch' => ['summary' => 'Update safe fields on an existing structured block', 'x-required-capability' => 'content.apply; shared-slots.write also required for Shared Slot source blocks', 'x-supported-fields' => ['media_id for navbar-brand/sidebar-brand logo media', 'media_id for hero/section/card/cta/content_header/slide background media', 'mobile_media_id for slide/image/hero/section/card/cta/content_header/link-list-item (null clears)', 'settings.url', 'settings.target', 'settings.aria_label', 'settings.background_position', 'settings.background_overlay', 'settings.show_search for header-actions', 'settings.show_mode_toggle for header-actions', 'settings.show_accent_toggle for header-actions', 'settings.show_language_switcher for header-actions', 'settings.privacy_notice_url for contact_form (nullable internal path or HTTP(S) URL)', 'settings.show_name and settings.show_subject for contact_form', 'translations.name_label, email_label, subject_label and message_label for contact_form', 'locale', 'translations.title', 'translations.eyebrow', 'translations.subtitle', 'translations.content', 'translations.meta for text blocks', 'translations.title for button blocks', 'translations.image.alt_text for image blocks', 'translations.image.caption for image blocks', 'translations.alt_text shorthand for image blocks', 'translations.caption shorthand for image blocks', 'translations.contact_form.submit_label for contact_form blocks', 'translations.contact_form.success_message for contact_form blocks', 'translations.contact_form.consent_label for contact_form blocks (blank clears the locale notice only when consent is optional)', 'translations.submit_label shorthand for contact_form blocks', 'translations.success_message shorthand for contact_form blocks', 'translations.consent_label shorthand for contact_form blocks', 'url', 'variant'], 'x-note' => 'Translated fields are written into the block translation family for this block type (text, button, image, or contact_form) for the locale in the request. Omit locale to use the default. An unknown or malformed explicit locale returns 422 and invalid_block_translation_locale before any write. A field the family does not own is refused with 422 and code unsupported_block_translation_fields; a block type with no translation family refuses translations entirely with unsupported_block_translations.', 'responses' => ['200' => ['description' => 'Updated block JSON', 'content' => $json], '403' => ['description' => 'Requires additional capability for Shared Slot source blocks', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json], '429' => ['description' => 'Rate limited; see x-rate-limit on the document root', 'content' => $json]]],
      ],
      '/pages/{page}/slots/{slot}/shared-slot' => ['post' => ['summary' => 'Assign Shared Slot to page slot', 'x-required-capability' => 'shared-slots.write', 'responses' => ['200' => ['description' => 'Assignment JSON', 'content' => $json]]]],
      '/pages/{page}/slots/{slot}/source' => ['put' => ['summary' => 'Write a page slot content source', 'x-required-capability' => 'content.apply; shared-slots.write also required for source_type=shared_slot', 'x-required-fields' => ['source_type'], 'x-optional-fields' => ['shared_slot (handle or id, required for source_type=shared_slot)'], 'x-source-types' => ['page', 'shared_slot', 'disabled'], 'x-note' => 'Detaching a Shared Slot clears shared_slot_id and leaves page-owned blocks untouched, so page renders them again and disabled keeps the wrapper empty.', 'responses' => ['200' => ['description' => 'Page slot JSON', 'content' => $json], '403' => ['description' => 'Requires shared-slots.write for source_type=shared_slot', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]]],
      '/pages/{page}/assets' => ['get' => ['summary' => 'List page-specific CSS and JS assets attached to a page', 'responses' => ['200' => ['description' => 'Page assets JSON', 'content' => $json]]]],
      '/pages/{page}/assets/{type}' => ['post' => ['summary' => 'Attach a local /site CSS or JS asset to a page', 'x-required-capability' => 'page-assets.write', 'parameters' => [['name' => 'type', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string', 'enum' => ['css', 'js']]]], 'x-required-fields' => ['path'], 'x-optional-fields' => ['sort_order', 'is_enabled', 'is_defer (js)', 'is_async (js)', 'is_module (js)'], 'x-path-contract' => 'path must be a local /site/... path ending in .css or .js; external URLs, protocol-relative, javascript:, data:, traversal, query strings, and fragments are rejected. Write the file itself with the site assets API.', 'responses' => ['201' => ['description' => 'Created page asset JSON', 'content' => $json], '403' => ['description' => 'Requires page-assets.write capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]]],
      '/pages/{page}/assets/{pageAsset}' => [
        'patch' => ['summary' => 'Update a page asset path or loading flags', 'x-required-capability' => 'page-assets.write', 'x-note' => 'The css/js type is immutable; delete and re-add to change it.', 'x-optional-fields' => ['path', 'sort_order', 'is_enabled', 'is_defer (js)', 'is_async (js)', 'is_module (js)'], 'responses' => ['200' => ['description' => 'Updated page asset JSON', 'content' => $json], '403' => ['description' => 'Requires page-assets.write capability', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]],
        'delete' => ['summary' => 'Detach a page asset from a page', 'x-required-capability' => 'page-assets.write', 'responses' => ['200' => ['description' => 'Deletion JSON', 'content' => $json], '403' => ['description' => 'Requires page-assets.write capability', 'content' => $json], '422' => ['description' => 'Page asset is not on this page', 'content' => $json]]],
      ],
      '/pages/{page}/slots/{slot}/blocks' => ['post' => ['summary' => 'Add a single draft block (with optional normalized children) to a page-owned slot', 'x-required-capability' => 'content.apply', 'x-draft-only' => 'Only draft pages accept direct block topology changes.', 'x-guards' => ['Shared Slot-backed slots are rejected; use the Shared Slot endpoints.'], 'x-optional-fields' => ['parent_id to append under an existing container block in the same slot'], 'responses' => ['201' => ['description' => 'Created block JSON', 'content' => $json], '403' => ['description' => 'Requires content.apply capability', 'content' => $json], '404' => ['description' => 'Page slot not found', 'content' => $json], '409' => ['description' => 'Page is not a draft', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]]],
      '/pages/{page}/slots/{slot}/blocks/reorder' => ['patch' => ['summary' => 'Reorder the block sibling group of a page-owned slot', 'x-required-capability' => 'content.apply', 'x-draft-only' => 'Only draft pages accept direct block topology changes.', 'x-required-fields' => ['blocks'], 'x-note' => 'blocks must contain every sibling id for one parent group exactly once, in the desired order; pass parent_id is derived from the submitted blocks.', 'responses' => ['200' => ['description' => 'Reordered blocks JSON', 'content' => $json], '403' => ['description' => 'Requires content.apply capability', 'content' => $json], '404' => ['description' => 'Page slot not found', 'content' => $json], '409' => ['description' => 'Page is not a draft', 'content' => $json], '422' => ['description' => 'Validation JSON', 'content' => $json]]]],
      '/pages/{page}/slots/{slot}/blocks/{block}' => ['delete' => ['summary' => 'Delete a page-owned block and its subtree from a slot', 'x-required-capability' => 'content.blocks.delete', 'x-draft-only' => 'Only draft pages accept direct block topology changes.', 'x-guards' => ['Shared Slot source blocks are rejected; use the Shared Slot endpoints.'], 'parameters' => [['name' => 'block', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]], 'responses' => ['200' => ['description' => 'Deletion JSON with deleted_blocks_count', 'content' => $json], '403' => ['description' => 'Requires content.blocks.delete capability', 'content' => $json], '404' => ['description' => 'Page slot not found', 'content' => $json], '409' => ['description' => 'Page is not a draft', 'content' => $json], '422' => ['description' => 'Block is not in this slot or is Shared Slot-backed', 'content' => $json]]]],
    ];
  }

  private function contactPagePayload(): array
  {
    return [
      'plan' => [
        'site' => 'default',
        'locale' => 'en',
        'layout' => 'default',
        'page' => [
          'title' => 'Contact Us',
          'path' => '/contact',
          'status' => 'draft',
        ],
        'slots' => [
          'main' => [
            [
              'type' => 'section',
              'settings' => ['spacing' => 'comfortable'],
              'children' => [
                [
                  'type' => 'hero',
                  'translations' => [
                    'title' => 'Contact Us',
                    'subtitle' => 'Tell us how we can help.',
                  ],
                  'settings' => [
                    'secondary_label' => 'View services',
                    'secondary_url' => '/services',
                  ],
                ],
                [
                  'type' => 'contact_form',
                  'translations' => [
                    'title' => 'Send us a message',
                    'content' => 'Use this native CMS form for questions, requests, and follow-up.',
                    'submit_label' => 'Send message',
                    'success_message' => 'Thanks for your message. We will get back to you soon.',
                  ],
                  'settings' => [
                    'recipient_email' => null,
                    'send_email_notification' => true,
                    'store_submissions' => true,
                  ],
                ],
              ],
            ],
          ],
        ],
      ],
    ];
  }

  private function contentModes(): array
  {
    return [
      'create_draft_page',
      'replace_existing_draft_page',
      'create_staged_update_for_published_page',
      'replace_staged_page_update',
      'promote_staged_page_update',
    ];
  }

  private function workflows(CmsApiToken $token): array
  {
    $canPromote = $this->capabilities->has($token, CmsApiTokenCapabilities::CONTENT_APPLY)
      && $this->capabilities->has($token, CmsApiTokenCapabilities::CONTENT_PUBLISH);

    return [
      'existing_block_batch' => [
        'description' => 'Update many existing blocks or locales on one page atomically with complete pre-change and final owner versions.',
        'endpoint' => 'PATCH /webadmin/api/pages/{page}/blocks',
        'payload' => ['updates' => [['block_id' => 'Existing block ID in this page', 'patch' => 'Same safe fields as PATCH /blocks/{block}']]],
        'max_updates' => BatchUpdateBlockContentRequest::MAX_UPDATES,
        'required_capabilities' => [CmsApiTokenCapabilities::CONTENT_APPLY],
        'shared_slot_capability' => CmsApiTokenCapabilities::SHARED_SLOTS_WRITE,
        'available' => $this->capabilities->has($token, CmsApiTokenCapabilities::CONTENT_APPLY),
      ],
      'published_page_staged_update' => [
        'description' => 'Safely edit a published page through a staged draft, then promote it onto the source page after approval.',
        'steps' => [
          'GET /webadmin/api/pages/{source_page} and reuse an existing active staged draft when one is exposed.',
          'POST /webadmin/api/content/validate with mode=create_staged_update_for_published_page only when no active staged draft exists; repeated create calls reuse the existing staged draft.',
          'POST /webadmin/api/content/apply to create the staged draft or return the reusable staged draft.',
          'POST /webadmin/api/content/validate and apply with mode=replace_staged_page_update for subsequent revisions on the staged draft.',
          'Preview /webadmin/pages/{staged_page}/preview outside the API',
          'GET /webadmin/api/pages/{staged_page} and follow page._actions.promote',
          'POST /webadmin/api/content/apply with mode=promote_staged_page_update',
        ],
        'do_not_use' => [
          'POST /webadmin/api/pages/{staged_page}/publish',
        ],
        'required_capabilities' => [
          'create_or_replace' => [CmsApiTokenCapabilities::CONTENT_APPLY],
          'promote' => [
            CmsApiTokenCapabilities::CONTENT_APPLY,
            CmsApiTokenCapabilities::CONTENT_PUBLISH,
          ],
        ],
        'available' => [
          'promote' => $canPromote,
        ],
      ],
      'public_branding_media' => [
        'description' => 'Upload or discover Media Library images, then assign them to site favicon/social image fields or existing brand logo blocks while keeping admin-editable CMS state.',
        'steps' => [
          'POST /webadmin/api/media with multipart/form-data and media.upload when the image is not already in the Media Library',
          'GET /webadmin/api/media?kind=image to confirm the Media id and public URL',
          'PATCH /webadmin/api/sites/{site}/branding with favicon_media_id, dark_favicon_media_id or social_image_media_id for site-level public metadata',
          'PATCH /webadmin/api/blocks/{block} with media_id for navbar-brand or sidebar-brand logo media',
          'PATCH /webadmin/api/blocks/{block} with media_id for hero, section, card, CTA, content-header, or slide background media',
          'Use top-level mobile_media_id for an optional mobile image on slide, image, hero, section, card, CTA, content-header, or link-list-item; null clears it and restores the default image.',
        ],
        'do_not_use' => [
          'Do not overwrite /cms/brand/* product/admin assets for public site branding.',
          'Do not send settings.logo_url for brand blocks; use media_id.',
          'Do not set background image paths in site CSS when the block supports Media Library background media.',
        ],
        'required_capabilities' => [
          'upload_media' => [CmsApiTokenCapabilities::MEDIA_UPLOAD],
          'assign_site_branding' => [CmsApiTokenCapabilities::SITE_SETTINGS_WRITE],
          'assign_brand_block_logo' => [CmsApiTokenCapabilities::CONTENT_APPLY],
          'assign_shared_slot_brand_block_logo' => [
            CmsApiTokenCapabilities::CONTENT_APPLY,
            CmsApiTokenCapabilities::SHARED_SLOTS_WRITE,
          ],
        ],
        'available' => [
          'upload_media' => $this->capabilities->has($token, CmsApiTokenCapabilities::MEDIA_UPLOAD),
          'assign_site_branding' => $this->capabilities->has($token, CmsApiTokenCapabilities::SITE_SETTINGS_WRITE),
          'assign_brand_block_logo' => $this->capabilities->has($token, CmsApiTokenCapabilities::CONTENT_APPLY),
        ],
      ],
      'navigation_menu_management' => [
        'description' => 'Manage CMS Navigation menu items through explicit item endpoints instead of browser-admin clicks or public CSS hiding.',
        'steps' => [
          'GET /webadmin/api/navigation-menus?site={site_handle} to inspect menu handles and item ids',
          'POST /webadmin/api/navigation-menus/{navigationMenu}/items to create a new item',
          'PATCH /webadmin/api/navigation-menus/{navigationMenu}/items/{item} to update label, URL, target, visibility, sort order, parent, icon, or link type',
          'PATCH the same item endpoint with locale and label to write a menu label translation for a non-default site locale; the canonical title stays untouched',
          'PATCH /webadmin/api/navigation-menus/{navigationMenu}/items/reorder with every item id in the selected site/menu to reorder or reparent',
          'DELETE /webadmin/api/navigation-menus/{navigationMenu}/items/{item} only when the token has navigation.delete and the item has no children',
        ],
        'do_not_use' => [
          'Do not hide unwanted navigation items with site CSS when the API exposes update/delete operations.',
          'Do not delete parent items before moving or deleting their child items.',
        ],
        'required_capabilities' => [
          'create_update_reorder' => [CmsApiTokenCapabilities::NAVIGATION_WRITE],
          'delete' => [CmsApiTokenCapabilities::NAVIGATION_DELETE],
        ],
        'available' => [
          'create_update_reorder' => $this->capabilities->has($token, CmsApiTokenCapabilities::NAVIGATION_WRITE),
          'delete' => $this->capabilities->has($token, CmsApiTokenCapabilities::NAVIGATION_DELETE),
        ],
      ],
      'commerce_product_buy_button' => [
        'description' => 'Install and setup WebBlocks Commerce, create products, and place plugin-owned buy buttons through the content API.',
        'steps' => [
          'GET /webadmin/api/plugins with plugins.read to inspect installed WebBlocks Commerce status',
          'GET /webadmin/api/plugins/catalog with plugins.read to find WebBlocks Commerce when it is not installed',
          'POST /webadmin/api/plugins/catalog/webblocks-commerce/install with plugins.install to install its checksum-verified catalog release disabled',
          'POST /webadmin/api/plugins/webblocks-commerce/enable with plugins.manage',
          'Database changes are applied automatically during installation and updates; enabling also completes any pending changes',
          'POST /webadmin/api/commerce/products with commerce.products.write to create an active product',
          'GET /webadmin/api/block-types or /content-contract and use block type webblocks-commerce-buy-button',
          'POST /webadmin/api/content/validate and /content/apply with a block settings.commerce_product_id equal to the product id',
        ],
        'do_not_use' => [
          'Do not add Commerce Buy Button as a core block; it is provided by the enabled plugin.',
          'Do not collect card data through the CMS API; checkout remains on the public Commerce/PayPal flow.',
          'Do not uninstall an enabled plugin; disable first and preserve plugin-owned tables.',
        ],
        'required_capabilities' => [
          'plugin_lifecycle' => [
            'failure_diagnostic' => [
              'description' => 'Lifecycle errors can include a diagnostic object with a reference shared by the CMS log and operator feedback.',
              'fields' => ['reference', 'type', 'operation', 'stage', 'identifier', 'version', 'preserved_version'],
              'optional_fields' => ['identifier', 'version', 'preserved_version'],
            ],
            CmsApiTokenCapabilities::PLUGINS_READ,
            CmsApiTokenCapabilities::PLUGINS_INSTALL,
            CmsApiTokenCapabilities::PLUGINS_MANAGE,
          ],
          'create_product' => ['commerce.products.write'],
          'place_button' => [
            CmsApiTokenCapabilities::CONTENT_VALIDATE,
            CmsApiTokenCapabilities::CONTENT_APPLY,
          ],
        ],
        'available' => [
          'read_plugins' => $this->capabilities->has($token, CmsApiTokenCapabilities::PLUGINS_READ),
          'install_plugins' => $this->capabilities->has($token, CmsApiTokenCapabilities::PLUGINS_INSTALL),
          'manage_plugins' => $this->capabilities->has($token, CmsApiTokenCapabilities::PLUGINS_MANAGE),
          'setup_plugins' => $this->capabilities->has($token, CmsApiTokenCapabilities::PLUGINS_SETUP),
          'create_product' => $this->capabilities->has($token, 'commerce.products.write'),
          'place_button' => $this->capabilities->has($token, CmsApiTokenCapabilities::CONTENT_VALIDATE)
            && $this->capabilities->has($token, CmsApiTokenCapabilities::CONTENT_APPLY),
        ],
      ],
      'canonical_site_assets' => [
        'description' => 'Read and write the canonical physical site.css or site.js files for the resolved public site without using Trusted HTML, ad hoc paths, or database fallbacks.',
        'steps' => [
          'GET /webadmin/api/sites/{site}/assets/css or /assets/js with site-assets.read and inspect asset.readiness, asset.guidance, and CSS asset.analysis.mode_awareness',
          'Edit the returned contents locally',
          'PUT /webadmin/api/sites/{site}/assets/css or /assets/js with contents and expected_checksum copied from the read response checksum',
          'If the write returns a stale checksum validation error, read the asset again and merge intentionally before retrying',
          'If the write returns asset.write, report the hosting permission readiness issue instead of retrying blindly',
        ],
        'css_mode_policy' => [
          'site.css must cooperate with WebBlocks UI Light/Dark/Auto mode rather than replacing it.',
          'Prefer public theme custom properties, inherited wb-* component styling, and semantic site custom properties over raw light/dark colors.',
          'Use native block settings for content, media, background media, icon tones, and layout roles before adding CSS.',
          'If custom colors are unavoidable, define semantic variables with both light and dark values tied to active mode selectors or public theme tokens.',
          'Treat asset.analysis.mode_awareness.status = warning as work to review, report, or fix before considering a migration or new site setup complete.',
        ],
        'do_not_use' => [
          'Do not create alternate /site paths for global site CSS or JS.',
          'Do not use Trusted HTML for page-wide styling when site.css is the intended surface.',
          'Do not overwrite /cms/brand/* product/admin assets.',
          'Do not hard-code page-wide light backgrounds, dark text, white cards, or one-off dark-mode palettes when WebBlocks UI/CMS public theme tokens can express the design.',
        ],
        'required_capabilities' => [
          'read' => [CmsApiTokenCapabilities::SITE_ASSETS_READ],
          'write' => [CmsApiTokenCapabilities::SITE_ASSETS_WRITE],
        ],
        'available' => [
          'read' => $this->capabilities->has($token, CmsApiTokenCapabilities::SITE_ASSETS_READ),
          'write' => $this->capabilities->has($token, CmsApiTokenCapabilities::SITE_ASSETS_WRITE),
        ],
      ],
    ];
  }
}

# Upgrading and Installation Topologies

## 1.174.0 — Embedded applications under Extensions

Back up the database and application files, then use standard update
finalization. For a manual upgrade, run the CMS update migrations, run
`php artisan vendor:publish --tag=webblocks-cms-assets --force` and clear
compiled views and cached routes and configuration. The migration adds
`wbcms_application_releases`. If interrupted, correct the error and rerun it.
Existing definitions, block references, ZIP versions and site scripts stay in
place. Check **Extensions → Embedded applications** with system access and
open a page using an existing application. No reinstallation is required.

Leave `CMS_EMBEDDED_APPS_PILOT` unset on production hosts. The optional
catalog requires a single isolated local or testing site and a loopback
development catalog. Test packages must list this exact CMS version. Back up
private archives alongside the database and record the original entry URL
and version before adopting an existing definition. Catalog rollback only
selects previously verified catalog releases. Switch back to a direct entry
before turning off the pilot. Direct ZIP uploads still select the entry
immediately.

## 1.173.0 — Extension ownership and retained data

Run standard update finalization, including the database migrations. For a
manual installation run the CMS update migrations and clear compiled views
and cached configuration. Preserve a tested database and file backup first.
After an interrupted update, correct the underlying error and rerun the
migrations before accepting changes. Existing data with incomplete ownership
history stays protected.

Super admins can inspect Extensions → Retained data. Grant installation-wide
system tokens the extensions.residuals.read capability only when needed.
Standard uninstall retains plugin data. Leave WEBBLOCKS_REMOVAL_PILOT unset
or false. No erase capability, CLI identity or maintenance action is needed
for this upgrade. Review paused work explicitly after a reinstall.

## 1.172.7 — WebBlocks UI 2.52.2

Use standard update finalization. For a manual upgrade from 1.172.6, run
`php artisan vendor:publish --tag=webblocks-cms-assets --force` and
`php artisan view:clear`. No database or configuration changes are required.

Click the language button in the admin header. Down Arrow should focus the
first available language. Press Escape to close the menu without changing
the language.

## 1.172.6 — Media upload validation

Use the standard update and finalization flow. Upgrades from 1.172.5 require
no migration, asset refresh or configuration change. Follow the earlier
instructions for any skipped versions.

To check the fix, choose a file above its CMS limit but within the PHP and
proxy limits. The Media Library and asset picker should show the limit in
the open dialog without reloading. A server rejection with HTTP 413 still
has its own message.

## 1.172.5 — Sitemap generation and collection URLs

Run normal update finalization. For a manual upgrade, clear compiled views
with `php artisan view:clear`. No new migrations, public assets or dependencies
are required for this patch. Follow the earlier upgrade steps for any skipped
versions.

Check the sitemap and page two of a published paginated collection. The
canonical URL should retain the collection page parameter. Page one should
still point to the base URL. Existing sitemap and collection links continue
to work without changes to the site configuration.

## 1.172.4 — Media upload limits and HTTP 413

Use the standard update and finalization flow. For manual upgrades, republish
`webblocks-cms-assets` with `--force` and clear compiled views. No migration,
dependency change or WebBlocks UI update is required.

The previous 50 MiB media limit is replaced on upgrade. New uploads and
replacements default to 8 MiB per image, 16 MiB per document (including ZIP
and text files), 32 MiB per audio file and 32 MiB per video. Existing media
remains available. A Super admin can set each limit from 1 to 64 MiB under
**System → Settings → Media upload limits** for all sites in the installation.
If workflows depend on the previous limit, set the relevant categories to
50 MiB before resuming uploads. API clients can read the current limits in
`media_library.upload_limits_mib` in the content contract.

Remote imports now validate the downloaded content as well as the response
type. The separate remote download cap still applies. Check PHP file and
POST limits and allow space for multipart overhead at each proxy. CMS settings
do not change these server limits. A proxy can return HTTP 413 before the CMS
can render its own page.

## 1.172.3 — Site maintenance and illustrated error pages

Use the standard update and finalization flow. For manual upgrades, run the
package migrations, republish `webblocks-cms-assets` with `--force` and clear
cached routes and compiled views. The new `wbcms_sites.maintenance_mode`
column defaults to false. No dependency or WebBlocks UI pin change is required.

Enable **Maintenance mode** in the selected site's **Site** tab. Turn it off
there to restore visitor access. A published custom 404 or 503 design keeps
priority over the new built-in screen. Installation updates still use a single
prepared maintenance page across domains.

## 1.172.2 — Installation ID in Runtime information

Use the standard update and finalization flow. For manual upgrades, clear the
route cache and compiled views so the new Settings row and retired panel routes
take effect. No database migration, public asset publication, dependency update
or WebBlocks UI pin change is required.

View and copy the existing installation ID under **System → Settings → Runtime
information**. The separate Installation screen, its panel actions and the
Updates link are removed. Existing installation management and exceptional
approved Publisher history repair remain available through the API and CLI.
The saved UUID, reporting preferences and service credentials are preserved.

## 1.172.1 — WebBlocks UI 2.52.1

Use the standard update and finalization flow to publish the versioned UI assets.
Manual upgrades must republish `webblocks-cms-assets` and clear compiled views.
No schema or PHP dependency changes are required. Sidebar Footer UI credits
automatically show v2.52.1. Existing choice cards retain their presentation.

## 1.172.0 — Sidebar appearance and optional UI credit

Use the standard update and finalization flow. For manual upgrades, republish
`webblocks-cms-assets` and clear compiled views. No schema or dependency changes
are required. Check existing Sidebar Brand text overrides in both modes.
To follow the bundled UI version, set the entire Sidebar Footer text to
`{{ webblocks.ui_credit }}` in the relevant translations. This displays the UI
version and a developer link. Existing site variables retain their own values.

## 1.171.1 — Public favicon rendering

Apply the standard patch update. Manual installs should clear compiled Blade
views after updating. No migration or media reselection is required.
For a site with two PNG favicons, check the page head for 16, 32 and 48 px
links per browser color scheme and a single Apple touch icon. Remove any
temporary favicon links from the site's custom head only after confirming
the generated links. Keep other head metadata intact.

## 1.171.0: light and dark brand images

Use the standard update and finalization flow. Manual installations must run
the package migrations, republish webblocks-cms-assets and clear application
and compiled view caches. The migration adds the optional dark_favicon_media_id
reference to wbcms_sites. An interrupted migration can run again. Existing
block media rows support the dark_logo role. No content conversion is required.

Existing images remain the default in both themes. Set a second logo in
Navbar Brand or Sidebar Brand and a second favicon in Site Branding as needed.
Logos follow the page mode. Favicons follow the browser color scheme.
Verify both choices before retiring any per-site image switching rules.
No WebBlocks UI or Composer dependency update is required.

## 1.170.1: public search and validation focus

Use the normal package update and finalization procedure. No database migration,
content conversion or WebBlocks UI pin change is required. Manual upgrades must
republish `webblocks-cms-assets` and clear compiled views/application caches so
both the updated search markup and `cms/js/public/contact-form.js` are served.
The standard updater handles asset publication and finalization.

Public search now opens through the bundled UI's `WBModal` manager. It owns
Tab/Shift+Tab containment, Escape/backdrop/close controls, scroll locking and
return to the opener. The query field receives initial focus after the shared
opening frame. Inline search retains its query and scope and returns focus to
the form control that initiated the search; non-JavaScript fallback behavior remains available.

The contact-form error summary uses `data-wb-contact-error-summary` and a narrow
public script to focus after initial fragment navigation. Other controls that
already acquired focus are preserved. Host overrides of the public layout or
search/contact partials must adopt the updated package markup and asset include;
an asset-only update cannot repair an overridden template. No custom focus trap
should be added alongside the shared modal manager.

## 1.170.0: accessibility and explicit decorative images

The package bundles WebBlocks UI 2.51.0. Publish the matching package assets
through the normal CMS update/install flow so templates and runtime stay aligned.
No database migration or content conversion is required by this release.

Existing Content/Logo image descriptions keep their fallback behavior. To make
an Image block decorative, select Image purpose → Decorative image in the default
content editor, or set `settings.image_usage=decorative` through the Internal
Content API. Empty contextual alt text on a Content/Logo image still inherits
Media metadata. Stored descriptions survive a purpose change. The purpose is
shared across locales; save it before checking Preview. Linked images require
a destination description even when the image itself is decorative.

Gallery editors gain keyboard Move up/Move down actions. Public contact forms
link errors to their fields and focus the submitted form’s summary after a
validation redirect. Admin/public shells reveal a skip-to-main link on focus.
Existing custom templates must adopt the corresponding native markup if they
replace these package views; upgrading the runtime cannot fix a host override.


## 1.169.21: complete native plugin startup reuse

Use the normal package update and finalization procedure. No database migration,
WebBlocks UI pin change or content configuration change is required. Manual
updates must clear application caches and compiled views; the standard updater
handles finalization.

Both installed-plugin registry passes now use the same scalar setup-admission
check. The executable-definition pass no longer reloads the full setup/rollback
documents after metadata registration. Failed/running setup still blocks startup;
custom scopes, retrieved observers, repository overrides and historical formats
retain the existing full-decoder fallback. Check actual provider registration,
not only direct repository calls, when measuring plugin startup.

## 1.169.20: plugin startup and request schema reuse

Use the normal package update and finalization procedure. No database migration,
WebBlocks UI pin change or content configuration change is required. Manual
updates must clear application caches and compiled views; the standard updater
handles finalization.

Installed-plugin activation and versioned navigation/page-list caches share the
request's native table discovery. Data writes still invalidate domain values,
but do not invalidate table answers. DDL, unknown SQL, rollback, explicit metadata
resets and a new request refresh schema state, including in long-lived workers.

Native plugin boot admission reads only the canonical relational setup status
and matching version-health scalars. Full setup details remain available through
the existing API. Custom scopes, retrieved observers, repository overrides,
historical files and non-native document shapes keep the full-model fallback.
Check failed/running setup, emergency disable and recovery alongside activation
and successful public rendering. Session persistence, atomic rate-limit counters,
authorization, content-cache expiry and generation invalidation are unchanged.

## 1.169.19: combined public read graphs and lightweight links

Use the normal package update and finalization procedure. No database migration,
WebBlocks UI pin change or content configuration change is required. Manual
updates must clear application caches and compiled views; the standard updater
handles finalization.

Public page and compatible Shared Slot blocks share relational read batches.
Only relevant translation families are prefetched. Editorial link localization
uses translation identity/path projections instead of hydrating complete linked
pages. Custom query scopes and retrieved observers keep native loading paths;
existing preview and loaded-relation overrides remain available. Native Eloquent
attributes and changed settings retain their existing behavior.

For performance comparisons, record bootstrap and page-handling queries
separately, and report both first-render and warmed-cache behavior. Check
multilingual links, Shared Slot compatibility, media, dynamic bindings, protected
pages, revisions and unsaved preview edits as well as query counts and timing.

## 1.169.18: public CMS read consolidation

Use the normal package update and finalization procedure. No database migration,
WebBlocks UI pin change or content configuration change is required. Clear
compiled views and application caches after a manual update; the standard updater
handles finalization.

Public requests reuse current-schema table discovery, enabled site locales and
Slot Type definitions, and omit editor labels from render-only style reads.
Installation seed checks remain live database checks. Existing session and
rate-limit freshness, publication, access rules, translations and visitor consent
remain in force. Profile both the first render and warmed content caches, and
verify rendered navigation, layout and styling as well as query counts.

## 1.169.15: persistent administration header

Use the normal package update and finalization procedure. WebBlocks UI is now
pinned to v2.50.1. Manual upgrades must republish package assets and clear
compiled views and application caches; the standard updater handles these steps.
No database migration or content configuration change is required.

Normal administration and extension recovery use the native brand-first header.
The product mark/name, navbar controls and full-width divider retain their
position when desktop navigation and its footer are hidden. The main content
receives the released space. The existing browser preference is preserved.
At 640 CSS px and below, the brand occupies a separate row; mobile navigation
and its backdrop begin below the actual combined header height. The drawer
retains its close button, Escape, backdrop and navigation-link closing. The
static panel icon, localized Show/Hide names and shared keyboard/focus behavior
remain under the UI controller. Public page layouts keep their current markup.

## 1.169.14: content-aware site SEO audit scope

Use the normal package update and finalization procedure. No database migration
or WebBlocks UI pin change is required. Clear compiled views and application
caches after a manual update; the standard updater handles finalization.

Run a new audit after updating. Effective Main content containing only native
applications or supported Google Maps embeds without authored copy is omitted,
including inside native layouts. Shared Main uses compatible published content;
copy in any language, media, dynamic bindings/collections and mixed content keep
the page in scope. Forms, video/media, downloads, code, invalid/empty content and
unknown block types are not automatically excluded.

Technical staged/restore copies and active Automatic Page design templates are
not standalone SEO targets. Ordinary drafts, draft/paused designs and retained
native pages under provider-owned paths keep their existing scope/limits.
Excluded destinations no longer add page/language work or make a run partial
solely because of application content. Page-local checks remain available.
Historical runs are not rewritten; exclusion cannot verify an old finding as
resolved. Content, publication, robots, sitemap and search-index settings remain
unchanged. This update does not add incremental audits or verify live SEO.

## 1.169.13: SEO summary and issue pages

Use the normal package update and finalization procedure. No database migration
or UI pin change is required. Manual installations must republish package assets
and clear compiled views; the standard updater handles both.

The site SEO landing page summarizes correction types with separate distinct-page
and page/language counts. Its list icon opens a dedicated paginated issue page,
with public-page and editor icons and a return button. Existing API evidence and
source projections remain compatible. Same-site authorization and native Shared
Slot editing ownership remain enforced; navigation definitions are identified
separately rather than counted as real source pages.

Alert titles now use a styled paragraph instead of a fixed H3. This removes
artificial heading-level warnings without suppressing real content checks.
Historical evidence is preserved; run a new audit to reflect the new rendering.
The saved-content scope, full-audit runner, duration and verification admission
are unchanged; this update does not add incremental checks or certify live SEO.

## 1.169.12: direct SEO correction list

Use the normal package update and finalization procedure. No database migration
or WebBlocks UI pin change is required. Manual installations must republish
package assets and clear compiled views; the standard updater handles both.

The site SEO panel now opens with one Items to fix list and direct native editor
links. Healthy link occurrences, intent reviews and inspection limits are not
correction rows. Shared sources remain grouped within a language. Existing API
pages/findings/links and review projections retain their contracts; the panel
no longer exposes their raw inventory tabs. Earlier runs remain selectable under
Scope and limitations. Historical evidence is preserved.

Use Check after changes to request a fresh audit with the same scope and the
selected run as baseline. The panel lists the selected run's current correction
sources, not resolved historical tasks. Existing matching-version, freshness and
complete-coverage requirements still govern API comparison states. A finished
partial inspection does not certify resolution; unsupported application content
alone does not offer a futile retry. Saving and publication remain separate.

## 1.169.10: actionable saved-content SEO audits

Run the normal package update and finalization procedure. The additive update
migration records each audit's content scope and optional comparison baseline.
Historical runs retain `all`; new runs default to `published`. The migration
preserves evidence and safely resumes after either column has already been
added. Republish package assets and clear compiled views after a manual update;
the standard updater handles both. The WebBlocks UI pin is unchanged.

API clients requesting unpublished content must explicitly send
`content_scope: preparation` (draft/in_review) or `content_scope: all` (also
archived). A different current active scope returns 409. Existing raw result
collections and filters remain available; grouped topics, editing sources,
affected content and comparison results are additive. General scope limitations
are no longer repeated as per-page findings in new runs.

Use **Run again and compare** after saving a correction. Only a current complete
run with matching scope, languages and CMS version can verify that the old
evidence is absent, and every previously affected page/language must have been
fully checked in the same workflow state. Missing coverage remains unverified.
The comparison baseline is retained while that audit processes; later normal
history retention can remove older baselines. This check inspects saved content,
including saved draft blocks on published pages. Publication and live delivery
remain separate from verification.

## 1.169.2: development and release verification

Use the normal package update and finalization procedure. This maintenance
release requires no additional database migration, public asset publication or
WebBlocks UI pin change.

For source contributors, CI and pre-push now stop at the first fatal test issue
while retaining the complete successful-run selection. `composer test` still
collects all failures. See CONTRIBUTING.md for the fixture reuse, native migration
opt-outs and single release-verification boundary.

## 1.168.6: atomic block and translation batches

Clients updating many existing blocks or languages on one page should use
`PATCH /webadmin/api/pages/{page}/blocks` with 1–500 `{block_id, patch}` entries.
Each patch retains the existing single-block field validation and permissions.
The batch saves complete pre-change and final owner checkpoints in one
transaction instead of a full-page revision per block/language patch. A failed
patch or final capture rolls back the batch. Shared Slot sources retain Shared
Slot ownership, permissions and revision history.

Existing single-block requests remain independent operations; clients must
adopt the batch endpoint to group changes. Existing historical revisions and
installation-specific retention/automation settings remain unchanged. The
package update does not prune history or enable automatic cleanup.

No schema migration, public asset publication or WebBlocks UI pin change is
required for this fix. Run the normal package finalization steps; the standard
updater handles them. Review and publication remain separate from content edits.

## 1.168.5: dependency compatibility before backup

System Updates verifies the signed candidate and prepares its required dependency
changes before backup. The prepared lock, artifact and original Composer state
are checked again before backup/application. Required shared dependencies may
advance within the host's unchanged constraints; unrelated packages and host
platform/stability settings remain unchanged. Exact incompatible pins, unsupported
installers and framework major transitions are refused. A refused preflight does
not create or restore a database backup or enter update-owned maintenance.

The installed updater controls the first transition to this fix. If an older
installation stops because its lock retains `league/commonmark <2.11.1`, use the
documented operator-managed Composer deployment after preparing a restorable
database/files backup. Perform a write-free Composer dry-run first and preserve
the host's constraints. Then run the normal CMS finalization procedure. A manual
Composer deployment does not inherit panel rollback. Do not remove the CommonMark
security constraint or edit vendor code to make this transition pass.

This fix requires no schema migration or WebBlocks UI pin change. Standard
post-update discovery, cache, catalog, assets and installed-version verification
still run. See the canonical Updates documentation for the complete procedure.


## 1.168.4: compact block status switches

Republish `webblocks-cms-assets` and clear compiled views after a manual package
update (`php artisan vendor:publish --tag=webblocks-cms-assets --force`, then
`php artisan view:clear`). The standard updater handles both. No database
migration or WebBlocks UI pin change is required.

Page and Shared Slot block lists show compact switches again: green for published,
off for draft. Activating a switch opens the existing native confirmation; canceling
keeps the saved state. Confirmation retains permissions, locale, return context,
expanded rows and persistent results. Focus returns without scrolling the whole
page horizontally on narrow screens.

## 1.168.0: preserved installation identity

Run the package update migrations before using the Installation screen. The
migration adopts the existing database UUID, then the historical UUID file;
it never substitutes the production pseudonym for that UUID. Original sources
remain available until an explicitly verified history migration and cleanup.
Invalid or unreadable sources require review. Telemetry opt-outs do not remove
the installation identity.

Install Publisher 0.5.0 with its database migrations before upgrading consumers.
Public update discovery continues independently if reporting is unavailable.
For release layouts with changing storage paths, configure a stable existing
persistent identity root. A detected environment change requires an explicit
relocation or independent-copy decision. Whole-installation restore exposes
`recover`, `replace-content` and `clone` modes; interrupted restores must resume
the same source and mode. See the canonical installation identity guide for
history authorization, service re-pairing and recovery limits.

## 1.167.3: temporary-workspace cleanup and operation results

Clear compiled views (`php artisan view:clear`) after a manual package update.
The standard updater handles this. No database migration, public asset
publication or WebBlocks UI pin change is required. Existing cleanup policies,
active-operation locks and original-media protections remain unchanged.

Temporary-workspace cleanup now verifies the saved heartbeat even when a
database-cache write changes no rows. Cleanup outcomes use operation feedback
instead of validation errors, retain successful deletion totals on partial
failure and name failed categories. The refreshed table shows remaining
eligible items, not the amount already removed. Retry cleanup explicitly after
upgrading; installing the release does not itself run cleanup or change file
permissions.

## 1.167.2: compact Jobs and Run history

Republish `webblocks-cms-assets` and clear compiled views after a manual package
update (`vendor:publish --tag=webblocks-cms-assets --force`, then `view:clear`).
The standard updater handles both. No database migration or WebBlocks UI pin
change is required. Job definitions, saved automation preferences, execution
permissions and history retention remain unchanged.

Active runs now appear above the Jobs catalog. Open Details for scope, limitations
and automatic-execution changes; manual connection probes are in Automatic
execution. Run history has job/status/requested-date filters and 20 rows per page.
Execution source and full timestamps are in Details. The compact date columns
still use the application timezone, without a separate timezone label.

## 1.167.0: UI v2.49.0 feedback controls

Republish `webblocks-cms-assets` and clear compiled views during manual upgrades;
the standard updater handles both. The package includes the versioned runtime
and icon manifest. No database migration or automatic page/content conversion
is required. Existing editorial buttons and alerts retain their rendering until
an editor explicitly selects a new option. Plugin state and block visibility
changes now use native confirmation dialogs. Embedded update progress retains
its existing admission, elapsed time, logs and recovery behavior.

## 1.166.2: Appearance scrolling and inspection dialogs

Republish CMS public assets and clear compiled views after a manual package
update (`vendor:publish --tag=webblocks-cms-assets --force`, then `view:clear`).
The standard updater handles both. No database migration or UI pin change is
required, and existing design values and Shared Slot bindings are preserved.

On desktop windows at least 1101px wide and 700px high, Settings scrolls inside
its card while Preview fills the remaining viewport height. Narrow or short
windows retain normal page flow. Preview's checklist and palette icon buttons
open Values and changes and Contrast dialogs; hover or focus reveals their
localized labels. Values and changes now includes site design and every region
colour as well as block styles. Closing either dialog leaves unsaved edits intact.

## 1.166.0: site-user Appearance and region shortcuts

Run the package update migrations, republish CMS public assets and clear compiled
views when adopting this change. Appearance now uses `cms.appearance.read` and
`cms.appearance.update` in the panel. Both built-in Site Admin and Editor roles
receive these grants for their assigned sites. Editor does not receive general
site-settings update authority. The one-time migration also copies each existing
custom role's site-settings read/update scope into the matching Appearance grants;
custom roles without those grants stay unchanged. Subsequent permission edits
and revocations are preserved on repeat execution and rollback.

Review custom roles through Roles and permissions. Internal Content API token
capabilities and its existing site-settings checks remain unchanged. The new
tabs retain all existing Appearance fields and values; Header/Footer source
links reuse existing Shared Slots without converting or rebinding pages. There
is no UI version change or content publication in this update.

## 1.165.1: sidebar indicator and restored state

Republish CMS public assets and clear compiled views after a manual package
update (`vendor:publish --tag=webblocks-cms-assets --force`, then `view:clear`).
The standard updater handles both. This release bundles UI v2.48.2 and uses
the same arrowless panel outline in both open and closed states. Localized Show sidebar / Hide sidebar names and tooltips follow visibility
on desktop and mobile, including reload and browser-history restoration.
CMS transient cleanup reconciles with the shared controller rather than leaving
an expanded desktop sidebar announced as collapsed. Existing desktop preference,
mobile drawer controls and site Appearance settings are preserved. No schema
migration is required. Review overridden normal/recovery layouts for the new
label and icon hooks instead of adding a second JavaScript toggle controller.

## 1.165.0: desktop administration sidebar

Republish CMS public assets and clear compiled views after a manual package
update. The standard updater performs both steps. CMS now bundles WebBlocks UI
v2.48.0; the old UI asset directory is replaced by the versioned runtime. This
feature needs no database migration or site Appearance change.

The external navbar button hides or restores the entire desktop sidebar in the
normal and recovery panels. UI remembers the choice in this browser under the
CMS-specific scope `webblocks-cms.admin.sidebar`. Restricted storage falls back
to in-memory interaction. Mobile drawer state is independent; entering mobile
starts with a closed drawer and returning to desktop restores its preference.
Backdrop, Escape and navigation-link closing, focus return, native group state
and unsaved controls remain available. No CMS-specific toggle controller or
sidebar visibility stylesheet is added. Other host panels adopt the shared UI
opt-in separately; public site slot colours, logo settings and Shared Slots are
unchanged.

## 1.164.0: navbar logo measurements and placement

Run the package update migrations, republish CMS public assets and clear compiled
views. The standard updater performs these steps. The additive migration adds
nullable typed navigation fields to live settings and revision snapshots, and
registers the Logo Appearance part. It can safely resume after partial MySQL DDL;
rollback retains the columns to preserve authored values and snapshots. No UI pin
change, content conversion or Shared Slot rebinding is required.

Existing installations retain their logo size and placement until configured.
Appearance → Navbar Brand → Logo supplies independent desktop/mobile widths and
a static position. The logo block can override each property; blank inherits.
Existing layout preserves the authored arrangement. Left/centre/right require
one direct brand and its siblings in the same native navbar/container/cluster.

Size changes preserve aspect ratio and may grow the native navbar height. Custom
CSS loads afterward: review fixed logo width/height/max-height, header height and
positioning rules if they prevent the controls from taking effect. The updater
does not edit site CSS. A larger image derivative avoids the previous 128 px
height cap for configured logos, but processing never enlarges a small source.
Use a sufficiently large image or an existing SVG for a large display size.

## 1.163.2: mobile navigation slot colours and hierarchy

Republish CMS public assets and clear compiled views after updating the package.
The standard updater handles both. No schema migration or UI dependency change
is required. Native mobile drawers now follow the Appearance colours of their
rendered slot, including Header, in light/dark and automatic modes. Each child
level has a 16 px logical indent; group labels remain static.

The drawer stays a sibling of the navbar and uses `data-wb-slot-surface` to carry
its slot colour context. It does not create another slot or change Shared Slot
bindings. Site design uses the same renderer; its previews remain inert.
Existing custom drawer CSS still loads last and may override these defaults.
Review temporary contrast or indentation workarounds after upgrading; the CMS
never removes or rewrites site CSS automatically.

## 1.163.1: slot colour previews and custom CSS

Republish CMS public assets and clear compiled views after updating the package.
The standard updater handles these steps. No schema migration or UI dependency
change is required by this fix.

Site design now previews an eligible published public page with its actual layout,
Shared Slot sources, static content and site CSS. The public home page is preferred;
otherwise the first eligible page is used. Sites without an eligible page retain
samples. Dynamic/provider-bound, executable, interactive and plugin blocks are
replaced with an omission notice; scripts and visitor actions remain disabled.
Desktop and Phone use scaled 1440×900 and 390×844 viewports.

Custom CSS continues to load after generated Appearance CSS. If an existing slot
rule fixes colours directly, update that rule to use the optional
`--wb-cms-slot-background` and `--wb-cms-slot-text` tokens with its existing colours
as fallbacks. This lets Appearance manage the slot while preserving the original
appearance until a colour is saved. The upgrade never rewrites site assets or
saves measured colours automatically.

## 1.163.0: slot colours

Run the normal package update migrations, republish CMS public assets and clear
compiled views during a manual upgrade. The standard CMS updater performs these
steps. The additive `wbcms_site_slot_colors` table stores background/text values
per site, slot type and colour mode. Existing sites keep their current appearance
until a slot colour is saved. No content conversion or UI dependency change is
required.

Slot colours apply to the existing slot wrappers without changing page content,
workflow state or Shared Slot bindings. A saved override remains when changing
themes; reset it in Appearance to inherit the new theme. Page and Shared Slot
revisions do not restore these site-wide settings. Database rollback refuses to
remove saved slot colours; use a verified full backup for a data-bearing rollback.

Exports with slot colours use appearance payload schema 2, which requires
1.163.0 or later and matching slot types at the destination. Exports without
slot colours continue to use schema 1, and schema-1 imports remain supported.
Replacing appearance from a schema-1 payload clears the target slot overrides;
preserving target appearance preserves them.

## 1.161.4: local submission link counting

Upgrade through the normal CMS package update flow. No schema migration, public
asset update or UI dependency change is required by this fix. Complete HTTP/HTTPS,
www and bare-domain occurrences count once each; their scheme, host, path and
query do not create extra links. Email addresses use the separate comment
contact-detail rule and no longer contribute to the web-link count.

The existing two-link (`+25`), three-or-more-link (`+40`), markup, repetition and
comment rules remain in force. A repeated single-link message can still be
quarantined. Central allow results do not lower local scores. The upgrade does
not rescore stored messages, alter moderation feedback or resend skipped mail.

## 1.161.3: search rebuild memory use

Upgrade the CMS package through the normal update flow. This fix requires no
schema migration, public asset update or UI dependency change. Full and
site/locale rebuilds release processed page content instead of retaining the
installation's block trees and translations until the rebuild finishes.

If an earlier rebuild exhausted PHP memory, rerun Search Rebuild after upgrading
to recreate its derived index. The panel action remains a single HTTP request;
use `php artisan search:rebuild` for work that exceeds the host's HTTP time limit.
A single page's content still needs to fit within the PHP memory limit.

## 1.161.2: selected filter fields and WebBlocks UI v2.47.0

Republish CMS public assets and clear compiled views during manual upgrades;
the normal CMS updater performs both steps. Keep the CMS-managed versioned
runtime links. No database migration or saved-content conversion is required.

Shared administration list filters, visitor reports, Dynamic Content, Automatic
Pages and the block type picker now emphasize selections that differ from their
scoped defaults. Typing, selection, search clearing and native form reset update
the appearance immediately; submitted lists still require Filter to apply edits.
Context selectors and default sorting/search modes remain neutral. Plugin views
using the shared listing partial may declare each field's `default`; selects
with `placeholder: null` retain the current context as their neutral baseline
unless an explicit default is supplied. No plugin API change is required.

## 1.161.1: Appearance comparison dialog

Republish CMS public assets and clear compiled views during manual upgrades;
the normal CMS updater performs both steps. Values and changes now opens from
the preview header in a native dialog. Changed edited values use bold accent
text without a background fill; unchanged edited cells remain empty. Closing
the dialog preserves staged settings. Save, Cancel, reset, inheritance and
public stylesheet generation retain their existing behavior. No database
migration, UI pin change or saved-content conversion is required by this fix.

## 1.161.0: optional central contact Antispam

Run the standard CMS upgrade migrations before enabling the connection. The new
relational tables are `wbcms_antispam_sites`, `wbcms_contact_antispam` and
`wbcms_antispam_feedback`. Both fresh and update paths reuse an idempotent schema
helper with explicit short keys. Rollback retains credentials and moderation
history; an empty fresh-install schema can be removed safely, while saved data
blocks its rollback. Back up the database and application encryption key as usual.

Local protection is the installation default; central checks and feedback sharing
both default to off. A Super admin manages these once for all sites at
System → Settings → Spam protection. Choosing local protection also turns off
feedback sharing. Local operation needs no account, key or external endpoint.

For central checks, the host sets `WEBBLOCKS_ANTISPAM_URL` to its HTTPS service
origin and refreshes configuration caches. The same Spam protection tab lists
all site connections for configuring each registered URL and encrypted site key.
Site keys require assessment permission, and feedback permission only if sharing
is enabled. Site editors cannot change installation preferences or connection
keys. Sites without a configured connection continue local protection. Keys are
never returned to the edit form or site exports/clones.

Feedback sharing is separate from central scoring. While off, human decisions
still update local protection, but create no central feedback. Already queued
feedback is paused, including on retry. Enabling sharing sends no history
automatically; previously queued feedback can be retried explicitly. Decisions
made while sharing was off are not backfilled. Disabling central checks stops
external calls for new submissions and retries, without deleting messages or
changing their saved editorial status. Updating CMS alone sends nothing externally.

Failed checks and feedback remain in SQL. Contact message detail shows pending
operations and an explicit retry. Retry preserves earlier user decisions and
does not resend old notifications. Service origin/site URL or content changes
block sending an old operation through another scope. The service's own feature
retention/revision conflicts require operator review; they never become success.
No cron, queue daemon, new frontend assets, dependency or PHP floor change is
required. Comments, plugin forms and public form markup are unchanged.

## 1.160.4: native SVG rating vote buttons

The bundled WebBlocks UI runtime advances from v2.46.0 to v2.46.1. Manual
upgrades must republish CMS public assets and clear compiled views; the normal
CMS update workflow performs both steps. Keep the CMS-managed versioned asset
links rather than replacing files in an installed package.

Native `wb-rating-input` buttons now draw SVG stars while retaining their `★`
fallback text, names/values, hidden fields, localized accessible labels and
server-rendered pressed state. Enabled hover previews the pointed value and
pointer leave restores the saved selection; disabled controls do not preview.
Keyboard focus/activation and shared processing feedback remain supported.
Idle buttons use square tiles sized by the existing rating size plus 2 px
horizontal padding on each side; review tight custom layouts previously relying
on font glyph widths. Average percentage/partial fill, stored votes and server
submission rules are unchanged. No schema migration is introduced.

## 1.160.3: WebBlocks UI v2.46.0

The bundled WebBlocks UI runtime advances from v2.45.1 to v2.46.0. Manual
upgrades must republish CMS public assets and clear compiled views; the normal
CMS update workflow performs both steps. Do not copy UI files into an installed
package or change the page's asset links independently of its CMS update.

Read-only rating summaries now use fixed SVG stars while retaining the existing
empty span, percentage API, size/color properties and accessible numeric labels.
Partial and half-star fill remain supported without added icon CSS or JavaScript.
The row is five square tiles wide, so its dimensions no longer depend on the
text font. Native vote input buttons and stored ratings remain unchanged. No
schema migration is introduced by this dependency update.

## 1.160.2: Appearance controls and grouped rules

No new migration or conversion of saved settings is required. Republish CMS
public assets and clear compiled views during manual upgrades so the Appearance
markup and JavaScript are updated together. The standard update workflow does
this. WebBlocks UI remains pinned to v2.45.1.

Inherited effective values are now displayed in the controls, while the submitted
values remain empty until explicitly edited. Existing overrides and Reset keep
their meaning. Numeric CSS values that cannot be represented by one number
(for example different border widths per side) are shown as inherited text or
placeholders. Appearance writes are still validated by the server.

The CSS compiler combines only adjacent identical selector/media/layer contexts.
Native renderer guards cover the explicit setting bindings emitted by
`Block::publicStyleAttributeMap()`. Keep `PUBLIC_STYLE_EXPLICIT_BINDINGS` in sync
when adding such a native setting. Plugin/host renderer overrides retain the
conservative per-property guards. Different guards or contexts may still require
separate rules. New generated bytes automatically receive a new CSS cache URL.


## 1.160.1: generated site Appearance stylesheets

Saved site palette and block type defaults now load from
`/cms/appearance/{site}/{sha256}/appearance.css`, after theme CSS and before custom
site CSS. The derived files are created atomically on public rendering under
`storage/app/cms/appearance`; that directory must be writable and available to
every application node serving the generated URLs. Existing saved settings need
no conversion and no new migration. Old content-addressed files remain available
for previously rendered pages. Removing this derived cache does not remove SQL
settings; a fresh page render recreates the needed file. Do not remove it while
serving cached HTML that still references old files.

Appearance and theme previews use private data-URL stylesheet resources and never
write candidate CSS to this public cache. Allow `data:` in a host-managed preview
`style-src` policy. Public pages use same-origin CSS URLs. Clear cached views and
routes when upgrading, as in the normal update workflow. Host layouts overriding
the public head must adopt the new stylesheet link; the old inline style IDs are
no longer emitted. Custom block views should call `publicStyleAttributes()` or
retain its new `data-wb-style="type.part"` hook alongside the existing hooks.
The explicit-setting marker and variant/context behavior remain supported.


## 1.160.0: site Appearance workspace

Run the normal package migration flow and republish `webblocks-cms-assets` for a
manual Composer update, then clear compiled views. The additive fresh/update
migration creates typed relational style catalog, profile/default, site value,
revision and event tables. Existing site palette/preset values remain on Site;
existing pages, block settings and Shared Slot ownership are preserved. Empty
site style tables produce no override rules. The migration can safely retry
missing unique/primary and foreign keys after partial DDL. Rollback refuses to
remove saved values or custom definitions; an unused schema can be rolled back.
Restore a verified backup for a data-bearing rollback.
WebBlocks UI remains pinned to 2.45.1.

Public design moves to **Structure and design → Appearance**; Edit Site's
Appearance tab is removed and old appearance/theme tab links redirect. Assets
continues to manage custom code and font files. Host-published block views need
the package's `publicStyleAttributes()` hooks to participate in the new editor.
Review host overrides against the updated package renderers before rollout.

Theme manifest format 1 remains supported. Optional format 2 adds validated
literal block style defaults; it requires CMS 1.160.0 or later.
Do not advertise format 2 to older consumers. Site export format 2 includes
portable appearance settings, and import still accepts format 1. Older CMS
versions will reject format-2 exports. Install matching themes and block types
before import; custom CSS/font file dependencies remain separate for cloning.

## 1.159.4: Image purpose persistence

Use the normal signed package update or the existing manual Composer upgrade
procedure. This fix requires no new database migration, configuration change or
UI dependency update; WebBlocks UI remains pinned to 2.45.1.

Image block saves now retain Logo purpose and Gallery Viewer settings in page
and Shared Slot editors. Translation edits preserve those common settings, and
editor previews retain the saved Logo role. New logo selections are validated
during save; failed preparation preserves the previously saved block.

This update cannot infer selections lost before the fix. Review affected Image
blocks in the default content editor, select the intended purpose and viewer
settings, then save them again. Existing media and publication states are
preserved. Unsaved Image purpose changes remain outside preview and draft
recovery; save the purpose before previewing it.

## 1.159.3: Combined Cleanup actions

Use the normal signed package update. For a manual Composer upgrade, republish
`webblocks-cms-assets` with `--force` and clear compiled views through the existing
upgrade procedure. There is no new database migration, configuration change or
UI dependency change; WebBlocks UI remains pinned to 2.45.1.

Cleanup → Cleanup actions now shows all six categories and their eligible item
counts and reclaimable space in one table. Its single Clean up now button opens
the combined confirmation and runs every category using the existing retention
and protection rules. The explicit operation remeasures the table once after
all categories have been attempted, without an archive-validation backfill.
Partial failures retain completed deletions and report actual remaining items.
If reporting is unavailable, refresh storage and maintenance reports before
another cleanup; unavailable values are not shown as zero. Per-category saved
results remain in Jobs and automation → Run history. Existing category-specific
API/CLI operations and automatic maintenance choices remain unchanged.

## 1.159.1: Live block type search

Use the normal signed package update. For a manual Composer upgrade, republish
`webblocks-cms-assets` with `--force` and clear compiled views through the existing
upgrade procedure. There is no new database migration or configuration change;
WebBlocks UI remains pinned to 2.45.1.

Page and Shared Slot block-type dialogs filter the complete eligible catalog as
you type. The title's single badge shows matching/total during search and the
eligible total otherwise. Clear the search with the input's native clear control
to return to the preceding category. Parent eligibility, permissions and content
locale are unchanged. Direct search URLs retain server-rendered results and the
underlying form keeps its normal GET submission contract.

## 1.159.0: Administration list date standards

Use the normal signed package update. For a manual Composer upgrade, clear
compiled views through the existing upgrade procedure. There is no new database
migration, UI runtime change or required configuration change in this release.
WebBlocks UI remains pinned to 2.45.1.

Sites and Users expose sortable creation dates. Pages and Media include Created
on in their standard view and Personal views options. Existing saved views keep
their chosen fields, order and filters; add the new column explicitly if wanted.
Generic update timestamps are labeled Updated on. Update history now shows start
and finish separately rather than selecting one for When.

Panel dates use the application time zone, labeled beside the date-bearing table;
normal lists show minutes and operation/revision/security history shows seconds.
Stored timestamps, API formats and first-installation date ownership are unchanged.
Unknown historical dates display Not recorded; Never and Not applicable retain
their distinct meanings. Add/New, import and upload actions remain in their
list/card header. Repeated page-title counts are removed; the list header retains
its count and explicitly identifies matching versus total records when filtered.

## 1.158.0: Extension installation dates and private catalog connection

Use the normal signed package update. For a manual Composer upgrade, run the
package update migrations and republish `webblocks-cms-assets` with `--force`
through the existing manual upgrade procedure below. This release adds nullable
`installed_at` columns to plugin lifecycle and native language-pack records and
bundles WebBlocks UI 2.45.1. Each column is checked independently so a retry can
finish a partially applied migration without replacing records.

New successful plugin and language-pack installations record a UTC timestamp.
Updates preserve it, and uninstall/reinstall records a new installation date.
Historical installations remain **Unknown**; activation, file modification and
upgrade times are not substituted. The panel displays known dates in its time
zone. The language-pack list API adds nullable ISO 8601 `installed_at` metadata.

Private catalog management uses one Connection card and native UI accordions.
Existing credentials, installation identity, permissions and plugin activation
are preserved. This release does not install, remove or enable languages or
plugins, and does not connect an installation to the private catalog.

## 1.157.1: Contextual block previews and translated descriptions

Run the normal package update, including asset publication and compiled-view
refresh. Manual Composer upgrades must republish `webblocks-cms-assets` with
`--force`. New WebP preview sheets ship under `/cms/block-previews/scenes/`
with content-versioned URLs. Keep this same-origin static path available.

All 65 core types now have miniature webpage previews: the selected component
is teal and surrounding content is gray. Example text within the artwork stays
English. Core card descriptions follow the panel language in English, German,
Turkish, French, Spanish and Italian; edited and plugin descriptions remain
authored data. No schema migration, Media Library upload or UI pin change is
required.

## 1.157.0: Illustrated block choices

Run the normal package update, including asset publication and compiled-view
refresh. Manual Composer upgrades must republish `webblocks-cms-assets` with
`--force` through the existing upgrade procedure. The chooser's SVG diagrams
ship in `public/cms/block-previews/` and are served from the same origin at
`/cms/block-previews/`; keep this static path available even when ordinary
application assets use a CDN. Their URLs include content checksums for caching.

Page and Shared Slot block-type dialogs now show illustrated cards. Existing
names, descriptions, search, eligibility, permissions and editing forms remain
available. Core types have individual diagrams; custom and plugin types use
category diagrams. No database migration, Media Library upload, public-site
change or UI runtime upgrade is required.

## 1.156.5: Failed test-email dialog dismissal

Apply the normal package update. After a test-email delivery error, the dialog
reopens with its recipient and error message preserved and can be dismissed
using Close, Cancel, Escape or the backdrop. No schema migration or mail-setting
change is required. SMTP authentication failures still require valid mail-server
credentials; this patch repairs the dialog lifecycle.

## 1.156.4: Notification colors in dark mode

This patch bundles WebBlocks UI v2.44.1. Publish the package assets through the
normal update workflow so CSS, icons and JavaScript stay on the same local
version. For a manual Composer update, republish `webblocks-cms-assets` with
`--force` as part of the existing upgrade procedure.

Success, info, warning and error alerts now remain readable when automatic
mode follows a dark system preference, including the public contact form's
confirmation title. Semantic callout titles also remain readable in explicit
and automatic dark modes. No schema migration, markup change, API-client
migration or site-specific color override is required.

## 1.156.1: Existing-installation Image purpose schema

Run the normal package update and its database migrations. This patch adds the
three nullable Image purpose scalar columns to both live media settings and
revision snapshots. Version 1.156.0 fresh installs had the columns, but existing
installations could fail to save the Logo role because the upgrade migration
was missing. The failed write rolls back; apply this patch before retrying it.

The migration checks each column independently and safely completes a partial
DDL application. Existing content, settings, history and foreign keys remain;
rollback retains authored values. No upload or re-selection of originals is
needed. Favicon generation is unaffected.

## 1.156.0: Logo and favicon preparation

Publish the package assets through the normal update workflow. New system image
variants are merged into older published variant maps while existing entries
keep their configured values. No schema migration or UI pin change is required.

New favicon selections prepare square 16/32/48/180-pixel PNG copies before the
binding is saved. Navbar/Sidebar logos retain their small variant; a foreground
Image block can explicitly select **Image purpose → Logo** for a larger compact
copy. Existing Image blocks remain content images until an editor changes that
purpose. Originals, media IDs, Shared Slot ownership and workflow states remain
unchanged. Existing favicons gain cached outputs on first public use where GD
and storage permit; unsupported historical selections retain their original URL.

New branding selections require valid public PNG/JPEG/WebP media (up to 16
megapixels), GD's corresponding codec and writable media storage. Existing public
SVG selections remain vectors; this update does not enable SVG uploading.
Preparation errors keep saved selections intact. For large libraries, prepare
only the images being assigned rather than regenerating the entire library.
See the [media guide](https://cms.webblocksui.com/docs/media-image-variants).

## 1.154.2: Shared-group media storage

Existing storage permissions remain unchanged by default. Hosts whose web and
command accounts share a private deployment group can opt in with
`WEBBLOCKS_CMS_MEDIA_SHARED_GROUP_WRITES=true`. Older published configurations
must also add `media.shared_group_writes` from the package configuration before
rebuilding the configuration cache.

The policy supplies missing public local-disk defaults for future writes only:
files `0660`, directories `02770`. Explicit host permission maps, private
visibility and remote disks retain their policy. The host must provide a private
setgid parent, a group-writable process umask and web-server read access. Existing
ownership and ACLs require separate hosting maintenance.

Run `php artisan webblocks:media:check --shared-group --json` under each relevant
runtime identity after configuration. The command removes its synthetic probe
and reports sanitized JSON with a nonzero exit status on failure. A command-line
check does not verify the web PHP environment. No schema migration is required.
See the canonical [installation guide](https://cms.webblocksui.com/docs/installation)
and [image variants guide](https://cms.webblocksui.com/docs/media-image-variants).

## 1.154.1: Admin screen titles

This update aligns browser titles, visible headings and current breadcrumbs for
record screens. Single-site workspace titles omit the redundant site name;
multi-site workspaces retain it. Site cloning and deletion keep their named
targets. Archive filenames and page IDs remain available in metadata.
No database migration, permission grant, UI pin or host configuration change is
required. Public SEO titles, content, asset history/retention and Super admin
update access are unchanged. Existing installed language packs need an updated
pack for the new title keys; until then the normal locale fallback applies.

## 1.154.0: CSS/JS history retention

Site CSS/JS history now keeps the newest five saved versions per file by default.
Before editing or restoring assets, a Super admin can change this limit under
**System settings → CSS/JS history** (1–1000). The next successful save or restore
permanently removes excess saved versions. Installing the update or saving the
setting does not itself purge existing history. Existing age-based cleanup rules
also apply. Current CSS/JS, fonts and independent backups are preserved.

Writers can also select saved versions and explicitly confirm bulk deletion.
Deleted or automatically pruned versions can no longer be restored through
history. Keep an independent backup for longer recovery needs. Legacy snapshots
remain readable; new IDs include microseconds to retain rapid edits in order.
No database migration, scheduler or additional permission grant is required.

## 1.153.1: Site asset actions

No schema, credential or UI pin change is required. Font uploads now open from
the Fonts card header in a native modal. Validation keeps the Fonts tab and
reopens the form with its error. CSS/JS History and Download remain available
to readers as full-size buttons after the file metadata.

Writers can confirm deletion of an unused font. The current CSS/JS and retained
CSS/JS revisions are checked for filename/checksum references, including URL
and CSS escapes; referenced fonts remain protected. Damaged revision contents
stop deletion. The API adds `DELETE /sites/{site}/fonts/{font}` under the existing
`site-assets.write` capability and font system-token/site guards, with required
`confirmed: true` and `expected_checksum`. Missing or changed files are refused.
File writes, uploads and deletion share a site-scoped filesystem lock. Fonts
still cannot be overwritten. Keep independent site backups for deleted files.

## 1.153.0: Site fonts, asset recovery and delegated site backups

Run the normal package update and migrations. The new data migration grants
`cms.site-backups.read` and `cms.site-backups.create` once to the protected
standard Site Admin and Editor roles. Custom roles are unchanged; later
revocations remain revoked on retries. Review the two permissions in role
management when a site should not offer portable backup creation/download.
Site access remains required. These grants do not permit installation backups,
database recovery or imports.

Assets now provides CSS, JS and Fonts tabs. WOFF2 uploads are immutable,
site-owned files of at most 2 MiB. Uploading does not modify CSS or activate a
font. Move existing embedded fonts explicitly, preserving the original font
descriptors and using the supplied relative CSS URL. The CSS/JS editor keeps
its 300,000-character limit. Existing styles and fonts remain unchanged by the
upgrade.

CSS/JS history can be reviewed and downloaded with asset read access. Restoring
requires write access, explicit confirmation and a matching current checksum;
the current contents are preserved before replacement, including an empty
file. History follows existing retention and is not an independent backup.
Portable site backups created from the new site menu include media and site
files, including CSS, JS and fonts. Keep independent backup copies as needed.

## 1.152.2: Adjacent short-action results

No schema, credential or API-client migration is required. This release bundles
WebBlocks UI v2.44.0, including its matching styles, icons and JavaScript. Keep
those package assets together when publishing or overriding CMS assets; an
older UI runtime does not provide the adjacent result API.

Token/environment-example, URL and managed-user password controls now show
small persistent results beside the action. Verification-code delivery uses the
same result region while retaining its server-issued resend cooldown. Existing
native saves, connection/mail tests, field validation, update and job progress,
and detailed preview/recovery behavior keep their existing contracts. Hosts
with customized copies of these CMS views should adopt the explicit adjacent
hooks and dedicated live slots described in the admin UI ownership contract.

## 1.152.1: Confirmed content preservation

This release includes the native management and restore-to-draft APIs prepared
in 1.152.0. No runtime, schema, credential or token capability change is added.
Native page saves may update translation bookkeeping timestamps when workflow
changes; editorial values and block states remain preserved. Preservation
verification now exercises clock advances independently of that metadata.

## 1.152.0: Native management API

No schema or credential migration is required. Native installation management
operations are opt-in: grant their individual capabilities in the panel to an
installation-wide system token owned by an active Super admin. Existing default,
personal and site-scoped grants do not gain this authority. Direct user, role,
API key and authentication management remain panel-owned. Discover the installed
request contracts through `/webadmin/api/openapi.json`.

Trusted HTML creation and content rewriting remain refused. Authorized native
lifecycle operations can preserve existing HTML through cloning, staging,
promotion, publication, transfers and recovery. Slot wrapper HTML remains
human-owned. API clients must retain normal operation and publication approvals.

Full backup recovery requires separate `backups.restore`, explicit confirmation,
risk acknowledgement and the approved archive SHA-256. It restores the whole
snapshot, including historical account/security records. Inspect saved restore
state after an unknown outcome before retrying. API promotion plans are consumed
once before side effects; after failure or transport loss, inspect the target
and backups and prepare a new reviewed dry run. Existing native safety backups,
archive validation and resumable import state remain authoritative.

The page-scoped `POST /webadmin/api/pages/{page}/restore-draft` uses existing
`content.publish` plus `X-WebBlocks-Confirm: 1`; no new token capability is
required. Personal callers additionally need the native unpublish permission
for published pages, or return-to-draft permission for other eligible states.
Content, block states and existing HTML remain intact. Already-draft retries
write nothing. Shared Slot sources, restore candidates and staged updates use
their existing dedicated workflows.

## 1.151.10: Shared media, slot and page write lifecycle

No schema, credential or token migration is required. New personal API media
uploads and remote fetches retain their uploader and immediate owner access.
Existing unassigned media is not reassigned because its historical owner cannot
be inferred. System-token writes do not inherit an ambient session user.

Shared Slot block creation/publication and existing-page slot synchronization
and source changes now record the owner and revision atomically. Revision
failure rolls back the content change. Empty publication and already-complete
slot synchronization remain no-ops. Initial page/content-plan writes retain
one complete aggregate snapshot instead of intermediate revisions.

Page settings, translations and CSS/JS assets share transactional actions and
actor handling. Full forms, API PATCH omission, MCP draft/version/consent checks
and existing capabilities remain distinct. Page asset API writes now reject
negative/non-integer order, malformed boolean flags and invalid path types or
lengths with 422, matching panel rules. Clients must send valid values; omitted
PATCH fields remain unchanged. No MCP management tools or permissions are added.

## 1.151.9: Shared catalog, site and locale writes

No schema, credential or API client migration is required. Plugin catalog
installation/update now shares selection and runtime orchestration across the
panel and API. Native compatibility, integrity, setup and activation behavior
is retained; updates refresh static assets without mixing provider versions.

Site fields and optional locale replacement share a transaction. Interactive
forms may retain existing disabled assignments and deliberately detach a
language with translations; automated API selection requires globally enabled
locales and protects translations from detachment. Both keep the global default
and reject newly assigned disabled locales. Global default changes preserve the
enabled default, site assignments and system setting together. API promotion of
a disabled locale requires an explicit enabled state. Existing token scopes,
PATCH omission/clearing, custom locale entry and MCP tool boundaries remain.

## 1.151.8: Shared structural writes and metadata

No schema, credential or token migration is required. Structural block writes
now update the owning record's modification time and personal caller together
with its revision. Shared Slot metadata writes use the same source/revision
lifecycle in the panel and API. New layout selections must be active catalog
handles; an existing inactive selection may be retained, and null clears it.

Block link writes share the same destination validation. Both API `url` and
`settings.url` support internal paths, anchors, HTTP(S), `mailto:` and `tel:`.
For supported setting-backed destinations, top-level `url` takes precedence
when both aliases are supplied and both update the canonical setting. Invalid
new destinations are refused. Historical values remain readable; unrelated
partial edits retain them. MCP keeps its authorized draft and conflict checks.

## 1.151.7: Shared theme and language catalog operations

No schema, credential or API client migration is required. Panel catalog forms,
installed-package update actions and API requests share selection admission and
native installer dispatch. The installed list still revalidates the current
compatible update candidate; theme API calls retain version/checksum pins.
Language source compatibility, native reinstallation and explicit API
install/update conflicts are preserved. Installation does not change site theme
activation or language preferences.

## 1.151.6: Shared navigation and block-edit rules

No schema or token migration is required. Navigation forms and the API accept
site paths or full HTTP(S) destinations, with the same three-level subtree
limit. Unsafe or unsupported historical destinations remain stored but render
no link; edit the affected item to use a supported destination. Existing
localized labels, menu records and unchanged legacy parentage are retained.

Single-block API PATCH now records the owning page or Shared Slot modification
time and complete result revision atomically. Failure to capture the revision
rolls back the edit. PATCH still preserves omitted fields and relations; MCP
still edits only its authorized drafts. Permissions and publication operations
are unchanged.

## 1.148.0: Sitemap and language discovery

Sitemaps and public HTML language alternatives now share page indexability and
known redirect checks. Effective Laravel redirect routes and Redirect Manager
0.1.32 rules are omitted from both URL locations and language alternatives.
The Redirect Manager bridge requires its active web middleware on the matched
route and preserves its scope and middleware precedence. Other plugin versions,
arbitrary controller redirects and web-server rules require an explicit host
discovery provider; they are not inferred from a stored redirect alone.

No migration, plugin installation or content change is required. Automatic Pages
rules retain their current state. Restoring previous publication still pauses
automatic routes and restores retained native pages; eligible restored pages
can appear in the sitemap. Redirect targets are not imported into this site's
sitemap. Existing 301/302 responses and canonical URLs are unchanged.

Redirect knowledge is checked after the native sitemap cache. Disabled rules
can therefore make an eligible URL reappear without waiting for cache expiry.
Private previews retain their existing noindex behavior. See the independent
documentation's Coexistence guide for the read-only host integration contract.

## 1.143.2: Extensions catalog address

Plugins and public themes use `https://extensions.webblocksui.com` by default.
Set `WEBBLOCKS_EXTENSIONS_CATALOG_BASE_URL` in the host `.env` to share a custom
catalog. A nonempty `WEBBLOCKS_PLUGIN_CATALOG_BASE_URL` still takes precedence
for plugins and also supplies the theme address when the Extensions override
is unset. If both are set, themes use the Extensions override. Themes require
an HTTPS origin with no path, query, fragment, or credentials. An explicitly
empty Extensions override disables theme browsing.

If the host has a published `config/webblocks-plugins.php`, check its `catalog`
section. A retained `base_url` that still defaults to the old domain takes
precedence over the package default. Update that fallback or remove it to follow
the package configuration. Rebuild the Laravel config cache after changing
the host configuration or `.env` if the installation uses config caching.

## 1.117.2: System Pages start with editable native content

In Pages, choose a site and prepare a System Page. Its initial draft already
contains native CMS blocks and translations. Use **Main → Edit Blocks** to edit
the prepared content and the usual page settings for layout and Shared Slots.
The normal editor opens with the saved default text filled in. Previews render
saved blocks; publication uses the ordinary page and block workflow.

No additional migration is needed. The native starter declarations supplied by
Commerce 0.17.5, Campaigns 0.7.8, Appointments 0.16.5 and Memberships 0.2.5 remain
supported. Runtime forms and transaction state stay feature-owned.

## 1.117.0: System Pages and modal tools

Run the normal package update migrations to create the relational system-screen bindings. In Pages, select a site and prepare a System Page draft before configuring its layout and Shared Slots. No design is published automatically. Updated first-party plugin releases declare their screens; older plugin releases retain their built-in rendering.

Former search and cookie-preference HTML URLs redirect to the localized home and open the existing modal. JSON search and consent form endpoints remain available. A host-owned homepage must include the CMS public overlays and fallback fragments to provide this redirected experience.

The maintenance gate uses the primary site's published 503 design, rendered before the update starts; its saved HTML works while the application and database are unavailable. This response is installation-wide. Transfer System Page designs through Site Import; exclude them from packages intended for the existing path-based Site Promotion workflow.


## 1.113.0: automatic required update steps

The panel and `webblocks:updates:run` require Publisher plan protocol 1. They pin
one final target and execute only mandatory bridges in fresh PHP processes with
continuous maintenance and a global lease. Every step retains backup, mandatory
checksum/signature checks and fresh-runtime Composer verification before commit.
The additive relational migration stores the parent and ordered step receipts;
no JSON persistence is added. Failed steps restore their own last verified
checkpoint. Unknown or incomplete recovery retains maintenance and blocks new
updates until reviewed. The existing API keeps its single-step approval contract.
Deploy Publisher plan support before enabling this release. Older engines need a
normal update to obtain the coordinator; other products retain one-step behavior.

When Maintenance → Update reports an incomplete chain schema, use **Repair
installation** if offered. The CMS creates and validates a backup, then applies
the pending chain migration from the running package. If the migration is
already recorded or the step table is damaged, ask hosting support to inspect
the installed package and database before retrying. After external Composer
deployment, run the documented finalizer in the release directory against the
application database. Require its successful exit before ending maintenance.


## 1.112.3–1.112.4: Composer-owned package updates

Publisher manages backups, maintenance, migrations, assets, verification and
recovery. Its new updater delegates package installation to Composer and checks
installed runtime files against the signed artifact. Exact CMS pins advance
through Composer; version ranges and unrelated root requirements are preserved.

Older archive-based updaters need two panel updates. Install preparation release
1.112.3 first, then check for updates and install 1.112.4 or later. No terminal
command is required. The preparation release installs the new update engine
using the existing package/metadata rollback boundary. It does not start Composer
inside the old updater's migration subprocess. The following update uses the new
engine's full vendor/Composer snapshot to resolve missing CMS dependencies safely.
Only after this following update is the legacy Composer state reconciled.

The 1.112.2 migration bridge incorrectly required all dependencies to exist
already. Historically updated installations may be missing composer/semver even
though their runtime reports 1.112.1. The bridge then rejected Composer's necessary
addition and restored the backup. The new preparation path supersedes that
bridge; do not retry 1.112.2 to repair this condition. Earlier CMS versions follow
the existing compatible-release path to 1.112.1, then 1.112.3. Releases after
1.112.3 require that preparation updater. Publish each Composer release before
its corresponding Publisher artifact.

Operators who independently choose a manual Composer deployment still own their
pre-deployment backup, maintenance and rollback. After Composer updates the
package, run `php artisan webblocks:updates:finalize --force` before leaving
maintenance. This alternative is not required for the panel transition.

After adoption, the complete terminal entry point is
`php artisan webblocks:updates:run`; it uses the same engine as the panel.
Separately managed Composer deployments use `webblocks:updates:finalize` for
discovery, package update migrations, cache/catalog/assets and version persistence.
The finalizer checks lock/runtime version and reference consistency before acting
and shares the CMS update lock. Production CLI commands require confirmation or
`--force`. Composer scripts and plugins are disabled in the managed package flow;
product steps run explicitly. Composer must support minimal targeted updates.

The managed flow preserves the complete vendor tree, original Composer files
and Laravel bootstrap cache until final validation. Failed recovery keeps
maintenance active. An interrupted `.publisher-recovery-*` copy requires operator
review before another managed update; do not delete it to bypass that check.
Publisher Client's existing other-product strategies remain unchanged. No
Publisher server upgrade or new product repository is required by this change.

## 1.107.0: Site cookie and privacy management

Run the normal package migrations. The update adds relational site consent settings, service overrides, translations and cookie descriptions, plus the External Content block. It requires no new Composer dependency or external consent platform.

Open Cookies and Privacy in the admin sidebar and review each site's settings. Existing sites inherit the former effective Visitor Reports consent-banner setting once; later privacy settings are independent of reports. Published YouTube, Vimeo and Google Maps content uses managed consent placeholders. Disabled consent or disabled providers leave those embeds blocked. Uploaded local video is unchanged. A legacy analytics decision can authorize only CMS measurement, never the new external providers.

Existing API tokens do not automatically receive the new `consent.read`, `consent.write` or system-only `consent.code.write` capabilities. Assign only the required site scope and capabilities. Executable source management requires a Super admin in the panel or a system token with source authority.

Move independently added tracking code from custom head HTML, site JavaScript, tag managers or unregistered plugins into managed integrations when consent control is needed. The CMS does not automatically intercept arbitrary script execution. Overrides of the public layout, cookie-consent partial or Video renderer should be reconciled with the new native consent markup and locally shipped runtime. Use `#cookie-settings` to reopen preferences.

## 1.106.4: Account recovery and session revocation

Run the normal package migrations. The update adds relational per-account recovery state and nullable audit source/reason fields. It does not reset accounts, change role policies or end existing sessions merely because the package was upgraded.

An enrolled Super admin can reset another CMS account from Users after confirming their own password and a fresh email or recovery code. Verify the account owner's identity first and record a reason without secrets. A replacement profile email is optional and must be accessible to the owner; the owner must prove it during new verification setup. Self-reset is unavailable in the panel.

Server operators can recover an account by ID or current profile email with `php artisan webblocks:two-factor:reset USER_ID --reason="Owner identity confirmed" --dry-run`. Remove `--dry-run` for interactive confirmation; use `--force` for deliberate non-interactive execution. Add `--email=recovery@example.test` when the profile mailbox is inaccessible. The same command works for the only Super admin and requires server access rather than a working CMS login. If plugin startup prevents normal console boot, the existing `WEBBLOCKS_PLUGIN_SAFE_MODE=1` environment switch remains available.

A reset invalidates existing email and recovery codes, rotates remembered sign-ins and session authorization, and requires fresh setup regardless of role policy. Existing sessions are rejected on their next web request, including host web routes, across session storage backends. Previously rendered pages are not removed from the browser. The user's password, activity and roles remain unchanged. Bearer-token APIs keep their independent authentication. Panel and console recovery are recorded atomically in Users & access audit history; console records identify server-command authority without attributing a CMS actor. Keep reasons free of passwords, codes and other secrets.

Do not remove recovery state to bypass enrollment. Rollback must preserve revocation and audit evidence; older binaries do not enforce the new session-version boundary, so restore the matching backup and reconcile sessions before downgrading.

## 1.106.3: Email verification and panel account management

CMS sign-in now uses email codes through the existing CMS outgoing-mail settings. No authenticator app, new Composer dependency, queue worker or external QR service is required. Normal account management stays inside the CMS panel; incomplete sign-in, required enrollment and plugin recovery retain the restricted authentication screen.

Before upgrading an installation with enabled TOTP accounts, confirm outgoing-mail delivery and access to those accounts' current profile mailboxes, and retain their saved recovery codes. The normal update migrations bind enabled credentials to each account's current profile email, rotate session proofs, remove TOTP secrets and unfinished setup, and preserve recovery-code hashes and role enforcement. Email codes expire after five minutes and are single use. Delivery failures leave verification incomplete; recovery codes remain available. Log and array mail transports, including fallback destinations, are refused.

After setup, verification stays bound to the confirmed address independently of later profile changes. Changing it requires the current password and an existing email or recovery code, followed by confirmation of the new profile address. Replacement renews recovery codes and requires other sessions to verify again.

The schema no longer supports TOTP-only binaries. A rollback must restore the matching application and database backup. Password resets preserve verification, and no automatic administrator reset is introduced.

## 1.106.1: CMS two-factor authentication

CMS TOTP uses PHP's built-in cryptographic functions. There are no additional 2FA Composer packages or XMLWriter requirement, and no QR-code setup. In your authenticator app, add an account manually, choose time-based (TOTP), and enter the key shown by the CMS. The profile uses six digits, HMAC-SHA-1 and 30-second steps.

The normal package update and CMS migrations are sufficient. A panel update does not need a separate Composer dependency refresh for 2FA. Composer-managed installs can remove the previous optional libraries through their normal dependency update workflow; the CMS does not change the host dependency lock.

The migration adds dedicated CMS credential, pending-enrollment, recovery-code and role-policy tables. It does not modify host passwords or enable enforcement by default. Back up the database and application encryption key together; losing the key makes encrypted authenticator secrets unusable. Restoring older database backups may also restore consumed recovery codes and previous factor settings, so reconcile security state before reopening access.

Users enroll through Profile → Manage two-factor authentication. Super admins configure mandatory roles under System → Settings → Security. A matching assignment on any site requires enrollment before further panel access. Existing sessions must verify when 2FA is enabled. Confirm access to an authenticator or safely stored recovery codes before requiring enrollment. Password resets preserve the factor; they do not serve as an MFA bypass. There is no email-based or automatic administrator reset path.

## Admin navigation and ACL screens in 1.105.1

Version 1.105.1 reorganizes existing sidebar destinations and aligns the Roles and permissions listing with shared CMS controls. Dashboard, Sites, Pages, Media and Assets remain direct links. Users, Roles and permissions, and API Tokens are under Users & access. Grouped links show icons and the active destination's group opens automatically. Existing authorization checks, plugin groups, SQL role grants and API capabilities are unchanged; no new database migration is introduced. Installations overriding the admin layout or ACL index should review their view overrides.

## SQL roles and permissions in 1.105.0

Run the normal package update migrations. Existing Site Admin and Editor site assignments are imported into protected SQL compatibility roles, and existing Super Admins receive a separate system membership. Existing rights are preserved, including Editor page deletion and moving published pages back to draft. Re-running the ACL migration does not restore revoked membership or grants.

Active Super Admins can create narrower roles at `/webadmin/access/roles`, assign one role per user/site and inspect effective grants. Custom roles use explicit operation permissions; publishing, unpublishing, archiving and deletion are separate. Personal API tokens remain limited by both token capabilities/sites and current user grants. Enabled plugins must explicitly opt site permissions into custom-role delegation. CMS permissions do not bypass the host application's authorization rules. Publishing the package does not apply it to installed sites.

Back up the application files, database, environment configuration, storage, and uploads before changing CMS versions or installation topology. Validate the result in a non-production environment. Do not delete host-owned files or data as a blanket migration step.

## 1.89.0

- CMS homepage, locale, nested page, and legacy page routes now use real Laravel fallback semantics. Ordinary host routes win; a host controller's 404 is not replaced by CMS content. Audit addresses that previously reached CMS only because of route shadowing.
- Missing/empty `webblocks-cms.public.mount` preserves current integrated URLs and stored translation paths. Existing published config does not need forced replacement. Opt in through `WEBBLOCKS_CMS_PUBLIC_MOUNT=wb` or the config key when an isolated content mount is needed.
- Treat mount activation/change as a site URL migration: rebuild config/route caches, reload long-lived processes as appropriate, run `search:rebuild`, review manual links, and select redirects without claiming host-owned addresses. No URL/data migration runs automatically.
- In mounted mode the host owns root `robots.txt`; include the mounted sitemap there. Admin/API/assets/form endpoints stay in their existing dedicated areas. Legacy content redirects live only inside the active mount.
- Normal host catch-alls still win. Independent host/CMS fallbacks require deliberate integration; they do not chain automatically. A colliding CMS page fallback name receives `webblocks.public.` so the host name and cached route serialization remain valid.

See [Public Routing](https://cms.webblocksui.com/docs/public-routing) for the complete contract.

## 1.49.0

- **Site domain API endpoints now require capabilities.** The `/admin-api` domain routes previously checked only that a CMS API token was valid, so any token could add or remove a domain. Adding, updating, and promoting a domain now require the new `domains.write` capability, and deleting one requires the new destructive `domains.delete`. Reads require `content.read`, which normal tokens already have. Grant the new capabilities on the System > API Tokens screen to any provisioning tool that manages domains, before upgrading it.
- **Domain endpoints have a canonical home.** The same routes are now registered under `/webadmin/api` alongside the rest of the Internal Content API, and gain `PUT .../domains/{domain}` and `POST .../domains/{domain}/primary`. The `/admin-api` prefix keeps working. Prefer `/webadmin/api` for new integrations: its paths are covered by the CSRF exemption, which the legacy prefix never had.
- **Content plans reject unrecognized fields.** `POST /webadmin/api/content/validate` and `/content/apply` used to ignore any plan key they did not understand, so a plan carrying an unsupported field applied cleanly and wrote none of it. Unknown keys now fail with `422` and the code `unsupported_plan_fields`. Tools that sent extra fields alongside a valid plan must stop sending them.

## 1.41.0

WebBlocks CMS `1.41.0` replaces the two-phase System Update flow with a one-click flow. Upgrading through the in-app updater is supported from any `1.40.x` package-mode install: the release artifact keeps the package shape and file paths the `1.40.x` engine validates, so the old engine can apply `1.41.0` directly.

- **One-click updates with automatic backup and restore.** A single `Update to X` action now downloads, backs up, applies, migrates, and verifies the release in one run. The updater takes an automatic pre-update backup before applying and automatically restores it when the apply fails; a failed-then-restored run is recorded with the new `restored` run status. If the automatic restore also fails, the run is recorded as `failed` with both error trails in the run log.
- **Removed admin endpoints.** The `system/updates/continue`, `system/updates/cancel`, and `system/updates/support-report` admin endpoints are removed along with the two-phase pending state and the super-admin support-report download. Anything that linked to those routes must use the remaining `system/updates` index, check, apply, and indicator routes.
- **Pre-update backup download step removed.** The update screen no longer offers a backup download before applying. Automatic pre-update backups (and all other backups) remain available on the Backups screen for download, restore, and deletion, and via `php artisan system:backup:restore` on the CLI.
- **Server-backup advisory.** The update screen now shows an advisory recommending a fresh backup before a major update, linking to the Backups screen. Take a server-level backup (files plus database) before large upgrades; the automatic pre-update backup covers the database and CMS-managed uploads, not host-owned files outside the CMS.
- **Source-maintained apply mode retired.** `WEBBLOCKS_UPDATES_MIGRATION_STRATEGY` is ignored, and the `installer.migration_strategy` and `installer.pending_cache_ttl_seconds` config keys are removed. In-app updates always target the canonical Composer package root `vendor/fklavyenet/webblocks-cms` and always run package update migrations from `database/migrations/updates` when present. Source-maintained maintenance checkouts update through git/Composer, not the in-app updater.
- **Trimmed update-screen view contract.** Forks that override `admin/system/updates.blade.php` must adapt: the view now receives `report`, `runs`, `preflight`, and `checkedAt` only. The pending-update, blocker-state, and support-report view data is gone.
- **New language keys for translated forks.** The `updates.*` admin language group is rewritten to the v3 vocabulary and adds the `server_backup_advisory` and `server_backup_advisory_link` keys plus the `statuses.restored` label. Forks that maintain their own admin translations should re-sync the `updates.*` group against the shipped `en`/`de`/`tr` files.

## Package-only repository transition

WebBlocks CMS `1.37.0` is the first release tagged directly from the package-only repository root. Installations on the `1.36.1` compatibility release may upgrade through their documented Composer or Publisher/System Updates path. The repository transition changes source distribution topology; it does not replace host-owned application state or introduce a CMS schema or WebBlocks UI version change.

## Composer/package-native installations

Keep the same Composer package identity, `fklavyenet/webblocks-cms`, and use Composer in the host application to resolve an intended released version. Follow release-specific notes and use the CMS System Updates flow only according to the installed package's documented update contract.

## Existing full-repository clones

The historical WebBlocks CMS repository was a complete Laravel application. The package-only repository no longer contains that host application. Do not assume `git pull` across this transition is safe: it can remove or conflict with the host shell.

Plan a staged conversion instead. Inventory and back up the existing `.env`, database, storage/uploads, project content, plugins, public overrides, and installed-version state. Prepare a normal Laravel 13 host separately, require the same Composer package identity, verify configuration and database connectivity, and test package installation/update behavior before redirecting traffic or retiring the old clone. Preserve the old installation until the replacement is verified.

## Source-maintained installations

Some maintenance layouts keep package source at `packages/webblocks-cms`. Compatibility code still recognizes this topology. Do not delete or relocate that source merely because the public repository becomes package-only; the maintenance harness must first adopt an explicit authoritative checkout/synchronization model.

As of `1.41.0`, the in-app updater no longer has a source-maintained apply mode: System Updates always target the canonical Composer package root `vendor/fklavyenet/webblocks-cms`. Source-maintained maintenance checkouts are updated through git/Composer, not through the in-app updater.

## Publisher/System Updates consumers

Publisher artifacts and in-app System Updates are not GitHub source checkouts. Continue using the installed client's supported, checksum/signature-verified update flow. Do not replace it with a Git pull, and do not retire legacy bridge behavior without separately released compatibility evidence.

## New Laravel hosts

For a new Laravel 13 application, follow the Composer-first flow in [README.md](README.md). The package install command may patch the normal User model and remove only Laravel's untouched welcome route; review backups created by the command and keep host customization under host ownership.

## Documentation repository separation

User documentation is maintained in the independent `webblocks-cms-docs`
repository and is excluded from CMS distributions. The runtime inventory endpoint
now reads the packaged `resources/contracts/inventory.md` contract.

Older Publisher packages used `docs/LICENSE`. Version 1.89.1 was the bridge
release: its ZIP retained that legacy layout while installing an updater that
accepts both layouts. Current Publisher, Composer, and Git distributions use
root `LICENSE` and contain no documentation tree. The updater still accepts
legacy `docs/LICENSE` packages and prefers root `LICENSE` when both are present.

Installations using a pre-1.89.1 updater must first install the 1.89.1 bridge
release, or upgrade through Composer, before applying current Publisher packages.

## 1.104.3 — shared update progress

Version 1.104.3 includes released Publisher Client 1.2.0 sources and an additive nullable `state` column on SQL update steps. Run the normal package update migrations; the migration is repeatable and preserves receipts on rollback. Earlier schemas remain readable. CMS keeps its existing approved asynchronous operation admission and SQL backup/recovery tracking. The modal uses the shared external asset and lists reached steps with durations; a matching terminal operation and installed-version verification are still required. Refresh an active update to resume its operation, or recheck status without resubmitting the update. Detailed procedures stay in the Updates handbook. Publishing this release does not update live installations.

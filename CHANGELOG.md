# Changelog

## 1.174.0

- Find Embedded applications under Extensions. Existing links, system permissions and direct ZIP uploads keep their behavior.
- On a single local test site, use the optional private catalog in the panel or API to verify and install a version, then select it separately. Select an earlier verified release to roll back while keeping the application ID and block references.
- Let selected catalog iframes request supported Host v1 features for language, resizing, navigation and guest progress. Existing site scripts continue to handle their own messages.
- Run update migrations and refresh public assets. The catalog pilot is off by default and unavailable in production.

## 1.173.0

- Preview retained data across installation generations in Extensions, the management API and the CLI. Review linked sites, jobs and external services before planning maintenance.
- Uninstall keeps business data. Disabled providers no longer accept new blocks or jobs. Reinstalling a plugin preserves block identities and leaves previous work paused.
- Check file ownership, site and token dependencies and package integrity during removal. Avoid duplicate PHP declarations when updating a running plugin.
- Apply the new database migrations. Permanent deletion remains disabled by default. Normal uninstall requires no new deletion permission.

## 1.172.7

- After clicking the admin language menu, use the arrow keys to move between languages. Home and End focus the first and last options. Moving focus leaves the current language unchanged.
- Bundle WebBlocks UI 2.52.2 for keyboard navigation in standard dropdowns. Manual upgrades require a public asset refresh and a compiled view cache clear. No database migration is required.

## 1.172.6

- The Media Library and asset picker now show the configured file size limit in the open upload dialog when a file exceeds it. This also works on installations that normally redirect after a validation error. The selected file and entered details stay in place without a page reload.
- Upload limits and server-level HTTP 413 handling are unchanged. Upgrading from 1.172.5 requires no migration or asset refresh.

## 1.172.5

- Generate multilingual sitemaps with fewer database queries. The CMS now loads shared URL and design data in batches and checks route candidates by path. It still checks current publication, access and redirect rules.
- Give each valid collection page after the first its own canonical, Open Graph and alternate language URLs. The first page keeps the base address. Tracking parameters and unrelated filters stay out of these URLs.
- Clear compiled views after a manual upgrade. No database migration or configuration change is required.

## 1.172.4

- Set per-file limits under System → Settings → Media upload limits. The new defaults apply on upgrade and on fresh installations. Images allow 8 MiB, documents 16 MiB, and audio and video 32 MiB each. Existing files are unchanged.
- Show the limits before upload and explain oversized files in the Media Library and asset picker. CMS pages now include an illustrated HTTP 413 response. A proxy may still return its own error page.
- Apply the same limits to API uploads, replacements and remote imports using the detected file type. Add MP3, Ogg audio and WAV support.
- For manual upgrades, refresh public assets and clear compiled views. Check PHP and proxy limits separately. No database migration is required.

## 1.172.3

- Pause one site in Sites → Site settings → Site while keeping the administration panel and other sites available. Visitors receive HTTP 503 with retry guidance until maintenance is turned off.
- Refresh the built-in 404 and maintenance screens with illustrated WebBlocks UI layouts. Match the requested language even under a public mount and honor the visitor's light, dark or automatic mode. Published custom designs retain priority.
- Run the package migrations and refresh public assets, cached routes and compiled views after a manual upgrade. Existing sites stay open by default.

## 1.172.2

- Show the installation ID with a copy control under System → Settings → Runtime information. Remove the separate Installation screen, its panel actions and the Updates link. Existing installation management and approved Publisher history repair remain available through the API and CLI.
- Clear cached routes and compiled views after manual upgrades; the standard updater handles finalization. No database migration, public asset publication or WebBlocks UI version change is required.

## 1.172.1

- Bundle WebBlocks UI 2.52.1, including focused error-field contrast, route navigation semantics and optional visible choice-card controls. Sidebar UI credits follow the updated runtime automatically.

## 1.172.0

- Honor Sidebar Brand text colors selected in Appearance in light, dark and automatic modes. Derive readable link colors for raised dark surfaces and selected sidebar rows from the site palette.
- Choose `{{ webblocks.ui_credit }}` in Sidebar Footer to display the bundled WebBlocks UI version and a localized link to the developer. Existing text and site variables remain unchanged.

## 1.171.1

- Restore light and dark browser icons on public pages and previews when the layout passes the site and only a default favicon URL. The shared head now resolves both media selections from the owning site.
- Keep a single Apple touch icon and the existing fallback for sites with a single icon. No schema or dependency changes are required.

## 1.171.0

- Select separate light and dark images in Navbar Brand, Sidebar Brand and site favicon settings. Single selections work in both themes. Logos follow page mode and tab icons follow the browser. The internal content API and site transfers carry the optional selections.
- Run the normal package migrations to add the nullable site favicon reference. Existing logo and favicon choices remain valid.
- Align CMS product marks and adaptive browser icons with Ocean blue (`#118AB2` on light surfaces and `#4CC9F0` on dark surfaces).

## 1.170.1

- Use the pinned WebBlocks UI modal manager for public search. Keep Tab and Shift+Tab inside the dialog, restore focus to the current opener or initiating inline form control on close, and retain shared Escape, backdrop and scroll-lock behavior. Keep the query field focused after the shared opening frame; cancel pending focus and search work when closed.
- Focus the submitted contact form's linked error summary after initial fragment navigation completes. Preserve focus already claimed by another control, keep other forms independent, and leave ordinary renders and persistent feedback unchanged.
- Cover fragment-bearing validation redirects, field/error isolation, stable search focus, reopening, close controls and keyboard containment in HTTP and real-template browser regressions. Update upgrade guidance and canonical runtime/public documentation. No database migration or WebBlocks UI pin change is required.

## 1.170.0

- Bundle WebBlocks UI 2.51.0 with corrected modal keyboard containment, tab semantics, control boundaries, tooltip hover/focus behavior and localized slider pagination labels.
- Add an explicit Decorative image purpose to native Image editors and Internal Content API schemas. It renders empty image alt text, preserves stored descriptions and gives linked/viewer images an accessible action name. Content and Logo inheritance stay compatible, including translated edits, Shared Slot ownership and saved previews. The existing typed SQL purpose field is reused; no database migration is required.
- Fix the Image viewer checkbox label by removing the duplicate hidden-input ID. Add named keyboard up/down gallery actions with focus retention, boundary states, synchronized submitted order and localized position announcements for existing, nested and newly added items.
- Link all public contact-form errors to their fields, associate field descriptions and invalid states, and focus the targeted error summary after validation. Other forms on the page remain independent. Add focus-revealed skip links to the admin and public main content.
- Update canonical accessibility contracts and image guidance, six built-in interface translations and the Russian language-pack source. Add persistence, API, preview, locale, real-template and browser regression coverage.

## 1.169.21

- Use the scalar setup-admission check in both installed-plugin registry passes. The executable-definition pass no longer reloads complete setup/rollback documents after the metadata pass has already checked the same version.
- Add a regression that creates a real installed manifest and resolves the service provider's registry factory, checking active/absent plugins and the absence of full document reads. Preserve failed/running setup blocking and all existing native fallback paths. No database migration or WebBlocks UI pin change is required.

## 1.169.20

- Share native request-local table discovery with installed-plugin activation and versioned navigation/page-list caches. Ordinary data writes invalidate domain values while preserving table answers; DDL, unknown statements, rollback and subsequent requests refresh schema state. Keep connection and prefix isolation and native missing-table fallbacks.
- Check native plugin setup admission using a scalar relational status projection instead of hydrating setup details, previous versions and legacy documents. Reuse matching version-health fields; preserve canonical scalar kinds, emergency switches, failed/running setup blocking and database-write/rollback freshness. Custom model scopes, retrieved observers, repository overrides, historical files and unusual document shapes retain full decoding.
- Refresh schema availability for long-lived query-cache helpers on each request, including changes made outside their connection events. Retain SQL-owned cache generations, transactional invalidation, cache-outage fallback, publication and access guards.
- Add native plugin-start/HTTP profiles, schema and setup-state regressions, and a disposable prefixed MySQL-compatible SQL projection check. Native sessions, rate-limit counters and content-source expiry remain unchanged. No database migration or WebBlocks UI pin change is required.

## 1.169.19

- Load published page-owned blocks and compatible Shared Slot assignment blocks as one public read graph. Share bounded relational settings, metadata and media reads across that graph; retain source ownership, publication filtering, independent render clones and native per-source loading for custom scopes or retrieved observers.
- Load translation relationships for the actual block families, including declared plugin copy, and reuse the native block media aliases. Keep preview loading and explicitly loaded relation overrides intact.
- Prefetch localized editorial links using only page translation identities and paths, with the existing published-page/site guards and suffix/mount rules. Avoid hydrating linked pages and their settings; custom page/translation scopes, retrieved observers and resolver subclasses retain the full-model path. Domain writes and subsequent requests refresh link projections.
- Route ordinary CMS model attributes directly through Eloquent using pure code field metadata. Decode unchanged serialized block settings once per model instance, preserving defensive arrays, raw attribute replacement, refresh and unsaved clone changes.
- Add combined page/Shared Slot, multilingual link, extension fallback, settings and HTTP profiling regressions. No database migration or WebBlocks UI pin change is required.

## 1.169.18

- Share native current-schema table discovery across public CMS helpers within one request and connection. Preserve native handling of missing tables, qualified names, prefixes and unsupported drivers; schema changes, rollback and subsequent requests refresh these lookups.
- Reuse enabled site locales across implicit/default connection names and header actions, and share independent Slot Type definitions between page, block, Shared Slot and layout graphs. Group retired document-column inspection by table while preserving explicit metadata resets. Retain native application-reference schema probes so restore auxiliary writes keep their bounded batches.
- Load renderer style definitions without editor-only labels and restrict navbar definitions to their block type. Keep editor catalogs and public CSS contracts intact. Combine same-connection installation seed checks using native bound EXISTS queries; retain fresh authorization, session and rate-limit reads and native fallbacks for custom query callbacks or connections.
- Add query-budget, output, mutation, scope and connection regressions, plus a disposable MySQL-compatible schema verification command. No database migration or WebBlocks UI pin change is required.

## 1.169.17

- Prepare visitor consent, identity, locale and event time at the existing page-view call, then persist the event at the end of the same HTTP render scope. Native session persistence and render-time helpers finish before the visitor insert invalidates request-local lookups. Preserve direct logger calls, nested scopes and renderer exception behavior without a background worker.
- Share cacheable content-source generation and payload reads within a request, keeping independent decoded results and the existing site, page, locale, argument and cache-store boundaries. Explicit source invalidation refreshes the request snapshot; uncached sources and normal previews retain their live reads, and source access policies continue to run before resolution.
- Reuse native schema checks across installation/version helpers, share theme style defaults between stylesheet and navbar rendering, and reuse the enabled site-locale set for alternate URLs. Keep domain-write, DDL, rollback and request/worker invalidation.
- Add HTTP, database-cache, schema, consent and session-order regression coverage. No database migration or WebBlocks UI pin change is required.

## 1.169.16

- Reuse the resolved site and owning page while rendering public slots and blocks. Share repeated host resolution and visitor/system schema inspection within the current request and database connection instead of issuing the same reads for each helper.
- Keep request-local domain lookups when Laravel's configured database cache writes disposable values or rate-limit counters. Domain writes, schema changes, transaction rollback and new requests still invalidate the lookups; publication, access checks, locale fallback and visitor consent keep their existing behavior.
- Add regression coverage for repeated renders, multiple hosts, raw writes, rollback and database-cache counters. No database migration, content rewrite or WebBlocks UI pin change is required.

## 1.169.15

- Bundle WebBlocks UI v2.50.1 and adopt its brand-first persistent header in the normal administration panel and extension recovery screen. Keep the product mark, name, navbar controls and full-width divider in place while only the navigation and sidebar footer collapse; release the lower sidebar space to the main content.
- Preserve the shared desktop preference, static panel icon, localized Show/Hide actions, keyboard focus and mobile drawer lifecycle. Mobile navigation and its backdrop start below the actual wrapped header; retain one drawer close control without duplicating the product brand.
- Use the shipped responsive navbar layout, extend normal/recovery shell and browser regression coverage, and update upgrade guidance and runtime inventory. No database migration or content configuration change is required. Manual upgrades must republish package assets and clear compiled views and application caches.

## 1.169.14

- Exclude application-only destinations and supported Google Maps embeds without authored copy from new site SEO audits, including content inside native layout blocks. Use compatible published Shared Slot content when Main is shared; preserve inspection of authored copy in any locale, media and dynamic bindings or collections.
- Omit staged update copies, revision restore candidates, system/Shared Slot source pages and the current site's active Automatic Page design templates before creating page/language work units. Ordinary drafts, draft/paused designs, forms, video embeds, media/download pages, code and normal articles remain inspectable. Invalid embeds and malformed or empty content do not become false clean results.
- Keep page-local SEO checks and historical evidence unchanged. Exclusion does not change content, publication, robots, sitemaps or indexing settings, and cannot mark an old finding as verified fixed. Provider-owned detail paths retain their explicit inspection limits.
- Update upgrade guidance, runtime inventory, canonical SEO documentation, six packaged interface translations and the Russian language-pack source. No database migration or WebBlocks UI pin change is required; run a new audit after updating.

## 1.169.13

- Open site SEO audits with a compact issue summary: one row per supported correction type, distinct affected-page and page/language counts, and a page-list icon. Keep raw evidence and source projections available through the existing API.
- Add separate SEO issue pages with a clear issue title, Back to SEO audit navigation, language filters and native pagination. List each affected page/language once, with accessible public-page and native-editor icons; preserve shared-source editor ownership and same-site boundaries. Identify navigation-definition corrections separately from affected pages.
- Render public Alert titles as styled paragraphs instead of fixed H3 headings. Contextual notes no longer create artificial heading-level warnings; real editorial headings retain their existing checks. Existing content and appearance settings are preserved.
- Update upgrade guidance, runtime and admin UI contracts, canonical SEO documentation, six packaged interface translations and the Russian language-pack source. No database migration or WebBlocks UI pin change is required. Full-audit execution and its duration are unchanged.

## 1.169.12

- Open site SEO audits directly with one paginated Items to fix list: problem, page or shared source, content language, affected pages and a native editor link. Remove raw link/page inventory tabs and the topic-summary drill-down from the panel.
- Show current directly editable findings only. Keep shared-source grouping, distinct URLs and language filters; omit healthy links, intent reviews, inspection limits, resolved comparison records and unavailable or foreign-site editing sources. Preserve all existing API evidence and review projections.
- Keep accessible pencil links to editors and eye links to affected shared uses. Retain the native manual runner, saved scope, optional earlier-run selection and Check after changes verification without asserting publication or live site health.
- Explain finished partial inspections separately from ongoing work. Offer incomplete-check retry for potentially recoverable rendering/provider checks, without a futile retry for unsupported application content alone.
- Update upgrade guidance, the runtime contract and SEO documentation, six packaged interface translations and the Russian language-pack source. No database migration or WebBlocks UI pin change is required.

## 1.169.11

- Keep explicitly declared language transitions in link evidence without creating language-difference review topics. Recognize native language-switcher destinations, matching `hreflang` declarations and trailing target-locale labels such as `(EN)`; retain review for unmarked differences and missing, unpublished or protected targets. Count valid rendered transitions as incoming links.
- Report application-rendered main content as partially inspected instead of suggesting that its content or H1 is absent. Continue checking observed saved HTML, including metadata, duplicate headings and image defects; applications outside visible main content do not suppress ordinary findings.
- Use compact accessible action icons throughout SEO topic, source, affected-content, page, evidence and history tables. Preserve editing destinations, new-tab behavior, localized record labels, keyboard access and WebBlocks UI tooltips.
- Update the runtime contract, SEO documentation, six packaged interface translations and Russian language-pack source. Historical audit evidence remains unchanged; run a new audit after updating.

## 1.169.10

- Reorganize site SEO audits around grouped review topics, affected content and editing sources. Show technical issues, intent reviews, editorial suggestions and incomplete checks in a compact table; keep recorded-link evidence and audit history in secondary tabs.
- Default new runs to published pages. Offer explicit preparation and all-content scopes, preserve the true all-content scope of historical runs, and display distinct page and page/language counts. Report general inspection limitations once instead of repeating them as findings for every page.
- Combine repeated evidence from the same block, navigation item or Site Head source without merging different languages, URLs or unrelated page-owned sources. Keep affected-content lists paginated and editing links pointed at their native source. Resolve historical page/block names only inside the audited site; moved or unavailable sources cannot expose another site's names or editing actions.
- Add Run again and compare after editing. Preserve the baseline and scope; verify absence only after a current complete matching audit fully checks the previously affected page/language pairs. Keep stale, partial, missing-coverage and scope/version-mismatched results unverified; saved-content verification never asserts publication or live HTTP health.
- Add retry-safe relational scope/baseline metadata, additive API projections, six packaged interface translations and the updated Russian language-pack source. Keep publication permissions, the manual runner and the existing WebBlocks UI pin.

## 1.169.9

- Complete the normal signed update after the 1.169.8 source preparation for immutable 1.169.4/1.169.5 engines. Start a fresh panel request after preparation; existing 1.169.6/1.169.7 engines can consume this normal release directly.
- Retire the three saved dependency-security history tables under the existing legacy-worker and recovery guards. Preserve update receipts, content, installation identity and revisions; do not recreate already retired tables.
- Keep automatic Composer/Pint preparation and transient lock/installed security verification in the normal update workflow. Require minimum updater 1.169.6; no framework major or WebBlocks UI pin change is introduced.

## 1.169.8

- Provide a new signed source-format preparation release for the 1.169.4 and 1.169.5 update engines. Preserve the source revision required by those engines instead of sending them the archive-only 1.169.6 envelope.
- Keep legacy dependency verification tables available until the old supervisor finishes its numeric-check verification. Complete this preparation release before starting the following normal update from a fresh panel request. Existing retired tables are not recreated.
- Retain automatic Composer/Pint preparation, transient audits, host constraints, signed package verification and native recovery. No system Composer replacement, framework major upgrade or WebBlocks UI pin change is required.

## 1.169.7

- Complete the normal signed update after the 1.169.6 preparation bridge; require updater 1.169.6 and a fresh update request before this step.
- Remove the saved dependency findings, changes and checks tables after guarding against active legacy workers and unresolved recovery. Preserve ordinary update outcomes, timing, leases and restoration evidence; safely retry partial schema retirement.
- Continue automatic Composer/Pint preparation and transient complete-lock/installed security verification through the ordinary update workflow. No replacement report store, content-authoring change or WebBlocks UI pin change is introduced.

## 1.169.6

- Prepare older installations for the new update workflow with a signed Composer bridge. Finish this release before requesting the following normal update; the bridge install itself does not certify a complete dependency-security audit.
- Automatically select a supported Composer 2.x or verify and prepare the pinned private Composer distribution without changing system binaries. Accept the reviewed official development-only Pint package within existing host constraints.
- Prepare dependencies before update-owned maintenance and retain native recovery checks for interrupted preparation. Provide the application-owner preparation entry point for installations already blocked on older updaters.
- Remove the Dependency security section, detail page and separate panel action. Keep security checks in normal updates and discard detailed findings after verification. Retain the old three history tables during this preparation phase for stopped-operation compatibility.
- Add the operational verification-protocol marker without changing content authoring, host framework major versions, development mode or the WebBlocks UI pin.

## 1.169.5

- Publish the normal source-format release after the signed 1.169.4 compatibility bridge. Require updater 1.169.4 in release metadata so older installations receive the bridge before this source-verified update.
- Run full-lock and installed-set security audits during explicit normal CMS updates, apply compatible security fixes with minimal dependency changes and verify the installed result in a fresh process. The Updates screen also provides dependency-only checks and repairs when the CMS is already current.
- Preserve host constraints, framework major versions, development mode, signed release verification and complete dependency recovery. Missing audit evidence, incompatible pins and unavailable fixes stop the operation with a recorded result.
- Require maintained Composer 2.11.4+ in the 2.x line, configurable through WEBBLOCKS_UPDATES_COMPOSER_BINARY. Standard update finalization handles migrations, asset publication and caches; no additional schema change beyond 1.169.4 or WebBlocks UI pin change is required.

## 1.169.4

- Provide the signed Composer preparation bridge for installations whose older updater cannot resolve the CommonMark security transition. Require CommonMark ^2.11.1 directly while retaining the security conflict; preserve signature, checksum and installed-file verification.
- Install the dependency-security engine and its SQL audit/recovery records. Explicit update actions audit the complete lock and installed set, resolve compatible security fixes with minimal changes and verify the installed result in a fresh process. CMS-current installations also have a dependency-only action on Maintenance → Update.
- Preserve host requirements, framework major versions, development mode and unrelated package identities. Missing or excluded audit evidence remains unverified; unsupported plugins/installers, incompatible pins and unavailable fixes stop the operation. Dependency-only failures restore the full dependency files without restoring the database.
- Require maintained Composer 2.11.4+ in the 2.x line for the new audit workflow. The hosting owner can configure its executable through WEBBLOCKS_UPDATES_COMPOSER_BINARY. The CMS does not replace system-managed Composer binaries.
- Use this compatibility envelope as the required first step before the subsequent normal source-format release. The bridge's old-engine installation does not itself certify a complete dependency-security audit. Update migrations, native asset publication and cache refresh run through the normal updater; no WebBlocks UI pin change is required.

## 1.169.3

- Simplify Cleanup to two saved counts: system backups and revisions. Remove retention schedules, age fields, category switches and manual cleanup controls; keep storage reports in System Health.
- After a new backup completes and passes validation, keep the configured number across all completed backup types, including manual, uploaded and restore-safety archives. Failed creation preserves healthy backups; deletion waits until an active restore has finished using its source. Cleanup failures retain the new archive and remain visible in maintenance diagnostics.
- Apply the common revision count separately to each page, Shared Slot and site/application asset file. Page and Shared Slot pruning shares the content transaction; failed saves roll back both content and history deletion. Retained snapshots remain complete and independently restorable.
- Retire permanent backup protection, individual expiration and legacy age exceptions. Download archives that must be kept independently. Installation and settings saves perform no sweep; the next successful backup or corresponding history save applies the effective count. Legacy API payloads remain accepted with the documented count-based semantics.
- Keep temporary workspaces and obsolete image variants under their existing setting-free automatic housekeeping. Clear compiled views and application caches after a manual upgrade; the standard updater handles this. No database migration, public asset publication or WebBlocks UI pin change is required.

## 1.169.2

- Reuse immutable fresh-schema fixtures in additional maintenance tests while retaining Laravel’s native transactions, rollback and separate connections. Keep migration, restore and custom-schema checks on their native setup paths.
- Reduce repeated search-index rebuilds during test-fixture preparation and PHP extension startup for synthetic Git commands. Preserve existing scenarios and assertions, with added fixture-equivalence and isolation checks.
- Use fail-fast CI and pre-push runs with the existing full selection and fatal-issue policy. Check documentation and inventory provenance before the long gate; `composer test` continues collecting all failures.
- This maintenance release improves development and release verification. No database migration, public asset publication or WebBlocks UI pin change is required.

## 1.169.1

- Clean abandoned temporary workspaces and obsolete image variants automatically after suitable CMS writes or through the existing scheduler. Use fixed 24-hour safety intervals and resumable SQL job steps; normal editing needs no cron, queue daemon or cleanup settings.
- Remove temporary-file and image-variant controls from Cleanup and the configurable Jobs catalogue. Keep original media, current variants and active operations protected. Backup and asset/page/Shared Slot revision retention remain unchanged.
- Preserve legacy cleanup API and CLI diagnostics. Accept but ignore the former disposable-file switches and temporary-age field; surface repeated automatic failures in System Health with read-only job history.
- Clear compiled views and application caches after a manual upgrade; the standard updater handles this. No new database migration, public asset publication or WebBlocks UI pin change is required.

## 1.169.0

- Store complete revision manifests using owner-scoped immutable SQL components. Reuse unchanged block content, translations and settings; block placement is versioned separately. Retained revisions remain independently restorable without a chain of older revisions.
- Add separate configurable maximum counts for pages and Shared Slots (1–1,000; fresh default 3). Enforce each limit in the content transaction, including safety, publication and restoration checkpoints. Existing installations retain their age/minimum-count policy until an explicitly confirmed conversion finishes.
- Add previewed manual history maintenance for one page/Shared Slot, a site or the installation: keep the latest n once, activate an automatic limit, or delete all revisions while preserving current content. Run bounded steps through the panel, API or CLI without requiring cron or a queue daemon. Pause/expiry releases editing; continuing requires a fresh confirmed preview.
- Expire restore previews whose source is pruned and release automatic-page recovery references without changing their status-restoration contract. Add explicit history-deletion permissions and token capability `content.history.delete`; existing tokens receive no new grant.
- Ship repeatable additive fresh/update migrations with legacy snapshot reads and bounded conversion. Preserve revision IDs, hashes, timestamps and existing API snapshot payloads. Update published assets and clear compiled views during manual upgrades; the standard updater handles both. No WebBlocks UI pin change is required. Logical cleanup does not shrink MySQL files automatically.

## 1.168.6

- Add atomic batches for existing block fields and translations at `PATCH /webadmin/api/pages/{page}/blocks`. Apply up to 500 patches with complete pre-change and final owner checkpoints instead of a full-page revision per block/language update.
- Preserve single-block validation, delegated site/field permissions, Shared Slot ownership and full rollback on failure. Advertise the batch workflow through API discovery, OpenAPI and the AI authoring contract; independent single-block HTTP requests retain their existing behavior. No database migration or historical revision deletion is required.

## 1.168.5

- Prepare dependency compatibility before the update backup. Verify the signed package, resolve required dependencies and download their archives before update-owned maintenance or any application change.
- Resolve the CMS candidate's complete dependency and conflict graph, including compatible shared host requirements, rather than only detecting Laravel requirement changes. Preserve host constraints and unrelated packages; refuse unsatisfiable pins, unsupported installers and framework major transitions before backup.
- Apply the exact prepared lock offline, reject changed host/package inputs, and preserve the complete affected dependency tree for rollback. Keep UUID, content, full revision history and maintenance after incomplete recovery.
- Use embedded Publisher Client 1.5.4 with opt-in preparation-before-backup. Existing other-product defaults are unchanged. No database migration or WebBlocks UI version change is required.
- Older installed updaters execute their own first transition. An old lock blocked by the CommonMark security floor can require a one-time operator-managed Composer upgrade; publishing this fix does not retrofit an already-running old updater. Keep the CommonMark 2.11.1 security floor.

## 1.168.4

- Restore compact status switches in page and Shared Slot block lists: green for published, off for draft. Keep native confirmation, permissions, locale and return context; canceling leaves the saved status unchanged.
- Keep keyboard focus within the switch after closing confirmation, preventing horizontal page scrolling on narrow screens.
- Republish CMS public assets and clear compiled views during manual upgrades; the standard updater handles both. No database migration or WebBlocks UI pin change is required.

## 1.168.3

- Preserve the current installation UUID in the existing system setting and retire the six identity tracking and eight recovery tables. Keep content, complete page and Shared Slot revision history, and existing private catalog credentials.
- Remove whole-dump PHP SQL scans. Use native MySQL export/import with a bounded 64 KiB format preflight while retaining archive SHA-256, manifest/path checks and the backup operation lease. Restore only trusted, authorized archives.
- Keep recover, replace-content and clone restore modes. Create a full safety backup and require file-based Laravel maintenance mode; failed or interrupted restores stay in maintenance for recovery from that archive instead of resuming identity checkpoints.
- Keep the same UUID for reporting and already linked Publisher history. Replace local delivery tracking with disposable cache and bounded sequence reconciliation; unresolved legacy history associations require Publisher operator review. Independent copies require private catalog pairing again and removal of configured Publisher test credentials before cloning.
- Run package update migrations and clear caches/compiled views during manual upgrades; the standard updater handles both. Resolve unfinished legacy identity restores and conflicting UUID sources before upgrading. No public asset publication or WebBlocks UI pin change is required.

- Require the patched league/commonmark 2.11.1 or newer to address the upstream Markdown memory-exhaustion advisory. Composer updates must allow that compatible dependency update.

## 1.168.2

- Bound image transformations by actual source dimensions and available memory. Keep the original public URL when a conversion exceeds its budget or another worker is processing the same source; retain reusable cached derivatives.
- Stream compressed image input and encoded output through temporary files. Preserve focal points, output proportions, alpha, original files and saved branding selections.
- Stream site exports in memory-sized SQL batches and import JSON through bounded temporary spools with disk-backed offsets. Preserve archive formats, page selections, native Shared Slot bindings and the existing import phase order and resume cursors.
- Check large records, file and folder lists, and saved import progress before allocation. JSON records and metadata documents have an 8 MiB ceiling and may be rejected earlier by available memory; report budget and storage failures in all six built-in panel locales without truncating content.
- Copy transferred files as streams and rebase site asset URLs across read boundaries. Keep committed import progress and recovery state when an operation fails.
- Require writable temporary storage and a shared atomic-lock cache for cross-worker image serialization. Follow the normal CMS update procedure; no new database migration, public asset publication or WebBlocks UI pin change is required.

## 1.168.1

- Automatically retain the existing Publisher PROD ID and history when upgrading a CMS with a matching saved production identity. Ordinary upgrades need no manual history export, approval or completion and do not create a duplicate production count.
- Validate continuity acknowledgements, safely retry lost replies and exclude inherited identities from independent copies. Preserve UUIDs, telemetry opt-outs, service credentials and completed operator migrations; conflicting claims stop without a second production record.
- Clarify automatic linking and exceptional manual repair in the Installation help across all six built-in locales. Install Publisher 0.5.2 before rolling out this CMS release.
- No new database migration, public asset publication or WebBlocks UI pin change is required. Manual upgrades must clear compiled views; the standard updater handles this.

## 1.168.0

- Preserve the existing installation UUID in one canonical SQL record and show it consistently in the Installation screen, CLI and explicitly authorized management API. Reporting preferences and service credentials remain separate.
- Detect local environment changes without hosting APIs. Relocation keeps the UUID; an independent copy receives a new UUID and quarantines copied service connections without revoking the source. Identical images may remain indistinguishable.
- Add recover, replace-content and clone backup restore modes with protected, resumable SQL recovery controls. Interrupted clones reuse their selected UUID; old backups retain a valid restored SQL UUID.
- Send one acknowledged canonical report from both update paths and link Publisher history only after operator approval and readback. Legacy cleanup removes only exact acknowledged sources; unmatched history is preserved.
- Install Publisher 0.5.0 before rolling out canonical CMS reporting. Run package update migrations and clear compiled views during manual upgrades; the standard updater handles both. Existing telemetry opt-outs remain effective.

## 1.167.3

- Fix temporary-workspace cleanup stopping before its first deletion when the database cache reports no changed rows for a repeated heartbeat. Verify the saved heartbeat and execution-lease ownership while preserving active-work, retention, changed-tree and protected-storage safeguards.
- Show cleanup outcomes separately from form validation, retain actual removed item and byte totals on partial failure, and identify failed categories with safe localized explanations. Explain that the refreshed table shows remaining eligible items.
- Manual upgrades must clear compiled views; the standard updater handles this. No database migration, public asset publication or WebBlocks UI version change is required. Existing cleanup policies remain unchanged.

## 1.167.2

- Make Jobs easier to scan with short task descriptions, latest results, explicit connection requirements and compact actions. Put active runs first and move manual connection probes into Automatic execution.
- Add job, status and inclusive requested-date filters to Run history, with 20 records per page and filters preserved during pagination. Keep execution sources, full timestamps, scope and safe saved outcomes in native Details dialogs.
- Remove timezone lines from Jobs and Run history without adding timezone text to date headings. Preserve application-timezone conversion, site permissions, explicit manual admission and existing retention policies.
- Republish CMS public assets and clear compiled views during manual upgrades; the standard updater handles both. No database migration or WebBlocks UI version change is required.

## 1.167.1

- Compact the Sites table: move the public-home globe link to the first column with a globe heading, show the handle on the final Domains line, and list locale codes inline separated by commas.
- Open site settings from the Name link; keep details, edit and secondary actions in Actions. Preserve public viewing in a separate tab.
- Manual upgrades must clear compiled views; the standard updater handles this. No database migration, public asset publication or WebBlocks UI version change is required.

## 1.167.0

- Bundle WebBlocks UI v2.49.0 and adopt its appearance/tone buttons and soft alerts across CMS administration, authentication and recovery. Preserve persistent results, field-error contrast, native confirmations and shared pending protection.
- Confirm plugin enable/disable and block visibility changes in native modals; show saved block status as a badge. Preserve native status redirects, locale and return context.
- Add opt-in Button Link appearances/semantic tones and Alert soft appearance/optional icon through the panel and Internal Content API, using existing typed SQL fields. Existing editorial primary/secondary buttons and alerts keep their appearance; translation-only edits and revisions preserve shared choices.
- Republish CMS public assets and clear compiled views during manual upgrades; the standard updater handles both. No database migration or automatic conversion of saved content is required.

## 1.166.2

- Keep Appearance Settings independently scrollable beside a Preview card that fills the available desktop height. Preserve Save/Cancel in the Settings header and footer, and use normal page flow with a Preview shortcut on narrow or short windows.
- Move Contrast into a native modal so it cannot hide behind Preview. Use accessible checklist and palette icon buttons for Values and changes and Contrast, with localized hover/focus tooltips; keep measurements updating after either dialog is opened and closed.
- Show Values and changes for site design as well as block styles, including preset, palette, fonts and every Header, Footer and other slot colour. Compare saved, current and edited values, and mark submitted override changes even when they match the inherited appearance.
- Republish CMS public assets and clear compiled views during manual upgrades; the standard updater handles both. No database migration, UI pin change or saved design change is required.

## 1.166.1

- Simplify Appearance with one compact Site/Preset context card and a Manage CSS, JS and fonts button beside the page heading. Change sites directly from the selector and keep installed theme names and versions distinct from built-in presets.
- Move Save/Cancel to the settings card header and footer, removing the sticky page-wide action band and the settings card's internal scrolling. Preserve every site, region and block-style field and the selected tab.
- Use accessible icon dropdowns for preview mode and viewport width. Changing a site or preset asks before discarding unsaved edits; canceling the confirmation preserves the previous selection and all draft values. Presets remain pending until Save.
- Republish CMS public assets and clear compiled views during manual upgrades; the standard updater handles both. No database migration, UI pin change or content publication is required.

## 1.166.0

- Allow Site Admin and Editor roles to change the appearance of their assigned sites through separate Appearance read/update permissions. Fix panel route authorization without expanding Editor site-settings privileges. Adopt existing custom site-settings grants once and preserve later revocations.
- Add Site design, Header, Footer and Block styles tabs. Preserve preset, palette, font and custom-slot controls, previews and saved values. Link Header/Footer to their existing Shared Slot sources and Header to logo/navigation settings without copying content or changing bindings.
- Manual upgrades must run package update migrations, republish CMS public assets and clear compiled views. The normal updater handles these steps. No WebBlocks UI pin change or content publication is required.

## 1.165.1

- Replace the administration hamburger with an arrowless panel indicator in normal and recovery layouts. Keep the same panel outline in both states; localized Show sidebar / Hide sidebar action names and tooltips follow the current desktop or mobile state through WebBlocks UI v2.48.2.
- Reconcile the shared sidebar controller after initial and pageshow transient cleanup, preserving desktop preference, correct expanded state and mobile scroll ownership.
- Republish CMS public assets and clear compiled views during manual upgrades; the standard updater handles both. No database migration or site Appearance change is required.

## 1.165.0

- Bundle WebBlocks UI v2.48.0 and enable its desktop sidebar controller in the administration and recovery layouts. The top-left navigation button fully hides or restores the sidebar, giving its space to the content and remembering the choice in this browser.
- Keep mobile drawer state independent of the desktop preference. Preserve backdrop, Escape and navigation-link closing, accessible expanded state, focus return, native navigation groups and unsaved form values. Restricted browser storage does not disable the control.
- Republish CMS public assets and clear compiled views during manual upgrades; the standard updater handles both. No database migration or site Appearance change is required.

## 1.164.0

- Add independent desktop/mobile Navbar Brand logo widths and Existing layout / Left / Centre / Right placement in Appearance and the logo block editor. Preserve existing layouts until configured, keep image proportions and constrain large logos to the available space.
- Keep per-block overrides, Shared Slot ownership, unsaved previews/recovery and revision restoration aligned through typed SQL settings. Use a larger existing logo derivative when sizing is configured.

## 1.163.2

- Make native mobile navigation drawers follow their owning slot's Appearance background and text colours, including light/dark and automatic modes, promoted navbars and Shared Slots. Keep active/hover states readable and preserve block colour overrides and custom CSS precedence.
- Align mobile root links and group headings, indent each child level by 16 px using logical spacing, and add subtle group guides. Keep group labels static, links at least 44 px tall and long labels wrapped without horizontal overflow.
- Keep the same slot ownership and colour rendering in Site design previews. Republish CMS public assets and clear compiled views during manual upgrades; the standard updater handles both. No schema migration or WebBlocks UI pin change is required.

## 1.163.1

- Use a published public page for Site design comparisons, including its layout, Shared Slots, promoted navbar, static content, media and custom CSS. Prefer the public home page; retain synthetic samples when no eligible page exists. Omit executable, interactive, plugin and provider-bound content, and keep previews private, script-free and read-only.
- Give Desktop and Phone previews real 1440×900 and 390×844 viewports scaled into the comparison cards, so responsive site styles use the intended breakpoint. Show inherited slot backgrounds after compositing transparent ancestors without saving measured values.
- Apply slot text to native navbar labels and expose optional `--wb-cms-slot-background` / `--wb-cms-slot-text` tokens for custom CSS with existing-colour fallbacks. Preserve explicit block styles and custom CSS precedence.
- Republish CMS public assets and clear compiled views during manual upgrades; the standard updater handles both. No schema migration or WebBlocks UI pin change is required.

## 1.163.0

- Add site-wide slot background and text colours under Appearance, including custom slots, separate all/light/dark values, colour pickers, HEX input and per-field inheritance/reset. Keep existing appearance unchanged until a colour is saved.
- Compare the same unsaved public-renderer slot samples and text/background contrast before saving. Preserve Shared Slot ownership, page publication, background images, explicit block colours and custom CSS precedence; nested native navbars follow the slot background unless a block override takes precedence.
- Extend the existing site Appearance API and revision protection, and carry slot colours through cloning and portable appearance schema 2. Accept schema 1 and retain the existing target-appearance options; slot-colour transfers require a destination that supports schema 2 and matching slot types.
- Add typed relational slot-colour storage with short unique/foreign key names, safe partial-DDL retry and a rollback guard for saved colours. Manual upgrades must run package update migrations, republish CMS public assets and clear compiled views; the normal updater handles these steps. No WebBlocks UI pin change is required.

## 1.162.1

- Keep native Accordion and Accordion item picker previews inert so clicking anywhere on the card, including a decorative heading or body, opens the block editor. Preserve the existing card link, keyboard activation and owning page or Shared Slot context.
- No schema migration, public asset update or UI dependency change is required. Manual upgrades must clear compiled views; the normal updater handles this automatically.

## 1.162.0

- Add native Accordion and Accordion item containers to the existing block editor and child picker, including page and Shared Slot authoring. Item bodies compose existing content, layout, form and pattern blocks, including heading, text, image, card, button, grid, slider and Contact form. Suitable enabled plugin blocks follow their declared category; site navigation, system-only controls, advanced HTML and child-only regions/items are excluded from direct body choices.
- Keep the standard three editor tabs, localized titles and image metadata, native disclosure behavior, optional single-open groups, and structured API validation. Preserve legacy FAQ rendering and complete revision restoration. No custom CSS/JavaScript or UI dependency change is introduced.
- Add a retry-safe migration for the two catalog types and typed opening behavior in live and revision settings. Manual upgrades must run the package update migrations and clear compiled views; the normal updater handles both.

## 1.161.4

- Count complete web link occurrences in local submission protection so a single HTTP/HTTPS or www address does not trigger multiple-link points. Keep bare domains, consume URL paths and queries once, and exclude email addresses from the web-link count.
- Preserve two-link and high-density weights, repeated-content pressure, comment contact-detail/link rules, HTML/BBCode signals, central score combination and notification suppression for quarantined or spam messages.
- No schema migration, public asset update or UI dependency change is required. Existing messages and skipped notifications are not reprocessed.

## 1.161.3

- Fix memory exhaustion during Search Rebuild by reading pages in small batches and releasing each page's loaded blocks and translations after indexing it. Apply the same fix to full, site-scoped and locale-scoped command rebuilds.
- Preserve search eligibility, locale fallback, Shared Slot content, indexed/skipped counts and the existing immediate panel/API/CLI behavior. Verify 240 content-heavy pages under a 128 MiB PHP memory limit.
- No schema migration, public asset update or UI dependency change is required by this fix. After upgrading, rerun Search Rebuild if an earlier attempt failed; use the rebuild command for work that exceeds the host's HTTP time limit.

## 1.161.2

- Bundle WebBlocks UI v2.47.0 and activate its native selected-filter field state throughout shared administration list filters, visitor reports, Dynamic Content, Automatic Pages and the block type picker.
- Highlight selected values that differ from their scoped defaults with the shared theme accent. Update on selection, typing, search clearing and native form reset; preserve context selectors, default sort/search modes, zero values, labels, focus, errors and disabled states. Selection does not imply that results have been applied.
- Refresh the bundled UI runtime, checksum manifest and matching icon catalog. Manual upgrades must republish CMS public assets and clear compiled views; the normal updater handles both. No schema migration is introduced.

## 1.161.1

- Open Values and changes from the Appearance preview header in a named native dialog, keeping the four comparison columns and live computed measurements available while it is open.
- Emphasize only changed Edited appearance values with bold accent text and no background fill; leave unchanged edited cells empty. Closing the dialog preserves unsaved settings and keyboard focus returns to its trigger.
- Preserve Save, Cancel, reset, inheritance and public stylesheet generation. Manual upgrades must republish CMS public assets and clear compiled views; the normal updater handles both. No schema or UI dependency change is required.

## 1.161.0

- Add an optional per-site WebBlocks Antispam connection for native contact forms, with encrypted site keys, durable assessment identity, service scores and model metadata. Keep local protection and withhold notifications while the service decision is unavailable.
- Share authorized spam/normal moderation only after a separate installation opt-in, as ordered, idempotent feedback. Preserve pending revisions and human decisions across retries; expose status and manual retry in Contact messages without requiring a queue or scheduler.
- Add installation-wide local/central protection and independent learning-feedback preferences under System → Settings → Spam protection. Default to local protection with sharing off; manage site connection keys from the same tab, with six-language panel copy and additive relational migrations with safe partial-DDL retry.

## 1.160.4

- Bundle WebBlocks UI v2.46.1 so native rating vote buttons use the same SVG star as rating summaries. Preserve existing button HTML and fallback text, submitted values/hidden fields, localized accessible labels, pressed state, keyboard focus and shared processing feedback.
- Preview the enabled hovered value even below the saved selection and restore selection on pointer leave. Average ratings retain continuous partial fill; stored votes and server submission rules are unchanged.
- Refresh versioned public assets, their checksum manifest and the matching icon catalog. Manual upgrades must republish CMS public assets and clear compiled views; the normal updater handles both. No schema migration is introduced.

## 1.160.3

- Bundle WebBlocks UI v2.46.0 and its new `star-filled` icon. Read-only rating summaries use fixed SVG stars with continuous partial fill, retaining the existing HTML, percentage API, accessible numeric labels and size/color settings. Native rating inputs and stored votes remain unchanged.
- Refresh the bundled runtime checksum manifest and matching icon catalog. Republish CMS public assets and clear compiled views during manual upgrades; the standard CMS updater handles this automatically. No schema migration is added by the UI update.

## 1.160.2

- Combine adjacent compatible block style declarations into one selector rule, preserving cascade, media contexts and explicit placed-block settings. Retain conservative property guards for plugin and host renderer overrides.
- Show inherited effective colours, fonts and numeric values in Appearance controls without saving them as overrides. Start number steppers from the displayed value and keep reset, validation and private preview isolation.
- Keep desktop settings in an independently scrolling panel beside the comparison; provide a Preview shortcut in the single-column layout. Move Values and changes below the workspace, remove Status, leave unchanged Edited appearance cells blank and emphasize actual computed differences.

## 1.160.1
- Serve saved site palette and block type defaults from one content-addressed `appearance.css` file per site, with immutable caching, ETag support and atomic cache repair. Keep relational settings authoritative and custom site CSS later in the cascade.
- Simplify block style selectors with a combined type/part hook while retaining variant, mode, state, viewport and explicit block-setting protections.
- Keep unsaved Appearance and theme preview CSS inside their private documents as temporary stylesheet resources; never publish candidate values into shared CSS files.

## 1.160.0

- Add Structure and design → Appearance with explicit site identity, a selector for multiple accessible sites, and the shared illustrated block-type picker. Move public preset, palette and font selection out of Edit Site; keep CSS, JS and font files in Assets.
- Edit site-wide defaults for all 58 published core block types through typed relational controls. Compare the same real renderer sample before and after editing, inspect saved/computed values and contrast rows, and use field/type reset with Save and Cancel. Support separate colour modes, interaction colour states, heading levels and primary/secondary button variants.
- Preserve placed block settings, Shared Slot ownership, page publication and existing custom CSS. Static previews suppress scripts and visitor actions; stale saves reject changed dependencies, unsupported saved values remain retained, and optional plugin style declarations do not change existing plugin interfaces.
- Support optional theme manifest format 2 with validated literal block-style defaults while accepting format 1. Export portable appearance settings in site package format 2, accept legacy format-1 imports, and copy appearance to new-site clones by default. Existing clone targets retain their appearance unless explicitly selected; custom CSS/font files remain separate. Older CMS versions cannot import new format-2 exports.
- Add retryable relational style catalog, profile/default, site value, revision and event tables with explicit short keys. Recover missing unique/primary/foreign keys after partial DDL without removing saved values; reject schema rollback when it would erase saved appearance data or custom definitions.
- Translate the workspace in all six bundled languages and update the Russian language-pack source. Run package migrations, republish package assets and clear compiled views for manual upgrades. WebBlocks UI remains pinned to 2.45.1.

## 1.159.4

- Keep Image purpose → Logo and Gallery Viewer settings after saving Image blocks in page and Shared Slot editors. Reopening the form retains the saved purpose; editing translated caption or alt text preserves the common purpose and viewer group.
- Preserve primary and mobile media, independent caption and alt text, links and publication state. Failed preparation of a newly selected logo rolls back the block save. Saved Logo settings also remain present in editor previews.
- No schema migration or UI dependency change is required. Previously lost purpose or viewer selections must be selected and saved again; no automatic content backfill is performed. Unsaved Image purpose changes remain outside preview and draft recovery.

## 1.159.3

- Combine Cleanup actions into one table showing eligible items, reclaimable space and totals for all six categories. Replace the individual cleanup buttons with one confirmed Clean up now action and remove the time-zone line from this date-free summary.
- Run every category through its existing retention protections and execution locks, retain individual job history, and remeasure the table once after the combined operation. Partial failures preserve completed deletions and display the actual remaining candidates; unavailable measurements never appear as zero or reuse invalidated counts.
- Preserve existing automatic-cleanup preferences, category-specific API and CLI operations, protected backups and original media. No database migration or UI dependency change is required.

## 1.159.2

- Refresh maintenance measurements after cleanup for system backups, asset revisions, generated media variants, temporary workspaces, page revisions and Shared Slot revisions. Preserve the completed cleanup result if reporting fails; withhold invalidated action previews instead of presenting deleted items as current candidates.
- Release report-request leases owned by an interrupted PHP request during shutdown. Preserve other owners' locks and the existing expiry/retry boundary for hard termination; a blocked refresh no longer claims that another process is known to be running.
- Keep cleanup execution summaries current, use localized operation timestamps, and link blocked report requests to saved job history. Existing retention, authorization, confirmation, manual-operation and scheduling preferences remain unchanged. No schema migration or UI dependency change is required.
- Include grammatical picker count labels for zero, one and multiple results across the bundled languages and Russian language-pack source.

## 1.159.1

- Search block types as you type in page and Shared Slot dialogs without reloading the page or requesting search results from the server. Match the complete eligible catalog by canonical/localized names and descriptions, category or slug.
- Show one live count badge beside Block types: matching/total while searching and the eligible total otherwise. Remove Filter, Reset and the separate Search results summary card; use the search input's native clear control.
- Restore the preceding category when search is cleared. Preserve parent/content-locale context, search/category state in editor links, localized accessible result counts and an inline empty state. Direct search URLs retain server-rendered results and query/category state.
- Republish package assets and clear compiled views during manual upgrades. No schema migration, UI pin change or live installation update is required.

## 1.159.0

- Standardize administration date headings as Created on, Updated on, Installed on and their actual event names, with consistent German, Turkish, French, Spanish, Italian and Russian source translations. Keep technical field names and installation-date semantics intact.
- Show a sortable creation date on Sites and Users, and selectable Created on columns on Pages and Media. Preserve saved views, filters, permissions and default sorting. Keep Add/New, import and upload actions beside their list/card heading; show collection counts once and label matching/total counts explicitly when they differ.
- Share panel-time-zone date rendering with native time/datetime and LTR isolation. Normal lists show minutes; operation, revision and security histories show seconds. Display the time zone once per date-bearing table and use translated absence states without inventing timestamps.
- Separate Started on and Finished on in update history, and replace ambiguous history and revision headings with the event they record. Align token, job, theme, backup and transfer timestamps with the shared presentation.
- Record the approved list, date and heading standards in the administration UI rules. No schema migration, UI pin change or live installation update is required.

## 1.158.0

- Present private catalog access in one Connection card with status, state-dependent Connect/Reconnect actions, native WebBlocks UI accordions for pairing guidance and installation details, and the existing confirmed disconnect operation. Place Private catalog connection beside Browse plugins in the Plugins page header.
- Show Installed on in installed plugin and language-pack lists. Record successful first installations in nullable SQL timestamps, preserve dates during updates, and show Unknown for historical or externally registered installations without a reliable date. Uninstall/reinstall starts a new installation date.
- Bundle WebBlocks UI 2.45.1 for clearer open dropdown triggers, menu hover, selection and keyboard focus in light and dark modes. Translate the changed interface across all six bundled languages and refresh the Russian language-pack source.
- Run package migrations and republish package assets on manual upgrades. Column additions safely retry after partial DDL failure without backfilling dates, installing languages or changing plugin activation.

## 1.157.1

- Replace abstract picker diagrams with 65 miniature webpage scenes. Highlight each target component in teal within populated grayscale page context, with fixed English example content. Bundle compact, lazy-loaded WebP sheets and preserve localized accessible card labels.
- Translate all core picker descriptions into German, Turkish, French, Spanish and Italian, complete the English source catalog and update the Russian pack source. Search includes panel-language descriptions; custom, plugin and edited core descriptions retain their authored text.
- Keep eligibility, ordering, parent/content-locale context and existing editor links unchanged. Republish package assets during manual upgrades; no schema migration, UI pin change or content publication is required.

## 1.157.0

- Choose block types from illustrated cards in the existing page and Shared Slot dialogs. Each card shows the localized name, category and description and opens the same editor in one click.
- Bundle individual, text-free SVG diagrams for all 65 core types, including child and legacy types, and category illustrations for custom or plugin blocks. Previews inherit the panel theme and accent and ship as package assets without Media Library records or external requests.
- Preserve search results, eligible child types, content locale and parent context. Card links retain their category when opening the editor; narrow screens stack cards without hiding descriptions.
- No schema migration, UI runtime change or content publication is required. Manual Composer upgrades must republish package assets through the normal upgrade procedure.

## 1.156.7

- Show core block type names in the selected panel language throughout block lists, pickers, editing dialogs, parent choices and slot previews, independently of the page content language.
- Include translated type names in block and catalog searches. Add complete type-name catalogs for English, German, Turkish, Spanish, French and Italian, and update the Russian language pack source.
- Fix general block searches that still queried retired metadata columns; search existing relational metadata while retaining translation locale filters.
- Preserve custom and plugin block names, stored catalog values, technical slugs, API responses and public rendering. No database migration or content publication is required.

## 1.156.6

- Use the shared outlined selection-card standard for page layouts, Card Media settings and gallery choices: neutral surfaces, an accent border and the selected check indicator.
- Bundle WebBlocks UI 2.45.0 and remove duplicated CMS selection styling. Keep layout diagrams, native keyboard/focus/disabled behavior, option values, validation recovery and form saving unchanged.
- Document the common selection standard and refresh the reviewed runtime inventory. No database migration or content publication is required.

## 1.156.5

- Reopen a failed test-email dialog through the shared modal runtime so Close, Cancel, Escape and backdrop dismissal work after a delivery error. Preserve the recipient address and inline failure message.

## 1.156.4

- Update the bundled WebBlocks UI runtime to 2.44.1 so success, info, warning and error alerts remain readable in automatic system-dark mode, including the public contact form confirmation title.
- Keep all four semantic callout titles readable in explicit and automatic dark modes. Preserve light-mode colors, existing markup, form submission behavior and package-local asset delivery.

## 1.156.3

- Reduce the admin notification count badge to 16 pixels and position it above the bell's outer corner so the bell and dropdown chevron remain visible. Preserve readable counts, including `99+`, in left-to-right and right-to-left layouts.

## 1.156.2

- Anchor the admin notification count badge to the bell icon so it stays above the bell instead of the dropdown chevron.

## 1.156.1

- Add the missing upgrade migration for Image purpose in both live media settings and revision snapshot tables. Existing installations can save the Logo role without an unknown-column error.
- Reconcile each nullable scalar column independently so retries complete a partially applied migration without replacing data. Preserve existing settings, revision snapshots and ownership foreign keys; rollback retains authored values.
- Add fresh-install, existing-schema and interrupted-DDL regression coverage, including an isolated MySQL-compatible database run. Image generation and selection behavior remain unchanged.

## 1.156.0

- Prepare purpose-specific logo and favicon copies from public PNG, JPEG and WebP media while retaining the original file and media identity. Favicon outputs use transparent square padding at 16, 32, 48 and 180 pixels without cropping or enlarging source pixels.
- Add an optional Image purpose selector for compact footer and foreground logos, using a 1024×320 contain box with WebP when available. Existing content images, small Navbar/Sidebar logos, mobile precedence and original Gallery Viewer links retain their behavior.
- Show purpose guidance, prepared light/dark previews, dimensions, bytes and small-source warnings in Media pickers. Inline uploads add and select media without reloading or losing unrelated form edits; upload, preparation and parent save have distinct feedback.
- Prepare newly assigned branding media through shared panel/API write paths. Failed preparation preserves saved bindings; expose an authorized, throttled preparation endpoint without granting editorial write permissions. Existing legacy public selections retain safe fallbacks.
- Include new system variants in older published configuration maps, preserve existing overrides, and update bundled/Russian language sources and the runtime inventory. No database migration or UI dependency change is required.

## 1.155.0

- Consolidate scheduler connection and verification into Maintenance → Jobs and automation → Automatic execution. Preserve the authorized legacy Scheduler URL as a redirect and remove the unrelated cleanup-policy banner from Updates.
- Share job-aware CLI/HTTP execution status across Jobs, System health and Cleanup. Distinguish manual operation, missing or delayed evidence, failed jobs and blocked policies; an HTTP connection cannot verify CLI-only maintenance.
- Save maintenance automation preferences consistently through panel and API operations. Preserve historical conflicting settings conservatively until an explicit preference change; updates never silently enable cleanup. API cleanup reads retain saved policy and add effective automation values.
- Record manual maintenance operations in job history with truthful skipped, busy, empty and failed outcomes. Keep existing CLI commands and exit codes, domain protections and CLI-only generic-runner restrictions.
- Separate lightweight health-check refresh from explicit storage and maintenance report refresh. Keep the existing unscoped refresh POST compatible, show report age without implying failure, and derive next cleanup times from the registered schedules.
- Align native controls, command copying, responsive layouts and explanatory copy across all six bundled panel languages. Preserve the UI pin, existing cron times, authorization and database schema.

## 1.154.2

- Add opt-in shared deployment-group permissions for future public local-disk media writes, using missing defaults of `0660` for files and `02770` for directories. Preserve explicit host permission overrides, private visibility, remote disks and account ownership.
- Add `webblocks:media:check --shared-group --json` to verify synthetic media writes, group permission modes and probe cleanup without exposing storage paths or credentials. Verify each runtime identity separately; existing ownership and ACL repair remain hosting operations.
- Document upgrade configuration, setgid parent and process umask prerequisites. Existing installations retain their current storage policy unless explicitly opted in; no database migration is required.

## 1.154.1

- Align 31 admin templates across automatic pages, content connections, applications, comments, layouts, pages, shared slots, transfers, sites, backups and plugins around the same localized browser title, heading and current breadcrumb.
- Identify record screens by action/type and exact record name or ID. Keep full archive filenames and page IDs in metadata, and retain editor return URLs through consistent breadcrumb parents.
- Omit redundant site names from single-site workspace titles; distinguish selected sites and All sites on multi-site installations. Preserve named targets for site cloning/deletion and site parents for application files/theme previews.
- Add reviewed title translations for all six bundled languages and the Russian language-pack source. Keep permissions, public titles, content and update access unchanged.

## 1.154.0

- Add accessible review/download icons and confirmed bulk deletion to CSS/JS history, retaining site scope, write permissions and current file/font protection.
- Add System settings → CSS/JS history with a per-file saved-version limit of 5 by default (1–1000). Prune excess snapshots after save or restore without requiring cron; preserve legacy history and order rapid snapshots precisely.
- Use matching browser, heading and breadcrumb titles for asset history/version screens, omitting redundant site context on single-site installations.
- Separate active jobs from complete run history, omit empty active-run cards and hide system scheduling metadata from site operators. System updates remain restricted to Super admin.

## 1.153.6

- Restore the patched Laravel requirement (`^12.77 || ^13.46`) after the corrected 1.153.5 preparation bridge and require that updater before the security step.
- Preserve unchanged dependency metadata when Composer refreshes repository addresses, while retaining exact final installed-state checks, host constraints, isolated planning and full recovery protections.

## 1.153.5

- Preserve the complete locked metadata of dependencies whose version, source reference and distribution reference are unchanged. Composer may refresh repository URLs without reinstalling unchanged code; retain the installed record and keep strict final source/metadata verification.
- Prepare older installations for the corrected security update through the normal signed chain, including hosts whose dependency repositories were renamed. This preparation release retains the preceding framework range; the following security release restores the patched requirement.
- Keep unrelated root packages, host constraints, signed CMS artifact checks and full recovery protections unchanged. Add regression coverage for metadata refreshes and changed package identities.

## 1.153.4

- Restore the patched Laravel requirement (`^12.77 || ^13.46`) after the 1.153.3 preparation bridge. Require the preparation updater so older installations can reach the security baseline through the normal signed panel chain.
- Keep host constraints and unrelated root dependencies unchanged while resolving the required framework upgrade. Preserve isolated preflight, dependency downloads, permission checks and full dependency/database recovery from the preparation release.

## 1.153.3

- Prepare existing installations for the next framework security release through the normal signed update chain; retain the preceding framework compatibility range only for this preparation step.
- Plan required Laravel updates in an isolated Composer workspace while preserving host version constraints, platform settings and unrelated root packages. Download dependencies before apply and retain the complete vendor tree until the new runtime is verified.
- Reject unwritable affected files before changing the application, show localized hosting-permission guidance, and restore dependencies, CMS files, caches, assets and the database checkpoint after a failed apply.
- Require this preparation updater for subsequent CMS releases so older clients are not offered an update they cannot resolve.

## 1.153.2

- Require patched Laravel 12.77+ or 13.46+ hosts and update the local dependency graph, preserving Laravel 12/13 support.
- Make locked dependency audits mandatory before local push, artifact preparation and publication; fail closed when advisory checks are unavailable.
- Align installation requirements and the dependency-floor validation matrix with the patched framework baseline. Host framework upgrades remain separate from package updates.

## 1.153.1

- Move font upload into a native modal opened from the Fonts card header, preserving validation context, and add accessible, confirmed delete actions to the font list.
- Permit checksum-verified deletion of unused site fonts through the panel and Internal Content API. Protect references in current CSS/JS and retained revisions, refuse damaged history, and serialize site file mutations with a shared filesystem lock.
- Place full-size History and Download buttons with semantic icons after the CSS/JS file metadata, preserving read-only access and responsive card layout.

## 1.153.0

- Add site-owned immutable WOFF2 upload through Assets and the Internal Content API, with bounded validation, portable CSS references and export/backup preservation.
- Add CSS/JS revision review, downloads and confirmed checksum-protected restoration. Preserve the current file before restoring, including empty contents, and retain existing site permissions and revision retention.
- Show separate CSS, JS and Fonts tabs and the saved character count without raising the editor size limit.
- Allow standard site roles to create and download portable backups for their own sites, including media and site files, through separately revocable site-backup permissions. Preserve system-only installation backup/import authority and adopt grants once without restoring later revocations.
- Give site export archives unique names even when two packages are created in the same second.

## 1.152.2

- Show small, persistent icon-and-text results beside token, environment-example, URL and password controls using the bundled WebBlocks UI v2.44.0 action-feedback runtime. Preserve control labels, icons and dimensions, localized messages, copy completion and password confirmation.
- Share verification-code delivery pending/results with the same renderer. Report success only after a successful sent receipt, retain server resend cooldowns and preserve contextual validation, detailed jobs, update results and preview diagnostics.
- Correct short copy messages in Turkish, German, French and Spanish; remove an unused duplicate Clipboard handler and obsolete empty-alert styling. Keep all UI assets and the icon catalog pinned to the same verified release.

## 1.152.1

- Deliver native management and restore-to-draft API support with consistent content-preservation checks across supported PHP and Laravel versions. The runtime behavior prepared in 1.152.0 is unchanged.
- Compare editorial translation values separately from native bookkeeping timestamps, while retaining exact block and slot assertions. Exercise workflow transitions across controlled clock advances so verification does not depend on execution speed.

## 1.152.0

- Expose native management APIs for redacted mail configuration/readiness/test, general/MCP/request-security settings, structural definitions, dynamic authoring, automatic pages, site lifecycle/transfers, supported jobs/search/icons/plugin appearance and managed backup upload/download/recovery. Reuse panel validation, policies and services with explicit installation-wide capabilities, confirmations and safe JSON responses.
- Add confirmed restore-to-draft for published, archived and in-review pages through the native workflow authorizer, preserving content and block states. Reuse content.publish with exact delegated unpublish/return-to-draft policy, site boundaries, atomic revisions and a no-op retry for existing drafts.
- Document existing sites/domains/layouts/block-types reads, domain writes and all native brand palette/font fields in discovery. Keep user/role/API key CRUD and authentication management panel-owned.
- Narrow Trusted HTML restrictions to AI content creation and rewriting. Authorized native lifecycle operations preserve existing HTML; direct HTML authoring payloads remain rejected. Full recovery verifies the approved checksum under the native backup lease and retains safety backups/history. API promotion plans are consumed once before side effects.
- Maintain capability descriptions in all six bundled languages and the complete Russian language pack, with native HTTP, lifecycle, stale-state, secret-redaction and archive regression coverage.

## 1.151.10

- Preserve the delegated uploader on personal API uploads and remote media fetches, so newly uploaded media is immediately readable by its owner. System tokens never inherit an ambient session identity.
- Share Shared Slot block creation and publication with the atomic block owner/assignment/revision lifecycle. Capture failure rolls back content and owner metadata; an empty publication remains a no-op.
- Share existing-page slot synchronization and source writes, including Shared Slot binding, with owner attribution and revisions. Keep initial content-plan writes within their complete aggregate snapshot.
- Route page settings, translations and CSS/JS assets through common transactional actions. Preserve full forms, API PATCH omission, MCP staging/version checks and current permission boundaries while using the same actor for the owner and revision.
- Validate page asset paths, order and flags with shared rules; reject malformed values instead of silently coercing them. Add 54 permanent session, bearer and OAuth comparison cases, including rollback and deliberate channel differences.

## 1.151.9

- Route panel and API plugin catalog installation/update through one selection and runtime-refresh action, retaining native compatibility, checksum, database setup and activation safeguards. Updates refresh static package assets and compiled views without loading new providers over an already-loaded version.
- Share transactional site and global locale writes. Preserve the enabled default, site assignments and system language setting, and roll back partial site/pivot changes on failure.
- Keep full-form and partial API semantics, explicit interactive/automated locale selection, guarded translation removal, disabled-locale handling and personal-token limits. Reuse canonical locale option mapping while preserving custom form intent.
- Add 33 permanent HTTP comparison cases for catalog outcomes, refresh modes, default promotion, transaction rollback, site fields and intentional channel differences.

## 1.151.8

- Use one atomic block mutation lifecycle for panel, API and MCP structural writes and content edits. Update the owning page or Shared Slot time, personal actor and revision together; roll back the mutation if revision capture fails.
- Share Shared Slot metadata creation/update, source synchronization and revision recording. Apply the same active-layout admission while retaining an existing inactive layout reference; preserve PATCH omission, explicit clearing and panel-only site transfers.
- Unify editorial link validation across panel forms, content settings and both API URL aliases. Accept mailto and tel links consistently and persist the canonical destination; reject unsafe or malformed new destinations.
- Add permanent session, bearer and OAuth comparisons for owner metadata, revision rollback, layout admission, system-token attribution and equivalent link writes.

## 1.151.7

- Route panel and API theme/language catalog writes through one shared selection and installation action, retaining native manifest, checksum, compatibility and SQL safeguards.
- Preserve current-candidate checks for installed-package updates, checksum-pinned theme API selection, source-compatible language selection, native catalog reinstallation and explicit API install/update conflicts.
- Keep site theme activation and language choices separate from installation. Add permanent HTTP comparisons for matching results, unchanged selections and stored content, corrupt downloads and intentional selection differences.

## 1.151.6

- Apply the same safe URL and complete subtree depth checks to panel and API navigation writes. Reject executable and protocol-relative destinations and moves beyond three levels, while preserving unchanged legacy parentage and localized labels. Keep unsafe historical URLs stored but suppress their public destinations.
- Save panel, API and MCP block edits through one atomic content-update action. Record the owning page or Shared Slot revision and modification time together with the content; roll back the edit if revision capture fails.
- Preserve full-form editing, partial API updates and MCP draft, scope and conflict protections. Add permanent HTTP comparisons across session, bearer-token and OAuth channels, including preservation and failure rollback checks.

## 1.151.5

- Label visitor traffic as not identified as bot or recognized bots, with localized explanations that neither group verifies people or crawler identity. Preserve existing metric keys, filters, counts and bot matching rules.
- Validate referrer URL and host syntax before recording source hosts. Group invalid historical metadata separately without changing stored records or view totals; new invalid metadata retains only its classification. Preserve supported IDN hosts, consent and retention rules.
- Localize traffic and device summaries consistently across the six native languages and refresh the related Russian language pack messages. Keep referrer output escaped independently of classification.

## 1.151.4

- Order admin navbar actions as System updates, Notifications, View site, Color mode, Quick settings, Language and User, preserving available controls and the same secondary-action order in More.
- Keep single-request feedback in the invoked button with meaningful localized action text, without adding a generic progress bar below a modal. Preserve repeat protection, submitted values, validation and persistent results.
- Show compact saving feedback beside block status switches and in reorder headers. Retain the detailed update, manual-job, SEO and site-import progress screens with their counts, elapsed time and recovery behavior.
- Bundle WebBlocks UI v2.43.1 and extend the six native language catalogs and Russian pack with reviewed pending-action wording.

## 1.151.3

- Hide the shared admin breadcrumb at 720 CSS px and below across all administration pages, keeping navbar actions beside the navigation toggle. Preserve the breadcrumb on wider screens and public pages.
- Place the navigation toggle tooltip below its button so it stays clear of the control at the top of the viewport.

## 1.151.2

- Keep password visibility tooltips current and make CMS feedback readable in light, dark and automatic mode.
- Improve field validation, revision and preview warning contrast. Present password generation, token copying, verification delivery and navigation saves as persistent in-page alerts.
- Show media URL copy results beside the URL inside the file-details dialog, using the shared clipboard behavior without timed message removal.

## 1.151.1

- Return the current check's validated Publisher plugin-inventory acknowledgement through the existing system-update check API, with its sequence and acceptance timestamp.
- Keep skipped reports, unavailable responses and malformed acknowledgements distinct from acceptance, without exposing installation identities or plugin inventories. Preserve update checks, telemetry preferences and existing API authorization.

## 1.151.0

- Report a complete, bounded installed-plugin inventory after production CMS update checks, using the existing product-scoped installation identity and telemetry opt-outs. Keep multisite installations, downloads and enabled plugin counts distinct.
- Preserve update delivery when inventory cannot be read or reported. Serialize SQL snapshot sequences, recover from restored counters on a later fresh check, and distinguish disabled plugins from removed packages without sending partial inventories.
- Show the owning page in the slot editor's shared breadcrumb and keep the slot heading concise across all six bundled languages.

## 1.150.0

- Add a built-in private Extensions catalog connection with a persistent installation ID, single-use pairing, encrypted SQL credentials, manual checks and disconnect.
- Merge entitled private plugins into native catalog browsing, installation and updates while keeping public operations available during private-source failures.
- Expose connection operations through the existing installation-wide system-token API; preserve disabled first installs, update activation state and rollback behavior.
- Add connection UI translations for all six native languages and refresh the full Russian language pack source.

## 1.149.5

- Record separate elapsed times for archive contents and SQL validation and for the complete ZIP SHA-256 calculation in backup logs. Retain the final validation total and timings from failed stages, without repeating an inspection that already ran.
- Preserve archive change detection, validation provenance, backup completion checks and existing restore compatibility.

## 1.149.4

- Enable the configured captions for the current page language by default in hosted Video blocks, using native player controls and browser track selection. Viewers can turn captions off; videos still wait for playback to be started.
- Preserve existing caption files and block settings. Pages without a matching caption language, provider embeds and external video links retain their existing behavior.

## 1.149.3

- Keep update and uninstall icons visible in installed theme and language pack lists, with keyboard-accessible explanations when an action is unavailable. Use the existing Plugins icons and shared confirmation flow.
- Add confirmed removal of unused native language packs. Recheck the installed version and checksum; preserve panel and user language preferences, enabled content languages, page content and other packages.
- Keep retained theme versions protected and direct older rows to the latest installed version for updates.

## 1.149.2

- Give repeated Header blocks distinct, stable link targets across nested and separate content loops, preserving saved template and editorial anchors.
- Keep table-of-contents links aligned with the actual headings in the current collection result window, including filtering and pagination.
- Show collection pagination labels, page counts and accessible names in the rendered page language across public pages, page previews, Dynamic Content previews and Automatic Pages, preserving the administrator's interface language and existing navigation behavior.

## 1.149.0

- Check for compatible theme and language pack updates directly from their installed lists, with the latest version, a shared update icon and the last successful check time.
- Use the same confirmation dialog as Plugins, including release notes and a fresh version, checksum and compatibility check before installation. Keep failed-check warnings visible and preserve the last successful results.
- Install updated themes alongside retained versions without changing active site selections. Update source-compatible language packs while preserving the selected panel language.

## 1.148.11

- Display validated theme cover images from the Extensions catalog in native theme cards, preserving fallback icons and installation behavior.

## 1.148.10

- End update maintenance safely after a failed pre-update backup when a fresh process verifies the unchanged installation checkpoint. Keep the failed step and its logs instead of leaving a stopped update indefinitely in maintenance.
- Allow administrators to resolve previously interrupted chains whose current step demonstrably failed during backup. Recheck worker identity, ordinary locks, the backup lease, journal, Composer metadata and installed files; preserve earlier successful steps, original timings and review audits without replaying an update.
- Increase the default direct MySQL dump timeout from 120 to 600 seconds. Preserve explicit `CMS_BACKUP_DUMP_TIMEOUT_SECONDS` settings and retain recovery requirements for uncertain workers, later update phases or inconsistent checkpoints.

## 1.148.9

- Open Personal views from a compact button in the Pages and Media list headers instead of a permanent card above the filters. Keep saved views, column choices and view management in a native modal, with saved feedback and validation recovery.
- Move each page’s public-view or preview icon before its numeric ID, preserving optional visibility, localized labels and new-tab behavior. Keep the remaining record actions together in Actions.

## 1.148.8

- Move System pages into a dedicated site-scoped screen under Structure and design, keeping existing page permissions and the normal page editor.
- Show ID and Title as separate sortable columns in the Pages list, preserving personal views and list context.
- Open Edit page from page titles; keep Page details available through its row action.

## 1.148.7

- Reject invalid ordering values across native site import packages before creating site content or copying transferred files, including when a bad record appears at the end of a package.
- Validate page-slot, page-asset, block and site-variable sort orders and block-media and navigation positions against their unsigned integer bounds. Identify the package entry, field, array index and source record in localized errors, including legacy media aliases and page JSON imports.
- Preserve supported missing-field defaults and committed import progress. Recheck the whole package before resuming so invalid packages cannot add content or alter existing imported records and files.

## 1.148.6

- Match Full CMS language packs by their English source fingerprint so the same package remains compatible across CMS releases with unchanged source texts. Legacy packages retain exact-version validation.
- Keep languages that need updated translations visible in the catalog, with disabled installation actions and matching server-side checks. Preserve native names, language-code badges and cover illustrations.
- Preserve original package source-version metadata, per-message fallback and installed translations; prevent older catalog releases from replacing newer releases across CMS version changes.
- Support older catalog servers with an exact-version request fallback when the new query is rejected, while retaining archive, coverage, placeholder and download integrity checks.

## 1.148.5

- Show installed Embedded Application ZIP versions, their current entry and paginated file paths and sizes in the site-scoped file manager.
- Keep package members read-only, let administrators inspect retained versions and recognize existing installations without reinstalling them.
- Distinguish individually uploaded files from ZIP package contents, with translated labels and accurate empty states in all six administration languages.

## 1.148.4

- Show each language pack’s published cover illustration in its catalog card, preserving the language icon when artwork is unavailable.
- Validate optional cover URLs and accessible descriptions without blocking compatible language packs or changing installation behavior.
- Preserve linked plugin covers and support language covers without a separate detail-page link.

## 1.148.3

- Wrap long translated sidebar group names within their available space in both RTL and LTR panels, keeping their icons and disclosure chevrons visible.
- Keep trusted HTML, CSS and JavaScript editing fields and related technical paths in LTR order without changing their values or save behavior.
- Translate the three built-in user-role choices with existing CMS role labels while preserving submitted role keys, selected values and user-defined custom role names. Existing language catalogs remain unchanged.

## 1.148.2

- Support right-to-left interface and content locales across CMS administration, authentication, public pages, previews and system screens, keeping panel and content language directions independent.
- Align sidebars, menus, forms, tables, dialogs, drawers and pagination for RTL; preserve readable email addresses, URLs, code, identifiers and timestamps alongside translated text.
- Make navigation-tree indentation and table-column movement follow the visible writing direction while preserving explicit left/right layout positions and physical media controls.
- Bundle WebBlocks UI v2.42.3 for correct RTL tab keyboard navigation, reserve the mobile navbar's actual height and announce the selected interface language accurately.
- Keep existing language catalogs and locale selections unchanged. Full language packs remain separate installations.

## 1.148.1

- Align admin navbar actions with the shared order: site, system updates, notifications, Quick settings, color mode, language and account, omitting unavailable controls.
- Keep notification, Quick settings, language and account menu chevrons visible. On narrow screens retain notifications and account access, move secondary controls into a labeled More actions menu and preserve pending-update visibility and existing form state.
- Keep the current breadcrumb visible on narrow screens and render public Header Actions in Search, color mode and language order without changing locale destinations or search behavior.

## 1.148.0

- Keep sitemap URLs and public language alternatives consistent with shared page indexability and known effective redirects, without changing public routes, canonical addresses or publication state.
- Recognize Laravel redirect routes and the active Redirect Manager 0.1.32 web middleware, preserving domain/site/global priority, self-target fallthrough and CMS catch-all precedence. Discovery reads do not dispatch requests or record redirect hits.
- Apply redirect decisions after the native sitemap cache and remove excluded language alternatives together. Hosts can supply additional read-only redirect knowledge through the public discovery provider contract.
- Refresh native sitemap entries when enabled-language values change, including same-second pivot updates. Preserve Automatic Pages activation, retained drafts, restoration and source failure behavior.

## 1.147.4

- Show the system-update indicator before notifications and Quick settings in the admin navbar, preserving update visibility, permissions and keyboard order.

## 1.147.3

- Simplify installed plugin details with a compact status summary and native accordions for technical details, menu appearance and disable/uninstall actions.
- Keep database and required dependency problems visible, treat unavailable optional integrations as informational, and reopen the icon form after saved feedback or validation errors.
- Review saved catalog updates and release notes from plugin details through the installed list's shared update confirmation.
- Place update and version-restore actions before the details icon in the installed plugins list, with translated interface copy and preserved lifecycle safeguards.

## 1.147.2

- Bundle WebBlocks UI v2.42.1 to keep visible stack items evenly spaced without hidden-input offsets or duplicate gap spacing.
- Preserve the System updates notice's existing spacing with both margin-based and gap-based stack layouts.
- Load block editor and media picker translations only with their owning scripts, removing editor translation attributes from the Dashboard body.
- Preserve translated labels across all six panel languages, dynamically opened editors and media selection.

## 1.147.1

- Restore Block type as the first column in page-slot and Shared Slot block lists.
- Keep the slot heading, breadcrumb and browser title identifiable when the default page translation is missing, using an available translated name or the page ID.

## 1.147.0

- Show localized processing feedback and prevent repeated actions across CMS administration, authentication and public forms with bundled WebBlocks UI v2.42.0.
- Preserve file selections, submitted action values and control states through asynchronous failures and browser Back navigation.
- Keep explicit update-check results beside the update controls without passive polling consuming them.
- Retain detailed update, import and maintenance progress, elapsed time, safe pause handling and recovery.
- Keep ordering outcomes visible instead of automatically hiding them or reloading away failures.

## 1.146.2

- Preserve the selected parent card when opening Card media creation from page and Shared Slot editors.
- Load image choices in Card media creation, editing and fragment modals.
- Accept string-encoded form IDs when validating the owning card during image saves.

## 1.146.1

- Restore the Icons administration page and its category/context filters after the relational storage migration.

## 1.146.0

- Pin and vendor WebBlocks UI v2.41.0 for the managed Card media frame and layout API.
- Add opt-in Card media blocks with visual placement choices, independent fit/aspect/background/size controls, focal points and live previews.
- Preserve media identity and existing card content across placement changes, hiding, clearing and removal; retain the ordinary card and image renderer by default.
- Reuse native image translations, responsive/mobile sources and the shared gallery viewer, with transactional placement, typed relational settings and revision/API support.

## 1.145.2

- Use an explicit localized page SEO title verbatim, without adding or rearranging site branding.
- When SEO title is blank, compose `Page title | Site label`, avoid duplicate brand phrases and retain whichever identity is available.
- Keep public rendering, editor/API previews and SEO reports consistent; preserve explicit Open Graph overrides and independent headings, breadcrumbs and CMS screen titles.

## 1.145.1

- Remove general Health badges, the Health column and health dialogs from plugin administration. Plugin lists and details no longer execute plugin health reporters.
- Preserve compatibility, migration, startup and rollback validation during installation and updates. System Health reports recorded plugin installation, dependency and startup problems without invoking feature health reporters.
- Keep feature configuration and delivery warnings in the owning plugin screens; preserve the existing reporter extension contract for compatibility.

## 1.145.0

- Add opt-in background system updates through the Internal Content API using the panel's existing detached worker, with durable approval and idempotency receipts.
- Expose operation-specific update phases, elapsed times, worker evidence, attention reasons and sanitized failure results without executing work on progress reads.
- Resolve verified backup-phase interruptions through guarded panel and API actions: require stopped workers, acquired locks and the unchanged previous installation; preserve original receipts, timing and partial backup evidence.
- Group related unfinished update records, show a review state instead of unconfirmed activity and explain blocked updates. Restore native markers in release-note lists.
- Preserve the legacy synchronous API contract for existing clients; select `execution: background` for the recommended HTTP-independent workflow.

## 1.144.34

- Identify plugin-provided sidebar links and group labels with a small plug marker beside their text.
- Show the contributing plugin names on hover and keyboard focus, including shared groups and CMS-generated plugin Settings links, without requiring plugin updates.
- Preserve core menu labels, permissions, routes and plugin visibility, with localized source descriptions in the bundled panel languages.

## 1.144.33

- Keep the Media File details dialog scrollable through the complete File and Storage tables, including long filenames and storage paths.
- Allow keyboard focus and scrolling within the details body while retaining the existing dialog layout and close controls.

## 1.144.32

- Use localized screen titles with a single WebBlocks CMS suffix across the panel, authentication, installation, recovery and panel errors.
- Identify profile editing by the authenticated account’s current name and preserve product-name text in authored record titles.
- Serve the existing CMS favicon mark through one content-versioned asset set, including 16/32/48 px ICO fallbacks, without changing public site branding.
- Use consistent profile, users, Extensions and update-action icons while preserving native WebBlocks UI sizing and accessible action labels.

## 1.144.31

- Align admin resource-list columns around record identity and status while preserving sorting, filters, permissions and saved-view visibility.
- Keep list explanations below their card titles in empty and populated results, and use the native wrapping gap for header text actions.
- Open existing record details or previews from list names, retain editing actions, and keep public viewing in the final action group.
- Preserve chronological audit and operation histories and safe plain-text exceptions for state-changing actions.

## 1.144.30

- Add checksum-pinned theme and language catalog install/update APIs with existing installation-wide system-token policies.
- Advance identical language package releases safely and reject stale versions under the installation lock while preserving selected themes and default languages.

## 1.144.29

- Display nested navigation groups as cascading submenus in desktop Navbar Navigation.
- Show the same subgroups and links together in the mobile navigation drawer.

## 1.144.28

- The Page views chart highlights the selected date and count when you point to a day or navigate with the keyboard.
- Contact messages and Live Chat share a row on wide dashboards and stack on narrow screens.
- All rows in the dashboard Overview now use the same background.

## 1.144.27

- Bundle WebBlocks UI 2.39.0, including the shared styles for checkbox and radio field groups.

## 1.144.26

- Read summaries and report details in compact HTML tables across Webadmin, with row and column headings and wrapping for long values.
- Open the User agent row in system and personal API token activity to see the complete recorded value.

## 1.144.25

- See consistent tooltips on action icons across Webadmin, including the Plugins list, when you hover or navigate with the keyboard.
- Use the hand cursor on clickable actions. Drag handles still show the grab cursor.

## 1.144.24

- Read Dashboard Overview counts in a compact table, with publication totals alongside the page count.
- Show the Contact messages summary only when messages are unread, await a reply, or the inbox needs attention.

## 1.144.23

- Show a saved translation’s title and slug in Recent content when the default title is missing. Show the page ID when no title is available.
- Install panel updates from signed Publisher packages and keep Composer’s version pin, lock file, and installed package records aligned with the source commit.
- Check the existing dependencies before changing application files. Restore the previous package and Composer records if the updated installation fails its health check.
- Let enrolled installations receive private Publisher test updates and report the installation result.

## 1.144.22

- Private test candidate for the Publisher update workflow.

## 1.144.21

- Browse public themes and language packs using the same card layout as the Plugin catalog. Find release information and installation actions on each card.

## 1.144.20

- Use matching Installed and Browse labels across Plugins, Public themes, and Language packs. Package names open details.
- Filter installed extensions from a separate card. Upload ZIP files from a dialog opened by the installed list’s Upload button.
- Set the personal interface language in Profile or in the top bar. The Language packs page focuses on package management.

## 1.144.19

- Install complete Full CMS language pack ZIPs from Extensions or by manual upload. The installed list shows the pack and its source CMS version. Retire panel-only JSON catalogs and their activation workflow.
- Standardize upload cards, action placement, and installed lists across Plugins, Public themes, and Language packs.
- Remove the misleading plugin Source column. Plugin details describe the installation type.

## 1.144.18

- Identify plugin Restore actions by an archive icon and see the target version in its tooltip.
- Import language catalogs, download the English template, and manage imported catalogs on one page. Set the default panel language from the page header.
- Upload public theme ZIPs directly from the Public themes page and filter installed versions above their table.

## 1.144.17

- Restore a retained plugin version from the Actions column in **Extensions → Plugins**. The confirmation shows the target version, and the result appears in the same list.
- Keep emergency plugin recovery available at `/webadmin/plugin-recovery` when the regular panel cannot open.

## 1.144.16

- Open Extensions Recovery under Extensions in Webadmin. See quarantined plugins first in a compact list and confirm before disabling a plugin or restoring its previous version. The recovery screen still opens without loading installed plugin code.

## 1.144.15

- Identify failed extension operations with the package name, handle or language code, available versions, and a diagnostic reference shared with the CMS log.
- Distinguish rejected plugin updates from startup quarantine and database setup failures. Preserve recovery checks and report the installed version when a candidate is rejected before replacement.
- Add the same diagnostic references to public theme and language pack operations, and verify that catalog plugin ZIPs match the selected release.

## 1.144.14

- Embed WebBlocks Two-Factor 1.0.0 from its dedicated repository and record the exact source revision in the CMS package.

## 1.144.13

- Package email two-step verification in WebBlocks Two-Factor, a shared Laravel module. Existing verified email addresses, active verification codes, recovery codes, and role policies carry over when updating.

## 1.144.12

- Improve badge and status text contrast throughout Webadmin in dark mode, including when the panel follows the system appearance.
- Identify theme catalog releases by package checksum and show when a different package with the same version is installed.
- Dismiss resolved interrupted updates from the Unfinished updates list. Keep the dismissal and API request identity while pruning older log and audit details.

## 1.144.11

- Use Schlüssel and Bezeichnung consistently for keys and labels in the German administration panel.

## 1.144.10

- Restore automatic CMS jobs run by the Laravel scheduler, including maintenance reports and backup archive verification.

## 1.144.9

- Find Plugins, Public themes and Language packs together under Extensions in Webadmin.
- Manage installed theme versions with a compact filter, visible compatibility and retention details, and progress feedback for ZIP uploads.
- Browse theme releases with separate version and status columns and shared pagination. Stay on the same catalog page after installing a release.

## 1.144.8

- Review compatibility, version, installation status, price, and total downloads in a single plugin detail card. Open documentation beside the install action.
- Browse the plugin cover and screenshots in one slider. Open any image at its original size.

## 1.144.7

- Show publisher-provided screenshots on plugin catalog detail pages in Webadmin. Open an image at its original size from the gallery.

## 1.144.6

- Show the standard table of contents title in the displayed page language, including in previews and in the navigation's accessible name.
- Edit, hide, or restore the table of contents title for each language in Webadmin. Existing custom and hidden titles are preserved until edited.

## 1.144.5

- Register new plugin block types automatically when a plugin is updated from the catalog.
- Restore missing plugin block types during the CMS update. Existing block visibility, categories and sort order are preserved.

## 1.144.4

- Keep default favicon URLs stable across CMS updates by versioning them with the icon file's content hash. Normal pages, 404 pages and maintenance pages use the same rule.

## 1.144.3

- Save translated plugin block fields in the selected language when editing blocks in Webadmin.
- Clear individual translations to restore fallback wording while preserving fields left out of the edit.

## 1.144.2

- Check the update-chain database schema before starting an update and again before recording success, including after Composer deployments.
- Use **Repair installation** in the update panel when the pending migration can be applied safely. The CMS verifies a backup before applying the migration and checks the resulting schema.
- See a localized explanation and the relevant migration name when the installation needs hosting support.

## 1.144.1

- Identify system blocks, loops, repeated templates, and data-bound blocks by compact icon badges in page and Shared Slot block lists.
- See which collapsed containers contain dynamic content, and search the block list by badge label.

## 1.144.0

- Browse compatible language packs from Extensions in System → Panel languages. Download a panel catalog for review or install a full CMS language pack after checksum and compatibility verification.
- Use installed language packs in Webadmin, CMS email, the public system interface, and the updater. Full packs store translations in SQL and remain available as a choice in the profile and panel settings.
- Run the normal package update migrations to enable catalog installation. The Russian language pack is versioned independently and matches this CMS release.

## 1.143.5

- Browse plugins in a compact catalog with up to four columns and consistently sized 16:9 covers.
- Scan plugin titles more easily with stronger headings, subdued badges, and grouped compatibility, release, and download information.

## 1.143.4

- Check the plugin catalog on demand from the Registered plugins card. The card shows the last successful check and keeps the previous result if the catalog is unavailable.

## 1.143.3

- Use the selected page preview language for menu labels in shared headers, desktop dropdowns, mobile navigation, and menu-backed sidebar and footer blocks.

## 1.143.2

- Use `https://extensions.webblocksui.com` as the default catalog for plugins and public themes. Set `WEBBLOCKS_EXTENSIONS_CATALOG_BASE_URL` to use a custom catalog. Existing plugin and theme catalog overrides retain their precedence.

## 1.143.1

- Publish localized SEO and Open Graph changes saved in an existing update-draft translation through the panel or Internal Content API.
- Preserve blocks during metadata-only promotion and reject translation promotion when the published source has changed.

## 1.143.0

- Support a local search index for the Extensions catalog. A signed snapshot keeps the search index up to date in all six supported languages.
- Serve indexed Extensions results during catalog outages when local indexing is enabled.

## 1.142.1

- Use the selected page preview language in the public search dialog, including searches limited to a section.

## 1.142.0

- Limit an individual Search Form to a section such as `/guides` with its Search path prefix setting.
- Keep the selected scope in the existing search dialog and in the results shown without JavaScript. The header search opens with site-wide scope.
- Filter published pages and automatic records before ranking and pagination. Automatic sources outside the selected section are skipped.

## 1.141.3

- Show which configuration setting prevented the update from starting when updates are disabled in System updates.

## 1.141.2

- Refresh System updates automatically after a verified successful update. Show the success message alongside the installed version and current update status.

## 1.141.1

- Restore production installation reporting on hosts with shorter application keys. Keep existing installation identities so repeated reports count once.

## 1.141.0

- Report the first successful installation day for new production setups. Retry through later update checks if the first report cannot reach Publisher.
- Include the default CMS language, operating system and Linux release, database engine and major version, and an optional deployment country in production telemetry.
- Keep older installations eligible to report after upgrading without assigning them an invented installation date.

## 1.140.0

- Browse compatible public themes and install theme ZIPs from the Extensions catalog under System → Public themes.
- Configure the catalog with `WEBBLOCKS_EXTENSIONS_CATALOG_BASE_URL`. CMS verifies the selected release, package compatibility, and download checksum before installing.
- Install theme updates as separate versions. Activate the chosen version per site.

## 1.139.0

- Use a compact two-column Dashboard with content totals and page views on the left, and Site health and recent content on the right.
- Open health check results inside the Site health card. When a report is missing, View checks generates it and returns to the expanded card.
- Move New page and Quick actions into the Dashboard header. Switch between recent pages and media in one card.

## 1.138.2

- Close the System updates dialog automatically after a verified update succeeds without warnings. Keep the result on the page and available through Show status.

## 1.138.1

- Preserve each gallery item's physical measurements when creating or publishing an update draft.
- Keep physical measurements and supported item translations when duplicating a page.
- Update existing gallery items through the Internal Content API and keep repeated uses of the same media as separate items in content plans.

## 1.138.0

- Choose Top, Center, or Bottom vertical alignment for Physical scale galleries. Bottom is the default. Captions stay with their artwork and narrow galleries keep their proportional single-column layout.
- Keep the Gallery preview in sync when settings change in the inline page editor.

## 1.137.2

- Hide the update dialog and reopen it with Show status while Webadmin keeps tracking the same update.
- Return to System updates to resume tracking. Temporary connection failures keep the last confirmed phase visible, and the final result stays on the page.

## 1.137.1

- Show the Media Library title in the Gallery Artwork column. Use the filename when the title is blank.

## 1.137.0

- Choose Physical scale in the Gallery editor and enter each artwork's width and height in millimeters, centimeters, or inches.
- Keep artwork sizes proportional across rows and when images stack in a narrow gallery.

## 1.136.0

- Choose Gallery layouts from illustrated cards and preview the selected images at wide or narrow widths before saving.
- Set custom column weights or display images at equal height without cropping. Both layouts stack in narrow gallery areas.

## 1.135.13

- Localize the panel access-denied page and the browser error page for invalid MCP authorization requests.
- Translate audited form and connection errors, backup summaries and logs, and site transfer failure details in the six bundled languages.

## 1.135.12

- Translate the audited form errors, token and account status labels, and site transfer messages in the six bundled panel languages.
- Display current and historical site transfer logs in the panel language and translate the Turkish and German page layout summaries.

## 1.135.11

- Translate the public site files label in backup restore history and the block kind labels in the panel.
- Localize audited validation errors for remote media, plugin installation, and site imports in all six bundled languages.

## 1.135.10

- Localize authentication slogans, built-in role and External Content labels, uploaded backup log details, and the audited media, plugin, and site import messages.
- Translate the MCP replacement block field description in all six bundled languages.

## 1.135.9

- Localize the panel slogan, user screen labels, mail diagnostics, system font choices, backup upload log messages, and audited asset, media, plugin, and site import feedback.
- Localize MCP JSON-RPC error messages and the Bearer authorization description in all six bundled languages.

## 1.135.8

- Localize page asset path validation, site asset save feedback, local media URL rejection, content language feedback, and uploaded backup summaries.
- Complete the six bundled MCP catalogs. MCP tool descriptions and errors respect the client’s Accept-Language header.

## 1.135.7

- Translate Page Assets add, update, and delete notifications in all six bundled panel languages.
- Show localized archive errors when uploading, validating, downloading, or restoring a backup.

## 1.135.6

- Translate Webadmin authoring validation, navigation target choices, and embedded application options and file feedback in all six bundled languages.
- Translate Page Converter suggestions, warnings, validation messages, and draft creation feedback.

## 1.135.5

- Translate audited Webadmin validation errors and use the selected panel language for Webadmin 404 pages.
- Fix CSS path and enum validation for embedded applications and keep page bulk deletion warnings visible after list redirects.

## 1.135.4

- The default WebBlocks CMS tab icon uses a simplified block outline in WebBlocks blue on light and dark browser tabs. Sites with a custom favicon keep their configured icon.

## 1.135.3

- Show the localized preset selector, workflow actions, token permissions, and other audited Webadmin labels in the six bundled panel languages.
- Localize operation results, validation feedback, and the confirmation for closing forms with unsaved changes.

## 1.135.2

- Show translated ownership labels in Page layouts and the plugin handle label in plugin details.
- Fill missing admin translations for Diagnostic report, MCP settings and consent, Notes, and Panel languages.

## 1.135.1

- Show the translated Caption label in the Image block editor in all six bundled admin languages.
- Restore horizontal padding inside the Dashboard's Recent pages and Recent media links.

## 1.135.0

- Choose whether media or text appears first on narrow screens in two-column Grid, stacking Split, and split Hero blocks. The default keeps the existing order.

## 1.134.4

- Show the step number and current version transition in the update dialog only when the plan includes multiple version transitions.

## 1.134.3

- Use sentence case for Webadmin headings, navigation and controls in each panel language.
- Display the official slogan, “A modern block-based CMS”, without a trailing period.

## 1.134.2

- Open Webadmin navigation on mobile with the shared 24 px WebBlocks menu icon. Close it with the × beside the product name.
- Use the shared 48 px sidebar brand slot with about 30 px of visible logo artwork.

## 1.134.1

- Choose a layout in its own Page Layout card when creating or editing a page. The layout choice and page settings share one save action.
- Identify the selected layout by its outline and checkmark. The Main region keeps its blue fill and stays distinct from the card background.

## 1.134.0

- Compare Default, Docs, and Columns in a visual layout picker when creating or editing a page.
- Place optional left and right sidebars beside the main content in Columns. Each side can have its own blocks or Shared Slot.
- See page slots in their public order in the editor. Docs groups its Sidebar separately, and Main must be present and enabled before publication.
- New Default pages start with Header, Main, and Footer. Existing Default Sidebars and Article layouts keep their placements. Article is no longer available for new pages.

## 1.133.12

- See available updates for installed plugins in the Webadmin notification bell as a Super admin. Open System → Plugins to review them. Catalog checks reuse the result for one hour.
- Upload WebVTT subtitles for hosted Video blocks and select a caption file for each content language. The player offers the file for the current page language.

## 1.133.11

- Use Filter and Reset for Webadmin list filters.
- Remove the ID column and separate clear button from page and Shared Slot block lists. Search by block ID, type, or summary and clear the search with the field's own control.
- Open the Blocks language help by tapping or pressing its info button, or view the tooltip on hover and keyboard focus.

## 1.133.10

- Bring Summary forward in page and Shared Slot block lists by moving ID directly before Children. When a block has no summary, select its block type in the Summary column to open Edit Block.

## 1.133.9

- Fit the Add Block and Edit Block dialogs to phone and tablet screens in page slots and Shared Slots. Tabs wrap on narrow screens, and the form scrolls while Close, Save, and Cancel stay in view.

## 1.133.8

- Open secondary actions from a compact three-dot button with a down chevron in the Sites list and contact message details. In Sites, the menu sits alongside Details and Edit.

## 1.133.7

- Write backup ZIPs faster by using DEFLATE level 6 for the SQL dump. Media compression, archive layout, and restore compatibility stay the same.

## 1.133.6

- Run manual backups started in Webadmin in a separate PHP process so long backups can finish after the request ends or the browser tab closes. Backup Details shows the saved status.
- Mark backups as completed only after the ZIP passes final validation and include that check in the recorded duration. Maintenance report refresh corrects earlier interrupted backup records whose archives are missing. Existing archives and restore workflows remain supported.
- Show only the globe in the navbar for one available site. When multiple sites are available, show the globe and chevron and keep the site names inside the menu.

## 1.133.5

- Show separate timings in the backup operational log for the database dump, raw SQL validation, file scanning, ZIP writing, and final archive validation. Backup contents and restore behavior stay the same.

## 1.133.4

- Click a record’s title in supported Webadmin lists to open its editor or edit dialog. Existing permissions and Edit actions still apply.
- Show all accessible sites in the View site menu on every Webadmin screen. The globe and chevron open the menu when multiple sites are available. With one site, its name links directly to its public home in a new tab.

## 1.133.3

- Open the active site from the Webadmin top bar, or choose from the sites you can access. Site home pages open in a new tab.
- Keep bulk selection first and View second in the Pages list. Add a chevron to the account menu and right-align Delete in Site Settings.
- Move panel presets and accent colors to System Settings → Panel appearance. Changes apply immediately in the current browser.

## 1.133.2

- Open the page editor by clicking Title – ID in the Pages list.
- Show View first and shorten Total Blocks to Blocks. Sort by ID from the list filters.
- Show the site and count badge in the Pages heading and align list actions to the right.

## 1.133.1

- Show the translated Edit label on the CMS custom mail settings card.
- Place Save verification email on the left and Restore defaults on the right.
- Use Plugins for the System sidebar menu item.

## 1.133.0

- Fill an empty Contact Form consent notice in the selected content language when consent is required. Edit the notice or reset it to that language’s default. Existing consent records keep the wording accepted at submission.
- Choose whether to show Name and Subject under Block Fields. Email and Message remain required. Customize all four labels per language, or leave a label blank to use the built-in translation. Hidden fields are ignored on submission.

## 1.132.4

- Compare the environment and CMS custom mail settings side by side. Select a mode with radio buttons and save it to switch the active delivery method.
- Edit custom mail settings in a dialog with localized examples. Saving the dialog updates the custom configuration independently of the selected delivery mode.

## 1.132.3

- Show the active CMS mail delivery method and move Diagnostics and Send test email to the Mail card header. Open custom mail fields as soon as the mode is selected.
- Change the verification email language from the card header, with confirmation when the Mail tab has unsaved edits. Preview the current subject and body in a dialog using a sample code.
- Keep Restore defaults and Save verification email at opposite ends of the card footer.

## 1.132.2

- Open Manage Site Theme from the Edit Site header, after Site SEO audit.
- Distinguish the built-in preset and its preview from theme packages, and space those cards apart from Brand palette.
- See which installed theme versions are active, available, or incompatible for the selected site. Open the comparison page from the Preview icon.

## 1.132.1

- Open each theme version on its own preview page with an Apply filter card. Compare current and candidate appearance side by side when both fit at the selected viewport width.
- Manage public themes from a filterable list with upload dates and row delete actions. Upload new packages in a dialog from the list header.

## 1.132.0

- Install public theme ZIPs from System → Public themes and choose a theme version per site. Compare the current and candidate appearances on saved pages in light or dark mode and at desktop or phone widths.
- Confirm activation after layout compatibility checks. Restore a previous theme version and settings, or return to the built-in preset. Site CSS and saved content are preserved.
- Manage theme packages and site appearance through the Internal Content API with separate installation and site permissions.

## 1.131.1

- Use standard Webadmin headings, tabs, upload controls, feedback, and pagination on Panel Languages. Add catalog activation and confirmed deletion of inactive catalogs, and show the English source alongside sample translations in the preview.

## 1.131.0

- Let Super admins upload, preview, and activate custom Webadmin languages from Panel Languages or the dedicated system API. Custom catalogs support Russian plural forms, remain active when the package adds the same language, and use compatible package translations or English for missing messages.

## 1.130.5

- Bundle WebBlocks UI 2.35.1 to keep dropdown highlights within rounded corners and align the active tab underline with the tab strip divider.

## 1.130.4

- Keep the last confirmed update phase and elapsed time visible during short status interruptions. Show a reconnecting message after 15 seconds and keep checking the same update.

## 1.130.3

- Align Blocks filters in a compact responsive grid and move Find page options help into a keyboard-accessible popover beside its label.

## 1.130.2

- Remove the outer frame from shared Webadmin pagination while keeping individual control borders and keyboard focus indicators. Use the shared list footer in Page and Shared Slot version histories.

## 1.130.1

- Use browser-native dialogs for Notes and return keyboard focus to the list action after closing a note.
- Use native details and summary elements for Webadmin sidebar groups, with the current section initially open.

## 1.130.0

- Bundle WebBlocks UI 2.35.0, including opt-in native modal, drawer, command palette, dropdown, popover and navigation groups.

## 1.129.2

- Bundle WebBlocks UI 2.34.1 to remove duplicate bottom borders in tables with row headers, including the Notes read modal. Keep full-width dividers between table sections.

## 1.129.1

- Open Notes in a read-only modal over the list and mark them as read for the current user. Show the author, recipient, and creation date in the modal.
- Add bulk read and unread actions and a filtered count beside the Notes heading. Match the title cell styling to the rest of the row.

## 1.129.0

- Add Notes to Webadmin for installation-wide or private plain-text notes with personal read status.
- Add Notes operations to personal Content API tokens and remote MCP with explicit permissions. Authors can edit and delete their notes. Super admins can edit private notes through the administration view.

## 1.128.4

- Fix Save Block when exchanging children between two full Splits in the same slot. A valid replacement now saves both positions in one revision.

## 1.128.3

- Open the confirmation from Profile → MCP connections and revoke only the selected connection, including while remote MCP is disabled.

## 1.128.2

- Let active plugins add site-scoped work counts and links to their filtered queues in the admin notification bell.

## 1.128.1

- Fix page links in private preview menus so they open the selected language on the correct public site when the administration and site domains differ.

## 1.128.0

- Share authoring and validation rules across the panel, Content API, and MCP for blocks, translations, media, page drafts and revisions. Share the corresponding panel and API rules for Shared Slots, navigation, site settings, plugin lifecycle and maintenance.
- Support mobile images and top-level Cookie Settings variants in Content Plans. Check all ancestors of newly placed or relocated blocks and keep existing blocks editable in place.
- Exchange a child of a full Split with a block in the destination group in the same slot. Staged updates keep two children on retained full Splits, and editors can still build new Splits one child at a time.
- Reject an explicitly invalid block translation language, preserve the assigned inactive layout and keep the original approval record when an approved comment is submitted for approval again.
- Allow 255 characters for new or changed media titles and alt text and 2,000 for captions and descriptions. Reject oversized input and preserve stored values. Panel and MCP media search treat percent and underscore as text by default. API clients can opt into literal matching while existing queries retain wildcard matching.
- Restore the documented API uninstall action for disabled CMS-installed plugin packages. It requires the existing uninstall capability and preserves plugin-owned tables.

## 1.127.1

- Accept public documentation source identities and paths about tokens, secrets and passwords in source-sync metadata. Keep credential values and private environment files blocked, and retain the source binding through staged promotion.

## 1.127.0

- Limit new MCP connections to drafts they create and an existing draft explicitly approved at consent. Users can choose broader site draft access when needed and review the scope in their profile.
- Add a separate MCP permission and tool for editing draft SEO and social fields without editing page names or addresses.
- Existing authorizations keep their previous site-wide draft access until expiry or revocation. Rolling back the new schema migration revokes restricted and SEO-only authorizations so older code cannot broaden their access.

## 1.126.2

- Reduce database queries when creating update drafts, publishing them, and restoring pages or shared slots with many translated, nested blocks. Coalesce SEO source and public list/navigation cache version updates within the owning content transaction.
- Batch relational metadata, typed settings and application reference writes, reuse bounded relation and catalog reads, and avoid rewriting unchanged settings or metadata. Keep model events, locale validation and observer changes visible.
- Write complete, independent revision snapshots in batches bounded by database parameter, packet and available memory limits. Reuse verified snapshot owners and avoid repeated snapshot serialization when recording capture results.
- Preserve source metadata during draft copying and publication. Roll back cancelled block or translation creation, and resolve the current search index target when observers change block ownership.

## 1.126.1

- Open general diagnostic reports from System Health and run-specific reports from System Updates history. The diagnostic report page highlights System Health in the sidebar.
- The Prepare diagnostic report button uses the standard form button width and stays disabled until you check the preparation consent box.

## 1.126.0

- Mark selected contact messages as read or unread in the inbox. The action updates eligible messages on sites where you have permission and keeps your current filters.
- See counts by status for the saved messages matching your inbox filters. The last 30 days of contact form protection checks are shown separately.
- Add space between the bulk action bar and the table in admin lists that use the shared bar.

## 1.125.0

- Prepare a diagnostic report from System Health or Updates. Choose what to collect, review the report, then download the same contents to share with support.
- Include selected runtime versions, update status, plugin state and saved health counts. Optional error entries show timing, severity and fingerprints. Reports are tied to the installation and user and expire after 30 minutes.
- Keep provider connections, ticket submission and consent to share in the optional Support plugin.

## 1.124.0

- Open a Panel notifications menu from the admin bell. It counts unread contact messages and comments you can moderate, with separate links to the filtered queues. Counts update as messages are read or comments are moderated.

## 1.123.1

- Show when an admin dialog has submitted an action and prevent repeat submissions. Longer operations such as site export, media upload, backups, and plugin updates show an in-dialog progress indicator while the browser waits for the result.
- Keep site import results visible until dismissed. Pausing waits for the current step to finish, and an unconfirmed result stops further requests and directs the operator to the saved results.

## 1.123.0

- Expand MCP with localized page search and draft editing for blocks, translations, and SEO.
- Create unpublished page drafts with private previews. Repeating the same request returns the existing draft.
- Add, move, and reorder supported blocks in draft slots. Update localized page names, proposed addresses, SEO, and social sharing fields in drafts.
- Upload files of up to 512 KiB to the Media Library through a separate MCP grant and the shared CMS uploader.
- Separate MCP read and edit permissions. Super admins can control which permissions clients may request, and users can see each connection’s site and grants in their profile. Existing connections keep their previous access during the upgrade.

## 1.122.1

- Show the contact form confirmation directly below the Send message button and return visitors to it after submission, without shifting the navigation.

## 1.122.0

- Read supported localized block text in published pages and their update drafts through MCP.
- Edit supported block copy, captions and alternative text in update drafts, and select existing public images within the authorized site. Draft edits return a private preview link.
- Require a separate OAuth grant for the expanded tools and preserve the scope of existing connections.

## 1.121.0

- Support automatic registration for OAuth clients that authenticate with a client secret and use PKCE for authorization.
- Group site selection and requested permissions on the MCP consent screen, and wrap long lines in the update log.

## 1.120.1

- Allow Chromium to return to the registered OAuth callback after WebBlocks MCP consent.

## 1.120.0

- Let Super admins enable and disable remote MCP from System Settings and copy the server URL.
- Allow multiple compatible OAuth clients to register dynamically and request site-scoped consent using PKCE S256.
- Let CMS users revoke their own MCP connections across sites, including pending authorization codes.
- Replace the MCP-specific environment configuration with the panel setting, dynamic registration and the installation’s canonical HTTPS URL.

## 1.119.0

- Add an opt-in remote MCP endpoint with CMS sign-in and site-scoped OAuth consent.
- Find published pages, update localized headings in verified staged drafts, and open private previews.

## 1.118.2

- Keep unfinished update runs, panel operations, API requests and unresolved chain steps visible outside the recent-history limit, with their receipts protected from pruning and saved status shown separately from worker evidence.
- Record typed worker identity and durable heartbeats, and review process, host boot/PID namespace, locks and related receipts together. Missing or conflicting evidence remains unconfirmed; review does not kill processes or forcibly release locks.
- Let system administrators explicitly record verified stopped non-chain work as interrupted with a required review note and a transactional audit trail. Recheck evidence and lock ownership before saving, preserve original logs and timings, and keep recovery required until hosting-owner checkpoint review. Unresolved work continues to block further updates across panel, CLI and API paths.

## 1.118.1

- Show the server's safe, localized rejection reason in the System Update progress modal instead of a generic Failed message. Preserve the legacy error field, existing admission locks and history; rejected requests do not start another update.
- Preserve keyboard focus and natural content height in native builder disclosures, and remove the remaining duplicate language-form disclosure indicator.

## 1.118.0

- Bundle WebBlocks UI 2.34.0 locally, including native disclosures, UI-owned chevrons, corrected modal/drawer focus, inactive-slide focus protection and compact shared assets.
- Align administration, public Accordion and compatibility disclosures with native WebBlocks UI accordion/collapse structures. Preserve initial open states, independent nested panels, permission selections, no-JavaScript disclosure and update-history content; remove duplicate CMS chevrons and disclosure styling. Builder item toggles use the shared collapse API while block-tree visibility retains its hierarchy and filtering rules.
- Serve proportional small logo derivatives and responsive desktop/mobile Slide images with optional WebP, original-format fallbacks and a high-priority hint only for a leading carousel's first slide. Preserve transparency, original media URLs and full-size Gallery Viewer links.
- Mark public search redirects, JSON results and flagged HTML result requests noindex across locales and pagination without changing normal content indexability, search validation or request budgets.
- Show readable localized System Page names with optional technical details, and label editor recovery as Recover unsaved changes in all six panel languages.

## 1.117.3

- Use the native WebBlocks UI accordion for System pages, with a visible rotating chevron, keyboard-operable trigger and labelled panel.
- Name the Translations action column Actions and use compact SEO, edit and add icons with localized action/language labels while retaining their existing destinations and workflow permissions.
- Restore Pages, Media and Assets as direct sidebar links after Dashboard and Sites. Keep grouped content tools, contact/analytics, access, consent, structure, system, maintenance and plugin navigation intact.

## 1.117.2

- Create System Pages with their native block content and translations in the initial preparation transaction, ready to edit through the ordinary Main block editor.
- Remove the separate default-content fill action and unsaved sample-block rendering. Preview and public designs use saved native blocks; unpublished error content keeps the built-in public fallback until its blocks are published.
- Verify that core and plugin starter content opens prefilled in the native block editor, can be saved through the normal form, and remains unchanged on repeated preparation.

## 1.117.1

- Prepare System Pages with ordinary editable CMS blocks and enabled-locale translation rows instead of an empty Main slot. Default text and links are native block content, with no JSON template/content store.
- Show meaningful 404 and maintenance previews using the same native content as the public screen. Edited error copy replaces the default message rather than preceding an immutable duplicate.
- Offer an explicit Add default content action for older empty draft designs, preserving layout, Shared Slots and revisions; never overwrite existing Main content or publish automatically.
- Add translated native starter-block declarations for plugins, keep previews free of real transactions and record plugin public-screen development/acceptance requirements.

## 1.117.0

- Manage visitor-facing system screen designs from Pages, with a System badge, a page-type filter, explicit draft preparation and the existing layout, Shared Slot, translation, preview and publication controls.
- Keep search and cookie preferences on the current page as modals. Redirect former standalone HTML addresses to the localized home with the appropriate modal fragment; preserve search queries, technical endpoints and no-JavaScript in-page fallbacks.
- Add site-scoped 404 designs and a pre-rendered primary-site 503 design for the installation-wide maintenance gate. Preserve error status, host-owned error templates and defensive built-in fallbacks.
- Let enabled plugins declare their public screens without core-specific routes. Preserve feature-owned forms, transaction checks, signatures, response status and headers; keep required runtime content present even when Main is absent.
- Store screen bindings relationally, keep imported designs in draft and exclude System Pages from ordinary public routing, search, sitemap, navigation and automatic-page templates. Use Site Import for these designs; the existing path-based Site Promotion flow rejects packages containing System Pages.

## 1.116.1

- Show manual SEO and shared jobs in a native progress modal with keep-tab-open guidance, real counts, elapsed time and persistent results. Close, Escape and backdrop actions wait for the current step and confirm a safe pause; uncertain outcomes direct operators to saved results.
- Add passive, authorized job progress reads for deferred pause verification. Keep partial SEO evidence distinct from a successful execution.
- Replace block-status and public contact-form toasts with persistent in-page feedback. Record persistent feedback and progress dialog rules for administration and first-party plugins.

## 1.116.0

- Make manual panel execution independent of scheduler setup. Explicit SEO start/resume/retry and job requests continue through short browser steps, update progress and preserve committed work when the tab closes.
- Add bounded manual visitor retention and expired editor-recovery cleanup, with policy-change protection for guarded jobs. Keep existing feature screens for other manual maintenance and reject unsupported panel task requests.
- Start new sites with immediate notifications and daily summaries off, preserving existing policies and explicit automation switches. Treat optional scheduling as optional in health checks.
- Replace the web cron installer with portable shared-hosting/VPS instructions and feature-specific automation guidance. Independent scheduling and the scoped HTTP trigger remain opt-in.

## 1.115.0

- Add Jobs and automation with SQL execution history, shared admission and leases, explicit manual steps, and per-job automatic opt-ins. Core notifications, maintenance and supported plugin jobs share the registry; existing CLI entry points retain their policies and use the same execution admission.
- Complete saved-content SEO audits from explicit short panel requests without requiring cron. Preserve progress across visits and keep automatic execution evidence separate from manual runs.
- Add a panel scheduler setup flow for supported application accounts, hosting command instructions, and an opt-in HTTPS POST trigger with a revocable, hashed, single-purpose key. Require two separate automatic minutes with completed probe work before verifying a connection. Existing unbounded tasks remain CLI-only and are identified in the workspace.
- Group administration navigation by content, communication and reports, access, privacy, structure and design, system, and maintenance. Add Jobs and automation under Maintenance and a site-scoped SEO entry under reports; preserve plugin groups, route URLs and permissions.
- Replace expanded SEO and Automatic Pages metadata stacks with compact WebBlocks UI tables and keep long source identifiers in technical details. Record the compact-summary presentation rule for future admin work.

## 1.114.0

- Turn saved-page SEO findings into editing links with bounded output examples, rendered metadata provenance and stale-report warnings. Preserve the selected content language and keep findings separate from publication controls.
- Add Sites → site → SEO with explicit background audits, page/language/status/finding filters, same-language title and description comparisons, and separate missing-translation and fallback suggestions. Pause, resume and retry work without presenting partial evidence as complete.
- Trace rendered internal links and navigation definitions to their source. Review native missing, unpublished, protected, wrong-language and legacy/noncanonical targets; suggest current native URLs and identify published pages with no incoming links in the declared scan scope. Respect locale paths, public mounts and Automatic Pages ownership.
- Run the included typed audit-storage migration and keep the Laravel scheduler active for webblocks:seo:work. Recover interrupted batches through SQL leases and prune old evidence in the worker. Panel/API access preserves site and source-read permissions, and all six panel languages are included.
- These checks inspect saved content. They do not crawl live HTTP targets, inspect Google indexing or Search Console data, rewrite content, or publish pages. Incomplete, unavailable and stale evidence stays explicit.

## 1.113.0

- Apply only required compatibility bridges through one admitted panel or terminal update. Pin the original final target and every signed artifact; run each step using a fresh PHP process.
- Keep one exclusive chain lease, continuous maintenance, a relational parent/step journal and aggregate progress. A failed step restores its own last verified checkpoint; uncertain or incomplete recovery blocks another update.
- Verify the newly installed CMS and Composer records in a fresh process before releasing each step’s dependency snapshot. Preserve all chain receipts across database recovery.
- Include Publisher Client 1.5.0. Requires Publisher plan protocol 1; deploy the Publisher API before enabling this CMS release. Existing Internal Content API approvals remain single-step and cannot bypass an active chain.

## 1.112.4

- Complete the Composer-managed update after preparation release 1.112.3. Older installations receive the preparation update first and then this release through the panel, without a terminal command.
- Resolve missing CMS dependencies with Composer under the new updater’s complete vendor/Composer recovery copy; preserve unrelated root requirements and verify installed runtime files against the signed release.
- Require the 1.112.3 preparation updater for subsequent releases, superseding the failed single-step 1.112.2 transition on historically updated installations.

## 1.112.3

- Prepare older panel installations for Composer-managed updates without starting Composer inside their legacy migration subprocess. Historical Publisher updates may have left required dependencies absent; a separate preparation release keeps rollback within the old updater’s actual backup boundary.
- Offer the subsequent release through the new transactional updater, which can install missing CMS dependencies while preserving the complete dependency recovery copy. Users continue through the panel without a terminal bootstrap.
- Show the update receipt summary and the full retained log in history instead of truncating the display to its first 4,000 characters.

## 1.112.2

- CMS updates keep the existing Publisher backup, migration and recovery flow while Composer resolves and installs the selected package release, including exact version pins, without manually relabelling lock or installed metadata.
- Verify Composer-installed runtime files against the signed release and preserve the complete dependency tree through final update validation; failed recovery keeps maintenance active.
- Add `webblocks:updates:run` for the complete terminal update and `webblocks:updates:finalize` for deployments that run Composer separately.
- Complete the first transition automatically inside the existing panel update, using the legacy updater’s package-migration subprocess and preserving its rollback boundary. No terminal bootstrap is required; later releases use this bridge as their minimum updater.

## 1.112.1

- Restore CMS production installation reporting to Publisher from both panel and embedded Client update checks. Repeated checks and channel changes use the same stable product-scoped identity instead of leaving CMS activity visible only as older installation-ID reports.
- Send production telemetry in an HTTPS header, outside URL logs, and suppress reports in local, testing and staging environments. Preserve both existing telemetry opt-outs; no domains, owners, application keys or raw legacy UUIDs are sent.
- Include Publisher Client 1.3.2 and regression coverage for identity recovery, shared panel/Client reporting, opt-outs and transport. No new migration is required. Install Publisher 0.3.84 to see separate legacy and production counts; updated production sites contribute after their next successful update check.

## 1.112.0

- Extend confirmed-checkpoint saving and form recovery to new pages, new page-owned blocks, and page translation/SEO forms. Preserve current values through connection, timeout, session, validation and server failures, including changes typed while recovery is pending.
- Bind unfinished work to its site, page, block type, slot, parent and language. Recheck current permissions and content conflicts on restore and Save; keep separate forms and contexts isolated. Recovery creates no content, revision or publication.
- Resume an already completed save after a lost response without sending another creation request. Retain any additional unsaved edits for review and rotate completed creation intents when opening a fresh form.
- Add typed SQL recovery context/completion columns and allow recovery before a page exists. Run the included update migration; no JSON persistence is added. Include six-language guidance and browser, permission, rollback and migration regression coverage.

## 1.111.4

- Preserve recovery-enabled page and block forms through connection, timeout, session, validation and server errors. Retain the latest typing during pending checkpoints, prevent duplicate saves and redirect only after confirmed success.
- Keep intentionally empty galleries empty after validation or recovery, preserving partial removals, metadata and order. Include six-language feedback, session-token refresh and saved-version checks after an uncertain response.
- Correct the maintenance regression test for Laravel 12's pre-rendered HTML response to JSON requests. Verify both supported response formats while retaining HTTP 503, Retry-After: 60, translated HTML and preboot rendering checks. No maintenance runtime behavior or migration changes.

## 1.111.3

- Preserve recovery-enabled page and block forms when saving encounters connection, timeout, session, validation or server errors. Show validation feedback without leaving the editor, and offer sign-in or saved-version checks in another tab. A lost response may follow a committed save; review the saved version before retrying.
- Confirm the latest form values in recovery before saving, including typing made while a checkpoint request is pending. Prevent duplicate submissions, lock editing only during the actual save, and refresh the session CSRF token when retrying after sign-in. Redirect only after an explicit success response.
- Keep an intentionally empty gallery empty after validation or recovery, while preserving partial removals, metadata and item order. Include all six panel languages and regression coverage. No migration is required; existing recovery scope remains unchanged.

## 1.111.2

- Explain after removing a mandatory two-factor requirement that enrolled accounts still request verification at sign-in, and link directly to account verification settings. Keep account enrollment and the separate disable confirmation intact.
- Show a translated maintenance page matching the CMS public 404 design during updates, with an explanation and a retry action for the current URL. Preserve HTTP 503 and send Retry-After: 60 for HTML and JSON maintenance responses.
- Include all six CMS languages and prepare maintenance HTML without database or session lookups before replacing files. Preserve update status authorization, maintenance recovery and existing two-factor safeguards. No migration is required; the first update installing this fix still uses the previous updater.

## 1.111.1

- Speed up staged page creation and promotion by reusing locked locale membership within the existing transaction and avoiding redundant savepoints for newly cloned blocks and translations. Preserve model validation and events, complete revision snapshots, search indexing and atomic rollback, including a locale disabled during copying. No migration is required.
- Reuse immutable fresh SQLite fixtures across compatible test classes with separate connections and a bounded process-local cache. Retain real migration lifecycles for custom providers/listeners, migration and restore fixtures, other databases and RefreshDatabase; preserve the full test selection and workload.
- Reduce framework and archive fixture setup while retaining integration, compatibility and package exclusion coverage. Add regression checks for fixture isolation, scoped locale validation, model events and grouped rollback.
- Keep release pushes alive through the complete test gate with default SSH keepalive and a finite 900-second runner. Preserve explicit transport overrides, named release refs and remote verification.

## 1.111.0

- Add an explicit per-page, per-language SEO check under Page management, with language-specific shortcuts from the translation table and translation SEO card. Inspect saved rendered content and keep technical issues, editorial suggestions and unavailable checks separate; findings never block publication.
- Expose the identical report through `GET /webadmin/api/pages/{page}/seo-check` under `content.read` and existing page/site permissions. Include stable finding codes, explicit preview scope and incomplete-render states, private responses and all six panel languages. No report storage or migration is required.
- Add opt-in test lifecycle and schema-cache profiling without changing test selection, isolation, assertions or migration coverage.

## 1.110.8

- Arrange the Security tab’s two-factor policy and request-limit cards in a native WebBlocks UI 5/7 grid from 1200 px upward, stacking them on narrower screens. Keep independent card heights and save actions; use the full row for request limits when two-factor policy controls are unavailable.
- Retain the asynchronous email-code workflow and existing validation, permissions and saved settings. No custom layout CSS, JavaScript or migration is required.

## 1.110.7

- Keep mandatory two-factor role choices, account confirmation and email-code requests together in one policy card. Explain that removing a requirement does not disable verification on existing accounts.
- Request verification email codes without reloading the page or submitting the entered password, verification code or selected roles. Preserve form entries through delivery success, failures and resend limits; show local delivery feedback and a server-derived resend countdown.
- Show password and verification validation errors beside their fields, retain single-use email/recovery-code safeguards, and include all six panel languages. No migration is required.

## 1.110.6

- Restore one language’s page fields or page fields plus native block translations without replacing other languages, current layout, block structure, shared settings, media assignments or workflow state.
- Review localized field differences and the proposed public URL, open the preview in the selected language, and explicitly confirm that language’s restore. Bind scope and language to the prepared candidate; retain the full-page translation-removal safeguards from 1.110.5.
- Match native blocks and gallery items through durable internal identities. Refuse ambiguous, incomplete or structurally incompatible history without guessing, and offer page fields only as an explicit alternative. Additive migrations retain existing history and default older candidates to full-page mode.
- Prevent changes to other languages through default or first-row fallback. Keep disabled-language records and timestamps intact in the source and safety history, while the private render preview contains only enabled languages.
- Recheck source, history and preview fingerprints under transaction locks, including page assets and preview rows. Update only selected-language records, retain complete safety/result versions, support recovery of the same language, and preserve existing authorization boundaries.
- Preserve current plugin copy in previews and contact consent text in snapshots. Render repeated gallery media links with their own translated item copy and localized accessibility labels while retaining asset-collection deduplication.
- Preserve language/scope context after preparation and discard. Add six-language panel copy and coverage for dormant translations, non-default fallback, concurrent edits, role/site isolation, rollback, recovery and schema upgrades.
- Persist copied page-slot settings through the model when cloning a site, keeping compatibility with the current relational schema.

## 1.110.5

- Protect translations added after a saved page version: restoring that version is blocked by default when it would remove a current language.
- List affected languages and current addresses on the version review screen, rendered restore preview and in the apply dialog. Require a separate unchecked confirmation for removing those exact translations; the existing preview confirmation does not authorize their removal.
- Expose the same impact list and explicit locale confirmation through the Internal Content API. Recheck the affected languages when applying and enforce the guard in the shared restore service, retaining the existing safety snapshot and stale-candidate protection. No migration is required.

## 1.110.4

- Show the verification code at the start of the default email subject and in a separate large, bold area in the message body, with a plain-text alternative.
- Let active Super admins customize the subject, greeting, introduction, security message and closing under System → Settings → Email → Verification email, independently for all six panel languages.
- Provide a preview with a sample code that sends no email and saves nothing, plus confirmed restoration of the selected language’s defaults. Support only the code, lifetime and application-name placeholders; escape authored text and reject invalid placeholders or header line breaks.
- Keep existing CMS delivery settings, two-factor policy and five-minute code validity. Store text in existing relational settings; no migration is required.

## 1.110.3

- Add an active Super admin Short/Full log selector under System → Settings → Logging, stored in install-wide relational settings without editing application files or environment configuration.
- Short keeps the root error, file/line and first two call steps; Full retains exception chains and complete call stacks. Both omit call arguments and preserve other context, log levels and rotation.
- Preserve the original single/daily formatter until a choice is saved, including during installation or database outages. A saved CMS choice takes precedence over Herne’s formatter; remote/custom channels and existing records remain unchanged.
- Include six panel languages and regression coverage for authorization, validation, live formatter switching, file output and recursive lookup protection. No migration is required; restart long-running workers after changing the setting.

## 1.110.2

- Use one verification field for either an email code or a recovery code across sign-in and account security forms. Place Verify and the sign-out/return action on the same row.
- Distinguish an active sign-in email code from a code that must be requested, including host and remembered sessions, delivery failures and expired codes. Keep automatic email delivery on CMS password sign-in.
- Explain mandatory verification without asking already-enrolled users to set it up again. Link eligible Super admins to the existing Security policy controls; enforcement defaults and verification safeguards remain unchanged.

## 1.110.1

- Keep two-factor account management available when enabled plugins provide navbar quick settings. Skip their data resolvers and views on authentication and plugin recovery requests while plugin providers are isolated.
- Preserve the normal CMS panel, enrollment, verification and recovery-code behavior, with regression coverage for the missing plugin view namespace that previously caused HTTP 500.
- No new migration, UI asset update or change to two-factor enforcement is required.

## 1.110.0

- Let editors place a TOC on the left or right of its own slot on any page layout. Keep nested TOCs inline, put the rail above content on narrow screens, and reserve no rail when there are no eligible headings.
- Build contents from visible H2/H3 Header blocks in the same slot and reading order, including nested layouts. Nest subsections under their section and let editors exclude individual headings without removing their direct links.
- Give new headings stable automatic anchors, preserve existing custom and legacy targets, and resolve duplicate Header targets consistently between headings and TOC links. Keep generated anchors independent of heading text and locale.
- Expose TOC placement and heading inclusion in the panel and Internal Content API, with typed relational storage and complete revision snapshots.

## 1.109.2

- Reuse Gallery media relationships and resolve visitor/default locale identities once per request. Preserve item order, localized alt text, captions, translation fallback and legacy gallery rendering while removing queries that grew with the image count.
- Cache public Navbar, Sidebar and Navigation Auto menu data within and across requests with a persistent Laravel cache store. Keep language, URLs, active-page indicators and consent links live at render time, and give each renderer an independent tree. The default lifetime is 300 seconds; `WEBBLOCKS_CMS_NAVIGATION_CACHE_SECONDS=0` disables shared caching.
- Invalidate public menu data after CMS/Laravel menu, page, translation, publication, access-rule, site and locale changes, including bulk writes. Exclude hidden items, drafts, protected pages and foreign-site page references from shared menu data. Include a repeatable cache-generation migration, transaction/rollback safety and SQL fallback during cache outages; keep administrator menu reads separate.

## 1.109.1

- Reuse Page List results within a request and across requests with a shared Laravel cache store. Public listings default to a 300-second lifetime; `WEBBLOCKS_CMS_PAGE_LIST_CACHE_SECONDS=0` disables shared caching.
- Refresh listings after CMS/Laravel page, translation, publication, access-rule, page-type, locale and media changes, including bulk writes. Keep sites, languages, list settings, hosting pages and public mounts separate; exclude drafts, protected pages and Shared Slot source pages.
- Keep cache generations in SQL so rollbacks, overlapping cache fills and cache-service outages cannot revive invalidated results. Apply the included migration to enable shared caching; installations awaiting migration retain uncached reads and request-local reuse.

## 1.109.0

- Present a compact, responsive administrator dashboard with Site Health, scoped content counts and plugin summary cards above page views, recent pages and recent media. Keep Contact unread and awaiting-reply totals distinct and preserve accessible chart data and keyboard navigation.
- Add a navbar Quick settings menu and trusted, permission-filtered plugin view/data extension points. Support rich plugin dashboard summary cards while retaining existing value/link widgets; resource and site authorization remain plugin-owned.
- Show cached health category badges with honest missing/stale states, current scheduler evidence and readable Light/Dark/Auto foregrounds. Opening the dashboard does not start maintenance scans or external release checks.

## 1.108.1

- Add minimal product-neutral Commerce offer and fulfillment port interfaces. Preserve all 1.108.0 authoring behavior; no settings, migrations or live sales are enabled by these interfaces.

## 1.108.0

- Add a reusable Cookie Settings system block with localized link/button appearances, page and Shared Slot placement, native editor support and Content API authoring.
- Provide permanent, language- and mount-aware preference addresses with the existing preference center and a native form fallback. Keep opening separate from consent, preserve service revision checks and support reopening after acceptance or rejection.
- Add a ready-made Cookie Settings navigation destination with automatic localized labels and no manually entered URL.
- Add a System tab to the Block Types picker using each eligible block's system flag. Preserve functional categories, parent restrictions, existing search and accessible translated badges across all six languages.

## 1.107.2

- Group privacy translations into one row for the notice, one for the preference window and one per service. Edit each title/text or name/description pair together in its modal, with default, partly customized and customized status. Preserve existing translations, language selection, API fields and older field-level editor links.

## 1.107.1

- Align Cookies and Privacy with shared admin filter cards, list cards, status pills and accessible icon row actions. Edit individual settings and translations in native modals, preserving site/language context and unrelated values through saves and validation errors.

## 1.107.0

- Add site-owned Cookies and Privacy settings with General Settings, Services and Languages and Texts in the admin sidebar, matching capability-scoped Internal Content API operations and relational configuration.
- Include ready-made CMS measurement, YouTube, Google Maps and Vimeo services. Keep external embeds inert until permission, support loading one content item without a lasting service grant, and retain the preference center after a decision and page refresh.
- Authenticate site-scoped, expiring service choices and invalidate grants when a service source or purpose changes. Keep existing analytics-only decisions limited to CMS measurement; use the current WebBlocks UI modal and locally shipped CMS runtime without a new dependency.
- Move privacy settings out of the global Visitor Reports toggle. Existing sites inherit their former effective banner setting once; review Cookies and Privacy after upgrading, since disabled consent keeps managed external embeds blocked. Existing API tokens require explicitly assigned consent capabilities.

## 1.106.6

- Use consistent 18 × 18 px icons for main and nested admin navigation items, with 18 px submenu indentation for more room and a clear hierarchy.
- Avoid unsaved-change confirmation when opening and closing an unchanged block editor: recovery session metadata and tab selection no longer count as content edits. Keep confirmation for real edits and clear it when original values are restored.

## 1.106.5

- Bundle WebBlocks UI 2.32.0 with the native wb-meter bounded-measurement primitive for plugin result displays. Keep UI assets package-local, versioned and checksum-verified; no CDN is needed at runtime.

## 1.106.4

- Let enrolled Super admins reset another CMS account from Users after confirming their own password and a fresh verification or recovery code. Require a recovery reason and optionally replace an inaccessible profile email.
- Add webblocks:two-factor:reset for server-authorized recovery, including the only Super admin. Support dry-run, interactive confirmation and deliberate non-interactive recovery with --force.
- Revoke the target account's existing browser sessions and remembered sign-ins, remove old verification and recovery codes, and require fresh email verification setup even when its role policy is optional. Session invalidation is independent of file, database or Redis storage; existing sessions are rejected on their next web request.
- Record panel and console recovery in the access audit history with actor, target, source, reason and time. Apply reset state and audit writes atomically; preserve passwords, roles, account activity and independent bearer-token authentication.

## 1.106.3

- Use email verification codes through existing CMS outgoing-mail settings instead of TOTP, with no new dependency. Codes expire after five minutes, are single use, and have resend and attempt limits; recovery codes and mandatory-role policies remain available.
- Keep normal verification setup and account management inside the CMS panel. Unverified sign-in, mandatory enrollment and plugin recovery retain a restricted authentication screen.
- Keep verification addresses independent from later profile-email changes. Replacing an address requires the existing factor and confirmation of the new address.
- Convert existing enabled TOTP accounts to their current profile email while preserving recovery codes and role policies. Confirm outgoing-mail delivery and access to those mailboxes before upgrading. TOTP secrets and unfinished setup are removed; restore the matching backup before reverting to a TOTP-only version.

## 1.106.2

- Start enabled installed-plugin Laravel service providers after host boot, including route-cached HTTP and console hosts. Restore plugin notification channels, view composers and container bindings without manual provider registration.
- Keep inactive, incompatible and recovery-suppressed providers unloaded; quarantine catchable startup failures and preserve startup diagnostics privately.

## 1.106.1

- Implement CMS TOTP with PHP's built-in cryptographic functions, using the six-digit HMAC-SHA-1 profile, a 30-second step and replay prevention. Verify against RFC 4226 and RFC 6238 reference vectors.
- Remove QR setup, its UI and translations, the TOTP/QR Composer packages and the XMLWriter requirement. Set up an authenticator by entering the key manually and choosing time-based (TOTP). CMS 2FA no longer needs an additional Composer installation after a panel update.
- Keep recovery codes, authenticator replacement, mandatory role policy and browser-session enforcement in the CMS with no external 2FA runtime.

## 1.106.0

- Add CMS-only TOTP authentication, local QR setup, ten single-use recovery codes and safe authenticator replacement. Enforce verification for host logins, remembered sessions, page previews and plugin recovery, with account/IP throttling and replay prevention.
- Let active Super admins require 2FA for Super admins and built-in or custom site roles from System Settings → Security. Existing users complete setup before entering the panel; required users cannot disable 2FA. Credentials and recovery hashes use dedicated relational tables.
- Add `pragmarx/google2fa`, `bacon/bacon-qr-code` and PHP XMLWriter as runtime requirements. Package-only panel updates require a separate operator-managed Composer dependency refresh before first enabling 2FA; see UPGRADING.md.

## 1.105.37

- Restore CMS-owned Publisher Client translations at update entry points, including messages already loaded by older coinstalled clients. Preserve installation translation overrides and unrelated catalogs, with regression coverage for the modal and progress responses in all six panel languages.
- Embed Publisher Client 1.3.0 with optional product-owned update authorization and configurable background checks, retaining the CMS default public update delivery.

## 1.105.36

- Use WebBlocks UI 2.31.2 for consistent accordion spacing: body content keeps a gap below the trigger, nested wrappers no longer double horizontal padding, and direct bodies retain their full bottom padding after reopen or resize.

## 1.105.35

- Use shipped WebBlocks UI accordions for UTM review tables, with linked accessible triggers and consistent spacing.
- Reduce Visitor Reports opening work with grouped referrer totals, SQL session-entry ranking, batched page details and one report-scoped visitor schema snapshot. Preserve filters, consent metrics, historical referrer normalization and small-cell privacy suppression without caching report data.

## 1.105.34

- Separate HTML-like and commonly encoded markup in visitor UTM values from campaign, source and medium rankings. Keep stored evidence and all page-view totals, show a translated review section with per-value metrics, and apply ranking limits after classification.
- Cover public UTM ingestion, historical report values, site/filter isolation, distinct consent-based metrics and escaped report/page-detail output with regression tests.

## 1.105.33

- Repair legacy shared-host string role columns that are still NOT NULL, allowing CMS-integrated host accounts to register without a CMS role. Fresh and update migrations preserve existing role values, defaults, collation, comments and indexes; no CMS grants or duplicate identities are created.
- Keep the repair idempotent and retain nullable roles on rollback so existing role-free accounts remain valid. Hosts without the CMS identity columns are left untouched.

## 1.105.32

- Refuse Contact Form editor/API saves without notice wording when consent is required. Preserve omitted wording and shared policy on locale edits, while allowing legacy broken forms to be repaired one locale at a time.
- Check required consent notices across enabled site languages before page/block/bulk publication, staged promotion, Shared Slot activation and live revision restore. Refused transitions preserve content, workflow state and revisions; missing translation rows retain the existing default-language fallback.

## 1.105.31

- Add an optional, separate privacy notice link to Contact Forms, with localized internal page URLs and six-language labels. Validate the shared URL through the editor and Content API, and preserve it in relational storage, staged updates and complete revision snapshots.
- Restore Contact Form and plugin settings through the relational model writer when normalizing saved versions, without writing the retired block settings column or changing recorded timestamps.

## 1.105.30

- Reject Contact Form submissions when consent is required but the resolved notice is blank, including forged acceptance values. Show a translated unavailable warning and disable submission until the notice is restored.
- Show each saved message's consent time and original notice under Technical details, with explicit missing-record values for older submissions.

## 1.105.29

- Exclude CMS authentication, administration and internal API responses from search indexes with a scoped noindex response header, preserving access checks, existing response directives and public-page indexing.

## 1.105.28

- Reduce SQL work when staging and publishing large pages through the Content API: reuse copied blocks and their known translation relationships, skip unchanged second saves, and load each source slot's deletion tree once.
- Reuse relational schema discovery across ordinary row writes and avoid clearing nonexistent child rows when creating SQL documents. Schema migration/restore invalidation and transactional replacement of existing values remain intact.
- Preserve all locale content, parent/template references, publication permissions and complete safety revisions, with regression coverage for large six-language HTTP publication and failed copies.


## 1.105.27

- Repair missing declared fields in existing revision snapshot tables during updates, preventing Comments block saves from failing while preserving saved versions and their original values.

## 1.105.26

- Resolve current update-phase headings with the same localized fallback as recorded steps, with readable labels for every engine phase in all six panel languages.
- Use a neutral update dialog title and hide active phase/waiting instructions together with the progress indicator when tracking stops or a terminal result is shown, keeping the elapsed time and confirmed result visible.

## 1.105.25

- Organize Cleanup retention settings into responsive tables for automatic schedules, backup retention and revision/workspace policies, preserving saved values, validation feedback and policy links.
- Add an authorized Scheduler setup screen with installation-specific hosting cron commands, optional CLI installation instructions and recorded execution evidence. Link it from Cleanup, System Health and the update screen when scheduling needs attention.
- Add `webblocks:scheduler:setup` for read-only inspection and an explicitly confirmed, current-application-account cron installation. Preserve existing cron content, refuse root or ambiguous/conflicting configurations, avoid duplicate entries and verify the installed entry without claiming runtime success.
- Keep each installation’s saved retention, category opt-ins and scheduling times unchanged. Herne is optional; restricted hosting environments retain the standard cron setup path.

## 1.105.24

- Clean abandoned backup and restore scratch directories alongside recognized update and plugin catalog workspaces, while retaining installation identity, unknown files and recovery archives.
- Stop stale update history from blocking temporary cleanup indefinitely. Fresh admissions, heartbeats and real update/backup leases still protect active work; deletion rechecks age, tree identity and symlink safety under the operation leases.
- Preserve the existing 24-hour default and opt-in automation policy, with regression coverage for scheduled execution, concurrent operations, changed trees, protected storage and cleanup failures.

## 1.105.23

- Store maintenance reports as versioned arrays and scalar values so Dashboard, Backups, Cleanup and System Health can read them when cache object deserialization is disabled.
- Verify each report by reading its unique snapshot back from cache before confirming Refresh checks; report a failure and retain the previous completed measurement when verification fails.
- Show unavailable cleanup previews instead of a misleading schema-update warning when a backup has no cached retention decision.

## 1.105.22

- Show explanatory empty states and direct Refresh checks actions in Cleanup’s Storage and history and Cleanup actions tabs before the first report is available; return to the selected tab after refreshing.
- Show a busy indicator while refreshing checks and explicit completion, concurrent-refresh, or failure feedback, preserving the System Health site filter and all six panel languages.

## 1.105.21

- Dashboard, Backups, and Cleanup now open without rebuilding health reports, scanning storage, or decompressing backup SQL during ordinary panel requests, including when cached reports expire or refresh.
- Maintenance reports refresh through the CMS scheduler every five minutes and the existing health refresh action. The panel shows the last measurement time and clearly identifies missing, stale, or pending archive validation results; settings remain available before the first report.
- Backup validation provenance is stored in an additive relational table. Existing recovery archives are validated in bounded background batches, while cleanup and restore continue to verify current archives and recovery protections before acting.
- Public uploads and generated media variants are measured in one storage traversal. Concurrent mutations keep in-progress report measurements marked stale rather than presenting them as current.

## 1.105.20

- Speed up admin navigation by reusing authorization inputs, schema checks, default locale and site domain lookups within each request, refreshing them after database writes and rollback.
- Resolve Media Library usage in batches while preserving site access, usage labels and reference ordering.
- Keep Blocks page filters bounded with searchable, independently paginated page choices and retained selections.
- Load Sites export choices only when opening the selected site's dialog, and batch list deletion availability while preserving full confirmation and transactional deletion guards.
- Add regression coverage for query growth, actor and connection isolation, EN/TR lookup behavior, filter navigation and media references.
- Keep exact page-ID searches compatible with both supported Laravel framework versions.

## 1.105.19 (unpublished candidate)

- Not published to the update channel or GitHub Releases: CI found a Laravel 12 incompatibility in exact page-ID searches. Superseded by 1.105.20.

## 1.105.18

- Reuse loaded media relations across block image aliases, eliminating repeated image queries while preserving private media access and unsaved image replacements.
- Reuse plugin lifecycle status within each request without loading setup and rollback documents for scalar activation checks; keep emergency disable and runtime failure markers immediate.
- Reuse layout schema, slot types and layout graphs within each request, returning independent model copies for callers that edit them.
- Preserve request, worker, database-write and rollback isolation, with regression coverage and matching EN/TR public-page output.

## 1.105.17

- Speed up public page rendering by reusing locale, site variable and localized-link lookups within each request, including empty and missing results.
- Load menu targets and access metadata in batches, preserving translated paths, link suffixes, draft filtering and member access checks.
- Resolve shared block trees once per node and load page-owned descendants once, preserving block order, ownership and translation fallback.
- Keep cached lookups isolated across sites, requests and worker jobs, and refresh them after database writes or transaction rollback.

## 1.105.16

- Make personal view management compact and responsive, with standard WebBlocks UI accordion controls and naturally sized name/action rows.
- Match Pages sort choices and optional-column labels to the table headings in all six panel languages, including Page instead of Title.
- Add server-side ID and Total Blocks sorting to the Pages table and saved personal views, preserving existing Created and Slug sort choices.

## 1.105.15

- Keep the update modal open once and its elapsed timer continuous while server admission hands over to progress monitoring.
- Replace the growing step list with the native WebBlocks UI progress bar, showing the current step above it and elapsed time below it. The bar indicates activity without claiming an estimated percentage.
- Hide the activity indicator when progress cannot be confirmed, preserve authenticated read-only rechecks and terminal verification, and use a fresh versioned progress asset URL.

## 1.105.14

- Update the bundled WebBlocks UI runtime and icon catalog to 2.31.0.
- Add accessible server-side column sorting to 24 admin lists, keeping existing sort filters, private saved views, list/grid presentation, site access and pagination intact.
- Preserve sort state when filtering and returning from supported dialogs; give export and import tables independent sort and page parameters, and use deterministic record ordering across pages.

## 1.105.13

- Explain backup storage in Cleanup and Backups with per-reason backup counts, distinct physical file counts and bytes, plus unmatched files and explicit incomplete-measurement states.
- Count in-progress archive files in the storage explanation without making running backups eligible for cleanup; clarify that newest-backup counts are retention floors rather than total caps.

## 1.105.12

- Add per-backup protection and policy/indefinite/explicit-expiration controls, opt-in manual backup retention, validated per-type recovery floors, and a soft size budget that never overrides retention safeguards.
- Share backup retention previews across Backups, Cleanup, API and CLI; account for physical archive bytes, shared files and unknown storage, record bounded cleanup outcomes, and serialize backup, restore, retention and delete operations with a filesystem lease.
- Preserve creation-time retention in SQL snapshots and repair additive operational schema after restoring older backups.
- Organize Cleanup into native report/settings/action tabs with preserved validation and policy links; replace admin fieldset/legend markup with named WebBlocks UI groups and record a global CMS contributor rule with a regression guard.
- Isolate cleanup test disk configuration so clean PHP/Laravel CI environments exercise the fake archives without depending on a pre-existing default backup directory.

## 1.105.11 (unpublished candidate)

- Not published to the update channel or GitHub Releases: CI exposed a cleanup fixture disk-root mismatch. Superseded by 1.105.12.

## 1.105.10

- Extend Cleanup with timestamped file counts and storage measurements for backups, media variants, transfers, temporary workspaces, asset revisions, site files and logs, with explicit partial/unavailable states.
- Add opt-in daily and weekly maintenance categories, shared execution locks, active-workspace protection and bounded relational execution summaries while preserving existing retention safeguards. New automatic maintenance categories remain disabled until configured.
- Exclude regenerable image variants from new system backups, record the exclusion in the existing manifest format and keep original uploads and legacy backup restoration compatible.
- Prevent same-second safety backups from replacing restore sources and support configured symlinked backup roots without allowing traversal or symlink escapes.
- Default unset page and Shared Slot revision retention to 90 days while retaining the latest 50 per owner and preserving explicitly saved policies.
- Group Cleanup policy fields by category, show individual maintenance schedules and neutral empty states, and use accessible standard icon actions in Retained History.

## 1.105.9

- Add revisioned per-block authoring settings schemas to block discovery and content contracts, with typed values, enums, ranges and operation-specific write policies.
- Validate new or changed settings consistently across content plans, slot-block creation, existing-block updates and canonical admin forms; reject unsupported fields and invalid values instead of silently clearing them.
- Preserve historical and plugin settings on unrelated writes, keep existing plugins compatible, and support optional scalar schemas in plugin definitions and manifests.
- Add a read-only settings compatibility audit and an additive, lossless SQL migration for comment/form settings; keep media, source, application and human-only HTML boundaries in their existing domain validators.

## 1.105.8

- Reduce repeated queries in effective-permission inspection by loading the selected site role and grants once per inspection, preserving current plugin defaults and immediate access revocation on subsequent requests.
- Record account activation and Super Admin membership changes as distinct access-history events with previous/new values, localized labels and action filters.
- Translate missing-site validation for user creation and updates in all six panel languages.
- Accept Audio Media Library assignments in content plans and incremental block writes with shared audio MIME validation; retain staged-source isolation and reject incompatible media.

## 1.105.7

- Add an optional private preview beside existing draft and staged page settings and supported page-owned block forms, including block modals and Rich Text focus mode.
- Render the active form’s unsaved text, media references and supported Dynamic Content configuration through the native page renderer without saving content, creating revisions or promoting a staged update.
- Offer explicit refresh, pending/error states, last successful render time, enabled content languages and desktop/phone widths, with the saved separate-tab preview retained on narrow screens.
- Isolate preview HTML from the admin, disable page interactions except configured collection pagination, bound provider resolution per render and keep unsupported structural forms explicit in all six panel languages.

## 1.105.6

- Save and manage private named views for Pages and Media, including existing filters, sorting, optional table column selection/order and Media list/grid mode.
- Recheck current listing/site access when applying a view, start at the first page, and block outdated site/folder/filter/column configurations until explicitly corrected.
- Keep native filters, bulk actions, pagination, standard views and return navigation available; store personal preferences as bounded relational records without changing editorial content.

## 1.105.5

- Preserve previously granted plugin permissions when saving a role while that plugin is disabled; inspect protected-role plugin access using the same site-scoped decision as plugin routes.
- Recover unfinished page settings and page-owned block forms on existing draft and staged pages, including localized Rich Text and media selections, with isolated editing sessions, explicit conflict review and seven-day expiry.
- Keep recovery separate from saved content, revisions and publication; retain failed-save checkpoints and clear the applicable checkpoint atomically after a successful Save or explicit discard.
- Restore selected-media names and previews accurately, preserve explicitly cleared choices, and keep absent dynamic bindings literal without hiding incomplete existing bindings.

## 1.105.4

- Filter ACL access history by user, site, role and action, including previous/new site roles and retained references to deleted records; preserve independent role-list filters and pagination.
- Group effective ACL permissions by area, with localized search and granted/denied filters that preserve the selected user and site.

## 1.105.3

- Translate ACL role management, operation permissions, effective access inspection and access history into German, Spanish, French, Italian and Turkish.

## 1.105.2

- Align role creation, editing and copying with the API Tokens form layout, using grouped operation permissions and live selection counts.
- Match built-in role detail modals to the API Tokens modal layout with contextual titles, grouped read-only permissions and standard actions.
- Preserve cleared selections after validation errors and retain existing role grants, authorization checks and plugin permissions.

## 1.105.1

- Align Roles and permissions with the shared CMS list layout, including search, role-type filters, independent pagination, clear empty states and read-only detail modals.
- Group sidebar destinations by task while keeping Dashboard, Sites, Pages, Media and Assets directly accessible; open the active destination's group automatically.
- Restore icons on grouped links and add icons to every submenu, preserving existing authorization checks, plugin groups and declared plugin icons.

## 1.105.0

- Add SQL-backed custom roles and per-site assignments with protected built-in compatibility grants and separate Super Admin membership.
- Share operation permission checks across the panel, delegated API and explicitly site-delegable plugin permissions; preserve existing built-in user access.
- Add role copying, effective permission inspection, optimistic role updates and relational access history without changing public membership rules.
- Recheck authority after ACL lock waits during user deletion; preserve role-form site selections and align restricted dashboard/page controls and role deletion modals with current grants.
- Keep coarse personal API capabilities compatible with narrowly granted operations; creation and archiving do not require unrelated editing or publishing grants.

## 1.104.3

- Show recorded update steps, total elapsed time and per-step durations with Publisher Client 1.2.0.
- Present concise release notes without repeated summaries or raw-note copies.
- Preserve approved SQL operations, verified backups and recovery receipts; refresh status without submitting another update.
- Run the additive step-state migration through the normal package update; detailed procedures remain in the Updates handbook.

## 1.104.2

- Simplify Contact Message details while preserving the Visitor message table: combine submission, notification and spam information in a collapsed Technical details section.
- Keep email replies, replied status and archiving easy to reach; group the remaining status actions and confirmed deletion under More actions without changing message status when opening an email reply.
- Remove mail-server setup commands from the message reading screen, retain visible spam and notification-failure warnings, and localize the revised controls in all six panel languages.

## 1.104.1

- Allow Image captions and alt text to be cleared through the panel and Content API while preserving omitted fields, other languages, media references and dynamic bindings.
- Keep the selected language in general page previews, including localized page identity, block text and image metadata; reject unavailable translations without changing content or publication state.
- Describe page translation records accurately in all six panel languages without implying that block or source translations are complete.

## 1.104.0

- Connect installed content sources to page loops through a guided workspace with site, page and template selection, central field mappings and searchable source fields.
- Make dynamic bindings discoverable in the block tree and a dedicated editor tab, with separate current-item, fixed-record and editorial fallback modes.
- Reject invalid or orphaned source, template and field bindings consistently in the panel and API; preserve provider settings, images and all language content.
- Prepare staged drafts before changing published pages, with transactional saves, revisions and stale-edit protection.
- Preview the actual configured blocks in any CMS language using the public collection loader, with explicit source checks, distinct failure states and private pagination that retains unsaved mappings.

## 1.103.1

- Resolve active automatic detail URLs before the Redirect Manager catch-all, preserving source availability checks and the shared public-page request limits.
- Return an authorization denial instead of a server error when page-revision API operations have no delegated user. No token permissions are expanded.

## 1.103.0

- Resolve active automatic detail routes from the public source without creating native page copies; validate all six languages, distinguish withdrawn records from source failures and preserve site isolation.
- Review and adopt existing detail pages with their original designs, translations and images, retaining independent revisions and a guarded return to the previous publication state.
- Generate source-driven sitemap entries outside the native page cache; missing records never fall back to retained native copies.
- Include current automatic records in native HTML and JSON search using the requested language's declared public title and description. Merge relevance and pagination with native pages; withdrawn records disappear without index rebuilds and source failures never return stale copies.

## 1.102.0

- Configure draft automatic detail pages from Dynamic Content, with source, existing design, base path and visible block field mappings. Saving and previewing preserve current published pages and URLs.
- Add optional provider publication contract 1.0 with paginated public identities, explicit availability outcomes and actual record validation in every CMS language.
- Preview a selected source record through the native multilingual design without copying pages or changing stored translations. Preserve source artwork, localized alt text and record identity in canonical and language links.
- Enforce site-scoped design references and stale-edit protection. This release introduces draft configuration only; automatic public routing and page migration are not activated.

## 1.101.1

### Fixed

- Give content source authoring choices and collection previews the CMS editor language when no public render context exists. Preserve an explicitly requested content language so locale-aware providers can be selected and saved through the panel and Internal Content API.

## 1.101.0

- Add provider-owned multilingual Content Source standard 1.0 with every CMS language, stable identities and actual locale/schema validation. Require the standard for new connections while preserving existing legacy bindings.
- Add the site-scoped Dynamic Content inventory for sources, loops, field connections and configuration issues, including Shared Slots and links to their existing editors.
- Identify loop owners, repeated templates and field connections in block outlines without fetching remote records. Preserve the requested locale when resolving dynamic content through default-language slot owners.

## 1.100.0


- Add shared, credential-free payment provider and webhook consumer contracts for optional Commerce/Memberships integration.
- Preserve the previous package until migrations and verification finish; restore package files, database and the current operation's complete phase history on update failure.
- Handle cleared Composer environments and restored PHP opcode freshness; keep multiline SQLite update logs restorable.
- Make pending historical engagement/license migrations safe for an already-prefixed fresh installation's first future update.

## 1.99.0

### Added

- Enforced required and optional plugin dependencies, transitive runtime checks, safe lifecycle guards and shared PHP service contracts.
- A visitor MemberDirectory contract and relational page access rules that remain closed when their provider is unavailable.
- Protected-page discovery filtering and protection preservation during copies, staged updates and site transfers.


## 1.98.9

### Fixed

- Run admitted panel updates in a detached CLI worker so browser, proxy and PHP-FPM request timeouts do not terminate long upgrades. Pin the target version and checksum at admission, prevent duplicate workers, and preserve the synchronous Internal Content API contract.
- Track the exact update operation through temporary 503/502/504 responses, network timeouts and screen reloads. Confirm terminal results and the installed target before returning to Update History; display unresolved historical runs as status unconfirmed instead of running forever.
- Keep the authenticated, system-authorized status endpoint available during rendered Laravel maintenance mode. Preserve public maintenance responses and all status-route authorization.
- Store worker state and heartbeat in relational SQL records; keep elapsed time and phase timings. Refresh heartbeat during silent subprocesses, preserve it across cache clearing, and use a configurable bounded one-hour command timeout for large backfills.



## 1.98.8

### Fixed

- Complete relational persistence cutover: remove remaining CMS JSON columns, JSON-encoded metadata/continuation columns and the scheduler compatibility copy after SQL preparation and readback checks. Preserve independent full snapshots, API field names and wire formats.
- Preserve model visibility filters, catalog seeding and restored legacy database availability after column removal.
- Remove imported mutable plugin lifecycle and promotion-plan JSON files while retaining SQL state, immutable package manifests and plain emergency disable markers.
- Require the 1.98.7 preparation bridge for in-app updates so a running updater can finish its API result after column retirement. Rollback requires the matching database backup and package; pre-bridge rollback also requires the original local/plugin state files.


## 1.98.7

### Fixed

- Prepare remaining CMS content, revision, import/export, recovery and operation data in relational records while retaining existing JSON columns for the running updater's completion. Preserve complete independent snapshots, legacy values and API field contracts.
- Store plugin lifecycle and promotion-plan state in SQL, retaining legacy files until the final cutover. Keep plain emergency disable markers available during database failures.
- Show elapsed update time and the current operation in the update modal, and duration in Update History. Record phase timings to distinguish backup, download, extraction, application, dependencies, migrations, cache, catalog and assets.
- Avoid repeated cache-clear subprocesses and individual writes for unchanged icons during catalog repair. Skip already prepared relational backfills and batch typed snapshot records.


## 1.98.6

- Store remaining Block settings in relational records: finite typed core appearance, media, navigation and content fields, content bindings and collection configuration, plus typed application instance values. Preserve nested historical/plugin extensions without writing JSON documents to the new tables.
- Move Embedded Application CSS/JavaScript declarations, supported context flags, setting definitions, typed defaults/bounds and ordered enum options into relational records. Keep existing API structures, ordered duplicates, legacy script forms, omitted/null/empty values and unknown historical data.
- Backfill existing records in bounded metadata batches with one payload read at a time, and batch-load settings for block/application collections. Keep existing JSON columns as synchronized rollback copies; retain canonical SQL data when the update migration is rolled back.
- Preserve newer settings and application definitions during unrelated saves from stale model instances, and roll back settings rows, nested values and compatibility copies together on transaction failures. Keep rendering, translations, cloning, export/import and complete revision snapshots compatible.

## 1.98.5

- Fix Cleanup failures on large revision histories by sorting indexed revision metadata in bounded keyset batches, measuring snapshot sizes once, and rechecking protected restore sources before deletion. Keep every historical snapshot and the configured retention floor.
- Reuse the latest full snapshot when content has not changed, while recording every capture event separately. Capture complete final content-plan results once per affected page or shared slot and retain explicit restore/promotion safety checkpoints.
- Move page runtime references, staging/source metadata and managed-slot lists, block application references, API token access lists, site notification policy and scheduler state into relational tables. Backfill existing data in bounded batches and preserve API fields, ordering, null/empty distinctions and existing JSON compatibility copies for package rollback.
- Use relational values consistently in queries, rendering, cloning, exports and revisions. Keep malformed historical values and unresolved references intact; apply foreign-key cleanup to resolved pointers without deleting their original reference values.

## 1.98.4

- Preserve all localized Gallery item alt text, captions, overlay titles and descriptions, plus Contact Form consent wording, when creating and promoting staged page updates. Keep media order and independent item records intact.
- Carry Contact Form consent wording consistently through content plans, page/shared-slot block creation and block translation PATCH. Accept an explicitly blank notice to clear that locale while preserving omitted fields and other locales. Honor native Image alt text and caption names during API creation.
- Resolve Gallery item copy in the requested visitor language independently of optional Gallery heading translations, with the existing default-language fallback. Add staging, promotion, rendering and API regression coverage.
- Align System Settings → Security with the standard WebBlocks UI form groups, accessible headings, field spacing and responsive action layout; replace browser-default fieldset borders without changing limits or authorization.

## 1.98.3

- Let active Super admins manage public page/search minute and hour budgets, both shared Internal Content API budgets, and public search character/word limits under System Settings → Security. Preserve all existing defaults and installation configuration until custom values are saved.
- Apply saved database settings to request throttling, localized search validation and live API discovery without editing server configuration or resetting active request counters. Restore installation defaults with one action while preserving unrelated settings.
- Reject nonpositive, malformed, missing or excessive values before any write, and enforce Super admin authorization for both saving and restoring. Translate the Security tab in all six admin languages and cover panel rendering, role isolation, fallback behavior and runtime limits with regression tests.

## 1.98.2

- Add an independent IP request limit to the Internal Content API so rotating invalid tokens cannot bypass throttling. Normalize token whitespace consistently with authentication and advertise both live budgets in API discovery.
- Ignore malformed UTM query values without failing public page rendering. Validate public HTML and JSON search queries with localized errors and limits of 200 characters and 20 normalized words; invalid queries return 422 instead of a server error or redirect loop.
- Limit public CMS pages and search with separate configurable IP budgets per minute and hour. Cover localized routes, legacy page redirects and CMS pages served before a redirect plugin catch-all; return 429 with Retry-After when a budget is exceeded.

## 1.98.1

- Hide the admin notification bell when there are no unread contact messages; awaiting replies remain visible on the Dashboard.
- Consolidate full scheduler warnings, UTC execution times and setup instructions in System Health. Fix the scheduler guide link and preserve the selected site in scheduling Review links.
- Replace the Dashboard scheduler and System Health shortcut cards with a compact issue summary for operators with System Health access. Site-operation managers without that access retain their scoped scheduler details.
- Simplify the sidebar group to Maintenance in all six admin languages. Remove the duplicate System Information screen and sidebar link; its existing URL redirects to System Health, where all information fields remain available.

## 1.98.0

- Add a Super admin System Health overview with prioritized issues, site filtering, backup freshness and archive availability, live scheduled notification evidence, cached storage/cleanup previews, search coverage, plugin health and recovery, and separate update readiness.
- Keep health reads free of maintenance execution, release-server requests, write probes, backup reconciliation, and mail delivery. Isolate unavailable checks, use controlled messages without private exception text, and distinguish unverified or optional checks from successful checks.
- Preserve existing operational screens and links, move System Information into System, and expose its values in a folded System Health section. Replace the Help submenu with a direct documentation link and add a Dashboard shortcut.
- Add the read-only system-health.read API capability for installation-wide system tokens owned by active system administrators, with site-filter validation and discovery documentation. Localize the new interface in all six admin languages.

## 1.97.1

- Separate public Comments into clearly named reading and writing regions, with an approved-count badge and a theme-aware form surface.
- Keep author and date together, tighten comment spacing, and use a three-row textarea with a compact name field that fills the width on phones. Localize both region headings in all six visitor languages.
- Preserve feedback scope, author visibility, independent form/list controls, pagination, escaped multiline text, submission protection, and moderation behavior.


## 1.97.0

- Add explicit block/page feedback scope for Rating and Comments in the editor and Content API; page scope preserves public feedback across block replacement and keeps new visitor-session votes stable across replacements.
- Paginate approved public comments and mark the current visitor-session rating; preserve existing block scope and legacy records without automatic deduplication.
- Expand Engagement with authorized site/page summaries, backlog and recent submission counts, active 5-point rating distributions, shared filters, complete comment review, standard action icons, and atomic bulk moderation.


- Count only unread contact messages in the notification bell. Read messages awaiting reply and scheduler warnings remain visible separately on the Dashboard and no longer appear as new messages in the navbar.
- Use the standard WebBlocks UI view action icon for each site's pending-message inbox link, with translated tooltip and accessible text explaining that the inbox includes messages awaiting reply.

## 1.96.0

- Show saved contact-message work in a Dashboard panel and a shared admin notification indicator without requiring a scheduler, outbound mail or email opt-in. Count unread and awaiting-reply messages separately and restrict counts and links to the operator's accessible sites.
- Link each site summary to its filtered contact inbox, with validated site selection and preserved filters after deletion. Panel reads do not send email, mark messages read, consume delivery events or create scheduler execution evidence.
- Explain in the panel that only batched/daily email and daily reminders require scheduling; immediate email and panel notifications remain independent of the scheduler.
- Align the notification bell with WebBlocks UI 2.30.0 icon actions and numeric button badges. Cap visual counts at 99+ while retaining exact accessible counts; no custom alignment CSS is required.

## 1.95.2

- Keep the Dashboard scheduler card visible for accessible sites using immediate notifications with daily summaries disabled. Upgraded installations no longer hide their unverified or delayed scheduler status simply because scheduled notification delivery is optional.
- Explain when scheduling is optional for the selected notification policy. Aggregate warnings across all accessible sites so a legacy first site cannot mask another site's scheduling requirement, while inaccessible sites remain excluded.
- Add regression coverage for upgraded immediate-only sites, mixed policies, site restrictions and non-manager access. Notification settings and delivery behavior are unchanged.

## 1.95.1

- Make scheduled notification requirements visible before installation and in the Dashboard, Site settings and notification API, with clear server-administrator ownership of the one-time Laravel scheduler setup.
- Record real scheduled heartbeats separately from completed notification runs. Show unverified, delayed, failed and missing-schema states; manual dispatch and read-only health requests never claim the scheduler is running.
- Warn prominently when batched/daily notifications or daily summaries depend on unverified or delayed scheduling. Treat execution evidence older than five minutes as delayed and keep customer data and raw exceptions out of health records.
- Add a read-only scheduler status command and share the same evidence with participating plugins. Update hosting requirements, installation instructions and the production readiness checklist.

## 1.95.0

- Choose full message emails or privacy-preserving alerts through shared site settings and the authorized site notification API. Contact forms and participating plugins use the same policy.
- Keep visitor names, email addresses, subjects, message bodies, source URLs, IP addresses and browser details out of alert emails, including Reply-To, custom headers and attachments. Inbox links require normal CMS authentication and site access.
- Configure immediate delivery, first-alert-then-batch delivery or one combined daily message summary, with site-timezone scheduling and separate unread and awaiting-reply counts.
- Default new sites to alert-only notifications, ten-minute batches and a 09:00 daily summary. Preserve existing sites' full, immediate emails without enabling reminders on upgrade.
- Record pending and failed delivery outcomes without retaining SMTP exceptions or copying message contents into notification jobs. Prevent automatic retries of ambiguous delivery attempts and keep 30 days of notification bookkeeping.
- Share an extension contract with Live Chat and future notification plugins; plugins inherit site privacy settings and retain their own opt-in and recipient configuration.

## 1.94.3

- Correct the runtime AI authoring inventory to list all 55 published core blocks, including Stack and Split, and clarify mobile media, Rich Text, content positions, and active-account plugin recovery requirements.
- Require explicit inventory review after runtime or version changes; verify generated documentation snapshots with version and checksum provenance before source pushes and release preparation.
- Check the selected Git tree during artifact and distribution builds, preserve historical release builds, and add regression coverage for stale contracts and snapshots. Installed CMS packages remain independent of the documentation repository.

## 1.94.2

- Protect the administration panel from broken plugin updates with mandatory startup checks, retained working packages, automatic plugin quarantine and authenticated recovery at /webadmin/plugin-recovery.
- Apply the normal admin access check to recovery as well as Super admin authorization. Inactive accounts with an existing session cannot view recovery information or change plugin state.
- Include isolated validation of conditional plugin startup, retained-package recovery when no migration ran, and controlled failure notices in six languages.


## 1.94.1

- Protect the administration panel from broken plugin updates with mandatory startup checks, retained working packages, automatic plugin quarantine and an authenticated recovery screen at /webadmin/plugin-recovery.
- Run the candidate plugin as active inside its isolated startup check, while keeping other installed plugins unloaded. Catch failures in providers that condition their startup work on the plugin’s enabled state.
- Preserve the previous version after rejected updates, keep plugins disabled after failed database changes, and allow recovery without SSH. Restore retained packages only when no database migration ran.


## 1.94.0

- Validate every plugin install, update and activation in a fresh PHP process before enabling it, including releases without database migrations. Reject missing classes, invalid PHP, startup or route errors, early process exit and timeouts while preserving the current working version.
- Keep the previous plugin package after a successful update. Publish lifecycle state atomically, prevent stale update requests from replacing a newer version, and leave plugins disabled after a failed database update while preserving their data.
- Quarantine plugins that fail source loading or route registration so core pages and other plugins remain available. Resolve plugin source dependencies without relying on filename order, and remove partially registered routes after a failure.
- Add an authenticated Super admin recovery screen at /webadmin/plugin-recovery that loads without plugin code. Disable a failing plugin without SSH, or restore the previous package only when the update applied no database migrations. Restore its static assets too.
- Show controlled failure notices in the admin and localize recovery actions in all six languages. Keep plugin subprocess output and exception details out of operator-facing errors and lifecycle records.


## 1.93.3

- Make slot editor parent options follow the block tree and show block IDs, explicit admin names or localized content previews, and ancestor paths. Give the Parent Block field its own row and preserve existing placement restrictions.
- Read saved admin names for Stack, Split and Card sections so operators can identify those destinations without repeated type-only labels.

## 1.93.2

- Show the selected media's title, alt text, caption or filename in Image block summaries when the block has no localized caption or alt text. Load attached media in one batch for page and Shared Slot editors without loading library thumbnails.

## 1.93.1

- Keep media library results inert until their picker is opened, and load thumbnails lazily. Opening a block editor no longer downloads every library thumbnail from hidden pickers.
- Prevent media picker initialization from moving focus to its trigger and scrolling the block editor to its last media field. Preserve focus restoration when a picker is explicitly closed.

## 1.93.0

- Make Rich Text undo and redo consistent across multi-paragraph paste, typing, lists, quotes, inline code, and link creation, editing and removal. Each field keeps bounded editing history, including caret and selection restoration, with toolbar buttons and keyboard shortcuts.
- Preserve pasted headings, table-cell text and wrapped paragraphs as safe body copy instead of discarding their text. Keep semantic headings, tables and media in their existing dedicated CMS blocks; executable markup stays excluded.
- Add a spacious Rich Text focus mode with a persistent toolbar and word count, a larger normal writing area, compact labelled formatting controls, and localized placeholders in all six admin languages. Changes stay attached to the original block form while writing in focus mode.
- Preserve the selected phrase when returning from the link dialog, and support composition input and safe HTML drops without splitting editor history or bypassing clipboard sanitation.

## 1.92.5

- Restore readable icon choices in dark and system-dark Auto modes, including plugin sidebar icon selection. Keep normal and selected cards on the active theme's surface.
- Fix the same contrast issue on selected media picker rows and use the supported muted-text token for media previews, navigation labels, block indicators and editor text. Make slot preview tints follow the active theme.

## 1.92.4

- Make plugin update release notes readable as separate summary and bullet items. Prefer structured highlights, preserve list items and wrapped lines from plain release notes, and avoid repeating the summary or duplicate items.
- Use shared WebBlocks UI list and spacing primitives in the update modal. Keep its header and action footer visible while long notes scroll within the body; continue escaping catalog text and validating release detail links.

## 1.92.3

- Apply the same CMS compatibility gate to panel and API plugin activation. API enable and setup reject incompatible plugins with HTTP 409 and a stable `plugin_incompatible` error before changing state.
- Guard database setup and direct migration execution before writes, repair or subprocess execution; reject incompatible CLI migration requests before loading the plugin provider. Preserve existing dependency-warning policy.

## 1.92.2

- Bundle WebBlocks UI 2.30.0 with persistent non-modal popovers, shared overlay layering and the public repositioning API needed by Live Chat.
- Restore readable primary-button foregrounds in dark and system-dark Auto modes for Canvas, Atlas, Pulse and Prism while preserving the bright-accent Graphite and Horizon palettes.

## 1.92.1

- Bundle WebBlocks UI 2.29.0 with 16 additional icons for chat, scheduling, links, education, blocks, shared components, navigation, engagement and recovery; include upstream icon license notices.
- Give Blocks, Shared Slots, Navigation and Engagement their dedicated sidebar glyphs. New icons become available to icon pickers through the existing automatic catalog repair after a System Update.

## 1.92.0

- Apply plugin database changes automatically during installation, updates and activation; keep a plugin disabled after a failed setup and offer a clear retry action.
- Let plugins declare their own sidebar icons and let system administrators choose an override through the existing icon picker on plugin settings and detail pages. Preserve choices across updates and provide an independent Save action.
- Keep shared core menu group icons stable and show pending or failed database setup with actionable status.

## 1.91.2

- Fix public search returning HTTP 500 when all search words match a result but the exact phrase is absent from its content. Keep the truncated excerpt as a string instead of calling a method on it.

## 1.91.1

- Complete the nine content positions for Slide and Slider by adding Center Left and Center Right in all admin languages, content API updates and public rendering.

## 1.91.0

- Add optional mobile images to Slide, Image, Hero, Section, Card, CTA, Content Header and Link List Item blocks, editable in the admin and through the content API.
- Select mobile images on screens up to 768 px wide and retain the default image when no public mobile image is available; preserve media tracking, copying and export through canonical block media relations.

## 1.90.2

- Rename Personal AI Tokens to Personal API Tokens across profile links, page headings and status messages in all supported admin languages.
- Place personal token expiry and request rate controls beside allowed sites in the create form, with expiry above the request limit and a stacked layout on small screens.

## 1.90.1

- Explain the fixed system token type and installation scope in token creation and editing forms, and warn before saving tokens that are ineligible for system updates.
- Normalize legacy system token types on explicit saves while retaining active-owner, site-scope, expiry and revocation checks for system update permissions.
- Preserve failed edits and validation messages in the token edit modal without populating the Create Token form.
- Align capability group chevrons, titles and count badges consistently.

## 1.90.0

- Add installation-wide System Updates API checks, synchronous execution and durable result polling with separately granted `system-updates.read` and `system-updates.run` capabilities.
- Require an active system administrator owner and an installation-wide system token; exclude default grants, personal and site-scoped credentials, and users without system access.
- Pin explicit update approval to installed version, target version and checksum inside the existing updater lock; retain shared backup, signature verification and failure recovery behavior.
- Prevent repeat execution with durable token-scoped idempotency receipts, preserve sanitized results across history pruning, and require operator attention for uncertain interrupted operations.
- Share verified post-apply warning reconciliation between panel and API, and expose the update contract through API discovery and OpenAPI.

## 1.89.5

- Use a key icon for password generation and show localized password generation and copy feedback below the password field.
- Disable assigned-site choices for Super Admin users, explain their access to every site, and restore site choices when switching to a site-scoped role.

## 1.89.4

- Embed Publisher Client 1.1.14 and limit CMS update notes to the selected installation target, including intermediate bridge releases.

## 1.89.3

- Embed Publisher Client 1.1.13 with compatible bridge metadata validation and a follow-up update check after successful bridge installation.
- Preserve update-path metadata in the CMS update adapter and reject malformed minimum product versions.
- Retain the 1.89.1 Publisher compatibility floor and root-license packaging; Composer installations continue to update directly.

## 1.89.2

- Complete the license packaging transition after the 1.89.1 bridge release: Publisher ZIPs now carry root `LICENSE`, matching Composer and Git distributions, with no generated `docs/` directory.
- Retain updater support for legacy `docs/LICENSE` packages and root-license preference; require older installations to obtain the 1.89.1 bridge before applying current Publisher packages.
- Verify generated root-license artifacts against the frozen 1.89.1 updater while preserving historical pre-bridge consumer regression coverage and package boundary assertions.

## 1.89.1

- Preserve System Updates compatibility for existing installations by generating only `docs/LICENSE` in Publisher ZIPs; keep root `LICENSE` in Composer and Git distributions.
- Accept legacy and root-license update packages in the new CMS updater, prefer an existing root license, reject missing licenses and documentation content, and install the canonical root license.
- Separate user documentation source into the independent `webblocks-cms-docs` repository; ship only the runtime inventory contract at `resources/contracts/inventory.md` with corrected source metadata and documentation ownership references.
- Correct upgrade guidance and verify the release bridge against the actual published 1.88.1 updater, with explicit Composer, Git, and Publisher artifact boundary tests. Keep the Publisher license shim until supported installed clients have obtained the bridge updater.

## 1.89.0

- Make CMS homepage, localized page, nested content, and legacy redirect routes true Laravel fallbacks so ordinary host routes, including health, product, and settings endpoints, win in both cached and uncached routing.
- Add the optional global `WEBBLOCKS_CMS_PUBLIC_MOUNT` deployment setting for public pages, search, sitemap, and legacy content redirects, preserving integrated URLs when unset and keeping stored paths/revisions/export identity unchanged.
- Preserve host route names when mounted CMS page fallbacks would otherwise duplicate them during route caching; retain dedicated admin/API/assets/form endpoints and leave root robots ownership to mounted hosts.
- Resolve search-result links under the effective mount, include the public origin/mount in sitemap cache identity, and keep the host welcome route during mounted installation.
- Add real Laravel consumer HTTP ownership probes for integrated/mounted and cached/uncached boots, and document migration steps, locale behavior, and host catch-all limitations.

## 1.88.1

- Adopt WebBlocks UI 2.28.0 and add native secure password generation, confirmation synchronization, and copying to managed-user password fields with localized accessible feedback.
- Move system and personal API token copying onto the shared WebBlocks UI clipboard runtime, removing the CMS-owned copy script while preserving localized success and failure feedback.

## 1.88.0

- Add guarded retention policies and explicit cleanup previews for Page and Shared Slot revisions, preserving both a configurable newest-version floor and the source of every active restore preview.
- Report revision snapshot bytes, per-site page/block/revision growth, live block count versus allocated IDs, and original versus generated media storage on System Cleanup, with capacity warnings for material revision growth, sustained block churn, and disproportionate variant storage.
- Paginate Page and Shared Slot version histories in the admin, and paginate Internal Content API page-version collections with bounded `per_page` input and response metadata, preventing long-lived editorial histories from being loaded in one request.
- Document revision retention, media storage accounting, and the distinction between live blocks and normal auto-increment churn.

## 1.87.27

- Render page-owned and Shared Slot live search directly as the standard WebBlocks UI filter bar, removing the redundant muted card and body wrapper that produced a visibly nested, oversized filter panel.
- Guard the filter ownership contract with a structural regression test so Edit Slot filters cannot be wrapped in a second presentation card again.

## 1.87.26

- Bring Edit Slot live search onto the shared admin listing-filter pattern while preserving instant filtering and its clear action.
- Prevent the block table's flexible Summary column from creating a few pixels of horizontal overflow and the resulting feedback vertical scrollbar, while retaining horizontal scrolling on genuinely narrow viewports.

## 1.87.25

- Constrain the admin document to the dynamic viewport so the WebBlocks dashboard remains the sole scroll owner and Chromium cannot expose a second empty scroll range below the sidebar and main content.

## 1.87.24

- Let the Edit Slot Summary column consume the table's remaining width while ID, Block Type, Children, Status, and Actions stay at their unwrapped content width.
- Keep the desktop admin sidebar brand and footer fixed while its navigation scrolls independently, preventing wheel input over the sidebar from exposing empty space below the footer.

## 1.87.23

- Keep every Edit Slot row action visible by replacing the redundant status text badge with an accessible switch label and reserving enough width for the complete action set.
- Present the live block search in the standard muted filter card on page-owned and Shared Slot editors, with a labelled field and clear action consistent with other admin lists.

## 1.87.22

- Make grouped standalone Image blocks open in the native Gallery Viewer instead of following their fallback image links, while preserving one previous/next sequence across separated article sections.

## 1.87.21

- Let independently positioned Image blocks opt into the native Gallery Viewer with a shared group key, preserving editorial layouts while providing one clickable previous/next image sequence.
- Expose Image viewer enablement and grouping consistently in the admin form, content plans, live content contract, and existing-block Internal Content API updates.

## 1.87.20

- Put Slots and Translations first on Edit Page by moving the less frequently used Page Management card to the end of the page.

## 1.87.19

- Make Edit Slot content faster to scan with meaningful-only summaries, persistent expand/collapse-all controls, ancestor-aware block search, compact locale tooling, denser rows, and removal of the informational Public Wrapper card.
- Reduce mobile Pages height by combining page context with the heading, removing the repeated list heading and unknown-editor placeholders, hiding route lists and navbar breadcrumbs on narrow screens, and rendering locale badges without decorative status dots.

## 1.87.18

- Make dynamic block-editor asset coverage portable by binding the fragment-safety test application to the package's public asset root, matching installed CMS behavior on local and GitHub runners.

## 1.87.17

- Give the shared Rich Text editor asset bundle an explicit Blade `@once` key, preventing anonymous compiled-key collisions from omitting its script and link modal in full-suite and cross-version renders.

## 1.87.16

- Register dynamic block-editor assets while the Edit Slot content section is being rendered, before layout script stacks are emitted, preserving the preload contract across supported Laravel and Testbench versions.

## 1.87.15

- Keep dynamic block-editor asset coverage deterministic in the full CI suite by isolating Blade's per-request `@once` render state between simulated editor requests.

## 1.87.14

- Initialize Rich Text, Table, Media, Gallery, Icon, repeated-item, and inline-block controls when an Edit Block modal is fetched dynamically, while carrying fragment-owned overlays into the active admin overlay root.
- Show the block ID beside the Edit Block modal title so operators can match the form to its Edit Slot row.

## 1.87.13

- Show locale-resolved content previews in Edit Slot summaries for Rich Text, Plain Text, Code, Card, and other content-bearing blocks, so editors can identify the block they need without opening each one.

## 1.87.12

- Separate Image Variant cards with the native WebBlocks UI responsive auto-grid and gap primitive, restoring consistent horizontal and vertical spacing at every viewport size.

## 1.87.11

- Present every generated image variant in a consistent responsive card with a named header, fixed-size contained preview or clear not-generated state, and resolution/fit metadata in the footer.

## 1.87.10

- Merge duplicate Media Library folder trees created by repeated site imports while preserving every media assignment, so folder filters and the Create Folder parent selector show each folder once.
- Reuse shared media folders during future site imports and prevent operators from creating a same-named sibling folder from the Media screen.

## 1.87.9

- Fold API discovery guidance into the Create Token card so the CMS API Tokens page presents one focused token-creation flow instead of a separate quick-start card.

## 1.87.8

- Simplify plugin detail pages around a compact table-based summary, prominent lifecycle actions, and a consistent page-header “Back to Plugins” button.
- Present Capabilities and Technical Details as separate table-based accordions, omit empty settings surfaces, and keep health-check details compact until operators need them.
- Disable the plugin migration action when every declared migration is recorded, and automatically make it actionable again when a plugin update adds a migration or setup repair is required.

## 1.87.7

- Rebuild sitemap entries when an older deployment's serialized cache object can no longer be restored, and cache plain entry arrays so deployments do not return a server error from stale framework objects.

## 1.87.6

- Keep sitemap generation working for legacy pages whose page and translation timestamps are both empty by omitting the optional `lastmod` element instead of returning a server error.

## 1.87.5

- Refocus Plugin Catalog detail pages on the information operators need to choose and install a plugin: artwork, pricing, category, compatibility, release version, installation state, description, and useful links.
- Hide empty download charts and release-note sections, while retaining real download activity as a concise popularity signal when data exists.
- Remove raw artifact URLs, checksums, file and scan metadata, declared runtime metadata, duplicated cards, and the long installation checklist from the operator interface without changing server-side package verification.

## 1.87.4

- Replace the Plugin Catalog table with visual discovery cards that surface catalog artwork, categories, compatibility, latest release, pricing, and total downloads.
- Expand each CMS catalog plugin detail page with a pricing summary and an accessible 30-day download activity chart backed by the catalog API.
- Preserve compatibility with older catalog responses by defaulting missing pricing metadata to free and missing download activity to zero.

## 1.87.3

- Add a bearer-authenticated Internal API endpoint for updating an installed plugin from a newer checksum-verified Plugin Catalog release.
- Reuse the existing catalog compatibility, artifact size, ZIP validation, and SHA-256 verification path while preserving the plugin's enabled state and refreshing its published assets and compiled views.
- Document the update contract under `POST /webadmin/api/plugins/catalog/{plugin}/update` with the existing `plugins.install` capability.

## 1.87.2

- Keep Publisher update artifacts directly installable by pre-1.87.1 clients without requiring an intermediate bridge release: the validated MIT notice travels as `docs/LICENSE`, then is atomically promoted to the canonical root `LICENSE` during installation.
- Embed Publisher Client 1.1.12 with validated package-file promotion support, plus a one-time compatibility migration that produces the same installed root layout when an older embedded Client performs the first direct update.
- Preserve release validation against the legacy package allowlist so users can press Update Now and move directly to the latest retained release.

## 1.87.1

- Restore Publisher updates from CMS 1.87.0 and earlier by placing the required MIT license notice under the legacy-compatible `docs` package root, while teaching the installed updater to accept the canonical root `LICENSE` path in future artifacts.
- Validate release ZIP contents against the legacy updater allowlist so a package cannot be published successfully and then be rejected before its new runtime is applied.

## 1.87.0

- Add PHP 8.3 and Laravel 12.55+ support alongside Laravel 13, backed by framework-specific Testbench dependencies, clean consumer and resolution-floor checks, and a PHP 8.3 CI matrix for both supported Laravel majors.
- Replace the only PHP 8.4-only runtime function with an equivalent PHP 8.3-compatible path-segment safety check while preserving plugin asset traversal and dotfile rejection.

## 1.86.11

- Include the MIT license in Publisher update artifacts and make release preparation fail if either the package manifest or license is absent from the generated ZIP.

## 1.86.10

- Serve existing-block editor fragments through a focused controller path
  before the full slot list, picker, delete metadata, locale status, expanded
  tree, and page-return state are prepared.
- Render block editor Cancel and close controls as modal buttons instead of
  fallback links, making dismissal local and immediate without relying on
  default-navigation suppression.

## 1.86.9

- Open Page and Shared Slot block edit modals through a focused HTML fragment
  request instead of reloading and re-rendering the complete block tree, while
  preserving the normal edit URL as a no-JavaScript and failed-request fallback.
- Close block editor modals without following their fallback Cancel or close
  links after the URL is cleaned with browser history, eliminating the hidden
  full-page reload that made dismissal feel delayed.

## 1.86.8

- Localize the shared admin form-action and destructive-confirmation defaults
  through each operator's resolved admin locale, preventing English Save,
  Cancel, and Delete labels from leaking into translated screens when a caller
  relies on the component defaults.
- Extend the strict admin translation audit to shared admin Blade components,
  and distinguish internal report labels and CSS font-stack values from
  user-facing hard-coded copy so this class of regression is caught by CI.

## 1.86.7

- Replace name-only Navigation Item and Sidebar Navigation icon dropdowns with
  the shared visual, searchable icon picker; treat catalog contexts as
  suggestions instead of allowlists so every active icon remains selectable in
  content and navigation fields while inactive or unknown icons stay rejected.
- Keep Block Editor and Navigation Item modal footers outside their scrollable
  bodies, with shared form actions able to submit an explicitly associated
  modal-body form, so header, body, and footer retain the WebBlocks UI modal
  structure.

## 1.86.6

- Speed up page and Shared Slot block editors by hydrating their nested block
  tree from the already-loaded flat collection instead of recursively querying
  the same descendants, and load the Media Library only for block types whose
  editor can select media.
- Close block edit modals immediately without reloading the slot editor; normal
  links and form redirects remain available as progressive-enhancement
  fallbacks, and saving still captures the required page or Shared Slot
  revision before returning to the now-lighter editor.

## 1.86.5

- Add Default, Small, Large, and Extra Large icon sizing to the shared icon
  picker and public icon-enabled blocks, backed by safe WebBlocks UI classes and
  the browser-admin and Internal Content API contracts.
- Hide Badge Tone and use an icon-only modal title for Card Header, which does
  not own badge copy and therefore cannot render a badge tone.

## 1.86.4

- Preserve and render every child of a Grid when alternating media/text sections
  are enabled, instead of replacing the source collection before it is reordered.
- Show CMS API token copy success or failure feedback beside the copy button that
  triggered it, with independent feedback timing for each token field.

## 1.86.3

- Make every CTA Variant choice visibly distinct instead of letting the shared
  Promo background override Muted and Accent while Soft duplicated Muted.
- Carry the selected CTA surface colour into background-image overlays so the
  variant remains apparent with media, and explain in the localized editor
  help that Variant changes presentation rather than the image or copy.

## 1.86.2

- Upgrade the bundled WebBlocks UI runtime to 2.27.2 so Background Media remains visible on CTA and Hero promo blocks instead of being reset by the promo gradient shorthand. Section, Card, Content Header, overlay strengths, background positions, and ordinary media-free promos retain their existing behavior.

## 1.86.1

- Expose immutable Embedded Application ZIP installation through the Internal
  Content API with `applications.write`, multipart upload validation, refreshed
  application metadata, and structured package errors.
- Publish the version-increment, ZIP-upload, and automatic entry activation
  workflow in OpenAPI, the AI Guide, and operator documentation so automated
  site maintainers can migrate complete games without browser-admin access.

## 1.86.0

- Add immutable, site-scoped ZIP releases for complete Embedded Applications,
  including nested scripts, styles, images, audio, fonts, data, and locale files.
- Serve versioned application packages through a CMS-controlled public route
  with anonymous CORS, cross-origin resource policy, strict CSP, immutable asset
  caching, and the existing opaque-origin iframe sandbox.
- Reject unsafe or ambiguous archive paths, server-executable files, excessive
  file counts and expanded sizes, missing root entries, and attempts to replace
  an installed application version.
- Keep application packages inside the generic site asset boundary so backups
  and site transfers remain portable without placing any host path or domain in
  CMS core.

## 1.85.2

- Let opaque-origin managed Embedded Application iframes load scripts, styles,
  images, fonts, media, and connections only from the current registered site
  origin while retaining the `allow-scripts` sandbox without same-origin
  authority.
- Permit managed entry documents to use a same-site `<base>` URL so relative
  game assets resolve to their host-owned packages instead of broken paths
  beneath `/webblocks-applications/`.

## 1.85.1

- Publish the existing checksum-protected Embedded Application `html/index.html`
  read/write contract in OpenAPI and the AI guide so API clients can update
  managed iframe entry documents without using the browser admin.
- Document the stable `/webblocks-applications/{application}/index.html` public
  path, HTML filename restriction, automatic iframe activation, and revision
  safety alongside the existing application CSS and JavaScript asset workflow.

## 1.85.0

- Add an explicit framing strategy to the AI design-direction contract so open, restrained, framed, and dense UI compositions are deliberate art-direction choices.
- Require a semantic or interaction-boundary justification for non-entity framed surfaces; visual section separation alone no longer qualifies, and open composition tools are preferred for heroes, CTA bands, stats, editorial splits, and navigation/footer groups.
- Make the canonical Editorial Split Hero structurally open with an asymmetric Grid, copy Stack, action Cluster, and foreground Image while retaining bounded Cards for independently identifiable entities.
- Keep existing published pages and legacy Hero/CTA renderer behavior unchanged; the new guidance applies only to newly generated or AI-redesigned content and adds no migration or persisted schema field.

## 1.84.1

- Republish the design-direction contract, unframed content defaults, responsive Split behavior, asymmetric Grid ratios, full-bleed Hero, and controlled Section flow features under a fresh immutable source reference after the retired `1.84.0` version collided with Packagist history.

## 1.84.0

- Add a machine-readable design-direction contract and canonical composition fixtures so AI-authored pages choose an explicit visual character, vary section rhythm, and justify card collections before selecting blocks.
- Make new Columns compositions unframed by default, add matching editor guidance, and replace card-heavy starter sections with plain Columns while preserving existing published content.
- Add responsive Split stacking, asymmetric two-column Grid ratios, an unframed full-bleed Hero, and controlled Section offset/overlap flows to both the operator panel and Internal Content API.
- Keep the new composition modifiers responsive and backward compatible: legacy blocks retain their current presentation, invalid setting combinations are normalized, and overlap effects return to normal document flow on small screens.

## 1.83.4

- Improve package discovery with clearer Laravel-native positioning, a visible Composer install command, and links to the live public demo and core documentation.
- Make Composer installation into a Laravel host the canonical onboarding path, while separating legacy source-maintained installs from package development and contributing.

## 1.83.3

- Restore the Dashboard Page Views graph by giving its hidden semantic data table the required localized column headings used by the WebBlocks UI chart reader.

## 1.83.2

- Keep the Page Views chart on Visitor Reports and add a graph-only seven-day copy to the top of the Dashboard, without the values table, comparison text, or information controls.
- Limit the Dashboard's Recent Pages and Recent Media lists to three entries each.

## 1.83.1

- Replace the low-visibility Visitor Summary table at the bottom of the Dashboard with a focused Page Views KPI card at the top, while preserving visitor-report permissions, site scope, and the existing seven-day reporting window.

## 1.83.0

- Publish host-resolved XML sitemaps containing only canonical, indexable pages, with locale alternates and automatic sitemap indexes for large sites.
- Serve a site-aware `robots.txt` sitemap declaration and invalidate cached sitemap output when page publication, paths, locales, or domains change.
- Track whether operator-facing documentation is covered by the website docs workflow, with regression checks that keep coverage metadata current.

## 1.82.0

- Let plugins declare secure, site-aware content sources whose fields operators can bind to core blocks without embedding host-specific application knowledge in CMS core.
- Render collection-backed block templates with query controls and pagination, including nested layouts and locale-aware public output.
- Expose authorized content-source discovery, resource browsing, schema, and option endpoints through the Internal Content API, while enforcing each source's access policy.
- Add localized source-binding controls to the block editor, hide unavailable source controls, and document the plugin declaration, runtime, authoring, and security contracts.
- Preserve configured local ports when resolving generated page routes.

## 1.81.2

- Localize the Visitor Reports page-view chart, chart values, accessibility guidance, and Report Info modal in German, Spanish, French, and Italian instead of falling back to English.
- Keep every Visitor Insights translation catalog aligned across all six supported admin languages with regression coverage.

## 1.81.1

- Document how local submission protection combines signed render proofs, privacy-preserving reputation, burst detection, and operator feedback across native and compatible plugin forms.
- Clarify the integration contract, configuration, diagnostics, retention boundaries, and operational guidance for Contact Forms, comments, ratings, and plugin-owned public submissions.

## 1.81.0

- Detect rotating-source campaigns with site-scoped sender and network-prefix bursts shared by Contact Form, comments, and compatible plugin forms.
- Keep e-mail addresses and IP addresses out of protection storage: frequency keys use keyed hashes, and network pressure is reduced to IPv4 `/24` or IPv6 `/64` prefixes before hashing.
- Add content-free daily allow, quarantine, and spam totals and show the rolling 30-day result in Contact Messages and compatible plugin inboxes.
- Let operators tune sender and network windows and thresholds locally without a CAPTCHA, external service, daemon, or optional module.

## 1.80.0

- Learn site-scoped local spam reputation from operator status changes: marking a Contact Message or compatible plugin submission as spam raises risk for later copies, while restoring it to a legitimate workflow status records a false-positive correction.
- Persist only keyed exact hashes, 64-bit similarity fingerprints, counters, and timestamps in the new submission-fingerprint table; submitted content remains in its owning Contact Message or plugin record.
- Detect near-duplicate campaigns with a bounded local SimHash comparison, catching small wording changes and sender rotation without an external service.
- Keep feedback isolated per site, expire similarity influence after 90 days, cap each comparison to the 200 most recent fingerprints, and use atomic upserts and increments for concurrent submissions.
- Let install operators tune the similarity distance alongside the existing local submission thresholds and frequency windows.

## 1.79.0

- Add a local, plugin-facing public submission protection service that combines content, timing, repeated-content, source-burst, and form-burst signals without a CAPTCHA, external API, daemon, or optional runtime dependency.
- Classify visitor submissions as allowed, quarantined, or spam; retain suspicious Contact Form messages for review while suppressing their email notifications.
- Replace the client-controlled Contact Form and comment timestamps with form-bound HMAC-signed rendering proofs, and fail closed when proof or honeypot metadata is missing, altered, or replayed against another form.
- Share site-scoped abuse counters across native forms and compatible plugins while storing only keyed hashes in the configured Laravel cache.
- Publish configurable quarantine/spam thresholds and frequency windows, and document the integration contract for visitor-facing form plugins.

## 1.78.25

- Upgrade the bundled WebBlocks UI runtime to `v2.27.1`, keeping an open mobile navigation drawer attached below its sticky or fixed navbar while the page scrolls.
- Constrain tall mobile navigation drawers to the remaining viewport and let them scroll internally, while preserving normal document flow for static navbars.

## 1.78.24

- Give Site admins an assigned-site Dashboard, Sites index, Visitor Reports, Contact Messages, and Engagement navigation while keeping every query constrained to their live site assignments.
- Make assigned-site settings discoverable to Editors as a read-only surface, retain Site admin settings writes, and keep site creation, domains, cloning, deletion, transfer, schema, plugin, and maintenance controls exclusive to Super admins.
- Enforce explicit Site admin-or-higher abilities on visitor analytics, contact-message operations, and engagement moderation routes so hidden navigation can never grant Editors direct URL access.

## 1.78.23

- Fix locale-aware public navigation active states by comparing the current request path with the final rendered link path, preserving exact, section, root, trailing-slash, and query-string behavior while opening parent sidebar groups for active localized children.
- Share active-path matching across navbar, menu-backed sidebar, and manual sidebar navigation renderers, including localized `current-page` routes and page-identity matching.

## 1.78.22

- Let plugins explicitly grant individual admin permissions to `site_admin` or `editor` roles while preserving the secure Super Admin-only default and requiring plugins to enforce assigned-site boundaries separately.
- Load role grants from uploaded plugin manifests and expose them through plugin permission metadata, so provider-backed and manifest-only plugins share the same authorization contract.

## 1.78.21

- Complete the German, Turkish, Spanish, Italian, and French admin catalogues so every English CMS admin key has a localized counterpart instead of silently falling back to English.
- Move dynamic media, asset-picker, block-builder, item-builder, tree, and gallery labels out of Blade and JavaScript literals and into the locale catalogue, including accessible modal close labels.
- Add full-catalogue key and placeholder parity coverage across all six supported admin locales, plus a regression guard against English JavaScript UI fallbacks.

## 1.78.20

- Apply the operator's selected admin locale to authenticated CMS and plugin routes, so plugin views using Laravel's standard translation helper stay in the same language as the CMS shell.
- Require uploaded and catalog-updated plugins to mirror every English translation catalogue across all six CMS admin locales: English, German, Turkish, Spanish, Italian, and French.
- Document the plugin admin localization and translated sidebar menu-key contracts.

## 1.78.19

- Restore CSS and JavaScript override saving from the standalone Site Assets
  screen by keeping each editor, checksum guard, and submit action in its own
  complete form.
- Align the site selector with the shared labelled admin listing-filter
  standard, and compact each asset card by showing its canonical path once and
  moving file size or creation status into the header.

## 1.78.18

- Add an accessible publish/draft switch to every block row in the page and
  Shared Slot editors. Status changes save in place with localized toast
  feedback, roll back visually on failure, retain a no-JavaScript form
  fallback, and capture the appropriate page or Shared Slot version.
- Make the existing block move-up and move-down controls reorder in place with
  the same dependency-free JavaScript and guarded persistence used by drag and
  drop, while retaining their normal form-submit fallback.

## 1.78.17

- Updated the embedded Publisher Client to 1.1.11. Package-scoped updates now
  explicitly synchronize Composer's generated `installed.php` runtime registry
  because `composer dump-autoload` does not rewrite that file.
- Runtime metadata repair remains fail-closed when the target package entry is
  missing and re-reads the repaired file before accepting the update.

## 1.78.16

- Read Composer package requirements from the current on-disk
  `vendor/composer/installed.json` registry before falling back to Composer's
  process-local `InstalledVersions` cache. Plugin Health now reflects
  package-scoped updates even when the host uses long-running PHP workers.
- Updated the embedded Publisher Client to 1.1.8 so the update request also
  reloads Composer's process-local installed-package registry after repair.

## 1.78.15

- Published the follow-up Composer metadata repair release so installations
  running Publisher Client 1.1.7 execute the shared package-version
  synchronization and replace stale CMS entries in generated `installed.php`.

## 1.78.14

- Updated the embedded Publisher Client to 1.1.7. Package-scoped CMS updates
  now synchronize Composer's lock and installed-version metadata with the
  newly applied CMS version, regenerate `installed.php`, verify the runtime
  registry, and restore the previous metadata if the update later fails.

## 1.78.13

- Distinguish Composer package requirements such as `fklavyenet/quiztem` from CMS plugin handles in plugin health checks, and validate their installed versions through Composer's runtime package metadata instead of incorrectly reporting them as missing plugins.

## 1.78.12

- Republish a Plugin Catalog package's public assets immediately after an update without loading the replacement provider into the old request, invalidate the manifest-backed plugin and asset registries, and retain versioned asset URLs so browsers cannot reuse the previous release's CSS or JavaScript.
- Replace published plugin asset trees through a staged directory swap, preserving the previous working copy if publication fails and removing files that the replacement release no longer ships.
- Cover a QuizTem-style `0.2.11` to `0.2.12` update by verifying that the replacement CSS selector is present in both the document-root copy and the versioned public HTTP response.

## 1.78.11

- Clear compiled Blade views after a Plugin Catalog update replaces an installed plugin, preventing stale plugin templates from surviving across requests while still deferring runtime registry rebuilding to the next request.

## 1.78.10

- Adopt WebBlocks UI 2.27.0 and its native `wb-file`, `wb-color`, and `wb-range` form primitives.
- Use `wb-file` for CMS upload controls and `wb-color` for the existing brand colour picker while preserving browser-native picker, filename, keyboard, and form behavior.

## 1.78.9

- Serve installed plugin assets through a guarded Laravel fallback when the preferred document-root copy is unavailable, while retaining extension, traversal, dotfile and symlink protections.
- Count a plugin asset as published only after its document-root copy succeeds, so permission and filesystem failures no longer report false success.

## 1.78.8

- Adopt WebBlocks UI 2.26.4, whose canonical build and validation flow removes Node and Playwright tooling while preserving the dependency-free Chart runtime and intrinsic table key columns.

## 1.78.7

- Keep every WebBlocks card's content inside its canonical body region, restore disclosure chevrons on card accordions, and adopt WebBlocks UI 2.26.3 for intrinsic-width key columns in semantic tables without fixed percentages or truncated labels.

## 1.78.6

- Clear co-installed products' artifact content-scan patterns and exclusions when entering a CMS update operation, preventing valid CMS namespaces and configuration files from being rejected as foreign host-runtime references.

## 1.78.5

- Preserve another co-installed product's active Publisher Client configuration during CMS provider boot, while continuing to restore CMS-owned values at every CMS update operation. This lets older co-installed packages reach their own update screen and upgrade to operation-boundary isolation without a bootstrap configuration collision.

## 1.78.4

- Restore all CMS-owned Publisher Client runtime values at each update operation boundary, including the server, workspace, package target, version resolver, and lock, so co-installed update clients cannot leak application-global configuration into CMS services.
- Document the Laravel configuration boundary for hosts that install more than one package with an embedded update client.

## 1.78.3

- Isolate the CMS update runtime from co-installed products that use embedded Publisher clients, preventing another package's configuration from being injected into CMS update services.

## 1.78.2

- Repair legacy system-update history tables during package updates and keep the Updates screen available before that repair completes.
- Simplify the Visitor Reports chart card with concise comparison copy and actions, omit redundant daily and single-series labels, and show localized day labels on the axis while retaining full dates in the accessible values table.

## 1.78.0

- Adopt WebBlocks UI 2.26.0 and its dependency-free Chart component for Visitor Reports, using the existing chart-values modal table as the data source.
- Add responsive, themed charts with keyboard, mouse and touch value readouts; remove the CMS-specific SVG renderer, coordinate calculation and chart CSS. Visitor collection and privacy behavior are unchanged.

## 1.77.1

- Align Visitor Reports with labelled UI filter fields, place summary metrics before the chart, and move chart values and report information into standard WebBlocks UI modals. Keep actionable retention notices visible and correct the daily chart caption.

## 1.77.0

- Add visitor charts, equal-length period comparisons, measurement coverage and tracking status using existing records without additional visitor identifiers or public tracking code.
- Add page detail modals with aggregate device/referrer reports and suppression of small breakdown groups.
- Add scheduled visitor retention with atomic daily rollups, configurable detail/total lifetimes, preview support, and explicit notices for periods whose detail has expired.
- Enable visitor cleanup by default through the host scheduler: retain detail for 90 days and daily totals for 400 days. Existing installations apply this policy after updating; configure `CMS_VISITOR_CLEANUP_ENABLED=false` to pause cleanup and use `visitors:cleanup --dry-run` to preview it.

## 1.76.10

- Adopt WebBlocks UI 2.25.2 so filter actions stay beside fields when their full group fits and move together only when space runs out. Both single Apply and Apply + Clear Filters states are covered.

## 1.76.9

- Adopt WebBlocks UI 2.25.1 so Apply and Clear Filters share a full-width, end-aligned action row instead of wrapping inside one filter column.

## 1.76.8

- Adopt WebBlocks UI 2.25.0 labelled filter grids across shared admin listings, keeping label spacing compact, wrapped rows distinct, and actions aligned with controls.

- Omit the unused language icon from code-only language switchers in the admin navbar and public header actions instead of relying on CSS to hide it.

## 1.76.7

- Restore the embedded Publisher Client version in System Updates release details by adding it to the CMS-owned update client that actually feeds the live screen.
- Render release-detail group labels such as Highlights and Technical notes as distinct headings in both available-update and up-to-date states.
- Keep version-only changelog rows compact instead of creating empty expandable details solely for the update-engine note.

## 1.76.6

- Align Personal AI Token Network Controls with the standard CMS field layout, removing the browser-native fieldset and legend border from both create and edit forms.
- Add a complete Personal AI Tokens reference and user guide covering Personal versus System tokens, live role and site boundaries, lifecycle operations, network controls, reverse proxies, API errors, and safe AI connection practices.
- Update README, security, permissions, API discovery, Internal Content API, and AI page-building documentation so user-delegated access and installation-level automation are described consistently.

## 1.76.5

- Add optional exact IPv4/IPv6 and CIDR network allowlists to personal AI tokens, enforced alongside the owner's live CMS permissions.
- Add configurable per-token ceilings of 30, 60, 120, or 300 requests per minute with stable `429` responses and `Retry-After` guidance.
- Publish personal-token network constraints through authenticated API discovery and provide a copy-ready AI setup prompt with the one-time token details.
- Preserve unrestricted-network behavior for existing tokens, default legacy tokens to 60 requests per minute, and document the new controls with localized validation feedback.

## 1.76.4

- Let users edit the name, allowed sites, delegated capabilities, and renewed expiry of their own personal AI tokens without revealing or replacing the token secret.
- Show each personal token's ten most recent API requests with authorization outcome, route, required capability, timestamp, client IP, and user agent.
- Distinguish expired tokens from active tokens and enforce personal-token ownership before validating an update request.

## 1.76.3

- Enforce delegated users' live page-workflow authority for personal-token content writes and prevent personal tokens from changing the installation-wide locale catalogue.
- Require an explicit allowed site for personal-token navigation discovery and consistently accept `site_id` as a site selector.
- Scope engagement records, engagement aggregates, and Media Library folder counts to the personal token's current site access, while recording the delegated user as the moderation actor.

## 1.76.2

- Align Personal AI Tokens with the system API Tokens experience through a full-width card flow, API discovery quick start, grouped capability selectors, selection counts, standard token table, pagination, and copy-ready token setup details.
- Preserve personal-token site scope and expiry controls while presenting them with the same WebBlocks UI patterns used by install-level service tokens.

## 1.76.1

- Fix the Profile and Personal AI Tokens page-header actions to use the shared HTML action contract, preventing an array-to-string rendering exception after upgrading to 1.76.0.

## 1.76.0

- Add personal AI API tokens for editors, site admins, and super admins under Profile, with explicit site scopes, capability selection, expiry, revocation, and one-time secret display.
- Evaluate personal tokens against their owner’s live active status, role, and current site assignments on every request so delegated AI access can never outlive or exceed the user’s CMS access.
- Scope API site, page, block, navigation, Shared Slot, and Media Library discovery to the delegated user, preserve the user as the audit actor, and keep system, backup, maintenance, plugin, application, domain, and executable asset authority out of personal tokens.
- Keep existing super-admin-managed System API tokens as a separate service-token surface for trusted install-level automation.

## 1.75.19

- Establish the canonical WebBlocks CMS product name, official slogan, and package description in source and public documentation.
- Use “A modern block-based CMS.” throughout the package-owned admin and authentication surfaces.
- Describe the package as content operations across multiple sites and locales without making Laravel part of the primary brand line.

## 1.75.18

- Repair a missing host-public WebBlocks UI runtime from a freshly swapped CMS package when the updater launches its first post-apply Artisan process.
- Keep the normal Client post-apply asset synchronization while adding a compatibility bridge for updates initiated by the already-loaded 1.75.16/1.75.17 runtime.

## 1.75.17

- Synchronize package-owned `public/cms` assets into the host public directory after Publisher Client package updates, ensuring a newly pinned WebBlocks UI runtime is immediately available at the URLs rendered by CMS layouts.
- Cover the embedded Client post-apply asset publication path so future UI version bumps cannot finish successfully with missing browser assets.

## 1.75.16

- Show the embedded Publisher Client version and visually distinguish release-detail section headings on System Updates.
- Pin WebBlocks UI `v2.24.4` and use its canonical palette-icon plus chevron theme switcher in the admin navbar.

## 1.75.15

- Exclude nested dot-segment placeholders such as `.gitkeep` from CMS update ZIPs.
- Validate every path segment—not only the top-level root—against the hidden-path rule before an artefact can be signed or published.

## 1.75.14

- Restrict CMS update ZIPs to the exact package-runtime allowlist, excluding repository documentation that is valid in source distributions but not installable runtime content.
- Add a release-time ZIP inspection gate that rejects every hidden or non-allowlisted entry before signing and publishing.

## 1.75.13

- Exclude the development-only embedded Client manifest from CMS distribution and update ZIPs so package validation never rejects it as a hidden path.
- Synchronize the embedded Client runtime with the latest self-compatible denylist implementation.

## 1.75.12

- Synchronize the embedded Publisher Client transition hardening, including safe exception loading before post-apply dependency changes and configurable generated-source content-scan exclusions.

## 1.75.11

- Embed the shared Publisher Client runtime directly in the public CMS package, removing the private Composer repository requirement for CMS consumers.
- Route System Updates through the shared update engine while preserving CMS-owned full backups, run history, installed-version storage, post-apply maintenance, and the existing update interface.
- Add a deterministic source manifest and documented synchronization workflow so the embedded runtime remains aligned with the private canonical Client.

## 1.75.10

- Move the Site export page picker and every remaining CMS-authored inline JavaScript runtime into cacheable, page-scoped package assets across Navigation, Backups, System Updates, Site Imports, and public privacy-consent synchronization.
- Replace inline listing-filter event handlers with data-driven admin-core behavior and move all remaining admin-view style attributes, including the Site export table rules, into package CSS or data-driven page assets.
- Add a repository-wide Blade guard that rejects inline executable scripts and DOM event attributes before they can ship again.

## 1.75.9

- Serve the pinned WebBlocks UI `v2.24.3` CSS, icon CSS, JavaScript, and icon catalog from versioned package-local paths across admin, guest, public, and error layouts, removing the browser runtime dependency on jsDelivr.
- Add a unified UI vendoring command, upstream license, deterministic SHA-256/size manifest, and release verification gate for missing, modified, mismatched, or externally dependent UI artifacts.
- Replace stale UI runtime directories during package updates while keeping WebBlocks UI source compilation and the separate UI Manager CDN publishing workflow outside CMS core.

## 1.75.8

- Replace the vendored SortableJS navigation dependency with a CMS-owned vanilla JavaScript tree sorter that preserves automatic persistence, three-level and group-parent guards, touch/pointer movement, rollback after failed saves, and ordered save queuing.
- Add keyboard navigation ordering through the focused drag handle: Up/Down reorders siblings, Right nests beneath the preceding group, and Left moves an item out one level.
- Remove the third-party SortableJS runtime and license files from the release package; this release deliberately leaves the separately pinned WebBlocks UI CDN migration for the next step.

## 1.75.7

- Pin remote-media downloads to the public IP address that passed validation, closing the DNS-rebinding gap while retaining per-redirect validation, download limits, and the existing media allowlist.
- Isolate managed Embedded Application frames from the CMS origin by removing same-origin authority and applying restrictive CSP/referrer headers to their HTML entries.
- Apply the Internal Content API rate limit to the legacy `/admin-api` compatibility prefix and serve the pinned SortableJS navigation dependency from the package with its upstream license instead of executing CDN-hosted admin code.

## 1.75.6

- Move admin password visibility, listing filters, pagination layout, slot-source selection, and Media view/folder states onto the WebBlocks UI primitives already loaded by the panel.
- Remove the superseded password script and obsolete Updates/admin styling, reducing the CMS-owned admin frontend by more than 450 lines without changing CMS workflows or stored values.

## 1.75.5

- Pin WebBlocks UI `v2.24.3`, whose documented tabs contract owns panel visibility, accessibility state and keyboard state after activation.
- Remove the page-builder block picker's duplicate panel visibility synchronization while retaining its domain-only active-tab field mapping.

## 1.75.4

- Pin WebBlocks UI `v2.24.1` and move admin and public sidebar navigation groups onto its canonical `data-wb-nav-group` container contract.
- Remove the CMS-owned navigation-group click handler and obsolete toggle marker so WebBlocks UI alone owns open/close state, accessibility synchronization and interaction events.

## 1.75.3

- Plugin update confirmations now link directly to the release's full changelog when the catalog provides a safe details URL, so operators are never left with an unresolvable `See CHANGELOG.md` instruction.
- Keep the release summary and highlights in the modal while opening full notes in a separate, protected tab.

## 1.75.2

- Defer the entire plugin runtime refresh until the redirected request after a catalog update. This prevents old in-memory manifest, health and asset classes from being combined with the replacement package and turning an otherwise successful update into a 500 response.

## 1.75.1

- Show safe catalog release summaries, highlights, or notes in plugin update confirmation modals, with an explicit fallback when a release has no notes.
- Defer replacement plugin route registration until the redirected request after a catalog update, avoiding old-provider/new-route class mismatches in the successful update request.

## 1.75.0

- Remove the Support menu, provider client, ticket screens, connection storage and protocol contract from CMS core. Provider-backed support is now owned by the optional WebBlocks Support catalog plugin.

## 1.74.2

- Accept a same-origin HTTPS activation page carrying its short user code in the query string while retaining public-host, credential, fragment and provider-origin protections, so Workbench activation responses are no longer rejected before they can be saved.

## 1.74.1

- Repair the package-owned support connection table at the activation write boundary when a host update skipped package migrations, so public installations can connect a compatible support provider without terminal access.

## 1.74.0

- Replace the unused manually provisioned Workbench token with WebBlocks Support Protocol 1.0: system operators can connect Workbench or an agency-owned compatible HTTPS provider, complete provider-owned purchase/activation, and receive a per-installation credential encrypted at rest. Ticket reporters remain isolated by the generated installation and user references.
- Publish the provider discovery, activation, ticket and revocation contract in the 1.74.0 release artifact; support credentials never appear in the browser, logs or site exports.

## 1.73.8

- Present Dashboard Overview and Visitor Summary values as ordered WebBlocks UI tables, preserving label, value, and supporting-detail hierarchy without metric-card styling.
- Resolve Publisher credentials from the project-family `publish.env` file by default, keeping release secrets outside the package checkout while retaining the explicit `WEBBLOCKS_RELEASE_ENV_FILE` override.

## 1.73.7

- Make operator-authored internal links follow the active public locale across Button, Card, Card Grid, Column Item, Contact Info, Link List Item, Showcase List, Stat Card, Navbar Brand, Sidebar Brand, and Sidebar Nav Item blocks, using the same translated-page resolver already used by Button Link while preserving external URLs, unresolved paths, query strings, fragments, and stored admin/API values.
- Remove the need for per-site JavaScript path tables on multilingual content cards: a Turkish render of a card stored with `/products` now links directly to that page's translated path such as `/tr/urunler` in the server-rendered HTML.

## 1.73.6

- Move site CSS and JavaScript Assets out of the crowded Site Settings tab strip into a dedicated, site-selectable sidebar destination immediately after Media while preserving site-scoped visibility, mutation permissions, checksum guards, and revision snapshots.
- Place the Help sidebar group after Maintenance for system operators while retaining Documentation, Support, and System Information together.

## 1.73.5

- Add a localized Help sidebar group with locale-aware links to the six-language CMS documentation site, move Support beneath it, and give system operators a non-sensitive System Information table.
- Credit fklavye.net in the fixed admin sidebar footer while keeping WebBlocks CMS product identity and version visible.

## 1.73.4

- Delete a technical staged-update page atomically after successful promotion while retaining the published source page's pre/post-promote safety versions, so API-authored site updates no longer accumulate archived staged pages.
- Add a narrowly scoped `content.apply` discard action for abandoned active staged drafts and a guarded `webblocks:staged-updates:prune` command for previewing or removing legacy promoted/archived staged pages.

## 1.73.3

- Name a fresh installation's first site after its normalized `APP_URL` host instead of the opaque "Default Site", while keeping an explicit `--site-name` or `WEBBLOCKS_CMS_DEFAULT_SITE_NAME` authoritative and retaining the stable `default` handle.

## 1.73.2

- Present every Contact Message detail card as a consistent WebBlocks UI label/value table, including the visitor Message field beside its message body instead of as a detached heading above it.

## 1.73.1

- Keep Health badges as non-interactive status indicators and move the health-check modal trigger into the standard Actions column with a dedicated activity icon.

## 1.73.0

- Extend plugin health reports with backward-compatible individual checks, including a shared status, name and detail contract.
- Make the Health status in the Plugins list open a WebBlocks UI details modal and render the same checks as a table in each plugin's Health card.

## 1.72.9

- Fix plugin admin breadcrumbs and sidebar active states so each menu route family selects its own item, views without an explicit layout title fall back to that active item, and repeated group/current labels are collapsed.

## 1.72.8

- Keep every enabled plugin settings surface one click away by adding a standard Settings entry to the plugin's own sidebar group when its definition does not already declare one. Existing explicit entries retain their label, permission, icon and order.
- Render the System Plugin detail Capabilities card as a compact WebBlocks UI table instead of a loose four-column grid.

This file is a recent rolling changelog for WebBlocks CMS and keeps only the latest release notes. Older release notes are archived under docs/releases/.

## 1.72.7

- Let plugin public renderers safely read null, JSON, or array block settings through the public `Block::decodedSettings()` contract, fixing HTTP 500 responses when rendering or previewing API-authored Appointments Form blocks.

## 1.72.6

- Put the missing plugin-translation-table repair in the package update-migration path so System Update runs it without touching an unbaselined host application's migrations.

## 1.72.5

- Persist plugin-owned translated fields when a block is created through either the direct draft page-slot endpoint or Shared Slot authoring, matching the Content Apply writer contract.
- Repair existing installations whose plugin translation table is missing, and cover direct `201` creation plus Content Apply round trips for the WebBlocks Appointments Form translated fields.

## 1.72.4

- Allow enabled plugin block types such as WebBlocks Appointments Form to pass the same Content API validate/apply workflow as core blocks, including plugin-owned translated fields and staged-page replacement.
- Publish the runtime plugin authoring contract through `content-contract`, preserve manifest `translated_fields` metadata, include plugin translation storage in fresh installs, and return the stable `content_apply_write_failed` code when an unexpected transactional write still fails.

## 1.72.3

- Apply the explicit WebBlocks UI `wb-sticky` utility whenever a Navbar block uses sticky mode, so the selected behavior survives more-specific site slot styling in both direct and promoted header render paths.
- Document the planned Plugin Catalog update-transparency and shared plugin-identity contracts, including safe release metadata, legacy fallbacks, generic host boundaries, and acceptance criteria.

## 1.72.2

- Keep a sticky navbar attached to the viewport when its public header slot also contains an announcement or other root blocks by promoting the navbar into its own ordered render unit outside the short header wrapper.
- Preserve the existing lone-navbar promotion path and render mobile drawer markup immediately after the promoted navbar in both single-block and mixed-header layouts.

## 1.72.1

- Make Rating headings and supporting text locale-aware through normal block text translations while retaining legacy `settings.title` rendering as a compatibility fallback.
- Correct Turkish Rating and Comments public copy, validation feedback, and submission confirmations with proper Turkish characters and natural wording.

## 1.72.0

- Replace opaque Page Revision rows and one-click restores with a clear Version History review workflow that compares the current page with the selected saved version and reports restore scope and missing references before any write.
- Add private restore candidates: prepare the selected version as a draft, preview its rendered result, then explicitly apply or discard it while the current page remains unchanged until approval.
- Reject stale candidates when the current page changes after preview, retain pre/post-restore safety versions, hide technical candidates from page lists and exports, and expose the same guarded review workflow through the documented Internal Content API.

## 1.71.0

- Replace the narrow System Settings backup-cleanup tab with a dedicated **Maintenance → Cleanup** workspace that combines retention settings, non-destructive previews, and guarded category-specific cleanup actions.
- Add bounded retention and automatic post-write pruning for site CSS/JS and Embedded Application CSS/JS/HTML revisions, while always preserving both the configured minimum revision count and age window.
- Add safe cleanup previews and actions for obsolete generated Media variants and abandoned System Update or Plugin Catalog workspaces; original media, editorial revision history, transfer packages, manual backups, and uploaded backups remain protected.
- Add `system:cleanup` CLI previews/runs plus separately scoped `maintenance.read`, `maintenance.settings.write`, and destructive `maintenance.delete` Internal API capabilities and OpenAPI discovery.

## 1.70.1

- Put the guarded **Clean Up Now** action directly beside the automatic-cleanup status on the Backups screen, so operators can see eligible backup count, open the confirmation modal, and clean up without remembering the System Settings tab.
- Keep policy editing in System Settings while returning completed cleanup runs to the Backups history with the deleted count and freed space result.

## 1.70.0

- Add automatic cleanup for expired system-generated backups, with a dedicated System Settings tab, a non-destructive preview, protected latest pre-update restore points, and manual/uploaded/running backups excluded from cleanup.
- Run the cleanup policy after every successful System Update, with optional Laravel Scheduler and CLI execution for installations that also want time-based housekeeping between updates.
- Expose backup cleanup policy reads, writes, and destructive execution through separately scoped Internal API capabilities and document the admin, CLI, scheduler, update, and API workflows.

## 1.69.2

- Move CMS Mail diagnostics and test-email tools out of the System Settings page flow into dedicated WebBlocks modals opened from the Mail footer, keeping the mail configuration form focused and compact.
- Reopen the Send Test Email modal automatically after recipient validation or delivery errors so operators can correct and retry without losing context.

## 1.69.1

- Organize System Settings into focused General, Project Identity, Mail, Privacy, and Runtime Information tabs while keeping each settings section independently saved and returning operators to the relevant tab after actions or validation errors.
- Group detailed Visitor Reports into Acquisition, Journeys, Audience, Traffic, and Content tabs while keeping filters and summary metrics visible and preserving the selected report tab when filters are applied.
- Align the visitor message body with the Name, Email, and Subject rows in contact notification emails, and promote Send Test Email to a clear primary action.

## 1.69.0

- Add CMS-managed `index.html` entries for iframe Embedded Applications, resolved per request host through a stable application URL.
- Make Embedded Application contracts and executable files portable in site Export/Import, with explicit conflicts instead of overwriting installation-wide definitions.
- Include `public/site` in System Backup archives and restore it with rollback protection so application files and site presentation assets are recoverable.

## 1.68.0

- Add the missing system-admin file manager for site-scoped Embedded Application CSS and JavaScript assets.
- Link each saved Embedded Application to a site selector and file list with `.css`/`.js` upload, source editing, checksummed updates, revision-backed deletion, and standard WebBlocks modal actions.
- Keep executable files isolated under `/site/{site_handle}/applications/{application_handle}` and refuse deletion while the application definition still references the public path.

## 1.67.0

- Add a site-scoped Embedded Application Assets API for isolated CSS and JavaScript files under `/site/{site_handle}/applications/{application_handle}`.
- Protect creates, replacements, and deletes with safe basename/type validation, explicit application capabilities, optimistic checksums, and revision snapshots. Referenced files cannot be deleted until their registry path is removed.
- Document the asset-first workflow so application code no longer needs to be merged into global `site.css` and `site.js` files.

## 1.66.0

- Identify CMS-rendered public pages with a versionless `X-Powered-By: WebBlocks CMS` response header so technology catalogues can distinguish the CMS from sites that use WebBlocks UI alone.
- Keep the signal scoped to package-owned public page and search routes, with `WEBBLOCKS_CMS_SEND_POWERED_BY_HEADER=false` available for installations whose policy requires suppressing product identification.

## 1.65.1

- Give the Graphite public theme distinct light and dark palettes. The shared mode-cycle control now produces a visible Light/Dark/Auto change instead of updating its state while Graphite remains permanently dark.

## 1.65.0

- Add an optional whole-card URL and link target to the native Card block. Composable Cards render as one semantic, safely validated link while unlinked Cards remain articles.
- Add a Page List option that makes each generated card fully clickable without producing nested title links.
- Expose both behaviors through the admin forms and Internal Content API settings contract, with six-locale guidance and renderer coverage.

## 1.64.1

- Render the Embedded Application setting and delete dialogs through the admin layout's active `overlays` stack. In 1.64.0 both dialogs were pushed to an unused `modals` stack, so their trigger buttons had no modal target in the document.

## 1.64.0

- Replace the fixed stack of empty Application Block setting cards with a compact settings table on the Embedded Application form.
- Add and edit typed settings in a shared WebBlocks modal, cancel without changing the table, and remove rows through the standard icon action column. The database and Internal API settings contract remain unchanged.
- Ship the setting editor as a page-scoped CMS admin asset and document the interface and persistence boundary.

## 1.63.1

- Fix System Update installations returning HTTP 500 on Embedded Applications by shipping the required existing-install update migration, and include the same table in the consolidated fresh-install schema.
- Show `applications.read`, `applications.write`, and `applications.delete` in the API Token capability editor so operators can grant the registry permissions introduced in 1.63.0.

## 1.63.0

- Replace the Embedded Applications filesystem pilot with a system-admin database registry. Operators define every HTML entry, CSS/JavaScript asset, render option, supported context, and editor setting under System → Embedded Applications; no `application.json` upload or directory scan is used.
- Keep host application paths out of CMS core. Same-origin URL validation, stable unique handles, enabled state, and guarded deletion replace hard-coded roots such as a product-specific `/play-assets` directory.
- Add `applications.read`, `applications.write`, and destructive `applications.delete` API capabilities. Content validate/apply and direct block updates use the same database-backed settings validation as the admin editor.

## 1.62.0

- Add Embedded Applications as a first-class CMS capability. A trusted local HTML/CSS/JavaScript application can declare a versioned `application.json` manifest and be placed with the new Application Block without requiring a bespoke PHP plugin.
- Support inline mounts and controlled same-origin iframe applications inside the normal public layout. Application CSS and JavaScript load only on pages that use them and are deduplicated across repeated instances.
- Validate every application handle, local asset path, render mode, mount declaration, and instance setting before rendering. Missing files, path traversal, invalid manifests, and duplicate handles fail closed without exposing server filesystem paths.
- Add `applications.read` API discovery for registered definitions and their settings schemas. Content validate/apply and direct block updates use the same manifest-backed settings validation as the admin editor, while executable source and registry mutation remain outside the content API.
- Add Application Block administration and public fallback translations in English, Turkish, German, Spanish, French, and Italian, plus the Embedded Applications architecture and API documentation.

## 1.61.1

- Fix the System Plugins index and detail screens returning HTTP 500. The plugin requirements integration called a nonexistent `PluginRegistry::find()` method; it now uses the registry's canonical `get()` lookup and is covered through the same registry path used by the admin screens.

## 1.61.0

- Navbar Navigation now renders the active catalog icon configured on each navigation item in both the desktop navigation and mobile drawer. The visible label remains beside the icon by default, preserving ordinary navigation semantics and giving plugin-owned progressive enhancements a stable icon-and-label anatomy to adapt into a header utility.
- Pin WebBlocks UI 2.24.0, which supplies the numeric `wb-btn-badge` icon-action overlay and admits `shopping-cart` to the curated navigation icon catalog.

## 1.60.0

- Add first-class Stack and Split layout blocks backed only by shipped WebBlocks UI primitives. Stack owns vertical child rhythm; Split owns a two-sided row whose first child grows and whose second child stays content-sized.
- Make the distinction visible in the editor: the block catalog and forms explain when to use Stack, Split, Cluster, and nested Stack composition. Split accepts exactly two direct children; admin and Internal Content API authoring reject a third side.

## 1.59.1

- **A Columns, Feature Grid or Link List block can no longer lose its items on save.** Those three blocks author their children from a repeating list on the parent's own form, and the save step skips any row it cannot use. The sweep that follows read "skipped" as "the editor removed it" and deleted the block behind the row — and when no row survived, it deleted every child of that type at once. It now removes only what was actually taken off the list.
- The way to hit it was an item block type missing from the block catalog. Each row carries its type as a hidden field filled from the published catalog; an unpublished or missing `column_item`, `feature-item` or `link-list-item` row leaves that field empty on every row, so nothing survives and the whole list went. The save now stops with a message naming `php artisan webblocks:catalog-repair --all` instead of quietly emptying the block.
- Nothing changes for a healthy install: rows you delete are still deleted, and a row you take off the list is still a removal.

## 1.59.0

- **Hero and CTA buttons are ordinary blocks now.** Both forms carried Primary CTA and Secondary CTA fields, and filling them created two Button Link blocks underneath — which then appeared in the block tree, could be edited from their own form, and could be dragged somewhere else entirely. Two places owned the same button, so a button moved out of a Hero left the Hero's form still claiming it was there. The fields are gone. A Hero's buttons are the Button Link children you add to it from the block tree, the same way a Slider holds Slides, and there is no longer a second owner to disagree with.
- Nothing has to be migrated: the buttons on existing pages were already real Button Link blocks, and they keep rendering exactly as before. What changes is where you edit them — open the button itself rather than the Hero.
- **A button you added by hand now actually renders.** Hero and CTA looked for the link in the `url` column, but Button Link stores its link in settings and the admin form deliberately leaves that column empty. Only the two buttons the old CTA fields generated wrote both, so they worked and a button added through *Add child* silently rendered as nothing at all. Both renderers now read the link the block type actually owns.
- **The two-button limit is lifted.** The renderers cut the list at two, so a third button could be created and saved but never appeared on the page. Hero and CTA render every published button child that has a label and a link.
- The block picker offered `button` for a Hero child — an unpublished legacy type — while the CTA fields produced `button_link`. Adding a child by hand gave you a different block from the one the form made. Hero and CTA now accept `button_link`, with the legacy type still allowed for content that already uses it.
- Internal Content API callers can keep sending `primary_cta` and `secondary_cta`; they remain accepted as a shorthand that writes the first two button children. Declaring the buttons as explicit `children` is the canonical form and the only way to author more than two.

## 1.58.1

- **Documentation only.** No code changed in this release, and no install behaves differently after updating. The docs carry `cms_sync` frontmatter, so publishing is what gets the corrections onto the docs site.
- **`translatedFields()` is documented.** `1.58.0` shipped per-locale copy for plugin-declared blocks and the plugin system guide never mentioned it — a capability a plugin author could not find is as good as one that does not exist, and it is the same failure as a manifest key nothing reads. The new section leads with what opts a block in, because the risk is not missing the feature but assuming it applies: declaring is the switch, and undeclared fields stay shared, which is right for a recipient address or a service id.
- It also records the three things worth knowing before adopting it — translations become authoritative and the settings column stops carrying a copy, existing blocks migrate on their next write rather than losing their wording, and a locale with any row counts as translated so a blank field falls back instead of blanking the default — and that adoption is not obligatory.
- The appointments and forms plan documents are brought up to date with what has actually shipped. Both still described core gaps `0.4` and `0.6` as open, one still opened with "nothing here has shipped yet", and one still quoted a CMS floor three bumps out of date. Phase 0 is now recorded as closed end to end: every gap those plans opened is fixed in core **and** in use by the plugin that found it.

## 1.58.0

- **Plugin blocks can own translated copy.** `BlockTranslationRegistry` was a fixed `match` over core slugs, so a block declared by a plugin had no translation family and no field map: its copy lived in the settings column and was shared across every locale. A plugin release could ship several languages of its own strings, but an operator could never give one block they placed a second language.
- A plugin block type now declares `translatedFields([...])`, and core stores each named field per locale. Fields it does not name stay in settings and stay shared, which is the right home for an operational choice such as a recipient address — declaring is what opts a block in, so nothing acquires per-locale storage by accident.
- Every other family is a table of fixed columns, because core knows the fields before the migration is written. A plugin's are declared at install time by a package core has never seen, so the plugin family is rows: one per block, locale and field name. That gives up the type safety of a column and buys the only thing that matters here — a plugin naming its own copy without core shipping a release first.
- Translations are authoritative once a field is declared, the same rule Contact Form already follows: the settings column stops carrying a second copy that nothing reads and nothing updates. A locale with any row counts as translated, because a plugin declaring five fields where the operator filled two has still been translated. A blank translation falls back rather than blanking the original, so an unfinished locale shows the default heading rather than an empty one.
- A disabled plugin's block reports no family. It contributes nothing anywhere else either, and writes would otherwise go to storage nothing could read back, since the field list that gives those rows meaning is gone with it.

## 1.57.0

- **Plugins can now ship CSS and JavaScript.** `PluginPublicAsset` could always emit a `<link>` or `<script>` for an enabled plugin, and the manifest always documented an `assets` key — but nothing ever copied a plugin's files anywhere a browser could reach, so the tag pointed at a 404. The appointments plugin hit this while building its booking form and shipped a fully server-rendered flow instead; every plugin since has worked around the same hole.
- A plugin puts what it wants served in `resources/public` and declares it under `assets` with a handle, a type, and a path. The files are copied to `public/cms/plugins/{handle}` on every install, enable, disable, setup and update, removed on uninstall, and the emitted tag carries `?v={version}` so a plugin update is never served from a stale browser cache.
- A plugin declares a path, never a URL: one that could write its own URL could point every page on the site at another origin. Publishing is a copy rather than a symlink, because a symlinked plugin directory would expose `src/`, migrations and everything else beside the CSS through the web server.
- Only an allowlist of extensions is published — stylesheets, scripts, images, fonts, `json` and `txt`. `.php` is refused for the obvious reason; `.html`, `.svg` and `.xml` are refused because a browser will execute script from them on the site's own origin, which is also the admin's. Symlinks and dotfiles are skipped, and the target directory is cleared before each publish so a file dropped from a release stops being served rather than lingering for ever.

## 1.56.0

- **Support: report a problem or request a change without leaving the admin.** A new `Support` item in the sidebar lets any signed-in admin file a request, follow its status, and reply to the team. Requests are typed as Problem, Suggestion, or Question, and the screens are translated into all six admin languages. It is a top-level item rather than a System one on purpose: `access-system` belongs to whoever maintains the installation, and the editor who cannot get a page to publish is exactly the person with something to report.
- Requests are filed on WebBlocks Workbench, the shared tracker behind every product in the fleet, through a server-to-server call. Nobody needs a second account, and the CMS sends only an opaque reference and a display name — no email address leaves the installation.
- **Each installation holds its own token** (`WORKBENCH_TICKET_TOKEN`, issued per install and pinned to the WebBlocks CMS project). That is what makes Workbench's per-token monthly quota bound one site's reporting without touching anyone else's.
- **Installs are told apart by an id the CMS generates, not by the token.** The CMS is installed independently on many sites, so local user ids restart at 1 everywhere; a bare id would have put every install's "user 1" in one bucket, and the ticket list is keyed on exactly that. `WebBlocks\Cms\Support\Tickets\InstallId` writes a random id once and folds it into the reporter reference, and sends it as `install_ref` so Workbench enforces the same boundary server-side (Workbench 0.1.89). It is a random UUID rather than a hash of `APP_KEY` or the site URL, so a key rotation or a domain change cannot silently re-identify the install and detach every reporter from their own history.
- Tickets also carry the running version, the site URL and the environment. None of it can be backfilled once a ticket exists, and without a version a report cannot be answered.
- The screens degrade quietly: an installation with no token says so in plain language, an unreachable tracker explains itself instead of failing, and a request that could not be sent is handed back with its text still in the form.

- **Plugins: the manifest's `requires` key is now read.** It has been documented, and written by every catalog plugin, since the beginning — and until now nothing looked at it. A plugin that depended on another degraded in silence: the operator who disabled the dependency saw a feature stop working and had nothing anywhere to read about why. Unmet requirements now appear on the plugin detail screen and as a health warning.
- They are **reported, never enforced**. Hard dependency resolution needs a resolver this CMS does not have, in an install model where plugins arrive as manually uploaded ZIPs, and it produces the deadlock where A cannot be enabled because B is disabled and B cannot be disabled because A is enabled. The corollary is now documented in the plugin system guide: every cross-plugin dependency must stay soft at runtime, and a genuinely optional one should not be declared at all — the warning would fire on installs that deliberately do without it.
- Installed-but-disabled is reported separately from never-installed, because a disabled plugin's classes are never loaded: to the depending plugin it is exactly as absent, and the operator's next action differs. Version comparison now understands two-segment constraints such as `>=8.3` and `^1.45`, which is what real manifests write. A `requires` entry the CMS cannot parse is reported rather than thrown — a third-party manifest must not be able to take an admin screen down — while the CMS's own `required_cms_version` still fails loudly, because that one is the CMS's own contract.

### Fixed

- Two Turkish admin strings sat under the wrong parent: `page_layouts.system` and `page_layouts.custom` where English carries `shared_slots.system` and `shared_slots.custom`. The Shared Slots screen fell back to English for both labels while the Page Layouts screen carried two keys nothing rendered.

## 1.55.0

- **Every page can say something different in a listing.** When a Page List block shows a page, it used to describe it with that page's SEO description — a sentence written for Google and social cards. If you wanted the card to read differently, your only option was to spoil the version search engines use. Each page translation now has its own **List description** under a new *Listing* heading on the page's language screen: one sentence, shown under the title on a listing card. Leave it blank and nothing changes — the SEO description is still used, shortened, exactly as before.
- The list description is per language, like every other visible text on a page, so a Turkish card reads Turkish. What you write for a card is shown as written rather than cut mid-sentence; the field allows up to 300 characters so it cannot break a grid. A borrowed SEO description is still shortened to fit. The field travels with the page: duplicating a page, moving it between sites, cloning or exporting a site, promoting a staging site and restoring a revision all carry it.
- Existing sites get the new field automatically on System Update; nothing has to be filled in for current pages to keep working.

## 1.54.3

- **Undo works after pasting, not only after a toolbar button.** 1.54.1 stopped the editor rebuilding its field on every command, which is what had been throwing away the browser's undo stack — but pasting still lost it. The sanitizer always answers in blocks, so a clipboard holding a few words came back as `<p>words</p>`, and inserting that as a block split the paragraph it landed in. The browser's resulting markup no longer matched the sanitized form, so the field was rebuilt after all and Ctrl+Z did nothing. Content worth a single paragraph is now inserted as the inline content it actually is: the paragraph stays whole, nothing is rebuilt, and undo behaves. Formatting inside the pasted text is kept, and the paste is sanitized exactly as before.
- Pasting several paragraphs, or a list, still inserts blocks and can still restructure the field — the browser decorates inline runs with its own styling spans in that path, which the sanitizer strips, so the two can never agree. Undo after a multi-paragraph paste is therefore still lost; a single word, sentence, or URL — the common case — is not.

## 1.54.2

- **List blocks get their bullets back.** WebBlocks UI is now pinned to v2.23.0. The shipped reset reads `ul, ol { list-style: none }` so that nav, breadcrumb, pagination, and every other structural list does not have to opt out one by one — but nothing opted a hand-authored list back in, so the List block rendered its items as bare indented lines, with a nested level indistinguishable from its parent. Ordered lists lost their numbers the same way. The new `wb-marker-list` primitive is the opt-in, and both the List block and the fallback renderer's list case now use it: real bullets, real numbers, and the browser's disc → circle → square ladder for nesting. Rich text lists were fixed upstream in v2.21.0 and already publish correctly.
- **The plugin catalog's requirement list stops floating.** `wb-list` used to mean two things at once — the framed list-group surface every document describes, and an undocumented element rule that restored markers — and the element rule won on specificity, bolting a left indent and a row gap onto a surface built to be flush. v2.23.0 removes the element rule, so the requirements list on a plugin's catalog page sits flush against the card for the first time. No markup change was needed.
- The pin also carries v2.20.1, which fixes responsive columns collapsing to one twelfth between their own breakpoint and the mobile stack, and v2.22.0's `wb-slider-overlay-medium`, the missing middle rung of the slider scrim ladder. The bundled icon catalog is re-vendored for the new pin at 184 glyphs; the icon set itself is unchanged.

## 1.54.1

- **The rich text editor stops fighting the writer.** Every toolbar command rewrote the field's entire HTML, which dropped the browser's undo stack: bold a word, press Ctrl+Z, and nothing came back. The field is now rebuilt only when editing pauses — on paste, on leaving the field, and on save — so undo and redo behave the way they do in any other text box, while the value that actually gets stored is still sanitized on every keystroke. A second bug went with it: the caret jump after pasting. The helper that was meant to leave the cursor at the end of the pasted text had its argument inverted and sent it to the very top of the field instead.
- **More of what body copy actually needs.** Strikethrough, block quotes, and lists that nest are now part of the editor's vocabulary, alongside the bold, italic, inline code, links, and flat lists it already had. `Tab` and `Shift + Tab` change a list item's level, and typing `- `, `1. `, or `> ` at the start of a line starts a list or a quote. Headings deliberately stay out: they are the Header block's job, which is also the only way a heading reaches the Table of Contents block.
- **The toolbar shows where the caret is.** Bold, italic, strikethrough, code, link, list, and quote buttons now light up when the cursor sits inside that formatting, so the toolbar reports state instead of only accepting commands. `Ctrl/Cmd + B`, `I`, and `K` are wired to bold, italic, and link.
- **Links get a real dialog.** Adding a link used a browser `prompt()` — one unlabelled field, no way to set the visible text, no way to remove a link except clearing the box. It is now a normal modal with a URL field, a link text field, an inline error for a URL the sanitizer would reject, and a Remove link action. Selecting a phrase and keeping its text keeps whatever formatting the phrase carries, so bold inside a linked phrase survives.
- Everything the editor can now write, `SafeRichTextRenderer` accepts on the way to the page: the two sanitizers are a pair, and a tag allowed by one and not the other disappears silently between saving and publishing. The renderer also stops discarding a paragraph merely wrapped in a `div`, and keeps a list level that arrives as `ul > ul` — malformed HTML that browsers and other editors produce routinely.

## 1.54.0

- **Pages can list themselves.** The CMS had no collection, query, or archive block, so an index page — a guides listing, a blog front page — was a card grid built by hand, and it went stale the moment a page was added. Two things looked like the missing feature and were not: the Blog and Archive page types that no public renderer ever read, and `navigation-auto`, which sounds automatic but replays a menu an editor built by hand. The new **Page List** block is the real thing. It lists published pages of a page type, of a path such as `/guides`, or below the page it sits on, as a card grid or a link list, with a sort order, a cap between 1 and 48, and toggles for the thumbnail and the description. Titles come from each page's name, descriptions from its SEO description, and thumbnails from its social sharing image, so nothing new has to be filled in per page to get a working index.
- **A listing can only show what a visitor should see.** Five rules are enforced by the query itself and are not settings anyone can switch off: only published pages, only this site, only pages actually translated into the language being viewed, never the internal Shared Slot source pages, and — by default — not the page the block sits on. An empty or half-configured list renders nothing at all rather than an editor-facing "no pages found" notice on a live page.
- Page List is available to the Internal Content API, so a tool can build an index page instead of generating a card per page and rebuilding the grid on every change. There is no pagination: a curated or hand-ordered set of links is still what `link-list` is for.

## 1.53.0

- **Cookie consent has a visitor-facing half.** The server half has shipped for a long time — `POST /privacy-consent/sync` validated the decision and returned the consent cookie, `VisitorConsent` gated analytics on it, System Settings already carried a *Show the public privacy settings banner* toggle in all six panel languages, and the package even published `cms/js/privacy-consent-sync.js` to bridge the two. What never shipped was anything visible: no view rendered a banner, and no view defined the config object that script reads on its first line, so it returned immediately and the endpoint was unreachable from a real site. Public pages now render WebBlocks UI's Cookie Consent pattern — banner plus a reopenable preference centre with the necessary/preferences/analytics/marketing categories the endpoint validates — and wire the bridge. It appears only while Visitor Reports and the toggle are both on and the visitor has not decided; the banner copy ships in all six site languages.
- **The contact form can record consent.** A form that stores submissions often has to prove the visitor agreed to that storage, and the only option was to demote the notice into the intro text — prose beside the form, attached to nothing. There is now a *Require a consent checkbox* setting plus a translated *Consent notice*, because the wording is the notice. An accepted submission stores the agreement time and a **copy** of the wording, so editing the block afterwards cannot change what a past visitor is recorded as having agreed to. The requirement is re-read from the block on submit, so removing the field from the page does not bypass it, and a required consent with no wording for the visitor's language renders no checkbox rather than an unlabelled one. Existing forms are untouched: the setting defaults to off.
- **`medium` overlays stop rendering as `strong`.** The slide and slider-root overlay settings each offered four levels but mapped them in two separate places that had drifted apart — the slide collapsed `medium` onto `strong`, the slider dropped it to no overlay at all. One stored word, three renderings, and anyone who picked a mid scrim silently shipped a full-strength one. WebBlocks UI is pinned to v2.22.0, which adds the missing `wb-slider-overlay-medium`, and both surfaces now share a single mapping. Slides already saved as `medium` lighten to the level that was asked for. The bundled icon catalog is re-vendored for the new pin; the icon set itself is unchanged.
- **`GET /content-contract` no longer contradicts `openapi.json` about media.** The contract published a hand-maintained list calling upload, remote fetch, delete, replace and move unsupported, while all five were live endpoints named in the OpenAPI document. Tools are told to trust the contract rather than guess, so the stale list invented a capability gap and cost real work. The media section is now derived from the registered route table — the same source the OpenAPI document describes — and reports each supported operation with the capability its route enforces. The two lists cannot overlap, and a test holds that.
- **Content plans can express real navigation menus.** The plan normalizer hard-coded every item to `custom_url` and discarded `page_id`, then failed on the now-empty `url` — an error pointing at a field the caller never sent, which reads as "fix your URL" rather than "this is not supported". Plans now honour `link_type` of `page`, `group` or `custom_url` with the same rules the navigation endpoints enforce, and a `group` accepts nested `children` that are created already linked to their parent. A dropdown that previously took a POST per item plus a PATCH per item to re-link is one plan.
- Hero and CTA are clearer about their actions. Authoring them through `primary_cta`/`secondary_cta` has worked since 1.40.4, but `inventory.md` still carried the older "use a sibling Cluster with Button Link" workaround, and `GET /block-types` advertised `button` as the only allowed child without mentioning it has no catalog row. The docs are corrected and the endpoint now publishes `managed_action_fields` alongside `unreachable_child_handles`, so the apparent dead end describes itself.

## 1.52.18

- **Table blocks are edited in a grid, not a text field.** The Table block offered one textarea where a row is a line and cells are separated by `|`. Adding a column meant retyping every line and counting bars, and a table copied out of a spreadsheet had to be reformatted by hand before it would paste. There is now a spreadsheet-style grid above that field: one input per cell, add/remove/move for rows and columns, Enter to walk down a column, and a multi-cell paste from Sheets or Excel that expands the grid in place. When the block is set to `First row is header`, the grid shows that first row as the header it will render as. A `Text view` button switches back to the pipe-separated form and back again, both directions in sync, for anyone who would rather type it.
- Storage did not change. The pipe-separated `content` field is still the only source of truth, so the public renderer, the request layer, per-locale table translations, and every table already saved are untouched — the grid reads and writes the same string. With JavaScript off the plain textarea is what renders, as before.

## 1.52.17

- **French is now a panel language, not only a site language.** 1.52.10 shipped `resources/lang/fr` for the public site, so a French site rendered its contact form, search overlay, and 404 page in French — while the people publishing it still worked in an English panel, because the admin catalog was never written and the topbar dropdown, which is fed by the supported-locale list, did not offer French at all. The admin catalog now ships complete: every key the English one carries, so the panel reads French from the dashboard to the block editor, and `FR Français` sits in the language menu beside the other five. Existing installs pick it up on update; nothing to configure.

## 1.52.16

- **Admin table columns stop shredding words.** WebBlocks UI is now pinned to v2.20.0, which changes `.wb-table td` from `overflow-wrap: anywhere` to `break-word`. `anywhere` dropped a cell's min-content width to a single character, so `table-layout: auto` was free to squeeze any column below the width of its longest word — a name arriving as `Os / man`, a date as `2026-08- / 06`. Narrow viewports now scroll the table wrapper, which is what it is for, rather than breaking the copy. This is the upstream fix for what 1.52.13 could only work around column by column; those scoped rules stay, because the base rule still sets `white-space: normal` and a nowrap column still has to outrank it.
- The runtime also adds `wb-table-break`, an opt-in for a cell or row holding unbroken machine strings — URLs, tokens, hashes — that should wrap rather than widen the table. The class snapshot the admin is checked against records it; no admin table uses it yet.
- The bundled icon catalog is re-vendored for the new pin; the icon set itself is unchanged.

## 1.52.15

- **The language switcher shows what it does.** WebBlocks UI is now pinned to v2.19.0, which stops hiding the chevron on the `wb-language-switcher--code` trigger — the recommended variant, and the one both the admin topbar and the public Header Actions block use. Until now that trigger was a bare `EN` with nothing to say it opened a menu. Both switchers already ship the full trigger anatomy, so the pin is the whole change: no markup, and nothing to do per site. The release also restates the menu item rule the CMS already follows — a locale code followed by the language's own name, `Deutsch` rather than `German`.
- The bundled icon catalog is re-vendored for the new pin; the icon set itself is unchanged.

## 1.52.14

- **Block ids read like page ids.** The id column in the page slot and Shared Slot block tables rendered its number inside a `<code>` element, so it arrived as a tinted chip while the Pages table shows plain muted digits for the same thing. It is now the same plain treatment in both places.

## 1.52.13

- **The Pages table columns stop wrapping, this time for real.** 1.52.12 gave the id column `white-space: nowrap` and it kept breaking `#54` in half, because webblocks-ui's own `.wb-table td { white-space: normal; overflow-wrap: anywhere }` is a class *and* a type selector and outranks a lone class however late it loads. The rule is now scoped by the table class, and so are the five sibling columns — count, status, view, actions, last edited — which carried the same defect since they were written and had been wrapping just as quietly. A test now refuses an admin table cell override that cannot win against the base rule.
- **Page ids lost the `#` prefix.** The column heading already says ID.

## 1.52.12

- **Page ids stop wrapping onto two lines.** The Pages table gave its id column no width of its own, so once the page cell filled up with translated paths the browser took the slack from the id and broke `#54` across two lines. It now holds one line, like the id column in the block tables. The column heading, which was the only hard-coded one in that table, now comes from the admin catalog in all five panel languages.

## 1.52.11

- **A block that is not being moved can be edited again.** Placement rules decide where a block may be *put*, but the admin re-ran them on every save, so a block whose parent no longer satisfies them was locked out of editing entirely — a Navbar Brand sitting in a footer, placed by a content plan and rendering publicly every day, answered "This block type requires a supported parent block" when only its label was changed. The parent select now always offers the block its own current parent (it previously fell back to "no parent", which is what turned a field edit into a detach request), and the placement rules are skipped while both the parent and the block type stay exactly as stored. Moving a block, or changing its type in place, is validated as strictly as before.
- **Block lists show the block ID.** The page slot and Shared Slot block tables now open with an ID column, so the id in a URL, an API call, or a support question can be matched to a row without opening each block in turn.

## 1.52.10

- **The API page render now renders the locale it was asked for.** `GET /webadmin/api/pages/{page}/render?locale=it` resolved the page translation but never told the block renderer which locale it was rendering, and the route carries no locale prefix for the resolver to read on its own — so the page identity was Italian while every block on it stayed in the site default language. Locale selection is the reason this endpoint exists over the browser preview, so a tool checking its own translation work was told the work had not landed. The public site was always correct; only this preview was wrong.
- **French is now a shipped language for public pages.** The package carried visitor-facing catalogs for English, Turkish, German, Spanish, and Italian only, so a site publishing in French fell back to English for everything the CMS itself renders: contact form field labels, the storage note under it, the search overlay, the theme mode labels, and the branded 404 page. Site content was unaffected and stayed French, which is what made the gap look like a handful of stray strings. `resources/lang/fr` now ships alongside the others, and a parity test refuses a catalog that does not carry every key English does.
- **Screen-reader labels follow the page language.** The nav, breadcrumb, slider, and gallery viewer labels were hard-coded English in the blades, so `aria-label="footer navigation"` and `aria-label="Toggle navigation"` were announced that way on every translated page in every language, including the five that were otherwise complete. They now come from the shipped catalogs, menu labels included, and a test refuses a literal aria-label in the public blades.

## 1.52.9

- **Contact form button and confirmation text can be translated through the API.** `PATCH /webadmin/api/blocks/{block}` only understood the text and image translation families, so a contact form's `submit_label` and `success_message` had no API path at all and a translated page kept its English "Send message" button. The endpoint now routes every translated field to the family its block type belongs to — text, button, image, or contact form — writes it through the same writer the admin uses (so the default-locale row is kept alongside the new one), and exposes contact form rows under `block.translations` so a tool can read what it wrote.
- **A translated field the block cannot store is now refused instead of silently misfiled.** Sending `translations.title` to a button or contact form previously answered `200` while writing the value into the text translation table, which the renderer never reads. Fields outside the block's family are rejected with `422` and code `unsupported_block_translation_fields`, a block type with no translation family rejects `translations` with `unsupported_block_translations`, and a locale the block's site has not enabled returns `invalid_block_translation_locale` rather than failing as a server error.
- **The API's rate limit is documented where clients read it.** The budget was enforced but never published, so a bulk client such as a full-site translation pass discovered it by hitting `429`. `GET /webadmin/api/openapi.json` now carries `x-rate-limit`, and the AI guide states the same number; it stays 120 requests per minute per token and IP and is configurable with `CMS_INTERNAL_API_RATE_LIMIT_PER_MINUTE`. Hosting or CDN layers in front of a site may still enforce less.

## 1.52.8

- **Menus stop linking to pages that are no longer published.** The navbar always hid page-linked menu items whose page left the published state, but the footer/legal menus (`navigation-auto`) and the sidebar menu only checked the item's own visibility — so archiving a page removed its link from the navbar while the footer kept a dead link straight to the 404. Both renderers now apply the navbar's rule: a page-linked item renders only while its page is published.
- **Pages can be archived through the Internal Content API.** `POST /webadmin/api/pages/{page}/archive` applies the admin workflow's archive transition under the same `content.publish` capability that gates publishing: allowed from `in_review` and `published`, draft pages are rejected, re-archiving is a no-op success, and staged update pages are refused (promote or delete those instead). A page revision is captured, capability discovery advertises `archive_page`, and the OpenAPI schema, AI guide, and docs describe the endpoint. Publishing the page again reverses the archive.

## 1.52.7

- **The browser tab shows the same CMS icon on every page.** The packaged `favicon.svg` drew a different design (a solid tile) than the PNG icons (the monoline grid mark), and Chrome picks its favicon candidate per tab — so the icon could look different, and seemingly smaller, from one tab to the next. The SVG now draws the identical grid mark the PNGs carry, so every candidate renders the same icon. The PNG files themselves are untouched.

## 1.52.6

- **API discovery now documents menu label translations.** Writing a navigation label for a non-default locale (`PATCH` the item with `locale` plus `label`) has worked since 1.52.0, but the live OpenAPI schema and AI guide never mentioned it, so API tools had to discover the format from source. The item PATCH spec now lists `locale` with the translation-row semantics and the `title_translations` read map, the AI guide and the navigation workflow describe the same write, and the spec states that untouched fields pass through without re-validation.

## 1.52.5

- **Navigation items from older sites can be updated through the API again.** Updating a menu item re-validated fields the caller never sent against the item's stored values, so rows predating today's rules were locked out entirely: items still carrying sort order 0 from before the tree editor, and children nested under a page-type parent from before the groups-only rule. Even writing a title translation failed. Untouched fields now pass through as they are; a sort order or parent you actually send is validated exactly as before.

## 1.52.4

- **The 404 page's browser tab keeps its icon.** The branded 404 builds its own `<head>` and emitted no favicon links, so the tab icon disappeared exactly on error pages. The page now resolves the favicon the same way every other public page does: the site's uploaded favicon wins, the packaged brand icons are the fallback.

## 1.52.3

- **The 404 page now opens with the site's own brand line.** The site's display name sits above the 404 code, linking to the home page of the locale the visitor was browsing, so the page answers "whose 404 is this" at a glance. It inherits the page's text color rather than the accent link tone, and hides itself when no site name resolves. Deliberately the site's brand and not the CMS's — self-hosted CMSes keep their own name off visitor-facing error pages.

## 1.52.2

- **Every site now ships a branded 404 page.** A missing page used to fall through to Laravel's plain default — unbranded, English-only, ignoring the site's theme. The package now renders its own 404 for public HTML requests: the site's display name, public theme preset, brand palette, and `site.css` all apply, and the copy comes in the request's locale (resolved from the URL's locale prefix, falling back to the default locale) from a new `errors.not_found` public catalog shipped in all five languages. The "back to homepage" button resolves the locale's real home path, and the page carries `noindex, nofollow`.
- JSON requests keep their JSON 404 untouched, and a host app that ships its own `resources/views/errors/404.blade.php` keeps winning — the package view is a fallback, not a takeover. Every lookup in the view is wrapped defensively, so a 404 can never escalate into a 500.

## 1.52.1

- **Button Link internal URLs now follow the page's language.** A button stored as `/products` sent every locale's visitor to the default-locale page; the public renderer now rewrites an internal path to the same page's translated path in the render locale (`/es/productos` on the Spanish render). An already-prefixed pasted path (`/tr/urunler`) resolves back through the page, and a query string or `#fragment` rides along. External URLs, paths that don't resolve to a published page, and pages without a translation in the render locale keep the stored URL untouched — the rewrite is never worse than the stored link. The stored value itself stays shared and raw: the admin form and the managed-CTA synchronizer read it exactly as entered.

## 1.52.0

- **Multilingual sites get a public language switcher.** The Header Actions block now renders a compact dropdown — the same `wb-language-switcher--code` component the admin topbar already uses, so no new CSS — between the search trigger and the mode toggle. Each locale links to the current page's real translated path (the ES link on `/products` goes to `/es/productos`), falling back to that locale's home page when the page has no resolvable translation. It only renders when more than one enabled locale resolves a link, so single-locale sites are untouched, and a new `show_language_switcher` setting (default on) lets operators hide it per block — wired through the admin form, validation, the block contract, the internal content API, and all five admin languages.
- **Every public page now emits hreflang.** The head carries `<link rel="alternate" hreflang>` for each enabled locale the page resolves an absolute URL for, plus `x-default` pointing at the default locale — closing the duplicate-content and wrong-language-indexing gap on multilingual sites. Emission is keyed on an explicit variable only the public layout passes, because the head-meta partial is shared with the admin and guest layouts, whose views have their own `$page` in scope; and it is skipped entirely when fewer than two locales resolve, so single-locale sites render byte-identical heads.
- **A page ships exactly one `<h1>` no matter how many Content Header blocks it stacks.** Only the first one rendered per request keeps `<h1>`; later ones — slider slides, additional sections — drop to `<h2>`. The counter lives on the request's attribute bag, so it is Octane-safe with no global state.
- **System Update's catalog repair no longer wipes a site's own slot classes.** Repair used to force every layout slot's `css_classes` back to the catalog value — `NULL` for slots the catalog states none for, which is the footer in every layout — erasing operator-set classes on each update. The column is now only repaired when the catalog actually states a canonical value, so `wb-public-main` still gets restored while custom footer classes survive.
- All of this ports the three site-local vendor view overrides fklavye.net had accumulated into the package, where export/import (correctly) never carried them; the overrides can now be deleted.

## 1.51.0

- **The admin panel now speaks Spanish and Italian.** `es` and `it` join en, de, and tr as admin interface languages, selectable from the topbar language menu, the profile language preference, and the system admin-locale setting. All four translation catalogs — admin (3,714 keys), blocks, public, and validation — ship complete for both languages, with key sets, key order, and every `:placeholder` verified identical to the English source, so nothing falls back mid-screen. Technical vocabulary follows the same conventions the German catalog established: slot, layout, plugin, token, and slug stay in English; the informal register (tú/tu) matches de and tr.
- **A fresh install in Spanish or Italian gets a starter home page in that language.** `home.es.json` and `home.it.json` sit beside the shipped starter blueprints and are picked up by the existing locale lookup, exactly as the German and Turkish variants were in 1.50.7.
- The locale-parity test suite — updates vocabulary, shared-slot confirmation copy, listing empty states, site form structure — now iterates all five admin locales, so a key added to English without its four counterparts fails the build.

## 1.50.7

- **The filter bar's Reset button is finally translated.** The shared listing-filters partial fell back to a hard-coded "Reset" that no listing overrode, so the button stayed English in the German and Turkish admin while the Apply button beside it was already localized. Every listing that shows the button — Pages, Contact Messages, Blocks, Block Types, Media, Shared Slots, Icons, Backups, Users, both Engagement listings, and the slot block picker — now passes a translated label, and the partial itself resolves translated defaults for both buttons, so a future caller that passes neither still renders localized text.
- The label is standardized on one key, `clear_filters`: Block Types' "Reset" and Media's "Reset filters" (both also used by their filtered empty states) were renamed to it, so the same action no longer reads differently from screen to screen.
- **A fresh install in Turkish or German gets a starter home page in that language.** `home.tr.json` and `home.de.json` sit beside the shipped `home.json` and are picked up by the starter-content locale lookup that already existed; installs in any other default locale keep the English page. The copy follows the informal address the admin translations already use.

## 1.50.6

- **A listing that hides everything behind a filter no longer tells you to create your first one.** Ten admin listings shared a single empty-state message written for a genuinely empty install, so searching Pages on a site with fifteen of them answered "Adjust the filters or create your first page", and searching Contact Messages answered "No messages yet — published Contact Form blocks will save new submissions here". Each listing now tells the two states apart: nothing exists yet keeps its original invitation, while a filtered-away result says so and offers a way back to the unfiltered list.
- Covers Pages, Contact Messages, Blocks, Shared Slots, Media, Icons, Backups, and both Engagement listings. Users already did this and is the pattern the rest now follow.
- Sorting, view mode, and the site scope deliberately do not count as active filters: they do not hide rows, and a site with no pages really should be told to create its first one.
- Contact Messages and Backups also switch their empty-state *title*, because "No messages yet" and "No backup history yet" are claims about time that a filtered result contradicts.
- `ListingEmptyStateContractTest` holds the pattern in place for all ten listings and checks every new string is translated in English, German, and Turkish, so a listing added later cannot quietly fall back to one message.

## 1.50.5

- **Pinned to WebBlocks UI 2.18.0**, which brings two fixes to every site on the next update.
- **Slide copy follows the slider's text colour.** UI's element selectors set `color` on `h1`–`h6` and `p` directly, which beat the colour inherited from `.wb-slider`, so neither the default white nor the Light/Dark text modifiers ever reached headings and paragraphs inside a slide — a Light-mode hero drew dark theme text over dark artwork. Sites that repaired this in their own `site.css` need no change: the shipped rule does the same thing, so the local one is now redundant rather than wrong.
- **The phantom scroll on short mobile pages is gone at the source.** UI's reset no longer puts `min-height: 100vh` on `body`. It filled no height there, but it did force the body box to the *largest* mobile viewport, so a page with nothing to scroll still scrolled by the height of retracted browser chrome. **If your `site.css` or a hand-written layout relied on `body` being at least viewport-height, set the height on your own root element instead** — the shipped shells already do. `.wb-public-body` now declares both floors itself, `min-height: 100vh` for browsers without `dvh` and `min-block-size: 100dvh` over it, so the CMS public shell is unaffected; the admin and Docs shells were never affected, since `.wb-dashboard-shell` states its own `height: 100vh`.
- The bundled icon catalog was re-vendored for 2.18.0 (183 icons, unchanged set), and the UI class snapshot the admin contract test reads moved with the pin. No class was added or removed between 2.17.0 and 2.18.0.

## 1.50.4

- **The Sites row actions sit where they belong.** 1.50.3 put View details and Edit site in the leading View column, next to the globe; View now carries the globe alone, and the two icons moved into Actions, ahead of the Manage button. Manage also gained a chevron, so a button that opens a menu now looks like one. Nothing moved out of the dropdown that was not already out of it.

## 1.50.3

- **The Sites list opens with its row actions instead of ending with them.** The View column moved to the front of the table and now carries three icons: the globe that opens the site's home page in a new tab, plus **View details** and **Edit site**, which were entries in the Manage dropdown and cost two clicks each. Manage keeps the rest — domains, clone, export, promote, delete.

## 1.50.2

- **The Sites list gained a View column.** Each row now carries the same globe button Pages has, opening that site's `/` home page on its own canonical domain in a new tab. Until now the domain was printed as text and reaching a site meant retyping it.
- **Admin listings no longer show an empty table while the header counts rows.** Pages remembers the page number you were last on, so deleting rows or narrowing a filter could leave that number past the end of its own result set: the listing rendered "No pages found" with a count of 15 beside it, and the only way out was clearing the filters. Every paginated admin listing — Pages, Blocks, Media, Sites, Block Types, Slot Types, Shared Slots, Layouts, Locales, Users, Contact Messages, Engagement, Icons, API Tokens, Backups, Site Transfers — now redirects to its last real page, keeping the rest of the query string. Pages also repairs the page number it had remembered, so the stale value does not come back on the next visit.

## 1.50.1

- **The public shell now sizes itself against the visible viewport.** WebBlocks UI's reset uses `min-height: 100vh`, which on mobile is the *largest* viewport — it reserves space for browser chrome that may already be retracted, so a page with nothing to scroll still scrolls a little. `.wb-public-body` adds `min-block-size: 100dvh`; a browser without `dvh` support drops the declaration and keeps the reset's `100vh`, so there is nothing to fall back to manually.
- **`site.css` analysis no longer reads comments as CSS.** The mode-awareness signals were computed over the raw file, so a stylesheet that documents itself by quoting the rule it repairs — `/* WebBlocks UI declares .wb-slider-text-light { color: #fff } */` — was reported as carrying a literal color while setting none, and the better the CSS was commented the more likely it was to warn. The reverse held too: a dark-mode scope named only in a comment counted as present and suppressed a warning that was real.
- **The page-wide anti-pattern checks stop reporting local rules.** They matched any selector merely containing the token, so `.wb-public-body { background: #fff }` counted as a body repaint, `body .promo {}` as a page-wide one, and `.wb-card-title` as `.wb-card`. Each token now has to be the last compound of its selector and to end where the name ends. Real page-wide repaints, including scoped `html[data-mode="dark"] body[...]` selectors inside a selector list, are still caught. Tools that treat `mode_awareness.status = warning` as work to clear before finishing a migration were being handed warnings nobody could act on.

## 1.50.0

- **Short pages no longer float their footer in the middle of the viewport.** WebBlocks UI's reset gives `body` a `min-height: 100vh`, but leaves `display: block`, so that height pushed nothing down: on a page whose content ran out early the footer sat wherever the content ended. `public/cms/css/public.css` now makes `.wb-public-body` a flex column and lets `.wb-public-body > .wb-slot-main` absorb the leftover height. Pages taller than the viewport are unaffected — `main` is `flex: 1 0 auto`, so it never shrinks below its content. The direct-child selector deliberately excludes the Docs shell, where `main` renders inside `.wb-dashboard-body`: that pattern is `height: 100%` inside an `overflow: hidden`, `100vh` shell and already owns its own height model, and letting the rule reach it could clip long docs pages. `position: fixed` layers (`.wb-overlay-root`, `.wb-sidebar-backdrop`) are out of flow and unchanged, and a sticky navbar stays sticky.
- **The footer slot ships a surface of its own: `--wb-public-surface-strong` with a `--wb-public-border` top rule.** Until now the footer rendered on the page background with nothing separating it, and there was no block setting that could change that — WebBlocks UI's footer pattern (`wb-footer-grid`, `wb-footer-nav`, `wb-footer-copy`, …) is layout only, carries no surface, and no CMS renderer emits those classes, so they are reachable only from hand-written layouts. Every site was writing this rule into its own `site.css`. **This is a visible change on existing sites**: a footer that had no styling of its own now has a distinct background and a top border. It is set with `background-color` rather than the `background` shorthand, so a background image on the same element survives; and `site.css` loads after `public.css` at equal specificity, so a site that already styles `.wb-slot-footer` keeps winning.
- Both rules hang off `.wb-public-body` and the fixed `wb-slot-*` classes, which are code-owned and never stored `css_classes`, so a System Update catalog re-sync cannot detach them.

## 1.49.1

- **Mobile navigation works again on sites using the shipped shared navbar.** A header slot holding a single `sticky-navbar` is promoted by `PublicPagePresenter`: the slot wrapper becomes the `<nav>` and the navbar's children render in its place, so the `sticky-navbar` block never runs — and it is the only thing that flushes the pushed mobile drawer. The burger's `data-wb-collapse` pointed at an element id that was never rendered, so tapping it did nothing. The public layout now flushes the drawer registry after the slot content as well, landing the drawer directly after the navbar element per the `wb-navbar-drawer` contract. Slots that were not promoted were already drained, so nothing changes for them.
- The existing drawer tests rendered the navbar template directly and never took the promotion path, which is how this survived. New coverage goes through the presenter and the public layout the way the page controller does.
- **The AI guide now documents the endpoints 1.49.0 added.** `GET /webadmin/api/ai-guide` and the packaged guide described none of page translations and page SEO, page rendering, site SEO defaults, the contact recipient, locale assignment, media folders, Shared Slot correction, the domain capabilities, or the new `unsupported_plan_fields` rejection — so an agent reading the guide would not have found them, and would have met the plan rejection as an unexplained error. A test now fails if the guide drifts from the endpoints again.
- Corrected the 1.49.0 note for `GET /webadmin/api/pages/{page}/render`. It was described as making page rendering reachable for API tools; `GET /webadmin/pages/{page}/preview` already accepted a Bearer token with `content.read` and still does. What the endpoint adds is locale selection, since the browser preview always renders the default translation, plus a JSON envelope and presence in discovery and OpenAPI.

## 1.49.0

- **Page SEO can now be set through the API.** Page-level `seo_title`, `seo_description`, `seo_keywords` and the Open Graph overrides live on the page translation row, which content apply wrote once at page creation and nothing could touch afterwards. `GET`/`POST`/`PATCH /webadmin/api/pages/{page}/translations` write them, add a second locale to an existing page, and rename or re-path a page — and the page payload now reads them back, where they were previously absent from both the write and the read side.
- **Pages render through the API, in a chosen locale.** `GET /webadmin/api/pages/{page}/render` performs the same render as the browser admin preview: draft blocks included, noindex, never through the public route. `format=html` returns the markup, `locale` picks the translation. The admin preview route already accepted a Bearer token, so what this adds is locale selection — the preview always renders the default translation — plus discovery and OpenAPI presence.
- **Content plans reject fields they do not understand instead of dropping them.** A plan carrying an unsupported field such as `page.seo_title` used to apply cleanly and write none of it — `ok: true`, nothing changed, no way to tell. Unknown keys now fail with `422` and the code `unsupported_plan_fields`, scoped per plan mode. Tools that sent extra fields alongside a valid plan must stop sending them.
- **Site domain API writes now require capabilities.** The `/admin-api` domain routes checked only that a token was valid, so a token issued for page building could repoint or delete a production domain. Adding, updating and promoting a domain now require `domains.write`, deleting one requires the destructive `domains.delete`, and reads require `content.read`. Grant the new capabilities to any provisioning tool that manages domains before upgrading it.
- The domain routes also gained a canonical home under `/webadmin/api`, where the path-based CSRF exemption actually covers them, plus the `update` and `set primary` operations that were browser-admin-only. The `/admin-api` prefix keeps working.
- **Shared Slots can be corrected and removed through the API.** `PATCH` and `DELETE /webadmin/api/shared-slots/{sharedSlot}` change the label, handle, slot type, layout and active status, or delete one — the latter behind the new destructive `shared-slots.delete` and the browser admin's own guard, which refuses to remove a Shared Slot any page slot still references and lists the referencing slots.
- **Three site settings the API could not reach.** `PATCH /webadmin/api/sites/{site}/seo` writes the site SEO defaults every page inherits, `PATCH .../contact-recipient` sets where contact submissions are mailed — an API-built contact form did nothing useful without it — and `PUT .../locales` assigns locales to a site, without which a page translation for a new locale cannot be saved at all. Detaching a locale that still has page translations is refused rather than silently orphaning them.
- **Media folders can be created.** Uploads could always be filed into a folder, but only one an operator had already made by hand. `GET`/`POST /webadmin/api/media/folders` closes that, and refuses a duplicate name under the same parent by returning the folder that already has it, so a retrying tool reuses it instead of leaving a copy per attempt.
- [API and Panel Alignment](https://cms.webblocksui.com/docs/api-panel-alignment) is a new document recording, domain by domain, where the API and the browser admin agree, where the API covers less, and which gaps are deliberate boundaries rather than unfinished work.

## 1.48.13

- **Icons are now chosen in a picker modal that shows them, instead of a dropdown listing their names.** The field became a trigger showing the current icon; the modal renders every icon's real glyph beside its name, searches by name and slug, and moved both tone controls inside next to a live preview that draws the chosen icon and the block's actual badge label in the chosen tones. It is built on the same pieces as the media picker (`wb-modal` through `WBModal`, an overlays push, `data-wb-` hooks, its own admin script), and the submitted field names are unchanged, so nothing about saving a block moved.
- One modal serves the whole page. Item editors repeat the icon field and can add rows after load, so triggers carry their own state, the modal writes back to whichever one opened it, and the badge preview reads the label from that field's own row.
- **A fresh install now has the full icon catalog without an operator step.** Install and the catalog repair a System Update runs both seeded 20 hand-written navigation slugs — duplicated in `IconCatalogSeeder` and `CatalogRepairer` — so every content icon field was empty until someone found `System -> Icons`. The package now carries the WebBlocks UI icon manifest for its pinned version (183 icons, 55 KB) and both paths seed from it, with no outbound network. Sites installed earlier pick it up on their next System Update. Pulling a set newer than the pinned one stays the explicit remote sync.
- **`composer icons:vendor` refreshes that manifest, and `release:prepare` refuses to build without it.** A release whose bundled manifest is missing, or differs from the one published for the pinned UI version, now fails with the command to run; an unreachable CDN warns rather than blocking. The file stays committed because `composer require` installs from the GitHub tag and never sees the release artifact.
- **Content blocks accept any active icon, and an icon outside its context no longer disappears silently.** The context tag comes from the UI manifest and records where an icon is used in the product's own chrome, not what it depicts, so filtering content by it left 11 of 183 icons reachable — and `PublicIconPresenter` applied the same filter again at render, so an icon set outside the context rendered as nothing with no error anywhere. Rendering now shows any active icon, the picker leads with the context's own under "Suggested for this block" and offers the rest under "All icons", and validation matches what the picker offers. Navigation icons keep their curated rule.
- `GET /webadmin/api/icon-catalog?context=content` reports the full accepted set and marks the context's own with `suggested: true`, so API callers see the rule the admin enforces.

## 1.48.12

- **The starter page's logo now sits beside the heading as a brand lockup, instead of stacked above it.** 1.48.11 gave the mark its own block above the hero, which read as a separate element rather than as branding attached to the title.
- `hero` cannot express logo-left/title-right at all: its media renders either as a background (left and centered layouts) or as a foreground image on the *right* (split). `cluster` is the horizontal primitive — `display: flex` with `align-items` — so the first section is now a cluster holding the `image` and a `content_header`, with the action buttons in a cluster below it. `content_header` carries the copy: its eyebrow renders as the badge, its title as the `h1`, its subtitle as the intro paragraph.
- The cluster needs `wrap: nowrap`, because the header is a block-level flex item and default wrapping lets it claim the whole row — which drops the logo onto its own line, the very thing being fixed. `items_alignment: start` lines the mark up with the badge and heading instead of centring it against the full paragraph height. `database/content/starter/README.md` records this so the next edit does not reach for `hero` again.

## 1.48.11

- **The starter page's logo now renders at brand size instead of page width.** 1.48.9 and 1.48.10 bound the mark to the hero's split layout, whose media column is CSS-sized at `width: 100%` — on a desktop viewport that meant a 490px logo dominating the page. It is now its own `image` block above the hero, and the hero returns to its plain full-width copy layout.
- The `image` block renders at the file's own pixel size and exposes no display-size setting, so the shipped asset decides how large the mark appears: 96x96, next to the `3rem` the admin sidebar brand uses. `database/content/starter/README.md` records why the size lives in the file and warns against putting the mark back into a CSS-sized media slot.

## 1.48.10

- **The starter page's logo is now the canonical brand mark itself rather than a redrawn copy of it.** 1.48.9 shipped a PNG drawn with ImageMagick primitives transcribed from `public/cms/brand/logo-mark.svg`, because converting that SVG directly produced a blank image on a machine whose ImageMagick has no SVG delegate. The transcription followed the source geometry, but a brand mark has to be exact: measured against a correct raster of the same file it differed on 3.5% of pixels, all of it stroke-edge antialiasing. The shipped file is now a raster of `logo-mark.svg` itself on the same clearspace canvas.
- `database/content/starter/README.md` records where the artwork comes from and says to regenerate it from the SVG rather than edit the PNG, so the two cannot drift apart the next time the mark changes.

## 1.48.9

- **The starter home page now shows the product mark beside its headline, served from the site's own Media Library.** Native blocks bind images by media id, so shipped artwork has to become a real library record first: the blueprint names a file bundled beside it, `StarterMediaImporter` copies it onto the site's public disk once, and the installer binds the record to the hero. The record is an ordinary library entry — retitle it, replace the file, or delete it from the admin like any other image.
- **The logo is deliberately not hot-linked from a canonical URL on the docs site.** A remote image in content would make every visitor of a customer's public page issue a third-party request to us — a privacy exposure created on the customer's behalf — and would tie their home page to another host's uptime. It is also what `docs/ai-page-building-guide.md` already rules out; the sanctioned remote path there is `media/fetch`, which downloads into the library exactly like this does, minus the outbound network many production hosts do not have.
- The mark ships as a 1200x600 PNG with the brand clearspace baked in, rendered through the hero's documented split layout where the media column is CSS-sized, so the file carries retina detail without dictating its displayed size. PNG rather than SVG keeps the shipped asset off the SVG upload path the media pipeline disables by default (`allow_svg_uploads`).
- Nothing here can fail an install: a missing file or a read-only disk leaves the block without media, and the hero renders its copy alone.
- Like the other starter content changes, this reaches a site the next time starter content is written — a fresh install, or `php artisan webblocks:starter-content` on a home page that is still empty.

## 1.48.8

- **The starter page now leads with the product name at headline size instead of hiding it in the eyebrow.** "WebBlocks CMS" sat in the hero's subtitle field, which that block's contract renders as its small kicker, so the one thing a fresh install should announce was the least visible text on the page — Laravel and Craft both open on their own mark at full size. The brand takes the `h1` and the install confirmation moves to the kicker above it. No new blocks and no renderer change: each string simply moved into the field the hero contract already defines for that role, so an operator editing the hero sees the same two inputs as before.
- The starter hero's secondary action opens `cms.webblocksui.com` instead of the GitHub docs tree.
- Both changes are content, so they reach a site the next time starter content is written — a fresh install, or `php artisan webblocks:starter-content` on a home page that is still empty. A home page already filled by 1.48.6 or 1.48.7 keeps what it has; the two strings and the link are ordinary block copy that can be edited under Pages.

## 1.48.7

- **`php artisan webblocks:starter-content` fills an empty home page with the starter content, replacing a `db:seed --class=...` instruction that could not be typed into a hosting panel.** 1.48.6 added the starter page but only runs it during install, by design — System Update must never write content into a live site — so an install made before it keeps its empty home page and needs one manual run. The documented seeder invocation failed twice on a real panel's Artisan screen: first on the production confirmation, which a non-interactive runner cannot answer (`Command cancelled.`), then, with `--force`, on the class name itself, because the panel stripped the backslashes and Laravel went looking for `Database\Seeders\WebBlocksCmsDatabaseSeedersStarterContentSeeder`.
- The command takes no class name and nothing else that can be mangled by a runner's quoting. `--site=handle` picks the site on a multisite install; without it the primary site is used. It reports how many blocks it wrote, or why it wrote none.
- It deliberately skips Laravel's production confirmation, because the prompt cannot be answered by the runners it exists for and the guarantee it would protect is already structural: starter content is only ever written into a page that has no blocks at all. On a site whose home page already has content the command is a no-op that says so, it never touches any other page, and running it twice is safe.
- The seeder is unchanged and still what `db:seed` runs on a fresh install. `docs/installation.md` keeps it as the alternative, now with the `--force` a production install needs.

## 1.48.6

- **A fresh install now lands on a real home page instead of an empty one.** The installer always created the page and its layout slots but never any content, so `/` rendered an empty shell and the first page a new admin opened in the editor was blank; `php artisan db:seed` was worse, creating no page at all and letting `/` fall through to the host application's Laravel welcome view. The shipped starter page is a hero, a three-item feature grid, and a closing call to action — ordinary blocks with ordinary translations, written through the same `BlockPayloadWriter` the block editor and the Internal Content API use, so what lands in the database is what an editor would have built by hand and can be rewritten, reordered, or deleted like any other content.
- Starter content is written **only into a page that has no blocks at all**. It cannot overwrite existing content, it is a no-op on every run after the first, and System Update never adds or restores it. An install created before this release keeps its empty home page; to fill it once, run `php artisan db:seed --class="WebBlocks\Cms\Database\Seeders\StarterContentSeeder"` on an install whose home page is still empty.
- Nothing about the starter page can fail an install. A missing, unreadable, or malformed blueprint is reported and skipped, and a block type the catalog does not have skips that block and its children instead of aborting.
- The page content lives in `database/content/starter/home.json` under the `webblocks.cms.starter-content.v1` schema, using the same nested-children block vocabulary `docs/ai-page-building-guide.md` teaches. A `home.{locale}.json` beside it wins for an install whose default locale matches, and `WEBBLOCKS_CMS_STARTER_CONTENT_PATH` points the lookup at a product's own blueprints. `WEBBLOCKS_CMS_STARTER_CONTENT=false`, or `php artisan webblocks:install --skip-starter-content` for one run, installs the empty published home page instead.
- The home page's provisioning moved out of the install command into `DefaultHomepageProvisioner`, so `db:seed` and `webblocks:install` produce the same page. It resolves that page by its default-locale path of `/` rather than by "first published default page of this site" as the install command did — identical on a fresh install, but this code is now reachable from a seeder an operator can run on a live site, where the loose match would have adopted an unrelated published page and rewritten its slug and path to the home page's.

## 1.48.5

- **The Slide block's Overlay setting is now applied; it was stored but never rendered.** Slide shares the admin Background Media panel with section, hero, cta, card and content_header, and its `background_overlay` was saved like theirs — but the public slide template only read the image URL and Background Position. Position worked and Overlay did nothing, on the one block type whose whole job is text over a photograph. Slides cannot use the `wb-background-media` primitive the others use: their image is a real `<img class="wb-slide-media">`, and the darkening comes from `.wb-slide::after` painting `var(--wb-slider-overlay)`. Since the `wb-slider-overlay-*` classes only define that custom property, one on the slide now overrides the slider's overlay for that slide alone — no new CSS, and nothing needed from webblocks-ui.
- The field offers four levels where the slider pattern defines three, so `medium` resolves to `wb-slider-overlay-strong`. Moving off soft is a request for more cover; rounding down would leave the change invisible, which is the defect being fixed.
- **Slide's Overlay gains an "Inherit from slider" option, and it is the default.** An absent setting emits no class, which is what leaves the slider in charge — so a slide saved without touching Overlay must not write one. The shared partial defaulted the field to Soft, which would have quietly overridden a slider set to Strong on the next save of any slide. Inherit makes that state explicit, and slides now store an explicit `soft` (dropped elsewhere as the render default, but a real choice here, where the absent key means "inherit"). Section, hero, cta, card and content_header keep the previous four-option, soft-default behaviour exactly.

## 1.48.4

- **Saving one Shared Slot block no longer reindexes every page using that slot, once per written row.** 1.43.2 identified this cost and fixed it for the site import, which is a bulk writer that knows what to rebuild afterwards. Its commit already recorded the case left open: "a header block save reindexes all 22 published pages that use the slot." An editor save turns out to be a bulk writer too — it is never one row, but a block row plus up to four translation families plus whatever child blocks a builder field syncs, and each of those save hooks asks for the same full sweep. On a site header, used by every published page, a single "Save Block" therefore rebuilt the whole set several times over and took seconds on a site with almost no content in it.
- `PublicSearchIndexer::coalescing()` sits beside `deferring()` and needs nothing from the caller afterwards. The save hooks still name their targets — they are the ones that know which pages a write affects — but while a scope is open those targets queue instead of running, and the outermost exit rebuilds each page exactly once. A page queued for one locale and then for another is promoted to a full rebuild; a Shared Slot expands to its pages at flush time, after the slot assignments have finished being rewritten. `deferring()` still outranks it, so an import's rows do not queue up behind the rebuild it already does itself.
- `CoalesceSearchIndexing` opens one scope per non-cacheable request on the admin and Internal Content API route groups, and flushes in `terminate()` — after the response has been sent. Nothing in the controllers changed, so every write path gets this, including the ones that were worst off: a Shared Slot revision restore deletes and recreates the entire block tree.
- A write that throws discards its queue rather than flushing it: the rows never landed, so there is nothing to reindex. Verified against a three-page site sharing one slot — the same block save costs 6 index writes live and 3 coalesced, producing a byte-identical index.

## 1.48.3

- **Fixes a Chrome accessibility audit warning ("Incorrect use of `<label for=FORM_ELEMENT>`") on every asset picker paired with an external `<label>`.** The label's `for` pointed at the picker's hidden input, which Chrome correctly refuses to accept as a label target since it's never visible or focusable. The picker's trigger button ("Choose/Replace ...") now carries `id="{inputId}_open"` in all three layout branches, and the three affected callers (Sites form: favicon, social image; page translations form: og image) point at that instead.

## 1.48.2

- **Switching tabs on the Edit Site and Edit Page forms no longer discards unsaved edits.** Tab buttons were `<a href="?tab=...">` links: clicking one fired a full page navigation, so any edit made in the currently-loaded page — on the tab being left or any other tab — was gone once the new page loaded, even though the single "Save Changes" button implied one shared save across every tab. Tabs now switch client-side via the shipped `wb-tabs` widget (`data-wb-tab`/`data-wb-tabs`), so nothing reloads and nothing is lost.
- **The Sites form's disabled Delete button now explains why.** `SiteDeleteResult` already computes the blocking reason (primary site, last remaining site, linked contact messages); the button now carries it as a `title` instead of just sitting disabled with no explanation.
- **Bumps the pinned UI runtime to `v2.17.0`.** wb-tabs gains an opt-in `data-wb-tabs-field="<selector>"` attribute: the widget itself now writes the active tab's id into a declared form field on every change, closing the gap that pushed the Sites and Pages edit forms to each hand-roll their own `wb:tabs:change` listener just to keep a hidden "last active tab" input in sync (`page-assets.js`, and a short-lived `site-settings-tabs.js`) — both are deleted, replaced by the declarative attribute. `Site::normalizeAdminFormTab()` centralizes unwrapping the synced panel id back into `Site::ADMIN_FORM_TABS`'s bare keys, read by both `SiteController` and the form Blade.

## 1.48.1

- **Renaming a site's handle no longer strands its `site.css`/`site.js` override files under the old handle's directory.** `SiteAssetResolver` always resolves these by the site's *current* `handle` column and returns `null` on a miss, so a handle change left the public layout silently omitting the `<link>`/`<script>` tags with nothing anywhere telling the operator why — the files were still on disk, just under `public/site/{old-handle}/` instead of `public/site/{new-handle}/`. `SiteController::update()` now relocates the directory to the new handle (merging into any already-created `css`/`js` scaffold) before `ensureAssetDirectories()` runs.
- **The Sites list's "See details" modal rendered raw translation keys (`admin.site_details`, `admin.handle_label`, etc.) instead of text.** The modal partial inherited the Sites index's `$adminText`, which resolves keys under the bare `admin.*` namespace, but the modal's strings live under `admin.site_form.*` — every label fell through the translator's missing-key fallback. The partial now scopes its own `$adminText` to `site_form.`, matching every other Sites admin view that renders these strings.

## 1.48.0

- **The header slot's `wb-public-site-header` class is retired in favor of the fixed `wb-slot-header` class introduced in 1.47.0.** `public/cms/css/public.css`'s two rules — the header's bottom margin, and the extra top padding `main` gets when it immediately follows the header — now target `.wb-slot-header` and `.wb-slot-header + .wb-slot-main` instead of `.wb-public-site-header` and the mixed class/attribute selector that mismatch required. Since `wb-slot-header`/`wb-slot-main` render on every layout (Default, Article, and Docs alike), this spacing now also applies to the Docs shell's navbar header, which `wb-public-site-header` never reached before — a deliberate, previously-inconsistent gap being closed, not an incidental side effect. `header`'s `css_classes` catalog default is removed from Default and Article layouts (matching `footer`/`sidebar`, which never had one) since the class it used to carry is now the code-owned fixed class; an operator's own custom `css_classes` value for header is completely unaffected; it's still read and appended after `wb-slot-header` exactly as before. Also removes `.wb-public-footer .wb-footer-cookie-settings-link`, a rule left orphaned by 1.46.13's dead-code removal with no matching markup left anywhere.

## 1.47.0

- **`wbcms_page_layout_slots.html_classes` is renamed to `css_classes`, matching the admin-facing "CSS Classes" field it has always been.** Purely a naming fix — the admin form, its validation, and every code path that reads or writes this field behave exactly as before, just under a name that says what it's for instead of what HTML attribute it becomes. Existing installs pick this up via a package update migration (`database/migrations/updates`); already-installed sites are unaffected until their next System Update, at which point the rename runs once, guarded and reversible.
- **Every public slot (`header`, `main`, `sidebar`, `footer`, and any future custom slot type) now always renders a fixed `wb-slot-{name}` class, ahead of whatever `css_classes` holds.** This class lives in `SlotWrapperResolver`, not the database, so `catalog-repair --all` — which force-syncs `css_classes` to the package's catalog default on every run, silently discarding whatever an operator had set — can never remove it. An operator's own `css_classes` value is never replaced by this, only ever appended after the fixed class. Rationale: a site whose custom CSS depended on a slot's `css_classes` value (set once by hand, then silently reset by a later System Update) had no way to give itself a stable hook that survives every future sync; `wb-slot-{name}` is that hook, going forward, for every install.

## 1.46.13

- **Removes ~270 lines of unreachable "chrome" fallback markup from the header, footer, main, and sidebar slot partials.** Each of the four carried a legacy branch (`$slot['chrome']` populated, or `$renderShell` true) from an auto-generated site-chrome system that predates the current admin-managed Page Layout Slots (`html_classes`, block-driven rendering) introduced 2026-05-13. Nothing has populated `chrome` or passed `renderShell: true` since, so the branches — including a whole "site introduction banner" section, dropdown primary/mobile navigation, and a rich branded header — never rendered on any page; confirmed against every test, doc, and the plugin system's own extension contracts, none of which reference either mechanism. Each partial is now just its live, block-driven rendering path. `tests/fixtures/known-unstyled-classes.txt` drops the 22 class names that existed only in that dead code.

## 1.46.12

- **Restores a bare `wb-public-main` on the `main` slot's `html_classes`, without any width class.** 1.46.11 reverted 1.46.9's mistaken `wb-container wb-container-lg` by clearing `main`'s `html_classes` entirely on `Default Layout` and `Article Layout`, but `docs/block-ui-renderer-contract.md`'s compliance matrix and `docs/inventory.md` both document `wb-public-main` as an "acceptable" primitive for the main slot and the public layout shell, independent of the `Container` block's own `wb-container` width tokens — the same documented contract that already covers `wb-public-body` and the `wb-public-block` wrapper. `main`'s `html_classes` is `wb-public-main` again on both layouts; `SlotWrapperResolver`'s legacy fallback mapping matches. Width remains exclusively the `Container` block's job, unchanged from 1.46.11.

## 1.46.11

- **Reverts the `main` slot `html_classes` change shipped in 1.46.9.** That release added `wb-public-main wb-container wb-container-lg` to `main` on `Default Layout` and `Article Layout`, on the assumption that `main` was missing an intended width constraint. Further review found that was the wrong fix: `wb-container-lg` is the `Container` block's own width primitive (`Block::containerWidthClass()`), which the CMS's own documentation (`docs/getting-started.md`) says is deliberately opt-in per block — forcing it onto `main` itself would silently cap any `Container` block placed inside at `lg` width, defeating its `Width: Full` option. `html_classes` is also a fully admin-editable per-slot field (Admin -> Page Layouts), whose own in-product help text lists `wb-sidebar`, `wb-dashboard-main`, and `wb-stack` as the intended kind of value — structural/shell markers, not content-width tokens — and `CatalogRepairer` force-syncs the catalog default onto every installed site's row on each update, so shipping the wrong value here would have silently overwritten any operator's own customization, not just seeded fresh installs. `main`'s `html_classes` is back to unset on both layouts, matching its state before 1.46.9; the `SlotWrapperResolver` legacy fallback mapping is reverted to match. Sites that already picked up the 1.46.9 value via `catalog-repair` will clear it the same way, next time that command runs.

## 1.46.10

- **A System Update that failed after replacing package files (for example a broken `composer` step, or any later post-install failure) had no way to undo the file swap.** The existing automatic recovery only restores the database and uploads from the pre-update backup, never the package code itself, so a failed run could leave `vendor/fklavyenet/webblocks-cms` on the new version while migrations, cache clears, and catalog repair never ran — a silent code/schema mismatch. Rather than growing that backup to snapshot all of `vendor/` (mostly unrelated, unchanged dependencies, fully reproducible from `composer.lock`), `UpdateInstaller` now keeps the pre-update package directory it already sets aside during the swap (previously deleted immediately after a successful `rename()`) until the whole update flow verifies successfully. Any failure between the file swap and that verification now rolls the package back to its exact pre-update contents; a successful run clears the kept-around backup once it's no longer needed.

## 1.46.9

- **The public `main` slot never received its width-constraining container class on `Default Layout` and `Article Layout`, so page content rendered edge-to-edge instead of matching the header/footer width.** `PageLayoutCatalog`'s `main` managed-slot definition had no `html_classes` at all for either layout (every other slot — header, sidebar, docs' own `main` — has one), and the legacy fallback mapping in `SlotWrapperResolver` had the identical gap for pages without a managed-slot row. Both now carry `wb-public-main wb-container wb-container-lg`, matching the class pairing the (dead) hardcoded shell markup in `pages/partials/slots/main.blade.php` always intended. Existing sites pick this up the next time `php artisan webblocks:catalog-repair --all` runs (automatically on a successful in-app update, or manually once beforehand).
- **A System Update could fail invisibly at the dependency-install step and leave the site in a half-updated state: package files already replaced, but migrations, cache clears, and catalog repair never run.** `UpdateInstaller::installDependencies()` invoked a bare `composer` command, unlike every `php artisan` call in the same flow, which already resolves an absolute PHP binary to survive php-fpm's stripped subprocess `PATH`. Under php-fpm, that bare `composer` shim's own `#!/usr/bin/env php` shebang can't resolve `php` and fails with `env: php: No such file or directory` — after `applyPackage()` has already swapped in the new version's files. `UpdateCommandRunner` now runs Composer as `php <resolved-composer-entry-point>` instead of executing its shim directly, sidestepping the shebang lookup entirely; the entry point is found via an optional `WEBBLOCKS_UPDATES_COMPOSER_BINARY` config override, `PATH` lookup, or a few common install locations, with a clear error if none resolve.

## 1.46.8

- **Most admin screens resolved their UI copy through Laravel's global `__()` helper, which always renders in the single install-wide `app.locale` — an operator with their own `admin_locale` preference set (or the system admin locale) still saw every admin screen in the install's default language.** Only a handful of files (the block-edit modal, the admin shell/sidebar) had been migrated to the per-user `AdminLocaleResolver` + `CmsTranslator::admin()` path. Migrated the remaining ~36 admin Blade files — block types, pages, navigation, domains, and plugins screens and their partials — to resolve the authenticated admin's own locale instead, including a few "half-migrated" files that mixed both paths in the same template. Verified with `webblocks:admin-translation-audit --strict` against the existing baseline and the full test suite; no admin translation domain files still call `__('webblocks-cms::admin.*')` directly.

## 1.46.7

- **The shared `admin.partials.listing-filters` component (used by Pages, Media, Comments, and Navigation) had no date field type**, only a search box and dropdowns — a plugin wanting a date filter had nothing to reuse and no path but a one-off filter UI of its own. Adds `dates`, the same shape as `selects` (id/name/label/value, optional `submitOnChange`), fully optional so every existing caller renders unchanged.
- **Clarified that `PluginMenuItem::group()` is an exact-match label, not a picklist.** Two unrelated plugins independently reaching for the same generic-sounding but undocumented group name (`Content`) silently shared one sidebar heading — working as designed (identical strings merge), but nothing said so. Added a docblock explaining the shared-bucket-vs-dedicated-section behavior, and a `docs/plugin-system.md` example showing a large plugin surface claiming its own section by passing its own name.

## 1.46.6

- **The Video block's external-link fallback was unreachable: any URL that wasn't a recognized YouTube/Vimeo embed rendered a broken native `<video>` tag instead of the documented "Open video" link.** `$videoSource` was computed as `$assetUrl ?: ($embedUrl ? null : $safeUrl)`, so a plain webpage or any other unsupported host fell all the way through to `$safeUrl` and produced a `<video><source>` pointing at something that isn't a video file and never plays. `$videoSource` is now only ever `$assetUrl`: an uploaded Media Library file is the sole source for the native `<video>` tag, recognized YouTube/Vimeo URLs still render their iframe embed, and everything else now reaches the existing link fallback, matching the renderer's own documented contract.

## 1.46.5

- **The Internal Content API could read a site's resolved timezone in rendered content but never write it.** `PATCH /webadmin/api/sites/{site}/timezone` closes that, under `site-settings.write`: it accepts a standard IANA identifier such as `Europe/Berlin`, validated against the same set `Sites -> Edit Site` offers, and an empty value clears it back to the install-wide system timezone — the same convention the admin edit form uses, so the two surfaces cannot disagree about what blank means. A site's timezone is what anything resolving local wall-clock time for that site — a plugin's booking availability windows, for one — is interpreted against.

## 1.46.4

- **A new `Article Layout` gives a TOC block a sticky rail beside the article instead of stacking it inline.** The reference "On this page" panel sits in a two-column CSS grid next to the article body, not above it. TOC's own slot-scoped scan (1.46.2) means it has to keep living inside `main` to see `main`'s own headings, so the split happens at render time around the unmoved block: when `main` has a top-level `toc` block, `Article Layout` pulls that one block into `wb-settings-nav.wb-docs-rail`, wraps the rest of `main` in `wb-settings-body`, and wraps both in `wb-settings-shell wb-docs-layout` — every class already shipped in the pinned `webblocks-ui.css`, no new CSS. A page on this layout with no `toc` block, or a `toc` nested under something other than a direct child of `main`, renders identically to `Default Layout`; the split is entirely opt-in and non-breaking.
- **The Internal Content API could set a page's Page Layout only at creation, never on an existing page.** `PATCH /webadmin/api/pages/{page}/layout` closes that: it writes `public_shell` under `content.apply`, validates against the same active-layout allowlist the admin edit form uses, normalizes the legacy `dashboard` alias to `docs`, and — matching that same admin contract — does not mutate Page Slots on its own; call `sync-layout-slots` separately if the new layout defines slots the page does not have yet.

## 1.46.3

- **TOC rendered as `wb-link-list`, a plain link row with a hardcoded English "Jump to section" / "Jump to subsection" line that never went through any translator, whatever the site's locale.** It now renders `wb-section-nav`: a self-contained WebBlocks UI primitive with its own border, background, and padding — confirmed directly against the pinned CDN stylesheet, no dependency on the Settings Shell docs pattern it is normally seen inside.
- The `wb-docs-rail` / `wb-settings-nav` modifier classes are deliberately not added. Both belong to that two-column docs shell: they pin the element into a CSS grid position and cap it to viewport height with its own internal scrollbar, which would clip a long TOC sitting inline in a normal content flow instead of beside it.
- `wb-section-nav` is also what the shipped `WBSectionNav` module in `webblocks-ui.js` already keys off — the exact bundle the public layout already loads. It self-initializes on any `.wb-section-nav` it finds and live-updates `.is-active` / `aria-current="location"` on scroll, purely by matching a link's `href="#id"` against `document.getElementById(id)`. Using the right class name is the entire change: no JavaScript is owned by this package, and the hardcoded English chrome is gone with it — the primitive has no description line to begin with.

## 1.46.2

- **TOC scanned the whole page instead of the slot it was placed in.** A TOC in `sidebar` happily listed headings that actually live in `main` — the block described the page, not the slot it was in, which is why a TOC placed in `sidebar` on a `default`-layout page rendered at the bottom: sidebar comes after main in that shell, and TOC never noticed its headings weren't part of that content. `publicTocHeadingBlocks()` now scopes to the TOC's own `slot_type_id`.
- **TOC links could come back in the wrong order once an article had more than one section.** Heading order was a flat sort by `(sort_order, id)`, but `sort_order` is scoped per `(page, slot, parent)` everywhere blocks get created — two headings under different `section` containers both start counting from 0. TOC now walks its slot's block tree in real document order: each parent's own children first, each level sorted by `(sort_order, id)`.
- `toc` is a system block type now, joining `comments`/`rating`/`breadcrumb`/`navigation-auto`/`header-actions` — blocks whose content is derived from context rather than freely authored. It stays exactly as placeable and deletable on a page as before; `is_system` only makes the block *type* read-only in `Admin -> Block Types`.
- A TOC placed inside a Shared Slot now renders empty rather than doing anything unexpected: a Shared Slot's block tree lives on a separate hidden source page, never on the consuming page's own blocks, so there is nothing in scope to scan. Not a supported combination either way.
- Eight documentation lines describing the old "same page" scan are corrected to "same slot," including `docs/inventory.md`, the API-served AI authoring contract.

## 1.46.1

- **The Internal Content API could bind a page slot to a Shared Slot and never release it.** `source_type` was writable only on the session-authenticated admin route, so a token client could create a reference that nothing in its own API could remove: the slot stayed bound and the Shared Slot stayed undeletable until someone opened every consuming page by hand. `PUT /webadmin/api/pages/{page}/slots/{slot}/source` writes all three source types — `page`, `shared_slot`, `disabled` — so the field has one endpoint rather than a write path per value.
- `content.apply` covers it; `source_type=shared_slot` additionally requires `shared-slots.write` and delegates to the existing assign endpoint, so the compatibility rules, the human-only block guard, and the capability gate stay in one place instead of being restated.
- Detaching clears `shared_slot_id` and leaves page-owned blocks untouched: `page` renders them again and `disabled` keeps the slot wrapper with nothing inside. Discovery and the OpenAPI schema advertise the endpoint, and the assign endpoint gained the `x-required-capability` it had been missing.

## 1.46.0

- **CMS core no longer knows the name of any plugin.** Two first-party plugins were wired into core by handle: `PluginRouteRegistrar` registered nine WebBlocks UI Manager admin routes itself instead of loading the plugin's route file, `PluginRouteFallbackController` carried a method per plugin naming its controller classes and restating each route's permission check, and `routes/public.php` hardcoded the whole WebBlocks Commerce storefront. Every one of them named a class in the plugin's package, so a plugin that renamed its own namespace — as both have now done — turned its own pages into 404s with nothing in core to say why.
- The plugin route fallback is generic. It still exists for the two cases that need it, a cached route table and a provider left over from the version an update replaced, but it now rehydrates the plugin's own routes and runs whichever one matches, under that route's own middleware. An authorization rule is enforced where it is declared instead of being copied into core, and the fallback serves every plugin rather than the two it had been taught.
- **`routes.webhooks`: a plugin can own a third-party callback.** A payment gateway calling back after a customer pays carries no session, so it cannot carry a CSRF token, and it is not a bearer-token client either — it fits neither `routes.public` nor `routes.api`. Previously the only way to a working callback was for core to hardcode the endpoint and add its path to a global CSRF exemption list. A plugin now declares the file, and the registrar drops the check from that group alone: same prefix, same throttle, same `install.required`, CSRF and nothing else relaxed.
- The exemption is attributable. It is applied by removing the middleware from one route group rather than by adding paths to a list, so it covers the routes the plugin declared and cannot widen to a path that merely resembles them.
- Verifying the caller stays with the plugin. A webhook is a notification, not proof of payment, and core is not in a position to check a signature it has no key for.
- Removed the `commerce` reserved prefix from the redirect-manager catch-all protection and from the reserved page-slug segments. Reserving a first segment for a plugin that no longer has one there only stopped someone publishing a page at `/commerce`.
- **`plugins` is a reserved page-slug segment now, and was not before.** Every plugin public route mounts under `/plugins/{handle}`, and public pages are served by a dynamic `{slug}` route — so a page published at `/plugins/anything` and a plugin's own endpoint were two routes competing for one path, with the winner decided by registration order. The segment that was reserved was the one belonging to a single plugin's storefront; the one shared by every plugin was not.
- **A Shared Slot tells you which pages it serves.** The delete confirmation reports that fifteen page slots still reference the slot and stops there, which makes the block visible but not actionable — you know the delete is refused and have no way to reach the fifteen pages standing in the way. The list grows a Usage column with a page count, and the Actions column an icon opening a modal that lists the consuming pages: title linked to Edit Page, path, which slot it fills, and page status. The action is inert at zero rather than opening an empty modal, and the blocked delete warning now points at it.
- The slot's own hidden source page is filtered out of that list — it has no slot source an operator can change — and the page slots are eager loaded onto the paginated collection, since every row renders its own modal and this would otherwise be a query per row.

## 1.45.7

- **Deleting a Shared Slot asked through the browser's own dialog.** "Delete this Shared Slot?" — no name, no handle, and no hint that the server refuses the delete while a page slot still references it, which you found out by pressing OK and landing on a validation error. Ten destructive actions now open the CMS confirmation modal and name the record they are about to act on: Shared Slot delete and revision restore, block delete from the list and from the page outline, locale delete, navigation item delete, page revision restore, backup restore, and restore-history delete.
- The Shared Slot delete modal reports how many page slots still reference the slot and disables its own submit when there are any, so the block the controller already enforces is visible before the click rather than after it.
- The backup restore acknowledgement moved into the modal. It is the checkbox the server actually validates, so it belongs in the form that posts rather than sitting on the page behind a `confirm()` that duplicated the same question.
- `form-actions` dropped its `deleteConfirm` prop. Nothing in the package passed it, and leaving it in place would keep a supported route back to `window.confirm`.
- `DestructiveConfirmationModalTest` sweeps every Blade view for a `confirm(` call — that is what caught the two Shared Slot revision screens after the delete itself was already done — and asserts each converted screen registers the modal id its trigger targets, since a trigger whose modal is never pushed is a dead button.

## 1.45.6

- **The capability badges on CMS API Tokens were server-rendered and then never updated.** Ticking every box in a group left its badge reading `0/5`, and the `8/28 selected` total beside the Capabilities heading stayed at whatever the page loaded with — so the only way to know what a token was about to get was to open all six accordions and count. `api-token-capabilities.js` recomputes each group badge and the total on every change, in the Create Token card and in each Edit API Token modal, through one delegated listener so modals in the overlay root are covered too.
- Create Token now starts with every grantable capability ticked instead of just the eight in Page building. Building a token meant opening each accordion and ticking its boxes one at a time; unticking what a token must not have is the shorter path. Publishing / destructive actions and System safety start ticked as well — they carry their "grant only when explicitly needed" copy, and that is now a prompt to untick rather than to tick.

## 1.45.5

- **A plugin could declare a block type and still have no way to place it.** Block pickers read the `wbcms_block_types` catalog, and `PluginBlockCatalog` only ever filtered that list — it hid a plugin's blocks while the plugin was disabled, but nothing anywhere wrote the row in the first place. A plugin could ship a block, both its views, and its render path, and the block simply never appeared in any picker. `PluginBlockTypeCatalogSyncer` writes the rows now, and `PluginRuntimeRefresher` runs it, so install, enable, disable, setup, and update all end with the catalog matching what the installed plugins declare.
- Rows are written for every installed plugin, enabled or not. Placement is already gated by the catalog filter, so a disabled plugin's block still stays out of pickers — and a block already placed on a page keeps a type row to resolve through instead of losing it the moment its plugin is switched off.
- A re-sync corrects what the plugin owns (`name`, `description`, `source_type`, `is_system`, `is_container`) and leaves `category`, `sort_order`, and `status` as the operator left them. Repairing a catalog should not silently republish a block someone set to draft to hide, or drag it back out of the tab they moved it to.
- `webblocks:catalog-repair --plugin-block-types`, included in `--all`, repairs installs that predate this — which is every install with a plugin block on it today. Updates already run `--all`, so the rows appear without an operator doing anything.
- The syncer refuses to write over a shipped core slug. A namespaced plugin handle cannot collide with one by accident, but "cannot happen" is a poor reason to let a malformed plugin rewrite the Hero block.

## 1.45.4

- **Every export failed validation.** The page picker always submits one empty `page_ids[]`, so that ticking nothing arrives as an explicit empty selection rather than as no selection at all — which means the whole site. That marker is not an id, and it hit `page_ids.*|integer`: "The page_ids.0 field must be an integer", on every export, whatever was ticked. The marker is filtered before validation now, and an empty selection still reaches the exporter as an empty selection.
- The tests around the picker read source strings and never submitted the form, which is exactly why they stayed green. `SiteExportRequestTest` validates the payload the form actually sends, including the marker, a real id, and rubbish that must still be rejected.

## 1.45.3

- **Every checkbox in the admin had been unstyled.** The views wrote `wb-checkbox` in 17 files; the UI's primitive is `wb-check`, one of `wb-check` / `wb-radio` / `wb-switch`, and `wb-checkbox` matches no rule anywhere. A class name that matches nothing fails silently — the markup renders and the page looks nearly right — so it took a table of seventy of them collapsing into wrapped text for anyone to notice. Renamed, and the CMS is no longer inconsistent with itself: it already used `wb-check` correctly in two places, and Herne Panel has used it in 17 all along.
- `UiClassContractTest` now fails on any `wb-` class in an admin view that no stylesheet defines. The admin loads the UI from a CDN, so it compares against `tests/fixtures/webblocks-ui-classes.txt`, a snapshot of the pinned runtime's class names; moving `Herne::UI_VERSION`'s counterpart `WebBlocks::UI_VERSION` without regenerating the snapshot fails too, so the check can never silently drift from the stylesheet the admin actually loads.
- The 56 class names still matching nothing are frozen in `tests/fixtures/known-unstyled-classes.txt` as a baseline that may only shrink — a name that becomes defined, or stops being used, fails the test rather than lingering. Some are probably JS hooks rather than style hooks; each needs its own look, which is not this release.

## 1.45.2

- The export page picker gives its list the room. The selected count moved up beside the heading, the standing paragraph under the table is gone — the archived-pages rule is visible in the table as unticked rows — and the media hint is a field hint rather than a paragraph. Eight rows are in view instead of five.

## 1.45.1

- **The export page picker was unreadable.** It stacked `wb-checkbox` labels, and that class has no styles anywhere in the product — seventy of them collapsed into wrapped inline text that ran over the fields below. The picker is a `wb-table` now: a row per page, a column each for the tick, the title, the status badge and the path, in a scrolling card. `wb-scroll-y` and `wb-badge-sm`, also used and also undefined, are gone with it.
- Both export screens show the same picker. Export / Import had it and Sites did not, which is the kind of difference nobody notices until an export from one of them quietly contains something the other would have excluded. The page list moved into `ExportablePages` so there is one source for both.

## 1.45.0

- **A site transfer carried the site's content and almost none of the site.** The export wrote seven fields for the site row — id, name, handle, domain, is_primary and timestamps — so five of the nine Edit Site tabs never travelled. An imported site arrived with no brand palette, no theme preset, no SEO defaults, no head code, no contact address and no branding, then rendered in the product default theme while the admin showed a complete import. All of those fields are exported now, and the importer applies them.
- Favicon and social image are media ids in the source install, and the site row is written before its media exists, so they are rebound in their own `site_branding` phase once the asset map is populated.
- **The export shipped `site.css` and `site.js` and nothing else under the site's directory.** A stylesheet declaring `@font-face` therefore arrived without a single font file. The whole of `public/site/{handle}` travels now, bounded by `webblocks-cms.export.site_asset_max_bytes` (50 MB by default) so an oversized directory stops the export with a message instead of producing a package nobody can upload.
- Copied stylesheets are rebased onto the importing site's handle. Site assets reference each other by absolute public path, so a site imported under a new handle previously had every font present on disk and 404 in the browser — indistinguishable from not shipping them. Only `.css` and `.js` are rewritten, and only when the handle actually changed.
- The two-filename allowlist behind that restriction existed in **three** places — the export builder, the archive builder and the importer. Generalising two of them was not enough; a test now asserts none of the three restricts site assets by filename.
- **A failed site-asset write no longer reports success.** `mkdir()` and `file_put_contents()` had their results discarded and the file was counted as copied either way, so a site could import with none of its assets on disk and nothing anywhere saying so. Both are checked, and an entry whose path the importer cannot resolve raises instead of being skipped.
- **The export screen lets you choose which pages go into the package.** Archived pages start unticked, with All / Published only / None shortcuts. On a site built through staged updates the discarded drafts are the bulk of the package: on this project's own site, 49 of 74 pages carried 73% of the blocks and translations, and excluding them took the import from 28.8s to 11.3s. Omitting the selection entirely still exports the whole site, so the CLI and the API are unchanged.

## 1.44.0

- **A site import now runs as resumable steps with a progress modal, instead of one transaction inside one request.** The old shape had no way to report progress even in principle: all fifteen phases ran inside a single `DB::transaction`, so nothing was visible to another connection until it committed and the import record read `validated` from start to finish. Working and hung looked identical, and behind Nginx a long import ended as a bare 504 with the transaction rolled back and the copied media left orphaned.
- Run import opens a modal that drives the import a step at a time and reports the phase it is on with real row counts — "Importing blocks, 12480 / 28607 (43%)". It uses the `wb-progress-bar` primitive from WebBlocks UI, so it adds no CSS of its own.
- Every step commits. Closing the tab pauses the import where it is rather than destroying it: the import record carries its own cursor (`resume_phase`, `resume_offset`, `resume_state`) and the screen offers **Resume import** or **Discard the partial site**. `site:import --resume={id}` does the same from the CLI.
- `SiteImportPlan` holds the phase order, and two positions in it are load-bearing. `domains` runs **last**: a site is only reachable through a `SiteDomain` row and `Site` has no published flag, so an interrupted import is never addressable on its real hostname. `search_index` runs after all content and before domains, as the one pass that builds the index now that writes defer it.
- The fifteen phase methods are unchanged; the step runner calls them with a sliced payload. Two passes had to be split out because they are whole-map work that a slice must not repeat: linking block parents (`wireBlockParents`), and normalising canonical translation storage. The second one was a real defect found in testing — run per slice, it gives every block still awaiting its translation a placeholder canonical row, and the next slice then collides with that placeholder on the `(block_id, locale_id)` unique index.
- Discarding a partial import deletes its site through `SiteDeleteService` — the one audited deletion path, blockers included — plus the media rows and copied files, which are install-scoped and would otherwise be collected by nothing. The package stays and can be imported again.
- Verified against this project's own 22-page site (7726 blocks, 4526 text translations): 28.8s uninterrupted, and an import killed at `blocks` offset 4000 and resumed in a fresh process produced an identical result — same block, translation, navigation and search-index counts, with all 22 index rows matching the hand-built site byte for byte.

## 1.43.2

- **Importing a site was quadratic, and the cost was the search index.** Every block, translation and slot save reindexes the whole page it belongs to — correct for an editor changing one block, ruinous for a bulk writer. Importing this project's own site (7726 blocks and 4526 text translations over 72 pages) therefore walked each page's full block tree once per row it wrote, and took **7m54s of pure CPU**. Behind a web request that is a 504 with a rolled-back transaction and orphaned media files; the import never had a chance to finish.
- `PublicSearchIndexer::deferring()` runs a bulk write with the reactive path switched off. It is a nesting-safe counter released in a `finally`, so a failed import resumes indexing. Only `refreshPage()` and `refreshSharedSlot()` — the entry points the ten model save hooks call — honour it. `rebuild()` and `rebuildPage()` never do: they are what the bulk writer calls when it is finished, and gating them would leave the imported pages out of the index permanently.
- The site import now defers its transaction and rebuilds the index **once after the commit**, so the work reads committed rows and stays outside the transaction. Same import: **28s**, 16.6x faster, with an index that is byte-identical to the incrementally built one (22 rows, same 215592 characters of content, zero rows differing in either direction).
- The gate lives in the indexer rather than in the models, so no save hook changed and any future bulk writer gets the same escape.

## 1.43.1

- Give each site its own timezone. `System Settings` held one timezone for the whole install, which is wrong for a multisite install whose sites run in different regions and blocks anything time-bound from being correct. Sites now carry a nullable `timezone` column with a picker on the Edit Site form; blank keeps following the install.
- Read it through `Site::resolvedTimezone()`, which returns the site value or falls back to the system setting. The raw `timezone` attribute stays null when unset, so "follow the install" remains distinguishable from an explicit choice that happens to match the install default — a distinction that matters when the install timezone later changes.
- Ship the column in all three migration paths: the alter migration for source-maintained installs, the `updates/` ensure migration for System Updates consumers, and the fresh-install schema.

## 1.43.0

- Let a plugin own a visitor-facing surface. `PluginDefinition::publicRoutes()` (manifest key `routes.public`) mounts a plugin's public route file under `/plugins/{handle}`, with names under `webblocks.plugins.{plugin_handle}.public.*`. The prefix is one reserved first segment shared by all plugins, so a plugin endpoint cannot shadow a page slug — public pages are served by dynamic `{slug}` routes, and an unprefixed plugin route would compete with real content. Until now the only way to ship a public plugin endpoint was to hardcode it in core `routes/public.php`, which is how the commerce bridge got there.
- Apply the public middleware stack in the registrar rather than trusting each plugin to assemble it: `web`, `install.required`, and a `plugin-public-routes` throttle default of 60/minute per IP and plugin, configurable through `webblocks-plugins.public_routes.rate_limit_per_minute`. A plugin can add a stricter per-route throttle and both apply. CSRF stays on — these serve browser forms, not the bearer-token clients `routes.api` serves.
- Honor the `admin_view` and `public_view` a plugin block type declares. Both were already parsed off the manifest and then ignored, so a plugin block could only render by mirroring the core view directory layout and guessing the filename that matches its catalog slug. `Block::publicRenderView()` and `Block::adminFormView()` now consult the plugin block registry first; a declared view that does not resolve falls back to the old convention instead of throwing mid-render.
- Memoize the enabled plugin block lookup in `PluginBlockCatalog`. `PluginRegistry::enabled()` deep-clones every definition it returns, which is affordable on an admin screen and not on a per-block render path. `PluginRuntimeRefresher` already forgets this singleton, so the memo cannot outlive a plugin install, enable, or update.
- Document the appointments plugin design in `docs/appointments-plugin-plan.md`. Booking ships as a plugin, not core: scheduling is a business domain, and the plugin boundary already forbids domain capabilities in core. The two extension points above are the first two phases of that plan.

## 1.42.8

- Fold the Update history accordion into the System Updates card. It used to render outside `section.wb-card` as an unframed strip orphaned below the card; it is now the last element of the card body, so the screen reads as one card in order: preflight → state → release notes → Update history. Run-log `wb-modal`s stay outside the card so overlays keep their own stacking context.
- Move the failing-preflight callout to the top of the card body, matching the order the shared `webblocks-publisher-client` view already used — the two System Updates surfaces in the fleet no longer disagree about where the pre-run warning goes.
- Stop rendering the history accordion when no runs are recorded. A fresh install used to show an empty `Update history (0)` accordion whose only content was "No update runs have been recorded yet."; the accordion is now omitted entirely and the `updates.no_update_runs` string is retired from all three locales.

## 1.42.7

- Move the pinned WebBlocks UI runtime from `v2.16.2` to `v2.16.3`, where `WBUpdateIndicator` reports a failed status fetch — `console.warn` naming the endpoint, plus `data-wb-update-indicator-state="error"` on the element — instead of swallowing it in an empty `catch`. A 404, a redirect to a login page (which arrives as 200 HTML and throws on parse) and a genuine "no update available" used to be indistinguishable: the navbar badge simply never appeared.

## 1.42.6

- Fix the navbar "update available" badge outliving the update it advertised. The badge is cached for an hour, and while the update controller already cleared it on a successful run, a request served between the apply and the worker recycling still runs the pre-update code: it re-checks, still reports itself as the old version, and re-caches the finished update for another hour. `AdminUpdateIndicator` now drops and recomputes a cached `update_available` whose version is not newer than the installed one, using the same lenient normalization as the update check (`v1.2.3` == `1.2.3`). This is the port of the guard shipped in `webblocks-publisher-client` 1.0.4 — the CMS runs its own engine and does not consume that package, so it needed the fix separately.

## 1.42.5

- Fix the Appearance tab, which 1.42.4 shipped broken: the font-picker setup used a block `@php`, Blade left the opening directive in the compiled view as text, and the tab rendered with `$fontOptions` and `$installedFontCount` undefined. The assignments use the inline `@php(...)` form now.
- Add `SiteFormCompilesTest`, which compiles the site form, the theme tab and the admin layout and fails if any directive survives compilation. The structure tests read the Blade as text, so nothing in the suite had ever compiled it.

## 1.42.4

- Render the brand colour fields as a fixed swatch beside a hex field. They carried `wb-input`, which stretched the native colour well to full width and made it read as a rule above the box rather than a colour control.
- Turn the typeface fields into pickers. `InstalledFonts` reads the `@font-face` families out of the site CSS asset and offers those alongside the system stacks that need no download; a hand-written stack stays available behind a Custom option. A site that loads no webfonts now says so and points at Assets instead of expecting the operator to type a family from memory.
- Move Assets before Appearance in the Edit Site tab strip, matching the order the two are used in: declare the faces, then choose them.
- Make the theme preview follow the preset select. The admin layout did not load `cms/css/public.css`, so the `[data-wb-public-theme-preview]` blocks that colour the preview never applied and changing the preset showed nothing. The layout loads it now — every rule in it is scoped to `[data-wb-public-theme]`, `[data-wb-public-theme-preview]` or `.wb-public-site-header`, none of which exist in admin chrome — and the preview island, its badge and its body-hook line update on change.

## 1.42.3

- Fix the Edit Site tab strip: 1.42.2 left the brand palette panel without its closing `</div>`, so every panel to its right nested inside it and never appeared, and `SiteController` kept a second literal tab list that never learned the new key, so the tab itself fell back to Site. Both are gone.
- Merge the brand palette and the theme preset into one `Appearance` tab, in the order the layers apply: preset first, palette below it overriding the roles it covers. Two separate tabs hid that relationship — a preset change looked like it did nothing when the palette was quietly overriding it. Branding keeps the site's name, tagline, favicon and social image.
- Make `Site::ADMIN_FORM_TABS` the single source for the strip; the controller whitelists against it and the form renders from it, so a new tab can no longer render a panel the controller refuses to select.
- Extend `SiteFormStructureTest` with the two guards that would have caught the regression: every panel must close its own markup, and the controller must not carry a second literal tab list.

## 1.42.2

- Give the brand palette its own `Brand palette` tab in `Sites -> Edit Site`, next to Branding. It shipped as a second card inside the Branding tab, where operators looked for it in the tab strip and did not find it. Branding keeps the site's name, tagline, favicon and social image; the palette tab owns the four brand colours and two font stacks. The tab is labelled in full rather than "Brand" so the two cannot be confused.

## 1.42.1

- Keep the brand palette card inside the branding tab of `Sites -> Edit Site`. It shipped in a second `wb-tabs-panel` carrying the branding tab key, leaving ten panels for nine tab buttons; the tab strip owns one panel per key, so a duplicate is a structural defect even where the browser renders both. Installs that still show the old form after updating are serving compiled Blade views from cache — clear them with `php artisan view:clear`.
- Ship the fifteen brand palette strings in Turkish and German; 1.42.0 added them in English only, so non-English admins fell back to English labels.
- Add `SiteFormStructureTest`: tab buttons and panels must line up one to one, the palette fields must live inside the branding panel, and every shipped locale must carry the palette strings.

## 1.42.0

- Add the site brand palette: `Sites -> Edit Site -> Branding` now takes four brand colours (accent, secondary accent, page background, text) and two font stacks (heading, body), and derives the rest of the public theme from them — hover/active states, soft tints, borders, muted text, surface layers, a readable foreground for every filled surface, and the complete dark-mode palette. Derivation is a pure function (`WebBlocks\Cms\Support\Theme\BrandPalette`) using sRGB mixing and WCAG relative luminance, so operators no longer hand-write `--wb-public-*` overrides into the site CSS asset or maintain a second palette for dark mode. Empty fields keep the selected public theme preset, so presets and partial palettes both keep working.
- Emit the resolved palette as one `<style id="wb-public-brand">` block in the public head, after `cms/css/public.css` and before the site CSS asset, so presets stay the base layer and hand-written site CSS can still override. The block also introduces `--wb-public-inverse-surface` / `--wb-public-inverse-text` for filled bands.
- Accept the six brand fields on `PATCH /webadmin/api/sites/{site}/branding` under the existing `site-settings.write` capability, and return a `brand_palette` object with the derived light/dark/font tokens plus the accent contrast ratio so operator tools can preview values without reimplementing the maths. Colours must be hex; font stacks are restricted to font names, quotes and commas so a stack cannot escape its declaration.
- Warn in the admin when the accent colour falls below a 4.5:1 contrast ratio against the page background instead of blocking the save, matching the existing site CSS mode-awareness warning model.

## 1.41.5

- Align the auth screens with the fleet's binding canonical string set (§5b pixel parity, 2026-07-26) in all three locales: subtitle becomes "Sign in to your :product account.", "Remember me" replaces "Remember this device", the forgot link gains its question mark, "Create an account" replaces "Create one", the forgot screen reads "Forgot your password?" and the reset screen "Choose a new password" with a dedicated "New password" label and a "Reset password" submit. Turkish strings also lose several long-standing i/ı typos. `guest.css` drops its wb-auth brand/mark sizing rules (geometry is owned by WebBlocks UI) and keeps only the temporary `wb-auth-brand-mark-on-surface` color rule until the UI ships that class.

## Archived releases

- 1.32.x archive: `docs/releases/changelog-1.32.md` in the independent `webblocks-cms-docs` repository.
- 1.31 and earlier archive: `docs/releases/changelog-1.31-and-earlier.md` in the independent `webblocks-cms-docs` repository.

## 1.41.4

- Align the auth screens with the fleet-standard §5b contract: password visibility on the login and reset screens now rides the WebBlocks UI runtime toggle (`data-wb-password-toggle`) instead of a hand-rolled inline script in the guest layout (script removed — the guest layout ships no JS of its own), the reset screen's two password fields gain the toggle, and failed inputs now carry the `wb-input-error` class alongside `aria-invalid`, so they actually render the error border. Markup only; no behavioral change to authentication.

## 1.41.3

- System update checks now include the runtime PHP and Laravel versions in the existing anonymous telemetry ping, so the Publisher's fleet analytics can chart the PHP distribution across installs. Runtime versions only — no domains, paths, or user data are sent, and telemetry can still be disabled with WEBBLOCKS_TELEMETRY=false.

## 1.41.2

- Fix the System Updates "What's new" panel repeating a release's description up to three times. A single-bullet release no longer re-renders its summary as a "Highlights" item, and the raw release-notes text is no longer shown in addition to the structured summary and groups. Rendering only; once installed it also cleans up how earlier releases display.

## 1.41.1

- Simplify the admin topbar user menu to an avatar-only trigger: the operator's name and email no longer render inline in the bar; clicking the avatar opens the same dropdown with profile (when available) and logout. Aligns the CMS operator admin with the fleet-standard topbar contract; no functional change.

## 1.41.0

- Make in-app System Updates a one-click flow: a single `Update to X` action now downloads, backs up, applies, migrates, and verifies the release in one run. The old two-phase prepare/continue/cancel flow and its separate pre-update backup download step are retired, along with the `system/updates/{continue,cancel,support-report}` admin endpoints and the super-admin support-report download.
- Take an automatic pre-update backup before every apply and automatically restore it when the apply fails. A failed-then-restored run is recorded with the new `restored` run status (`Failed, backup restored`); if the restore itself fails, the run stays `failed` with both error trails in the run log. Pre-update backups remain available on the Backups screen for manual download and restore.
- Redesign the System Updates screen to the fleet-standard v3 layout: a single status card, a folded "What's new" area with a per-version changelog accordion built from cumulative update-server changelog entries, one-click update with a backup note, and a non-dismissible interstitial that polls the update indicator until the updated app answers again.
- Add a server-backup advisory line next to the update action that links to the Backups screen, so operators are nudged to take a fresh full backup before a major update.
- Retire the source-maintained apply mode: `WEBBLOCKS_UPDATES_MIGRATION_STRATEGY` is ignored, in-app updates always target the canonical Composer package root `vendor/fklavyenet/webblocks-cms`, and package update migrations under `database/migrations/updates` always run when present. Source-maintained maintenance checkouts update through git/Composer, not the in-app updater.
- Reduce preflight to the checks that matter and surface them on the screen: database connection, ZIP and sodium extensions, PHP/Composer/process execution, application-root and workspace write access, and free disk space. The update action is available only when every check passes; the old blocker state machine is gone.

## 1.40.27

- Clean the drift out of `admin.css` (and `guest.css`) the same way `public.css` was cleaned, against WebBlocks UI 2.16.x:
  - Delete the local `.wb-action-group`/`.wb-table-actions` copies (shipped since 2.15/2.16.2, including the new inline-form rule) and the local `.wb-btn.is-busy` spinner block — the busy state plus its `data-wb-busy` submit-lock behavior now ship in UI (`WBBusySubmit`); the admin binder delegates to it for dynamic rebinds.
  - Delete the `wb-navbar-breadcrumb`/`-wrap` glue and its markup classes — the shipped breadcrumb base already handles shrink/wrap, and UI 2.16.0 added the missing long-word breaking on `wb-breadcrumb-link`.
  - Reduce the `#wb-overlay-root` patch block to the deliberate CMS backdrop policy only; the duplicated shipped pointer-events rules are gone, and the drawer `display:none` deviation is replaced by UI 2.16.1's accessible closed-drawer hiding (restoring the slide animation in admin).
  - Drop the dead `--wb-primary-hover`/`--wb-accent-contrast` tokens from the brand remaps; the one consumer now reads the shipped `--wb-accent-on`.
  - Bump the pinned UI version to v2.16.2.

## 1.40.26

- Finish the `public.css` drift cleanup: the stylesheet now holds only the public theme palettes plus a handful of deliberate host-glue rules (~250 lines, down from ~650 before the gallery round).
  - Public navbar mobile menu moves onto the shipped `wb-navbar-drawer` contract (UI 2.15.0): the navigation block renders a shipped `wb-navbar-toggle` wired through the generic `data-wb-collapse` runtime, pushes its drawer through the new `PublicNavbarDrawerRegistry`, and the navbar container renders it directly after its own `</nav>`. The dropdown-based `wb-cms-navbar-mobile-*` layer and its media queries are deleted. Mobile menus now open as a full-width drawer under the navbar.
  - Icon tones consume the shipped `wb-icon-tone-*` axis: the theme token block feeds `--wb-icon-tone-*` from the public tone palette and the six local tone classes are deleted; rendered markup is unchanged.
  - Theme component overrides (`.wb-card`, `.wb-badge`, `.wb-btn-primary`, `.wb-navbar`/`.wb-sidebar`, `.wb-text-muted`) are deleted — the token remap already cascades the same values — after adding the missing `--wb-primary`/`--wb-primary-dark`/`--wb-primary-soft` remaps (these aliases resolve at `:root`, which is why the button override had been load-bearing). The body-link `accent-text` rule stays as a documented, deliberate contrast choice.
  - Small helpers land on shipped equivalents: honeypot wrappers use `wb-sr-only`, cluster gap "none" uses the new `wb-gap-0`, items "stretch" uses the new `wb-items-stretch`, the card header icon row uses `wb-icon-card`, and the card-footer cluster span plus the vestigial link-list icon rule move to (or are covered by) the shipped source. Dead `.wb-public-footer-fallback` removed.
  - New `NavbarDrawerRenderingTest` covers the drawer contract (toggle wiring, drawer after `</nav>`, menu content in both lists, group label rows). Bump the pinned UI version to v2.15.0.

## 1.40.25

- Migrate the Gallery block onto the shipped WebBlocks UI `wb-gallery` pattern (UI 2.14.0) and delete the local gallery CSS layer (~170 lines) from `public/cms/css/public.css`. The editor-facing options are unchanged — column count, gap, media ratio, masonry/collage variants, and below/overlay/on-hover captions now render through the shipped modifiers (`wb-gallery--cols-*`, `--gap-*`, `--aspect-*`, `--masonry`/`--collage`, `--captions-overlay`/`--captions-hover` with `--overlay-solid`/`--overlay-none`) instead of a parallel `wb-*` reimplementation. Overlay captions use the shipped `wb-gallery-caption` scrim with a nested `wb-gallery-meta`; both lightbox and direct-link items now share the styled `wb-gallery-trigger`. Bump the pinned UI version to v2.14.1.

## 1.40.24

- Finish the WebBlocks UI conformance follow-ups from the block-renderer review. Remove the dead `wb-link` class from the remaining public renderers (Contact Info, Card Grid, Showcase List, and the fallback renderer) — plain anchors are already styled by the UI foundation, so output is unchanged. Delete the now-unused `public/cms/js/public/header-actions.js` and its package asset manifest entries; the shipped WebBlocks UI theme behavior owns the mode toggle. Refresh the block documentation (`public-block-render-markup.md`, `block-ui-renderer-contract.md`, `inventory.md`, `public-assets.md`) to match the shipped UI 2.13.0 vocabulary and the current renderers: real `wb-stat-meta` and `wb-cluster` kicker classes instead of retired `wb-stat-detail` / `wb-cms-public-kicker`, base `wb-rich-text` instead of the retired readable modifier, the direct-child Callout alert anatomy, and the neutral `wb-btn wb-btn-ghost wb-btn-icon` Header Actions markup with host-localized mode labels.

## 1.40.23

- Consume WebBlocks UI 2.13.0 and migrate the navbar/topbar utility controls onto its shared, context-neutral vocabulary, removing the CMS's local reimplementation. The admin topbar's icon actions (system-update indicator, color mode, theme settings, language, and user menu) now use the shipped `wb-btn wb-btn-ghost wb-btn-icon` primitive inside a `wb-cluster` instead of the project-local `wb-navbar-iconbar` / `wb-navbar-icon-trigger` classes, and the update indicator's status dot uses the shipped `wb-btn-dot` — so those local classes are gone from `admin.css`. The public Header Actions block and the admin color-mode toggle now drive theming through the shipped `data-wb-mode-cycle` behavior with host-localized `data-wb-mode-label-{light,dark,auto}` labels (English, German, Turkish), which retires the duplicated mode/accent logic in `public/cms/js/public/header-actions.js` (now inert, pending a later file removal). The bundled UI pin moves from 2.11.0 to 2.13.0.

## 1.40.22

- Align public block renderers with shipped WebBlocks UI 2.11.0 primitives and remove dead CSS classes, with no visual regressions. Stat Card now uses the real `wb-stat-meta` slot instead of the non-existent `wb-stat-detail`, drops the dead `wb-link` class, and shows a translatable "Learn more" label (English, German, Turkish) instead of hardcoded English. Rating stops putting the `wb-rating` primitive on its `wb-card` shell — a primitive-boundary violation that forced a flex column onto the card — and removes the unused `wb-public-rating` and `wb-public-rating-title` classes; the star display and input keep working through their own custom-property defaults. Rich Text drops the retired `wb-rich-text-readable` modifier and keeps the base `wb-rich-text` readable typography. Columns removes the dead `wb-public-contact-columns` class and its detection logic. Column Item's stats variant no longer renders the same text as both the label and the value when a subtitle is not set. Callout and Testimonial now match the shipped alert and card anatomy: alert title and body are direct `wb-alert` children, and the testimonial renders `wb-card` on its `blockquote` with a muted attribution footer.

## 1.40.21

- Make Container a width-only, layout-neutral primitive by default. Unset, legacy, `none`, and unknown flow values no longer add `wb-stack`; editors and API clients must select `Flow: Stack` explicitly when the Container itself should own vertical child rhythm. Existing explicit stack choices remain unchanged, while Grid, Cluster, and Stack children can now compose inside old Containers without an inherited flex-column layout fighting them.

## 1.40.20

- Upgrade WebBlocks UI to 2.11.0 and render block background images through its native opt-in `wb-background-media` primitive. Hero, Section, Card, CTA, Content Header, and Slide keep their existing Media Library, position, and overlay settings, while WebBlocks UI now owns cover and overlay presentation. Remove the duplicate CMS background-media CSS; CMS remains responsible only for safe media URLs and allowlisted settings.

## 1.40.19

- Add a **Head Code** tab to Site Settings, so the custom head HTML added in 1.40.17 can be read and edited in the admin instead of only through the API. It shipped API-only, which left the markup on a site invisible to anyone working in the panel — a setting that renders on every public page should not be editable exclusively by a token. The tab carries the same field, the same ~64 KB cap, and the same blank-clears behaviour as `PATCH /webadmin/api/sites/{site}/head`, and it is gated by the existing site-settings permission, so the API and the panel stay two doors to one setting rather than two behaviours. The panel states plainly that the markup is inserted verbatim and can run scripts on every page, because that is the point of the field and also its risk. English, German, and Turkish strings included.

## 1.40.18

- Fix the 1.40.17 custom head HTML column never reaching existing installs. The `custom_head_html` column shipped in `database/migrations` and `database/migrations/fresh`, but a package consumer install runs neither: System Update only runs `database/migrations/updates`. So 1.40.17 delivered the endpoint and the renderer with no column behind them, and `PATCH /webadmin/api/sites/{site}/head` answered every request with its "not available until the latest site schema has been applied" guard — code without schema, which is the failure the three-directory split exists to prevent. Adds the missing idempotent ensure-migration under `database/migrations/updates`, so the column arrives on upgrade. A test now drops the column and drives that update migration directly, asserting the upgrade path adds it and that re-running is a no-op, because a fresh-schema test can only ever prove the clean-install half.

## 1.40.17

- Add per-site **custom head HTML**, so operator-authored markup can be injected into the public `<head>` of every page on a site. Until now there was no way to place a raw head tag — an ownership/verification `<meta>`, an SEO tag, or an analytics/tag-manager snippet — through the CMS: branding covered only favicon and social image, and site assets covered only CSS/JS files, neither of which reaches `<head>` as markup. A new `custom_head_html` column on the site is emitted verbatim just before `</head>`, after the site CSS/JS, and is written through `PATCH /webadmin/api/sites/{site}/head` with `custom_head_html` under the existing `site-settings.write` capability. Sending an empty value clears it. The markup is raw and unescaped by design (that is the point of a verification tag or a script snippet), so it is trusted operator input and must never be populated from untrusted or visitor sources; it is capped at ~64 KB. The API discovery catalog, OpenAPI paths, and AI guide advertise the endpoint as the single supported way to inject head markup, so a client is not pushed toward hand-written content blocks or site CSS/JS that cannot carry a `<head>` tag.

## 1.40.16

- Upgrade the bundled WebBlocks UI to 2.10.3, so titles in a card-framed Link List use the stronger card-heading typography while the existing `span` markup and standard Link List typography stay unchanged. Structured CMS Link Lists such as the **Try next** card now match the visual emphasis of the older hand-written card links without requiring site-specific CSS or HTML blocks.

## 1.40.15

- Let a Link List show landscape artwork instead of only a small square. The row thumbnail was a fixed 4rem square, so 4:3 artwork was cropped by `object-fit: cover` and wide rows looked sparse next to their copy. A new **Thumbnail Size** setting on the Link List block adds `wb-link-list--thumb-wide` (WebBlocks UI 2.10.2), which gives the leading column a share of the row width and renders the image at a 4:3 ratio, so it grows with the list instead of staying pinned to a fixed size. The default stays square, so existing lists keep their current look, and the setting composes with the Row Layout and List Frame styles added in 1.40.10. Rows that show an icon rather than a thumbnail are deliberately left on the narrow column, because a wide track would strand the icon in empty space.
- `settings.thumb_size` is writable through `PATCH /webadmin/api/blocks/{block}` from the start, taking `wide` or clearing to the square default, so it ships advertised-and-writable rather than repeating the contract drift 1.40.12 was written to prevent.

## 1.40.14

- Open the remaining block settings to the API, and derive the endpoint's gate from the value rules instead of a hand-written list. `PATCH /webadmin/api/blocks/{block}` now accepts 58 settings fields across the block catalog, including Alert and Sidebar Footer variants, Cluster, Container, Section and Card layout settings, Header alignment and anchor, Code language, navigation `menu_key` and active matching, Rating title and controls, and Comments form settings. Each field takes exactly the values the admin form allows, and anything else clears the setting rather than storing a value no renderer reads. `BlockSettingsPatchPolicy` is now the single owner of both which fields are writable and what values they accept, so the gate cannot drift from the sanitizer the way it did in 1.40.10.
- Keep four settings closed on purpose, for the same reason rather than by omission. `contact_form.recipient_email`, `send_email_notification`, and `store_submissions` decide where form submissions are delivered and whether they are retained, and `comments.show_author_name` decides whether commenter names appear publicly. Those are decisions about other people's data, not presentation, so they stay with the admin rather than an API token. `rating.scale` stays closed for a different reason: the admin form hard-codes it to 5, so opening it through the API alone would let a value be stored that the admin can neither produce nor show.

## 1.40.13

- Let the API change Hero layout and Grid layout settings on an existing block. `settings.layout` and `settings.title_tag` on `hero`, and `settings.layout_name`, `settings.columns`, `settings.gap`, `settings.alternate_media_text_sections`, and `settings.alternate_start` on `grid`, were declared by the published contract and refused by `PATCH /webadmin/api/blocks/{block}`. The split Hero layout added in 1.40.6 could be chosen when a hero was created and never afterwards. Each field takes the values the admin form already allows, and anything else clears the setting rather than storing a value no renderer reads. Turning Grid alternating off drops the alternating start with it, matching the admin.

## 1.40.12

- Let the API change an existing block's icon and badge. `PATCH /webadmin/api/blocks/{block}` refused `settings.icon_slug`, `settings.icon_tone`, and `settings.badge_tone` on all five icon-enabled block types, so an icon could be set when a block was created and never changed afterwards, even though the published contract advertised the fields. The endpoint now delegates to the icon normalizers `InternalContentApiOperations` has owned since 1.40.7 rather than growing a second set of icon rules, so an unknown slug is still refused and `icon_tone: default` still clears the tone.
- Record which block settings the API may write, and why the rest are refused. The PATCH allowlist and the published contract are separate hand-written lists that had drifted far apart: the contract declared 125 settings fields across 37 block types while the endpoint accepted a fraction of them, with no record of which gaps were deliberate. `BlockSettingsPatchPolicy` now names every refused field with a reason, separating the three `contact_form` delivery settings, which stay closed because an API token should not change where form submissions are sent or whether they are retained, from the fields that are only closed for want of a value rule. A contract sweep asserts every declared field is either patchable or recorded as closed, so a new setting can no longer ship advertised-but-unwritable the way the Link List styles did in 1.40.10.

## 1.40.11

- Fix the Link List styles being unwritable through the API. `PATCH /webadmin/api/blocks/{block}` keeps its own hand-written allowlist of settings fields, separate from the contract registry the published contract is built from, so the styles added in 1.40.10 were advertised by `content-contract` and then refused with `unsupported_block_settings_fields`. An API client was told to use fields the API rejected, and could only get the design by hand-writing a raw `html` block. The endpoint now accepts and sanitizes `settings.row_layout` and `settings.list_frame` for `link-list`; unknown values clear the style rather than store it, and fields the block type does not support are still refused.
- Fix two `docs/inventory.md` entries that had been wrong since the audit was taken at 1.40.2. It stated that no supported Card visual variant field existed, which stopped being true in 1.40.5 when the Card style select was added, and it predated both the Link List Item thumbnail and the Link List styles. The corrected entries are listed under a new Amendments section, so the audit baseline stays honest about what has and has not been re-checked.

## 1.40.10

- Add Row layout and List frame styles to the Link List block, so a structured link list can render as a compact card list instead of only as a directory index. Row layout `stacked` moves each row description under its title, beside any thumbnail or icon, replacing the wide description column. List frame `cards` gives each row its own card with spacing instead of one shared frame with separators. The two are independent and both default to the current look, so existing lists are unchanged. Previously this design could only be built by hand-writing a raw `html` block, which put the content outside the Media Library, translations, and the Internal Content API; the styles are settings, so the API can select them through `settings.row_layout` and `settings.list_frame`. Upgrades the bundled WebBlocks UI to v2.10.1, which adds the matching `wb-link-list--stacked` and `wb-link-list--cards` modifiers.

## 1.40.9

- Fix media pickers that silently discarded the chosen asset on save. `link-list-item` (the thumbnail added in 1.40.8), `cta`, and `content_header` all resolved `media_id` correctly and then re-added `asset_id => null` at the end of the admin request payload. `asset_id` is fillable and its setter writes `media_id`, so the trailing null was applied last and wiped the selection: the picker showed the image, the save reported success, and the block came back with no media. CTA and Content Header background images had been affected since before the thumbnail work; `hero`, `section`, `card`, and `image` were never affected. The three block branches no longer re-add `asset_id`, and a shared media assignment is now preserved rather than re-read from the locale form on a translated edit.
- Fix `link-list-item` media assignment through the Internal Content API, which still failed after 1.40.8 added the block type to the media rules. `InternalContentPlanService` kept its own hand-written copy of the direct media kind rules, so the plan path went on rejecting the thumbnail with "this block type does not support direct Media Library assignment". `InternalContentApiOperations` now owns the canonical rules and the plan service delegates to them, closing the same drift the icon list had in 1.40.7.

## 1.40.8

- Add an optional thumbnail to the Link List Item block, so a link row can lead with an image instead of an icon. The item editor gains a Media picker restricted to images, the thumbnail is stored on the canonical block `media_id` column, and the public renderer emits it as a `wb-link-list-thumb` image in the row's leading column. A thumbnail and an icon both claim that single column, so an uploaded thumbnail wins and the icon is skipped. The Internal Content API can assign the thumbnail through the existing `media_id` field, which previously rejected `link-list-item` outright.
- Fix link list rows that lead with an icon. The icon rendered into the row's main column and pushed the description onto its own line, because the renderer never emitted the leading-visual modifier. Rows with a thumbnail or an icon now carry `wb-link-list-item--media` and the icon carries `wb-link-list-icon`. Upgrades the bundled WebBlocks UI to v2.10.0, which adds the dedicated leading column.

## 1.40.7

- Fix public icon handling on the incremental block endpoints, which drifted from content apply. Adding a single block through `POST /webadmin/api/pages/{page}/slots/{slot}/blocks` or `POST /webadmin/api/shared-slots/{sharedSlot}/blocks` did not normalize or validate `settings.icon_slug` at all, so an unknown icon survived normalization and the public renderer silently skipped it, and `settings.icon_tone` was wrongly rejected on `feature-item` because the incremental block-type list omitted it. Icon normalization now has one owner: `InternalContentApiOperations` holds the canonical icon-enabled block type list plus the shared slug and tone normalizers, and the full content plan delegates to them instead of keeping a duplicate copy.

## 1.40.6

- Add a split Hero layout so a marketing intro can place its image beside the copy instead of behind it. Selecting the new Split layout renders the hero media as a `wb-promo-media` foreground image using the new WebBlocks UI `wb-promo--split` modifier, and skips the background image and overlay for that layout. The left and centered layouts keep using the same media as a background, so no new media field, relation, or migration was needed and the Internal Content API can select the layout through `settings.layout` with the existing `media_id`. Upgrades the bundled WebBlocks UI to v2.9.0.

## 1.40.5

- Fix Hero and CTA managed actions, which never rendered. The managed CTA buttons are created as `button_link` blocks, but the Hero renderer, the CTA renderer, the shared actions partial, and both admin editors filtered children for the unpublished `button` type, so every managed call to action was dropped before rendering and the admin CTA fields never prefilled from existing buttons. All five filters now accept `button` and `button_link`.
- Fix managed CTA storage shape. `button_link` resolves its href and target from block settings, but managed CTAs only wrote the legacy `button` columns, so an action that survived the filter still rendered without a URL. The shared `ManagedCtaSynchronizer` now writes `settings.url` and `settings.target` when the resolved button type is `button_link`, which also makes the Hero/CTA actions added through the Internal Content API in 1.40.4 render and stay editable.
- Add a visual style setting to the Card block. Cards now expose a Card style select (default, flat, muted, highlighted, accent) that renders the matching WebBlocks UI card variant class, mirroring how the Hero renderer already maps variants. The variant column was already accepted by validation and the API but was ignored by the card renderer and missing from the editor.

## 1.40.4

- Let the Internal Content API author Hero and CTA actions. `hero` and `cta` block payloads now accept optional `primary_cta` and `secondary_cta` objects (`{label, url}`, or `null` to clear), validated for a safe internal path or http(s) URL. They create the same managed `button_link` children the admin Page editor maintains, so an AI-built hero keeps its buttons editable in the normal block editor. Previously the API could not add a call to action to a Hero at all, because Hero only accepts managed `button` children and that type is not published in the catalog. The managed CTA logic moved out of the admin block controller into a shared `ManagedCtaSynchronizer` so the admin and every API create path share one behavior.
- Expose the Column Item subtitle field in the Columns editor. The Columns `stats` variant renders the child subtitle as the large stat value, but the editor never offered the field, so stat values silently fell back to the title.
- Document the `navigation-auto` block in the shared contract registry so it is discoverable through `GET /webadmin/api/block-types` and `GET /webadmin/api/content-contract`. It was a published catalog row with an admin form and public renderer but no documented contract.

## 1.40.3

- Ship `docs/inventory.md`, the AI-facing per-block design and authoring contract, and serve it to trusted tools through the new `GET /webadmin/api/inventory` endpoint as Markdown. API discovery links to it, recommends reading it first, and documents it in the AI guide and OpenAPI schema; the docs check now fails if the document goes missing.
- Make the `html` block human-only for the Internal Content API through one central product policy (`BlockTypeApiAuthoringPolicy`). Operators keep creating and editing Trusted HTML in the CMS admin and existing published blocks keep rendering, but no API mutation can create, update, replace, move, reorder, publish, or delete an HTML block, and no token capability overrides it. Rejections happen before any write, return HTTP 422 with the stable code `block_type_not_api_writable`, and leave no partial changes. The policy guards both block normalizers, existing-block PATCH, page and Shared Slot incremental create, reorder, subtree delete, Shared Slot clear-all, page and Shared Slot publish, draft slot replacement, staged update creation and promotion, Shared Slot assignment, and API page delete.
- Report `api_readable`, `api_writable`, and `authoring` for every block type in `GET /webadmin/api/block-types` and `GET /webadmin/api/content-contract` from the central policy, including the stable rejection code and restriction for `html`, and stop publishing writable examples for human-only blocks.

## 1.40.2

- Add Page Assets endpoints to the Internal Content API so trusted tools can list, attach, update, and detach a page's own `/site` CSS and JS files: `GET /webadmin/api/pages/{page}/assets`, `POST .../assets/{type}` (css or js), `PATCH .../assets/{pageAsset}`, and `DELETE .../assets/{pageAsset}`. Writes require the new opt-in `page-assets.write` capability. Paths reuse the existing page asset path validator, so only local `/site/...` paths with a matching `.css`/`.js` extension are accepted and external URLs, `javascript:`/`data:` paths, traversal, query strings, and fragments are rejected; the endpoint only attaches an existing file and never writes file contents. Every write captures a page revision.
- Document that content plans already support media by existing Media Library ID (`media_id`/`asset_id` plus Gallery `gallery_media_ids`/`gallery_items`, validated for existence and block-type kind compatibility), and mark the corresponding Phase 3 roadmap items delivered.

## 1.40.1

- Add an optional `create_restore_point` flag to `POST /webadmin/api/content/apply`. When set, the Internal Content API takes a full system backup (database plus uploads) restore point before applying the plan, so an operator can roll back from System -> Backups if an AI-generated apply goes wrong. It requires the new opt-in `backups.create` capability, validates the plan first so an invalid plan does not create a wasted backup, and aborts the apply with JSON 409 if the backup fails so content is never applied without the requested safety net. Successful responses include a `restore_point` summary, and the backup is recorded with a dedicated `content_apply` type. The API intentionally exposes only restore-point creation; restoring, downloading, and deleting backups stay in the operator admin UI.

## 1.40.0

- Add Shared Slot block topology endpoints to the Internal Content API (Phase 2B): `PATCH /webadmin/api/shared-slots/{sharedSlot}/blocks/reorder` reorders a sibling group (requires `shared-slots.write`), `DELETE .../blocks/{block}` removes one block subtree, and `DELETE .../blocks` clears every block for clear-and-replace (both deletes require `shared-slots.write` plus `content.blocks.delete`). Existing Shared Slot block content edits keep using `PATCH /blocks/{block}`. Every write rebuilds the slot's page assignments and captures a Shared Slot revision. Because Shared Slots have no draft-page concept, changes to already-published Shared Slot blocks affect every assigned page immediately, which is why deletion is gated behind the destructive `content.blocks.delete` capability.

## 1.39.0

- Redesign the public Rating block to use the new WebBlocks UI `wb-rating` star component: a read-only average shown as partially filled stars plus count, and a no-JS interactive star input that fills on hover up to the pointed star (each star still submits its own value, so the safe no-JavaScript flow is preserved). Upgrades the bundled WebBlocks UI to v2.8.0.
- Add an optional `Heading` setting to the Rating block so editors can show a title above the stars; leaving it empty keeps the previous behavior of composing a heading with a separate Header block.

## 1.38.1

- Fix the API token capabilities counter so it shows selected-of-total instead of selected-of-selected, and register the `content.blocks.delete` capability in the "Publishing and destructive actions" group so it is selectable in the token editor and counted in group and header totals.
- Collapse all API token capability groups by default on the Create Token form; previously the "Page building" group was always expanded and stretched the page.
- Add an Engagement overview landing page with Comments and Ratings summary cards (counts, pending review, average rating) and links to each list, and point the Engagement navigation item at it instead of opening Comments directly.
- Add search and rating-value filters to the Engagement Ratings page.

## 1.38.0

- Add draft-safe page block topology endpoints to the Internal Content API so trusted AI/operator tools can edit a draft page incrementally without sending a full content plan: `POST /webadmin/api/pages/{page}/slots/{slot}/blocks` adds a single block (with optional children), `PATCH .../blocks/reorder` renumbers a slot sibling group, and `DELETE .../blocks/{block}` removes a block subtree. Create and reorder require `content.apply`; deletion requires the new opt-in `content.blocks.delete` capability that is not part of the default page-building set. The endpoints operate only on draft pages and page-owned slots, reject Shared Slot-backed slots and Shared Slot source blocks, and capture a page revision on every write.

## 1.37.4

- Sync the shipped block type, slot type, page layout, and icon catalog automatically during System Updates by running `webblocks:catalog-repair --all` in the post-install flow, so a release can add catalog rows such as the engagement Rating and Comments block types without an operator running a manual command. The sync runs after cache clears, preserves custom catalog rows, and is best-effort so it cannot fail an otherwise successful update.

## 1.37.3

- Report site CSS and JavaScript assets as writable when `public/site` does not exist yet but CMS can create it through a writable parent directory, matching the first-write behavior of the asset API.
- Add the public session-cart bridge and SumUp webhook endpoint required by WebBlocks Commerce 0.8.0, while keeping every route inert unless the plugin is enabled.

## 1.37.2

- Restore OpenAPI schema generation for Plugin Catalog endpoints.

## 1.37.1

- Make the package-only Composer publishing wrapper load `WEBBLOCKS_PUBLISHER_TOKEN` from the project `.env` into its isolated Testbench process without sourcing or exposing unrelated environment values.
- Preserve signed update publishing in the package-only wrapper by passing `WEBBLOCKS_PUBLISHER_SIGNING_KEY` into Testbench and validating it during Publisher dry-runs.
- Expose bearer-authenticated Plugin Catalog list, detail, and checksum-verified install endpoints through the Internal Content API, using existing `plugins.read` and `plugins.install` capabilities and installing catalog packages disabled.
- Add one-click copy controls for the one-time CMS API token and local `.env` example, with localized accessible feedback and a legacy clipboard fallback.
- Repair package-native Engagement schema readiness during System Updates by idempotently renaming legacy unprefixed tables or creating the required `wbcms_comment_entries` and `wbcms_content_ratings` tables automatically.
- Harden image variants with accurate responsive widths, safe small-source cropping and codec fallback, focused cache invalidation, Gallery and social-image integration, and operational regeneration/pruning.
- Rate-limit admin sign-in and password-reset requests: failed logins lock per email+IP after a configurable threshold (cleared on success), with a per-IP backstop across the login, forgot-password, and reset-password endpoints. Tunable via `WEBBLOCKS_CMS_MAX_LOGIN_ATTEMPTS` and `WEBBLOCKS_CMS_LOGIN_DECAY_SECONDS`.
- Keep SVG out of the default media upload and remote-fetch allowlist; operators who trust every media-uploading account can opt back in with `WEBBLOCKS_CMS_ALLOW_SVG_UPLOADS=true`. Consolidate the accepted MIME allowlist into one place so uploads, the Internal Content API, and remote fetch stay in sync.
- Clarify plugin install wording in the README: catalog releases are checksum-verified and manual ZIPs are validated on upload and disabled by default.

## 1.37.0

- Make the public GitHub repository package-only: the repository root is now the `fklavyenet/webblocks-cms` Composer package, not a complete deployable Laravel application. New source installations should use Composer through Packagist.
- Keep existing Publisher/System Updates installations supported, including normal upgrades from the `1.36.1` compatibility release, without changing the CMS schema or pinned WebBlocks UI `v2.7.18` assets.
- Require historical clone-based installations to preserve their host `.env`, database, storage/uploads, plugins, project content, application files, and public overrides while following `UPGRADING.md`; the package repository must not replace host-owned state.

## 1.36.1

- Prepare existing installations for the future package-only repository layout with stricter update-archive safety checks and standalone Composer package readiness.
- Before the repository transition, install this compatibility release through the documented update path. A future repository checkout will no longer be a complete deployable Laravel application, so clone-based installations must not assume that a normal `git pull` across the cutover is safe.
- Preserve application-owned `.env`, database, storage, uploads, plugins, project content, and host files during any staged clone-to-Composer migration. Composer/package-native installs remain the supported source-consumption model, while Publisher/System Updates users should continue using the checksum/signature-verified update flow.

## 1.36.0

- Add CMS-managed image variants with responsive public image output, cached focal-point-aware crops, optimized media-picker thumbnails, and safe original-image fallbacks.
- Add focal-point editing and variant previews/regeneration to the Media edit screen in English, German, and Turkish.

## 1.35.5

- Render public Column Item icons beside their copy with the shipped WebBlocks UI `wb-icon-card` composition, reducing unnecessary card height without CMS-specific layout CSS.

## 1.35.4

- Pin WebBlocks UI to `v2.7.18`, add the canonical admin language switcher with immediate per-user locale updates, and migrate the authenticated topbar account control to `wb-user-menu`.

## 1.35.3

- Ship the first cryptographically signed WebBlocks CMS release now that the update publisher stores and serves the release signature, so installs that pin the maintainer public key verify update authenticity end to end.

## 1.35.2

- Enforce Ed25519 signature verification on System Updates by pinning the maintainer public key, so installs now reject any update package that is not signed by the release key in addition to the existing checksum check.
- Fix the System Plugins index table so the meta columns no longer break mid-word: the plugin name keeps its word boundaries, the version, source, and status stay on one line, and the health message wraps within its own column.

## 1.35.1

- Show the admin flash banner on the System Plugins index and detail pages so catalog updates, enable, disable, setup, and uninstall report their success or error outcome instead of completing silently.
- Confirm a plugin catalog update before it runs with a modal showing the installed and target version, and lock the confirm button with a spinner and progress label while the update is in flight so it cannot be double-submitted. Localized for English, German, and Turkish.

## 1.35.0

- Verify a detached Ed25519 signature and package checksum before applying a System Update, so tampered or corrupted update packages are rejected.
- Add the documented `cms_trans()` helper and plugin translation loading so first-party plugins can ship locale-aware `resources/lang` catalogs.
- Move visible WebBlocks Commerce and WebBlocks UI Manager admin surface copy onto plugin translation keys for English, German, and Turkish.
- Let the Internal Content API existing-block update endpoint write Image block `alt_text` and `caption` translation rows.
- Harden in-app System Updates so updater result and failure handling classes stay available after the package root is replaced and before Composer autoload metadata has fully settled.
- Add plugin API extensibility hooks so enabled plugins own their whole internal API surface: `PluginDefinition::apiRoutes()` mounts plugin route files under `/webadmin/api`, `apiDiscovery()` self-advertises endpoints in API discovery and OpenAPI, and `apiCapabilities()` contributes token capabilities and a token-UI permission group.
- Make Internal API token capabilities plugin-extensible: the grantable set, token permission groups, and OpenAPI/discovery now merge CMS core with capabilities contributed by enabled plugins, and commerce capabilities are no longer hardcoded in the CMS. Retire the CMS-core commerce API controller in favor of the plugin-owned one.
- Grow the WebBlocks Commerce plugin into an AI-first store: guarded order state machine with atomic inventory reservation and a stale-order expiry command, country-agnostic VAT snapshotted onto orders, a server-side multi-line cart with hosted checkout, multilingual product content sharing the CMS Site+Locale system, and a plugin-owned product/order/cart/translation API.

## 1.34.11

- Bumped CMS to `1.34.11`.
- Fix Engagement comment search so page matches use page translations instead of removed legacy page columns.
- Keep admin page-title lookups translation-aware on Engagement and Blocks listings, and align page slug accessors with the current translation.

## 1.34.10

- Bumped CMS to `1.34.10`.
- Add modal-confirmed bulk deletion to CMS Users so super admins can remove selected managed users faster.

## 1.34.9

- Bumped CMS to `1.34.9`.
- Scope `/webadmin/users` to CMS-managed users so host-only coexistence accounts stay out of CMS user management.

## 1.34.8

- Bumped CMS to `1.34.8`.
- Align CMS static icon classes with the pinned WebBlocks UI icon manifest and add a regression test for unknown `wb-icon-*` usage.

## 1.34.7

- Bumped CMS to `1.34.7`.
- Localize Locales, Page Layouts, and CMS API token capability screens through the authenticated admin locale.

## 1.34.6

- Bumped CMS to `1.34.6`.
- Localize Profile success flash messages through structured admin locale keys.

## 1.34.5

- Bumped CMS to `1.34.5`.
- Remove the legacy admin HTML localization bridge now that admin screens use structured native translation keys.
- Polish remaining Turkish and German admin locale diacritic artifacts found after the 1.34.4 locale pass.

## 1.34.4

- Bumped CMS to `1.34.4`.
- Polish Turkish and German admin locale copy for native diacritics, natural wording, and corrected fallback lookup keys.

## 1.34.3

- Bumped CMS to `1.34.3`.
- Preserve Turkish and German diacritics in admin locale copy instead of ASCII transliterations.

## 1.34.2

- Bumped CMS to `1.34.2`.
- Move Page details, duplicate, layout slot summary, and slot block delete modal copy onto structured admin locale keys.
- Move Navigation Items and Locales admin copy onto structured admin locale keys.
- Move column item editor and Page Layout admin copy onto structured admin locale keys.
- Move Page asset, import, inline block, and page form helper copy onto structured admin locale keys.
- Move Plugin Catalog, block type, domain, page move, and block form admin copy onto structured admin locale keys.
- Move Blocks, Block Types, and System Plugins listing copy onto structured admin locale keys.
- Move Block Type contract modal catalog, storage, translation, renderer, and gap copy onto structured admin locale keys.
- Move Page Layout Slot form identity, wrapper markup, trusted HTML, and status copy onto structured admin locale keys.
- Move Media asset picker controls, filters, empty states, upload, and modal actions onto structured admin locale keys.
- Move Page Slot block picker modal, tabs, search, table, and empty-state copy onto structured admin locale keys.
- Move Contact Messages listing filters, table, row delete, and bulk delete copy onto structured admin locale keys.
- Move System Plugin detail lifecycle, capabilities, settings, health, and uninstall copy onto structured admin locale keys.
- Move Contact Message detail, notification, classification, technical detail, and delete modal copy onto structured admin locale keys.
- Move Media edit preview, usage, metadata, file details, and delete modal copy onto structured admin locale keys.
- Move Page Slots card, source modal, and delete confirmation copy onto structured admin locale keys.
- Move Page Revision history copy onto structured admin locale keys.
- Move Page Slot block editor wrapper, locale, empty-state, and table copy onto structured admin locale keys.
- Move Page Translation form routing, SEO, Open Graph, and action copy onto structured admin locale keys.
- Move Shared Slot revision history and snapshot detail copy onto structured admin locale keys.
- Move Shared Slot block editor wrapper, locale, empty-state, and table copy onto structured admin locale keys.
- Move Shared Slots index, create, edit, and form copy onto structured admin locale keys.
- Move Search Index admin screen copy onto structured admin locale keys.
- Move Slot Types index copy onto structured admin locale keys.
- Move Site Clone and Delete admin copy onto structured admin locale keys.
- Move Site Domains, Site details, Site Assets, Public Theme, and Site Variables admin copy onto structured admin locale keys.
- Move Sites create/edit form tabs, branding, SEO, contact, and footer action copy onto structured admin locale keys.
- Move Page edit management, overview, publish modal, and translation table copy onto structured admin locale keys.
- Move System Settings general, project identity, mail, diagnostics, privacy, and runtime copy onto structured admin locale keys.
- Move Media Library listing, grid, preview, upload, fetch, folder, and bulk-delete copy onto structured admin locale keys.
- Move Visitor Reports admin screen copy onto structured admin locale keys for native translation readiness.
- Add a native-only admin translation audit mode that ignores the legacy HTML fallback map and blocks `LocalizeAdminHtml` removal until direct structured-key migration is complete.
- Move Profile, Slot Types, flash, and page action partial copy onto structured admin locale keys, bringing the admin translation audit to 100% coverage.
- Move System Icons index and edit modal copy onto structured admin locale keys.
- Move fallback, layout shell, content header, stat card, inline media/link, and shared icon badge block editor copy onto structured admin locale keys.
- Move Sidebar Nav Item, Sidebar Nav Group, and Sidebar Footer block editor copy onto structured admin locale keys.
- Move Users admin listing and form copy onto structured admin locale keys.
- Move Hero block editor copy onto structured admin locale keys.
- Move Gallery Items and Rich Text editor partial copy onto structured admin locale keys.
- Move Page Converter admin screen copy onto structured admin locale keys.
- Move Site Promotion admin screen copy onto structured admin locale keys.
- Move Plugin Catalog detail screen copy onto structured admin locale keys.
- Move CMS API Tokens main admin screen copy onto structured admin locale keys.
- Harden admin translation auditing so new admin Blade view families are discovered automatically and strict baseline checks fail on newly uncovered UI phrases.
- Add an admin translation quality gate script for German and Turkish admin locales.
- Move System Updates blocker copy and Export / Import admin screen copy onto structured admin locale keys.
- Move Columns, Link List, Feature Grid, and Contact Form block editor copy onto structured admin locale keys.
- Move Header Actions, Audio, Breadcrumb, and Download block editor copy onto structured admin locale keys.
- Move Link List Item, List, Table, Container, and Grid block editor copy onto structured admin locale keys.
- Move Runtime Status, Search Form, Sticky Navbar, Header, and Sticky Navbar settings copy onto structured admin locale keys.
- Move Accordion, Callout, Column Item, Download Inline, and Feature Item block editor copy onto structured admin locale keys.
- Document that the `LocalizeAdminHtml` bridge must be removed when admin translation migration is complete.
- Move Button Link, Trusted HTML, Section, Tabs, FAQ, Text, and TOC block editor copy onto structured admin locale keys.
- Move Slide and Gallery block settings copy onto structured admin locale keys.
- Move Sidebar and Navbar brand/navigation block editor copy onto structured admin locale keys.
- Move shared pagination and small block presentation settings copy onto structured admin locale keys.
- Move File, Video, Quote, Text Inline, and Feature Grid editor copy onto structured admin locale keys.
- Move Cluster and Slider block settings copy onto structured admin locale keys.
- Move CTA, Button, Navigation Auto, and shared background media editor copy onto structured admin locale keys.
- Move Image, Button Inline, Slide, Navigation Auto Inline, and API token capability copy onto structured admin locale keys.

## 1.34.1

- Bumped CMS to `1.34.1`.
- Move System Updates and Backups screen card, body, modal, action, and status copy onto the selected admin locale.
- Add regression coverage for localized System Updates and Backups admin screen body copy.

## 1.34.0

- Bumped CMS to `1.34.0`.
- Add an admin translation audit command for measuring hard-coded Blade UI copy coverage against the admin HTML fallback map.
- Broaden German and Turkish admin HTML fallback coverage to 100% for audited admin Blade UI copy across media, plugins, settings, visitor reports, contact messages, page/slot, site, revision, and system screens.

## 1.33.1

- Bumped CMS to `1.33.1`.
- Make Sites and Pages admin listing screens resolve primary screen, filter, table, and action copy from the selected admin locale.
- Add an admin HTML localization fallback so resource, system, media, user, locale, and report screens use the authenticated admin locale beyond the sidebar/topbar while deeper Blade migrations continue.

## 1.33.0

- Bumped CMS to `1.33.0`.
- Add the first file-based CMS translations layer for admin, public system copy, and block defaults.
- Add an install-wide admin panel language setting and use it in the admin shell/sidebar/topbar.
- Add per-user admin panel language preferences on the Profile screen, with system admin language fallback.
- Make public Search UI and Search Form defaults resolve copy from the current public locale.
- Make Contact Form default visitor labels resolve from the block translation catalog.
- Make public Comments and Rating system block copy and engagement success states resolve from the current public locale.
- Make CMS auth and password reset screens, auth validation copy, and reset email copy resolve from the admin locale.
- Make Dashboard and Engagement admin screens resolve visible interface copy from the admin locale.
- Make Contact Form, Comments, and Rating validation feedback resolve from the active public locale and keep engagement validation redirects on the relevant block.
- Make Engagement admin comment status flash messages resolve from the admin locale.
- Make the admin block type picker and Comments/Rating system block editor settings resolve copy from the admin locale.

## 1.32.246

- Bumped CMS to `1.32.246`.
- Render public page `<html lang>` from the page translation locale instead of the Laravel app fallback locale.

## 1.32.245

- Bumped CMS to `1.32.245`.
- Replace the Add/Edit Locale picker with a short standard language list and keep country variants/custom BCP 47 style tags behind custom locale details.
- Show the same locale picker on Edit Locale, with the current standard locale selected when available.
- Simplify Internal Content API locale options to the same curated standard language list.

## 1.32.244

- Bumped CMS to `1.32.244`.
- Add a searchable standard locale picker to the Add Locale admin form and expose the same locale option catalog through the Internal Content API.
- Broaden locale code validation to accept route-safe BCP 47 style tags such as `zh-hant-hk` while preserving custom locale support for operator cases.

## 1.32.243

- Bumped CMS to `1.32.243`.
- Fix the Site edit screen so site-level Branding media pickers render outside a block editor context instead of raising a 500 error.
- Preserve Contact Form submit and success copy from Internal Content API content plans, and use German default public form labels when rendering German locale pages.
- Add Internal Content API locale create/update endpoints with `site-settings.write` capability checks so migration tools can correct install locales before applying localized content.

## 1.32.242

- Bumped CMS to `1.32.242`.
- Preserve authored Gallery media order when Internal Content API plans assign `gallery_items` or `gallery_media_ids`.

## 1.32.241

- Bumped CMS to `1.32.241` and pinned WebBlocks UI to `v2.7.17`.
- Show a non-dismissible System Updates progress modal with the version path and shared WebBlocks UI spinner when an operator starts or continues an update.

## 1.32.240

- Bumped CMS to `1.32.240`.
- Center the Gallery lightbox `Viewer title` in the viewer header.

## 1.32.239

- Bumped CMS to `1.32.239`.
- Add a Gallery `Viewer title` setting so lightbox modals can show the current image collection name without restoring legacy public Gallery headings.
- Stop public Gallery rendering from exposing technical import notes such as `Imported from ... during ... migration` as item captions, overlay meta, or lightbox metadata.

## 1.32.238

- Bumped CMS to `1.32.238`.
- Make sibling alternating media/text Grid blocks share one parent sequence so reordering adjacent profile grids no longer preserves editor-selected per-grid left/right placement.

## 1.32.237

- Bumped CMS to `1.32.237`.
- Make alternating media/text Grid ordering work when the Grid directly contains a Slider and a text Section, matching existing editorial page structures.

## 1.32.236

- Bumped CMS to `1.32.236`.
- Keep alternating media/text Grid blocks on the normal `wb-grid` wrapper while reordering direct Section columns by detected media/text content.

## 1.32.235

- Bumped CMS to `1.32.235`.
- Add a Grid setting that renders direct Section children as alternating media/text rows, so editors can reorder sections without manually maintaining left/right slider and copy placement.

## 1.32.234

- Bumped CMS to `1.32.234`.
- Add mode-awareness analysis to canonical site CSS API responses so migration and new-site tools can catch hard-coded light palette regressions before marking a site complete.
- Pin WebBlocks UI `v2.7.16` and add native Navbar Navigation active indicator and active matching settings so current-page menu state can be made visible without site-specific CSS.

## 1.32.233

- Bumped CMS to `1.32.233`.
- Allow existing `header-actions` blocks to update search, mode, and accent toggle settings through the Internal Content API.

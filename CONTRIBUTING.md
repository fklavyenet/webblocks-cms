# Contributing

Contributions to the WebBlocks CMS package are welcome. By participating, you agree to the [Code of Conduct](CODE_OF_CONDUCT.md).

Search [existing issues](https://github.com/fklavyenet/webblocks-cms/issues) before reporting a bug or proposing a feature. Security reports must follow [SECURITY.md](SECURITY.md), never a public issue.

## Setup

Requirements are PHP 8.4, Composer 2, and SQLite support for tests.

```bash
git clone https://github.com/fklavyenet/webblocks-cms.git
cd webblocks-cms
composer install --no-interaction --prefer-dist
composer validate --strict
php tests/Support/check-node-dependencies.php
composer check-platform-reqs
composer format:test
composer test
```

This checkout is a reusable package, not a runnable Laravel application. Use a separate temporary Laravel host when a change needs full consumer verification. Do not add Node, Vite, Tailwind, npm, host application files, project-specific code, plugins, secrets, or generated dependencies to package source.

Keep changes focused, follow the existing two-space PHP style, add tests for behavior changes, and update user documentation in the independent `webblocks-cms-docs` repository when installation or supported behavior changes. User documentation and documentation assets do not belong in this package. The runtime AI authoring inventory is a product contract in `resources/contracts/inventory.md`.

Runtime code lives in `src/`; package configuration, migrations, assets, views, translations, routes, and stubs live in their matching root directories. Package-owned assets ship under `public/cms`. Do not introduce an outer `artisan`, `app/`, `project/`, `plugins/`, nested package path, Node build chain, or dependency on the private maintenance harness. Schema needed by runtime code must support fresh installs and package-native update migrations.

Run `composer test:language-pack` after changing English CMS or CMS updater
messages. Update the corresponding Russian translations and source fingerprints
in `scripts/language-packs/ru/messages.json`. Review the wording for changed source
messages even when the existing Russian text still fits. CI, pre-push and release
preparation run the same check. Build the separately distributed pack for the
matching CMS version using the instructions in `scripts/language-packs/ru/README.md`.

The package CI exercises the source tree, exported distribution, current Laravel consumer, and Laravel `13.46.*` resolution floor. Its reusable checks live under `tests/Support/` and clean their temporary directories.

For the temporary-workspace database-cache regression, run
`php tests/Support/check-temporary-workspace-cache-mysql.php` against a disposable
MySQL test server. `CMS_CLEANUP_TEST_HOST`, `CMS_CLEANUP_TEST_PORT`,
`CMS_CLEANUP_TEST_SOCKET`, `CMS_CLEANUP_TEST_USER` and
`CMS_CLEANUP_TEST_PASSWORD` select the connection. The script creates and removes
its own randomly named database and synthetic files; it never reads a host
environment or accepts an existing database. `--allow-mariadb` permits an
additional MariaDB compatibility run, which does not establish MySQL coverage.

For native public-read schema parity, run
`php tests/Support/check-public-read-schema-mysql.php` against a disposable MySQL
test server. The corresponding `CMS_PUBLIC_READ_TEST_HOST`,
`CMS_PUBLIC_READ_TEST_PORT`, `CMS_PUBLIC_READ_TEST_SOCKET`,
`CMS_PUBLIC_READ_TEST_USER` and `CMS_PUBLIC_READ_TEST_PASSWORD` select the
connection. It creates and removes its own random schema and checks native
table/view/case/prefix/qualified-name answers, DDL and request refresh, and bound
installation EXISTS query results. It never loads a host environment or accepts
an existing database. `--allow-mariadb` adds compatibility coverage only.

`php tests/Support/check-plugin-boot-reads-mysql.php` uses the same
`CMS_PUBLIC_READ_TEST_*` connection keys and disposable-database restriction. It
checks the native setup-status projection with a table prefix, canonical scalar
decoding, version-health reuse and DML/rollback refresh. Its optional
`--allow-mariadb` mode is additional compatibility coverage.

PHPUnit checks the rendered System Updates screen and serves its shared progress asset through the real route. These checks run in CI and the local pre-push hook without Node.js. They do not execute browser JavaScript.

Ordinary SQLite in-memory tests reuse immutable fresh-schema fixtures within one PHP process, keyed by complete configuration, loaded providers and the migration/runtime/dependency source fingerprint. A bounded 32-entry pool restores schema and seed rows into a separate connection for every case; no transaction wrapper is added. Custom package-provider overrides and migration listeners, migration/restore opt-outs, bridge schemas, nonempty databases, other engines and ordinary `RefreshDatabase` retain real migrations. Migration and restore tests set `protected bool $cacheFreshDatabaseSchema = false`. Set `WEBBLOCKS_CMS_TEST_FRESH_SCHEMA_SCOPE=class` for the former class-local cache boundary, or `WEBBLOCKS_CMS_TEST_FRESH_SCHEMA_CACHE=0` for fully uncached setup. Process isolation remains independent; no disk fixture or database connection is shared.

Reviewed backup, revision and cleanup behavior tests explicitly opt into `RefreshDatabaseFromSnapshot`. It reuses only the complete standard fresh migration result before Laravel starts its native test transaction; Laravel still owns transactions, nested commits, after-commit callbacks and rollback. Every case receives a separate pristine PDO, including after committed rows or DDL. Custom migration paths/providers, migration observers, Testbench database attributes, seeders, multiple connections, occupied databases and non-SQLite engines fall back to real migrations. The same cache opt-out and class-boundary controls apply. Migration behavior tests must keep the native uncached path. `RevisionStorageMetadataMigrationTest` keeps the repeatable upgrade scenario on that path; legacy bridge-schema query tests also retain native migrations.

The locale-restore and MCP fixture helpers coalesce search indexing only while preparing their data. Model events still run, and the final semantic index is checked against a normal rebuild before any scenario operation starts. Pure core/JSON Git doubles run with PHP `-n` to avoid loading extensions for each synthetic command; the real release entrypoints and commands retain their normal runtime.

`composer test` collects all failures. `composer test:fail-fast` uses the same XML, suites and fatal-issue policy, stopping at the first error, failure, warning, risky test, deprecation or notice. CI and pre-push use fail-fast; a successful run still executes the complete selection. CI retains independent matrix jobs. Pre-push runs product metadata and documentation snapshot gates before the long test process and retains its Pest-first runner selection. Use the collect-all command when a complete failure inventory is needed.

Set `WEBBLOCKS_CMS_TEST_PROFILE` to a local output filename to append JSONL timings without changing the test selection. The records contain test identifiers, process IDs, durations and configuration fingerprints, never configuration values. `full_setup`, `test_body` and `full_teardown` bracket the inherited lifecycle including subclass hooks; `setup` and `teardown` measure the shared Testbench portion. Migration misses, bypasses, snapshot capture and hits are nested measurements, not additional wall time. Use a fresh output filename for each run and compare the same tests with `WEBBLOCKS_CMS_TEST_FRESH_SCHEMA_CACHE=0`. Profiling and its output are test-only and excluded from distribution.

The standalone PHP Node/npm guard runs before the long tests in pre-push and CI, without Composer dependencies. It checks Git-tracked and non-ignored untracked files for package manifests/lockfiles, Node configuration, CommonJS tools, literal Node/npm commands, declared CI/container runtimes and Node/bare-package JavaScript imports. It ignores installed Git-ignored dependencies and prose/comments; native browser JavaScript, relative/URL module imports and package exclusion lists remain valid. Findings name files and lines without printing command arguments. This is a static dependency guard, not an interpreter for dynamically constructed commands.

## Interface copy

Use sentence case for CMS and first-party plugin admin page, card and dialog
headings, menus, tabs, form labels, table headings, buttons and breadcrumb
labels. Capitalize the first word and follow each locale's spelling rules.
Preserve product names, acronyms and case-sensitive identifiers. Write
**Page layouts** and **Save changes** in English and **Sayfa yerleşimleri**
and **Değişiklikleri kaydet** in Turkish. Preserve authored page and record
titles verbatim. Omit trailing periods on headings and short labels. Use
normal punctuation for complete sentences in feedback and help.

Write the intended letter case in source text or translations. Do not use
CSS `text-transform: uppercase`, `text-transform: capitalize` or equivalent
utilities.

Write the official short slogan **A modern block-based CMS** without a
trailing period. Use the shared `wb-breadcrumb` component with equal CSS
spacing on both sides of the decorative slash. Keep separators and spacing
characters out of translated breadcrumb labels.

## Public page titles

A nonblank localized page translation `seo_title` is the complete public title.
Preserve it verbatim, without an automatic site or CMS suffix. A blank SEO title
uses the localized page name followed by ` | ` and the site's label (first
nonblank `display_name`, `seo_title`, `name`). Do not append a label already
present as a case-insensitive brand phrase. Use the remaining value when either
part is missing; the host application name is the last fallback if both are
missing. Open Graph `og_title` remains an explicit override; otherwise it uses
the resolved public title. Page headings and breadcrumbs remain independent.
The public presenter owns this rule for pages, editor/API previews and SEO
reports. Record-owned automatic-page metadata and feature-owned System Page
runtime overrides retain their own explicit title contracts.

## Product browser identity and interface icons

Pass raw localized screen titles to the admin, guest and recovery layouts.
`WebBlocks::browserTitle()` composes `Page title - WebBlocks CMS`, or just
`WebBlocks CMS` for an empty title. The admin compatibility method
`SystemSettings::adminBrowserTitle()` delegates to it. Compose the suffix only
at the layout boundary; do not supply a precomposed `adminBrowserTitle` from a
controller. Keep the visible heading and current breadcrumb about the same
screen/record, with no product suffix. Preserve authored record names verbatim,
including names containing or ending with the product name.
Profile editing uses localized `Edit profile: :name` from the authenticated
account, including its current name after an update.

From 1.154.1, record screens use localized `Type/action: {record}` titles;
secondary record context follows ` — `. `AdminScreenTitle` composes raw titles
with locale-specific punctuation and preserves record names verbatim. Page
editing uses `Pages: {page}`; page blocks add the selected slot. Comment titles
use page name and comment ID, never author names or comment text. Export,
import and installation-backup details use record IDs; full archive filenames
remain in metadata. Page IDs remain in page details.

Workspace titles for Pages, site backups, domains, SEO audits and themes omit
site context on single-site installations. Multi-site workspaces add the selected
site (or All sites for page lists). Targeted site clone/delete titles always name
the target when selected. Application-file and theme-preview titles place the
multi-site parent before the application/theme name. Create/selection screens
without a record retain a generic action title. Browser title, H1 and current
breadcrumb share one raw screen title; explicit editor breadcrumbs retain return
URLs and use the same parent order, list → site → page. Use the shared
`admin.partials.screen-breadcrumb` for explicit parents; page-header does not
render breadcrumb arguments. These presentation rules grant no new permissions.


`partials.product-favicons` declares the approved CMS mark, independently of
theme/accent settings. The retained favicon files under `public/cms/brand/` are
`favicon.svg`, `favicon-16x16.png`, `favicon-32x32.png`, `favicon.ico` (16/32/48)
and `apple-touch-icon.png` (180). Their URLs carry a content hash. The SVG is
standalone artwork; shell brand SVGs remain separate. There is no CMS PWA
manifest, so this contract adds no installable-app icons. Assets stay under
`cms/brand`; publishing/synchronizing package assets must not replace a host's
root favicon. Existing standalone logo files remain for installed consumers.

These product rules cover panel, auth, installation, MCP consent, recovery and panel errors.
Public SEO titles, public preview titles, configured site favicons, host error
overrides and saved site-specific system/maintenance pages retain their own
identity. Public fallback errors keep site titles; only their existing packaged
favicon fallback uses the shared partial. The database-independent maintenance
fallback uses the CMS title helper and root-relative favicon URLs.

Shared icon concepts use these `wb-icon-` suffixes:

| Concept | Icon |
| --- | --- |
| Dashboard | `layout-dashboard` |
| Profile / users | `user-round` / `users` |
| Settings / security | `settings` / `shield-check` |
| Languages / pages and documents | `languages` / `file-text` |
| Extensions / history | `plug` / `history` |
| View / edit / delete | `eye` / `pencil` / `trash` |
| Add / save | `plus` / `save` |
| Search / copy | `search` / `copy` |
| Refresh and check for updates | `refresh-cw` |
| Download and install an update | `download` |
| External destination | `external-link` |

Validate static and selected icons against the bundled UI registry and CSS at
`public/cms/webblocks-ui/v2.39.0`. In this pin, `refresh-cw` is a shipped CSS
alias of registry icon `rotate-cw`, with the same mask; it is deliberately
absent as a separate registry entry. Do not patch the bundled runtime or seed
an extra catalog icon to disguise that distinction. Redo retains `rotate-cw`.
Plugin-owned icons and authored icon choices retain their catalog validation.

CMS domain icons remain distinct: sites/domains `globe`, blocks `blocks`,
shared slots `component`, navigation `network`, media `image`, code assets
`code`, notes `sticky-note`, dynamic sources `database`, jobs `clock`,
health `activity`, reports `bar-chart`, engagement `mouse-pointer-click`,
contact messages `mail`, tokens `key-round`, themes `palette`, layouts
`layout`, slot types `columns2`, block types `box`, embedded applications
`square-terminal`, icon catalog `sparkles`, backups `database-backup`,
cleanup `trash2`, and transfers `arrow-up-down`. System grouping keeps
`palette` and maintenance grouping keeps `file`; these headings describe
collections rather than Settings or Documents. Initial package installation
keeps `package`; update availability keeps `arrow-up-circle`.

Decorative icons use `aria-hidden="true"`. Icon-only native controls need a
localized accessible action name. Sidebar icons stay direct children at
18 by 18 px with the existing single 18 px child indent. Other controls keep
native WebBlocks UI dimensions. No new icon runtime or global CSS is needed.

## Navbar action composition

Admin navbar actions follow this left-to-right order in LTR layouts:
Search → System updates → Notifications → Site/context → Color mode →
Quick settings → Language → User. Use logical start-to-end order for RTL, keeping
the user menu at the inline end. Place the first seven controls in the navbar
action cluster and the avatar + chevron user menu in a separate trailing group.
Keep breadcrumbs and primary navigation outside this action group.

Omit unsupported, unavailable or unauthorized controls without placeholders;
keep the remaining relative order. Search needs a working destination or dialog,
and language selection needs multiple available locales. Notification counts
do not change positions. On narrow screens retain Search, Notifications, More
and User in that order when present. More contains System updates → Site/context →
Color mode → Quick settings → Language, with visible localized labels
and a pending-update indication when relevant. Retain access, keyboard/focus
order, readable context and touch targets without horizontal page overflow.
At 720 CSS px and below, hide the shared admin navbar breadcrumb and keep
navbar actions beside the navigation toggle without a forced second row.
Wider screens retain the breadcrumb; public breadcrumb blocks are unaffected.
Place the navigation toggle tooltip below its button using the shipped
`data-wb-tooltip-placement="bottom"` option, retaining its localized accessible name.

Public navbars use Search → Site/context → Saved items/favorites → Cart →
Visitor notifications → Visitor quick preferences → Color mode → Language →
Sign in/User, omitting features the site does not provide. Site-specific visitor
tools stay after context and before notifications. Keep a supported empty cart
accessible. Guests get Sign in and authenticated visitors get the user menu,
never both; sites without visitor accounts omit this entry. Installation updates
and admin settings do not belong in the public action group. Visitor preferences
remain separate from admin preferences and site-wide theme policy. On narrow
screens retain Search, Visitor notifications, More and Sign in/User; keep Cart
before Notifications when it is a primary task. Secondary More entries retain
their desktop relative order. Language links use locale routing and available
destinations, marking the active language. Primary site navigation remains
separate from these actions.

### Dropdown indicators

Every navbar dropdown trigger shows one visible down chevron at its inline end,
including icon-only notification, quick-settings, site, language, account and
More menu triggers. Keep the indicator visible on narrow screens. Reuse the
shipped component indicator without duplicating it; choose language and user
menu variants that retain their chevron. Preserve localized accessible names,
dropdown targets and the shared runtime's expanded-state behavior. Direct
links, search modal launchers and mode-cycle buttons have no dropdown chevron.
A site control that becomes a menu gains the chevron only in that menu state.
These composition rules apply to new and revised navbars. They do not assert
that existing admin or public templates have all been migrated, or require new
features, plugins or a UI version change.

## Text direction

Use `LocaleDirection::for()` for CMS-owned document roots and selected content
locales. Do not equate language-pack availability, panel language and public
content language. Use `dir="auto"` for unknown prose and explicit LTR isolation
for technical values. Keep physical media coordinates and explicitly named
left/right layout slots intact; mirror only semantic navigation icons.

The scoped direction assets adapt the current pinned UI's physical geometry.
Use supported placement attributes and shared overlay/tab APIs; never patch
vendored runtime files or add a competing focus or keyboard controller. Test
regional/script locale tags, mixed text, opposite panel/content languages,
narrow screens and LTR behavior. A dependency limitation must remain explicit
until a real compatible UI release is pinned and verified.

## Admin form composition

Admin templates must not use HTML `fieldset` or `legend`. Use WebBlocks UI cards
or a `role="group"` container with a visible heading referenced by
`aria-labelledby`. Multi-section workspaces use the shipped `wb-tabs` /
`data-wb-tabs` contract, with separate information, settings and action panels
where useful. Validation and action redirects must retain the relevant panel;
links to settings must open the panel containing their destination.

Administration panel tables must use native WebBlocks UI table markup
(`table`, `tr`, `th` and `td`). Use row headings for a single record and
column headings for repeated records. Do not build tables with `dl`, `dt`
or `dd`. Use those elements for genuine description lists.
Keep status, progress and metadata summaries compact. Avoid full-width stacks
that place each label and value on separate lines with large gaps. Compact
status/action strips and progress indicators are suitable where appropriate.
Cards may group a section; do not turn every property into a separate card.
On narrow screens, keep each label adjacent to its value and preserve semantic
headings.
Put long technical identifiers in an optional details area; preserve access to
the full value without forcing horizontal page overflow. Review existing
summaries against this rule whenever their screen is changed.

The normal administration and recovery layouts opt in to the shared UI desktop
sidebar controller with `data-wb-sidebar-desktop="collapsible"`. The external
navbar toggle uses `data-wb-sidebar-desktop-toggle`, preserving a restoring
control outside the hidden sidebar. The optional storage scope
`webblocks-cms.admin.sidebar` remembers only the desktop preference in this
browser. UI owns visibility, ARIA, inertness, focus return and persistence;
do not add a CMS controller or copy its CSS. Mobile keeps the drawer, backdrop,
Escape and navigation-link closing, independently of the desktop preference.
CMS 1.165.1 bundles UI v2.48.2 for this contract. Older UI runtimes safely ignore
the new opt-in hooks and retain their existing mobile-only behavior.
Use the same arrowless `wb-icon-panel-left` outline in both states, without
the optional filled-pane hook. Supply localized
`data-wb-sidebar-label-expanded` / `data-wb-sidebar-label-collapsed` action names;
UI synchronizes ARIA and an existing tooltip. After host transient cleanup,
reconcile desktop state with `WBSidebar.init(sidebar)` or close the mobile drawer
through `WBSidebar.close(sidebar)`, including pageshow/BFCache restoration.


From CMS 1.169.15, normal administration and extension recovery use UI
v2.50.1's `wb-dashboard-shell--header` with one direct
`wb-dashboard-header wb-dashboard-header--split`. Its first child is the single
`a.wb-navbar-brand.wb-dashboard-header-brand`; its second is
`div.wb-navbar.wb-navbar-stacked.wb-dashboard-header-navbar`. Keep the toggle
first in `wb-navbar-start` after the brand column, with existing breadcrumbs and
navbar actions. Do not duplicate the brand inside the sidebar. Only lower
navigation/footer visibility changes; the complete header/divider and restoring
button retain their geometry. The brand shares the native sidebar width token.
At 640 CSS px and below it becomes a separate full-width row. Mobile navigation
and its backdrop start below the actual header without host height measurement.
Keep one mobile close control inside the drawer, independently of the brand.
Use native row wrapping; no host layout controller or copied UI styles.

Disclosure panels use the bundled WebBlocks UI accordion/collapse contracts.
Prefer `details.wb-accordion-item > summary.wb-accordion-trigger` for groups and
`details.wb-collapse-panel > summary.wb-collapse-trigger` for independent panels,
with one native body wrapper. Native `open` owns initial and current state; do
not duplicate it with summary button roles, tabindex or aria-expanded. Keep
interactive controls out of summaries. UI owns chevrons and spacing; remove
manual disclosure icons and local styling. External builder controls use
`WBCollapse`; table-tree filtering and ancestor visibility remain CMS domain
logic. Preserve independent nested state and script-free native disclosure.

Installed plugin details keep status, version, available updates and blocking
problems visible. Use one compact content card with native accordion sections
for technical details, menu appearance and disable/uninstall operations. Keep
optional integration notices informational and omit empty dependency groups.
Technical identifiers and registration counts belong in the technical section.
Reopen menu appearance after validation or saved feedback; preserve the separate
icon form on plugin settings pages. A current database is status text, while
pending migrations retain an actionable control. Reuse the installed list's
update confirmation and saved catalog snapshot; do not refresh the catalog on
a detail read. Keep uninstall disabled until the plugin is disabled.

The CMS adds a 10 px plug marker beside every plugin-contributed sidebar link
and plugin-created group label. Keep the registered plugin identity through
menu composition; never infer ownership from a URL, icon or translated label.
Use the shared WebBlocks UI tooltip on the existing link or summary, with a
localized plugin-source description available to assistive technology. Do not
nest a button in either trigger. Core group headings remain unmarked when a
plugin adds a link beneath them. Shared plugin headings name all visible
contributing plugins; each link names only its own plugin. Existing plugin menu
declarations need no marker markup or new manifest fields.

CMS and first-party plugin admin feedback uses persistent native `wb-alert`
messages in page content or next to the action. Do not use toast notifications or
hide feedback automatically. Success and failure must remain visible and be
announced with an appropriate status/alert live region.

Admin badges and status pills use text colors that meet 4.5:1 against their
actual background. Use the shared admin palette for semantic status colors
and verify dark mode, including automatic mode with a dark system appearance.

Admin lists use the shared `admin.partials.pagination` in the list card footer.
Use `wb-border-0` on the `wb-pagination` navigation to remove its outer frame.
Keep the individual controls and their visible keyboard focus styles. Use the
simple paginator when the source offers a next page and no total.

This applies to CMS screens and plugin administration screens. Include
`webblocks-cms::admin.partials.pagination` explicitly with the list's `paginator`
and, for compact controls, `compact => true`. The partial owns its card footer;
do not wrap it in a second footer. Do not call bare `$paginator->links()` or use
Laravel's default Tailwind/Bootstrap pagination templates in the admin panel.
Do not patch those templates with local icon sizing or duplicate controls.

Render the actual list with enough records to paginate. Verify the footer on
first, middle and last pages: Previous/Next destinations and disabled states,
current-page indication, range/total and preserved filters/sorting. Also check
empty and single-page results. Inspect the bottom of the list on desktop and
narrow screens in light and dark modes; a correctly rendered table alone does
not complete list verification.

Resource and file list columns follow this relative order: optional selection,
record identity, status, context, measurements, explicitly named dates, then
Actions. Omit absent columns. Column placement never changes default row sorting,
filters, pagination, block ordering or authorization. Saved Pages and Media views
retain their selected fields and filters; their displayed columns follow the
canonical presentation order. The optional Pages View control appears before the
numeric ID inside the ID cell, retaining its new-tab behavior and visibility
choice. Keep the action and ID together with native no-wrap composition; isolate
only the digits for LTR reading in RTL panels.

Pages and Media open Personal views from a compact button in the list card
header. Keep management in the shared native WebBlocks UI modal, closed by
default, with saved feedback and validation recovery inside. Do not restore a
permanent Personal views card above the list filters.

System page designs are listed under Structure and design → System pages with
an explicit authorized site selector. Keep normal page read/create/workflow
permissions and the existing editor; do not require system access for this menu.
Keep installation-wide maintenance scope beside the maintenance screen.

Put a list explanation immediately below its title inside `wb-card-header`,
using `wb-card-description`, including when results are empty. Keep page context,
field help, warnings and action results in their own contexts. Text buttons on
the right of a card header use the default wrapping `wb-cluster` gap (`wb-s3`,
12 px at the standard scale). Compact row icons use `wb-action-group` separately.

Link the first meaningful record name to its existing read-only inspection action;
otherwise use its existing edit action with the same authorization, URL, modal,
query context and target window. Use native links or buttons. Never make the whole
row clickable or make a name download, delete, restore, start, cancel or mutate a
record. Pages use separate fixed ID and Title columns, each independently
sortable. Page titles open the existing editor with the list return context;
Page details stays in the row action group. Site names open site settings;
details stays in Actions. Sites use a first public-view column with a globe
heading and a named new-tab link, show the handle on the final Domains line,
and display locale codes inline separated by commas. Media names open the
existing preview in list and grid views.

Chronological revision, access audit, import/export and restore histories may keep
their event-first structure. Update history keeps its source/target version pair
as the identity. Statistical reports, comparisons and authoring matrices retain
their domain structure. Record these exceptions rather than invent missing fields.
Slot types and source schemas without a safe record target remain plain text.
MCP connection names do not invoke revocation, job-run names do not execute work,
and theme-history names do not restore appearances. Notes retain their existing
permission-gated edit link: the separate read action marks the note as read and
must not be invoked by the name. Visibility toggles, usage and activity history
are not record-inspection actions. Read-only records without a safe target remain
plain text.

Use `admin.more-actions-trigger` for overflow menus in an Actions column or
alongside a record's primary actions. The WebBlocks UI button pairs horizontal
three dots with a down chevron. Pass a localized accessible label and include
the record name when the trigger repeats in a list. Keep primary actions
directly available and menu entries visibly labeled.

Use the native WebBlocks UI tooltip for brief contextual help on hover and
keyboard focus. Add `data-wb-tooltip` to the focusable trigger and
`data-wb-tooltip-wrap` for help that needs to wrap. Give icon-only controls a
localized accessible name. Omit `title` on these triggers to avoid a second
browser tooltip. Use a WebBlocks UI popover with a button when users need to
open the help by pressing a key or tapping the icon.

CMS admin, recovery and guest layouts load `feedback.css` after the pinned UI.
The UI v2.49.0 soft palette owns new alert backgrounds, thin borders, neutral
text and icon colors. Structured alerts use one `wb-alert-content` with an
optional direct decorative icon and optional title. UI owns 18 px first-line
icon alignment, the 12 px logical gap, wrapping and RTL. Use shipped `info`,
`check`, `triangle-alert` and `octagon-alert` icons; omit absent elements.
The legacy start-border adapter excludes `wb-alert--soft`; keep its field-error,
error-summary and semantic-text contrast corrections. Public sites are outside
this adapter. Results remain persistent; success uses `role="status"` and
blocking errors use `role="alert"`. Static guidance needs no live announcement.

New buttons choose one appearance (`solid`, `outline`, `soft`, `ghost`) and one
tone (`primary`, `neutral`, `success`, `warning`, `danger`, `info`) using `wb-btn--*`.
Never combine these with flat legacy variants. Primary actions use primary solid;
secondary and cancel actions use neutral outline. Reversible interruption uses
warning, deletion uses danger. Keep native controls, localized names, CSRF,
submitter payloads, typed confirmations and shared pending ownership. Plugin
state changes use explicit buttons with native modal confirmation and saved-state
badges. Block visibility uses compact native switches reflecting the saved status;
activation opens the existing native confirmation without changing the switch.
Only confirming submits the status change. Block status uses the existing native
POST/redirect feedback, preserving locale, return context and expanded rows.
Detailed update/recovery progress remains owned by its existing controller.
Embedded Publisher Client templates retain their own compatible legacy classes.

Editorial Button Link and Alert changes are opt-in. Existing primary/secondary
buttons and alert settings keep their legacy rendering. New shared choices use
existing typed SQL fields: Button Link `settings.visual_variant` plus `variant`,
and Alert `settings.visual_variant` plus `settings.icon`; alert title remains
optional translated copy. Keep schema, admin/API validation, rendering, preview,
translation-only edits, revisions and import/export aligned. Do not rewrite
saved pages or duplicate common Shared Slot content for this presentation change.

The shared `component-tooltips.js` adapter mirrors UI-owned accessible labels
for password visibility, color mode and update indicators in admin and guest
layouts. It refreshes an already open tooltip after a label change, including
dynamically inserted controls; WebBlocks UI still owns visibility and overlays.

Use `data-wb-tooltip` for the localized labels of icon-only actions in lists,
the editor and the top bar. Active actions retain the pointer cursor when
they have a tooltip. Drag handles retain grab and grabbing cursors, and
disabled controls retain their disabled state.

Use the shared **Filter** and **Reset** labels for submitted list filters.
Reset returns the list to its default filters. Live search uses the search
input's built-in clear control.

With WebBlocks UI v2.47.0, use `wb-field is-filtered` for selected filter
values that differ from scoped defaults. The shared listing partial accepts a
`default` for search, extra search, select and date fields; ordinary empty
filters default to an empty string. A select without a placeholder retains its
selected context as the baseline unless given an explicit default. Declare real
nonempty defaults for sorting and search modes. CMS updates the state through
`data-wb-filter-default` on input, change, search clear, form reset and history
restoration; UI owns all styling. Do not equate selected edits with applied
results, add status text/chips or style mandatory workspace context as a filter.

Use the pinned WebBlocks UI `WBActionFeedback` registry for CMS-owned action
feedback. Opt in owning admin/auth/recovery shells and individual public CMS
forms with localized `data-wb-action-feedback` / `data-wb-action-label` hooks;
do not enable unrelated host forms. Existing `WBBusySubmit` hooks share the same
registry. Single-request CMS scopes declare `data-wb-action-progress="false"`,
including modal forms. The invoked button owns the localized pending label
(Save → Saving, Delete → Deleting); do not infer it from arbitrary authored
text or replace it with a shell-wide generic message. Keep specialized job
progress inside its planned modal body. Buttonless writes use the shared
compact spinner/status option in an adjacent control or list-header slot
outside the busy subtree; never append a general bar below the dialog. Keep semantic labels on forms/actions, including external submitters.
Do not add a project feedback Map, automatic submit binder or generic Blade
feedback template. Async handlers call `begin` after validation/approval and
release its callback at their real lifecycle boundary; retain domain checkpoint,
queue, conflict, pause and recovery state. Real cancellation uses `lockClose:
false`. Unknown outcomes never mean completion and never trigger mutation retry.

Explicit update checks use shared pending protection and persistent inline results
beside their controls. Passive indicator/operation polling must not consume the
receipt. Keep the embedded Publisher Client install form explicitly excluded;
its operation admission, stages, elapsed time, logs, hide/reopen and recovery
remain authoritative. Do not edit the embedded/generated client to duplicate a
generic progress bar. Download responses and alternate-target previews retain
their native lifetime. Read the pinned UI's `docs/action-feedback.md` for the API
and acceptance checklist.

With WebBlocks UI v2.44.0, short copy/generation acknowledgements opt in on the
control with `data-wb-action-feedback="adjacent"`. Use `wb-action-feedback` for
the wrapping control/result layout and a dedicated `wb-action-result` live slot.
Keep localized copy/password hook messages and reuse the shared renderer; do not
add Clipboard handlers, alert boxes or a second announcement. System/personal
token values and examples, MCP/media URLs and managed-user passwords use this
mode. Verification-code delivery passes its verified outcome to the original
`begin` cleanup callback; only a successful `sent` receipt reports success.
Results remain until another operation or explicit cleanup. Plain cleanup is
never success. Server-issued resend cooldowns remain domain state.

Native settings saves, mail/connection tests and update checks retain their
POST/redirect and persistent contextual results. Editor preview keeps its
stale/source/auth diagnostics, timestamp and latest-response/abort behavior.
Field validation, destructive confirmations and detailed jobs keep their own
surfaces. Do not opt an entire CMS shell into adjacent outcomes indiscriminately.

Multi-step manual work uses the shared native `wb-modal` progress dialog: explain
that the tab must remain open, show truthful counts (indeterminate until known),
a compact summary and elapsed time for this screen. Keep completion/errors until
an explicit close or results link. Native close controls, Escape and backdrop
requests pause at a step boundary; confirm the saved pause outcome before closing.
A connection error must stop further requests without inventing a successful pause.
Progress GET requests are passive and authorized independently.

### Stable release verification and push

Use one full verification boundary for a stable release:

1. During implementation, run the focused tests for the changed behavior.
2. Finish the version, changelog, runtime review and documentation snapshot.
   Commit the approved changes, fetch remote main and integrate locally into
   main. Add the matching annotated version tag to the release commit.
3. Run `composer release:push`. Its fresh primary main/tag push runs the normal
   pre-push gates, including the full test suite, once. Do not schedule another
   standalone full PHPUnit run immediately before this same release push.
4. Run `composer release:prepare`, then
   `composer release:publish-update -- --dry-run` and
   `composer release:publish-update`.

The push wrapper accepts only local main, a clean tracked working tree and the
matching annotated tag. It fetches primary main and refuses unintegrated remote
changes. Both pushes name only main and that release tag, with automatic tag
following disabled. Before mirroring, it verifies the primary main commit,
annotated tag object and peeled commit. Backup copies only those verified refs,
without repeating the primary hook. Both remotes are checked again afterward.

Rerunning the wrapper skips a primary or backup push whose exact refs already
match. A failed backup can therefore resume after a successful primary push
without another full test run. This reuses the already-published refs, not an
unchecked local test-cache flag. A failure before primary publication still
requires a normal primary push and its checks; changed source or failed tests
must be checked again. Ordinary direct pushes retain their normal hook.

The Composer alias disables only its outer 300-second timeout; the PHP runner
bounds the complete flow to 900 seconds by default. On a slower verification
host, set `WEBBLOCKS_RELEASE_PUSH_TIMEOUT` to an integer from 900 to 3600 seconds;
the complete flow remains bounded and every normal pre-push gate still runs.
Default SSH transport uses keepalive
while the suite runs; explicit operator `GIT_SSH_COMMAND` or `GIT_SSH` settings
are preserved. No global Composer or SSH configuration is changed.

### Private Publisher candidates

Prepare a clean, reviewed release commit with its CMS version and changelog
entry. Use `composer release:prepare -- --test` and
`composer release:publish-update -- --channel=test`. The private preparation
retains the ZIP, SHA-256 and payload under `storage/app/private`. It records
the commit in the ZIP before signing and needs no public tag, GitHub Release
or Packagist version. Retain the candidate bytes for retries and promotion.

Install the updated client on an isolated Composer-managed CMS host before
using the private channel. Supply `WEBBLOCKS_CMS_TEST_INSTALLATION_ID` and
`WEBBLOCKS_CMS_TEST_INSTALLATION_KEY` using the host's secret configuration.
Use a UUID and 32 random bytes encoded as unpadded base64url. A Console
administrator enrolls that UUID for `webblocks-cms`. Enter the one-time code
at the prompt from `php artisan webblocks:updates:pair-test`, then select
`WEBBLOCKS_UPDATE_CHANNEL=test` and reload cached host configuration if used.
Use the Maintenance update flow on the enrolled host.

For a clean Composer install of a private candidate, supply a fresh Console
download grant for the locked release as Composer bearer authentication via
the process environment. The lock stores the protected release URL, the ZIP
SHA-1 used by Composer and the source commit. Grant values stay out of the
lock and repository. The stable lock uses the public GitHub archive for the
same immutable commit. The first direct-package release must remain installable
through public Composer by the preceding update client.

After explicit stable approval, verify that the public tag, Composer source
and Composer dist all resolve to the full commit retained in the pilot payload.
Use the Publisher operator's promotion action on the confirmed healthy
receipt. Promote the retained signed candidate instead of building and
uploading a second ZIP for that version. Existing new-install instructions
continue to use Composer.

The package compatibility fixture uses a disposable Git index and object directory with the checkout's immutable objects as read-only alternates. It includes reviewed untracked runtime sources and tracked edits/deletions, builds the real archive and exercises the installed bridge updater. It does not copy the entire checkout or change its index, object store, branches or tags. Distinct Composer and Git export checks are retained.

Framework requirement changes use the `1.153.3` preparation client before the stricter release. The CMS-owned Composer adapter resolves only Laravel and its dependency graph in an isolated workspace, preserving other root packages and all host requirement/platform declarations. Authenticate Composer through its existing host configuration; never put credentials in the plan or log. Fetch changed distributions into a private workspace cache before offline apply. A framework change requires a complete vendor recovery copy through post-apply verification; CMS-only updates retain their narrower recovery boundary. Check affected file permissions before apply and keep hosting ownership repair separate from CMS content administration.

## Optional browser fixtures

The browser fixtures use PHP's built-in server and the real Blade fragments exported by their PHP tests. From the package root, start one fixture:

```sh
php -S 127.0.0.1:8089 tests/Browser/parent-block-fixture.php
php -S 127.0.0.1:8089 tests/Browser/dirty-overlay-fixture.php
php -S 127.0.0.1:8089 tests/Browser/editor-save.php
php -S 127.0.0.1:8089 tests/Browser/asset-picker-fixture.php
php -S 127.0.0.1:8089 tests/Browser/action-feedback-fixture.php
php -S 127.0.0.1:8089 tests/Browser/rich-text-editor.php
php -S 127.0.0.1:8089 tests/Browser/update-progress-fixture.php
php -S 127.0.0.1:8089 tests/Browser/update-attention.php
php -S 127.0.0.1:8089 tests/Browser/consent-fixture.php
php -S 127.0.0.1:8089 tests/Browser/consent-admin-fixture.php
php -S 127.0.0.1:8089 tests/Browser/system-picker-fixture.php
php -S 127.0.0.1:8089 tests/Browser/two-factor-policy-fixture.php
```

Open `http://127.0.0.1:8089/` in a new tab of the already-open Chrome. These tools never start a browser process. Each reload regenerates synthetic fixture data through PHPUnit; temporary exports are removed after rendering. The routers serve only fixture assets and synthetic picker thumbnails, and reject form submissions. Stop the server with Ctrl-C and close only the test tab when done. Node.js, npm and Playwright are not required.

PHP tests cover localized parent choices/order/selection in full and fragment editors, inert picker rows and initial media selections, rich-text field/form ownership, shared dialogs, toolbar controls and server-side rich-text sanitization. They do not execute browser JavaScript. Preserve the following browser checks during an authorized visual QA session:

The Action Feedback fixture exercises the real CMS media adapter, ordering adapter
and pinned UI runtime against synthetic transport. Run its media tests for file
payloads, duplicate requests, overlay guards, persistent errors and state
restoration. Its external native submitter posts a synthetic multipart payload
to a local receipt; use browser Back to verify BFCache restoration and retained
inputs. No CMS service receives these writes. Use the operator's already-running
Chrome in a new test tab and close only that tab when done.

The update-progress fixture uses the real rendered modal, shared progress script and bundled WebBlocks UI. It intercepts all update/status requests with synthetic responses; its read-only server rejects mutations. The default case tests delayed server admission, monotonic elapsed time, fixed modal height, short status outages, foreign status, interruption/recheck and verified completion. The `reconnect` case covers sustained outages, continued polling and automatic recovery. Query cases `resume`, `client`, `legacy`, `auth` and `rejected` cover an existing operation, client-owned admission, older product views and admission failures. Each case reports PASS or FAIL on the page. These browser checks are optional and separate from the PHP-only CI suite.

The update-attention fixture renders the compact unfinished-update table and native review modal with synthetic stopped-worker evidence. It checks the required review reason and retained recovery warning without submitting a reconciliation. PHP tests exercise authorization, retention, live/unknown workers, locks, evidence changes and atomic audit/status writes.

The sidebar fixture renders the real normal and recovery admin layouts with
the bundled UI and CMS core: run `php -S 127.0.0.1:8089 tests/Browser/sidebar-state-fixture.php`
and open `/` or `/?recovery=1` in the existing Chrome session. Check desktop and
mobile in light/dark modes, native Enter/Space activation, reload preference and
browser back/forward. The fixture asserts initial and persisted pageshow cleanup,
localized action names, panel masks, inert navigation and mobile scroll release.

The consent fixtures use real public/admin fragments and the shipped UI. Public cases cover first visit, `?choice=accepted`, `?choice=rejected`, and `?choice=custom&storage-blocked=1`, with local synthetic embeds/scripts and intercepted consent writes. They check reopening without consent changes, saved and unsaved preferences, one-time content loads, withdrawal, failure handling and script reload requests. The admin fixture checks tabs, retained panel state, cookie rows and the service form action without submitting a mutation. Its `/general`, `/texts`, `/general-edit` and `/texts-edit` cases cover shared filter/list cards, icon actions, effective translations and dirty-close protection for individual field editors. Both report PASS/FAIL. The public fixture also covers the native Cookie Settings block, generated menu URL and explicit `?direct=1`/`#cookie-settings` entries. The System picker fixture exports the real picker with synthetic catalog data for tab, eligibility and badge checks.

The two-factor-policy fixture renders both real Security cards in the bundled admin shell and intercepts email-code requests with synthetic responses. It checks 5/7 columns from 1200 px, full-width stacking below that breakpoint, independent form ownership, horizontal overflow, delivery, duplicate prevention, resend cooldown, offline/session/mail/throttle errors and retry while retaining the password, code and selected roles without navigation or a policy submission. It sends no email and changes no live account.

The editor-save fixture renders the actual page settings, existing and new Rich Text blocks, new pages, and translation/SEO forms and executes the recovery/save script with controlled transport responses. It checks offline/timeout, 401/403/419, validation, server and malformed-success failures, retained values and retry controls, refreshed CSRF, typing during checkpoint requests, duplicate Save, explicit empty galleries and paused recovery. It also checks completed-save retry without duplicate creation, extra edits after a lost receipt, fresh creation intents, malformed context receipts and context changes during pending recovery. It performs no CMS writes and reports PASS/FAIL in the existing Chrome.

The dirty-overlay fixture checks the real close guard on a rendered block form: untouched forms, asynchronous recovery metadata, tab changes, real edits, fragment reinitialization, hidden content fields and reverted edits. It reports PASS or FAIL without saving content or contacting recovery endpoints.

- Parent choices: repeated branch labels, hierarchy and the current parent remain identifiable in the Block Info tab.
- Media picker: note the scroll position, materialized row count and image request count; search, replace the primary image, then add/remove gallery items and reopen the picker to check retained selections.
- Rich text: paste headings, paragraphs, nested lists and table cells; confirm readable copy and safe markup. Check keyboard and toolbar undo/redo after blur, code formatting and selection restoration, link create/edit/remove, grouped typing, redo branching and IME composition.
- Rich-text focus mode: check word count, nested link dialogs, form submission values, Escape returning to the host modal, independent fields, mobile layout/overflow and browser errors.

## Extension lifecycle acceptance

Lifecycle feedback identifies the extension type, operation, stable handle or
language code, display name and relevant versions when available. An
unreadable package can be identified by its diagnostic reference. Use that
same reference in the structured CMS log. Treat package metadata as untrusted,
use localized native alerts and give the operator a next step. Keep exceptions,
paths, credentials and process output out of feedback and the diagnostic event.
Only report a preserved version after confirming the outcome.

For executable plugins, test the release ZIP on a clean supported Laravel host,
including installation, enabled startup, a real route or feature entry point,
failed update, quarantine, recovery and inertness when disabled. State CMS,
PHP, required plugins and Composer dependencies. Packages limited to a host
must document its supported versions and required interfaces. Also test the
registered application integration in a clean installation of that host.
For themes and language packs, verify activation and fallback, and check that
a rejected candidate leaves the active theme or translations usable. Review
the canonical plugin system guide for the release acceptance checklist.

## Plugin public screen acceptance

Visitor-facing plugin System Pages must start with meaningful, translated native CMS
blocks declared through `PluginDefinition::systemPages` in PHP. Preparing a design
must create ordinary editable block/translation rows. JSON templates, encoded JSON
content and a separate plugin-owned static page-content store are not accepted.
Preserve the site's existing page editor, layouts, Shared Slots, revisions and
publication workflow. An empty technical preview placeholder alone is insufficient. Create starter
content in the initial page transaction and render saved blocks in preview; do
not synthesize unsaved editorial copy or require a separate content-fill step.

Acceptance checks must cover first preparation, meaningful read-only preview,
prefilled native editor fields, saving through the normal block form, explicit
publication, repeated preparation without
replacement, and preservation of existing designs. Keep record-specific forms,
signed links, authorization and transaction state in feature controllers; never run
those actions or expose live customer/payment/token data for a design preview.
Do not repeat immutable static headings after the editable Main content. Confirm
fallback rendering on compatible older CMS and disabled/unconfigured designs.
See the canonical plugin development guide for the recipe contract.

## Embedding WebBlocks Two-Factor

The independent `webblocks-two-factor` Git repository is the source of the
runtime. CMS ships a generated copy in `src/Support/Auth/Module` under its
existing Composer autoload prefix. `TwoFactor::VERSION` identifies the
module independently of the CMS release.

From the module repository, select an annotated release tag and point the
exporter at the CMS module directory.

```sh
composer embed:sync -- v1.0.0 /path/to/webblocks-cms/src/Support/Auth/Module 'WebBlocks\Cms\Support\Auth\Module'
composer embed:check -- v1.0.0 /path/to/webblocks-cms/src/Support/Auth/Module 'WebBlocks\Cms\Support\Auth\Module'
```

The embedded `module.json` records the source tag, commit, namespace and
SHA-256 hashes. Review the generated diff and run the CMS authentication and
inventory checks before committing a synchronization. Keep CMS adapters
outside the generated directory. Package builds use the committed copy.

| Module API | Consumer integration |
| --- | --- |
| `Storage`, `Schema::migrate()` | Bind one product-specific storage instance. Choose stable SQL table and session prefixes. Run the schema from a product migration after creating the account table. The module uses Laravel's default database connection and an unsigned big-integer account key. |
| `Credentials` | Start and confirm enrollment with the product's selected address, look up the verified address, verify factors and replace recovery codes. Display new recovery codes once. Pass the product's enforcement policy to `disable()` so it is checked under the account lock. |
| `EmailCodes` | Use `setup`, `login` and `action` with the corresponding session binding. Pass a synchronous mail callback to `send()`. Return true on successful delivery and false on failure. The callback receives the destination and plaintext code. Keep transport, templates and locale in the product. |
| `VerificationSession` | Begin a pending login after checking the password. Resolve the pending account through the product's guard and recheck eligibility and the credential fingerprint before accepting a factor. Mark the session after successful verification. Use `verified()` on protected requests. |
| `AccountState`, `Credentials::reset()` | Stamp the session on sign-in and check its version on protected requests. When the host authorizes a reset, rotate the host's remember token and write its audit event in the same transaction as the module reset. |

WebBlocks CMS binds the existing `wbcms_two_factor_` SQL tables and
`wbcms.two_factor` session keys. The extraction uses the existing credential
generation, hashes and application key. Deploying it over the email-based
implementation requires no data migration. The historical TOTP conversion,
role policy, middleware, routes and audit events live in the CMS integration.

### Block type picker previews

Page and Shared Slot dialogs share `admin.pages.partials.slot-block-picker-cards`.
Use the shipped `wb-card`, responsive grid and tabs; the whole-card native link
opens the existing editor. Keep child eligibility, parent/content-locale context
and search/category state intact.

The picker filters its complete eligible catalog locally as the user types.
Search canonical and localized names/descriptions, categories and slugs using
case-insensitive substring matching. Search results contain one card per type,
independently of overlapping categories. Keep one live matching/total badge
beside the dialog title, with an explicit localized accessible meaning; show
only the eligible total when search is empty. Do not add a Search results card
or Filter/Reset actions. The native search clear control restores the preceding
category through the existing tabs runtime. Preserve search and category state
in editor links and URLs; keep the underlying GET form and server search fallback.

For browser verification, serve the real Blade picker and production scripts
with `php -S 127.0.0.1:8089 tests/Browser/block-picker-fixture.php`. It checks
local filtering, unique counts, Unicode casing, zero results, Enter, category
restoration and editor URL state, without creating content or launching a browser.

The 65 existing scene previews depict miniature webpages. English example
content fills the page; the target component is teal and its context is gray.
The artwork has a fixed light palette and remains LTR in every panel language.
Package-owned WebP sheets live in `public/cms/block-previews/scenes/`.
`BlockPreviewScenes::FRAMES` and the matching scoped CSS select each scene
without showing the review captions. Native decorative images use lazy loading
and content-versioned same-origin URLs; shared sheets are fetched once.
Keep the localized card name and description outside the hidden artwork.

Accordion and Accordion item use native, decorative WebBlocks UI previews with
localized text and the current panel theme. They need no new CSS/JS or image
assets. Keep those previews in an `inert`, `aria-hidden="true"` wrapper inside
the picker card link so decorative triggers cannot intercept pointer activation.
The card link retains its accessible name, keyboard focus and native activation.

Adding a core type requires a reviewed preview: a scene with matching frame/CSS
entry or an explicitly native composition;
`BlockTypePreviewsTest` verifies complete distinct coverage, image bounds and
asset budgets. Unknown and plugin types use bundled category fallback scenes;
catalog metadata is not an asset URL or path extension point. Publish these
assets with the standard package flow and retain shared modal/focus behavior.

Core descriptions use `BlockType::displayDescription()` and the normal panel
translator. Keep all six packaged language catalogs complete and the Russian
pack source current. Translate directly from English and review meaning and
terminology. Custom/plugin descriptions and edited core descriptions remain
authored data; do not overwrite database values with interface translations.

The local `tests/Browser/jobs-fixture.php` renders the real Jobs catalog, active
runs, filtered-history controls and native Details dialogs with synthetic records.
Use the already-running browser session; the fixture server does not launch a
browser and refuses mutations. `job-progress-fixture.php` exercises the shared
manual runner with synthetic transport, including synchronized list/detail
state and counts.

Revision storage keeps complete logical manifests over immutable owner-scoped
components. New declared revision fields belong in `SnapshotFields` / the typed
setting definitions. Add their normal fresh/update schema migration using
`PersistentSchema::ensure()`; it extends both the retained legacy representation
and installed component tables. Do not write known core fields as generic
structure nodes. Repeated map fields such as caption tracks and application
values use typed per-key records. Preserve old payload shapes and hashes and test
fresh installation, upgrade and partial-DDL retry on native MySQL.

## SEO repair workspace

Keep new audits scoped to published pages by default, with explicit preparation
and all-content choices. Exclude technical update/restore copies, Shared Slot
source/system pages and the current site's active Automatic Page templates.
Also exclude Main content made only of native Application blocks or supported
Google Maps embeds without authored copy, including inside known layout
wrappers. Use compatible published Shared Main content, not dormant page-owned
blocks or shared drafts. Keep any authored copy in any locale, media, dynamic
binding/collection, unknown block type, empty or malformed tree in scope. Forms,
media/download pages, video embeds, code and normal articles are not
automatically excluded.
Explicit page-local checks retain their inspection limitations. Exclusion is not
a successful inspection and cannot resolve historical findings.
The landing page is a compact native summary table with
one row per supported correction type, distinct affected pages and page/language
counts. Use a `list` icon to open a separate SEO issue page, with its issue in
the H1 and a visible Back to SEO audit button. Detail rows identify each affected
page/language once, with `external-link` to the public page and `pencil` to its
native editor. Preserve shared-source ownership; navigation definitions with no
proven page placement are identified separately and never inflate page counts.

Only extant site-owned sources and current directly editable findings belong in
these projections. Keep native pagination and language filters on issue pages,
localized contextual names, tooltips and new-tab public/editor links. Intent
reviews, inspection limits and resolved historical sources do not become
correction tasks. Keep the existing API evidence/projections intact. Scope/history
may use optional disclosure. An empty list must not certify live site health.
A finished partial audit retries rendering/provider failures, not application-only
limits. A saved edit never resolves historical evidence or implies publication.
Retain matching-scope verification, the shared manual runner and permissions.
Public Alert titles are contextual labels (`p.wb-alert-title`), not fixed document
headings; real editorial heading checks remain unchanged.

## Runtime inventory review

`resources/contracts/inventory.md` is the product-owned source of truth for AI authoring. Update it in the same product change as supported block fields, variants, enums, media, children, render behavior, editor behavior, API permissions, or plugin lifecycle changes. The copy in the documentation repository is a generated version snapshot; never fix product behavior by editing that copy first.

The review record fingerprints runtime sources, schemas, views, translations, and public CMS assets. Added, removed, or changed files invalidate it, as does a product version change. `composer test:docs` checks this record in CI and pre-push. When the documentation checkout is available, pre-push also verifies its snapshot against this product. Release preparation requires both checks before building; set `WEBBLOCKS_CMS_DOCS_ROOT` for a different documentation checkout. The independent artifact builder validates the selected Git tree. Installed packages and isolated product CI do not require the documentation repository.

1. Inspect the source diff, update affected prose and supported values, and run focused behavior tests.
2. Record the completed review explicitly:

   ```sh
   composer inventory:review -- --reviewed --note="Describe the reviewed authoring changes"
   composer test:inventory
   ```

3. If the monitored code changed but the contract remains accurate, an unchanged inventory is accepted only with an explicit reviewed explanation: add `--no-authoring-impact="Explain why the existing contract remains accurate"`. Cosmetic fixes and unrelated runtime changes still need this decision; do not refresh checksums automatically in CI or release scripts.
4. Refresh and check the generated snapshot using the documentation repository's `tools/inventory-snapshot.php`. Commit documentation separately, with its product version and content fingerprints. Keep public CMS publication as a separately approved operation.

The mechanical snapshot also records the published catalog, child rules, renderer-root ownership, API write policy, and mobile-media support from the real product helpers. PHPUnit compares it against those helpers. Fingerprints require a new review; they do not prove the meaning of prose. The contributor and reviewer remain responsible for factual descriptions and review explanations. Keep secrets and machine-specific paths out of review notes.


For scheduled features, provide an explicit manual panel path wherever the work
can be safely bounded. A normal manual installation must work without cron or a
queue worker. Start sequential POST steps only after an authorized operator
request; keep committed progress when navigation stops further requests. Avoid
web subprocesses that install operating-system services. Optional independent
execution needs feature-specific hosting instructions and actual runtime
verification. Preserve existing consented billing and saved policies; never
silently enable new destructive or sending automation. Mark unsupported large
workloads clearly and provide the existing CLI/hosting path.

Security releases require `composer check:security` against the current lockfile before local push, artifact preparation and publication. Advisory lookup failures stop the release; do not silently ignore advisory records. Update the host application to the supported patched Laravel floor before installing a package security update.

### Outlined administration selections

From CMS 1.156.6, page-layout, Card Media and gallery radio-card choices use
WebBlocks UI 2.45.0's `wb-radio-card--outline`, shared title and check indicator,
and responsive choice grid. Selected cards retain the normal surface and text
color; domain-specific layout/media diagrams remain CMS-owned. Native inputs,
accessible labelled groups, disabled choices, submitted values, recovery and
the owning form's save operation are unchanged. The check identifies selection,
not persistence, workflow publication or active runtime configuration. No
project-owned outline/check styles or choice-state JavaScript are introduced.

### Private catalog connection and extension dates

Keep **Embedded applications** under **Extensions** with the existing
`access-system` guard and `admin.embedded-applications.*` active route pattern.
The registry and file manager retain their URLs. The local private catalog
uses the shared connection screen. Keep package installation, version selection
and enabling the application distinct in panel actions and feedback.

Keep private catalog management in one Connection card. Pairing instructions
and installation identity use native `wb-accordion` disclosures; the shared UI
owns chevrons, keyboard focus and open-state presentation. Show the code form
for a new or invalid connection and an explicit Reconnect path for a working
connection. Keep actions in the card footer, preserve a failed pairing's existing
credential, and never render or flash the submitted code.

Extension installation dates are nullable UTC SQL values from successful native
installation, not file, activation or upgrade timestamps. Preserve unknown and
known dates during updates, show Unknown when evidence is unavailable, and use
the panel time zone for display. Record a new date after uninstall/reinstall.

### Administration list dates and labels

Use **Created on**, **Updated on**, **Installed on**, **Published on**,
**Saved on**, **Received on**, **Submitted on**, **Occurred on**, **Started on**,
**Finished on** and **Expires on** for their actual events. Generic record
`updated_at` means Updated on; Edited is reserved for a separately recorded
human content-editing event. Keep technical field names and API formats intact.
Use Name for named configuration records, Title for authored content, Subject
for messages and Label for actual short labels. Use **Actions** for an actions
column; retain meaningful domain distinctions such as Status versus State.

Normal record dates use `YYYY-MM-DD HH:mm`; operation, revision and security
histories use `YYYY-MM-DD HH:mm:ss`. Show date and time together on one line
inside native `time[datetime]` with an ISO 8601 offset and LTR-isolated `bdi`.
Use `admin.partials.date-time` and `Support\Admin\AdminDate` rather than local
formatters. Convert to the panel/application time zone without mutating the
source object. Label that zone once beside each date-bearing list through
`admin.partials.date-timezone`. Genuine daily statistics retain date-only
values and their explicitly named reporting zone. Storage and API dates are
not presentation values and must not be rewritten for this rule.

Jobs and Run history are an approved compact-list exception: omit the standalone
timezone line and timezone text in column headings. Use minute precision in the
main list and retain second precision in run Details. All timestamps still use
AdminDate and the application timezone; this exception changes presentation only.

Display a translated **Not recorded** when a historical timestamp is unknown,
**Never** when an event has not happened, and **Not applicable** only when the
field does not apply. In operation history, distinguish **Not started** and
**Not finished**. Never invent dates from file times, update times or the
current clock. A file modification timestamp may be shown as Updated on for
that file, but cannot establish a package installation date.

A primary record list exposes a useful lifecycle date, visible or selectable.
Keep saved filters, sort order and column visibility; new selectable columns do
not rewrite existing personal views. Keep separate start and finish sources;
do not coalesce them under When or silently substitute one event for another.
Settings matrices, ordered definitions, comparisons and live external datasets
need no artificial Created on column. Last sign-in, Last used, Last activity,
Last progress and Next check remain valid when they name the actual event.

Keep one H1 for the page and the list/card heading for the collection.
**Add/New, import, upload and other collection-creation controls stay in that
list/card header**, beside its title. Do not move them to the page H1. Navigation
such as Browse plugins and Private catalog connection may stay in the page
header. Keep record actions in the Actions cell. Show each collection count once
beside its list title; preserve distinct total/filtered counts with explicit
scope rather than duplicating an unexplained badge.


## Appearance extensions

Panel Appearance uses dedicated `cms.appearance.read/update` grants, scoped to
assigned sites. Both standard site roles may edit design; general site-settings,
Shared Slot content and navigation permissions remain separate. Keep existing
Internal Content API transport and site-settings authorization unchanged.
Use the native UI tabs for Site design, Header, Footer and Block styles. Preserve
the full preset/palette/font form, custom slot controls and unsaved site changes
across local tabs. Type-scope navigation retains the existing unsaved-change
confirmation. Save retains the selected section; validation opens the section containing the invalid field. Header/Footer
list all matching declared or actually bound Shared Slot sources in that site,
including distinct layout variants; guard content links with shared-content
permissions. Never infer ownership from a name, duplicate sources or rebind pages.

Slot colours are site-wide defaults for actual Slot Type identities, with typed
background/text columns per site, slot and all/light/dark mode. Keep slot
discovery site-scoped and retain saved settings for temporarily unused slots.
Use the existing slot root hooks, including promoted navbars; do not copy blocks
or change Shared Slot bindings. Leave unset properties untouched, preserve
background images, and keep block overrides/custom CSS precedence. Site design previews a published public page through the normal presenter, using
published Shared Slot sources and static native content; prefer the public home
page and fall back to samples when no eligible page exists. Exclude protected,
draft and other-site pages. Transform blocks before application asset collection
and URL prefetch; replace executable/plugin/interactive/provider-bound blocks,
and never query content providers. Keep scripts and actions disabled. Fixed
1440×900 / 390×844 viewports scale into cards without changing breakpoints.
Composite inherited slot backgrounds for the display only; measurements must
never become persisted overrides. The optional `--wb-cms-slot-background` and
`--wb-cms-slot-text` tokens let site CSS defer to overrides with authored fallbacks.
Native navbar labels inherit slot text unless an explicit block style wins. Site Appearance writes use the same permission,
revision, transaction and event as palette changes. Portable transfers use slot
slugs and refuse unsupported appearance schemas or missing slot dependencies.

Appearance is a site-wide block-type defaults workspace, separate from Assets and
individual block Settings. Its controls/options/context labels and typed values
live in relational tables; add properties only with existing allowlisted bindings
and declared renderer parts. New executable CSS behavior requires a code adapter.
Never add raw selectors, arbitrary CSS expressions or persistent JSON bags.

Keep actual semantic roots in public renderers, including promoted navbar paths;
use `Block::publicStyleAttributes()` instead of adding generic wrapper elements.
Explicit block behavior and Shared Slot ownership must remain intact. Unsaved
samples use the real renderer but suppress scripts, actions and remote sources.
Keep both preview sides identical apart from candidate appearance. Do not treat
computed values or contrast measurements as persistence authority or full QA.

Plugins may opt in through the optional `appearance(parts, sampleClass)` definition
and `PluginBlockStyleSample`; do not expand the mandatory block extension
interface. Samples must be unsaved, site-scoped and free of external side effects.
Undeclared plugins remain visible with a support explanation. Preserve retired
values and fail unsupported transfers rather than silently dropping them.


### Time-dependent test assertions

Freeze Laravel's test clock before asserting an exact elapsed second. Issuing
and checking a timestamp in consecutive calls can cross a real clock-second
boundary even on a fast runner. Cover boundary behavior separately with explicit
clock travel, including the final microsecond of a second and the following
second. Keep production time calculations and validation unchanged when fixing
a test's uncontrolled-clock assumption; do not broaden assertions or add sleeps
to hide the race.

### Accessibility regression baseline

Keep shared behavior in the pinned WebBlocks UI runtime. Preserve native labels,
unique control IDs, authored descriptions and tab ownership. The CMS browser
fixture `tests/Browser/accessibility-fixture.php` uses real templates and the
vendored runtime; open it in the existing browser session. Its script covers
contact-summary focus/field links and ordinary/nested/picker-added gallery moves.
`AccessibilityAuthoringTest` and `ImagePurposePersistenceTest` cover error
isolation, all built-in slider label templates and purpose save/reopen/API/
translation/Shared Slot/preview paths. Preserve existing Content/Logo inheritance
and named wrappers when rendering decorative images. Never infer decoration
from an empty contextual description.


From 1.170.1, repeat the accessibility fixture with an initial
`#contact-form-2` fragment (the synthetic submitted form's ID). Wait for its
visible PASS/FAIL result before manual keyboard actions. Initial fragment
navigation can reset HTML autofocus; the contact script waits for load and the
next rendering frame, then focuses only the server-marked error summary when
another control has not acquired focus. Also verify an ordinary no-error page
and preservation of user-claimed focus. The HTTP regression checks an actual
invalid POST, redirect fragment, targeted error marker and absence of storage.

Search uses `WBModal`; do not recreate Escape, focus trapping, backdrops or body
locks in its adapter. Test stable query focus after the shared opening frame,
Tab/Shift+Tab boundaries, Escape/close/backdrop return, different openers, inline
submission, early close and hash entry. A synchronous assertion immediately
after opening can miss the shared runtime's queued focus frame.

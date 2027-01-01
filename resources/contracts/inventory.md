---
cms_sync: true
cms_site: docs-site
cms_locale: en
cms_path: /docs/inventory
cms_title: CMS Inventory
cms_layout: docs
cms_source_id: webblocks-cms:resources/contracts/inventory.md
---

# WebBlocks CMS Inventory for AI Page Building

## Purpose

This is the compact, AI-facing design and authoring contract for WebBlocks CMS. Read it before proposing or applying a page design through the Internal Content API.

It answers five questions for every shipped core block:

1. What content remains editable in the CMS admin?
2. Which shared settings and variants are supported?
3. Which child and media relationships are valid?
4. What stable public HTML does the renderer emit?
5. What visual result can the block produce without raw page HTML?

This document summarizes source-backed behavior. Live API discovery remains authoritative for install-specific IDs, enabled plugins, custom block types, locales, layouts, media records, navigation menus, and capabilities.

## Contract Scope And Freshness

This contract describes the supported authoring surface of the reviewed package version. The current catalog is listed below. Confirm install-specific availability, enabled plugins, permissions and supported fields through API discovery before applying a content plan.

Legacy renderer compatibility does not make an unpublished handle available for new authoring. Use the current catalog and field contracts rather than historical counts or implementation milestones.

## Installation identity and lifecycle

From CMS 1.172.2, **System → Settings → Runtime information** shows the CMS-owned canonical
installation UUID in a read-only table with a localized copy control. All sites
in one CMS share this identity. A missing UUID is shown as not recorded, without
a copy control. Reading Settings, the API, or CLI never creates an identity.
The separate Installation screen, its panel mutation routes, the Updates link
and the Publisher history form are removed. Explicit installation management
and exceptional approved Publisher history repair remain available through the
existing API and CLI. Telemetry preferences and service credentials are independent.

A successful fresh installation creates one UUID in relational storage. An
upgrade adopts the valid historical `telemetry.installation_id` UUID first,
then the old `installation-id` file when no SQL UUID exists. An existing canonical
record always wins. Missing sources permit a new UUID; invalid or unreadable
sources require review and never silently generate a replacement. A saved
production pseudonym is a historical alias, not a second canonical identity.
`APP_KEY`, domains, runtime versions and hosting providers do not define the UUID.

`GET /webadmin/api/installation` requires explicit `installation.read`.
Adoption, relocation/fork resolution, private history preview/completion and
legacy-source retirement require `installation.manage`. Both permissions need
an installation-wide system token owned by an active Super admin. Personal,
site-scoped and default content tokens cannot manage installation identity.
Resolution requires the expected current UUID and an idempotent operation UUID.

Local machine/persistent-storage signals detect environment changes without
sending raw host identifiers or paths. A normal release sharing the same stable
storage root keeps its identity. Ambiguous raw copies pause identity-bearing
reports and copied service access; public content and public update discovery
remain available. Operator-confirmed relocation retains the UUID. An independent
copy receives a new UUID and quarantines copied service connections without
revoking the source's credentials. Identical images and shared-database
multi-node deployments cannot be distinguished reliably by these signals; this
feature does not establish supported multi-node deployment.

Backup restore accepts `identity_mode` values `recover`, `replace-content`, and
`clone`. They recover the source installation, retain the destination identity,
or create an independent identity respectively. Local relational recovery
controls survive portable SQL import; unresolved restores keep reports paused
even when ordinary identity rows are missing. Older backups can recover the
restored SQL UUID without importing the destination’s file/key aliases. Unknown
source identity stops recovery. The latest recovery safety archive is protected
while pending and for seven days after completion; explicit cleanup prunes
completed recovery copies after that interval.
The official dump excludes these operation controls, and import rejects SQL
that targets them or changes database scope. Source identity, service references
and unrelated content are not silently discarded during retries.

Canonical installation and complete plugin observations use a separate HTTPS
POST and an acknowledged sequence. An omitted inventory means unobserved, never
an empty installation. Update discovery carries no persistent identity. Both
telemetry opt-outs remain effective. An upgrade report can carry the saved
production-v2 pseudonym and historical UUID candidates. A supporting Publisher
links an exact product-scoped predecessor automatically, retaining its PROD row,
first-report dates, managed classification and plugin lifetime history. Repeated
reports do not allocate another production row. Inherited clone aliases are never
sent; conflicting canonical links or managed owners reject the report atomically.
Knowing a UUID alone cannot claim an unrelated production record. Exceptional
manual history repair still requires separate operator approval. Legacy
source cleanup removes only exact acknowledged values, preserving unmatched
sources and unrelated files. See the documentation workspace's installation
identity and update guides for operator commands and the migration workflow.

## Language Packs

**Webadmin → Extensions → Language packs** allows a Super admin to install
complete language packs. Select **Upload** in the **Installed language packs**
header and choose a ZIP in the dialog. To install from the catalog, select
**Install** or **Update** under **Browse language packs**. The
Extensions catalog is queried for the running CMS version when opened. From
CMS 1.144.21, the language pack catalog shows compatible releases in cards
with their language code, release version, status and installation action.
From CMS 1.148.4, cards also show the language pack’s published cover when the
catalog provides a valid HTTPS image URL; missing artwork keeps the language icon.
CMS rechecks the selected release identity, download size and SHA-256 before
installing a download.

From CMS 1.148.6, the catalog request includes `cms`, `compatibility=source-v1`
and the current `source_catalog_sha256`. Native languages whose source differs
remain visible with **Translation update required** and disabled install/update
controls. Install POSTs recheck compatibility before downloading. Source-matched
releases take priority over exact-version legacy releases, then incompatible
releases; release versions order candidates within each group. Catalog source
metadata is validated and compatibility is recomputed locally. A legacy server's
HTTP 422 can trigger one exact-version-only retry; network errors, server errors
and malformed responses do not trigger this fallback.

Full CMS ZIPs may declare `source_catalog_format: "sha256-v1"` and
`source_catalog_sha256`. Both must be valid and match the current English source,
even when the manifest's `source_version` equals the running CMS version. A match
allows reuse across CMS versions; absent fields retain exact-version validation.
Null, incomplete or incorrect manifest fingerprint metadata is rejected. The
canonical fingerprint sorts `NativeLanguageSource::groups()` and each group's
flattened keys with `SORT_STRING`, serializes ordered `[group, key, English text]`
rows as compact JSON with unescaped Unicode/slashes, and hashes the real-LF prefix
`webblocks-native-language-source-v1` followed by that JSON. CMS version numbers
are excluded; exact keys, group names, text, markup and whitespace are included.

All installation paths require a complete Full CMS ZIP with compatible source. The
pack covers the CMS interface, public system messages, validation, emails, MCP
messages, and the Publisher updater. CMS validates completeness against the
English source and reads the PHP translation arrays as data. The pack and its
messages are stored in SQL. Panel-only JSON import, templates, and activation
were retired in CMS 1.144.19. Historical catalog records are retained for
rollback and do not participate in language resolution.

New packs appear under **Installed language packs**. The separate filter card
searches by name, language code, or version. Select a pack name to open its
details. The top bar and Profile set the personal interface language. The
installation default applies to accounts without a personal choice. Installing
a pack does not change personal or default selections, site locales, or
authored content. A previously selected language that is unavailable uses the usual
fallback until it becomes available again. Visitors require an enabled site
locale and translated content where applicable.

Existing host Laravel translation overrides retain precedence over matching
installed strings. When a CMS upgrade changes the English source, installed
strings with matching fingerprints remain usable. New or changed messages use
normal locale fallback until the corresponding pack is installed.

Installed pack compatibility is derived from the complete SQL message-key and
`source_hash` set; `source_version` preserves the archive's original provenance
and does not by itself mark a pack obsolete. Installed-package API rows expose
`source_compatible`. Reinstalling an identical archive can advance catalog release
metadata without rewriting translations or replacing the recorded source version.
Known catalog release versions cannot decrease, including under the installer's
SQL row lock when the archive's source CMS version changes. No new persistence
schema or migration is required.

### Block type names in the panel

Core block type names use the selected admin interface language in block lists,
pickers, edit/delete dialogs, parent choices and slot previews. The selected
page content locale does not change those labels. The `block-types` translation
catalog covers all core types in the six packaged languages and participates in
Full CMS language packs and the usual locale fallback. Block and catalog searches
also match localized type names; slot search retains canonical names and slugs.
The general block list searches relational block and text-translation metadata
without querying retired columns, preserving its translation locale filter.
Installation-defined and plugin-defined labels, including renamed core catalog
rows, remain authored names. Stored catalog names, type slugs, API catalog values
and public rendering remain unchanged. No schema migration is required.

### Illustrated block type choices

Page and Shared Slot slot editors use the same illustrated block-type picker.
Native decorative previews are inert inside their card links: clicking the
preview or the text opens the same block editor, and the card retains native
keyboard activation and its localized accessible name.
Each whole-card link shows the existing localized name, category badges and
description and opens the existing creation form directly. Search results use
the same cards. Eligibility, parent context, content locale and search state
are preserved; tab cards carry their own category back to the editor. Diagrams
do not make child-only, draft or disallowed types available for placement.

The picker searches the complete eligible catalog locally as the user types,
including canonical and localized names/descriptions, categories and slugs.
Results contain each type once even when it belongs to multiple categories.
One live title badge shows matching/total while searching and the eligible total
otherwise, with a localized accessible description. There is no separate Search
results summary card or Filter/Reset action. The native search clear control
restores the preceding category. Search/category state stays in editor links
and the current URL. Direct search URLs retain server-rendered results and the
underlying form keeps GET submission. Page and Shared Slot editors share this
behavior.

The 65 existing core catalog types have distinct miniature webpage scenes, including
legacy compatibility types. Package-owned WebP sheets live in
`public/cms/block-previews/scenes/`; a static allowlisted frame map and scoped
CSS select each preview. English example text fills the artwork; the target
component is teal and the surrounding page is grayscale. This light palette
and LTR artwork stay fixed across panel themes and locales. Native images load
lazily through same-origin, content-versioned URLs, sharing sheet downloads.

Accordion and Accordion item use distinct decorative previews composed from the pinned native WebBlocks UI accordion classes. They follow the panel theme and localized labels, require no new CSS or JavaScript, and introduce no extra scene assets.

Previews are decorative and hidden from assistive technology. Localized card
names and descriptions supply the link's accessible name and explanation.
Canonical core descriptions use the normal panel translator, with complete
English, German, Turkish, Spanish, French and Italian catalogs and standard
language-pack/regional fallback. Search includes localized descriptions.
Custom/plugin descriptions and edited core descriptions remain authored data;
stored descriptions and protocol values are unchanged. Custom and plugin types
use bundled category scenes, with a generic content fallback for unknown
categories. Preview selection never reads URLs or filesystem paths from catalog
metadata. No Media Library records, persistence change or public renderer change
is involved.

### Text direction

CMS-owned document roots declare both `lang` and `dir`. Panel, authentication
and recovery screens use the resolved interface locale; public pages, previews,
consent previews and error screens use their resolved content/system locale.
Localized mail uses its translation locale. The legacy English contact-message
notification remains explicitly English/LTR. Direction does not install a
language pack, enable a site locale or create a translation.

`LocaleDirection` normalizes supported locale codes, gives an explicit script
priority, then applies Unicode CLDR 48 language/territory direction metadata.
Unknown or malformed codes fall back to LTR. No optional Intl extension or
network lookup is required at runtime. Content fields and rich-text/table
editors follow their selected content locale independently of panel chrome;
unknown prose uses automatic direction. Email, URL, identifiers, code and
machine-formatted timestamps retain isolated LTR order without changing values.

The CMS-scoped direction stylesheet adapts physical geometry in the pinned UI
for sidebar, forms, tables, dropdowns, modal close controls and pagination.
The small placement adapter supplies the existing WebBlocks dropdown placement
attribute; the shared runtime retains all overlay, keyboard and focus ownership.
Long administration sidebar group names wrap inside their available label
space in both directions, preserving the icon and disclosure arrow. Trusted
HTML/CSS/JavaScript source fields retain explicit LTR direction.
Built-in user-role options use the existing localized role labels while keeping
their submitted keys and custom role names unchanged.
Navigation tree pointer/keyboard indentation follows inline direction. Table
column Left/Right actions follow the rendered table's physical columns.

Explicit left/right Columns slots, layout diagrams and TOC placement keep their
physical meaning while each content region retains its locale direction.
Slider/gallery axes and controls remain physical LTR to match the pinned media
runtime; slide and caption copy retain their content direction. Authored images,
focal coordinates, code and logos are not mirrored. Host overrides, custom HTML,
themes and plugin-owned documents remain their owners' responsibility.

The pinned WebBlocks UI v2.44.1 owns horizontal tab-keyboard navigation: Left
advances in RTL and Right advances in LTR, following the navigation row's
computed direction. CMS does not patch its vendored runtime or install a second
tab handler.

From CMS 1.156.4, bundled WebBlocks UI v2.44.1 keeps info, success, warning
and danger alert text readable in automatic system-dark mode. The same four
semantic callout titles use light colors in explicit and automatic dark modes.
System-light mode retains the light palette. This shared presentation fix
includes the public Contact Form confirmation title; it changes no form
submission, notification delivery, authoring fields, API or persistence behavior.

The Internal Content API at `/webadmin/api/system/panel-languages` requires an
installation-wide system token with `panel-languages.manage` owned by an
active Super admin. `GET /` lists installed packs and available panel
languages. `POST /packages` accepts a multipart ZIP in the `package` field.
`PUT /default` accepts the selected language `code`.

## CMS Notes

**Webadmin → Notes** lists installation-wide plain-text notes newest first with
title search, recipient-scope and personal read-status filters. The heading
shows the filtered total. From CMS 1.130.1, add, read, edit and delete
confirmation use managed native dialogs. Closing the read or edit dialog
returns focus to the corresponding list action, or Add Note when the row
is outside the filtered results.
The read modal displays the author, recipient, and creation date alongside
the read-only title and body. Titles are required and limited to 180 characters. The
required body supports up to 10,000 characters and renders as escaped text with
line breaks. Notes have no site, page or block association.

Active CMS panel accounts can create notes and select another active panel
account, including themselves, as recipient. A general note is visible to
everyone with panel access. Only the author and recipient can normally open a
private note. A Super admin can list references to other private notes via
`audience=administration` and open one for editing. These references omit the
title, body, account names and read state, and ignore title and read-status
filters. The author and a Super admin can edit. Only the author can delete.
Using Read in the panel marks the note as read for the current account and
opens the modal over the filtered list. Use the row checkboxes to mark
selected notes on the current page as read or unread. API and MCP reads
leave read state unchanged. The relational visibility flag survives recipient
deletion. Clearing the recipient of a private note keeps it author-only.
Sharing it with everyone requires an explicit general visibility choice.

| Operation | Internal Content API under `/webadmin/api` | Personal token | MCP tool | Additional OAuth scope |
| --- | --- | --- | --- | --- |
| List | `GET /notes` | `notes.read` | `list_notes` | `notes:read` |
| Read | `GET /notes/{note}` | `notes.read` | `get_note` | `notes:read` |
| Read for editing | `GET /notes/{note}/edit` | `notes.write` | `get_note_for_edit` | `notes:write` |
| Eligible recipients | `GET /notes/recipients` | `notes.write` | `list_note_recipients` | `notes:write` |
| Create | `POST /notes` | `notes.write` | `create_note` | `notes:write` |
| Update | `PATCH /notes/{note}` | `notes.write` | `update_note` | `notes:write` |
| Delete | `DELETE /notes/{note}` | `notes.delete` | `delete_note` | `notes:delete` |
| Set personal read state | `PATCH /notes/{note}/read-state` | `notes.read` | `set_note_read_state` | `notes:read` |

The API uses the personal token's active owner. System tokens cannot access
Notes. MCP uses the consenting user on an existing site-bound connection.
The selected or allowed sites remain part of transport authentication. Notes
visibility is installation-wide. The grant never overrides note-level
visibility, ownership or edit policy. Existing tokens and MCP connections
receive no Notes permissions on upgrade.

List filters are `search` (literal title substring), `audience`
(`general`, `private`, or Super admin `administration`), `status`
(`read` or `unread`), `page` and `per_page` (1–50, default 20). List
results omit bodies. Writes accept `title`, `body`, `recipient_id` and
`visibility` (`general` or `private`). Create with a recipient defaults to
private, and create without a recipient defaults to general. Partial updates
preserve omitted fields. Send `recipient_id: null` to clear the recipient,
or explicitly set `visibility: general` to share with all panel users. Send
`read` as a boolean to set personal read state. MCP uses `note_id` for a
specific note. Recipient discovery returns only eligible account IDs and names.

## Remote MCP Page Editing

A Super admin enables the Streamable HTTP endpoint from **System Settings → MCP**. Copy the displayed server URL into a compatible MCP client. The canonical HTTPS origin comes from `APP_URL`. The host serves the two OAuth discovery URLs under `/.well-known/` on that origin. MCP is off by default.

MCP tool descriptions, tool errors, JSON-RPC error messages, and the Bearer authorization description honor a supported language requested through the Accept-Language header. The Bearer description uses ASCII text as required by RFC 6750. Use the tool’s locale argument to select the enabled site language for content.

Compatible clients discover the registration endpoint and register independently using OAuth Dynamic Client Registration. The token endpoint supports public clients and confidential clients using `client_secret_post`. Registration returns the supported authorization-code grant even when a client also requests a refresh grant. Clients use PKCE S256 and exact registered HTTPS or local loopback callbacks. Registration grants no CMS access. CMS sign-in and any required two-factor verification precede explicit consent for one site. Access tokens expire after one hour, after which the client needs a new authorization.

Every connection has basic `pages:read`. Request `pages:read-content` for block content, `pages:read-draft-structure` for draft structure, `pages:read-draft-translation` for translation and SEO inspection, and `media:read` for image search. The corresponding edits have independent grants. `pages:write-draft` edits headings, `pages:write-content-draft` edits supported block content and selects existing images, and `pages:write-draft-structure` edits the block structure. `pages:create-draft` permits draft creation. Request the relevant read grant to obtain the version needed for a write. An update migrates existing grants to equivalent access. New authorizations grant only the requested permissions plus basic page access. MCP and the personal Content API share the CMS role and site permission checks. Each interface applies its own client grant in addition to those checks.

New OAuth authorizations default to drafts created by that connection, plus one existing draft explicitly selected by the user at consent. The existing-draft selector lists up to 100 recently updated drafts from eligible sites, grouped by site; the server verifies the selected draft belongs to the selected site. A user may explicitly approve all eligible drafts on that site instead. Existing connections retain their previous site-wide draft access until expiry or revocation. The profile lists the access mode and authorized draft names for each authorization.

Restricted draft access uses a relational grant-to-page binding. It applies to draft content, structure, translation and preview reads and writes. Published-page reads still expose published copy, but hide a disallowed update draft and report `draft_restricted`. Writes to an existing disallowed draft return `draft_access_denied`, even with a fresh version. New standalone drafts and staged updates are bound in the creation transaction. Repeating a standalone creation request under another restricted connection cannot acquire its draft; reconnect and explicitly select that draft to resume. Revocation, grant expiry cleanup and page deletion remove their bindings. CMS role, site, workflow, locale, version and managed-slot checks continue to apply.

Under **System Settings → MCP**, the Super admin can limit which optional permissions clients can request across the installation. Disabled permissions are removed from discovery and suspended for existing connections. Unexpired, unrevoked grants can resume when their permissions are re-enabled. **Profile → MCP connections** lists each connection's site, granted permissions, unavailable permissions, and expiry, and distinguishes pending authorizations. The confirmation identifies the selected connection. Revoking it invalidates its pending code or active token. Revocation remains available while remote MCP is disabled.

| Tool | Authoring contract |
| --- | --- |
| `search_pages` | Search the authorized site's published editorial pages in one enabled locale. Matches a literal substring in the localized name or stored path. Returns up to 20 page IDs, names, and paths per page. Follow `next_page` to continue. Requires `pages:read`. |
| `find_page` | Find a published editorial page by ID or by its exact stored path for an enabled locale. Use `/` for the home page. Returns page identity, supported heading candidates, any active staged draft and a version covering the source and draft content. |
| `update_draft_heading` | Provide the source page ID, source block ID, locale, new title and version returned by the read. Edits the localized title of a page-owned `header`, `hero` or `content_header` block inside a staged update, saves a revision and returns a private preview URL. Creates an update draft from the source if needed, with the selected heading's slot as its managed slot. |
| `create_page_draft` | Create an unpublished page with its first translation in the selected enabled locale. Provide a title and localized path, and optionally an active layout handle (default `default`). The tool seeds the layout slots, records the initial revision and returns a private preview link for the new draft. |
| `get_draft_structure` | Read page-owned slots, managed scope, supported add types, block IDs, parents, and sibling order. Use the new page ID for a standalone draft or the published source page ID for an update draft. Read the current version before writing. |
| `edit_draft_structure` | Prepare an update draft with an explicit list of page-owned slots, add a supported block with optional localized text, move a supported subtree, or reorder all siblings in a group. To move a child out of a full Split, send `replacement_block_id` with `operation: move`. The replacement must be a supported block in the destination sibling group in the same slot. Both block IDs are returned after the exchange. Use draft block IDs and the current version. Returns the new version and a private preview link. |
| `get_draft_translation` | Read localized page name, slug, path, SEO and Open Graph fields, pending translation changes, and the current translation version. Use a standalone draft ID or the published source page ID and an enabled site locale. |
| `update_draft_translation` | Edit selected fields in a standalone draft or an update draft. Add a missing locale by providing its page name. SEO fields include the list excerpt and Open Graph image. Use a permitted image from the site library. Null clears SEO fields. The tool returns a private preview and a new version. |
| `update_draft_seo` | Edit SEO, list excerpt and Open Graph fields only. Requires `pages:write-draft-seo` and the current CMS SEO permission. Read `get_draft_translation` to obtain a fresh version. Rejects page name, slug and path. |
| `get_draft_preview` | Get the private CMS preview URL for the active update draft in the chosen locale. Opening it uses the CMS browser session and its existing preview access checks. |
| `get_page_content` | List supported source blocks for a page and locale, with text from the published source and any matching block in a managed draft slot. Returns the source block IDs, managed slots, and a version for editing. Each block's `write` object lists the text fields currently writable, whether it can receive an image ID, and restriction codes. Follow `next_page` for more blocks. |
| `update_draft_block` | Patch the supplied localized text fields, assign an existing public image to a supported block, or do both. Provide the source page and block IDs and fresh version. Text support covers headings, Hero and Content Header copy, plain and rich text, Alert and CTA copy, button labels, and independent image caption and alt text. Rich text uses the CMS sanitizer. Image selection changes a shared field and is available in the CMS default locale. Returns a private preview URL. |
| `find_media` | Search public images by title or original filename. Results include images already used by the selected site and unused images uploaded by the consenting user. The CMS media-read permission and personal media-read capability apply to both search and assignment. |
| `upload_media` | Upload one file to the public Media Library. Send `filename` with a matching extension and `content_base64` with standard padded base64 (512 KiB decoded limit). Optional `title`, `alt_text`, `caption`, and `description` are independent. Returns the media ID and file details. |

Draft creation recognizes the same normalized title, path, locale, and layout for the same user and site, including across reauthorization. An available draft returns its existing ID and private preview only when the current connection can access it. If the draft is no longer available, the retry reports that state and creates nothing. A separate request that uses an occupied localized path or slug reports a conflict. Non-default locale creation requires the translation permission.

An existing update draft retains its managed slots. Moves between two managed slots preserve the subtree and its block identities. If a published block has moved between slots, both slots must be selected together when the update draft is promoted. Structural changes apply only to page-owned drafts and preserve the existing placement, capacity, dynamic content, and human-only restrictions. An omitted parent targets the slot root. Adds and moves append to the destination group. Reordering takes the complete sibling list. A stale version rejects the write before any change is saved.

The panel, Content API, and MCP share the sibling order writer and the initializer for a new page draft, its first translation, and its layout slots. Each entry point saves the draft, its initial revision, and its own creation records within one transaction. The panel uses the default locale. The API and MCP use the requested enabled site locale. MCP and the Content API also share media site usage relationships. Each interface applies its own authorization and records its own revision context.

From 1.151.6, panel and Content API navigation creation and updates share
`NavigationItemRules` and `WriteNavigationItem`. Custom destinations require a
site path or a full HTTP(S) URL; executable schemes, protocol-relative paths,
controls and backslashes are rejected. Relocating a group counts its entire
subtree against the three-level limit. Unchanged legacy parentage remains
editable. Canonical and locale-owned labels are saved atomically with the
shared fields. Content plans use the same writer. MCP has no navigation-write tool.

Unsafe historical navigation URLs remain stored but render no destination; upgrading does not rewrite existing menu records.

Panel, block PATCH and MCP block edits use `UpdateBlockContent` for one atomic
content/owner/revision lifecycle. The owning page is touched and its result
version is captured; Shared Slot edits rebuild assignments, touch the shared
owner and capture a Shared Slot version instead of a source-page version.
A revision failure rolls back content and owner metadata together. Panel forms
retain full-payload semantics, PATCH preserves omitted fields and relations,
and MCP retains its draft-only access, source/version checks and explicit
before/after capture events. Existing permissions and publication boundaries
are unchanged; ordinary API edits do not implicitly prepare or publish drafts.


Content API plan validation requires the requested language to be enabled both
globally and on the target site. A globally disabled language is rejected
before the plan writes a page or its blocks. Shared Slot reorder requests
validate the complete sibling group under the write lock and use the same
order writer as page-owned slots.

When adding a child or changing its placement, a selected parent must belong to
the destination page and slot. The panel preserves an existing cross-slot
parent link during a content-only edit in place.

New drafts share the page identity field limits and reserved path rules. Both
the slug and canonical path must be unique within the selected site and locale.
The API and MCP derive the slug from the final path segment and use `home` for
`/`. API plan validation reports a slug conflict under `plan.page.path` even
when the submitted path has a different prefix.

The broader `pages:write-draft-translation` grant allows page identity and SEO edits through `update_draft_translation`. The separate `pages:write-draft-seo` grant enables `update_draft_seo` for SEO, list excerpt and Open Graph fields only. The SEO-only tool rejects name, slug and path inputs. Both tools use the existing CMS field permissions and the connection draft access restriction. A task-specific SEO authorization may explicitly select the earlier draft. It expires after one hour or on revocation; task completion does not automatically revoke it. A write response includes translation values and pending changes only if the client also has the read grant. Localized identity changes require translation permission. SEO changes require SEO permission, and changes in a non-default locale also require translation permission. The panel, Content API and MCP share page translation field rules. For MCP identity edits, an update draft keeps its private route and stores proposed public route values separately. Promotion applies only recorded translation fields after checking that the draft is still active and belongs to the source page, the published baseline still matches, the locales remain enabled, and any proposed routes are available.

On an existing translation in an update draft, the Internal Content API translation PATCH records the submitted SEO, list excerpt and Open Graph fields for promotion. The panel translation form records changes to those fields when saved on the update draft. Omitted metadata and other languages are preserved. An explicitly cleared field is recorded as null for its own language. New update drafts capture the published baseline with or without MCP enabled. Promotion requires a verified baseline for recorded translation changes. Use `promote_slots: []` for translation-only promotion, which preserves the existing blocks and requires at least one recorded translation change. For combined promotion, prepare and select the managed slots. The selected slots and recorded translation changes are applied together.

Media upload requires the separate `media:upload` grant and the current CMS media upload permission on the consenting site. The panel, Content API and MCP share file validation and the uploader. MCP validates the extension against the detected MIME type and excludes SVG. The public library entry belongs to the consenting uploader. It can be selected under the existing media rules. Upload does not attach a file to a page. Each successful call creates one library entry, and storage is cleaned up if saving the entry fails.

New or changed Media Library text uses shared character limits in the panel, Content API and MCP. `title` and `alt_text` allow 255 characters each, and `caption` and `description` allow 2,000 each. Upload, remote fetch, metadata edits and optional file-replacement metadata reject over-limit input before writing or fetching a file. Existing longer values are preserved when omitted or resubmitted unchanged. `media_library.metadata_max_lengths` in the API content contract exposes the limits.

Media Library searches use literal substring matching by default in the panel and MCP `find_media`. Select Pattern in the panel or set `search_mode: pattern` in MCP to use `%` for zero or more characters and `_` for one character. `GET /webadmin/api/media` retains its existing pattern behavior when `search_mode` is omitted. Set `search_mode=literal` to search for `%` and `_` as text or `search_mode=pattern` to request the legacy behavior explicitly. Older saved panel views with a search term retain their original pattern matching. Search fields, media scope and permissions remain specific to each interface.

The discovery result reflects the current account and draft. `write.blocked_by` explains block-wide restrictions such as `unmanaged_slot`, `conflict` for a draft under review, `unverified_base`, or `forbidden`. `write.media_blocked_by` also covers image-specific restrictions, including `media_default_locale_required`. Before applying an edit, the write tool checks permissions, draft state, and version again.

A new block translation preserves fields inherited from its fallback. Locales without a block translation continue to inherit the default. A write requires a fresh source and draft version. It preserves the existing draft's managed slots and verifies that the source still matches the immutable baseline recorded when the draft was created with MCP enabled. Older drafts without this baseline and drafts under review require operator review. Shared-slot blocks, source-driven block candidates and pages containing human-only blocks are excluded from block writes. The tools expose no publishing capability.

## Non-Negotiable AI Authoring Rules

1. Use structured blocks. Do not store a page, section, card collection, navigation shell, form, or visual component in Trusted HTML.
2. Trusted HTML content authoring remains human-only: API content payloads cannot create an `html` block or rewrite its content. Authorized native lifecycle operations may preserve existing HTML during cloning, movement, ordering, assignment, staging, publication, transfers and full backup recovery. Normal explicit deletion permissions still govern removal.
3. Do not bypass the HTML restriction through Rich Text, `<style>`, `<script>`, event-handler attributes, iframe markup, SVG markup, encoded markup, or invented settings.
4. Use only fields, enum values, media roles, and child relationships documented here and confirmed by live discovery.
5. Treat an admin-editable field as part of the supported authoring contract. A value recognized only by a renderer or legacy compatibility path is not a normal AI authoring field.
6. If a visual region cannot be expressed with the supported contract, stop and report a capability gap. Do not silently approximate it with unrelated blocks and do not fall back to HTML.
7. Site CSS may refine typography, spacing, color, borders, shadows, and responsive presentation through stable public hooks. It must not become a hidden content store or reconstruct missing semantic markup.
8. Do not target database IDs, generated block IDs, sibling position selectors, or `:nth-child()` for essential design behavior. Prefer block-type attributes, native `wb-*` classes, page body classes, and documented settings.
9. Keep every visible title, paragraph, label, button, badge, image, caption, menu, and form setting editable through its native CMS field or related record.
10. Validate first, apply only after explicit user approval, create drafts first, and leave live system-update actions and live visual testing to the human operator unless separately authorized.
11. Treat Card as opt-in presentation, not the default way to group related copy. Use a Card only for an independently actionable, repeatable, or bounded entity such as a product, plugin, price plan, download, or form.
12. Before choosing blocks, state one site-level design direction covering character, density, typography, geometry, imagery, corners, and contrast. Make the block tree and site CSS implement that direction instead of choosing each section in isolation.
13. Vary page rhythm deliberately. Combine narrow, regular, wide, and full-width regions; alternate quiet copy, dominant imagery, and structured collections rather than repeating equally weighted sections.

Internal Content API clients must honour both budgets advertised by `openapi.json` under `x-rate-limit`: `requests_per_minute` applies per client IP and normalized bearer token (default 120), while `ip_requests_per_minute` is an independent IP backstop across tokens and API paths (default 300). Canonical and legacy API routes share these budgets. Exceeding either returns `429` with `Retry-After`; rotating a supplied token does not reset the IP budget.

An active Super admin can manage request budgets and public search query bounds under System → Settings → Security. The eight installation-wide controls cover page and search requests per minute/hour, API requests per token-IP and per IP per minute, and search query characters/words. Saved database values override installation configuration on subsequent requests without changing server files or resetting active counters. Request budgets must be integers from 1 to 1,000,000; search query bounds are 1–2,000 characters and 1–100 words. Use installation defaults removes only these overrides and preserves existing positive environment/configuration budgets; default search bounds remain 200 characters and 20 words. Site admins, editors and inactive users cannot save or restore these settings. The native management API exposes the same request-limit operation with explicit `request-security.write`, confirmation and an installation-wide system token owned by an active Super admin; defaults and counters are unchanged.

An active Super admin can select **Short** or **Full** under **System → Settings → Logging**. The install-wide relational `system.log_format` setting applies to Laravel `single`/`daily` file channels; it is not per-site. The native general-settings API requires explicit `system-settings.write` and preserves `LogFormatPolicy`. Short records the root exception message, file/line and first two call steps; Full retains the exception chain and complete call stacks. Both omit call arguments and preserve other context, levels and rotation. Until a selection is saved, the original application formatter remains active; missing settings tables or an unavailable database also fall back to it without recursive logging. A saved CMS selection takes precedence over a Herne-managed formatter. Saving edits no application file, environment value or remote/custom channel. Long-running workers need a restart after changing the setting.

CMS browser sign-in supports optional email verification and ten single-use recovery codes per enrolled account. Profile → Manage two-factor authentication stays within the CMS panel for normal account management. Required enrollment, unverified sign-in and plugin recovery use the restricted authentication layout until verification succeeds. Setup requires the current password and a code sent synchronously through the existing CMS outgoing-mail settings; no additional Composer package or authenticator app is needed. Codes contain six random digits, expire after five minutes, allow at most five failed attempts and are consumed atomically once. Only keyed hashes are stored in relational challenge rows, bound to the account, purpose, verification address, credential/password generation and initiating session. Resends are explicit POST operations, limited to once per minute per account/purpose and three sends per minute per account, in addition to account/IP request limits. Log/array transports, including fallback destinations, are refused to keep codes out of logs. Delivery failures keep the user unverified and allow recovery-code use. Pending password sign-in expires after five minutes even after a resend; setup expires after ten minutes. Verification uses an enrolled address independently of later profile-email changes. Changing that address requires the current password plus a code to the existing address or a recovery code, followed by confirmation of the new profile address; the old address remains active until then. Replacement invalidates previous recovery codes and verified sessions. Recovery-code renewal, disabling and enrolled administrators changing enforcement require the password plus a fresh email or recovery code. Recovery codes appear only when generated. An active Super admin can require enrollment for Super admins and any built-in or custom site roles under System → Settings → Security. Any matching site assignment requires enrollment before panel access; required users cannot disable verification. Host logins, remembered sessions, session-based previews and plugin recovery do not bypass the gate. Browser writes awaiting verification redirect, or return HTTP 423 with `cms_two_factor_required` and a verification URL for JSON requests. Bearer-token APIs retain their independent authentication and capability model; no factor or policy management is exposed through the Internal Content API. Upgrades replace TOTP secrets with the account's current email address, rotate credential generations, discard unfinished TOTP setup and preserve enabled accounts, recovery hashes and role enforcement. Downgrading to TOTP-only binaries requires a backup restore.

Under **System → Settings → Mail**, the Mail card compares Laravel's loaded mail configuration with the saved CMS custom configuration. Credentials appear as configuration status in both summaries. The selected radio highlights its card immediately, and the active label follows the saved delivery mode. The CMS custom settings dialog can save configuration while either mode is active. It uses localized example placeholders and shows SMTP connection and credential fields for the SMTP mailer. Switching to custom mode requires a saved, complete custom configuration. Diagnostics and test email use the active configuration. A failed test returns to Mail with the recipient and inline error preserved. The test dialog reopens through the shared modal runtime so Close, Cancel, Escape and backdrop dismissal remain available.

Verification email customization (1.110.4): active Super admins with System access can edit the subject, greeting, introduction, expiry/security message and closing under **System → Settings → Mail → Verification email**. English, German, Turkish, Spanish, Italian and French have separate fixed scalar settings in `wbcms_system_settings`; other request languages use English. Unset values use the packaged defaults for that language. Subject, greeting and closing accept at most 255 characters each; introduction and expiry/security copy accept 2,000. Only `{code}`, `{minutes}` and `{app_name}` placeholders are recognized; unknown/malformed placeholders and control characters are refused, and the subject/greeting/closing are single-line. Text is escaped, not executed as HTML or Markdown. The default subject starts with the six-digit code; the HTML body always keeps a separate 32px bold code region, with the code also present in the plain-text alternative. The card header contains the language selector and Preview. Changing languages loads the corresponding template and requires confirmation when the Mail tab has unsaved edits. Preview displays the unsaved validated subject and body in a modal using synthetic code `123456`, sends no email and saves nothing. Restore defaults removes overrides only for the selected language after modal confirmation. These actions preserve delivery settings, authentication policy and code lifetime; the native management API exposes template inspection/preview/save/reset with separate `mail.read`/`mail.write`, retaining the same policy and validation; no account or 2FA enrollment/enforcement operation is exposed.

From CMS 1.110.2, sign-in and shared account-security forms present one verification field accepting either a six-digit email code or one recovery code; setup confirmation remains email-code-only. Existing separate `code` and `recovery_code` submissions remain supported, and supplying both is refused. Verify and the sign-out/return action share an action row. The sign-in screen distinguishes an active, session-bound email code from an explicit send request; expired, consumed, exhausted or failed challenges are not shown as usable. Normal CMS password sign-in still sends automatically. Required accounts see setup instructions only before enrollment; eligible verified Super admins can follow a link to System → Settings → Security to change role enforcement, then disable their own verification separately. Defaults, authorization, recovery requirements and verification limits remain unchanged.

From CMS 1.110.7, System → Settings → Security presents mandatory two-factor role selection and account confirmation in one card. Enrolled operators request an email code beside the verification field without reloading or submitting the password, verification code or role selections. Delivery results appear in that section; resend controls use the server’s remaining account/purpose and account-wide cooldown. Network, session, delivery and throttle failures preserve the unsaved browser form. Saving still requires the current password and, for enrolled accounts, a valid single-use email or recovery code. Removing role enforcement leaves existing account enrollment active; users disable it separately in account settings. No enforcement default, authorization boundary, persistence schema or Internal Content API capability changes.

From CMS 1.110.8, the Security tab uses the bundled WebBlocks UI responsive row: the two-factor policy occupies five columns and request limits seven at viewport widths of at least 1200 px. Below that breakpoint the cards stack at full width in policy-first order. Cards align at the top with independent heights and form actions; request limits occupy the full row when two-factor policy controls are unavailable. This presentation change adds no custom layout CSS or JavaScript and changes no policy, request-limit default or persistence.

From CMS 1.111.2, removing an existing Super admin or site-role two-factor requirement shows a confirmation explaining that enrolled accounts still require verification at sign-in, with a link to the operator's account verification settings. The policy card also links enrolled operators to those settings. Adding or resaving unchanged requirements does not show a removal notice. Account enrollment, forced enrollment after recovery, verification and the separate disable action retain their existing security rules.

From CMS 1.106.4, enrolled active Super admins can reset another CMS-managed account from the Users form, using their own current password and a fresh email or recovery code. Self-reset, host-only targets and delegated/non-Super-admin actors are refused. Existing host system/user-management Gates remain enforced. Reset requires a non-secret reason and optionally replaces an inaccessible profile email, whose ownership remains unverified until setup. The shared ACL lock and ordered user-row locks protect post-lock authority and identity checks; reset state, code removal, remembered-token rotation and audit writes commit atomically. An audit-write failure rolls back the reset. The server-only `webblocks:two-factor:reset` command accepts account ID/current profile email, a required reason, optional replacement email, dry-run and explicit confirmation or `--force`. It works when the only Super admin is locked out, without changing passwords, account activity or role assignments. Console recovery has no CMS actor and is identified as server-command authority in access audit history. Reset actions are filterable there and record actor/target IDs, source, reason, time and before/after enrollment state; passwords and codes are not copied into the audit.

Relational `wbcms_two_factor_account_states` stores a per-account session version, reset time and forced-enrollment flag. Old browser sessions are rejected before route binding or mutation on their next web request, including host web routes; remembered tokens also rotate through the host provider's token-column and model-cast contract. Login events stamp the current version, and only successful email setup clears forced enrollment. Reset therefore requires enrollment even for otherwise optional roles and cannot be bypassed by changing role-enforcement settings. Revocation works independently of session storage and is not a promise to erase an already rendered page or cancel an in-flight request. Bearer-token API routes retain their independent authentication. Existing accounts are not reset or logged out merely by this additive migration. Fresh/update migrations are repeatable and preserve revocation and audit evidence on rollback.


## Revision Capture and Bulk Plans

Page and Shared Slot versions remain complete independent safety snapshots. Consecutive captures of the same owner reuse the latest content version when a canonical content hash matches; root capture time and object key order do not create a content change. Block/list order and editorial/workflow fields remain significant. Every capture still records its actor, source, event, label, reason and time in a separate capture event linked to the version. Explicit pre-change safety checkpoints and restore/publication checkpoints remain distinct versions and count toward the active retention limit. From 1.169.0, complete logical manifests share immutable owner-scoped typed SQL components for unchanged blocks, translations, settings and placement; no older revision is required to reconstruct a retained snapshot. Content is never shared across owners or sites. Declared core fields use typed records, while ordered structure preserves existing extensions. Repeated caption-track, gallery-weight and application-value entries each retain a typed record. Declaration-schema updates extend both retained legacy tables and installed component tables; an early missing-schema read does not permanently disable new storage after setup completes. Revision IDs, hashes, timestamps and API snapshot shapes remain stable. Capture events are bounded to the most recent 200 per version.

A content plan captures one completed page state after all its page-owned blocks and Shared Slot assignments, plus one completed state per newly created Shared Slot. Existing-page assignment plans preserve one pre-change safety checkpoint per affected page. Destructive replacement and promotion keep their pre-change checkpoint. Independent HTTP requests remain separate logical operations. Existing Shared Slot assignment targets are checked against the human-only block policy during validation and again before assignment; rejected plans create no versions or capture events. Failed transactions roll back both content and capture events.

From CMS 1.168.6, for bulk edits to existing blocks, prefer `PATCH /webadmin/api/pages/{page}/blocks` with `updates: [{block_id, patch}]`. A request accepts 1–500 patches in a list. Every block must belong to that page; several entries may update the same block in different locales, in input order. Each patch uses the safe fields, locale validation, typed settings/media/translation guards and human-only block restrictions of `PATCH /blocks/{block}`. The batch requires `content.apply`, the normal page/site and delegated field permissions, and `shared-slots.write` for a Shared Slot source page. A batch cannot reparent, create/delete blocks, bind sources or change workflow state. Page and Shared Slot identities and bindings are retained.

The batch locks its owner and target blocks, retains a complete pre-change owner checkpoint, applies every patch in one transaction, then captures the completed owner state. It creates at most two full snapshots, with normal unchanged-content reuse, rather than a full snapshot for every block/language patch. Shared Slot source batches use Shared Slot history. Intermediate capture suppression is limited to that owner, database connection and transaction scope; ordinary single-block requests and explicit restore/publication checkpoints keep their existing behavior. Errors roll back content, revision rows and capture events; a patch error includes its zero-based `failed_update` index. Success returns `page_id`, `updates_applied` and unique `updated_block_ids`; read back blocks/render the page for review. The active revision policy applies to both checkpoints. Clients must use this batch operation for grouping; separate HTTP requests are not combined implicitly. Full-tree authoring still uses content validate/apply.

From CMS 1.103.1, page-version API operations without an authenticated delegated
user return 403 rather than a server error; system tokens do not acquire additional
revision permissions.

The page-version detail API includes bounded `inspection.capture_history` with up to 100 recent events and a `has_more` flag; access uses the existing version-read permission. Historical rows retain their original revision metadata when no capture events exist. Snapshot size metadata is measured outside ordered queries. Age no longer delays retention. The newest n versions are retained under the same owner lock and transaction as content capture; safety checkpoints do not create an exception. Current live content is separate from history. A pruned restore source expires its technical preview rather than pinning history, and automatic-page adoptions retain their original-status/hash contract with a nullable historical reference.

### Configurable revision limits and explicit deletion

Maintenance → Cleanup is a single form with `backup_count` and `revision_count`, each an integer from 1 to 1000. The revision count is shared across Page, Shared Slot, site CSS/JavaScript and Embedded Application asset histories, applied separately to each owner/file. Fresh defaults are 3. Saved legacy Page/Shared Slot counts initialize the common value using the larger saved count; the backup count initially uses its saved pre-update count. Settings are stored as relational scalar values under `system.retained_backup_count` and `system.retained_revision_count`.

Every successful capture enforces the revision maximum under the same owner lock and transaction, including legacy snapshot storage and safety/publication/restoration captures. Current live content is separate from history. Saving a lower limit performs no sweep; the next capture prunes that owner's excess history. A failed transaction restores both content and deleted history. Revision IDs, complete independent snapshots, timestamps, hashes and API payloads remain intact. No migration or upgrade deletes history. The legacy mode fields remain accepted but cannot restore age-based retention or scheduling.

Manage revision history offers installation, site or one-owner scope, `keep` once and `purge` (zero retained history). Purge preserves current pages, blocks, translations, workflow and bindings; it creates no hidden archival/safety snapshot and does not delete independent backups. Read access is separate from deletion: `cms.revisions.delete` is site-delegable, excluded from default Editor permissions; API/MCP transports additionally need the explicit opt-in destructive `content.history.delete` capability. Existing tokens/custom roles are not broadened. Native job/management adapters require the same explicit history-deletion capability; `jobs.run` alone never grants revision deletion. Installation scope requires an unrestricted token owned by an active Super admin or a native Super admin; API activation additionally needs `maintenance.settings.write`.

API: GET `/webadmin/api/revisions/maintenance/preview` takes `scope_type=installation|site|owner`, `site_id` for site/owner, `owner_kind=page|shared_slot|both`, `owner_id` for owner, `action=purge|keep|activate`, `page_keep` and `shared_keep` (1–1000, ignored for purge). POST `/revisions/maintenance` repeats the scope with `preview_hash` and `confirmed=true`, returning 202 with saved `run_id`, `progress_url`, `step_url` and `pause_url`. Repeat confirmation is idempotent for that actor/scope/preview; a changed preview returns 409. GET progress never performs work; POST step advances a short bounded pass; POST transition accepts `action=pause|cancel`. Scope authorization is checked on every endpoint. No new MCP deletion tool is granted implicitly.

The existing JobRunner persists typed scope, cursor, lease and counters in SQL. Admission fences edits/captures in the selected scope while the job runs; public reads and unrelated edits remain available. Pause, cancel or a one-minute abandoned admission releases editing. Old lease/epoch workers cannot continue after expiry. Each run also stores per-kind revision-ID boundaries: it cannot delete later writes, and finalization takes admission exclusively and refuses policy activation if new in-scope history appeared. Policy activation and the shared runner’s run/attempt completion ledger commit atomically, so a lost response cannot leave applied policy recorded as unfinished work. Count, sequence, component-reference and pruning reads use current SQL locks so an older MySQL repeatable-read view cannot bypass the bound. Site moves check both the current and original site against active admission; each stored target is rechecked against its saved site before history is touched. If a site is deleted while its job is paused, only installation authority may manage that orphaned run; its stored scope never widens. Continuing requires a fresh preview and confirmation, including intervening edits; generic resume is refused. Retained manifests are verified against the legacy content hash before old storage is removed, with reference-safe collection of unreferenced components. The panel advances work while open and needs no cron, Redis or daemon.

Legacy API/CLI activation requests remain supported and update the same common revision count after their confirmed pass. Older panel links requesting activation redirect to the simple Cleanup form; the manual history screen offers only one-time keep/purge. CLI: `php artisan system:cleanup page-revisions --keep-latest=5 --dry-run`; remove `--dry-run` and add `--confirm` after reviewing the scope. `--purge-all` (or `--keep-latest=0`) removes all history. `--site=ID --owner=ID` narrows scope; `shared-slot-revisions` selects Shared Slots. `--activate-limit --keep-latest=N` activates a positive installation-wide maximum after cleanup. Do not combine these explicit operations with `--scheduled`.

Logical snapshot bytes count shared content in each snapshot; they are neither physical disk usage nor guaranteed reclaimed bytes. SQL row deletion reuses InnoDB space and does not automatically run OPTIMIZE or shrink database files. Whole-system backup/restore includes both legacy snapshots and the new component/manifests/sequence tables.

New pages offer the built-in Page Layouts `default`, `docs`, and `columns`. The system `article` layout and its original rendering remain available to pages that already use it. The panel uses the same visual layout picker in the new-page form and Page Management settings. Page Slot rows follow public placement. Docs groups Sidebar separately from the content column. Block ordering within each slot is independent.

Default creates Header, Main, and Footer. Its existing Sidebar stays between Main and Footer. Docs creates Header, Sidebar, Main, and Footer, and renders Sidebar alongside the full content column. Columns creates Header, Main, and Footer by default. Its optional `sidebar-left` and `sidebar-right` are distinct Slot Types, with independent blocks and exact-name Shared Slot bindings. Header and Footer span the page, and on narrow screens the center row flows Left Sidebar, Main, Right Sidebar.

`GET /webadmin/api/page-layouts` distinguishes automatically provisioned slots with `auto_add`. Slot sync skips optional Columns sidebars and the legacy Default Sidebar. A Content Plan can request either Columns slot under `slots` or through a Shared Slot assignment for the new page. MCP `create_page_draft` and `PATCH /webadmin/api/pages/{page}/layout` accept `column_sidebars` as an array of those slot names. For the PATCH, omission preserves existing Columns sides and an empty array requests removing both. Leaving a Columns side unselected can remove its empty slot. A layout or sidebar change that would lose populated content or an attached Shared Slot is rejected.

Main on a public page cannot be deleted or set to Disabled through authoring controls. Main may be empty or use a compatible Shared Slot. A missing or previously disabled Main must be restored or enabled before page publication, promotion of a staged update, or restoring a draft as published. Revision restoration cannot remove or disable an already enabled Main. Internal Shared Slot source pages are exempt.

An existing page can keep its assigned Page Layout after that layout is deactivated. Panel page settings can still be saved, and `PATCH /webadmin/api/pages/{page}/layout` accepts the same inactive handle with an empty `writes` list and no revision capture. An explicit layout selection for a new page or a change to a different layout requires an active handle. The legacy `dashboard` alias follows the eligibility of `docs` in panel page settings and the layout PATCH endpoint.

`PATCH /webadmin/api/blocks/{block}` uses the existing default locale only when `locale` is omitted. An explicitly supplied unknown or malformed locale code or ID returns HTTP 422 with `invalid_block_translation_locale` before any block or translation write. Translation writes also require the resolved locale to be enabled for the block's site.

Content Plans and page and Shared Slot block creation validate the entire destination ancestor chain. For example, Navbar Brand needs a Navbar ancestor, even when its immediate parent is a Container. A persisted destination must stay in the same page and slot and must have a complete, acyclic chain. Staged promotion checks new placements and relocated branches, including descendants whose immediate parent did not change. Existing blocks can still receive field-only PATCH updates, and a staged copy can retain an unchanged legacy placement.

## HTML Block API Policy

The restriction keeps AI page construction in native, CMS-editable blocks. It is an authoring boundary, not a blanket ban on existing HTML in operational data.

| Surface | `html` behavior |
| --- | --- |
| CMS admin | Human operators may create and edit reviewed Trusted HTML. |
| Public renderer | Existing published HTML blocks continue to render. |
| API discovery | Report `api_readable: true`, `api_writable: false`, `authoring: human_only` and `api_lifecycle_allowed: true`. No writable HTML payload example is offered. |
| Content validate/apply and incremental block create | Reject new or replacement HTML payloads before writing, with `block_type_not_api_writable`. |
| Existing HTML block PATCH | Reject direct authoring writes; a lifecycle action uses its dedicated native operation. |
| Native copy, move, reorder, Shared Slot assignment, staging, promotion and publication | Use existing persisted content and the normal operation/site/workflow authority. Preserve HTML bytes; the presence of HTML does not freeze unrelated structured content. |
| Delete/clear/structured slot replacement | Use the normal explicit destructive/draft permissions and safety revisions. The HTML authoring restriction does not create an additional deletion ban. New replacement payloads must still use structured blocks. |
| Native site transfer and full backup recovery | Use the approved native artifact, separate lifecycle capability, confirmation and existing inspection/safety/recovery contracts. Full recovery additionally checks the approved SHA-256 under the process-held backup lease. It can restore historical account/security data; it does not expose account/role/token CRUD. |
| API authoring capabilities | No authoring capability permits generated Trusted HTML or rewrites of existing HTML. Do not construct an import/backup artifact to evade this content-authoring rule. |
| Read endpoints | May inspect existing HTML under the applicable read policy. |

`BlockTypeApiAuthoringPolicy` remains the shared authoring contract. Block normalizers and direct existing-block PATCH reject HTML content payloads. Scope inspection helpers identify human-authored content without globally denying native lifecycle operations. MCP retains its existing draft access, consent and editable-block restrictions; this API lifecycle clarification grants no new MCP tool scope. Page publication, deletion, site authority, staged baseline checks, revision capture, archive validation and recovery safeguards remain independent requirements.

## What “CMS-Manageable” Means

A design is CMS-manageable only when all of the following are true:

- Visible content is stored in native translation fields, settings, Media Library relations, Navigation records, Commerce records, or child blocks.
- The normal block editor exposes the fields needed to maintain the result.
- Public markup comes from a package or plugin renderer, not from page content.
- Presentation uses documented variants, settings, theme tokens, and stable CSS hooks.
- Reordering or editing content does not require editing HTML or CSS.
- Mobile behavior comes from the renderer, WebBlocks UI, or stable site CSS rather than duplicated mobile markup in content.

A renderer may recognize a legacy or internal value that the normal admin form does not expose. Such a value is documented as a compatibility input, not as a recommended AI authoring field.

## Design Decision Table

| Visual need | Preferred contract | Stop condition |
| --- | --- | --- |
| Major page band | `section` with child blocks | Do not put visible copy in Section settings. |
| Width constraint | `container` | Do not use Container as a card or surface. |
| Vertical content rhythm | `stack` | Do not use Container only to obtain vertical flow. |
| Main content plus a compact action or value | `split` | Use exactly two direct children; nest Stack when a side needs multiple blocks. |
| Horizontal actions or compact items | `cluster` | Do not use Grid for a single button row. |
| Responsive repeated cells | `grid` with structured children | Do not use Grid to fake a semantic table. |
| Page title, intro, badge, icon, metadata | `content_header` | It always owns an H1; do not use it for ordinary nested headings. |
| Marketing intro | `hero` | Hero supports left, centered, split, and full-bleed layouts; split renders foreground media while full-bleed creates an unframed photographic band. Report a gap when the design requires a second editable foreground image or arbitrary nested content. |
| Conversion band | `cta` | Current CTA does not accept normal structured children other than managed legacy button children. |
| Repeated feature or stat items | `columns` and `column_item` | Prefer `grid` and composable `card` when arbitrary nested content is needed. |
| Composable card | `card` plus Card regions | Use only for independently bounded/actionable content; variants are default, flat, muted, highlight, and accent. |
| Single semantic image | `image` | Use Gallery for collections and background media fields for supported backgrounds. |
| Image collection | `gallery` | Do not add a separate HTML lightbox. |
| Slider/carousel | `slider` plus `slide` | Use Gallery when the content is only an image collection. |
| Navigation | Navigation records plus Navbar/Sidebar blocks | Do not hardcode navigation anchors in HTML. |
| Contact form | `contact_form` | Do not use raw `<form>` markup or `mailto:` as the normal form. |
| Ratings/comments | `rating` and `comments` | Do not reproduce engagement storage or forms in HTML. |
| Unsupported one-off composition | Capability-gap report | Never default to `html`. |

## Canonical Content-Plan Shape

Use nested `children` arrays. Do not submit database relationship IDs in a content plan.

```json
{
  "type": "section",
  "settings": {
    "spacing": "lg"
  },
  "children": [
    {
      "type": "container",
      "settings": {
        "width": "lg"
      },
      "children": [
        {
          "type": "plain_text",
          "translations": {
            "content": "Editable copy"
          }
        }
      ]
    }
  ]
}
```

Content-plan conventions:

- Put locale-owned copy directly under `translations` for the selected plan locale.
- Put URL, target, presentation variant, and other shared options under `settings`.
- Cookie Settings also accepts `variant` directly on the block. If a page-owned block in a plan includes both forms, `settings.variant` keeps its existing precedence.
- Put direct Media Library assignment in `media_id`.
- `slide`, `image`, `hero`, `section`, `card`, `cta`, `content_header`, and
  `link-list-item` also accept an optional top-level `mobile_media_id` referencing
  an image Media Library record. Content plans and single-block creation use
  the same block type and Media Library checks. It is stored in `block_media` with role
  `mobile_image`, shared across locales, and editable through the admin media
  picker and `PATCH /blocks/{block}`. On screens up to 768 px wide it replaces
  the default image; an absent, deleted, or private mobile image falls back to
  the default. Send `null` to clear it; omitting it in PATCH preserves it.
  Foreground images use `<picture><source media="(max-width: 768px)">`;
  background blocks use a responsive CSS background. Use another crop of the
  same visual: alt text, captions, position, fit, overlays, and links stay
  shared. The Image block's Gallery Viewer continues to open the default
  full-resolution image. Gallery items, brand logos, video, and audio do not
  accept this field.
- Put Gallery items in `gallery_items` or `gallery_media_ids`.
- For an existing Gallery block, `GET /webadmin/api/blocks/{block}` returns ordered `gallery_items` with media IDs, positions (`sort_order`), and saved measurements. PATCH accepts a subset of existing items identified by `media_id` and, when the same media appears more than once, `sort_order`. PATCH accepts measurements as positive JSON integers and updates provided measurements or item copy fields (`alt_text`, `caption`, `overlay_title`, `overlay_text` in the requested locale). Omission preserves values and null clears them. Use a content plan to change the item list or order.
- Use only nested `children`; do not send `id`, `parent_id`, `block_id`, `slot_type_id`, or `block_type_id`.
- From 1.105.9, discovery and content-contract responses expose `authoring_settings_schema` revision 1. New or changed core settings must match the per-block field rules; unknown fields and invalid values return field-specific 422 errors. Existing descriptive `settings_schema` payloads remain unchanged. Read the operation-specific `writes` and `closed_reason` metadata before authoring.

Optional `page.settings.source_sync` metadata retains only `type`, `source_id`,
`source_path`, `source_sha256`, `managed_slots` and `last_synced_at`. Public
documentation identities and filenames may contain topic words such as token,
secret or password. Credential assignments, authorization header values,
recognized bare key/token formats, private key material, credential-bearing
URLs and private `.env` file components are rejected without echoing their
values. String limits, control-character checks and relative source-path rules
remain enforced. Validation is read-only; successful creation and staged
promotion retain the complete accepted source binding.

## Public Rendering Shell

From CMS 1.147.2, the bundled WebBlocks UI spaces `wb-stack` children with
one flex gap. Hidden inputs and non-rendered children do not add leading or
trailing spacing. Explicit `wb-gap-*` values take precedence instead of adding
to a second sibling-margin layer. Nested stacks keep their own spacing, and
authored child margins remain additive. Existing size-only stack classes keep
their historical block-flow spacing; new vertical layouts include `wb-stack`.

The packaged favicon URLs use a revision derived from each asset's file
contents. Normal pages, the branded 404 and the built-in maintenance page
use the same revision rule. A site's selected public favicon still takes
precedence on its public pages. From CMS 1.171.0, the optional `dark_favicon_media_id` on
`wbcms_sites` pairs with `favicon_media_id`. The browser selects tab icons
via `prefers-color-scheme`. The Apple touch icon uses the default selection.
Public pages and previews resolve both selections from the owning site,
including when a layout supplies only a default icon URL alongside the site.
A pair of PNGs produces 16, 32 and 48 px icons for each browser color scheme.
Navbar and sidebar brand blocks pair `media_id` with the top-level
`dark_logo_media_id` (the `dark_logo` block media role). Public logos follow
explicit page mode or the system preference in auto mode. A single selection
covers both modes. Neither field requires per-site CSS or JavaScript.

From 1.172.0, Sidebar Brand uses the theme link tone by default and respects
Appearance text overrides per mode, including system preference in auto mode.
For Sidebar Footer, the exact translated subtitle `{{ webblocks.ui_credit }}`
opts into the bundled WebBlocks UI version and a localized developer link to
https://fklavye.net on a separate line. This is a footer preset, independent
of user-defined site variables. Other subtitles remain escaped plain text.
The title, callout content and variant are independent of this choice.

Normal main-slot rendering provides:

```html
<main class="wb-public-main" id="main-content">
  <div class="wb-container wb-container-lg">
    <div class="wb-stack wb-gap-6">
      <!-- page blocks -->
    </div>
  </div>
</main>
```

Blocks marked **root-owning** place `data-wb-public-block-type` on their own semantic root. Other top-level blocks normally receive:

```html
<div class="wb-public-block" data-wb-public-block-type="block-handle">
  <!-- renderer output -->
</div>
```

Underscores normalize to hyphens in `data-wb-public-block-type`; for example `content_header` becomes `content-header`.

## Quick Catalog Index

The current published core catalog contains 60 rows:

| Group | Handles |
| --- | --- |
| Layout and composition | `accordion`, `accordion-item`, `section`, `container`, `stack`, `split`, `cluster`, `grid`, `card`, `card_header`, `card_body`, `card_footer`, `card_media`, `slider`, `slide` |
| Editorial and marketing | `header`, `plain_text`, `rich-text`, `content_header`, `hero`, `cta`, `columns`, `column_item`, `feature-grid`, `feature-item`, `stat-card`, `image`, `gallery`, `download`, `file`, `video`, `external-content`, `audio`, `code`, `button_link`, `table`, `quote`, `page-list`, `application` |
| Navigation | `link-list`, `link-list-item`, `navigation-auto`, `toc`, `breadcrumb`, `header-actions`, `sticky-navbar`, `navbar-brand`, `navbar-navigation`, `sidebar-brand`, `sidebar-navigation`, `sidebar-nav-item`, `sidebar-nav-group`, `search-form`, `sidebar-footer` |
| Pattern, form, and engagement | `alert`, `contact_form`, `rating`, `comments` |
| System actions | `cookie-settings` |
| Human-only advanced | `html` |

## Layout And Composition Blocks

### `accordion` — Accordion

| Contract area | Source-backed behavior |
| --- | --- |
| Purpose | Group collapsible items containing structured blocks. |
| Admin-editable content | Optional translated `title` and introductory `content`. Uses the existing Block info, Block fields and Settings tabs. |
| Settings | `single_open`: boolean, default `true`. Stored in typed relational navigation settings and independent revision snapshots. `false` allows several items to stay open. |
| Children | Only `accordion-item`. Use the existing page/Shared Slot child picker and ordering controls. Incremental editing may create empty containers; content plans require children. |
| HTML | Owns a section root around `wb-accordion`. Each item owns native `details > summary` and one body. Single-open groups use a unique native `name` for each render; multiple-open mode omits it. All items start closed. UI owns chevrons, keyboard focus and spacing; no custom CSS/JS is needed. |
| Compatibility | Historical title/content child items still render safely without conversion or deletion. Draft `faq-list` retains its existing compatibility renderer. |

### `accordion-item` — Accordion item

| Contract area | Source-backed behavior |
| --- | --- |
| Purpose | Required translated heading and a body of ordered child blocks. |
| Admin-editable content | `title`, required and at most 255 characters. The body uses existing child blocks and their own editors. There is no separate body text/settings field. |
| Settings/media | No new item-specific settings or direct media. Image and other media children retain their existing fields, media relationships and independent localized captions/alt text. |
| Placement | Must be a direct child of `accordion`; never a root block or an arbitrary container child. |
| Body children | Derived from published core `content`, `layout`, `form` and `pattern` categories, plus `link-list`. This includes the usual editorial/media/layout blocks, Slider, external content, Contact form, Embedded Application and nested Accordion. Enabled plugin blocks declared in those categories are included without adding their slugs to an accordion-specific list. Child-only regions/items require their owning blocks; site navigation, system-only controls and advanced HTML are not direct body choices. Existing placement, published/enabled catalog discovery and authorization checks still apply. |
| HTML | Owns `details.wb-accordion-item > summary.wb-accordion-trigger + div.wb-accordion-body`; existing public block renderers compose the body inside `wb-stack wb-stack-4`. |
| Lifecycle | Shared Slot ownership, locale fallback, revisions, copying, staging and export/import continue through native block trees. API title updates cannot clear the required title. |


### `section` — Section

| Contract area | Source-backed behavior |
| --- | --- |
| Purpose | Major semantic page band and child grouping. |
| Admin-editable content | No visible copy. Optional `settings.layout_name` is editor metadata only. |
| Settings | `spacing`: empty, `sm`, `lg`; `flow`: normal, offset-up, overlap-previous; optional background `media_id`; `background_position`: center, top, bottom, left, right; `background_overlay`: soft, medium, strong, none. |
| Children | Any supported published child type; at least one renderable child is required by API plans. |
| HTML | Root-owning `<section class="wb-section [wb-section-sm or wb-section-lg] [wb-public-section--offset-up or wb-public-section--overlap-previous] wb-stack" data-wb-public-block-type="section">…</section>`. Background media adds package-owned class/style hooks. Flow modifiers reset on small screens. |
| Example appearance | A full-width themed band containing a constrained Container, or one deliberately shifted band that breaks uniform vertical rhythm. |
| Avoid | Visible text in settings, empty chrome, using Section as a card, or overlapping several consecutive sections. |

### `container` — Container

| Contract area | Source-backed behavior |
| --- | --- |
| Purpose | Width constraint and optional child flow. |
| Admin-editable content | No visible copy; optional editor-only `layout_name`. |
| Settings | `width`: empty, sm, md, lg, xl, full; `flow`: stack or none. |
| Children | Any supported published child type; at least one child required by API plans. |
| HTML | Root-owning `<div class="wb-container [wb-container-*] [optional wb-stack]" data-wb-public-block-type="container">…</div>`; `wb-stack` requires explicit `flow: stack`. |
| Example appearance | Centered page content with a maximum width; the neutral default composes directly with a Cluster inside Navbar. |
| Avoid | Treating width as a surface, card, or theme role. |

### `stack` — Stack

| Contract area | Source-backed behavior |
| --- | --- |
| Purpose | Vertical flow and consistent rhythm between direct child blocks. |
| Admin-editable content | No visible copy; optional editor-only `layout_name`. |
| Settings | `spacing`: empty/default, 1, 2, 3, 4, 6, 8. |
| Children | Any supported published child type; at least one child required by API plans. |
| HTML | Root-owning `<div class="wb-stack [wb-stack-{n}]" data-wb-public-block-type="stack">…</div>`. |
| Example appearance | A product name, description, and supporting note arranged from top to bottom. |
| Avoid | Page-width control, horizontal actions, or equal columns. |

### `split` — Split

| Contract area | Source-backed behavior |
| --- | --- |
| Purpose | Two-sided composition where the first child grows and the second stays content-sized. |
| Admin-editable content | No visible copy; optional editor-only `layout_name`. |
| Settings | `gap`: empty/default, 0, 1, 2, 3, 4, 6, 8; `items_alignment`: center/default, start, end, stretch; `width`: auto/default or full; `responsive`: stack or preserve. New admin/API blocks default to stack while existing empty settings preserve the legacy row. The shared `mobile_order` setting accepts `default`, `media_first`, or `text_first`. It applies to a stacking Split with exactly one media side. |
| Children | The panel, Content API, and MCP use the same two-child limit for direct placement. Authors can add the two children separately and the panel can retype an existing child in place. A move out of a full Split in the panel or MCP exchanges positions with a block from the destination sibling group in the same slot. Staged API promotion validates that a retained full Split still has two direct children. Nested API payloads for a new Split require exactly two direct children. Put a Stack inside either side when that side needs multiple blocks. |
| HTML | Root-owning `<div class="wb-split …" data-wb-public-block-type="split">…</div>` with allowlisted `wb-*` classes. Responsive stack adds package-owned `.wb-public-split--stack-mobile` and changes to a full-width column at 48rem and below. |
| Example appearance | Product identity on the left and a price plus buy action on the right. |
| Avoid | Repeated equal columns, wrapping button groups, or more than two direct children. |

### `cluster` — Cluster

| Contract area | Source-backed behavior |
| --- | --- |
| Purpose | Horizontal or inline composition, especially actions and navbar internals. |
| Admin-editable content | No visible copy; optional editor-only `layout_name`. |
| Settings | `gap`: empty, none, xs, sm, md, lg; `alignment`: start/default, center, end, between; `items_alignment`: center/default, start, end, stretch; `wrap`: wrap/default or nowrap; `width`: auto/default or full. |
| Children | Any supported published child type; at least one child required by API plans. |
| HTML | Root-owning `<div class="wb-cluster …" data-wb-public-block-type="cluster">…</div>` with allowlisted `wb-*` classes. |
| Example appearance | A responsive two-button CTA row or brand/navigation/actions row. |
| Avoid | Large repeated card grids. |

### `grid` — Grid

| Contract area | Source-backed behavior |
| --- | --- |
| Purpose | Responsive multi-column layout. |
| Admin-editable content | No visible copy; optional editor-only `layout_name`. |
| Settings | `columns`: 2, 3, 4; `ratio`: equal, lead-left, lead-right (asymmetric ratios apply only to two columns); `gap`: empty, 3, 4, 6; `alternate_media_text_sections`: boolean; `alternate_start`: media_left or text_left. |
| Children | Any supported published child type; at least one child required by API plans. |
| HTML | Root-owning `<div class="wb-grid wb-grid-{n} [wb-gap-{n}] [wb-public-grid--lead-*]" data-wb-public-block-type="grid">…</div>`. Lead ratios render as 2:1 or 1:2 above the normal one-column mobile breakpoint. Alternating mode may change direct-child order without changing the root. The shared `mobile_order` setting accepts `default`, `media_first`, or `text_first`. In a two-column Grid, it changes the stacked order of each pair with exactly one media cell at 600px and below. Desktop positions are preserved. |
| Example appearance | Three Card blocks in a feature row, or paired Image/content groups alternating left and right. |
| Avoid | Semantic tables or a compact action row. |

### `card` — Card

| Contract area | Source-backed behavior |
| --- | --- |
| Purpose | Composable framed surface. |
| Admin-editable content | No normal visible parent copy; optional editor-only `layout_name`. Legacy no-region Card rows may still render old copy. |
| Settings | Optional Card style on the shared `variant` column: `flat`, `muted`, `highlight`, `accent`; an empty variant renders the default card. Optional background image `media_id`, `background_position`, `background_overlay`. Optional `url` and `target` make the entire composable Card one semantic link. |
| Children | Direct children restricted to `card_header`, `card_body`, `card_footer`, and `card_media`; at least one child required by API plans. |
| HTML | Root-owning `<article class="wb-card">…</article>`, or `<a class="wb-card wb-no-decoration">…</a>` when a whole-card URL is configured. Linked Cards must not contain nested interactive controls. |
| Example appearance | Image or icon header, editable body content, and action footer inside one native Card shell. |
| Avoid | Cards nested inside Cards or using legacy parent copy for new content. |

### `card_media` — Card media

| Contract area | Source-backed behavior |
| --- | --- |
| Purpose | Opt-in managed image, independent of the Card background. |
| Admin-editable content | Existing Media Library picker; translated alt text and caption; optional URL and Gallery Viewer. Native radio cards display miniature placement diagrams and a live preview of the primary image; an optional mobile override does not replace that preview. Card entry links retain their owning card in page and Shared Slot editors; full and fragment modals load permitted media choices. Browser form IDs are normalized before checking the parent page and slot. |
| Settings | `card_media_layout`: none, top, header-first, body, header, footer, bottom, start, end, overlay. Independent fit (contain/cover), aspect (natural/wide/16-10/square/portrait), size (sm/md/lg), surface (default/muted/dark), integer focus X/Y (0–100), and width (15–85). The internal `card_media_legacy_copy` flag retains historical copy when changing or removing media. |
| Children | Not a container. One managed image under Card or its Header/Body/Footer. Placement changes move the same block transactionally and preserve other child order. |
| Media | Native image relation, responsive candidates, and optional mobile image at 768px; captions and alt text remain separate translations. |
| HTML | Root-owning figure with a direct viewport. Caption stays outside the cropped viewport. Overlay content lives inside the viewport, outside any image link. |
| Compatibility | Ordinary cards and Image/Gallery blocks keep their renderer. Hidden/cleared/deleted managed images retain legacy content. New frames use the bundled WebBlocks UI v2.41.0 card-media API. |
| Avoid | Duplicate managed images, ambiguous target regions, and nested media links/viewer triggers inside a whole-card link. |

### `card_header` — Card Header

| Contract area | Source-backed behavior |
| --- | --- |
| Purpose | Header region inside Card. |
| Admin-editable content | No direct copy; child blocks hold content. Optional editor-only `layout_name`. |
| Settings | `icon_slug` from the active content icon catalog; `icon_tone`: default, soft, brand, accent, highlight, bold, quiet; `icon_size`: default, sm, lg, xl. |
| Children | Structured content children. Do not nest Card region blocks. Normal placement is directly under Card. |
| HTML | Root-owning `<div class="wb-card-header" data-wb-public-block-type="card-header">[icon]…</div>`. |
| Example appearance | Card title row with a catalog icon and nested Header/Plain Text. |
| Avoid | Placement outside Card. |

### `card_body` — Card Body

| Contract area | Source-backed behavior |
| --- | --- |
| Purpose | Main content region inside Card. |
| Admin-editable content | No direct copy; child blocks hold content. Optional editor-only `layout_name`. |
| Settings | No public visual setting beyond editor-only `layout_name`. |
| Children | Structured content children; API plans require at least one. Do not nest Card region blocks. |
| HTML | Root-owning `<div class="wb-card-body" data-wb-public-block-type="card-body">…</div>`. |
| Example appearance | Card copy, Image, Rich Text, or a small Cluster of buttons. |
| Avoid | Placement outside Card. |

### `card_footer` — Card Footer

| Contract area | Source-backed behavior |
| --- | --- |
| Purpose | Supporting or action region inside Card. |
| Admin-editable content | No direct copy; child blocks hold content. Optional editor-only `layout_name`. |
| Settings | No public visual setting beyond editor-only `layout_name`. |
| Children | Structured content children; API plans require at least one. Do not nest Card region blocks. |
| HTML | Root-owning `<div class="wb-card-footer" data-wb-public-block-type="card-footer">…</div>`. |
| Example appearance | One or two Button Link children aligned by a nested Cluster. |
| Avoid | Placement outside Card. |

### `slider` — Slider

| Contract area | Source-backed behavior |
| --- | --- |
| Purpose | Composable carousel that fills its placed container. |
| Admin-editable content | No visible parent copy; optional editor-only `layout_name`. |
| Settings | `height`: auto, fill, viewport, large, medium, small, custom; optional `min_height`; `aspect_ratio`: 16/9, 4/3, 1/1; `interval_ms`: 1000–30000; booleans `autoplay`, `pause_on_hover`, `show_arrows`, `show_dots`, `loop`, `swipe`, `keyboard`; `overlay`: none/default, soft, medium, dark, strong; `content_position`: center/default, center-left, center-right, top-left, top-center, top-right, bottom-left, bottom-center, bottom-right; `content_width`: medium/default, narrow, wide, full; `text_color`: auto/default, light, dark; `background_fit`: cover/default or contain. Transition is currently normalized to slide. |
| Children | Only `slide`; at least one Slide required. |
| HTML | Root-owning `<section class="wb-slider …" data-wb-slider data-wb-public-block-type="slider">` with viewport, track, optional arrows, and dots. The first slide receives `fetchpriority="high"` only when its Slider is the leading content branch after header/sidebar slots; nested Section, Container and Stack leading branches are eligible. Other slides use `low`. Sources remain eager and directly addressable; interaction, focus and autoplay remain WebBlocks UI-owned. |
| Example appearance | Full-width hero carousel, card-contained slider, or background-media panels with editable child content. |
| Avoid | Static image galleries. |

### `slide` — Slide

| Contract area | Source-backed behavior |
| --- | --- |
| Purpose | One panel inside Slider. |
| Admin-editable content | No direct visible copy; optional editor-only `layout_name` and shared `aria_label`. |
| Settings | Background image `media_id`; `background_position`; `background_overlay` (`none`, `soft`, `medium`, `strong` — each renders a distinct scrim since WebBlocks UI 2.22.0; before that `medium` collapsed onto `strong`); `content_position`: center/default, center-left, center-right, top-left, top-center, top-right, bottom-left, bottom-center, bottom-right; `content_width`; `text_color`; `background_fit`. |
| Children | Any supported structured child type; a background-only Slide is allowed. Normal parent is Slider. |
| HTML | Root-owning `<article class="wb-slide …" data-wb-public-block-type="slide">[optional picture > img.wb-slide-media]<div class="wb-slide-content">…</div></article>`. Public raster media uses aspect-preserving 640/1280/1920-width candidates, measured widths, `sizes="100vw"`, intrinsic dimensions and asynchronous decoding. Optional WebP sources require successful GD conversion and precede original-format fallbacks. Mobile sources up to 768px precede desktop sources. Missing/private mobile media, unsupported codecs and failed transforms retain the existing fallback. Position, fit and overlay remain shared. |
| Example appearance | Background product photo with nested Header, Plain Text, and Button Link content. |
| Avoid | Standalone top-level use when no carousel semantics are intended. |

## Editorial And Marketing Blocks

### `header` — Header

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | `translations.title`. |
| Settings and variants | `settings.variant`: h1–h6; `alignment`: left, center, right; `anchor`: safe same-page ID; `include_in_toc`: boolean, default true. |
| Children/media | None. |
| HTML | Root-owning `<h1>` through `<h6>` with optional alignment class and a stable `id`. New headings save an automatic anchor when none is supplied; historical missing anchors fall back to block identity. Existing valid anchors and legacy URL targets remain supported. Within a page, duplicate explicit anchors retain the lowest-ID heading target and other headings receive unique automatic targets. Repeated collection instances receive distinct render-only targets derived from their loop, template, enclosing instances and source record identity; stored template anchors are unchanged and editorial targets remain reserved. |
| Example appearance | Semantic section heading that can be indexed by TOC. |
| Avoid | Page intro with metadata; use Content Header. |

### `plain_text` — Plain Text

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | `translations.content` as escaped plain text. |
| Settings and variants | `alignment`: left, center, right. |
| Children/media | None. |
| HTML | Generic wrapper plus `<p class="[wb-text-*]">…</p>`. |
| Example appearance | Short paragraph, label, or supporting sentence. |
| Avoid | Lists, links, headings, or formatted body copy. |

### `rich-text` — Rich Text

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | `translations.content` through the safe Rich Text editor and sanitizer; editor history supports undo/redo, with a word counter and optional focus mode. |
| Settings and variants | None. Unsupported formatting, attributes, and classes are stripped; pasted headings and table cells retain their text as paragraphs, and executable/media markup is removed. |
| Children/media | None. |
| HTML | Generic wrapper plus `<div class="wb-rich-text">[sanitized editorial markup]</div>`. |
| Example appearance | Several paragraphs with safe inline emphasis, links, and simple lists. |
| Avoid | Layout markup, `<style>`, scripts, iframes, forms, buttons, tables, or a complete page. |

### `content_header` — Content Header

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | `translations.title`, `translations.subtitle` as intro, `translations.eyebrow` as optional badge label, `translations.meta` as metadata items. |
| Settings and variants | `alignment`: left, center, right; `icon_slug`; `icon_tone`; `icon_size`: default, sm, lg, xl; `badge_tone`: neutral, info, success, warning, danger; optional background image and overlay settings. |
| Children/media | No children; direct image `media_id` is background media. |
| HTML | Root-owning `<header class="wb-content-header …">` with optional icon/badge cluster, fixed `<h1 class="wb-content-title">`, subtitle, and metadata row. |
| Example appearance | Page title with optional product badge/icon, concise lead text, and two metadata labels. |
| Avoid | Nested sections where H1 is semantically wrong. |

### `hero` — Hero

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | `translations.title`, `translations.subtitle` as eyebrow, `translations.content`. Action buttons are separate child `button_link` blocks with their own admin form. |
| Settings and variants | `variant`: default, muted, soft, accent; `layout`: left, centered, split, or full-bleed; `title_tag`: h1, h2, h3; optional background image and overlay settings. The shared `mobile_order` setting accepts `default`, `media_first`, or `text_first`. For split Hero with foreground media, `media_first` places it above the copy at 900px and below. The other options preserve the existing copy-first arrangement. |
| Children/media | Actions are child `button_link` blocks or a `cookie-settings` system action, with no fixed count. In left/centered/full-bleed layouts `media_id` is background media; in split it renders as a foreground image beside the copy. |
| HTML | Legacy layouts own `<section class="wb-card wb-promo [wb-card-*]">`; split adds `.wb-promo--split` and `.wb-promo-media`. Full-bleed deliberately drops the card class and uses `.wb-public-hero--full-bleed` with an aligned `.wb-public-hero__copy`. |
| Example appearance | A contained promo, foreground image/copy split, or unframed viewport-wide photographic hero, plus actions. |
| Hard limitation | No second foreground image, product-price/trust-strip region, or arbitrary nested content. |
| Actions | Add `button_link` children; they render inside `.wb-promo-actions`. `primary_cta` / `secondary_cta` `{label, url}` objects remain accepted as a shorthand that writes the first two of those children. Do not reach for a sibling Cluster with Button Link — that renders outside the promo root. `allowed_child_handles` also lists legacy `button`, which has no published catalog row and stays in `unreachable_child_handles`. |

### `cta` — CTA

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | `translations.title`, `translations.subtitle` as eyebrow, `translations.content`. Action buttons are separate child `button_link` blocks with their own admin form. |
| Settings and variants | `variant`: default, muted, soft, accent; optional background image and overlay settings. CTA title renders as H2. |
| Children/media | Actions are child `button_link` blocks, with no fixed count; direct image `media_id` is background media. |
| HTML | Root-owning `<section class="wb-card wb-promo [wb-card-*]">` with `.wb-promo-copy` and optional action row. |
| Example appearance | Short conversion band near the end of a page. |
| Actions | Identical to Hero: add `button_link` or `cookie-settings` children, or use the `primary_cta` / `secondary_cta` shorthand. |
| Limitation | `settings.layout=centered` is renderer-compatible but is not exposed by the normal CTA admin form and is not a recommended AI authoring field. |

### `columns` — Columns

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | `translations.title`, `translations.subtitle`, `translations.content`; child item title, badge, content, URL, icon, and tones. |
| Settings and variants | `settings.variant`: cards, plain, stats. New Internal Content API plans default an omitted variant to `plain`; `cards` must be deliberate. Existing stored blocks with an empty variant retain the legacy cards renderer fallback. |
| Children/media | Only `column_item`. Child count selects stack, 2-column, 3-column, or 4-column layout. |
| HTML | Root-owning `<section class="wb-stack wb-gap-4">` with optional intro and a responsive item grid. |
| Example appearance | Three benefit cards, four compact features, or a simple metric row. |
| Manageability caveat | The stats renderer can use child `subtitle` as the value, but normal Column Item admin forms do not expose that subtitle. AI-created stats that depend on it are not fully manageable and should be avoided until the form contract is aligned. |

### `column_item` — Column Item

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | `translations.title`, `translations.content`, optional `translations.eyebrow` badge; shared `settings.url`, `icon_slug`, `icon_tone`, `icon_size`, `badge_tone`. |
| Settings and variants | Presentation is controlled by the parent Columns variant: cards, plain, or stats. |
| Children/media | None; intended only under Columns. |
| HTML | Cards: `.wb-card > .wb-card-body`; plain: `.wb-icon-card`; stats: `.wb-stat`. Optional safe link wraps cards/plain output. |
| Example appearance | Icon-and-copy feature card with an optional badge. |
| Avoid | Standalone use or relying on renderer-only subtitle for a stat value. |

Use `plain` for qualities, principles, benefits, process summaries, and other copy that does not represent independent objects. Use `cards` only when every item has a meaningful boundary of its own. The number of items — especially the familiar set of three — is never by itself a reason to choose cards.

### `feature-grid` — Feature Grid

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | `translations.title`, `subtitle`, `content`; child feature fields. |
| Settings and variants | No independent presentation variant. Renderer forces the Columns cards presentation and prefers three columns. |
| Children/media | `feature-item` and compatibility `column_item`. |
| HTML | Delegates to Columns and renders a card grid. It is not listed as root-owning by `Block::ownsPublicRoot`, so top-level output may receive a generic wrapper around the delegated Section root. |
| Example appearance | Legacy three-up feature cards. |
| Recommendation | For new pages prefer Columns/Column Item or Grid/Card; use Feature Grid only when its dedicated editor is valuable and the delegated contract is accepted. |

### `feature-item` — Feature Item

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | `translations.title`, `translations.content`, optional badge label; shared URL, icon slug/tone, badge tone. |
| Settings and variants | Always delegates to Column Item cards presentation. |
| Children/media | None; intended under Feature Grid. |
| HTML | `.wb-card > .wb-card-body > .wb-icon-card` with optional icon and badge. |
| Example appearance | One icon-led feature card. |
| Recommendation | Prefer canonical Card regions or Column Item for new general-purpose compositions. |

### `stat-card` — Stat Card

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | `translations.subtitle` label, `translations.title` value, `translations.content` detail; shared URL. |
| Settings and variants | None. |
| Children/media | None. |
| HTML | Generic wrapper plus `.wb-stat`, `.wb-stat-label`, `.wb-stat-value`, `.wb-stat-meta`, and optional Learn more link. |
| Example appearance | “24h” value with “Dispatch” label and supporting detail. |
| Avoid | Decorative marketing card where arbitrary nested content is needed. |

### `image` — Image

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | Locale-owned image `alt_text` and `caption`; shared optional URL. Content plans and page/shared-slot block creation accept these native names, with `title` (caption) and `subtitle` (alt text) aliases; native names take precedence. Admin saves and existing-block PATCH preserve omitted image translation fields; an explicitly blank or null field clears only that locale's stored value. Clearing a caption removes the editorial figcaption; the existing Media/dynamic-source alt-text fallback still applies. Clearing editorial text does not remove bindings or their explicit fallback configuration. |
| Settings and variants | `image_usage` defaults to `content`; opt-in `decorative` renders empty image alt text without clearing saved locale descriptions. Decorative linked images retain a named destination/viewer action. Opt-in `logo` uses a 1024×320 contain copy and WebP when available, retaining primary/mobile media ownership and the original viewer target. `viewer_enabled` opts an unlinked image into the CMS Gallery Viewer; `viewer_group` joins independently placed Image blocks into one browsable viewer set. Admin create/update preserves these settings for page and Shared Slot sources; translated caption/alt edits retain the shared purpose and viewer configuration. Disabling the viewer clears its group. Saved image-purpose settings remain in editor previews; unsaved `image_usage` is outside preview/recovery field capture. New logo selection failures roll back the save. Focal point and generated variants belong to the Media record. |
| Children/media | Direct image `media_id`; no children. |
| HTML | Root-owning `<figure class="wb-stack wb-gap-2">` with responsive `<img>` output, optional linked or `wb-gallery-trigger` image, and `<figcaption>`. Enabled groups register one existing gallery-viewer modal under the canonical overlay root. |
| Example appearance | Product or editorial image with an editable caption. |
| Avoid | Background treatment or decorative layout HTML. Use Gallery when the collection itself should render as one grid; use viewer groups when independently composed images should share one viewer without changing layout. |

### `gallery` — Gallery

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | Ordered Gallery items with locale-owned `alt_text`, `caption`, `overlay_title`, `overlay_text`; optional shared viewer title. Gallery intro copy is intentionally separate. Item translations resolve in the requested visitor locale with default-locale fallback, independently of missing Gallery heading translations. Staged draft creation and promotion preserve each item's media, position, translations, and saved physical measurements. Page duplication also preserves measurements and copies item translations supported by the target site. Missing measurements stay unset. |
| Gallery item editor | The item name and its Edit action both open the existing metadata dialog, including for newly added items. Gallery settings use illustrated radio cards and a wide/narrow preview of current items in both the block and inline editors. Physical scale adds the gallery-level `gallery_unit` setting (mm, cm, in, default cm), a width and height per ordered Gallery item, and a Vertical alignment control. Changing the display unit converts existing measurements. The Artwork column uses the Media Library title, or the filename when the title is blank. |
| Settings and variants | `variant`: grid, weighted, equal-height, physical-scale, masonry, collage; `columns`: 2–5 (target images per row for equal-height); `gallery_weights`: an ordered list of up to five numeric weights between 0.01 and 1000 (defaults to 1 for unspecified columns, used by weighted); `gap`: none, sm, md, lg; `aspect_ratio`: auto, square, 4:3, 16:9, portrait; `captions_mode`: hidden, below, overlay, on-hover; `overlay_mode`: none, gradient, solid; `lightbox_enabled`: boolean. |
| Physical scale alignment | `gallery_vertical_alignment` accepts `top`, `center`, and `bottom`. It is gallery-wide and shared across locales. The authoring schema exposes the setting on creation and PATCH. Omission during an update preserves the saved choice, and an absent setting renders as `bottom`. The setting only affects multi-item rows in Physical scale. Captions follow their images. |
| Children/media | `gallery_items` or `gallery_media_ids` referencing image Media records; no block children. On item writes, the optional `physical_width_um` and `physical_height_um` values are positive integer micrometers up to 1,000,000,000, shared across locales and stored with each item. Null clears the corresponding measurement and omission preserves an existing value. Editor saves using physical scale require both measurements for each item. Content plans preserve repeated references to the same media as independent placements with their own order, measurements, and copy. |
| HTML | Root-owning `.wb-gallery.wb-gallery--{variant}` with gallery items, responsive media, captions, and optional registry-owned viewer under the canonical overlay root. |
| Example appearance | Equal grid, repeating custom column weights, uncropped equal-height rows, natural-height masonry, or featured-first collage. The weighted and equal-height variants stack below 40rem and show images at their natural aspect ratios. Physical scale groups items in sets of three with one shared scale across rows. It stacks and centers items below 40rem while retaining their relative sizes. Photos fit inside their measured boxes without cropping. The editor pauses physical preview while measurements are incomplete. Public rendering falls back to the standard grid if an item lacks measurements. Lightbox continues to fit each photo independently. |
| Render reuse | Reuses loaded ordered Media relationships and request-scoped locale identities. Image count does not add locale lookups; missing visitor-language copy keeps the existing default-locale/first-translation fallback. Gallery output is not stored across requests. |
| Avoid | Adding heading/description into Gallery; compose Content Header or Rich Text before it. |

### `download` — Download

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | `translations.title` button label and `translations.subtitle` helper copy. |
| Settings and variants | `settings.variant`: primary, secondary, ghost. |
| Children/media | Direct document/other `media_id`; no children. |
| HTML | Root-owning `.wb-stack.wb-gap-2` with `<a class="wb-btn …" download>` and optional helper paragraph. |
| Example appearance | “Download guide” button with file description. |
| Avoid | External-only file cards; use File. |

### `file` — File

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | `translations.title`, `translations.content`; shared URL fallback. |
| Settings and variants | None. |
| Children/media | Direct document/other `media_id`; media wins over safe external URL. |
| HTML | Root-owning muted Card with title, description, download/open button, and file metadata. |
| Example appearance | Downloadable PDF resource card. |
| Avoid | Simple button-only downloads. |

### `video` — Video

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | `translations.title`, `translations.content`; shared safe URL fallback. |
| Settings and variants | Source determines native video, YouTube/Vimeo iframe, or open-video button. For hosted video, set `caption_tracks` to a map from content language code to the same-origin path of an uploaded WebVTT document. The editor changes the file for its selected language. The API replaces the map when it is provided. |
| Children/media | Direct video `media_id`; no children. |
| HTML | Root-owning muted Card containing `<video>`, an allowlisted provider `<iframe>`, or a safe link. Native video emits only the `<track kind="captions" default>` whose configured language code exactly matches the current page language. There is no caption-language fallback. Native browser selection applies the default and user preferences; viewers can turn captions off in the player controls. The CMS does not force the track mode or store a separate viewer preference; preference persistence across reloads or videos depends on the browser. Existing configured blocks gain this default without resaving. Video playback is never automatic. |
| Example appearance | Uploaded demo video with editable title and description. |
| Avoid | Arbitrary iframe HTML. |

### `audio` — Audio

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | `translations.title`, `translations.content`; shared safe HTTP URL fallback. |
| Settings and variants | None. |
| Children/media | Admin, Content Plan and incremental block creation/update accept direct audio `media_id` (or `asset_id`) with Media kind `other` and a valid `audio/*` MIME type; no children. |
| HTML | Root-owning muted Card with copy and native `<audio controls>`. |
| Example appearance | Audio lesson or sample player. |
| API validation | Shared media kind/MIME validation rejects incompatible or missing records before writes. Clearing the assignment remains supported; safe URL fallback is unchanged. |

### `code` — Code

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | `translations.title`, `translations.subtitle` filename/language label, `translations.content` code body. |
| Settings and variants | `settings.language` becomes sanitized `data-language`. |
| Children/media | None. |
| HTML | Generic wrapper plus `<pre><code data-language="…">…</code></pre>`. |
| Example appearance | Copyable-looking command or source snippet. |
| Avoid | Prose, layout, or executable scripts. |

### `cookie-settings` — Cookie Settings

| Contract area | Source-backed behavior |
| --- | --- |
| Kind | System block (`is_system=true`), with no editorial translations, children, media or authored URL. |
| Settings and variants | Shared `variant`: text/default, primary or secondary. Content plans, single-block creation and PATCH accept `variant` directly on the block or `settings.variant`. A page-owned block in a plan keeps the `settings.variant` value when both forms are present. Appearance uses existing typed block fields. |
| Label and destination | The label comes from consent.settings in the render language. The destination is the current page fragment `#cookie-settings`; the localized label comes from the existing consent settings. |
| Placement | Page-owned or Shared Slot content, ordinary layout containers, Hero/CTA action areas and Navbar. Existing parent eligibility rules still apply. |
| HTML | Owns one link or button-styled anchor with data-cms-consent-open, aria-controls and aria-haspopup. Reuses the single layout-owned preference center, including after acceptance or rejection. Disabled site consent hides the public link; the editor explains its absence. Zero optional services still allow the necessary-features explanation. |
| Compatibility entry | GET `/privacy-consent/preferences` and its localized/mounted counterparts redirect to the same site/language home with `#cookie-settings`, without recording a choice or rendering a standalone screen. The native POST remains a technical form endpoint and redirects home after saving. Ordinary public layouts contain a no-JavaScript preferences form, outside the hidden overlay. POST retains the JSON sync site/service revision and withdrawal rules. No caller-selected site or return URL is used; disabled sites and unavailable languages fail closed. Redirect responses are private/no-store. |
| API | Normal content.read/content.apply and Shared Slot capabilities apply; placement does not require consent.write. Content plans, native editing, staging and complete revision snapshots retain the normal block lifecycle. |

### `button_link` — Button Link

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | `translations.title` as the button label; shared `settings.url`. At public render time an internal path follows the render locale (rewritten to the target page's translated path when it resolves); the stored value stays shared and raw. |
| Settings and variants | `settings.target`: `_self` or `_blank`; shared `variant`: primary/default or secondary for legacy buttons; primary, neutral, success, warning, danger or info for the new family. Optional `settings.visual_variant`: solid, outline, soft or ghost. Missing appearance keeps primary/secondary legacy rendering; other tones default to solid. With an explicit appearance, legacy secondary selects neutral tone. Null appearance clears the opt-in. URL accepts a safe full HTTP(S) URL, site path, anchor, `mailto:`, or `tel:` target. |
| Children/media | None. This is a standalone editorial action and is distinct from the non-catalog managed `button` child used by Hero and CTA. |
| HTML | Generic wrapper plus legacy `<a class="wb-btn wb-btn-primary">` or secondary equivalent, or opt-in `wb-btn wb-btn--{appearance} wb-btn--{tone}` without flat variant classes; `_blank` adds `rel="noopener noreferrer"`. Empty or unsafe URL emits no anchor. |
| Example appearance | One managed primary or secondary action, or several actions arranged by a Cluster. |
| Avoid | Hardcoded anchors in HTML or substituting it for Hero/CTA's internal managed-action child when the action must render inside that promo root. |

### `external-content` — External Content

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | `translations.title`, `translations.content`; shared canonical `url` for a supported provider URL or a copied Google Maps iframe. |
| Settings and variants | No additional settings. Recognizes HTTPS YouTube/watch/shorts/embed and youtu.be URLs, Vimeo video URLs, and exact Google Maps embed URLs. Copied iframe input contributes only its validated source; other attributes/markup are never rendered. |
| Children/media | None. No remote thumbnail request is made before permission. |
| HTML | Owns a card root with a local consent placeholder and an inert template containing an iframe with `data-src`; no live iframe `src` before permission. |
| Consent | Uses the site's ready-made YouTube, Vimeo or Google Maps service. A one-time action loads only the selected content item. A lasting permission applies only to that service and site. Disabled consent or disabled providers leave managed embeds blocked. |
| API | API and human writable. Draft placement does not activate a provider in live content; live published video/external-content blocks and referenced active Shared Slots determine provider use. |

### `table` — Table

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | `translations.title`; `translations.content` as newline-separated, pipe-delimited rows. |
| Settings and variants | `settings.variant`: header-row/default or plain. Legacy `settings.rows` remains readable but is not recommended for new API content. |
| Children/media | None. |
| HTML | Generic wrapper containing `.wb-table-wrap > table.wb-table`, optional `<thead>`, and `<tbody>`. |
| Example appearance | Small comparison or specification table. |
| Avoid | Page layout grids or interactive datasets. |

### `quote` — Quote

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | `translations.content` quote, `translations.title` and `translations.subtitle` attribution parts. |
| Settings and variants | `settings.variant`: default or testimonial. |
| Children/media | None. |
| HTML | Generic wrapper with `<blockquote class="wb-stack wb-gap-2">`; testimonial adds a muted Card shell. |
| Example appearance | Editorial quotation or customer testimonial. |
| Avoid | General-purpose callouts. |

## Navigation Blocks

### `link-list` — Link List

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | `translations.title`, `translations.subtitle`, `translations.content`; child link copy. |
| Settings and variants | `settings.row_layout`: `index` (default), `stacked` puts each row description under its title. `settings.list_frame`: `joined` (default), `cards` gives each row its own card. Independent; both are writable through the API. |
| Children/media | Only `link-list-item`. |
| HTML | Generic wrapper with optional intro stack and `.wb-link-list`, plus `wb-link-list--stacked` / `wb-link-list--cards` for the selected styles. |
| Example appearance | Resource index with title, metadata, description, icons, and badges. |

### `link-list-item` — Link List Item

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | Required `translations.title`, optional `subtitle`, `content`, and `eyebrow` badge; shared required URL. |
| Settings and variants | `icon_slug`, `icon_tone`, `icon_size`, `badge_tone`. |
| Children/media | Optional image `media_id` thumbnail; intended under Link List. |
| HTML | `<a class="wb-link-list-item">` with an optional leading thumbnail or icon (adding `wb-link-list-item--media`), title/meta/badge, and optional description. |
| Example appearance | Documentation/resource row marked “New”. |
| Render guard | Emits only with both a safe URL and title. |

### `page-list` — Page List

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | No page copy. Titles, descriptions, and thumbnails come from each listed page's translation: `name`, then `list_excerpt` falling back to `seo_description`, then `og_image_media_id`. |
| Settings and variants | `scope` (`page_type`, `path_prefix`, `subtree_of_current`), `page_type`, `path_prefix`, `sort`, `limit` (1-48), `layout` (`cards`/`links`), `columns`, `show_thumbnail`, `show_description`, `exclude_current`, `clickable_card`. |
| Children/media | Neither. Rows come from a page query; thumbnails resolve from each page translation's Open Graph image. |
| HTML | `wb-grid` of `wb-card` articles (or single-link Card roots when `clickable_card` is enabled), or a `wb-link-list` of `wb-link-list-item` anchors. |
| Example appearance | A three-column index of guide cards, each linking from its title. |
| Render guard | Emits nothing when the query returns no pages, or while the scope is unconfigured. Published status, site, render-locale translation, Shared Slot source pages, and the hosting page are filtered in the query and are not settings. |
| Result caching | Reuses results within a request. After the included cache-generation migration, a shared Laravel cache store also reuses bounded listing data across requests for 300 seconds by default (`WEBBLOCKS_CMS_PAGE_LIST_CACHE_SECONDS`; `0` disables shared reuse). Keys separate installation/database, site, locale, normalized settings, resolved subtree, hosting page and public mount. Empty results are cached too. |
| Cache freshness | CMS/Laravel writes to pages, translations, access rules, page types, sites/locales, default-locale settings and media rotate a SQL generation for that database connection, including bulk/raw writes through Laravel. Transactions bypass shared results and roll back generation changes with content. Old in-flight fills remain under the old generation; cache failures fall back to SQL. Cache hits avoid the listing query, but still require generation/locale resolution and any cache-backend reads. External database writes outside Laravel require an application cache clear or await expiry. |

### `application` — Application Block

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | No editorial copy. Selects a database-registered Embedded Application by stable `application_handle`. |
| Settings and variants | `application_settings` is validated against the selected definition schema. CMS-owned presentation settings are `width`, `loading`, `aspect_ratio`, `min_height`, `show_loading_state`, and `show_failure_state`. |
| Children/media | Neither. Executable assets belong to the registered application definition and cannot be supplied through block content or Media. |
| HTML | Inline applications receive a generated `.wb-application__mount`; iframe applications receive a CMS-owned, sandboxed iframe. CSS and JavaScript declared by ready definitions load once per page. |
| API authoring | Writable through content validate/apply and direct block settings patch. Discover handles with `GET /webadmin/api/applications` and schemas with `/applications/{application}/schema`; these reads require `applications.read`. Definition writes require `applications.write` and deletion requires `applications.delete`. Content editing alone never grants these permissions. |
| Render guard | Missing, invalid, or duplicate definitions do not load assets or execute. They render nothing unless the block's translated generic failure state is enabled. |

The system administrator's site-scoped Application files screen lists installed ZIP
versions and their complete nested file paths/sizes, separately from individually
uploaded editable CSS/JavaScript/index.html files. The default inspected version
is the installed release referenced by the registered iframe entry, even when
the definition's version field has already been edited for a future upload.
Query parameters on the iframe entry do not change its installed release identity.
Retained versions can be selected explicitly. File lists use native pagination
(50 members per page), retaining site/version context. Package members are read-only;
changing them requires a new immutable package version. Existing releases are
inspected without migration, reinstallation or persisted metadata changes.
Only the selected site's registered application's valid release directories are
inspected; staging folders, symlinked releases and symlinked members are excluded.
The individual-file empty state explicitly refers to individually uploaded files
and does not claim that no ZIP package is installed.

**Extensions → Embedded applications** retains system access and the existing
registry URLs. Direct multipart ZIP installation still selects the uploaded
version immediately. The optional local private catalog pilot uses a different
workflow. On a single test site, an unrestricted system token with
`applications.read` can inspect `/webadmin/api/sites/{site}/application-catalog`.
With `applications.write`, POST `install` verifies and retains a private ZIP.
Adoption needs the existing iframe definition ID. POST `activate` selects a
verified version, including an earlier version, without changing block settings,
page state or Shared Slot ownership. Enabling a disabled definition is explicit.
Catalog packages require exact tested CMS membership and all required features.
A nonempty root `index.html` must be UTF-8 without NUL, reference packaged
assets with matching case and preserve the base URL. Root `LICENSE.md` and `TRANSLATIONS.md` are
accepted as plain UTF-8 text without NUL.
Only selected catalog frames can negotiate declared Host v1 features over a
dedicated channel. The iframe keeps `allow-scripts` alone. Locale, bounded
resize, fragment navigation and guest progress are optional per manifest.
No catalog operation supplies page content, site scripts or account access.

### `navigation-auto` — Navigation Auto

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | No page copy; selected CMS Navigation menu. |
| Settings and variants | `menu_key` from known menu locations. Footer/legal keys render stacked links; primary/default renders clustered button-style links. |
| Children/media | Navigation records, not block children. |
| HTML | Generic wrapper plus semantic `<nav>` and `<ul>` tree. |
| Example appearance | Compatibility navigation menu in a slot. |
| Public data reuse | Shares the public menu-data cache and preview label behavior described under Navbar Navigation. |
| Recommendation | Prefer Navbar Navigation for new shared headers. |
| Contract registry gap | This published handle has an admin form and renderer but no entry in `BlockTypeContractRegistry` at the audit baseline. Do not infer a complete live API contract until discovery confirms it. |

### `toc` — TOC

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | Per-language title, prefilled with the standard title for the selected page language on new blocks. An editor can change it, restore the standard title, or hide it for that language. In the Internal Content API use `translations.title` with a string, `null` for the standard title, or `false` to hide it. |
| Title resolution | An override applies only to its own language. For languages without an override, an existing shared title of exactly `On this page` uses the localized standard title. Other shared titles and existing titleless blocks retain their behavior. |
| Settings and variants | `settings.toc_position`: `left` or `right`, default `right`; available in the panel and Internal Content API. |
| Children/media | Reads only Header blocks in its own page-owned slot tree, including nested layouts, in document order. Collection templates expand to the current matching record window, including nested loops, using the native collection renderer. Public output excludes unpublished blocks and their branches; preview includes draft headings. Eligible headings render as H2/H3, have nonblank resolved text and `include_in_toc` enabled. Other component titles, HTML headings and other slots are not scanned. Shared Slot source trees remain outside this page-owned scan. |
| HTML | Generic wrapper with `nav.wb-section-nav`. When shown, its visible title and `aria-label` use the same text in the public or preview language. H3 entries nest under their preceding eligible H2. Leading H3 entries and H3 entries after an excluded H2 remain at the top level. |
| Placement | The first eligible direct-child TOC sits in a sticky left/right rail beside the rest of its slot, independently of page layout. Nested and additional TOCs remain inline. At viewport widths up to 1180px, or when the slot is at most 48rem wide in browsers supporting container queries, the rail is above the content in one column without sticky scrolling. |
| Anchors | Uses the same resolved ID as the rendered Header; editing heading copy or translating it does not regenerate its stored automatic anchor. Disabling `include_in_toc` removes only the entry, preserving its link target. |
| Live behavior | Active-section highlighting uses the bundled WebBlocks UI `WBSectionNav`; no renderer-owned JavaScript. |
| Render guard | No eligible headings means no TOC navigation and no reserved rail. |

### `breadcrumb` — Breadcrumb

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | Shared `home_label`; current page title comes from the page. |
| Settings and variants | `include_current`: boolean. |
| Children/media | Uses page/site/locale context. |
| HTML | Generic wrapper plus `<nav class="wb-breadcrumb"><ol class="wb-breadcrumb-list">…</ol></nav>`. |
| Example appearance | Home / Category / Current page. |

### `header-actions` — Header Actions

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | No copy. |
| Settings and variants | Booleans `show_search`, `show_mode_toggle`, `show_accent_toggle`, `show_language_switcher`. Public preset/accent controls are currently suppressed by the site-level Public Theme model. |
| Children/media | None. |
| HTML | Generic wrapper plus `.wb-navbar-end > .wb-cluster` controls in Search → color mode → Language order, omitting disabled or unavailable actions. Search and mode are direct actions; the language menu retains its code and chevron. |
| Example appearance | Search, light/dark/auto mode and the available-language menu at the right side of a Navbar. Locale destinations and active-language behavior are unchanged. |
| Avoid | Business CTAs. |

### `sticky-navbar` — Navbar

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | No direct copy; optional editor-only `layout_name`. |
| Settings and variants | `sticky_mode`: sticky/default, static, fixed. |
| Children/media | Allowed children: container, cluster, header, plain_text, rich-text, button_link, cookie-settings, navbar-brand, navbar-navigation, header-actions, search-form. At least one child required by API plans. |
| HTML | Root-owning `<nav class="wb-navbar …" data-wb-public-block-type="sticky-navbar">…</nav>`. |
| Example appearance | Shared header: Navbar → Container → Cluster(between) → Brand + navigation/actions. |
| Avoid | A second custom header shell. |

### `navbar-brand` — Navbar Brand

Logo measurements and placement controls are available from CMS 1.164.0.

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | `translations.title`, `translations.subtitle`; shared URL, target, aria label. |
| Settings and variants | `url`; `target`: _self or _blank; `aria_label`; nullable integer `logo_width` (32–1600 px, viewport ≥768 px), `logo_mobile_width` (32–600 px, viewport <768 px); nullable `logo_position`: existing, left, center, right. Block overrides take precedence per property; null inherits site Appearance → Navbar Brand → Logo, then theme/preset defaults. Unset size and existing placement preserve native/authored defaults. |
| Children/media | Optional `media_id` for the light logo and `dark_logo_media_id` for the dark logo. Unsized public raster logos use a 1024×128 contain derivative; configured widths select the existing 1024×320 logo derivative. Both preserve ratio and alpha without enlargement during processing. A generated WebP source is optional; original-format fallback and SVG URLs are retained. Display height follows the source ratio; the displayed width can shrink to fit the available navbar space. Larger rendered logos need a sufficiently large source or an existing SVG. |
| HTML and placement | Generic wrapper plus `<a class="wb-navbar-brand" data-wb-cms-logo="ID">` with optional image and identity copy. `data-wb-style="navbar-brand.logo"` targets the image. Explicit sizing uses the derived Appearance stylesheet, never inline CSS. Left/centre/right compose exactly one direct Navbar Brand and its siblings within a native navbar, container or cluster; multiple direct brands keep the authored composition. Left/right are physical positions in both text directions. Centre uses equal side regions, with direct Navbar Navigation on the leading side and other sibling blocks on the trailing side. Size alone does not move the logo. Native navbar height can grow with the image; custom site CSS still loads last and can constrain or override sizing/placement. |
| Editing, preview and persistence | The block editor exposes shared widths and placement in every locale. Translation-only edits preserve them. Unsaved editor preview/recovery captures these fields. Typed relational navigation settings and independent revision snapshots store block values. Shared Slot bindings and media ownership remain unchanged. Appearance Logo exposes per-device widths in all/light/dark modes and static placement in all modes/normal state only. Explicit block values override Appearance independently; reset removes only the selected site override. Both candidate and saved previews use the actual renderer; candidates do not save settings or public CSS files. |
| Example appearance | Logo, site name, and concise tagline. |

### `navbar-navigation` — Navbar Navigation

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | Shared title as ARIA label; selected Navigation menu. |
| Settings and variants | `menu_key`; `active_indicator`: underline, pill, dot, background, none; `active_matching`: path, section, current-page, exact, off. |
| Children/media | CMS NavigationItem tree, up to three levels: top-level items, items in a group, and links in a subgroup. Use the menu editor's Parent group field or `PATCH /navigation-menus/{menu}/items/{item}` with `parent_id` to place a subgroup and its links. Content plans support two levels. |
| HTML | Desktop `.wb-navbar-links` uses WebBlocks UI dropdowns for top-level groups. Inside a dropdown, a subgroup uses a `button.wb-dropdown-item[data-wb-toggle="submenu"]` immediately followed by its `.wb-dropdown-menu`. The mobile `.wb-navbar-drawer` remains a sibling of the navbar, carries its rendered slot slug in `data-wb-slot-surface`, and uses nested native lists with named static groups. Root links and group labels align; every child level has a 16 px logical indent and a subtle guide. Links wrap and have a minimum 44 px height. |
| Visibility and active state | Groups appear only when they contain a renderable link at some level. Hidden items and links that cannot be resolved for the rendered page are excluded at every level. On desktop, the active-link match propagates to its ancestor group triggers. Active links are marked in both views. |
| Example appearance | A desktop Products dropdown contains a Software submenu. The same links are grouped vertically in the mobile drawer. |
| Preview labels | The selected page preview language applies to menu item and group labels, including Shared Slot navbars, desktop dropdowns and mobile drawers. Missing or blank label translations use the existing item label fallback. |
| Public data caching | Navbar Navigation, menu-backed Sidebar Navigation and Navigation Auto reuse a site/menu-scoped data snapshot. With the included SQL generation migration and a persistent Laravel cache store, shared reuse defaults to 300 seconds (`WEBBLOCKS_CMS_NAVIGATION_CACHE_SECONDS`; `0` disables shared caching). Snapshots contain public attributes rather than rendered HTML and are capped at 1 MiB; larger trees render without shared storage. Each renderer receives independent model/child collections. |
| Cache freshness and scope | CMS/Laravel menu, translation, page, publication, access-rule, site and locale/default-locale writes invalidate public menu data for that connection, including raw/bulk writes. Hidden items, unpublished/protected/internal source pages and foreign-site page references are excluded; a resolved site is required. Administrative menu reads stay separate. Transactions bypass shared snapshots, rollback restores the SQL generation, and cache outages fall back to SQL. Language fallback, consent links, mounts and active-page state resolve at render time. Direct external SQL writes require an application cache clear or expiry. |

### `sidebar-brand` — Sidebar Brand

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | `translations.title`, `translations.subtitle`; shared URL, target, aria label. |
| Settings and variants | Same safe link contract as Navbar Brand. |
| Children/media | Optional `media_id` for the light logo and `dark_logo_media_id` for the dark logo. Public raster logos use a contain derivative bounded by 1024×128 pixels, preserving ratio and alpha without enlargement. A successfully generated WebP source is optional; original-format fallback, SVG URLs and intrinsic proportions are retained. |
| HTML | Generic wrapper plus `<a class="wb-sidebar-brand">` with logo and identity copy. |
| Example appearance | Documentation logo/title at the top of a sidebar. |

### `sidebar-navigation` — Sidebar Navigation

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | `translations.title` as ARIA label; optional editor-only `layout_name`. |
| Settings and variants | Optional `menu_key`; `show_icons`: boolean; `active_matching`: path, current-page, exact. |
| Children/media | Either CMS Navigation records or manual `sidebar-nav-item` / `sidebar-nav-group`; at least one child is required in manual API plans. |
| HTML | Generic wrapper plus `<nav class="wb-sidebar-nav">` and WebBlocks UI sidebar structures. |
| Example appearance | Documentation sidebar with active section indication. |
| Public data reuse | Menu-backed sidebars share the public menu-data cache and preview label behavior described under Navbar Navigation. Manual sidebar blocks retain their existing rendering and ownership. |

### `sidebar-nav-item` — Sidebar Nav Item

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | Required `translations.title`; shared URL and target. |
| Settings and variants | `icon` from catalog; `active_mode`: exact, path, current-page, manual; `manual_active`: boolean. |
| Children/media | None; intended under Sidebar Navigation or Sidebar Nav Group. |
| HTML | `<a class="wb-sidebar-link">` or nested `.wb-nav-group-item`, with optional icon and active state. |
| Example appearance | Manual documentation link. |

### `sidebar-nav-group` — Sidebar Nav Group

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | Required `translations.title`; optional editor-only `layout_name`. |
| Settings and variants | `icon`; `initially_open`: boolean. |
| Children/media | Only `sidebar-nav-item`. |
| HTML | `.wb-nav-group` with button toggle, arrow, icon, and `.wb-nav-group-items`. |
| Example appearance | Collapsible “Guides” group in a docs sidebar. |

### `search-form` — Search Form

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | `translations.title` label, `translations.content` placeholder, `translations.subtitle` submit label. |
| Settings and variants | The block variant is primary or secondary. `settings.show_button` controls the submit button. Optional `settings.path_prefix` limits this form to descendants of a canonical site path such as `/guides`. Leave it blank for site-wide search. |
| Children/media | None; requires a resolvable site search route. |
| HTML | Generic wrapper plus `<form role="search" class="wb-cluster …">`, native input, and optional WebBlocks button. |
| Query contract | HTML and JSON search accept an optional text `q`, defaulting to at most 200 characters and 20 normalized words. An active Super admin can change both bounds under System → Settings → Security (1–2,000 characters; 1–100 words). Invalid type, length or word count returns localized validation JSON with `422`, including for HTML requests, using the effective bounds without redirecting to the invalid GET URL. Missing or empty queries retain the empty-search state. |
| Request budgets | Search endpoints share IP-based minute/hour limits across HTML, JSON and locales (defaults 30/minute and 300/hour). Public CMS pages and legacy page redirects share separate defaults of 120/minute and 1800/hour, including CMS pages served before a redirect plugin catch-all. Host-owned routes, static/plugin assets, robots and sitemaps do not consume these budgets. Saved Super admin Security settings take precedence over `cms.public_rate_limits`; removing overrides restores installation configuration. Invalid saved values and nonpositive configuration fall back without disabling protection. Exceeding a budget returns `429` with `Retry-After`. |
| Interaction | Submitting `search-form` opens the existing search modal with the entered query. Header Actions uses the same modal. In page previews, the modal searches in the selected preview language. Direct `/search?q=...` entries redirect to the localized site home with the normalized query, `cms_search=1` and `#site-search`. There is no standalone HTML search screen. `/search.json` and localized/mounted variants remain the data endpoints. Without JavaScript the ordinary page contains an inline results/form fragment for `cms_search=1`, subject to the same query validation and search budgets. A host-owned home must include the CMS public overlays/fallbacks to provide this experience. |
| Search scope | The same HTML and JSON entry points accept optional `path_prefix`; it uses a canonical page path without the locale or mount prefix. Descendant filtering applies to indexed and automatic pages before ranking and pagination. The existing modal and no-JavaScript form retain the scope. Header Actions opens the site-wide modal. |
| Search indexability | Compatibility search redirects, JSON results and their localized/mounted variants send `X-Robots-Tag: noindex`. CMS HTML responses with `cms_search=1` send the same header and a robots `noindex` meta tag, including empty and paginated searches. Ordinary content requests, including plain `q` parameters without the search flag, keep their existing indexability. No robots.txt disallow or request-budget change is introduced. |
| Example appearance | Site search field in a header or page. |

### `sidebar-footer` — Sidebar Footer

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | `translations.title`, `translations.content`, `translations.subtitle` footer note. |
| Settings and variants | `settings.variant`: info, success, warning, danger. Optional `settings.visual_variant`: soft (null clears). Optional `settings.icon`: info, check, triangle-alert or octagon-alert (null clears). Appearance and icon are independent shared settings in existing typed SQL fields; translation-only edits preserve them. |
| Children/media | None. |
| HTML | Generic wrapper plus `.wb-sidebar-footer`, toned `.wb-callout`, and optional muted note. |
| Example appearance | Small documentation notice or version note. |

## Pattern, Form, And Engagement Blocks

### `alert` — Alert

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | `translations.title`, required `translations.content`. |
| Settings and variants | `settings.variant`: info, success, warning, danger. Optional `settings.visual_variant`: soft (null clears). Optional `settings.icon`: info, check, triangle-alert or octagon-alert (null clears). Appearance and icon are independent shared settings in existing typed SQL fields; translation-only edits preserve them. |
| Children/media | None. |
| HTML | Legacy `<div class="wb-alert wb-alert-{tone}">` and optional translated title remain unchanged without opt-ins. Soft appearance adds `wb-alert--soft`. Soft or an icon adds `wb-alert--structured`, optional direct decorative icon and one `wb-alert-content` wrapper, without an empty icon column. Static editorial alerts do not announce themselves as dynamic errors. |
| Example appearance | Inline warning, success note, or informational message. |
| Avoid | Marketing promos. |

### `contact_form` — Contact Form

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | Locale-owned `title`, `content`, `submit_label`, `success_message`, `consent_label`, and the four visitor field labels below. Consent wording is writable through content plans, page/shared-slot block creation, and flat or family-nested block translation PATCH. Omitted PATCH wording is preserved; an explicitly blank `consent_label` clears only that locale when consent is optional. Required consent refuses missing, null, empty or whitespace-only wording on editor saves, API creation and translation PATCH before persistence. Creating a new locale row requires its own notice; omitting the field preserves an existing notice. Staged creation and promotion preserve wording in all locales. |
| Settings and variants | `recipient_email`; `send_email_notification`; `store_submissions` remains product-owned true in the native contract; `consent_required` (boolean, default false); optional shared `privacy_notice_url` (internal path starting with `/` or valid HTTP(S) URL, max 2048 characters). |
| Consent editor | Since CMS 1.133.0, when required consent has no wording in the selected content language, the native editor fills the locale’s standard notice on open or on enabling the checkbox. It preserves existing custom wording. Reset fills only this editor’s notice with the current content language’s default, and the next save persists the resulting wording. The language of the panel chrome does not choose the notice. Existing publication checks and the wording stored on earlier messages are unaffected. |
| Visitor fields | Block Fields provides shared visibility and localized labels. `settings.show_name` and `settings.show_subject` are optional shared booleans, both default true; edit their panel controls in the default content language. When visible, Name is required and Subject is optional. Hidden values are excluded before validation and are never stored or notified; a nameless message can still receive a reply by email. Email and Message are always visible and required. The locale-owned `name_label`, `email_label`, `subject_label`, and `message_label` accept plain text up to 255 characters. Omission preserves an existing override on update; blank or null uses the standard label for the visitor’s language. These labels are supported by block creation and translation PATCH; the two visibility settings support settings PATCH. Settings and labels are retained in previews, staged copies and revision restores. |
| Privacy notice link | Set `settings.privacy_notice_url` independently of consent. A separate link uses the visitor locale's built-in label; internal page paths resolve through that same site's page translations, preserving query/fragment and the existing stored-URL fallback when unresolved or untranslated. External HTTP(S) URLs stay unchanged. Empty/null hides the link. Editor and API creation/PATCH validate the URL; omission on update preserves it, blank/null clears it. Nondefault-locale editor saves preserve this shared value. Unsupported schemes, protocol-relative URLs, credentials, controls and backslashes are refused; invalid historical URLs render no link. The URL uses a declared typed SQL field in live settings and complete revision snapshots and survives staging/promotion. It neither enables consent nor records acceptance or the linked page's content/version on a message. |
| Publication validation | Publishing a page, a block, page-owned blocks or a staged update checks required notices in every enabled site locale; a site with no locale assignments still checks the default locale. An absent locale row uses the existing default-row fallback; an existing blank row is invalid. Page publication checks visible published blocks and active Shared Slots; optional page-owned-block publishing also checks draft/in-review candidates. Disabled slots and unpublished ancestors do not affect page-only publication. Publishing a parent cannot expose an invalid descendant. Promotion checks selected replacement slots and the untouched live scope; failures leave source/stage/status/revisions unchanged. Active Shared Slot restoration/activation and live slot source changes use the same guard. Complete old revisions can be inspected as draft candidates, but invalid live restoration is refused transactionally. Existing broken forms can be repaired one locale at a time; enabling required consent on a published block checks every enabled locale. |
| Consent | Set `consent_required` and give the locale a `consent_label` to render a required consent checkbox. The wording is translated because it *is* the notice. An accepted submission stores `consent_accepted_at` plus a copy of the wording, so editing the block later cannot change what a past visitor is recorded as having agreed to. Required consent with missing, empty or whitespace-only wording for the resolved locale shows a localized unavailable warning and disables the submit button; the server rejects all submissions, even a forged acceptance value, before storage or notification. Message Technical details show the saved consent time and original wording, marking absent values as not recorded without inferring historical consent. `consent_required` is closed to PATCH: removing a legal notice from a live form is an operator decision. |
| Site notification policy | Contact forms and participating plugins share `Site.notification_settings`, read through `GET /webadmin/api/sites/{site}/notifications` (`content.read`) and changed through PATCH (`site-settings.write`, site-scoped). Fields: `notification_mode` (`full`, `alert_only`), `notification_frequency` (`immediate`, `batched`, `daily`), `batch_minutes` (1–60), `daily_summary` (boolean), `summary_hour` (0–23 in the site timezone). Omitted PATCH fields are preserved; invalid, null and unknown values are rejected. These are site settings, never block PATCH fields. |
| Notification privacy | `alert_only` has trusted site copy, counts and normal authenticated CMS inbox links only. No visitor name/address, subject/body, IP, browser information, source URL/referrer, visitor Reply-To, custom headers or attachments. Separate minimal mailables never receive visitor models. `full` retains detailed notifications, including detailed batches. Daily summaries always contain counts and protected links, including when the selected content mode is full. Plugins cannot override the site's privacy mode. |
| Notification timing | New sites default to `alert_only`, `batched`, ten minutes, a daily summary enabled at 09:00. Upgrade migrations preserve existing full/immediate behavior with summaries disabled. Batched contact mail sends the first alert immediately, then combines subsequent messages per site/channel/recipient. Live Chat batches per conversation so each conversation gets its first offline alert immediately. `daily` sends one combined summary per site/recipient/day; with `daily_summary` enabled, existing pending work is reminded daily. Read contact messages remain awaiting reply until replied/archived; spam/quarantined/archived and opted-out messages are excluded. |
| Delivery and plugin extension | `webblocks:notifications:dispatch` is registered every minute with the Laravel scheduler; hosts must run it and use a shared cache supporting atomic locks when running multiple workers. Enrollment stores site/channel/source identifiers and status only, with unique source keys; policy is re-read before delivery. Failures are generic and never automatically retried. Interrupted attempts become failed after 15 minutes. Terminal events and idle dispatch state are pruned after 30 days. GET exposes site-scoped message outcomes and latest daily-summary outcomes; the Site settings panel and existing inboxes show delivery state. Enabled plugins register a `SiteNotificationChannel` adapter through `SiteNotificationChannels` with its plugin handle, owning site-scoped sources, recipients, eligibility, detail mail and pending counts; disabled plugins are not dispatched. |
| Panel notifications | From CMS 1.124.0, the admin header bell opens a native WebBlocks UI dropdown with separate links for unread contact messages and comments awaiting moderation. The badge sums the visible category counts, caps the visual total at `99+`, and exposes the exact localized total in the accessible label. Empty categories are omitted and a zero total hides the bell. The contact category counts `new` messages on sites where the user can read messages and links to GET `/webadmin/contact-messages?status=new`. The comments category counts `pending` entries only on sites where the user can read and moderate engagement and links to GET `/webadmin/engagement/comments?status=pending&moderatable=1`, which uses the same moderation scope. From CMS 1.144.24, the Dashboard Contact messages summary shows unread and awaiting-reply (`new` + `read`) totals when either count is positive. An available inbox with both counts at zero hides the card. Its inbox links retain the validated site selector in safe return URLs where supplied. Replied, archived, spam and quarantined messages are excluded, and missing inbox schema shows a migration warning. Scheduler and schema warnings do not contribute to the badge. Counts refresh on panel page loads from shared workflow state, without polling or a personal notification history. The menu and its list links do not send mail, mark messages read, moderate comments, consume events or establish scheduler health. Message detail and comment moderation continue to update their existing statuses. No visitor details enter the menu. Live Chat retains its separate permission- and site-scoped plugin panel indicator. |
| Plugin panel notification sources | A plugin service provider registers a `WebBlocks\Cms\Support\Admin\PanelNotificationSource` implementation via `app(PanelNotificationSources::class)->register($pluginHandle, Source::class)` in the same namespace. The CMS calls `notificationFor(Authenticatable $user, array $siteIds)` for an active plugin and a panel user with accessible sites. The IDs describe the user's panel scope across sites. The source applies the plugin's own permissions and site rules before counting, and returns one read-only aggregate or `null`. The `PanelNotification` value carries a count, a pluralizable translation key, the plugin's named admin GET route and any route parameters. The destination must enforce access and show the same scope counted by the source. Positive contributions use the panel locale and appear after the core categories. Inactive plugins, empty or failing sources and invalid destinations contribute nothing. This extension is independent of mail delivery and performs no persistence in the CMS. |
| Scheduler health and prerequisites | CMS 1.95.1 records an actual every-minute scheduled callback separately from notification-command starts/completions/failures in the CMS database. Site-policy-derived `required` is true for batched/daily delivery or daily summaries. The System Health scheduling section shows the full health notice, pending-delivery impact, last scheduled heartbeat and completed notification run in UTC, server-owned setup instructions, and a guide link resolved from the configured documentation root. Its aggregate scheduling Review link targets this section and preserves the selected site filter. The Dashboard retains the detailed notice with accessible-site links for site-operation managers without System Health access, including legacy immediate-only sites. Operators with System Health access instead see a compact Dashboard summary of critical, warning, and unknown checks using the same report and cache; zero issue counts show that no issues were found in the available checks. Warning severity depends on whether any accessible site requires scheduled notification delivery; inaccessible sites do not influence it. Immediate-only policies without daily summaries retain an informational status card explaining that scheduling is optional for those notifications; Site settings and the scoped notification GET API show `scheduler_health` with overall/scheduler/worker status and UTC timestamps. Missing evidence stays `unverified`; evidence older than 300 seconds is `delayed`; processing failures and unavailable schema are explicit; a current unfinished run can be `running`. Manual dispatch and health reads never create a scheduler heartbeat. The read-only `webblocks:scheduler:status --json` command exits successfully only for verified healthy status. Scheduler execution does not guarantee SMTP/inbox delivery or health of every node. Installer and guest setup notice explain working mail, canonical APP_URL, a server-owned every-minute scheduler, and shared atomic-lock cache for multiple workers; updates and web requests never install cron; CMS 1.105.25 adds the explicitly confirmed CLI setup described below. Enabled notification plugins may consume the same `SchedulerHealth` service in settings and health checks. |
| Contact Messages inbox | The status summary counts saved messages matching the active filters across all result pages. A separate collapsible Local protection section reports the last 30 days of contact form checks for the selected readable site or all readable sites. Those historical counts include checks for subsequently deleted messages and are independent of the message search, status and notification filters. Bulk Mark selected as read and Mark selected as unread move eligible selected messages between `new` and `read`. The server rechecks read and status-update access for each affected site, preserves other editorial statuses and email delivery state, and returns to the filtered inbox with the actual number updated. |
| Local submission link signals | From CMS 1.161.4, local protection counts complete HTTP/HTTPS, www and bare-domain occurrences once, including paths and queries. Email addresses are excluded from the web-link count. Two occurrences add 25 points; three or more add 40. Repeated occurrences of the same URL count separately. Comment link/contact-detail rules, HTML/BBCode markup points, repetition windows, learned reputation and notification suppression remain independent. Stored messages and skipped notifications are not reprocessed by the upgrade. |
| Optional central Antispam | Local protection is the installation default; `system.antispam.central_enabled` and `system.antispam.feedback_enabled` are explicit scalar SQL preferences, both defaulting off. A Super admin manages the method, separate feedback sharing and a paginated site-connection list under System → Settings → Spam protection. Local mode needs no remote credentials and turns off feedback sharing. Only configured sites use the native WebBlocks Antispam v1 connection through an installation-owned HTTPS `contact-antispam.url` and site-scoped encrypted keys/origins; unconfigured sites remain local. Site editors cannot change these settings. New contact subjects/bodies and bounded elapsed time are assessed server-side; names, email/IP addresses, user agents and source URLs are not transmitted. The stored service score/decision, assessment ID and engine/model versions remain distinct from the CMS score, which retains the higher local/remote risk. Service `review`/`spam` can never become allow through custom local thresholds. Invalid, unavailable, quota-limited or test-key results leave a durable pending assessment and withhold email; local spam stays spam. The message and its pinned site/content/reference identity commit atomically in SQL; ordered spam/ham feedback revisions are durable. Only explicit authorized moderation with sharing enabled contributes labels; viewing a message and bulk read/unread do not train. With sharing off, moderation still learns locally, creates no central feedback and pauses already queued feedback even on retry. Turning sharing on sends no history automatically and does not backfill off-period decisions; prior pending feedback can be explicitly retried. Disabling central checks stops new external requests and retries without deleting messages or changing saved statuses. Duplicate labels/retries are idempotent and a correction is delivered after earlier pending revisions. Human status changes survive retry. Older messages expose an explicit assessment and spam/normal actions without sending anything on read; their filed status is preserved. Per-message Retry pending operations needs no cron/queue and never resends historical mail. Site, service-origin and content changes block mismatched retries. Connection keys and full message bodies are never placed in the new outbox; deleting the local message cascades its pending records. Site clones/exports do not carry the Antispam connection. |
| Children/media | None. |
| HTML | Generic wrapper around native `section.wb-card`, CSRF-protected form, renderer-generated anti-spam field, WebBlocks inputs, textarea, optional consent checkbox, validation errors, and submit button. After submission, the browser returns to a success alert directly beneath the submit row of the submitted form. The localized confirmation is escaped as text, scoped to that block and shown inline on the return page without automatically disappearing. |
| Example appearance | Fully managed contact form stored in Contact Messages with optional notification. |
| Avoid | Raw form HTML, custom honeypot fields, or `mailto:` replacement. |

### `rating` — Rating

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | Optional locale-aware heading and supporting text (`title`, `subtitle`) use text translations. Legacy `settings.title` remains a render fallback; normal labels are product-translated. |
| Settings and variants | `scale`: fixed 5; `allow_change`: boolean; `show_summary`: boolean; `data_scope` (CMS 1.97.0): `block` (default, preserves separate feedback areas) or `page` (same stored site/page, survives block replacement). Both editor and block PATCH support scope. |
| Children/media | Uses `content_ratings`; no children. |
| HTML | Root-owning `<section class="wb-card">` with optional H3, partially filled `.wb-rating-stars`, summary, and no-JS `.wb-rating-input` submit buttons. Bundled WebBlocks UI v2.47.0 draws the read-only average with five fixed SVG masks, preserving the empty span, `--wb-rating-value` percentage, size/color properties and localized accessible numeric label. Continuous partial fill follows inline start in LTR/RTL without icon CSS or JavaScript; native input buttons draw the same SVG while retaining original `★` fallback text, name/value, hidden fields, localized accessible labels and server-rendered `aria-pressed`. Enabled hover previews the pointed value, leaving restores selection and disabled controls do not preview. Native keyboard focus/activation and shared busy spinner/label or adjacent feedback remain supported; cleanup restores the SVG. |
| Example appearance | Five-star page rating with average and response count. |
| Note | Only active 5-point votes enter the public summary. Page scope keeps the visitor-session hash stable across block replacement, serializes writes under a page lock, and recognizes surviving block-scoped hashes for the current session. Orphaned legacy hashes cannot be matched or deduplicated automatically; existing rows remain unchanged until a recognized vote is updated. The form marks the current session vote with `aria-pressed` and disables repeat input when `allow_change` is false; the server also enforces it. GET does not create a visitor ID. |

### `comments` — Comments

| Contract area | Source-backed behavior |
| --- | --- |
| Editable content | No block-authored visitor copy; product translations supply labels and messages. |
| Settings and variants | `form_enabled`, `show_approved`, `show_author_name`; `sort_order`: newest or oldest; `data_scope` (CMS 1.97.0): `block` (default) or `page`. Page scope includes approved records with the same persisted site/page, including records whose original block was deleted; neighboring pages and sites remain excluded. |
| Children/media | Uses moderated `comment_entries`; no children. |
| HTML | Root-owning `<section class="wb-card wb-public-comments">` with separately labeled Comments/list and Leave a comment/form regions (CMS 1.97.1), localized product headings and an approved-count badge. Author/date share a wrapping metadata row; escaped multiline text uses compact spacing. The form has a theme-aware muted surface, a three-row textarea, and a compact name field that expands on phones. Retains 25-per-page pagination (`comments_page_{block_id}` with fragment and query preservation), native CSRF protection, anti-spam fields, targeted validation state, and submit action. List and form visibility remain independent. |
| Example appearance | Moderated comments below an article or product guide. |
| Avoid | Custom comment storage or raw form markup. |

### Engagement administration

Approving an already approved comment in the panel or Internal Content API succeeds without changing the recorded approver or approval time. A transition into approval records the actor and time for that transition.

Engagement uses authorized site-scoped aggregates and a sortable, paginated page summary. The all-time pending-review queue and its oldest submission are distinct from new submission counts for the last 7 and 30 days. Ratings mean and distribution include only active 5-point votes; saved-record totals can include inactive or other-scale rows and do not represent unique people. Comments and Ratings share labeled site/page/date/search filters; Comments adds localized status filters and counts, while Ratings adds a value filter and separate submitted/updated dates. Ratings remain read-only with a public-page view icon. Full escaped comment content and spam reasons are available through a policy-guarded detail page. Standard WebBlocks UI action icons expose applicable moderation transitions; selecting comments supports up to 100 per atomic status mutation with policy checks for every record before any update. Mutations retain listing filters and pagination, with the shared out-of-range redirect handling a reduced result set. Reading panels does not moderate submissions or send mail, and needs no scheduler. Staged previews use their own persisted page identity; previously collected page-scoped results reappear after promotion onto the original page. Moderation permissions do not imply publication of a page.

## Human-Only Advanced Block

### `html` — HTML (Trusted)

| Contract area | Source-backed behavior and target policy |
| --- | --- |
| Purpose | Reviewed human escape hatch for trusted markup that has no structured product contract yet. |
| Admin-editable content | Trusted HTML content. The current translation registry treats it as text-family content. |
| Settings and variants | None. Recognized overlay/body-end fragments may be extracted to package registries. |
| Children/media | No children. |
| HTML | Generic wrapper plus a plain inner `<div>` containing trusted markup; extracted fragments may render outside the visible root. |
| API authoring | Prohibited. No create, update, replacement, topology mutation, destructive mutation, staged mutation, or publish mutation. |
| AI behavior | Report a capability gap and propose a structured block/variant/renderer. Never generate a writable HTML payload. |

## Legacy And Renderer-Only Handles

Do not treat a Blade partial as proof that a handle is available for new API content. The current source contains compatibility renderers and draft rows that are not published core authoring contracts.

Draft catalog rows include:

```text
text
card-grid
tabs
menu
faq-list
showcase-list
contact-info
```

Renderer-only, alias, partial, or compatibility handles include examples such as:

```text
faq
button
callout
list
map
metric-card
stats
testimonial
gallery-viewer
sidebar-nav-item-link
sidebar-navigation-menu-item
fallback
missing-renderer
```

Rules:

- Never author these merely because a renderer file exists.
- Use them only if the live authenticated block catalog reports the exact handle as published and usable for the current install.
- Prefer canonical structured blocks documented above.
- Internal partials such as gallery viewer and sidebar link renderers are never content-plan block types.

## Visual Composition Recipes

These are managed block trees, not fixed templates. Confirm all handles at runtime.

Start from the least framed recipe that satisfies the content. Do not repeat the same recipe in adjacent page bands, and do not select the feature-card recipe merely because the source contains three short items.

### Editorial introduction with foreground media

```text
section(spacing:lg)
└── container(width:xl)
    └── hero(layout:split, foreground media)
        ├── button_link(primary)
        └── button_link(secondary)
```

Use a large, meaningful image and restrained surface styling. Choose `layout:full-bleed` when the image should become a viewport-wide, unframed opening band; retain `split` when the image is semantic foreground content.

### Unframed principles or benefits

```text
section(spacing:lg)
└── container(width:xl)
    └── columns(variant:plain)
        ├── column_item
        ├── column_item
        └── column_item
```

This is the normal starting point for qualities such as experience, communication, care, speed, or reliability. Promote it to Cards only when the items are independently actionable or bounded.

### Marketing page intro with separate actions

```text
section(background optional)
└── container(width:lg)
    ├── hero(variant:accent, layout:centered)
    └── cluster(alignment:center, gap:sm)
        ├── button_link(primary)
        └── button_link(secondary)
```

Use this only when the action row should sit outside the Hero promo root. Hero itself accepts Button Link children in every layout, including split; keep actions inside Hero when that is the intended composition.

### Bounded entity card grid

```text
section(spacing:lg)
└── container(width:lg)
    ├── header(h2)
    └── grid(columns:3, gap:4)
        ├── card
        │   └── card_body
        │       ├── header(h3)
        │       ├── plain_text
        │       └── button_link
        ├── card
        └── card
```

Every title, paragraph, and action remains independently editable. Reserve this recipe for bounded entities such as products, plugins, plans, downloads, or services with their own actions. Use site CSS for a consistent site-specific Card skin through stable hooks; do not inject card HTML.

### Alternating image and copy rows

```text
section
└── container
    ├── grid(columns:2, alternate_media_text_sections:true, alternate_start:media_left)
    │   ├── image
    │   └── card or content stack
    └── grid(columns:2, alternate_media_text_sections:true)
        ├── image
        └── card or content stack
```

Use Image for foreground media. Use a background-capable block only when the image is semantically a background.

### Shared responsive navbar

```text
sticky-navbar(sticky)
└── container(width:lg)
    └── cluster(alignment:between, width:full)
        ├── navbar-brand
        └── cluster
            ├── navbar-navigation
            └── header-actions
```

Navigation labels and URLs belong to CMS Navigation records, not to HTML.

### Managed image slider

```text
slider(height:viewport, autoplay:false, show_arrows:true, show_dots:true)
├── slide(background media)
│   └── container
│       ├── header
│       ├── plain_text
│       └── button_link
└── slide(background media)
    └── container
        └── card
            └── card_body
                └── rich-text
```

## Design-To-CMS Workflow

Before applying a visual design, produce a mapping table:

| Design region | Content owner | Block tree | Variant/settings | Stable CSS hooks | Capability status |
| --- | --- | --- | --- | --- | --- |
| Example hero | Page translations and Media Library | Section → Container → Hero | accent, centered, background media | `[data-wb-public-block-type="hero"]`, `.wb-promo` | Supported only if background-media promo matches the design |

For each region:

1. Identify every editable piece of copy, media, action, badge, navigation data, and dynamic record.
2. Map each piece to an admin-editable native field.
3. Confirm parent/child rules and renderer HTML.
4. Confirm the visual composition is possible with the documented DOM.
5. Use site CSS only for presentation that the stable DOM can support.
6. If any semantic field, wrapper, slot, or variant is missing, mark the region unsupported.
7. Propose the smallest reusable CMS or plugin capability: a renderer variant, a new structured block, a pattern composed of existing blocks, or a domain block such as a Commerce product collection.
8. Do not apply a knowingly low-fidelity substitute unless the user explicitly approves that compromise.

Capability-gap report format:

```text
Region: Storefront hero
Required editable content: title, body, two actions, foreground product image, offer badge, trust items
Current closest block: hero
Supported: title, eyebrow, body, background image, promo tone
Missing: foreground media slot, split DOM, trust-item collection, discoverable managed action child
Why CSS is insufficient: required semantic wrappers and editable fields do not exist
Recommended product change: add a reusable split/storefront Hero variant and structured trust-item children
HTML fallback: prohibited
```

## CSS Guidance

Use styling layers in this order:

1. WebBlocks UI primitives already emitted by the renderer.
2. Public Theme tokens and mode-aware public color roles.
3. Native block settings and variants.
4. Narrow site-specific CSS using stable hooks.
5. A reusable renderer or block contract change when the required DOM is missing.

Stable selectors include:

```css
body[data-wb-public-theme] {}
[data-wb-public-block-type="hero"] {}
[data-wb-public-block-type="card"] {}
.wb-promo {}
.wb-card {}
.wb-content-header {}
```

Do not use site CSS to:

- insert essential text with pseudo-elements;
- depend on generated block IDs;
- infer semantics from sibling order;
- hide CMS-authored content merely to replace it with CSS content;
- rebuild a missing layout with fragile absolute positioning;
- hardcode light-only colors that break Light/Dark/Auto mode.

## Provider independent diagnostic reports

System operators with `access-system` may open installation diagnostics from
System Health or from a specific run in System Updates history. The report page
belongs to System Health. Select categories and check the consent box to enable
report preparation. The provider-independent report schema is
`webblocks-diagnostics/1`; UTF-8 serialized reports are limited to 64 KiB.
Prepared previews are encrypted, installation- and user-bound, and expire after
30 minutes. Download validates the existing artifact and never recollects data.

Reports expose controlled runtime version/limit fields, a selected or latest update
run's status and timings, installed plugin manifest versions/state, saved health
counts with their measurement time, and optional bounded error timestamps/severity/
fingerprints. Unavailable or stale evidence remains explicit. Collection does not
refresh health, boot plugin reporters, probe a provider, execute updates or repair
the installation. Raw update summaries/output, log messages/context, content,
credentials, environment files, cookies and host filesystem paths are excluded.
No public diagnostic route or Internal Content API capability is added.

Support provider discovery, credentials, tickets, consented transport and external
support links remain owned by the optional Support plugin. Downloading a report
requires no provider connection or Support installation.

## Administrator dashboard and quick settings

The administrator dashboard puts New page and authorized quick actions in the
header. On wide screens one column groups scoped content counts and page views.
The other groups installation health or the authorized scheduler summary with
recent content. Narrow screens stack the columns. Recent pages and media share
one card and use tabs when both are authorized. Each collection contains at
most three records. When a recent page lacks its default title, the card shows
the title and slug of its earliest saved translation with a title, or the page
ID when no title is available. Page views retain the accessible source table
and WebBlocks UI chart keyboard behavior. A separate contact strip shows
unread and awaiting-reply totals. Summary plugin widgets remain grouped below
the core dashboard.

View checks expands the health categories inside the dashboard card. Category
rows link to their full checks and expose the lead finding on hover and focus.
When the snapshot is missing, View checks explicitly submits a system-only
request to generate the health snapshot and returns to the expanded card.
This request uses existing maintenance and release evidence. Separate
maintenance refresh remains available on System health. Saved summaries show
category counts and the last checked time, including when the snapshot is
stale. Passive dashboard reads use the saved snapshot and current scheduler
evidence without starting maintenance scans or external release checks.
Installation health remains restricted to system operators.

The administrator navbar's globe gives the signed-in account access to public
site homes on standard admin screens. The globe links directly to the public home
when only one site is available. With multiple sites, the globe and chevron
open a menu of named public home links. The control retains an accessible
label and each public home opens in a new tab.

Across standard and plugin recovery administration pages, the navbar breadcrumb is hidden at
720 CSS px and below. Navbar actions remain beside the navigation toggle
without a forced second row; wider screens retain the breadcrumb. The toggle
retains its localized accessible name and uses the shared tooltip's bottom
placement. Public breadcrumb blocks and page headings are unchanged.

The standard admin navbar orders available actions as Search → System updates →
Notifications → Site/context → Color mode → Quick settings → Language → User.
Unsupported or unauthorized controls are omitted. At 720 CSS px and below,
Notifications remains directly accessible and secondary actions move into More
in their relative order: System updates → Site/context → Color mode →
Quick settings → Language. The account menu remains directly accessible.

Single-request CMS admin/auth forms and interactive public CMS forms retain
shared repeat-activation protection while suppressing generated progress bars,
including inside modals. The invoked action declares its localized pending
meaning (saving, publishing, deleting, uploading and other operations); form
payload values, validation and external submitter associations are preserved.
Legacy asynchronous block-status clients can show a compact spinner and saving
label beside the control, while reorder operations place compact feedback in the list header.
Detailed system update, manual job, SEO and site-import progress remains owned
by its existing planned modal body, with real counts, elapsed time and recovery.

Trusted plugin PHP definitions may register `PluginQuickSetting` entries through
`PluginDefinition::quickSettings()`. The navbar exposes a native WebBlocks UI
settings menu only when authorized entries resolve. Entries use plugin-owned
keys and permissions, stable sort order, a Blade view and an optional
`resolveUsing()` data provider. Resolvers run only for authenticated authorized
users of active plugins; returning null hides an entry without site context.
Two-factor authentication and plugin recovery requests do not resolve or render
plugin quick settings because plugin runtime providers remain isolated there.
`PluginDashboardWidget` supports the same view/data resolution and `summary()`
placement. The dashboard places the visible Contact messages card first in the
summary widget grid. The grid has two columns on wide screens and one on narrow
screens. Existing title/value/description/link widgets remain supported.
Plugin views must enforce resource/site scope in their data providers and write
endpoints; visibility never grants permission. These are trusted executable
extensions, not content-authored HTML or persisted configuration.

## Supported Limitations

The footer uses normal layout and navigation blocks; a dedicated footer-composition block is not required or implied by WebBlocks UI class names. Use documented native blocks for shared footers.

Prose descriptions of appearance are not approved screenshot references. Confirm responsive output and visual behavior in the target installation before promising fidelity to a design.

Discovery describes the installed authoring contract. It does not certify an external provider, future plugin capability or visual output that has not been reviewed.

## Related Detailed References

- `webblocks-cms-docs/docs/ai-page-building-guide.md`
- `webblocks-cms-docs/docs/internal-content-api.md`
- `webblocks-cms-docs/docs/api-discovery.md`
- `webblocks-cms-docs/docs/block-type-contracts.md`
- `webblocks-cms-docs/docs/public-block-render-markup.md`
- `webblocks-cms-docs/docs/block-ui-renderer-contract.md`
- `webblocks-cms-docs/docs/public-theme-and-tones.md`
- `webblocks-cms-docs/docs/public-assets.md`
- `webblocks-cms-docs/docs/media-image-variants.md`

This inventory should be the first document an AI reads for page-design capability selection. The detailed references remain useful for endpoint workflows, historical compatibility, and full renderer notes.


## Plugin startup and recovery contract

Catalog and ZIP installation, updates, and panel/API activation validate plugin source,
provider startup, commands, and routes in a fresh PHP process through `cms:plugin-probe`.
Validation is required even when no migration is pending. A failed or timed-out probe
leaves the current package active; subprocess diagnostics are not exposed in responses.
The default startup timeout is 30 seconds (`webblocks-plugins.install.boot_timeout_seconds`).

**Extensions → Plugins** and **Extensions → Public themes** use a separate
filter card to search installed packages by name, handle, or version. The
**Upload** button in each installed list opens the ZIP form. An upload error
reopens the form with the error beside the file field. Select a plugin name to
open its management page, or select a theme name for its version details.
The theme catalog uses the plugin catalog card layout and shows the release
version, supported layouts, status and available installation action.

Super admins see the number of installed plugins with a newer installable catalog
release in the Webadmin notification bell. The entry opens Extensions → Plugins.
The panel checks installed plugins in a background request. The bell and Plugins
list share the last successful result for one hour. Super admins can use
**Check for updates** in the Installed plugins header to query the catalog
immediately. Both paths share the same refresh lock and results. A successful
check refreshes the timestamp and row actions. A failed check preserves the last
successful timestamp and results and displays a warning. Applying an update
requires the separate row action. Updating or uninstalling a plugin clears its
pending entry on the next panel load.

Enabled CMS-managed Laravel service providers are registered and booted once per
application after the host boot completes, including when routes are cached.
Provider bindings, notification channels and view composers therefore participate
in normal HTTP and console requests. Disabled, incompatible and recovery-suppressed
plugins do not start. Catchable provider startup failures quarantine the plugin
without exposing its diagnostics.

Successful updates retain the previous package and record whether migrations ran.
Catalog updates synchronize the incoming plugin's block types before activation.
The isolated database setup loads the incoming provider for an enabled plugin,
even when there are no pending plugin migrations. Disabled plugins synchronize
their manifest declarations. The CMS package update also backfills missing
catalog rows for already installed plugins. Synchronization keeps existing row
IDs, categories, sort orders and workflow status.
Database setup failures leave the plugin disabled and preserve its tables and packages.
Runtime source, provider and route failures quarantine the managed plugin. An
explicit disable overrides configuration-based enablement.

From 1.144.15, extension lifecycle errors use localized feedback with an
operation, safe package identity and versions when available, plus a diagnostic
reference shared with a structured CMS log event. Catalog plugin archives must
match the selected handle and version. An update rejected before replacement
identifies the preserved installed version. A later database failure makes no
such claim. The recovery notice can read the last startup diagnostic reference
from the relational plugin lifecycle record. Historical markers remain readable
without a reference. Plugin lifecycle API errors can include an additive
`diagnostic` object. Error codes, HTTP status, capabilities and rollback checks
are unchanged. Feedback and the event omit exception text, command output,
credentials and private paths. Theme installation, preview, activation and
restoration, and manual and catalog language pack installation
use the same diagnostic reference and preserve their existing fallback and
validation contracts.

Panel and API uninstall share the installed-package check. A package must be
disabled before either entry point removes its code and published assets.
The panel requires Super admin access and the API requires `plugins.uninstall`.
Plugin-owned database tables are preserved. The confirmation lists the installed
code versions that will be removed, including retained rollback versions. Review
external schedules, payment subscriptions, webhooks, browser storage and remote
sessions separately. Removal verifies that the package tree and published copy
are gone. A conflicting install lock, unsafe link, changed recorded digest or
incomplete removal prevents a success result.

A plugin can include an optional `removal` object in `webblocks-plugin.json`.
Schema version 1 describes tables, migrations, local files, registered CMS
keys and external services. CMS validates the declaration before extraction.
Existing packages can omit it. Run the CMS database migrations before using
a declaration. The six `wbcms_ext_*` tables record installation generations,
resource identities, claims, dependencies, operations and verification steps.
The installation root and local file identities are hashed. The journal
excludes file contents, form submissions, credentials and executable actions.

A table creation observation requires a new table, a matching migration
inside the installed package, a new migration record, the provider prefix
and the declared column names. A declaration or name prefix alone leaves
ownership unconfirmed. Shared resources, existing data, conflicts and
incomplete installation attempts remain available for review. A later
release can omit an earlier resource without erasing its history. Updates,
retries, rollback and reinstallation preserve the previous observations.
A historical ZIP can supply evidence after checksum verification without
activating its provider. CMS supplies the theme version identity and language
code directly. These records grant no permission to erase retained data.
Normal uninstall keeps plugin data. Permanent removal is disabled by default.

Super admins can inspect **Extensions → Retained data** even after package
code is gone. The list groups observations by installation generation and
keeps earlier versions visible. Previews distinguish retained resources,
blockers and external checks. The deletion group stays empty. Reports use
resource and linked site IDs. Site links include automatic page rules,
system pages and current collection and field bindings in pages and Shared
Slots, including draft content. Reports omit file paths, table names, credentials
and content samples. Unknown sizes remain unknown. Optional row counts
cover at most five eligible tables and report a lower bound above 1,000.

The installation-wide system token capability `extensions.residuals.read`
is opt-in. It permits listing and preview only. Neither `plugins.read` nor
`plugins.uninstall` grants it. The panel, `cms:extension-residuals` and the
native API share the same inventory. A five-minute preview is bound to the
actor, scope, installation history and observed dependencies. Its identifier
cannot authorize a write. The optional `removal_status` field identifies
the latest removal attempt for that installation.

A separate maintenance pilot covers the pinned Polls 0.2.0 and Forms 0.10.11
archives on MySQL 8. The CMS must have witnessed a fresh install and sealed
the exact migration origins, schema and migration records before uninstall.
A legacy observation, changed schema, other claimant, block reference,
dependent plugin, pending job or unknown upload prevents execution. The
installation-wide approval names every affected site, table, migration and
file count. Super admins must type the package handle and confirm the action.
System tokens need both `extensions.residuals.read` and
`extensions.residuals.erase` plus the confirmation header on execution.
The CLI requires a configured operating-system UID. Approvals expire after
five minutes and bind the actor, installation, snapshot and operation UUID.

Before deletion the CMS rehearses row recovery in temporary tables and
checks the encrypted backup. Private Forms files move to quarantine before
any table is dropped. Child tables go first. Exact migration records are
reconciled only after all mapped tables are absent. An interrupted operation
blocks reactivation and reinstallation until the same actor resumes it or
restores the affected data. A fresh PHP process checks the final state.
The encrypted recovery backup, audit trail and shared catalog remain.
Separate recovery instructions are in the native management API contract.

The CMS retains the relationship between each synchronized plugin block type
and its provider, version and declared block handle. An unavailable type is
excluded from page and Shared Slot pickers, recovery and API authoring. New
placements and copies are rejected. Existing placements and translations remain
stored. The editor explains the missing provider and public rendering omits
the block. Reinstalling the matching provider reuses its type and respects the
operator’s category, order and publication choices. Historical ownership requires
matching installation evidence and a verified definition. A similar name alone
does not establish ownership.

Disabling a managed plugin closes job admission and pauses outstanding runs.
A live worker lease blocks removal. A later activation uses a new generation
and requires fresh automation consent. Retired runs can be cancelled but cannot
resume. Their attempts and prior automation settings remain recorded. Commerce
deliveries held on disable or with uncertain outcomes require separate review.
The CMS checks the generation of queued deliveries before handing them to
an active provider.

Site deletion reports blocking plugin references and warns about cascading
deletes and cleared fields, even after package removal. A referenced API token
can still be revoked while physical deletion is blocked.

From 1.144.17, Super admins can use **Restore** in the **Extensions → Plugins**
list when a different retained version is available and marked safe to restore. The
confirmation identifies the plugin and target version. The restore request
uses the isolated recovery route and returns its result to the regular list.
If the retained version changes before submission, the requested restore stops.

`/webadmin/plugin-recovery` and its login form load without installed plugin source,
routes, or commands. The direct URL provides emergency access independently of
normal panel pages. It lists quarantined plugins first, shows available
diagnostic references, and uses confirmation dialogs for disable and safe
restore. Existing CMS login controls, active admin-access and Super admin
authorization, and CSRF protection apply. Recovery can disable a plugin or
restore the retained package when no migration ran, after another startup
probe. A restore also republishes its assets.
This is recovery for CMS-managed packages; it does not isolate arbitrary host providers
or sandbox executable PHP. Uncatchable process termination still requires the separate
recovery request rather than an in-process error handler.


## System Health read authority

`GET /webadmin/api/system/health` requires the opt-in `system-health.read`
capability and an installation-wide system token (`allowed_site_ids: null`)
owned by an active operator with `access-system`. Personal and site-scoped
credentials cannot read installation health. An optional validated `site_id`
filters site checks while installation-wide checks remain visible.

The endpoint returns safe message keys/parameters, ordered issues, category
statuses (`healthy`, `warning`, `critical`, `unknown`, `not_applicable`), site
summaries, system information, and recent operation outcomes. The live `scheduler`
object includes controlled runtime states, UTC execution timestamps, the stale
threshold, and `required` derived from the filtered sites.
Site, backup, storage, plugin, update-readiness, and history observations are
cached for five minutes; scheduler evidence is read on each request. Unknown
and optional checks remain distinct from successful checks. Reading or
refreshing health does not mutate content, reconcile backup records, send mail,
run cleanup or updates, fetch release metadata, or create scheduler evidence.
Plugin list/detail screens and System Health do not execute general plugin health
reporters. Plugin administration shows lifecycle status, versions and actions without
a Health column, health badges or health dialogs. System Health reports installation
requirements, missing package files, recorded database setup failures and startup
recovery events; it does not certify feature operation. Installation/update
compatibility checks, migrations, startup probes and rollback guards remain in
their explicit lifecycle operations. Feature configuration and delivery warnings
belong in each plugin’s own screens. The health-reporter extension contract remains
available for compatibility; raw reporter messages and exception details are not
exposed in the system overview.

Existing operational routes remain available. The core sidebar group is labeled
Maintenance, with System Health as a child destination. Plugin Help destinations
join System and plugin Maintenance destinations merge by the stable maintenance
group key; the core Help item links directly to documentation. System Information
has no separate screen or sidebar destination; all nine non-sensitive runtime
fields remain in System Health's System details table. The legacy named route
and URL redirect to System Health under the same system-access middleware.
Health status is
evidence for review, not authority to publish content, restore a backup, or update a host.
Search checks compare eligible published page/locale scopes with index rows;
they do not prove text freshness. Backup availability does not prove restore
integrity. Update readiness remains separate from normal site operation.

## Revision identity foundation (1.110.6)

Blocks carry an internal `revision_key`, unique within a page; gallery media
links carry one unique within their block. These UUIDs are not authorable fields.
Normal content changes and gallery reordering retain identity. Independent model
replication, page/site duplication and site imports create new identities; site
exports do not carry local history identities. Same-page restore candidates and
staged preparation/promotion retain lineage in their separate page scopes.

New page and Shared Slot revision snapshots use schema version 2 and persist
block/gallery identities as declared relational scalars. Schema version 1 remains
readable and restorable. Upgrade backfills only current live records without
rewriting historical snapshots, hashes, timestamps or audit history. Old full
restores receive new identities where historical keys are absent, rather than
inventing lineage. The additive migration retains restoration metadata on down.

The internal page-revision identity matcher is read-only and checks source page
and site ownership. Modern records match by UUID; legacy blocks match only an
original live row on the same page with compatible type and structural context.
Legacy gallery items without identity are unavailable for scoped matching.
Deleted/recreated blocks, duplicate identities, missing items, changed parents,
placement, type or media assignments produce explicit incompatibility codes.
No fallback match by text, order or media ID is attempted. The language-scoped
restore workflow below consumes this compatibility result.

## Language-scoped page restore (1.110.6)

Version review offers `full_page` (default), `page_fields` and `page_locale`.
The latter two require an enabled site `locale_id` present in the saved version.
`page_fields` restores only that locale's page name, slug/path, SEO/list excerpt
and Open Graph fields. `page_locale` additionally restores declared native text,
button, image, contact-form (including consent text) and gallery-item copy.
Current structure, layout, slots, ordering, shared URLs/settings, media assignments,
page assets and workflow/publication state are preserved. Shared Slots, plugin
fields, external content and raw HTML remain current and are explicitly excluded.
New snapshots include plugin translation rows so technical previews retain current
plugin copy; a language restore does not apply historical plugin fields.

Review displays localized field differences, the stored path and the proposed
public URL with the current site domain, public mount and language prefix. Native
restore refuses incompatible identities/structure; choosing page fields only is
an explicit alternative. Absent historical locales, rows and required fields never
authorize deletion or clearing. Complete historical rows can recreate a currently
missing selected-locale row. Explicit null/empty values retain their meaning.
Address collisions, reserved paths and missing Open Graph media block preparation.
Changes that would affect another enabled language through row-level or known
field-level fallback are refused, with the languages, owners and fields reported.
When a legacy helper has no default row, its first-row fallback is checked even
for a non-default selected language. Preparation shortcuts and discard redirects
preserve the selected language and scope.

The private noindex preview opens in the selected language, clones the current
page and overlays only the reviewed locale fields. Its technical translation rows
include enabled languages only; dormant translations remain untouched in the
source and complete safety/result snapshots, including their timestamps. Duplicate gallery media links render their own item translations;
the asset-collection helper retains its existing deduplication contract. Gallery
accessibility labels follow the resolved language. Scope and locale are stored
on the candidate, carried through review and cannot be overridden on apply.
The panel requires separate, initially unchecked selected-language consent plus
its existing preview acknowledgement. API apply requires `confirm_locale_restore:
true` for these candidates. It refuses client scope/locale overrides.

Apply locks the source graph including page assets, the complete preview graph,
enabled-locale context and referenced Shared Slot sources, revalidates ownership/references/fallback and compares source, historical
snapshot and prepared-preview fingerprints. A changed dependency or edited
preview requires a fresh candidate. Only selected-locale rows are updated or
created in one transaction; existing row/block/item IDs and all other languages
are preserved, including non-target translation timestamps. Publication consent
validation failures roll the operation back.
Full safety/result versions and the candidate's bound scope/language audit remain
available; applying the safety version with the same language scope preserves
later edits in other languages. Applying or discarding retires the technical draft.

The existing version review/candidate API routes accept `restore_scope` and
`locale_id` on review/preparation. Responses expose `locale_plan` with changes,
exclusions, proposed path and blocking issues; candidates expose their bound scope
and locale. Refusals return HTTP 409 `locale_restore_blocked` with issues, while
malformed selections return validation errors. Read/apply/publish capabilities
and delegated-user requirements are unchanged. All six panel languages include
scope, difference, preview, consent and refusal copy. Additive fresh/update
migrations install typed candidate metadata without rewriting history.

## Page version translation removal protection

Full-page version restoration replaces the complete page snapshot, including all
locale rows. Review and candidate preparation report `translation_removals`:
current page languages absent from the selected version, with `locale_id`,
`code`, `name` and current `path`. The panel lists these languages and addresses
on the review screen, rendered candidate preview and in the apply dialog. Applying requires a separate,
initially unchecked translation-removal confirmation in addition to the existing
preview confirmation. No removal is authorized by merely preparing a candidate.

Internal Content API candidate payloads expose the same list and
`translation_removal_confirmation_required`. Apply callers must submit
`confirm_translation_removal: true` and `translation_removal_locale_ids` matching
exactly the affected locale IDs. Missing or outdated confirmation returns HTTP
409 with code `translation_removal_confirmation_required` and the current list,
without changing the source, candidate or revision history. The shared restore
service rechecks current translations under the page lock, also guarding direct
restores. Existing stale-candidate rejection and pre-restore safety snapshots
remain in force. Restores without removed languages need no additional consent.
This is a complete page restore; existing translations may return to older
content, addresses and SEO fields. The separate language-scoped workflow above preserves non-target locales.

## Relational runtime fields and compatibility

CMS 1.98.5 stores page layout/shared-slot references, staged-update and restore
markers, source-sync fields and managed-slot lists in relational tables. Block
application references, token capability/site/network lists, site notification
policy and scheduler health also use SQL as their authority. The existing API
field names, nested structures, list order and null/empty distinctions are
unchanged. Existing JSON fields remain compatibility copies during this
transition; they are refreshed from authoritative values on supported model
writes. In 1.98.5, unmapped block settings and full revision snapshots retain their
existing storage contract for later migration. Historical malformed values and
unresolved references are preserved, rather than silently normalized or dropped.

From CMS 1.98.6, remaining Block settings use relational records. Core appearance,
media, navigation and content fields have finite typed column schemas; content
bindings, collection configuration and application instance values have their own
records. Typed nodes preserve document structure, key/list order and historical
or plugin extensions, including malformed values, without storing a JSON document
in a new column. Collections batch-load these records rather than issuing a
settings query for every block.

Embedded Application CSS/JavaScript declarations, supported context flags,
setting field definitions/defaults/bounds and enum options also use relational
records. Existing API names and structures, ordered duplicate values, legacy
script strings and omitted/null/empty distinctions remain compatible. Existing
JSON columns are synchronized rollback copies. Update migration rollback retains
SQL data; drift written by an older package must be reconciled before returning
to SQL authority. Full revision snapshot and remaining legacy content/runtime
storage are outside this phase.


Native site import validates every imported ordering value before content or
transferred files are written, including each resumed step. `sort_order` on
page slots, page assets, blocks and site variables, and `position` on block media
and navigation items, accept integers or decimal digit strings from 0 through
4294967295 (MySQL UNSIGNED INT). The legacy `block_assets.json` alias receives
the same check. Errors identify the archive entry, array index, field and source
record. Missing/null fields retain their existing zero defaults. Page JSON import
also preflights slot, block and page-asset `sort_order`; its missing/null fields
retain their array-index defaults. Invalid values are rejected rather than
clamped. Failed preflight preserves committed content, copied files and the
resume cursor; import tracking records and the uploaded archive are separate
from imported content.

CMS 1.98.7 prepares the remaining persistence in SQL: page/slot/layout settings,
block and translated metadata, full page/shared-slot snapshots, import/export
summaries and manifests, import continuation maps, backup-restore data, update
request receipts, icon lists and moderation reasons. Snapshots remain independent
complete restoration documents, represented by historical typed records and
ordered structure nodes. Historical identifiers are independent of live content
lifetimes. Existing wire field names and nested serialized settings remain intact.
Plugin lifecycle state and promotion plans now write SQL; plain emergency disable
markers remain available if the database cannot be reached. Legacy files are
imported once, preserving newer SQL changes on repeated migrations.

This is the preparation bridge for column retirement. The previous updater's
in-flight API request still needs its physical result column to finish, so 1.98.7
retains physical copies. Runtime adapters also support their absence on the next
update. Update History displays duration, and the update modal shows elapsed time
and the active operation. These observations do not initiate updates or grant any
new API capability.


CMS 1.98.8 completes the cutover after the 1.98.7 preparation bridge. Remaining
persistent JSON columns, encoded metadata/continuation fields, imported mutable
plugin/plan files and the scheduler copy are removed. New and existing records
use SQL, including complete independent page and shared-slot snapshots. Virtual
model attributes preserve the existing API and transfer contracts. Known runtime
references and core settings continue using their dedicated relational tables;
ordered nodes preserve legacy shapes and extension values. Snapshot byte counts
measure the logical restoration payload, excluding SQL row/index overhead.

In-app updates to 1.98.8 require CMS 1.98.7 or later. Earlier installations receive
the preparation bridge first. Full pre-update backups remain necessary for
rollback to a package that requires the removed columns/files; reverse migrations
retain SQL data instead of recreating empty compatibility copies. Immutable
package/backup/export formats and API serialization remain protocol contracts.


## Reliable System Update Tracking (1.98.9)

CMS 1.112.2 introduced the shared Client's `composer-package` strategy for
Publisher-managed CMS updates. In that flow, Composer resolves and installs the selected release;
the installed product file boundary must match the verified signed artifact.
Publisher retains backup, migration, asset/catalog synchronization and final
verification. Composer generates the lock and installed registries; CMS does not
manually relabel their versions or patch generated autoload files in this mode.
Choosing an update advances an exact CMS pin through Composer require; version
ranges and unrelated root requirements are preserved. Source/path/linked installs,
unsupported layouts, dependency conflicts and unavailable or mismatching releases
are refused. A complete vendor and Composer recovery copy is kept until success;
dependencies restore before database recovery and incomplete recovery retains
maintenance. Existing other-product strategies are not automatically changed.

CMS 1.144.23 can install the verified Publisher ZIP through Composer when the
package records its immutable source commit. The preflight checks the existing
lock before application files change. On success the runtime, Composer lock
and installed package metadata represent the same version and commit. Recovery
restores the previous CMS package and Composer metadata after a failed health
check. Stable is the default channel. Installations enrolled through Console
can opt into the private test channel, verify signed packages and report the
installation result to Publisher after runtime verification.

From CMS 1.168.5, the transactional CMS adapter opts into Client 1.5.4 preparation
before backup. It authenticates and extracts the candidate, validates the complete
Composer graph and caches required archives before update-owned maintenance or
database backup. Compatible locks remain fixed. Incompatible locks use targeted
CMS/conflict resolution with minimal dependency changes, preserving host ranges,
unrelated package identities, platform and stability settings. Compatible shared
root dependencies may advance; framework major changes and unsupported installer
types are refused. No CommonMark-specific resolution exception is used.

The prepared artifact/source and Composer documents are checked again before
backup/application. Installation uses the prepared lock and cache offline; any
dependency changes select full-vendor recovery. Initial chain maintenance starts
only after preparation; later steps retain the existing chain maintenance and
fresh-process checkpoints. A proved pre-apply failure records not-applied failure
without inventing a backup restore. Incomplete recovery retains maintenance.
Panel, API and CLI share these gates. No content/revision schema or editing API
changes. Older installed engines still control their first transition to the fix;
an incompatible old CommonMark lock can need a one-time managed Composer deployment
and finalization. The security floor and production verification remain enforced.

### Update preparation and dependency security

Explicit CMS updates audit complete-lock and installed dependencies and include
compatible fixes within the preserved host requirements, framework major,
platform/repository settings and development mode. Resolution remains targeted
and forward compatible. Reviewed development-only `laravel/pint` project packages
are supported using their official distribution identity; arbitrary projects,
plugins, custom installers and type transitions remain refused.

The updater reuses a supported host Composer 2.x or prepares its private pinned
Composer distribution after checking its release-provided digest and capabilities.
It does not replace system Composer or require a panel-side sudo/configuration
edit. Tool preparation, dependency resolution, audit and artifact download precede
maintenance. The exact prepared lock/cache is installed offline. Fresh-process
verification receives a bounded process-owned proof, verifies the active run,
manifest/lock/tool identity and preparation age, then repeats platform, runtime,
installed-set and complete-lock checks. Audit findings are transient; no normal
execution writes advisory, check or package-change history.

Maintenance → Update has no Dependency security section, separate start button
or findings page. Old authenticated detail links redirect to normal updates.
The existing `webblocks:dependencies:run --force` CLI remains compatible; necessary
recovery controls stay in the ordinary update screen. Full-vendor/Composer/cache
rollback and worker/lease checks remain. Confirmed stopped pre-apply chain failures
can exit update-owned maintenance after a durable checkpoint and fresh verification;
a failed final receipt reestablishes protection. Existing update outcome/recovery
records stay relational. No authoring or content schema changes.

Adoption uses two release stages. The preparation stage keeps read-only numeric
check-ID compatibility for old parent processes; a subsequent normal release
retires `wbcms_dependency_findings`, `wbcms_dependency_changes` and
`wbcms_dependency_checks`, guarded against active old workers and unresolved
recovery. Retrying partial DDL preserves ordinary update history. No permanent
JSON/file substitute stores audit results. Publisher restart boundaries finish an
immutable old supervisor at the bridge; later updates start with a fresh engine.
Already blocked 1.169.4/1.169.5 installations use the owner-run preparation entry
from an independently verified preparation distribution. It prepares private
Composer and bounded Pint changes through native locks/recovery; it never edits
installed vendor files directly. New engines retain mandatory artifact checksum,
signature, source and installed-file validation, including for bridge envelopes.

`webblocks:updates:run` uses the same CMS-configured Publisher engine as the panel.
After a separately managed Composer deployment, `webblocks:updates:finalize`
checks lock/runtime agreement and runs discovery, package update migrations,
cache/catalog/asset synchronization and installed-version persistence under the
CMS update lock. It does not recreate a pre-deployment backup or supply automatic
rollback for an earlier manual Composer command. Production CLI execution requires
confirmation or `--force`.

Historical archive-based updaters first install preparation release 1.112.3 through
the panel using their existing package/registry recovery boundary. No Composer
operation is injected into their migration subprocess. The following update to
1.112.4 or later runs through the new transactional engine and can add missing CMS
dependencies under its complete vendor recovery copy. Only that following update
reconciles legacy Composer state. No terminal bootstrap is required. Versions
before 1.112.1 use the existing compatible-release path first; releases after
1.112.3 require that preparation updater. The unsuccessful single-step 1.112.2
bridge is superseded. This changes no authoring schema or publication authority.
Update history shows the sanitized receipt summary and up to 20,000 retained log
characters, preserving failure details that the earlier 4,000-character display
hid.

From 1.113.0 the panel and `webblocks:updates:run` use Publisher plan protocol 1.
One admitted operation pins the final target and ordered required releases with
checksum/signature identities. Optional releases are skipped; publication during
execution does not expand the approved target. Each step boots a fresh PHP worker
and verifies the newly installed CMS/Composer state in another fresh process
before its transaction commits. A global lease and maintenance span the chain.
Typed relational parent fields and `wbcms_update_chain_steps` are authoritative;
parent completion, aggregate elapsed time and per-step receipts remain distinct.
The System Updates preflight and chain admission require the physical chain
schema. CMS-managed completion and external Composer finalization verify the
schema before persisting success. A system administrator can explicitly repair
a pending chain migration from System Updates. The action requires a verified
backup, uses the migration shipped in the running package and leaves recovery
records intact. Recorded-but-incomplete migrations and damaged step tables
require operator review.
All audit rows survive a database rollback. Failure restores only the failed
step's last verified checkpoint and stops; unknown child exits or incomplete
recovery keep maintenance active and block new updates pending review. The
single-step Internal Content API approval remains unchanged and cannot overlap
an active or unresolved chain. Existing clients and other products keep their
one-step behavior until they adopt a durable adapter. Older engines require an
ordinary upgrade to acquire the coordinator; there is no retroactive chaining.

Panel updates are admitted as typed SQL operation records and executed by a detached
CLI worker. The admission pins the release version/checksum and rejects overlapping
or repeated execution. The Internal Content API retains its synchronous receipt
and authorization contract and adds opt-in background execution in 1.145.0. No content-authoring or snapshot format changes occur.

The modal tracks the operation identity, elapsed time and most recent phase,
reconnects after transient HTTP/transport failures, and resumes on returning to the
screen. Only a terminal server result ends tracking; success also requires the
installed target version. Missing/stale worker evidence is **Status unconfirmed**,
not proof of success or failure. The open Unfinished updates table lists pending,
queued, running and interrupted SQL runs, operations and API receipts independently
of the recent-history limit, including operations with no run and chains with
unfinished child steps under a terminal parent. A system administrator can remove
an interrupted record from the list once recovery has been verified and all related
work is resolved. The action appends an audit entry. Removed runs return to normal
history retention when no other unresolved record protects them. Cleanup keeps up
to 100 recent removable audit details and 100 recent completed receipt logs.
The final dismissal entry for an existing record and API idempotency keys are
retained. Older completed API receipts keep their status and summary after their
log output is pruned. Recovery-flagged records and runs referenced by unresolved
operations or chains stay protected. History
keeps saved statuses and displays worker evidence separately.

CMS-owned adapters capture typed worker PID, booted-host/PID-namespace identity and SQL heartbeat
fields for new executions. Passive review evaluates these alongside cache heartbeats,
admission/run/worker locks and related receipts. Missing identity, another host or
boot, unavailable inspection, contradictory evidence and held locks do not prove
stoppage. Boot identity inspection currently uses Linux procfs plus POSIX; unsupported
hosts retain an unconfirmed state. No process is killed and no lock is forcibly
released by review. Active or unverified unrelated workers also prevent reconciliation.

Only an explicit system-authorized POST with a bounded review reason can record a
verified stopped non-chain group as interrupted. It rechecks evidence under owned
admission, run and worker locks plus a SQL transaction; expired ownership or changed
evidence refuses the action. A typed relational reconciliation journal retains actor,
time, prior/new states, worker/heartbeat and lock evidence, and review reason. Original
logs, summaries, versions and execution times remain unchanged. Interruption always
retains recovery_required: it is not a verified checkpoint or permission to replay.
All engine admission paths continue to block unresolved runs, other admitted
operations/requests and recovery requirements; only the current process's admitted
request/claimed worker context is exempt from its own receipt. Chains are reviewed
through their parent/step checkpoints and are not cleared by this action. Unknown
legacy records require hosting-owner investigation and verified backup/checkpoint
recovery. There is no automatic state repair, recovery certification or replay from
this screen; API status keeps requires_attention for reconciled recovery receipts.

Only the existing authenticated, system-authorized status route is exempted from
rendered maintenance mode. Public pages and other admin paths remain in maintenance.

From CMS 1.111.2, update maintenance pre-renders a translated page using the public 404 design's
WebBlocks UI typography, centered error shell and primary action. HTML responses
retain HTTP 503 and both HTML and JSON maintenance responses include
`Retry-After: 60`. Laravel 12 may return the pre-rendered HTML to JSON requests; Laravel 13 negotiates JSON after application boot. The preboot entry point serves the prepared HTML. The retry link reloads the visitor's current URL, including its
query. The page is prepared in the application's configured locale with packaged
English, Turkish, German, French, Spanish and Italian translations and English
fallback. It uses local CMS styles and a neutral public theme, without querying
site data or resolving per-request branding/locales. Laravel's saved HTML can be
served before Composer or the database is available; JSON requests retain the
framework's JSON maintenance response. Both the embedded client adapter and the
package installer use this command. Maintenance exit, recovery and the existing
authorized status-route exemption remain unchanged. The update that first adds
this behavior still runs through the previously installed updater.

Workers require a POSIX host with a CLI PHP executable and process execution;
launch failures are recorded and shown. Large backfills have a configurable bounded
one-hour subprocess limit (`WEBBLOCKS_UPDATES_COMMAND_TIMEOUT`). The first upgrade
from an older package still starts with that package's updater; installing this fix
does not retroactively replace a running older HTTP request.

## Plugin dependencies and member access — CMS 1.99.0

New plugin manifests may declare `dependencies.required` and
`dependencies.optional` as plugin-handle to Composer-semver constraint maps.
Legacy `requires` entries remain advisory. Required dependencies are enforced
transitively at runtime and before activation. Cycles and incompatible provider
versions are rejected. Missing or disabled optional integrations do not deactivate
the consumer. Summaries expose `dependencies`, `dependency_problems`,
`optional_dependency_problems`, `dependents` and active `service_contracts`.
The installed plugin detail screen keeps lifecycle status, installed version,
pending database actions and required dependency problems visible above a native
accordion. Unavailable optional integrations are informational and do not imply
that the plugin cannot run. Technical details contains both dependency declaration
kinds, active dependents, installation identifiers and registration counts; empty
dependency groups are omitted. Menu appearance and Disable or uninstall are
separate disclosures. The icon form reopens after validation errors or a saved
result, and uninstall remains unavailable while the plugin is enabled. Super
admins can review a saved catalog update and its release notes from the detail
screen through the same confirmation used by the installed list. The detail
request reads the saved catalog snapshot without refreshing it or executing
plugin health reporters.

Normal disable/uninstall operations reject providers used by configured required
consumers. Updates and recovery activation check incoming version constraints as
well as the candidate's requirements. Recovery disable and automatic quarantine
can force a safe stop; dependent consumers then become inactive. Lifecycle state
mutations share a dependency lock. Candidate checks use manifest metadata without
executing replacement code, including before running activation migrations.

A plugin definition can expose a core-owned PHP interface through
`services([Contract::class => Implementation::class])`. Consumers resolve it at
call time through `PluginServiceRegistry::resolve(handle, contract, constraint)`.
Only a compatible active provider can supply the implementation. This works with
ZIP-installed plugins through their static definition; it does not require a
Composer provider boot side effect. Service discovery does not grant API token
capabilities or bypass plugin/site authorization.

`MemberDirectory` is the first shared visitor contract: current site-scoped
`MemberIdentity`, active package membership and site package options. Visitor
accounts and membership grants belong to the separate Memberships plugin; CMS
administrator accounts remain distinct. The first plugin stage supports verified
accounts, free self-enrollment and manual membership periods; no recurring billing
or payment-provider integration is included.

CMS page access requirements use the relational `wbcms_page_access_rules` table.
No rule means public. A rule with null package_id requires a verified site member;
a non-null package_id also requires an active grant for that site/package. Missing,
disabled or quarantined membership providers deny protected content. Protected
HTML responses are private/no-store and noindex/noarchive. Responses that include
logged-in member form data are also private/no-store. Public search indexing and
queries, sitemap, page-list blocks, fallback related-page lists and automatic
navigation exclude protected pages regardless of visitor membership.

Access rules are security policy outside content snapshots: restoring an older
content revision leaves current protection intact. Page duplicates, revision
candidates, staged updates and site clones carry protection forward. Site export
includes an `access_rule` projection and exports protected pages as drafts for
older consumers. Import/promotion preserves protection and does not treat foreign
package IDs as local authorization: a package requirement becomes unresolved
(package_id 0) until the operator explicitly selects a local package. Import does
not loosen an existing target rule. Shared Slot source pages cannot be assigned
member access rules.

Page protection does not revoke URLs of files already stored publicly. The
Memberships private download endpoint checks a published protected page, current
member access, a published block's media association, private media visibility and
private filesystem visibility. Confidential files must use a non-public storage
disk. Public media and confidential downloads remain separate authoring choices.

Appointments can declare Memberships as an optional integration. Its service
fields `members_only` and nullable `required_package_id` default to guest access;
restricted services deny bookings and slot discovery without the matching member
rights. Verified member bookings retain nullable `member_id` plus the existing
customer snapshot. Operator manual bookings retain their existing authority.

## Shared payment contracts and update recovery — CMS 1.100.0

`PaymentProviderDirectory` is a provider-independent service contract for safe
provider metadata, authenticated API requests and signed webhook verification.
`PaymentWebhookListener` lets another active plugin consume payment notifications.
The contracts contain no credentials or subscription storage. Commerce supplies
its existing PayPal/SumUp configuration; Memberships owns plans, consent, payment
attempts, subscription periods and renewals. Both integrations remain optional for
free/manual accounts. Paid package rights use verified, non-voided payment periods
through the existing `MemberDirectory`, including Appointments and protected pages.
Approval, a browser return, and reimbursed card setup are not paid access evidence.

The updater retains the previous package tree until the complete operation,
including migrations, succeeds. Automatic rollback restores package files along
with the pre-update database/uploads, removes tables introduced by that attempt,
and preserves the current operation, receipt and phase durations across the
restore. Rollback refreshes restored PHP timestamps; terminal status polling reads
the canonical version source and invalidates stale package opcode entries in the
web process when its loaded version differs. History reports the real outcome and
duration, including a failed migration followed by restoration.

Composer subprocesses obtain a private local Composer home if a cleared web
process supplies neither HOME nor COMPOSER_HOME. Pending historical migrations on
fresh installations recognize already-prefixed engagement tables and do not depend
on the retired license-promotion helper. SQLite backups serialize multiline scalar
text as one SQL expression, preserving update logs with quotes and semicolons.
These changes do not change block authoring, full revision snapshots, API token
capabilities or the maintenance exemption for the authorized status route.


## Dynamic Content authoring workflow

`/webadmin/dynamic-content/use` connects an existing standard-compliant provider
source to an authorized site/page, compatible loop container and direct-child
template. It does not register arbitrary API endpoints or credentials. Provider
installation and configuration remain integration responsibilities. Page-owned
slots support a starter Grid/Card template without overwriting existing blocks.
Shared Slot source pages remain managed through their existing block editor.

Collection and binding validation is shared with API authoring. Invalid source,
record, field type, template ownership or loop context must fail before a write;
only an explicit empty selection removes a binding. A current-record binding is
available only in the selected template branch. A loop cannot be changed or
removed while leaving current-record fields orphaned. Existing provider settings
and binding fallbacks survive unrelated updates.

The workspace edits draft pages only. Published pages can prepare/reuse a staged
copy with existing CMS staging metadata, media, translations and remapped loop
references. The source page is unchanged. Draft saves are transactional, capture
a complete revision and reject an outdated content fingerprint. Publication and
staged promotion remain separate approved operations. This workflow does not
change automatic-detail routing or automatically publish a page.

Supported blocks expose a dedicated Dynamic Content tab. Binding controls
separate editorial fallback, current loop record, and fixed source record, then
source/record/type-compatible field. The tree and central mapping groups link to
the relevant authoring context. Inventory filtering includes publication state.

An explicit authenticated POST preview applies proposed mappings in memory and
renders the actual block tree. It shares collection filter/sort/limit/pagination
semantics with public rendering, uses the selected enabled locale, checks source
contracts and distinguishes empty, denied, invalid and unavailable results.
Preview responses are private/no-store/noindex; they do not persist content.
Private preview pagination posts the same unsaved design to the next window;
ordinary public pagination retains its existing GET links.
Collection pagination labels, page counts and accessible names use the block's
render locale in public pages, page previews, Dynamic Content previews and
Automatic Pages. Rendering does not change the administrator's locale.
Image source, alt text, optional caption and link retain independent mappings.
The inventory stays passive; the editor's record-choice lists may consult entity
providers, and the explicit preview resolves current records. Providers retain
responsibility for bounded transport timeouts and six-language record content.

Collection Header targets are transient render identities, not new block rows
or stored anchor changes. Standard-1.0 sources use their declared `record_key`;
targets remain stable across copy, locale, sorting, filtering and pagination
changes for the same loop/template/record. Enclosing loop identities distinguish
nested repetitions. Legacy sources use a string/integer `id` when available;
otherwise targets identify the result window and position, so reordering or
repagination can change those legacy targets. Duplicate legacy identities are
distinguished by occurrence. Provider records and source interfaces are unchanged.

## Dynamic Content source standard and inventory — CMS 1.101.1

The native admin entry is `/webadmin/dynamic-content`. Sources, loops, field
connections and issues are read-only projections of existing relational block
settings, including Shared Slot source pages. Site access is enforced before
projection. Opening the inventory or block outline does not fetch provider
records. Links open the existing page-slot or Shared Slot block editor; the
inventory has no independent write state. Counts describe stored block
configuration, not live provider record totals or generated cards.

Source standard 1.0 is declared with
`ContentSourceDefinition::standard($locales, $description, $origin, $recordKey)`.
The provider must support every `AdminLocaleResolver::SUPPORTED_LOCALES` code:
`en`, `de`, `tr`, `es`, `it`, `fr`. Translations belong to the provider. CMS does
not create or maintain record translations. The immutable descriptor is exposed
as `standard` in Internal Content API source discovery, with `capabilities`
reporting collection query execution in CMS or provider code, together with
`standard_status` and `required_locales`. Installed plugin manifests may declare
these values under each `content_sources[].standard` with `version: "1.0"`.

Every standard-1.0 record must return `_locale` exactly matching the requested
render/preview locale, a nonempty stable string record key, and each declared
field (explicit null is allowed). Text, rich-text and URL values are strings;
CMS media references are positive integer IDs. URLs must be internal paths,
fragments, or HTTP(S) URLs, never protocol-relative or executable schemes.
A collection must not return duplicate record keys. Schema/language errors use
existing resolver-error handling; no silent language substitution is performed
by this contract. Discovery labels denote a provider declaration, not a live
availability or translation-quality certification. Undeclared values remain
excluded from API previews.

Unversioned providers remain readable as legacy and are shown as requiring a
standard update. New connections require standard 1.0; an existing legacy
selection may be saved unchanged, but cannot be assigned to a new block. Disabled and missing sources retain stored usage references.
The compatibility path does not certify legacy language coverage or rewrite
records, media, translations or bindings. No automatic record-detail routes or
new page-publication lifecycle is introduced.

Page and Shared Slot block trees show compact, localized icon badges next to
the block type for system blocks, loops, repeated templates, and field bindings.
Containers whose dynamic content comes only from descendants have a separate
badge visible even when collapsed. Block search includes the badge labels.
The summary links retain loop sources, template IDs, and current-item and fixed
record field connections.
The requested block translation locale is authoritative for source resolution,
including when editorial fallback or a slot owner uses the default language.

Authoring choices and collection previews use the requested block language, or
the CMS editor language when the block has no public render context yet. This
keeps locale-aware providers selectable in the panel and Internal Content API.


## Automatic Pages (CMS 1.103.0)

**Dynamic Content → Automatic Pages** configures a site-owned detail-design page,
optional catalogue page, collection source, canonical non-reserved base path and
optimistic revision. Rules persist relationally in `wbcms_automatic_page_rules`;
states are draft, active and paused. Saving draft configuration and private
previews never publish routes. Active/paused configuration is immutable.

### Provider publication and routing contracts

Standard-1.0 collections optionally declare
`publishesPages($entitySource, $slugField, $titleField, $descriptionField, $imageField)`.
The entity is enabled, standard-1.0, in the same plugin with the same stable key;
slug/title are text, description text/rich_text and image URL/media. Metadata is
exposed as `publication`; `capabilities.automatic_pages` means a declaration,
not certified live availability.

`ContentPublicationSource` provides `publicationPage(?cursor, limit, context)`
and `publicationRecord(key, context)`. Enumeration returns up to 100 unique
nonempty `{key,label}` identities per page; panel requests 20. Keys are at most
190 bytes, labels 300 characters, cursors 512 bytes; continuation needs entries.
The complete transition and sitemap reject duplicate keys/slugs and cursor
cycles and do not use block limits/filters. No stale success or hidden fallback
copy may be returned. Records distinguish available, missing, unavailable and
incomplete. Every public render validates actual source schema and requested
`_locale`, identity and nonempty title in all six CMS languages. Slugs are
lowercase hyphenated, at most 190 bytes, identical across languages.

Public routing additionally requires `ContentPublicationRouteSource`, extending
the publication interface with `publicationKey(slug, context): ?string`. It
resolves the current stable key for an exact public slug without enumerating the
catalogue. Null means missing/withdrawn; upstream errors throw. Public contexts
have preview=false and actor=null, and both source policies must allow every
required locale in the same-site design context. Provider translations, images,
alt text and captions remain authoritative; the CMS does not fabricate them.

The Extensions catalog can provision a local search index for an opted-in site.
The signed catalog snapshot webhook updates the relational, rule-scoped index
in one transaction. Pending localization retains the last verified record.
A record absent from a complete snapshot is removed. Once enabled for reads,
the Extensions rule uses indexed rows even during a source outage.

### Designs, preview and transition review

A design is a visible, same-site native page with every enabled site language
and entity field bindings. Shared Slot source pages are excluded. Ownership and
visibility are revalidated on every read. The form lists blocks, target fields
and source fields. Private authenticated previews use the existing native page
presenter and shell, preserve per-record existing designs when present and only
supply page-owned entity bindings with transient verified record data. Current
item loops, other sources and Shared Slot content retain their behavior. Locale
switching keeps the selected record. Canonical and alternate links use transient
translation identities; no stored path or translation is rewritten. Private
previews are noindex,nofollow and private,no-store.

**Review transition** enumerates current public records, their six-language
readiness, preserved native page IDs, exact paths and individual locale previews.
It refuses unavailable routing providers, protected/incomplete designs, duplicate
or unmatched native paths, missing native translations and overlapping rules.
The review digest includes source values, rule revision, design and complete
native page snapshots. Activation rechecks it and locks the site/rule/pages;
stale source or content refuses the operation with 409 rather than overwriting.
Editors may inspect site-owned rules; only Super admin or a site administrator
with site access may activate or restore the previous publication state. The
activation and pause endpoints use dedicated authorized FormRequests. There is
no Internal Content API rule-write endpoint.

Activation captures complete independent native page revisions and records
relational adoptions in `wbcms_automatic_page_adoptions`. Existing detail pages
become draft but all blocks, assets, addresses and six-language translations
remain intact. Adopted records use their individual retained design; new records
use the selected shared design. The catalogue remains native. No native detail
page is created for a new source record.

### Public resolution and discovery

Only active rules own the matching site/base-path detail range. Host Laravel
routes retain normal precedence and existing CMS middleware/quotas apply. The
site resolves from the incoming host, and an unknown host cannot bypass that
resolver. From CMS 1.103.1, the Redirect Manager catch-all bridge recognizes active
automatic detail ranges as CMS-owned and applies the shared public-page limiter
before resolving source data; withdrawn records cannot fall through to a redirect
or a retained native page. Public rendering includes published blocks and published Shared Slot
content only and rechecks access/source policies. Missing/withdrawn records
return 404; source failure/incomplete records return 503. The retained native
page never becomes a fallback for an owned path. Public automatic responses are
private,no-store. Protected designs cannot appear in sitemap discovery.

Sitemaps merge current validated automatic record URLs and all enabled-language
alternates outside the native page cache. They deduplicate native addresses,
remove withdrawn records immediately and return 503 on source failure rather
than serving stale source entries. Native HTML and JSON search also merge current
automatic records with native page results, using only declared publication
title, description and public URL in the requested enabled language. Both source
policies and all six actual translations are validated in a public context with
no admin actor. Protected designs and inactive rules are excluded. Active owned
prefixes suppress native search copies even if republished. Matching uses all
normalized query terms with Unicode case folding and Turkish dotted/dotless
I case pairs for Turkish source metadata; relevance prioritizes title, URL, description and then
multi-field matches, with native recency/title order winning equal-rank ties and
stable title/URL order for source results. One result count and paginator cover
both result types without loading preceding native result pages. Source results
are read per request with no persistent source search index or stale fallback:
withdrawal and republication apply on the next search; unavailable or incomplete
source content returns 503. The transition review explains this discovery effect.

**Restore previous publication** first verifies all retained content hashes,
restores original native publication statuses and pauses the rule in a locked
transaction. It never overwrites intervening content edits; drift returns 409.
Complete revisions and adoptions remain available. Adoption-linked revisions are
excluded from maintenance pruning. Retained designs cannot be deleted or moved
to another site while their adoption is retained; these operations return an
explicit validation message instead of a foreign-key error. A paused rule may be reviewed
again and activated only after a new valid digest; its configuration remains
immutable. This is an explicit publication operation, never automatic recovery.

### Sitemap and public language discovery (1.148.0)

`PublicPageDiscovery` supplies shared indexability, eligible language URLs and
alternate sets for native/automatic sitemaps and public HTML. Published native
pages and active automatic records retain distinct publication rules: an active
rule may use a retained draft design. Protected, system, Shared Slot source,
noindex and page-configured redirect records are not discoverable. Restoring
previous publication can return eligible native pages to the sitemap; pausing a
rule does not suppress those restored publications. Private previews preserve
their separate noindex behavior and transient record identities.

Known effective redirects are checked after the native entry cache and removed
from both `loc` and hreflang. Remaining language sets are rebuilt together;
x-default appears only when the default language remains and at least two
languages qualify. A single eligible language has no alternate cluster. External
redirect destinations stay outside this site's sitemap. Enabled-language
values participate in the cache fingerprint, including same-second pivot
changes. Each sitemap build batches design and adoption lookups and validates
current automatic records in all supported languages.

On public pages with paginated collections, canonical, Open Graph and
hreflang URLs retain the matching `wb_collection_{block_id}_page` parameters
for resolved pages after page one. The CMS orders these parameters by name.
Page one, unrelated query parameters and requests outside the resolved page
range do not add a pagination parameter. Preview metadata keeps its existing
behavior. Authors do not need to configure canonical links for each page.

`PublicRouteDiscovery` matches cloned Laravel route metadata without binding the
live request, constructing controllers, dispatching middleware, making HTTP
requests or writing redirect hits. It recognizes Laravel `Route::redirect`
routes and the existing Redirect Manager 0.1.32 web middleware when active and
actually mounted on the matched route. That compatibility bridge preserves
domain/site/global order, disabled rules, self-target fallthrough, bypassed
prefixes and a preceding CMS catch-all bridge. Redirect changes are read outside
the persistent native cache; no plugin installation or plugin schema ownership
is introduced. Other plugin versions are not presumed compatible.

Hosts can tag a read-only implementation of
`WebBlocks\Cms\Support\Pages\Contracts\PublicRouteDiscoveryProvider` under that
interface. Its `redirects(Request $request, Site $site): bool` returns true only
for a redirect known to apply to the supplied canonical GET URL; false includes
unknown. Resolvers must not execute work, mutate counters or fetch URLs, and
must respect host/site, locale, mount, middleware precedence and access scope.
Arbitrary controller and web-server redirects remain unknown without an explicit
integration. This discovery policy does not certify live HTTP or Google indexing.


### General page preview and translation-record labels (1.104.1)

The browser admin page preview accepts an optional `locale` code. A specified
locale must be enabled globally and for the page's site and have a page
translation; invalid, disabled or missing choices are validation errors rather
than silent default-language previews. Without a locale it retains the default
translation. The selected locale is passed explicitly to the public presenter
for page identity, page-owned and Shared Slot blocks, image text and existing
dynamic bindings. Preview includes draft page-owned blocks, retains existing
access checks and noindex output, and never saves or publishes content. Page
translation rows, their edit forms and slot block editors link to this localized
preview. In this preview, Page links in Navbar Navigation (including its mobile
drawer), menu-backed Sidebar Navigation and Navigation Auto use the selected
language, falling back to the target's default-language page when needed. These
links use the target site's canonical origin when the preview request is on
another site's domain, and stay root-relative on the target site's own domains.
Custom menu URLs, the language switcher, public rendering, Dynamic Content's
configured preview and automatic-page routes retain their existing behavior.

The page translation table reports that a page translation record exists. This
is a title/routing record, not evidence of complete or current block/provider
translations. API translation-status fields and fallback behavior are unchanged.

## Page workflow and translation validation

The panel and Content API share page status transition rules. Archiving retains
the last publication date, publishing from another status records a new date,
and leaving review clears the review request timestamp. The Content API accepts
repeated publish and archive requests without changing the publication date.
Publication requires the caller's existing authority and includes draft
page-owned blocks only when explicitly requested.

Page translation writes share site-and-language slug and path checks, SEO field
limits and the requirement that an Open Graph image be an image from Media.
The page settings form validates a new path derived from the slug and retains
the saved path when the slug stays the same. Translation forms submit full
values and apply the existing field permissions. Content API and MCP
translation updates preserve omitted values.


## Shared Publisher Client progress (1.104.3)

The embedded Client 1.2.0 supplies the shared release-detail normalizer, phase reporter contract and external versioned modal asset. CMS binds the reporter to its existing SQL operation and step records; the Client file journal is not used for CMS operations. The modal now lists all reached steps with their durations and explicit recorded failure state; a nullable step-state migration is additive and repeatable. Existing admission, backup restoration with receipt preservation, role/API capability checks and installed-target verification remain authoritative. Structured notes suppress their raw duplicate and repeated summary/group items; detailed procedures remain in the Updates handbook. No public authoring fields, block schemas, rendering contracts or content API permissions change.

From CMS 1.105.15, the embedded Client 1.2.1 progress adapter opens the modal once and keeps the displayed elapsed time continuous across asynchronous server admission, later status samples and read-only rechecks. The compact modal uses the native WebBlocks UI indeterminate progress bar, with the current phase above and elapsed time below; no completion percentage is inferred from steps. Recorded steps and durations remain in the SQL receipts and progress payload. Unknown, unavailable or mismatched installed-version status hides unconfirmed activity; terminal/interrupted monitoring stops the timer. Refreshing a tracked operation adopts its server elapsed time without issuing another update POST. The corrected asset uses a new immutable versioned URL. No persistence, authoring, authorization, update verification or recovery contract changes.

## Unfinished editorial work recovery (1.105.5)

Existing draft and staged pages support recovery of unfinished page settings and page-owned block forms, including locale-specific Rich Text and selected media references. Checkpoints do not save editorial entities, create revisions, change workflow, modify Shared Slots or publish. This original scope excludes new unsaved pages, direct published-page editing, Shared Slot forms, file uploads and credential fields; the additional protected forms from 1.112.0 are defined below. Normal validation and explicit Save remain mandatory.

Overlay close confirmation compares editable form values with their opening state. Recovery session/base metadata and the selected block-editor tab do not count as unsaved content changes; real field changes still require confirmation, and restoring the original values clears the warning.

Recovery headers, ordered scalar form values and typed document nodes are SQL records, independently keyed by owner, site, page, optional block, content locale and editing session. Structured settings text is decomposed into typed nodes rather than a packed JSON checkpoint. Limits are 32 active sessions per user, 512 controls, 256 KiB of decoded field names/values and 4,096 structured nodes per checkpoint. Updates expire after seven days; daily scheduled pruning and `webblocks:editor-recovery:prune` remove expired records and children. Cleared markers prevent delayed requests from recreating discarded or successfully saved checkpoints during their remaining lifecycle.

The recovery card is labelled Recover unsaved changes (localized in every panel language). It reports pending, confirmed or unavailable recovery, then offers Restore, Discard or Continue with saved content. Continuing retains the earlier checkpoint and pauses new checkpoint writes until that checkpoint is restored or discarded. A browser tab lock and a tab-local scalar session pointer separate editing sessions; browser storage contains no form content. Initial network failures are retried, while only the last confirmed values are guaranteed after an interruption. Restore rechecks current account activity, site, operation grants, locale and workflow. Shared ACL locks and post-lock authorization protect checkpoint writes, restores and recovered saves from revoked authority. A fingerprint of saved page identity and its revision snapshot detects changed content. Conflict restoration requires explicit review; normal Save checks the current fingerprint again.

A one-use, one-minute restore intent applies form values only to the authorized editor GET request, without placing them in shared cross-tab session flash. Requests use the existing session/CSRF boundary and private no-store responses. Successful Save clears only the matching form/session in its editorial transaction; failed Save retains recovery. Restored media IDs display current authorized names/previews, including empty selections. Absent dynamic bindings remain literal; incomplete existing bindings are still shown and rejected by the existing validation rules.

From CMS 1.111.4, recovery-enabled page settings and existing page-owned block forms save through the session/CSRF-protected panel update routes without leaving the editor on a failed request. Explicit Save rechecks recovery access, refreshes the current CSRF token, and requires a confirmed checkpoint matching the latest form values. Typing during a pending checkpoint triggers another confirmation before the editorial request; duplicate Save attempts are ignored. Native controls and associated Rich Text surfaces are temporarily disabled only during the editorial request and restored on failure. Validation messages render as inert text; network, timeout, authentication/authorization, server and malformed-response failures retain the form. Sign-in and saved-version checks open in another tab. A lost response may follow a committed save, so the panel asks the operator to inspect the saved version before retrying rather than asserting that nothing was saved. Only an explicit same-origin JSON success receipt redirects. The opt-in `X-WebBlocks-Editor-Save: 1` header and JSON Accept value select that receipt on the existing page/block update routes; ordinary native requests retain redirects. Recovery GET responses include the current session CSRF token and remain private/no-store. Paused recovery requires Restore or Discard before protected Save. These controls add no publication operation or storage schema.

Gallery forms submit an explicit empty collection control before their rows. Validation returns and checkpoint restoration distinguish a deliberately empty gallery from missing input, preserving complete removal, partial selection, metadata and order. Recovery stores the empty collection as an absent array entry; no new persistent setting is introduced.

## Additional protected editorial forms (1.112.0)

New page creation, new page-owned block creation (slot workspace and standalone form), new page translations and existing translation/SEO forms use the same confirmed-checkpoint Save and one-use restore protocol. Existing page settings and existing block recovery retain their draft/staged scope. Additional forms follow their normal current workflow permissions, including already-authorized published-page block/translation operations; this adds no publication authority. Shared Slot/source pages and revision restore candidates, file uploads and credential fields remain excluded. New-page recovery requires page-create access and the site's enabled default locale. Block recovery requires a discoverable published block type, a published page-owned slot and an optional parent belonging to that page/slot. Translation recovery requires translation-update permission and an enabled site locale. SEO fields require the existing SEO permission. Account activity, grants and context are rechecked under shared ACL and ordered user/site/page locks before writes, restore and protected Save.

Headers gain a nullable page reference and typed form-kind, block-type, slot, parent, translation and completed page/block/translation references. No new JSON persistence is introduced. Unfinished new-page values create no page, block, translation or revision. New and existing recovery share the same seven-day lifetime, 32 active sessions, field/node/byte limits, pruning, owner/session uniqueness and relational value storage. Form kinds and every applicable context reference are matched before reading, restoring, clearing or saving; legacy page/block endpoints cannot read additional-form checkpoints. Changing a site's or block's context keeps current typing, stops obsolete listeners and switches recovery intent without accepting late responses from the old context. Until a complete valid context and server fingerprint are confirmed, protected Save remains blocked.

The existing page/block create and translation create/update routes return an explicit same-origin JSON receipt only for opted-in editor Save requests; ordinary native requests keep redirects. The editorial transaction clears only its matching checkpoint and records typed result references. After a lost success response, explicit retry reads the completion marker and opens the authorized saved record without issuing another creation request. Additional typing after such a save remains in the form for review, with a saved-record link. Opening a fresh create form rotates a completed editing intent. Discarded/expired intents cannot create content; cleared markers reject late writes. Successful Save removes recovery values while retaining the bounded completion marker until expiry. Restore tickets remain single-use and request-local; conflict review, CSRF, private no-store responses and current permissions remain mandatory.

## Personal Pages and Media views (1.105.6)

The browser admin supports private named views for Pages and Media only. Each
owner may retain up to 50 views per listing, with unique names of at most 80
characters. Relational view headers, allowlisted scalar filter rows and ordered
column rows persist independently of sessions; no editorial record, revision,
workflow or publication state is changed by view management. User deletion
cascades to the owned views. There is no shared or automatic default view.

Pages retain site scope, search, workflow status, sort and direction. Media
retain folder, search, kind, usage, sort, direction and list/grid mode; its
existing authorized media union remains the scope, without a new site filter.
Applying a view starts at the first page and rechecks active account, ownership,
listing access and any saved site reference. Deleted site/folder references and
unsupported or removed filter/column definitions block results and require
explicit correction or a return to Standard view; they are never silently
dropped to broaden the query. Renaming preserves the saved configuration;
updating explicitly replaces it from the currently applied configuration.

Page optional columns are View (public/preview link), Blocks, status and last
edited. Bulk selection occupies the first column, followed by separate fixed ID and
Title columns. Title links to the same editor and return URL as the edit icon;
Page details remains available through its row action. The optional public/preview
View link appears immediately before the numeric ID inside the ID cell, with its
existing new-tab target, accessible label and visibility preference. ID digits
remain isolated in LTR without reversing the surrounding RTL action order. Older saved views with an optional ID column remain usable;
the fixed ID column is always displayed once.
Media optional columns are preview, folder/kind, usage and updated time.
Optional columns may be hidden or selected once. The other optional columns
follow the chosen order. Selection, row identity and permitted actions remain
fixed and available. Grid cards retain their
standard layout. Native query results, counts, pagination and bulk authorization
remain authoritative. Applied changes show whether they differ from the selected
view, while unapplied form edits require Apply before a view is saved. Clear
Filters and Standard view clear the view selection and custom columns; Pages
retain their existing site-context rules. Pagination, list/grid/folder links,
details and safe return URLs preserve the current view and column context.

Pages and Media expose Personal views through a compact button in the list card
header. The shared native WebBlocks UI modal owns saved view selection, Standard
view, private view creation/rename/update/delete and responsive column controls;
there is no persistent Personal views card above the filters. The modal is closed
by default and reopens for blocked views, saved feedback and form validation
errors. Validation keeps the submitted name in the originating form. Delete uses
the shared native confirmation dialog. Pending filter/column edits still disable
saving unapplied configurations. ID and Title have independent
server-side heading sorting. Blocks, status and last edited also support heading
sorting. Created time and slug are available in Sort by. A personal view can retain any
of these sort choices. Selection, View and actions are not sortable.

The Webadmin top bar opens the active site's public home in a new tab. Without
a single-site context, it lists only sites available to the operator. Panel
presets and accent colors are browser preferences under System Settings →
Panel appearance. Changes apply immediately in the current browser. The site's
Public Theme remains a site-level setting for visitor-facing pages.

## Admin list lookups and bounded page choices

Admin schema, system-membership and permission-site inputs are shared only
within the current request/job and database connection. Account activity and
the active permission catalog are still checked by each authorization call.
Domain database writes, DDL and transaction rollback invalidate these inputs; no
permission decision is retained across requests. Returned site-ID collections
and database domain models are independent copies. Loaded/unsaved domain
relations retain their existing override and active/legacy fallback behavior.

Public rendering also shares host resolution and visitor/system schema inspection
within the current request and connection. Slots and blocks reuse their already
resolved owning page; site resolution remains keyed by normalized host and the
unknown-host fallback policy. Native writes to a configured database cache table
keep these disposable request-local lookups, like a non-database cache backend.
Domain writes, DDL, rollback and the next request still refresh them. Publication,
access checks, translation fallback and visitor-consent semantics are unchanged.

Cacheable content-source reads share a request-local snapshot for each cache store,
source generation, site, page, locale and argument set. Each caller receives an
independent decoded result. Explicit source invalidation refreshes this snapshot;
uncached sources and normal previews keep their live resolution, and access
policies still run before cached data is used. Site-locale discovery, native
installation schema checks and theme style defaults share their matching reads.

MySQL/MariaDB and SQLite table checks share a native table listing explicitly
limited to the current schema and connection/prefix. Missing tables, qualified
names and other drivers retain native existence checks. Installed-plugin and
versioned navigation/page-list availability use the same request-local discovery.
Ordinary data writes discard domain values while retaining table answers; explicit
metadata resets, DDL, unknown SQL, rollback and a new request refresh the schema
snapshot. Long-lived query-cache helpers do not retain availability across requests.
Retired document attributes share request-local column inspection for their table,
also cleared by the existing explicit metadata reset. Enabled site locales
normalize the resolved connection identity and header actions reuse that lookup; loaded relation
overrides remain authoritative.

Page, block, Shared Slot and layout graphs reuse Slot Type definitions within
the request, returning independent model copies and preserving loaded relation
overrides. Render-only style reads omit editor property/option labels, filter
type-specific contexts in SQL and retain the same supported values and generated
CSS. Editor callers still receive the complete labelled catalog. Same-connection
installation seed checks combine native bound EXISTS queries; custom query
callbacks or distinct connections retain separate native checks. Installation
results, authorization decisions, sessions and rate-limit counters are not
cached by these optimizations.

Both the metadata and executable-definition passes of native installed-plugin
registration use the same request-local admission check. Boot admission projects
only the canonical top-level relational setup status and version-health scalars. Only `running` and `failed`
setup status block admission, with native scalar-kind/preserved-text decoding.
Setup details, previous-version state and legacy documents are not hydrated by
this check; their full APIs remain available. Model scopes, retrieved observers,
repository overrides, historical file state and non-native document shapes retain
the full decoding path. Emergency disable/runtime-failure files remain live;
database writes and rollback invalidate status projections. This does not cache
authorization, change plugin activation or extend content-source cache expiry.

Application-reference writes retain native table existence probes so schema
discovery does not prematurely flush bounded restore auxiliary-write batches.

Public page-owned published blocks and compatible Shared Slot assignment blocks
load through one read graph. Settings and metadata decoding use the combined
block collection; media and translation relationships are fetched in batches for
the actual block families, including declared plugin translation rows. Native
block media aliases share their loaded collection while existing overrides stay
authoritative. Shared source ownership, assignment order, draft filtering and
independent translated render clones remain unchanged. Custom global scopes,
retrieved observers or model subclasses retain native source loading. Preview
relations retain the existing complete loading path.

Localized editorial link prefetch reads only translation identities and paths;
it does not hydrate linked page settings. Source lookup retains published-page,
site and system/Shared Slot exclusions, locale fallback, mount, query and fragment
rules. Custom page/translation scopes, retrieved observers and resolver subclasses
retain the full-model path. Projections are request-local and follow the existing
write, rollback and request invalidation; they do not cache access decisions.

Ordinary CMS attributes use native Eloquent access without document/schema
resolution. Only the closed code-owned document field registry selects the
relational paths; cached registry metadata contains no model or database values.
Serialized block settings decode once per unchanged model value. Returned arrays
remain defensive, and clone edits, raw attribute replacement and refresh select
the corresponding current value. No persistent render cache is introduced.

Visitor page views prepare consent, identity, locale and time at the existing
logging call. The HTTP render scope persists the prepared events after rendering
and native session persistence, before the kernel returns its response. This
keeps the native write invalidation after render-time reuse. Direct logger calls
remain immediate; nested scopes flush once and renderer exceptions still flush
prepared events. No worker, scheduler or persistent event queue is introduced.

The Blocks list page filter offers 50 recent/matching accessible pages per
window, plus the currently selected accessible page when outside that window. GET
`page_search` accepts at most 200 characters and searches translated page name,
path, slug or an exact page ID (optionally prefixed with `#`). Apply refreshes
the choices; only selecting `page_id` restricts the block results. Site scope,
selection, search, sort and pagination remain explicit URL state. Choice
pagination uses `page_options_page` independently of the block table's `page`;
out-of-range windows return to the last available window. This is a
read-only native panel form, not an Internal Content API authoring field.
From CMS 1.130.3, the Blocks filter card aligns fields in a responsive grid.
The information button beside Find page options opens localized help in a
WebBlocks UI popover. The search field references the help for assistive
technology.

The Sites index loads export page choices only when the selected site's export
modal is opened, preserving archived defaults and exclusions for source pages
and revision candidates. List deletion availability uses bounded page/block
message references; the selected site's confirmation report and transactional
delete guards remain authoritative. Media list usage is resolved in batches
for visible media, preserving source order, branding precedence and existing
site-read visibility. No new persistence or public content field is introduced.

## Slot block editor

In page slots and Shared Slots, the block table columns are Block type, Summary,
Status, Children and Actions, in that order. Select the summary to open Edit Block.
Rows without a summary show the block type as the edit link in that column. The search field filters
by block ID, type or summary as the editor types. Use the field's clear control
to restore the previous block tree display. The Blocks information button
explains the active content language on hover or focus and opens the same help
on click, tap or keyboard activation.

The page-slot heading uses the selected content translation, then the default
page name or another nonempty translation, with the page ID as a final fallback.
The heading, browser title and current breadcrumb never show empty page-name
parentheses when the default translation is missing.

Page slots and Shared Slots use the same Add Block and Edit Block form
dialog. Its height follows the visible viewport. On narrow screens the main
editor tabs and action labels wrap, with less padding on phones to leave more
room for fields. For long forms, the dialog body scrolls while the close, save
and cancel controls remain visible.

## Private editing preview (1.105.7)

Existing editable draft and staged pages offer an optional adjacent preview on
page settings and existing page-owned block forms, including the slot block
modal. The explicit Refresh preview action overlays only that active supported
form on a detached graph of the saved draft. Native FormRequest normalization,
translation payloads, authorized media selection, PublicPagePresenter and the
public Blade renderer remain authoritative. No editorial row, recovery record,
revision or workflow is saved by rendering; staged identity and the published
source remain unchanged. Published pages must enter the existing staged workflow
first. Recovery checkpoints continue independently under their existing contract.

Session/CSRF protected POST `/webadmin/pages/{page}/editor-preview` checks active
account, current site read and draft-edit grants, page-owned block identity,
editing-locale translation authority and enabled render locale. It rejects Shared
Slot sources, revision candidates, published pages and foreign blocks. Encoded
native controls are transient, limited to 512 controls and 256 KiB; sensitive
keys remain excluded. Missing saved page translations are explicit errors rather
than silent language fallback. Block translations retain native fallback rules;
a form’s editing locale never becomes the selected render locale implicitly.
Responses containing HTML are private,no-store and noindex,nofollow.

The panel identifies page/workflow/block/editing locale, offers site content
languages and 1024 px desktop/390 px phone widths, reports pending and failed
renders and retains the last successful timestamp. It never fetches on typing or
opening; refresh and configured collection pagination are explicit. Aborted or
older requests cannot replace newer results, and validation/network/session
failures retain form values and the editor position. Narrow screens retain the
saved separate-tab preview; it does not contain unsaved form values.

Configured Dynamic Content uses native bindings, query/filter/sort/limit,
pagination and empty/error behavior. Within one editing render, provider results
and failures are memoized in request memory, with at most 64 unique resolutions;
no private result enters a shared cache. Incomplete, unavailable or denied sources
mark the render incomplete without exposing exception details. No provider or
route publication contract changes.

HTML is displayed in an opaque iframe sandbox with a nonce-only script policy.
Authored scripts, embedded frames, navigation and form submission are disabled;
a dedicated external bridge permits only validated native collection-page keys.
The preview is a visual render, not an interactive public application. Existing
gallery/inline child-builder/plugin/Embedded Application forms, new blocks,
file uploads, and changes to block type, slot, parent, order or status require
Save and the saved preview; limitations are explained instead of silently
presenting those edits as current. All new panel copy covers en/de/tr/es/it/fr.

## SQL roles and operation permissions

The panel supports protected built-in Site Admin and Editor compatibility roles and custom SQL roles. A user has one role per assigned site; Super Admin is a separate protected system membership. Custom roles are managed only by active Super Admins through `/webadmin/access/roles`; `/webadmin/access/inspect` displays effective grants for a selected user/site. Role changes use version checks, assigned roles cannot be deleted, and grant/assignment changes are recorded as relational scalar audit rows. The last active Super Admin is guarded under a shared SQL transaction lock in CMS user mutations.

Effective permission inspection groups the active operation catalog by area. GET search matches localized permission names, identifiers and group labels without case or accent sensitivity; the status filter selects all, granted or denied operations. Clearing search/status retains the selected user and site. Filtered-result counts are separate from the selected context's total granted/denied counts, and missing context and empty search results have distinct guidance. Each inspection resolves the active plugin permission declarations once and bulk-loads the selected site role and grants into a local context, including account activity, system membership and active site-delegable plugin declarations with protected-role defaults. It retains no context across inspections or requests; inspection never changes grants or audit history. These remain operation grants, not a resource-, workflow- or token-specific authorization verdict.

Access history supports combined GET filters for user, site, role and action. User matches the actor or affected account; role matches a direct role reference or the previous/new role of a site-assignment change. Choices come from retained audit references, including unavailable deleted entities, rather than current membership. Filters and pagination remain independent from the role list; clearing one list preserves the other list's context. Filtered empty results have separate guidance. History remains read-only and restricted to active Super Admins. Account activation/deactivation and system-role transitions use distinct `user.activity.changed` and `user.system_role.changed` events with relational scalar before/after states; unchanged states emit no transition event. Values and event labels are translated in all six panel languages. The existing `user.access.saved` summary remains available, now with its previous system-role value. Creation uses an absent previous state. Existing last-administrator safeguards and operation authorization remain in force.

Role saves retain existing grants for disabled plugins, using declared site-delegable permission metadata and the disabled plugin’s own permission prefix when its PHP provider is not loaded. Dormant grants are not executable, newly grantable or copied into new roles; re-enabling the same declaration restores its retained access, and active grants can be explicitly removed. Effective plugin permission inspection uses the plugin resolver's site-context decision, including protected-role compatibility defaults, rather than SQL grants alone. Inactive users and other sites retain their actual denied results.

The operation catalog covers panel access, page read/create/draft and live editing, review, publish, unpublish, archive and deletion, translations, SEO, versions, media, navigation, Shared Slots, messages, moderation, reports, site settings, content sources, automatic pages and personal token management. Grants are positive and site-scoped; ungranted operations are denied. Publishing does not imply unpublishing or deletion, and deleting a published page additionally requires `cms.pages.delete-published`. Source access policies, resource relationships and valid workflow states remain required. Role inheritance, direct user grants and page/locale exceptions are not supported.

CMS user deletion rechecks current administrator authority, or account activity for self-deletion, after acquiring the shared ACL lock. Dashboard shortcuts, page creation site choices and page deletion controls reflect current operation grants; read-only page settings are disabled. User role forms retain actual site assignments even when the assigned role has no panel grant, and retain submitted site selections after validation errors. Role deletion uses the shared WebBlocks modal runtime, including keyboard dismissal.

Role forms preserve explicitly cleared permission selections after validation errors; invalid input cannot silently restore the role's previous grants in the rendered form.

Session routes and personal API requests use the shared CMS resource policy. Personal token capabilities and allowed sites remain upper bounds on current user grants; the existing capability names and wire shapes remain unchanged. Existing built-in users retain historical transport-specific grants through protected SQL compatibility permissions; these are not editable or copied into custom roles. Existing Editor page deletion, published-to-draft transitions and protected-role media access are retained. Custom media assignments additionally require operation authority over every known affected site, and usage details are filtered to readable sites. System tokens retain their existing independent checks, and CMS Super Admin does not bypass host application Gates.

Coarse personal API capabilities can be admitted by any supported native operation they transport. Each request still checks its exact operation and site; for example, a create-only role can use `content.apply` to create a draft without gaining draft replacement, and an archive-only role can use the `content.publish` transport capability without gaining page publication. Composite apply requests select their operation from the plan mode and recheck the normalized plan before writes.

Plugins may explicitly declare a permission site-delegable with `PluginPermission::siteDelegable()` or manifest `scope: "site", delegable: true`. Only active declared site-delegable permissions appear in custom role forms; existing declared role defaults are resolved against protected SQL site-role assignments. Permission middleware scopes the request to granted sites and checks supplied site/resource contexts. Plugin implementations must use the site scope for their own queries and operations. Disabled and unknown declarations grant no access. Public membership/page access remains separate from panel roles.


## Block authoring settings schemas (1.105.9)

`BlockSettingsSchema` owns authoring rules independently of `SettingDefinitions` SQL storage types. The additive `authoring_settings_schema` object has `revision`, `mode`, `unknown_fields`, and `fields`. Each field exposes its type, rule, optional enum/range/text constraints, null/empty clearing semantics, omitted-field update preservation, and separate admin/create/patch write decisions. Creation still applies existing composition defaults (Columns plain, Split stack); schema discovery does not write defaults. Legacy catalog rows remain unpublished and HTML remains human-only.

Invalid supplied enums, booleans, integer ranges, text lengths, object shapes and unsupported fields fail before persistence. Values are not silently clamped or truncated. Supported numeric form strings and booleans normalize through common rules. Link List default choices index/joined/square clear the corresponding override. Declared compatibility aliases normalize Slider fade to slide and Gallery masonary to masonry. Existing domain helpers continue validating active icons, media/MIME ownership, registered applications and application-specific settings, content-source access and collection/template scope. Schema metadata alone grants no capability and performs no provider query. Contact-form submit_label, success_message and consent_label compatibility inputs in settings remain creation aliases consumed by the translation writer; PATCH uses translations instead. Media transport aliases remain creation inputs consumed by the media normalizer; block PATCH uses top-level relation fields instead. `mobile_media_id` is exclusively a top-level relation field and is rejected inside settings, so it cannot become an undeclared stored core setting.

Omitted settings do not trigger cleanup. Historical unknown settings, malformed old scalar values, nulls, empty values, ordered duplicate lists and nested plugin/provider extensions retain their independent relational/revision representation. An unchanged historical field may accompany an update only after exact comparison with server-owned current values. New blocks and full slot replacements cannot claim that exception. Trusted cloning, staging, imports and revision restoration retain their existing lossless paths and authorization checks.

Plugins may opt in with `PluginBlockTypeDefinition::settingsSchema()` or a manifest block's `settings_schema`, using scalar rules `['bool']`, `['int', min, max]`, `['text', maxLength]`, or `['enum', values]`. No method is added to the existing extension interface. A plugin without a schema remains `legacy_plugin` with plugin-owned settings. Invalid declarations report `invalid_plugin_schema` and refuse that block's schema writes without crashing other blocks. Plugin schemas cannot replace a core slug's authoring rules. Translated plugin fields remain separate locale content; optional content bindings/collections retain the existing domain validation.

The block editor submits declared plugin translations under `plugin_settings`. A save writes those fields to the selected locale's translation rows. An explicitly empty field clears its stored translation, and an omitted field keeps its saved value. The canonical plugin settings contain only shared settings.

`webblocks:blocks:audit-settings` produces a read-only JSON compatibility report (default at most 100 reported blocks, `--limit` up to 1000). It reports block identities, field paths and codes without values, does not repair content or resolve external providers, and exits 1 when incompatible settings exist. This is a scalar-schema report, not a live application/provider health check. Existing schema-less plugins are counted separately. Newly changed declared settings are limited to 128 fields, 256 KiB, 32 nested levels and 4096 nodes; historical unchanged data and schema-less plugin behavior remain compatible.

The additive update declares `sort_order`, `show_approved`, `show_author_name`, and `store_submissions` in typed SQL storage and rebinds applicable old documents without casting their values. Unsupported historical shapes remain typed structure nodes. Re-running the migration is safe; rollback retains these columns to avoid data loss. No content is published or rewritten to insert defaults.


## Hosting storage and scheduled maintenance

Panel Dashboard and Backups GETs read the last completed maintenance
report without parsing backup SQL or starting background work on a synchronous
queue. A cold or unavailable cache is explicitly unverified; a report older than
five minutes or invalidated by CMS mutations is labeled stale with its original
measurement time. The transient cache retains the last report for at most seven
days. Settings remain editable before a report is available. No report cache
can authorize deletion or restore.

`system:reports:refresh` is optionally scheduled every five minutes through the
common job worker and shares a refresh lease with the explicit storage and
maintenance report action on System Health. It validates at most
eight previously unverified or changed recovery-floor archives per invocation,
then publishes the shared retention/storage report and Dashboard health summary.
Installations without a running scheduler can use System Health → Refresh storage
and maintenance reports;
ordinary panel requests never fall back to a synchronous full scan. Cache write
failure does not recompute a completed health snapshot.

Typed SQL backup validation provenance records the backup ID, filesystem
signature, compressed archive SHA-256, validator version, status and timestamp.
Backup creation/upload records validation outside list requests; existing
archives are backfilled in bounded batches. Unknown validation withholds cleanup
eligibility in the panel report. This provenance is an optimization for reports,
not a replacement for full current archive inspection under the cleanup lease
or before restore. A cached file signature is not proof against malicious file
replacement. The existing explicit API/CLI cleanup previews still perform fresh
validation; their plan adds a `validation_pending` count (zero for full checks).
Missing provenance schema never triggers heavy list-request fallback. Fresh and
package-update migrations create it idempotently, and restore maintenance repairs
it after restoring an older database. Public uploads and variants are partitioned
in one filesystem traversal in the physical usage report.

`GET /webadmin/api/system/cleanup` retains read-only `storage_report` diagnostics with `measured_at` and physical category `files`, `bytes` and `status` (`available`, `missing`, `partial`, `unavailable`). The panel Cleanup form does not load or display these reports. System Health remains the explicit report-refresh entry point. Measurements exclude paths, log contents and credentials; logical revision bytes are separate from physical storage and hosting quota.

Legacy explicit API/CLI cleanup retains its result shape, rechecks eligibility and records actual removed counts/bytes and bounded failure codes. Report refresh submissions targeting retired Cleanup tabs return to System Health. Legacy panel cleanup posts retain a compact success/warning count summary without restoring the removed action controls. It uses the common count policy for backup/revision history. Cleanup's panel no longer has reports, tabs, clocks, automation toggles, age rules or manual cleanup buttons.
Temporary-workspace cleanup verifies its saved heartbeat and execution-lease
ownership even when a database-cache upsert reports no changed rows. A repeated
heartbeat in the same second is not itself a cleanup failure; missing or
unreadable heartbeats and lost execution leases still prevent deletion.

Legacy maintenance settings fields remain accepted for older clients. Saved age, backup budget, per-record protection/expiration and automatic retention switches are no longer retention authorities. Legacy count fields update the common count; when several category counts arrive together the largest supplied value becomes the common value. Existing read, settings-write, delete and system-panel permissions remain separate.

The job registry no longer registers `backups-cleanup`, `cleanup-asset-revisions`, `cleanup-page-revisions` or `cleanup-shared-slot-revisions`. Old enabled preferences cannot resurrect these schedules; historical job records remain data. Old `--scheduled` retention invocations do no work, including backup `--force --scheduled`. Visitor, editor-recovery, reporting and other unrelated jobs keep their own policies. Retention needs no cron, HTTP runner, queue daemon or Redis.

From 1.169.1, temporary workspaces and obsolete media variants are runtime-owned housekeeping,
not configurable retention jobs. Normal backup, restore and update operations
still remove their own scratch data on completion or catchable failure. A
terminating HTTP middleware advances housekeeping after successful CMS panel/API
writes through explicitly recognized mutation actions, excluding job controls,
cleanup, health/report operations and read-only POST previews or inspections. GET/HEAD,
failed responses and host-owned routes never trigger it. No cron, daemon, Redis
or enabled HTTP automation token is needed for this path. Without application
execution, abandoned files wait for the next eligible write or existing scheduler.
The minutely common worker can advance the same two web-compatible system jobs.
They use existing SQL job admissions, step leases, cursors and attempts; they are
excluded from configurable job catalogues and scheduler-readiness requirements.
Plugin job registrations cannot claim runtime-owned system status.
Legacy saved off switches cannot disable them. No new persistence schema, plugin,
UI pin or process launcher is introduced.

HTTP housekeeping is throttled to one step per category per minute. A step
examines at most 25 top-level scratch entries and processes at most one known
workspace, or processes at most 25 media owners. SQL cursors resume subsequent
steps; native traversal/deletion within one workspace or media owner remains an
indivisible filesystem operation and may exceed the inter-owner time budget.
Completed system runs are pruned to a bounded recent history on this path.
Workspaces use a fixed 24-hour minimum age for every nested entry. Obsolete
variants also have a fixed 24-hour grace period, share the renderer's generation
lock, re-read the current media owner and preserve current fingerprints and
originals. Local symlinked variant namespaces are refused. Three consecutive
failed system runs produce a System Health warning linked to read-only job
history; successful routine housekeeping needs no panel action. Busy owners
retain their cursor for a later step.

The compatibility cleanup API still reads `temporary_workspace_hours` as 24 and
reports both runtime-owned categories as effectively automatic. PUT accepts but
ignores the old temporary age and those two automatic flags; the age is no longer
required. OpenAPI lists configurable and runtime-owned categories separately.
Existing category-specific panel/API/CLI operations remain available; scheduled
variant cleanup also observes the automatic grace period. Manual combined cleanup
covers only backups and asset/page/Shared Slot revision history.

Latest execution summaries are bounded to one SQL row per maintenance category,
with manual/scheduled source, timestamps, candidate/deleted counts and bytes,
failure count and last successful completion. Missing summary schema blocks
execution; fresh and package-update migrations install it idempotently. A
running summary older than the execution lock lifecycle is presented as
interrupted without mutating state. Dry-run and overview reads do not write
summaries. Partial variant deletion credits only bytes from successfully removed
directories. Current fingerprints and original media remain protected. Temporary
cleanup selects timestamp/UUID update runs and timestamp/random backup/restore
scratch runs under the known `app/temp/system-backups` and
`app/temp/system-backup-restores` roots. The age threshold covers every nested
entry. Installation identity, unknown run names, updater recovery-backup folders,
symlinked trees/ancestors and roots overlapping backup or public-upload storage
are retained. Stale running/pending update history alone does not block cleanup;
fresh admission/heartbeat evidence, queued operator jobs, held update locks and
process-held backup/restore leases remain protective. Old running/pending backup
or restore metadata alone is not a permanent scratch-file hold: records older
than the fixed safety interval are ignored only while real operation leases are
held by cleanup. Backup/restore records and archives are never changed by this
recovery. Recent or undated records remain protective. Cleanup holds a live update
lease and the process-held backup lease while rechecking tree identity and age
before deletion, without changing update history or manufacturing progress.
An unverified heartbeat cache write stops cleanup; integer and numeric-string
cache representations are both supported.
Flat abandoned catalog downloads use nonblocking exclusive file locks, while
installation holds a shared lease. Other files, transfer archives and application
logs are not added to automatic deletion. Physical measurements may therefore
include retained files with no cleanup candidate.

New system backup ZIP archives omit the reserved generated-cache namespace
`media/transforms/` from uploads. The immutable version-one manifest records
`excluded_upload_paths: ["media/transforms/"]`; database, original uploads,
unrelated public files and site public files retain their existing restoration
contract. Variants regenerate on renderer demand with codec failure falling
back to the original. Existing version-one and legacy manifests remain
restorable, including archived variants when present. Unique archive names
prevent same-second safety backups from overwriting restore sources. Archive
resolution supports a configured symlinked disk root while rejecting relative
traversal, internal symlink escapes and absolute paths outside the disk.

New backup ZIPs write `database/database.sql` with DEFLATE level 6. The SQL
entry, original uploads, site files and version-one manifest retain the same
paths and restore contract.

The operational log on Backup Details records elapsed milliseconds for MySQL or
MariaDB dump execution, raw SQL validation, file scanning and ZIP entry
registration, ZIP writing, and final archive validation when that check runs.
From CMS 1.149.5, final validation also logs separate durations for archive
contents and SQL validation (including manifest and entry checks) and the whole
ZIP SHA-256 calculation. The final validation total remains inclusive of these
substages and provenance recording; do not add it to the substage durations. A
previously inspected archive does not repeat or log that inspection. Unreached
stages are not logged, and failure timings remain available. No additional SQL
read or hash pass is introduced. SQLite records its SQL export time. The log
includes measured stages reached during a failed backup. A new backup stays running until the ZIP has passed
final validation. Its saved duration includes validation. Restoring such an
archive completes its matching source record in the restored database after
inspection. Existing archives retain their original logs and remain restorable.
Uploaded archives are registered as completed after inspection and checksum
validation also finish.

The panel starts a manual backup with an authorized POST and redirects to the
saved record. On hosts that allow a separate PHP CLI process, the worker
finishes even when the browser leaves. The details page only reads progress.
The worker shares the backup operations lease with restore, cleanup and the
other backup entry points. Panel launch failures and interrupted runs never
publish an unverified archive as completed. An explicit maintenance report
refresh reconciles interrupted records, including older prematurely completed
rows whose archives are missing.

### Backup lifecycle and Cleanup workspace

All completed system backup types share one maximum: manual, uploaded, pre-update, content-apply and restore-safety archives. A successfully validated new archive triggers retention after the outermost backup/restore operation has finished, while holding the existing process-held filesystem lease. Failed creation never prunes old healthy archives. Deferred deletion keeps a restore source available until extraction/import and safety-record preservation finish, even with n=1. Just-completed archive paths take precedence over timestamp/ID ties, including reserved panel jobs and row IDs replaced by restoration. SQLite restoration restores the connection's foreign-key enforcement state before retention deletes source records. A failed panel restore returns to the backup list if its source was retired or its table is unavailable, retaining restore-failure feedback rather than redirecting to a deleted record.

Retention keeps up to n newest usable archives. Corrupt/missing archives and duplicate references cannot displace distinct usable recovery points. Existing `is_protected`, `retention_mode` and `expires_at` SQL columns and request fields remain for interoperability; effective values are false, policy and null. They no longer opt an archive out of deletion. Missing retention/summary schema fails closed. Running operations remain ineligible. Creation, upload, restore and deletion share the same operation lease; shared filesystems must support advisory file locks. A retained reference preserves its physical file while excess alias rows may be removed.

Unregistered disk files are measured but never selected by count retention. The retired budget cannot cause extra deletion. `reason_summary` retains record/file/byte diagnostics, accounts for physical files once and exposes unknown/partial totals honestly. Preview reads do not create directories, acquire a lease or write execution history. Execution re-evaluates the plan under the lease, credits only bytes actually removed and records partial deletion failure without marking the new archive failed. A later successful backup retries excess records; technical failure remains in maintenance health/logs.

`PUT /webadmin/api/system/backup-cleanup` accepts `backup_count` (1–1000). `PUT /webadmin/api/system/cleanup` accepts `revision_count` (1–1000). GET policies expose the effective count and `trigger` (`creation` or `capture`); `effective_automatic` continues to mean scheduled execution and is false for retired retention jobs. The old settings payloads remain accepted. Multiple legacy counts map to their largest provided value. Saving any count waits for the next successful creation/capture. Per-backup GET/PUT retention endpoints retain authorization and validation but cannot restore protection, indefinite retention or individual expiry. Backup/archive formats and read/write/delete capability boundaries remain unchanged.

Cleanup displays two labeled native number inputs and one Save action, with inline validation, retained old input and persistent success feedback in all six bundled languages. Backups retains creation, upload, download, restore and explicit deletion, with a concise common-count link to Cleanup. The create confirmation has no retention choices; details have no per-record retention form. System Settings no longer duplicates the asset-history count. Named WebBlocks UI cards replace fieldset/legend and the existing UI pin is unchanged.

### Retention tables and scheduler setup (1.105.25)

The former retention tables and schedule controls are superseded by the two-count form above. Independent job setup remains available for features that require a timer.

GET `/webadmin/system/scheduler` retains the existing System Health policy
(active account with system access) and redirects to `/webadmin/jobs?tab=automation`.
The destination has the same Jobs and automation title as its navigation item.
Automatic execution shows installation-specific, shell-quoted CLI/hosting
commands; cron percent characters are escaped for the hosting command. A
configured CLI PHP path can be supplied with
`WEBBLOCKS_CMS_SCHEDULER_PHP_BINARY`. Web requests neither inspect private crontabs
nor execute OS setup. Cleanup and System Health link to this workspace; Updates
does not show a generic scheduler or cleanup-policy notice.

`webblocks:scheduler:setup` defaults to read-only inspection. `--install`
requires interactive confirmation, or explicit `--yes` after external scheduler
review (`--json` never prompts). Installation is limited to a supported Unix
application account owning artisan, with readable application and writable
runtime directories; root and other accounts are refused. A recent heartbeat,
readable external definition, existing exact entry, ambiguous scheduler entry,
unsupported shell or unavailable crontab prevents appending a duplicate. Unknown
cron access failures are not treated as an empty crontab. Unreadable hosting or
system definitions still require operator review; no universal discovery is
claimed.

Setup holds a cache lock, rechecks context and current crontab, preserves its
existing bytes and appends one marked every-minute entry. Concurrent changes
observed before write abort installation. Read-back failure is explicit and
never triggers a blind rollback over another writer. Raw cron contents and
errors are never rendered or logged. The OS crontab remains host-owned; no new
CMS persistence is introduced. Installing an entry is not execution evidence:
only the actual scheduled heartbeat verifies scheduler activity. Updates never
silently install OS tasks or enable destructive cleanup categories.

### Update progress copy and activity visibility (1.105.26)

From CMS 1.130.4, a temporary status request failure keeps the last confirmed
phase and elapsed timer visible. After 15 seconds of continuous status request
failures, the modal displays a reconnecting message while it continues polling
the same operation. A valid status response clears the warning. Operation
admission, terminal result verification, authorization and recovery are unchanged.

The CMS progress payload uses one label resolver for the current phase and
recorded steps: product translation, shared Client translation, then a readable
CMS fallback. All current engine phases have product labels in six panel
languages. Missing or future phase translations never expose a translation key
in the phase heading. Operation identity, elapsed time, terminal-state and
installed-version verification remain unchanged.

The product-owned dialog uses a neutral title with the final target version.
A plan with multiple version transitions displays the current step number,
total steps, and the source and destination versions for that step. The
progress payload returns no display label for a single transition. The activity
group contains the current phase, native indeterminate progressbar and waiting advice;
the existing Client visibility contract hides the whole group on unconfirmed,
interrupted or terminal results. Elapsed time and the recorded result remain
outside that group. Failed and restored results stay available with the
update-history link.

The System updates screen can hide the progress dialog while the detached
worker continues. A backdrop click keeps the dialog open. Hide and Escape
return focus to Show status. The screen follows the same server-issued
operation UUID and offers Show status in place of the update form. Returning
to the screen first uses the active SQL receipt, then a remembered UUID
from the tab for an exact read. If admission is unconfirmed, a read-only
lookup can find the active receipt. Status requests never submit the update
again. When the tracked operation reports success without warnings and its
installed and target versions match, the browser returns directly to a fresh
System updates screen, whether the dialog is open or hidden. The server
verifies the exact completed operation against the installed version and shows
a success message alongside the refreshed card and update history. Warnings
and failures stay available for review in the dialog and on the page.

### Large staged content-plan writes (1.105.28)

The existing HTTP content-plan modes and publication capabilities remain unchanged.
Staging and promotion reuse copied block models and known translation relationships;
translation locale validation and model hooks still run. Unchanged root copies are
not saved twice. Parent and collection-template references are remapped after every
copy has an identity. Promotion loads and locks each selected source slot's block
tree once, then deletes descendants before their parents within that page/slot.

Ordinary model writes retain the request's relational schema-discovery cache;
package schema migration and database restore paths still invalidate it explicitly.
New relational documents skip deletion of nonexistent children. Existing documents
retain their identity and replace prior typed rows/nodes under the normal owner
transaction. Complete independent revision snapshots, SQL authority, legacy value
shapes, API wire formats and public rendering are preserved. No new persistence,
background publication job, SSH requirement or hosting configuration is introduced.
The existing API search-refresh middleware continues to coalesce index work.

## Bounded measurement presentation

CMS 1.118.0 bundles WebBlocks UI 2.34.0, including native accordion/collapse,
UI-owned disclosure chevrons, corrected modal/drawer focus containment, inactive
slider focus protection and native `meter.wb-meter`
for bounded measurements such as a poll choice percentage. Plugins render valid
`min`, `max` and `value` attributes, accessible names and visible localized values;
UI supplies themed native track/fill styling without JavaScript or inline CSS.
This adds no core block type, editor field, stored setting, permission or API.
UI assets remain versioned and bundled with the package for offline rendering.

CMS 1.129.2 bundles WebBlocks UI 2.34.1. The shared table style removes the
inner border from both header and data cells in the final row. Dividers
between table sections span the full row. The Notes modal and other CMS
summary tables retain their semantic row headings.

CMS 1.130.0 bundles WebBlocks UI 2.35.0. Consumers can opt in to browser-native
dialog roots for modals, drawers and the command palette, the Popover API for
dropdowns and popovers, and `details`/`summary` for navigation groups. The
existing WebBlocks UI component APIs also support these forms of markup.

CMS 1.130.5 bundles WebBlocks UI 2.35.1. Dropdown row highlights stay within
the rounded menu, and the active tab underline shares the tab strip baseline.

From CMS 1.130.1, the Webadmin sidebar groups use native details and summary
elements. The group containing the current page renders open on the server,
and its active link retains aria-current. Each group can be toggled by keyboard
without JavaScript.

From CMS 1.130.2, the shared Webadmin list pagination removes the outer frame
around the navigation with `wb-border-0`. Individual controls keep their
borders and keyboard focus styles. Page and Shared Slot version histories use
the same list footer.

## Visitor report traffic and referrer classification

Visitor Reports labels the existing `human_page_views` metric and `traffic=human`
filter as traffic **not identified as bot**. It includes false or absent bot
flags, including unrecognized automation. **Recognized bots** means a configured
user-agent pattern matched, without verifying the sender's identity. Summary,
traffic and device labels use the panel translation catalogs. The existing
metric keys, traffic filter values, bot rules, consent and retention remain
unchanged; neither group is a verified count of people.

Referrer logging validates supported URL/host syntax before extracting a host.
It stores only the host for valid metadata; nonempty invalid metadata gets
`referrer_type=invalid` with null `referrer` and `referrer_host`. Absent metadata
remains `direct`. Report reads validate both modern host fields and historical
referrer-only rows, grouping invalid values as **Invalid referrer** in the source
table and page details without rewriting historical records. View totals and
small-group privacy rules remain intact. A schema without `referrer_type`
cannot retain the invalid/absent distinction for new discarded metadata.
Referrers are client-supplied; this classification establishes neither source
authenticity nor an attack. It adds no raw IP, user-agent or query telemetry.

## Site cookie and privacy management

The sidebar has a Cookies and Privacy group with General Settings, Services and Languages and Texts. It remains accessible to permitted operators when consent is disabled. Settings are site-scoped, independent of Visitor Reports, and stored in `wbcms_consent_settings`, `wbcms_consent_services`, `wbcms_consent_translations` and `wbcms_consent_cookies`. General fields are `enabled`, `lifetime_days` (1–730), `privacy_url` (safe site path or HTTPS URL) and `position` (bottom/top). Existing installations inherit their former effective consent-banner setting once; subsequent site settings are independent. The former System Settings privacy panel links to the site workspace instead of displaying an ineffective global toggle. New sites default to enabled, without prompting when there are no optional services in use.

Each admin screen uses the shared listing filter inside a filter card followed by a list card. Site is a filter on all three screens; Language shares that form on Languages and Texts. General Settings lists individual setting/value rows. Languages and Texts groups the notice title/body, preference-window title/body and each service's name/description into one row per pair. Each group shows its effective values and default, partly customized or customized status according to overrides in the selected language. Row actions use accessible icons: edit for writers and view for readers. A setting or text pair opens in a native `wb-modal` editor, with shared Save/Cancel actions and dirty-close protection. Both text fields retain their existing independent storage keys and can be cleared separately to restore defaults. Saving a group preserves unrelated values; older field-level editor links open the matching group. Site/language context and invalid input are retained through validation, close links and successful saves. Service editing retains its Information, Script URL and Cookies tabs. Preview and Add service belong to list-card headers. API fields, capabilities and SQL storage are unchanged by this presentation.

Ready-made provider handles are `cms-analytics`, `youtube`, `google-maps` and `vimeo`. They have code-owned defaults; site overrides and custom services are relational records. Categories are necessary, preferences, analytics, marketing and external. Used, enabled services determine the public modal; unused providers do not create empty categories. CMS measurement is used only when reports are enabled. Basic visitor counts retain their existing behavior. Published known-provider Video and External Content blocks are consent-managed. YouTube uses privacy-enhanced embeds. Local uploaded video remains native video.

The service write contract includes `provider`, `name`, `description`, `category`, `enabled`, `privacy_url`, `script_url` and `cookies` (name/path/duration rows). Handles match `[a-z][a-z0-9-]{0,39}`. A site has at most 16 persisted overrides/custom services, with at most 20 described cookies per service. Script sources must be HTTPS and may only be assigned to custom services. Changing executable sources, changing an executable service's enabled/category values, declaring a service necessary or deleting an executable service requires separate source authority. Reserved session/CSRF/consent cookies cannot be declared for removal. Executable service source changes require a new service revision. Removing a ready-made service keeps a disabled override rather than silently restoring its enabled default.

Internal API operations: `GET /sites/{site}/consent` requires `consent.read`; `PATCH /sites/{site}/consent`, `PUT`/`DELETE /sites/{site}/consent/services/{service}` and `PUT /sites/{site}/consent/texts` require `consent.write`. Source authority additionally requires `consent.code.write`, which is system-token-only and not delegated to personal tokens; session source authority requires a Super admin. Both transports enforce site scope. Panel permissions are `cms.consent.read` and `cms.consent.update`, independently grantable. Text writes accept an enabled site `locale` and a `texts` map: title/body/preferences_title/preferences_body plus service.{handle}.name/description. Blank values clear overrides; source defaults provide six languages and the normal default-language fallback. Admin and private render previews use the real markup but never store choices or load managed external sources.

The public authenticated cookie stores a compact, expiring site/service-revision decision protocol, not configuration or a server persistence document. It is HttpOnly, SameSite=Lax and Secure on HTTPS; browser code receives the current state in escaped page data. No localStorage is required. An older analytics-only consent cookie can authorize only the existing CMS measurement and cannot grant any new service. Service revisions prevent a prior accept-all from authorizing a replacement or changed service. Consent-bearing HTML is private/no-store and varies on Cookie.

The CMS-owned `WebBlocksCmsConsent` browser API exposes open/get/has/set. `#cookie-settings` and the existing preference-center open trigger remain supported. The preference center exists hidden whenever the feature is enabled and never automatically opens after a stored decision. Opening or closing unsaved edits does not save, emit a change or make a sync request. Saving posts status/services/revisions to `/privacy-consent/sites/{site}`; the endpoint resolves the current host's site and refuses foreign/disabled sites and stale grants. A failed save grants nothing new. Successful writes emit the existing `wb:cookie-consent:change` category aggregate with additional service choices. The old `/privacy-consent/sync` endpoint remains compatible.

One-time embed permission is memory-only and limited to that content instance. Persistent changes discard one-time grants; withdrawal removes managed frames, clears declared first-party cookies where possible and reloads after an executed managed script is revoked. Third-party cookies and arbitrary already-running scripts cannot be universally erased. Raw custom head HTML, site JS, unregistered plugin code and tag-manager descendants require explicit integration; a visible switch is not automatic control of every external resource.

Trusted host/plugin providers may register a consent definition through `ConsentIntegrations::register`. Plugin registrations supply their owning plugin handle; disabled or unavailable plugins are excluded. Definitions include a stable version/category/source fingerprint; site overrides still take precedence and cannot replace compiled executable sources. Server integrations can call `ConsentState::allows`; browser integrations use `WebBlocksCmsConsent.has` and the consent-change event. No external CMP, SaaS, runtime dependency or automatic remote cookie scanner is introduced.

### System discovery and reusable preference destinations (1.108.0)

The Block Types picker orders Common, Layout, Content, Navigation, System, Advanced and All. System filters the already-eligible catalog by is_system, independent of the functional category. System utilities remain discoverable in their Content/Navigation groups and All. Both native core and enabled plugin system flags are supported; parent restrictions and visibility filtering remain in force. Cards show their localized System badge and retain the functional category badge where applicable. Search still covers the entire eligible catalog.

Navigation items accept link_type=cookie_settings through the panel, navigation API and content plans. They need no authored URL, page reference or label; absent labels use the localized consent-settings label, and ordinary authored/localized label overrides remain supported. The destination is generated at render time, opens in the same tab and disappears from public menus while consent is disabled. Supplying a custom URL, page destination or new-tab target for this type is refused. Existing link types and menu translation contracts are unchanged.

Generated preference destinations use `#cookie-settings` on the current page. Initial fragments and hash changes open the existing center, including after a stored choice. Former direct preference URLs redirect to the localized home with that fragment. Opening, closing and navigating never grant consent. The browser payload includes the fragment destination without exposing cookie values. Ordinary page visits still never auto-open the preference modal. Preference-link detection matches the fragment as well as the path so ordinary links to the current page are not intercepted.


## Page and language SEO check (1.111.0)

Page management adds **SEO check** immediately after Overview. Existing translation rows and the translation editor's SEO card link to this tab with that content language selected. Opening the tab is passive. Run check/Run again explicitly inspects the saved page in one enabled site language with an existing page translation; omission uses the site default. Missing, disabled, malformed and untranslated language selections are rejected rather than silently falling back. Unsaved forms are excluded. Native block translation fallback remains the renderer's existing behavior; this is not a translation-completeness report.

The panel and `GET /webadmin/api/pages/{page}/seo-check?locale=en` use one report service. The API requires `content.read`, and session/personal-token access retains `cms.pages.read` and site boundaries; scoped system tokens also retain their declared site scope. Shared Slot source pages and revision restore candidates cannot be checked. Neither a publication capability nor an editable workflow state is required to read a report.

Reports identify page/site, content language, workflow status, public URL, check time, CMS version and `source=saved_preview`. Saved page-owned draft blocks and published shared content are included. Rendering uses the native localized presenter in a separate request context; preview banners and forced preview noindex markup are excluded from findings. `publication_blocked` is always false. The individual report is not stored; no content/revision/workflow write is performed, and checking has no effect on publication controls. The separate site audit below stores disposable evidence.

`technical` and `editorial` arrays contain stable `code`, `target`, `count` and localized `message` fields. Technical findings cover missing/duplicate document titles, missing/duplicate/invalid absolute HTTP(S) canonical links, document-language mismatch, duplicate meta descriptions and element IDs, and missing alt attributes on main-content images. Empty alt attributes remain valid for decorative images. Editorial suggestions cover absent meta descriptions, noindex meta directives requiring intent review, absent/multiple main H1s, skipped heading levels, missing positive image dimensions and empty main content. Main-content checks require a main landmark, ignore hidden/script/navigation content and accept headings inside editorial headers. They are guidance, not search-ranking guarantees or mandatory SEO scores.

`not_checked` lists explicit scope limits and unavailable evidence. `inspection_status` is `complete`, `partial` or `unavailable` for the supported rendered-HTML checks; it does not certify live delivery or indexability. Template/provider failure or fallback does not become a clean result. Provider issues retain the existing bounded private-preview resolution contract. HTML inspection requires DOM support and accepts at most 2 MiB and 20,000 elements. No link-target crawling, browser script/iframe execution, structured-data validation, cross-page duplicate comparison, performance measurement, live HTTP/redirect/authentication check, robots.txt/sitemap verification or search-engine indexing check is performed. Provider-backed blocks may resolve their configured providers during this explicit render. Exceptions never enter the report. Check responses are private/no-store and noindex; opening the tab and requesting a report never publish a page.


## Saved-content SEO workspace (1.114.0)

The page/language check adds `metadata` with rendered title/description and translation/site-fallback provenance, `source_version`, `stale`, bounded `examples`, and editing `action` targets. Examples identify the affected rendered block or metadata source where known, with up to five examples per finding. Block targets open the correct page slot or Shared Slot editor with the selected content language; metadata targets open the corresponding translation field. Custom site-head evidence links to Site settings → Head. Evidence is escaped as text. Private, nonce-bound rendering markers identify blocks and navigation items without changing normal public output. Metadata and content saves remain normal editor/API operations; rechecking reads their saved output. The passive `GET /pages/{page}/seo-check/freshness?locale=en&source_version=...` endpoint has the same `content.read` and page/site authorization as the report. The panel checks freshness while visible; unavailable checks do not assert freshness.

Sites → site → SEO provides an explicit saved-content site audit. The page SEO tab also links to this workspace for users with the required source-read permissions, including readers without site-settings access; controllers supply link visibility through the shared policy. Opening or filtering is passive. `GET /webadmin/api/sites/{site}/seo-audits` reads the same report as the panel; POST requests work and returns 202 without inspecting pages in the web request. `POST /sites/{site}/seo-audits/{seoAudit}/{action}` accepts `pause`, `resume` and `retry`; invalid transitions return 409 and foreign audit/site bindings return 404. All API operations require `content.read`; they store inspection evidence, never change content. Session and personal-token operations require current `cms.pages.read`, `cms.navigation.read` and `cms.shared-slots.read` in the site. Token capabilities and declared site lists remain upper bounds. No publication permission is required and `publication_blocked` remains false. Responses are private/no-store and noindex.

Audit evidence is typed relational SQL: runs, enabled-language scope rows, page/language work units, findings and links. At most one current active run per site is admitted under a site lock, and the worker prunes superseded evidence to ten recent runs, temporarily protecting the selected comparison baseline while processing. Cascading history cleanup never runs in the enqueue web request; older rows can remain until a worker advances. From 1.169.10, new work units default to published pages. Explicit `content_scope=preparation` includes draft/in_review pages and `content_scope=all` also includes archived pages. Existing historical runs retain all-content scope. Scope and optional comparison baseline are typed relational columns, added idempotently without rewriting evidence. Shared Slot source pages and revision restore candidates remain excluded as standalone targets. Missing page translations are separate editorial findings. Every language also has a distinct navigation-definition work unit; totals are provisional during inventory. Filters accept `audit`, `locale`, `page_id` (0 for navigation definitions), `status`, `category`, `code` and `link_state`. `per_page` is 1–100 (default 25); `pages_page`, `findings_page` and `links_page` paginate independently. Panel tabs include grouped review topics, pages, recorded-link evidence and history. Reset clears result filters while retaining the selected audit, topic and comparison context. Validation-error redirects and action redirects retain the selected result panel. Validation redirects preserve the selected audit only when it belongs to this site.

From 1.115.0 the host Laravel scheduler invokes `webblocks:jobs:work --scheduled` every minute; its SEO adapter and the retained `webblocks:seo:work` command share run admission. Explicit panel POST steps can also advance one authorized site audit without cron. GET and Refresh results never process work. No queue driver or daemon is required. The common CLI pass has a 40-second soft budget; web steps have a five-second soft budget. Each run advances bounded inventory (50 pages), inspection or finalization batches; rendering retains its existing provider budgets, and an individual in-progress render cannot be preempted by the soft deadline. SQL worker leases exclude concurrent commits, expire after interruption, and reject results from paused/replaced workers. Pause/resume preserves progress. Retry rechecks incomplete rendered evidence and recomputes duplicate/incoming-link findings; an interrupted inventory resumes inventory. Failed rendering is unavailable evidence, with no exception text stored or returned. A run is complete only after inventory, inspection and cross-page finalization finish; partial work never asserts completeness.

Cross-page comparison groups nonempty normalized rendered titles and descriptions within the same content language, across the selected site's inspected page states. Same-language duplicates, missing page translations, site-description fallback and absent block translation rows are separate editorial suggestions. An absent block-language row is reported only for a rendered block that has another translation row; this does not certify complete field-by-field translation fidelity. Published Shared Slot blocks retain the public renderer's existing inclusion/fallback behavior.

Link evidence records the source page, language, block/owner or navigation identity where available, rendered text, DOM location, query-free URL, target native page/language and suggested current native URL. Rendered links and visible navigation definitions are distinct sources; an unplaced navigation definition never proves an actual incoming link. Native resolution uses `PageRouteResolver`, enabled locale paths, public mount and active site domains. Findings distinguish missing native targets, unpublished/protected targets, language differences and native legacy/noncanonical URLs. A language difference may be intentional. Current native aliases can suggest the direct canonical destination; plugin redirect history is not resolved. Active Automatic Pages prefixes take precedence over retained native rows and are explicitly not checked; template/record output is not mistaken for a normal native page check. Reserved host/plugin routes, external targets and paths outside the public mount are outside native target scope. No HTTP request is made by link resolution.

A `no_incoming_links` suggestion means no edge from another inspected published native source to that page/language was found. Self-links, draft source pages, draft block branches, protected source pages and navigation definitions do not count; `is_public_source` exposes this distinction on link rows. It is not a claim about every real link on the site. Incomplete renders, external sources, Automatic detail records, scripts, iframe contents and unexamined sources may hide real incoming links. HTML inspection stays bounded to 2 MiB/20,000 elements; each page records at most 2,000 rendered links and each language at most 2,000 visible navigation definitions. Truncation is explicit and makes the applicable work unit partial. Query strings, fragments and URL userinfo are not persisted as link evidence.

Reports identify check times, CMS version, source generation and scope. Content, shared navigation, locale, media and rendering-setting writes through Laravel rotate a connection-wide SQL generation, including raw/bulk writes; token usage writes to shared document tables are excluded. Generation changes roll back with their transaction. This is conservative: an unrelated site edit can also invalidate a run. Changed sources stop ongoing work as stale; completed historical results also show stale on read and no longer assert completeness. Runtime version, configured public mount and application URL participate. Direct database writes outside Laravel, independently changing external provider records and unversioned template changes are not automatically detected; rerun after such changes. No saved-preview result certifies live delivery, robots/sitemap behavior, Google indexing or ranking. Live HTTP inspection and Search Console integration remain separate future work.

### Grouped SEO review and verification (1.169.10)

From 1.169.11, new site runs classify a resolved published cross-language link
as `language_transition` when its `hreflang` matches the native target locale,
the native language-switcher item's `lang` matches it, or its label ends with
that exact locale code in parentheses (case-insensitive, hyphens/underscores
normalized). Ordinary `lang` attributes and unmarked cross-language links do
not establish destination intent. These records remain in link evidence and
valid rendered public-source transitions count as incoming links, but they do
not create review topics. Missing, unpublished and protected destinations retain
their existing states. Historical stored evidence is not reclassified.

From CMS 1.169.14, new site audits exclude technical staged updates and revision
restore copies,
Shared Slot source/system pages and design pages of the current site's active
Automatic Page rules before page/language work units are created. Draft/paused
rules do not automatically exclude their design pages. Retained native records
under an active provider-owned URL prefix remain explicitly partially inspected;
excluding a design does not certify its generated detail URLs.

Effective Main content made solely of native Application blocks or recognized
Google Maps External Content embeds is also excluded when it has no authored
copy, media or dynamic bindings/collections. Known layout wrappers are traversed without
executing applications, iframe documents or providers. Copy in any locale keeps
the page in scope. Invalid embed URLs, empty layouts, malformed/orphaned trees,
unknown/plugin block types, forms, media, video embeds, downloads, code and
normal articles are not automatically excluded. A Shared Main uses compatible published content;
dormant page-owned blocks and shared drafts do not determine its scope. Excluded
destinations do not inflate page counts or make the run partial. This rule makes
no claim about their health and does not change content, publication, robots,
sitemaps or indexing settings. Historical evidence is unchanged; exclusion cannot
verify disappearance of previous findings.

An explicit page-local check, or a mixed-content site target with a visible
`data-wb-application` region inside main, produces the page-specific
`not_checked.application_content` limitation and partial inspection. Missing-H1
and empty-main suggestions are withheld because application output may supply
them. Observed multiple H1s, heading skips, images and document metadata remain
checked. Hidden applications or applications outside main do not suppress
absence findings. No application scripts or iframe documents are executed.
These partial units cannot verify disappearance of previous findings.

All SEO table Actions cells use native icon links with localized action and
record/language context, WebBlocks UI tooltips and decorative hidden icons.
Review/uses use `eye`, editing `pencil`, page checks `search` and comparisons
`columns2`; native editing/new-tab destinations and permissions are unchanged.

The site workspace opens with a compact selected-audit summary: declared scope,
unique native page count, page/language work count, languages, completion time
and one freshness/completeness notice. A new audit defaults to published pages;
preparation and all-content runs are explicit. Active current work is reused
only with matching scope, otherwise request admission returns 409. Navigation
checks are separate work units, excluded from the summary's native page counts.
Manual execution keeps the shared progress dialog, pause/resume and passive reads.

Review topics group technical findings, intent reviews, editorial suggestions
and incomplete inspection. General `live_delivery`, `performance`, `scripts`,
`links` and `cross_page` limitations are omitted from this projection, including
historical evidence; new site runs do not repeat them as per-page findings.
A page-specific render failure, truncation or other inspection gap remains
visible. Reviewable native link states also appear as topics; healthy/external
links remain in the recorded-evidence tab. Enabled languages alone do not prove
that every page needs a translation. No score, live-404 claim or ranking promise
is introduced.

Sources group only matching evidence type, topic, content language, known source
kind/identity and evidence signature. Blocks, navigation items and Site Head
sources can combine repeated page uses; unknown sources remain page-owned.
Block DOM paths may differ by page layout without changing the source identity.
URL signatures remain case-sensitive and different evidence examples/URLs stay
separate. Topic counts distinguish current editing sources, distinct affected
native pages and page/language pairs; they do not sum overlapping page counts.
A source opens its paginated affected-content list. Editing links open the native
editor in a new tab to retain the review; ordinary permissions and publication
workflow still apply. Current page/block names are resolved only inside the
audited site; moved or missing sources expose no other-site names or editing
actions.

`topic`, `source` (`f-ID` or `l-ID` returned by the projection), `compare`,
`sources_page` and `affected_page` extend the read contract. `topics`, `sources`,
`affected_pages`, `selected_source`, `summary` and `comparison` are additive
response fields. Raw pages/findings/links, filters and pagination remain usable.
Explicit comparison IDs and evidence sources must belong to this site's audit;
reads never render, mutate content or advance the worker.

Run again and compare enqueues the same scope with the selected audit as a
persisted baseline. A complete current newer run with identical scope, language
set and CMS version may report `new`, `persists` or `absent`. Absence additionally
requires every old source's affected page/language to be fully inspected in the
same page workflow state. Missing/deleted pages, missing translations or partial
coverage cannot verify disappearance. Stale, partial and mismatched comparisons
remain `unverified`; saving alone never resolves a finding. If normal later
retention removes a persisted baseline, verification is unavailable. The active
baseline is protected during its comparison run's history pruning.

The comparison is evidence about saved content, including page-owned draft
blocks and published Shared Slot content. It does not assert publication or
live delivery. Site-wide duplicate/incoming-link checks require the full site
run; the individual page check remains available for page-local saved evidence.

### SEO issue summary and detail pages (1.169.13)

The admin site SEO landing page presents one row per supported current correction
type, with distinct affected-page and page/language counts and a `list` action.
`GET /sites/{site}/seo/issues/{topic}` opens a dedicated, named SEO issue page;
its header returns to the selected audit. Native pagination and language filters
retain audit context. Each affected page/language appears once despite repeated
evidence; public-page (`external-link`) and native-editor (`pencil`) actions use
localized record names, keyboard tooltips and new tabs. Shared block editors
retain canonical ownership. Navigation definitions without established page
placement are identified separately and never counted as affected pages.

Only extant same-site pages, blocks and navigation items can produce repair
rows. Missing/moved sources and previous absent comparison evidence are omitted.
Supported document/metadata, image, heading and empty-main findings, plus native
old URLs, unpublished targets and missing target translations remain included.
Intent/fallback/duplicate-metadata/incoming-link reviews, unknown native targets,
healthy/language-transition records and inspection limits remain excluded. API
raw evidence, source grouping, comparison projections and authorization are
unchanged. Summary and detail GET requests never render or mutate site content.

Public Alert titles render as `p.wb-alert-title`, retaining their title style,
translation and text. Contextual labels do not invent H3 sections; real authored
headings remain fully checked. Historical evidence is not rewritten.

An empty repair summary is not a health certification. Finished partial runs
expose one inspection-limit notice and retry only potentially recoverable render,
HTML or provider checks. Scope/history, manual execution and saved-content
verification remain; full-audit execution and duration are unchanged.

### Jobs and automation workspace 1.115.0

`GET /webadmin/jobs` exposes Jobs, Run history and Automatic execution through native
WebBlocks UI tabs. System task execution and setup require an active Super admin.
Site operators with all SEO source-read permissions can view and advance only
SEO runs for their permitted sites. JobRequest and JobPolicy authorize every
POST again. No general command, class, path or free-form task arguments are
accepted. This workspace is session-only; content API tokens do not acquire
execution authority through content.read.

The Jobs tab puts Active runs above the compact job catalog when queued, running
or paused runs exist. The catalog shows short task descriptions and the latest
visible run result; system operators also see effective automation and the next
planned check. An enabled job without a suitable verified CLI/HTTP source shows
Connection required; planned times do not guarantee execution. Connection probe
requests belong to Automatic execution rather than the ordinary task catalog.
Task Details retain scope, side effects, feature destinations and the explicit
automatic-preference action. Manual-operation guidance is a native disclosure.

Run history lists retained domain runs newest first, with 20 records per page.
Job, SQL state and inclusive requested-date filters apply before pagination and
persist in pagination links; Reset retains the history tab. The job filter also
includes retained keys whose plugin is no longer registered. Main columns show
the task/site, result, processed work, request time and Actions. Read-only Details
retain the run ID, source, full timestamps, scope and safe saved outcome notice.
No-work outcomes are labelled rather than rendered as a misleading 0 / 0. Failed
runs do not invent exception details, which are not retained. Both lists omit
the standalone timezone line and timezone text in their date headers; values
still use the application timezone. Automatic connection probes are excluded
from history, while explicit panel probes remain visible. Filters and reads do
not execute work, prune history or change saved policies. Active-run controls
remain independent of history filters; only the Active runs copy can autostart
an explicitly requested manual run.

Site operators see only their permitted SEO job/site results and actions,
without system scheduling columns or automation help; system setup and update
permissions are unchanged.

Code-owned JobDefinition records supply a stable key, translated label, cron,
owner, allowed scopes, web-batch support and side-effect classification.
PluginDefinition::jobs accepts definitions owned and prefixed by that plugin.
Only enabled plugins contribute runnable tasks. New plugin schedules default
to explicit opt-in; existing Memberships billing cadence remains enabled.
Global task switches do not override a domain's own opt-ins, consent, retention,
recipient, order or payment safeguards. Existing commands share admission through
JobCommandBridge; manual CLI execution does not create automatic tick evidence.

JobRun, attempts, automatic settings and tick evidence use typed SQL columns.
Run admission is serialized with a unique active identity; automatic due slots
also have a unique identity across trigger sources. A SQL lease excludes another
worker and fences replaced workers' result writes. Queued, running, paused,
complete, failed and cancelled are explicit states. Exception bodies, recipients,
raw command output and credentials are not retained. Domain records remain the
authority for effects and partial outcomes; execution leases alone are not an
exactly-once transport guarantee. Run and attempt history is disposable;
terminal history is pruned by the worker to 30 days and at most 100 records per
job/site scope; active work is preserved. Pause/cancel requests made during an
active step are recorded and applied at its boundary. A finished step wins over
a late stop request and completed effects are never represented as undone.
Expired or replaced workers cannot overwrite a later pause or cancellation.
SEO partial evidence can finish task execution while retaining an explicit
partial-result reason; it is not misreported as a worker crash.

SEO and the connection probe support explicit short panel POST steps. Opening a
page or refreshing results never starts processing. Closing the tab keeps saved
progress; automatic work continues only when an external trigger exists. Existing
unbounded notification, maintenance and plugin command adapters are CLI-only and
are identified as such; HTTP availability does not establish their execution.
The common command processes bounded selections within a soft 40-second budget;
a current indivisible CLI operation may run longer. Web steps use a five-second
soft budget subject to existing render/provider timeout limits.

The automatic setup tab retains installation-specific hosting commands and
optional CLI setup instructions. Native accordions separate hosting and HTTP
methods without nested tabs. Neutral, wrapping command blocks use native copy
controls with adjacent feedback. The web process never runs the CLI installer.
Explicit CLI setup retains duplicate/ambiguity, account, lock, context recheck
and readback safeguards. Updates never install OS tasks or
change saved destructive cleanup opt-ins without the operator's action.

An opt-in POST `/webblocks-jobs/tick` accepts HTTPS and a dedicated Bearer key;
it has no session/CSRF exemption on panel mutations and cannot call arbitrary
Artisan or host tasks. The key is shown once, stored only as a hash, rotated or
revoked through explicit system actions, and never embedded in a URL. An external
service must POST every minute. Source rate limits, due-slot admission, shared
leases and short web steps bound execution. Only web-compatible jobs run here.
Laravel CLI and HTTP ticks are recorded separately from panel execution. Automatic
health requires completed probes in two distinct recent automatic minutes; manual
runs, key creation and cron installation never establish runtime health.

From 1.155.0, Jobs, Cleanup and System Health share job-aware automatic status:
manual operation, verified, unverified, delayed, failed or policy-disabled.
Only two distinct recent completed automatic probe minutes verify each source;
CLI evidence covers server and web jobs, while enabled HTTP evidence covers only
web-compatible jobs. Old notification heartbeats do not verify the common worker.
Required notification delivery is included without claiming that optional jobs
require hosting. Health site filters scope notification requirements while
installation-wide enabled maintenance jobs remain included. The API adds safe
`automation` metadata without hosting commands or credentials; the older
`scheduler` object remains notification-scoped for compatibility.

Explicit panel/API maintenance automation writes update the job switch and
mapped domain flag in one SQL transaction for configurable retention jobs. Reads
never migrate conflicting old values: both gates must permit those jobs.
The two runtime-owned disposable categories always run independently of old flags. Retention and protected
counts are independent. Cleanup forms show effective choices; cleanup API reads
keep `policy` values and add `effective_automatic` (category map, or backup boolean).
Omitted category flags remain unchanged. Fresh backup policy defaults do not
implicitly enable the optional backup job; explicit enabling synchronizes both.

Manual panel/API cleanup and report refresh use existing authorized domain actions
and also record common job history. They do not make CLI-only definitions generic
web-step capable. Job outcomes retain compatible SQL states and CLI exit codes,
with explicit reasons and counts for policy skips, held execution leases, no
eligible records and partial failures. Domain retention, protection and current
validation remain authoritative. Legacy scheduled CLI entry points also respect
the effective maintenance gate. Busy outcomes do not assert failed automatic
execution in health, while cleanup CLI failure codes remain compatible.
No new tables, schema migration or UI pin change
is introduced.

From 1.159.2, completed cleanup remeasures the shared maintenance snapshot after
releasing its domain operation lease. This applies to backups and every Cleanup
category through panel, API and existing CLI/scheduled execution. Post-cleanup
measurement does not start archive-validation backfill. A reporting failure or
busy report lease does not reverse or relabel completed deletion; changed-data
previews and their repeat-action controls remain unavailable until a report
completes. Last measured storage and live execution history stay distinguishable.
Report requests register shutdown recovery for their own cache and SQL job
leases. Recovery checks ownership before releasing a lock or marking a report
attempt interrupted; it cannot change another owner's run. Hard process/server
termination still relies on lease expiry and explicit retry. A blocked refresh
reports unconfirmed completion and links to job history, without asserting a
second live process. Passive GET requests never retry or perform maintenance.

Cleanup actions uses one native card and semantic table for backups and the
three asset/page/Shared Slot revision categories, with row headings, eligible item counts, reclaimable bytes and
a total. This date-free summary has no time-zone label. One destructive modal
confirms the combined panel POST at `system/cleanup/all`; the existing
system-maintenance authorization applies. The action invokes each existing
category service through its job admission and domain leases, attempts the
remaining categories after a category failure, and aggregates removed counts,
bytes and failures. Each category retains its own saved execution outcome.
Intermediate report refreshes are deferred until one final remeasurement,
without archive-validation backfill. Completed deletion survives reporting
failure; invalidated or failed measurements are unavailable rather than zero,
and the combined action is disabled until all category previews are available.
An empty preview disables the same button. Category-specific panel, API, CLI
and scheduled retention operations retain their existing behavior and opt-ins.
Runtime-owned disposable categories have no Cleanup controls.
Retention floors, protected records and original media safeguards are unchanged.

System Health exposes two explicit refresh operations. `scope=checks` refreshes
diagnostics without archive reconciliation or storage traversal;
`scope=maintenance` refreshes storage/maintenance reports and the health snapshot.
The legacy unscoped POST retains maintenance-refresh semantics. Reading activity
never runs either operation. The Jobs activity refresh returns to its automation
panel even when that panel was opened with client-side tabs. Missing/stale report ages are informational, retain
the last measurement, and do not prove execution failure. Cleanup next times come
from registered cron expressions and the application timezone. Missed daily or
weekly slots wait for the next due time; already admitted unfinished work resumes
only when a suitable runner returns. The hosting command also invokes the host
application's other Laravel schedules, beyond CMS-owned work.

Navigation is composed by AdminNavigation with stable group identities and existing
plugin group aliases. Jobs and automation is under Maintenance; SEO audits has a
permission-filtered site selector under communication/reports. Content, access,
privacy, structure/design and system groups retain their individual route and
permission checks. Existing route URLs and plugin operation groups are preserved.
The CMS carries each registered plugin's handle and label into its visible
sidebar contributions. Every plugin link, including CMS-generated plugin
Settings links, has a 10 px plug marker immediately after its text. Plugin-created
group labels also have the marker; their localized WebBlocks UI tooltip names
all distinct visible contributors, while each link names its own plugin.
Core group headings remain unmarked when plugins join them. Source descriptions
are available on keyboard focus and to assistive technology, without nested
controls or browser-title tooltips. Permission, enabled-state and route checks
still determine visibility. This presentation needs no plugin manifest/provider
change, new persistence or public-navigation change.
Metadata and progress summaries prefer row-heading tables; technical fingerprints
are available in optional details without recreating expanded label/value stacks.


### Manual-first execution 1.116.0

Fresh installations do not require cron, a daemon or a queue worker for ordinary
editing and manual maintenance. New sites use immediate notifications with daily
summaries off; existing saved notification policies and explicit job switches
are preserved. Batched notifications and daily summaries still require periodic
dispatch and show that requirement. Optional missing scheduling does not mark a
manual installation unhealthy.

An explicit panel request starts sequential short POST steps in that screen.
SEO start/resume/retry and manual job requests flash a one-response start marker;
opening a URL or refreshing results alone never processes work. The browser
continues until completion, a stop/error or navigation away, without a minutely
trigger. Closing the tab preserves committed progress; Run in this screen can
resume it. The state/progress table updates during execution. Independent
continuation requires an enabled job and a hosting trigger; automatic ticks do
not take over panel runs whose automatic switch is off.

Visitor retention and expired editor-recovery cleanup now support bounded manual
steps (up to 500 event/total records and 200 checkpoints respectively). Visitor
rollup and deletion commit atomically under the existing shared retention lock;
recent events and recoverable edits remain. Existing Cleanup, Backups and System
Health manual screens remain the entry points for their domain operations.
CLI-only tasks cannot be requested into a waiting panel run. JobDefinition adds
optional translated help and a policy fingerprint guard; new definitions default to automatic execution off. The nullable typed SQL
policy_hash column stops guarded work as paused/policy_changed when its saved
policy changes between steps; cancel and review before starting a new run. No
persistent JSON state or general command execution is added.

The automatic setup tab explains shared-hosting cron/PHP CLI and VPS scheduling,
source verification and the optional scoped HTTP adapter. It no longer installs
OS cron from a web process. Hosting remains responsible for OS setup; the
existing explicit CLI setup helper remains available. Manual work and creating
an HTTP key do not verify independent execution. Plugin job help explains
optional automation, existing manual paths and CLI-only limitations. Forms
retention, due appointment reminders and stale pending Commerce order expiry
have explicit manual adapters in their matching plugin releases. Large Campaigns
sends remain CLI-only with clear setup guidance. Free/manual Memberships needs
no timer; existing consented recurring subscriptions retain billing automation.

### Manual progress and persistent feedback 1.116.1

Explicit SEO and web-compatible job start/resume actions open one shared native
WebBlocks UI modal. It shows keep-tab-open guidance, saved counts, a real or
indeterminate progress bar and a compact table. Elapsed time measures the current
screen session. Only one browser work POST is active; duplicate presentations of
the same run do not start another driver. Passive page and progress GET requests
never advance work. GET `/webadmin/jobs/{jobRun}/progress` applies the same scoped
job authorization and returns localized saved state with no-store caching.

Pause and exit, Escape, backdrop and close controls wait for the active POST,
then request an authorized pause. Pending lease transitions are verified through
passive reads before the dialog closes. Transport or identity failure stops
further steps and links to saved results without claiming a successful pause or
replaying effects. Completion remains visible until explicit close or viewing
results, with the outcome retained in the page. Existing server scheduling and
optional independent execution policies are unchanged.

From 1.161.2, bundled WebBlocks UI v2.47.0 supplies the accent border and soft
fill for `wb-field is-filtered`. Shared administration list filters, visitor
reports, Dynamic Content/Automatic Pages list restrictions and the block type
picker compare selected values with scoped defaults. The shared listing partial
accepts explicit `default` values for search, extra search, selects and dates;
empty filters default to empty strings, while placeholder-free context selects
use their selected context unless an explicit default is declared. Sorting and
search modes declare their actual nonempty defaults. The CMS synchronizes state
on input, change, search clearing, reset, history restoration and its dynamic
content initialization. Native reset is measured after restored values; canceled
reset retains current values. Selection does not confirm applied results.
Mandatory editing-workspace context selectors remain separate. Labels, values,
queries, scope-preserving reset links, saved views, publication, focus and UI-owned
disabled/error styles remain unchanged. No content or schema conversion occurs.

CMS-generated feedback stays in persistent page content without toast
notifications. Contextual results use native alerts; short copy/generation
acknowledgements use the pinned UI's adjacent result primitive. Block publication outcomes remain beside their switch; failures
restore its previous value. Public contact submission success stays in normal
page flow. The admin layout exposes a hidden `data-wb-page-feedback` region for
compatible plugin notifications; alerts use escaped text and do not expire on a
timer. Shipped WebBlocks UI toast primitives and explicitly authored trusted HTML
overlays remain supported, without generating CMS feedback toasts.

CMS-owned admin, authentication and recovery shells opt in to the released
WebBlocks UI Action Feedback registry with localized labels. Public Contact,
Comments and Rating forms opt in individually, preserving unrelated host forms.
Accepted current-tab mutations acquire shared repeat protection after validation
and confirmation; GET filters, alternate-target previews and downloads retain
native behavior. Native submitter values, files, external controls and prior
ARIA/disabled states survive processing and Back navigation. Modal forms use the
shared native indeterminate progress and close guard; no CMS feedback registry
or generic feedback template is installed alongside it.

Asynchronous media picker uploads, recovery saves, block status changes, 2FA
code delivery, navigation ordering and fragment loading use narrow lifecycle
adapters. Media uploads require an explicit JSON success receipt and retain
in-panel rejection or unknown-outcome alerts. Editor checkpoints keep their
existing independent recovery lifetime; explicit Save retains conflict handling,
CSRF refresh, input freezing after serialization and saved-result recovery.
Read-only live previews retain abort/latest-response behavior. Server-issued
2FA cooldowns remain separate from transient request feedback.

WebBlocks UI v2.44.0 supplies the single adjacent renderer for system token and
personal token values, environment examples, personal setup prompts, MCP and
media URLs, and managed-user password generation/copy. Controls opt in explicitly;
their dedicated `wb-action-result` live regions replace legacy alert boxes.
The original control name, icon and dimensions stay intact. Copy is reported
only after Clipboard resolves; generation preserves confirmation synchronization.
Verification-code delivery uses the same pending/result region and reports
success only for an HTTP-successful `sent` receipt with localized text. Rejected,
unknown and transport responses show errors; resend cooldowns remain server-owned.
Results persist until another operation or explicit cleanup. No expiry, automatic
retry, duplicate Clipboard handler or feedback registry is introduced.

Native settings saves, connection/mail tests and short validations retain their
existing redirect, validation and contextual result contracts. Read-only editor
preview keeps its richer source/access/stale diagnostics and last-render time.
No favorite or pin control exists in the CMS-owned action inventory. Detailed
jobs, destructive confirmations and update results retain their existing UI.

Manual jobs and site import reuse their detailed phase/count/time/result UI and
actual pause-at-boundary policy. The shared registry supplies interaction guards
without inserting another progress bar. A competing tab or unknown response
stops further steps and directs the operator to saved results. Closing or Back
never claims queued work completed. The embedded Publisher Client retains update
admission, polling, modal hide/reopen, stages, elapsed time, details, terminal
outcomes and recovery; its specialized install form excludes native automatic
feedback. Explicit CMS and plugin update checks use localized pending feedback.
CMS check results stay in a persistent inline alert beside update controls,
distinguishing available, current/newer, incompatible, absent release and failed
checks. Only the Updates screen consumes the explicit check receipt; passive
indicator/operation polling neither consumes it nor creates a result.


## System page designs

System Pages are regular editable page records with `page_type=system`, bound by a unique relational site/screen identity. Prepared records remain in Pages, with a System badge and Content/System type filter. Structure and design → System pages opens a dedicated catalogue at `/webadmin/system-pages` with an explicit authorized site selector and the normal page editor. The catalogue requires `cms.pages.read`, preserves the selected site independently of Pages filters and offers preparation only with `cms.pages.create`; edit links require the existing workflow edit permission. Read-only roles can inspect design states without mutation controls. The catalogue explains the separate site and update scopes beside Maintenance (503). Editor links and successful preparation retain a safe return URL to the selected catalogue site. The System menu continues to hold operational configuration. Reads never provision records. Preparing a design is an explicit, authorized POST requiring `cms.pages.create` for that site; it is idempotent and creates the page, normal layout slots, native draft editorial blocks, enabled-locale translation rows and complete initial revision in one transaction. Successful preparation opens a page whose content is already stored and editable through Main → Edit Blocks; no content-fill step is required. Default content is persisted only as ordinary CMS blocks and typed SQL settings, not JSON templates or a parallel content store. Existing saved Pages views default to all types.

Core definitions are `core:error-404` and `core:error-503`. Enabled plugins may declare their own definitions with `PluginDefinition::systemPages`, keyed by a local handle and containing a translated `label` key, public route-name suffixes and optional `blocks` creation recipes declared in PHP. Each recipe uses `type` (`hero`, `header`, `plain_text`, `button_link`), namespaced translation keys in `translations` (`title`, `subtitle`, `eyebrow`, `content`), native `settings` and `variant`, and optional `children` accepted by its native parent. These trusted-code recipes are never a persistent page authority: they create ordinary editable rows once. Older declarations without recipes receive a generic translated Hero starter; plugin acceptance requires meaningful screen-specific defaults. Core prefixes these routes and keys with the owning plugin; disabled plugins cannot supply an active definition. There is one design per site/screen, never a page per token, customer or order. No host-specific registrations belong in core.

The existing page editor manages layout, Shared Slot bindings, authored blocks, translations, preview, revisions and workflow. Its Screen summary shows the registered screen name in the panel language, falling back to the saved page title when the definition is unavailable. The technical binding key is retained only in a collapsed, labelled native Technical details accordion with a visible chevron. Its Translations table uses the plural Actions heading and compact SEO, edit and add icon links, named by localized action and language; existing route, locale and workflow authorization behavior is retained. Normal content and Shared Slot capabilities continue to apply. Saving retains the system type and site; generic duplication and cross-site moves are refused. System records have no ordinary public path and never appear as public navigation, page-list, sitemap, search-index or site SEO-audit entries. The page/slot/block API can edit a prepared design using its existing capabilities; preparing the screen binding belongs to Structure and design → System pages.

Only a published design replaces the built-in screen. A plugin controller keeps its route parameters, authorization, signed URLs, transaction logic, forms, status and response headers; the CMS public layout surrounds the existing content with the selected design. Feature-provided title/metadata remain in effect. Authored Main content precedes required plugin runtime content. The four first-party integrations omit their repeated static heading when Main supplies editorial content; record-dependent product titles, order/payment states and secure forms remain runtime-owned. Error screens use authored Main blocks as their content rather than appending a second immutable default message. Removing/disabling Main cannot remove the functional form/result: a Main region is supplied before Footer if missing. Core error previews show saved native editorial blocks, with no unrelated form placeholder. Plugin previews show saved blocks plus a clearly identified functional placeholder without executing customer transactions. Preview never fabricates unsaved editorial blocks or writes content. Ordinary editor forms open with saved text prefilled and save through the native block update route. Removing or editing blocks is reflected in preview. Public error designs require published Main blocks; until then the built-in public error screen remains available. There is no separate default-content fill endpoint or editor action. Shared Slot site, layout, slot and publication compatibility checks remain unchanged. Unconfigured, draft, archived and unavailable-plugin designs leave the built-in feature appearance in place.

Public HTML 404s use the site's published error design while retaining status 404 and noindex/private headers. JSON errors and host-owned 404 templates retain their existing behavior. Missing schemas or a failed custom error render fall back to the defensive built-in error screen.

The illustrated HTTP 413 response applies to CMS panel pages and visitor routes with site maintenance middleware, even when the request exceeds PHP's POST limit before routing. Host error templates, independent host routes, JSON requests and internal APIs keep their own responses. A Media Library upload offers a fresh form without replaying the POST. With the published admin scripts, the library handles a received HTTP 413 inside the upload form and retains the selected file and metadata. The asset picker also distinguishes HTTP 413 from validation or permission failures. A proxy can reject a request before the CMS runs. The CMS cannot raise PHP or proxy limits.

Media Library and asset picker uploads that request JSON receive HTTP 422 with localized field errors when CMS validation fails. For an oversized file, the open dialog shows the configured limit for its type without reloading. The selected file and entered details remain available. Native HTML submissions retain the validation redirect and session errors.

An active Super admin can set four installation-wide per-file limits in **System → Settings → Media upload limits**. The defaults are 8 MiB for images, 16 MiB for documents (including text, captions and ZIP), 32 MiB for audio and 32 MiB for video. Each accepts a whole number from 1 to 64 MiB. All four settings are saved together. Missing or invalid settings fall back to the corresponding default. Existing assets are unchanged.

The library, asset picker, Internal Content API upload and replacement, and remote imports check the detected MIME type and measured byte size. A file exactly at the limit is allowed. Larger files fail validation before storage or replacement. The panel displays the configured limits and the content contract exposes them under `media_library.upload_limits_mib`. MP3, Ogg audio and WAV use the existing `other` media kind with an audio MIME type. Remote imports also enforce the configured download ceiling and the MIME allowlist on the response header and downloaded data. MCP retains its smaller transport limit. These limits apply per file and do not reserve disk space or enforce a total storage quota.

The built-in public 404 and site 503 use bundled WebBlocks UI, local text-free illustrations and translated actions. Resolve an enabled locale from the route or the first public path segment after removing the configured mount, falling back to the installation default. WebBlocks UI restores the visitor's light, dark or automatic mode. The script-free built-in update screen uses the system color scheme and the default content language captured during preparation, falling back to the application locale when preparation is unavailable.

Site settings → Site exposes Maintenance mode under the existing site update permission. The native site create and full update operations accept boolean `maintenance_mode` with `sites.manage` and report it in site responses. The relational flag defaults off and omitted updates preserve it. It is local to the site and does not travel in site transfers. For the resolved host, including aliases, CMS visitor routes return private, non-stored HTTP 503 responses with Retry-After 60. HTML uses the site's published, unprotected 503 design with published Main content and normal locale fallback. An absent, empty, protected or failed design uses the illustrated built-in screen. JSON requests and search JSON return a localized message. The gate covers public pages, search, sitemaps, robots, embedded application entries, public form submissions and registered visitor plugin routes. Admin, preview, internal APIs, independent host routes, static assets and dedicated webhooks stay available. Disabling maintenance restores normal routing without publication changes.

The published primary site's 503 design is compiled to derived HTML before CMS updates start; the static maintenance view reads that file without database access, and the preboot response retains 503/Retry-After. This maintenance gate is installation-wide, so it uses the primary site rather than claiming per-domain rendering while the app is stopped. A missing or failed design uses the static built-in template. No CMS search or consent overlays are included in the maintenance snapshot.

Site exports carry `system_page_key` for bound designs and omit unbound System Page staging/revision copies. The page API exposes `system_page_key`, including the source identity for staged copies. Site imports retain this identity in SQL and keep imported system designs in draft; they never activate a feature or publish a screen merely by importing. Full backups include the relational binding table. Search and cookie preferences remain current-page modal tools, not System Page definitions. Authentication, installer and recovery screens remain operational surfaces outside the public System Pages catalogue.

The existing path-based Site Promotion flow refuses packages containing System Pages rather than creating unbound designs or archiving target screen records. Transfer those designs with Site Import; export only ordinary pages when preparing a content promotion package. Automatic page templates and navigation destinations cannot select a System Page.

## Public page titles

A nonblank current page translation `seo_title` is the complete public title,
preserved verbatim without automatic branding or truncation. A blank SEO title
uses `Page title | Site label`, with the current translation's `name` and the
first nonblank site `display_name`, `seo_title`, or `name`. Matching a full brand
phrase is case-insensitive and treats repeated whitespace equally; a fragment
inside another word does not suppress the label. If that phrase is already in
the page name, retain the page name alone. If one part is absent, use the other;
if both are absent, retain the host application name fallback. The CMS product
name is not automatically added to a site's titles.

Public pages, editor previews, API renders and saved-preview SEO reports use
the same presenter. Reports identify explicit SEO titles without claiming an
automatic site label. Explicit localized `og_title` wins; otherwise OG and
Twitter title fall back to the resolved public title. H1 blocks and breadcrumbs
keep their own authored/localized text. Automatic-page record metadata and
feature-owned System Page runtime overrides retain their explicit contracts.
Admin, guest and recovery titles remain governed by the separate rule below.

## Product browser identity

Panel, auth, installation, MCP consent, recovery and panel errors compose a raw localized
screen title as `Page title - WebBlocks CMS` through the common server-side
helper; an empty screen title displays the product name once. Visible headings
and current breadcrumbs identify the same screen/record without a product
suffix. Authored record names retain any product-name text. Public SEO titles,
site-specific favicons and system-page designs, public previews and host-owned
error views retain their own identity.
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


The shared product favicon partial serves content-versioned namespaced SVG,
16/32 PNG, 16/32/48 ICO and 180 Apple touch assets. CMS product marks and SVG icons use
`#118AB2` on light surfaces and `#4CC9F0` on dark surfaces, independently of accent settings. No PWA is introduced. The defensive maintenance
fallback uses the same helper and root-relative icons without database access;
compiled site-specific maintenance designs retain their site title.

Shared functional icons follow CONTRIBUTING.md's semantic dictionary. Profile
uses `user-round`, users `users`, Extensions `plug`, update checks `refresh-cw`
and update installation `download`. In the pinned UI, `refresh-cw` is a shipped
CSS alias of registry icon `rotate-cw`. Domain-specific icons remain documented
separately. Decorative icons are hidden from assistive technology and icon-only
controls have localized action names. Existing sidebar direct-child icons,
18 by 18 sizing and single 18 px indentation remain; other UI sizes stay native.

## Administration navigation placement

Dashboard, Sites, Pages, Media and Assets are direct sidebar destinations in that
order, subject to the existing navigation policy. Grouped Content retains Blocks,
Dynamic Content, Shared Slots and Navigation; the direct destinations are not
duplicated there. Contact/analytics, Users/access, Cookies and Privacy, Structure
and design, System, Maintenance and plugin groups keep their existing organization.
SEO audits remains under Contact/analytics and Jobs and automation under Maintenance.
This changes navigation placement, not permissions or route ownership.

Icon-only actions in administration lists, editors and the top bar display
localized WebBlocks UI tooltips on hover and keyboard focus. Active actions
use the pointer cursor. Drag handles retain grab and grabbing cursors. Editor
controls that expand or collapse content update their labels to match the
current state.

Admin resource lists place optional selection before record identity, status,
context, measurements, explicit dates and final Actions. Visual column order does
not change query ordering, filters, pagination, permissions or block order. Saved
Pages and Media views retain column visibility and filters; selected columns use
the canonical display order. Pages public View remains optional and precedes the numeric ID within its cell.
List explanations use `wb-card-description` below the owning card title, including
empty results. Header text actions use the native default wrapping `wb-cluster`;
row icons keep their compact `wb-action-group`.

Record names reuse the existing safe inspection target, or the existing edit target
when no inspection exists, with matching permission, query context and window.
Page titles open the existing editor with their list return URL; Page details
remains a separate row action. Site names open site settings; their record detail
modal stays in Actions. Sites use a first public-view column with a globe heading
and a named new-tab link. The handle is the final Domains line, and Locales
lists locale codes inline separated by commas.
Media names open the existing preview in both table and grid views. Names never
initiate downloads, deletion, restores, job execution or state changes. Notes retain
the permitted edit target because their separate read action marks them as read.
Records with no safe read/edit target remain plain text. Event-first revision,
access, transfer and restore histories, statistical reports and comparison matrices
retain their documented domain structure; update histories identify version pairs.

Read-only summary cards and dialogs use compact native tables with row headings
for a single record and column headings for repeated records. This includes
page and block editors, revision records, media details and usage, content
source metadata, site transfers, operational summaries and report details.
In Media File details, the dialog body scrolls through the complete File and
Storage tables and can receive keyboard focus.
System and personal API token activity show the complete stored user agent in
an expandable table cell. The legacy public Page Summary and Page Meta blocks
show page properties in native tables with labels in the content language.


## Native disclosure ownership

Administration, consent fallbacks, the public compatibility Accordion renderer
and bundled update-client views use WebBlocks UI 2.34.0 disclosures. Groups use
`details.wb-accordion-item > summary.wb-accordion-trigger` inside `wb-accordion`;
independent panels use `details.wb-collapse-panel > summary.wb-collapse-trigger`.
Each item has one native body wrapper. Native `open` preserves initial state and
independent nested panels without JavaScript; multiple items may remain open.
UI owns the decorative chevron, body spacing and modal/drawer focus boundaries.
There are no manually supplied disclosure chevrons or duplicate summary button
roles/aria-expanded/tabindex. Form controls and actions stay outside summaries.
Permission selections, filtered initial openings, consent submission, saved-view
forms and update-history entries preserve their existing behavior. Version-only
release notes remain ordinary rows rather than empty disclosures.

Builder item bodies use native details panels controlled through the existing
`WBCollapse.toggle` API with render-unique, editor/index-scoped panel ids. Their
native summary is hidden because the external header toggle remains available
beside reorder/delete actions; closed native bodies leave the keyboard sequence
and open bodies have natural height without a legacy CSS ceiling. Panel ids stay
unchanged during reordering; order, deletion and form values remain CMS-owned.
The flat block-tree table retains its hierarchy, search, persisted expansion and
ancestor visibility rules rather than hiding table rows through generic panel
CSS. No new authoring field, block catalog entry or persistence is introduced.

## Installable public themes

Super admins install immutable ZIP packages under Extensions → Public themes.
Super admins can browse compatible releases and explicitly install a ZIP or an
update from the Extensions catalog at `https://extensions.webblocksui.com` by
default. `WEBBLOCKS_EXTENSIONS_CATALOG_BASE_URL` sets a custom address for both
themes and plugins. A nonempty `WEBBLOCKS_PLUGIN_CATALOG_BASE_URL` takes
precedence for plugins and is the theme fallback when the Extensions override
is unset. Theme browsing requires an HTTPS catalog origin and is disabled by an
explicitly empty Extensions override. The CMS checks the selected handle,
version, archive size, SHA-256 and package compatibility before installing.
Catalog downloads follow the same
installation and activation boundaries as manual uploads. Installing an update
adds a version and leaves every site's active version and history intact.
The package management screen filters installed versions by name or version
and shows compatibility and installation time. From 1.144.18, the manual ZIP
upload form appears above the installed versions table. The catalog keeps the
same page after installation and shows the result there. The catalog identifies
installed releases by handle,
version and checksum. A different installed package with the same version is
reported as a conflict and cannot be replaced in place. A newer catalog version
can be installed separately. Layouts advertised by the catalog are checked
against the downloaded manifest. Unused versions are deleted through the row
action and confirmation dialog. Versions referenced by site history are retained.
Installed theme and language-pack lists also provide the Plugins-style update
check and confirmation flow. Checks run when due (hourly) or explicitly from
Check for updates, with the last successful check time, a refresh lock and a
five-minute retry backoff. Failed checks retain known results with a warning;
they do not claim that installed packages are current. Theme metadata lookups
use unique installed handles with at most five concurrent requests. Cached
metadata is derived, expires, and is scoped to the catalog origin, CMS/UI runtime
and, for language packs, the translation-source fingerprint.

A compatible newer release appears beside the installed version, with the
shared download/update icon in Actions. Only the highest installed theme
version offers the action; older retained rows do not repeatedly offer a version
already installed. Plugins, themes and language packs share the native
confirmation modal and release-note presentation. Package confirmation pins the
selected version and checksum; submission rechecks uncached catalog metadata
and uses the native verified installer. An unavailable, changed, incompatible,
already installed or older selection cannot become an unapproved install.
Theme installation preserves site selections and history; activation remains a
separate site preview/confirmation operation. Language updates require matching
source compatibility and preserve the selected panel language. A newer language
release can advance its recorded version even when the archive bytes are
unchanged. Existing package management policies protect both checking and
updating; language list actions also retain the parent system-access gate.
These web list actions do not replace or broaden the installation-token API
contracts below.

Installed theme and language rows always retain the download/update icon in
Actions. Without an eligible update, a focusable `aria-disabled` icon explains
that no compatible newer release is available, that the check is unavailable,
or that an older theme row must be updated through the latest installed version.
Disabled icons use shipped muted/opacity and not-allowed-cursor utilities; active
icons retain the shared native confirmation, release pin and pointer cursor.
Theme deletion remains blocked for retained site history, with a disabled trash
icon and its reason instead of an empty action slot.

Installed native language packs have a trash action using the shared native
confirmation. Submission rechecks both the installed checksum and independent
release version, including version-only updates with unchanged ZIP bytes.
Uninstall is blocked for bundled languages, the panel default, any saved user
panel preference or an enabled content language. It removes only that pack's SQL
translation rows and metadata; site/content language definitions, page content,
other packs and preferences are preserved. A removed compatible pack can be
installed again from the catalog. Existing system-access and language-management
gates protect the web DELETE endpoint; installation-token API response fields
and operations remain unchanged.

API package management requires the explicit `themes.manage` capability on an
installation-wide system token owned by an active Super admin. Packages contain
a format-1 or format-2 `webblocks-theme.json` manifest, root `theme.css` and optional
declared-by-path local WOFF2 or raster assets under `assets/`. The manifest
defines identity, version, license, CMS and WebBlocks UI constraints, supported
core layout handles and the optional `button_corners` setting
(`default`, `sharp`, `soft`). Runtime selection, assets and change history
are relational. Versions referenced by site history are retained for restoration.

The Edit Site header links to the site theme list through Manage Site Theme.
Public design settings live under Structure and design → Appearance. Edit Site no
longer has an Appearance tab; legacy `tab=appearance` and `tab=theme` links redirect
to the new site workspace. Omitted palette/preset fields in unrelated site edits
preserve their saved values. Installed versions show whether they are active, can be
activated, or have compatibility issues on the selected site, with reasons
for blocked activation. Versions eligible for preview offer an eye action
that opens their own comparison page with a standard filter card and Apply.
Site settings mutation
permission controls activation and restoration. Page read permission also
applies to previews. The API uses `site-settings.write` with `content.read`
additionally required for HTML previews. API preview returns a short-lived
`X-WebBlocks-Theme-Confirmation` for compatible candidates. Activation
rechecks the site selection, appearance settings, package integrity and layout
coverage before recording a new site revision. Preview is private and uses the
saved page graph inside non-interactive frames. The frames sit side by side
when the comparison area can fit both at the selected desktop or phone width.
They stack in narrower areas. Preview suppresses scripts and visitor overlays.
Page and Shared Slot structure, content translations, URLs and site assets remain
site-owned. An uploaded update stays available alongside existing versions until
explicitly selected per site.

Public rendering adds scoped package CSS after CMS preset CSS and before brand
overrides and site CSS. The six packaged presets remain the built-in appearance.
Unsupported layouts or unavailable package styles fall back to the site's built-in
preset at render time. Returning to the preset or a previous revision changes
the theme selection and its typed setting only. The package adds no new block
type, locale, shell or template override.


### Site-wide block type Appearance

Available from CMS 1.160.0. Theme manifest format 2 and site export format 2
require CMS 1.160.0 or later on the destination.

Structure and design → Appearance edits the selected site's public appearance.
The site identity is always visible; a selector appears only when the operator
can access more than one site. From CMS 1.166.0, panel `cms.appearance.read/update` permissions govern
viewing and saving within assigned sites. Standard Site Admin and Editor roles
receive both; Editor's general site-settings update permission is unchanged.
The one-time grant migration preserves existing custom roles' site-settings
read/update scope and does not restore later revocations on repeat execution.
The API retains its site-settings read/update authorization and uses `site-settings.write`, with the existing token
site restrictions, for GET/PATCH `/sites/{site}/appearance`, GET/PATCH
`/sites/{site}/appearance/block-types/{blockType}`, and POST preview under each
path, relative to `/webadmin/api`. GET exposes revision, dependency fingerprint,
SQL field metadata, saved values, retained unsupported values, theme and fonts.
PATCH and preview require `expected_revision` and `dependencies`; stale requests
return 409. Preview is private, no-store and makes no content or style writes.

Site design keeps the existing preset, four palette colours and two font stacks
on Site. From CMS 1.163.0, Slot colours adds site-wide background/text defaults for the site's
used slot types, including custom slots; saved colours keep a temporarily unused
slot accessible. The identity is Site + Slot Type + mode (`all`, `light`, `dark`),
not an individual Page Slot or Shared Slot source. `wbcms_site_slot_colors` stores
nullable seven-character colours and a revision in typed relational columns.
Only six-digit HEX colours are accepted. Omitted properties are preserved;
null/empty resets a property to inheritance and empty rows are removed.

Site Appearance GET also returns `site_settings`, `slots` (id, slug, name) and
`slot_colors`, an object keyed by local Slot Type ID then mode then `background`
and `text`. Site PATCH/preview accept the same `slot_colors` shape, at most 500
slot types. Only used or previously saved slot types are writable for this site;
unknown IDs, modes and properties are refused. Block-type endpoints refuse slot
colour writes. Palette and slot changes save atomically under the existing
Appearance permission in the panel (existing site-settings authorization in the
API), revision lock, dependency fingerprint and save event.

The panel provides native Site design, Header, Footer and Block styles tabs.
From CMS 1.166.1, the context card places Site and the built-in Preset selector
on one compact row; an active installed theme is identified separately by name
and version. Site changes navigate directly. When edits are pending, both site
and preset selection require the shared unsaved-change modal. Keeping editing
preserves the previous selection and all draft values. Confirming a preset
change discards draft edits from this view before staging the new preset; Save
is still required. The preset is an external control of the same site form,
including previews and validation. Block-type scope links back to Site design
for preset editing rather than submitting a site setting to a block-type route.
Manage CSS, JS and fonts is a page-header navigation button. Identical Save/Cancel
actions live in the settings card header and footer, without a full-width sticky
action band. From CMS 1.166.2, on desktops at least 1101px wide and 700px high, Settings and Preview
share the available viewport height. Only the named, keyboard-focusable Settings
body scrolls; its header/footer actions remain available. Preview fills the space
to the viewport bottom without overlapping other content. Narrow or short windows
use normal page flow and a Preview anchor. Preview mode and viewport width use native
icon dropdowns with visible chevrons, labelled choices, selected checks and
localized accessible names/tooltips; these preview controls never save settings.
Block styles retains the selected type's name and the illustrated type picker.
Site design retains the preset, four palette colours, two font stacks and other
slot colours. Header/Footer expose their existing slot colours and list declared
or actually bound Shared Slot sources for that region within this site. Multiple
sources and layout variants stay separate; inactive and unused sources remain
identified. Source counts refer to matching page-slot bindings on ordinary
pages, including drafts. Content edit links require shared-content read/update
authority. Header also links to Navbar Brand logo defaults and, with navigation
read permission, the site's navigation list. These are navigation/read operations;
they do not create sources, convert page-owned content or change bindings.
Site/header/footer form controls remain present once each, retaining unsaved
values across local tab changes. Save retains the selected section; validation opens the section containing the invalid field.
Block-type scope navigation uses the existing unsaved-change modal. Palette,
fonts, all slot colours, reset/inheritance, real-renderer comparisons and custom
CSS precedence retain their existing persistence and preview behavior.

An unset slot property emits no CSS and preserves the existing design. All-mode
colours apply in both modes; explicit light/dark colours override them, including
the corresponding system preference in auto mode. Generated CSS targets the
existing `data-wb-slot` root, including promoted header navbars, Docs/columns and
custom slots, without creating wrappers or rewriting page/shared content. Text
sets inherited public/text tokens and native navbar labels; background uses only
`background-color` so authored background images survive. Nested native navbars follow the slot
background through a lower-specificity adapter. Block-type overrides and explicit
block styling retain their precedence; custom CSS can affect the final result.
From CMS 1.163.2, native mobile drawers use the same slot colour declarations
through their `data-wb-slot-surface` hook, including rendered Shared Slot context
and all/light/dark/auto precedence. Drawer labels and links inherit foreground;
active/hover fills mix 10% current text over the slot surface when slot text is
set. The navbar toggle hover/focus fill follows the same treatment. Explicit
navigation block colours and later custom CSS retain precedence. This introduces
no separate link, muted-text, border, hover/focus or embedded-application controls. From CMS 1.163.1, saved values also expose local
`--wb-cms-slot-background` / `--wb-cms-slot-text` tokens. Custom slot CSS may use
these with existing-colour fallbacks to defer to Appearance while preserving
unset colours; the CMS never rewrites site assets automatically. Appearance Save
applies site-wide immediately and does not publish a page or change a Shared Slot
binding.

From CMS 1.163.1, Site design previews an eligible published public page in an
enabled site locale (prefer the global default locale). Prefer its public home
page, otherwise the first eligible page by ID. Exclude protected, draft, system,
Shared Slot source and other-site pages. Reuse the public presenter, layout,
Shared Slot resolver and navbar promotion with static native content/media and
custom CSS. Both sides use identical source content. Before render context,
application asset collection and URL prefetch, detached blocks replace executable,
plugin, interactive and provider-bound content with an omission notice. Dynamic
bindings/loops never query a provider. Scripts/actions remain disabled by the
preview layout, inert body, sandbox and CSP. No content, ownership, workflow or
appearance writes occur. Sites without an eligible page retain fixed samples;
empty sites retain a block sample until slots are used.

Desktop and Phone use real 1440×900 and 390×844 viewports scaled into their cards,
so comparison width does not trigger a mobile breakpoint in Desktop. Each slot
has a text/background contrast row; transparent ancestors are composited for
inherited background display. Images, transparency effects and special block
colours may remain unmeasurable or require real content review. Measurements,
preview mode and viewport never persist defaults. Specific-mode inherited values
are displayed only in the matching preview mode; reset returns that property to
the applicable existing/common styles.

Slot colours travel with Appearance through site cloning and export/import.
Nonempty slot colours use appearance payload schema 2 with portable slot slugs,
mode, background and text; schema 1 remains accepted and exported when no slot
colours are saved. A destination must support schema 2 and have the matching slot
types before importing slot colours (CMS 1.163.0 or later). Missing/invalid slots or duplicate slot/mode
rows fail rather than losing settings. Replacing appearance from a legacy payload
clears the target's slot overrides; preserving target appearance preserves them.
Page and Shared Slot revisions do not snapshot site-wide slot colours. Schema
rollback refuses saved rows; fresh/upgrade migrations repair missing unique/FK
constraints on retry without discarding saved values.

Choose block type opens the shared illustrated picker to edit defaults
for that type across this site. It does not edit a placed block, rewrite Shared
Slots or change page publication. All 60 published core types expose their real
root; Card, Quote, Hero, CTA, Content header, Stat card, Alert, Contact form,
Comments, Rating, Column item and the delegated Feature item also expose owned
title/body parts where present. Seven draft legacy types remain unavailable for
new selection. Native media controls and embedded application interiors remain
outside the owned surface. Host renderer overrides must retain the style hooks. Blocks without a resolved
type emit no new style attributes.

The left controls come from relational property/option/context/label rows.
Seeded bindings cover background/text/border colours, border width/style, radius,
padding, font, font size, line height, alignment, opacity and container gaps.
Non-root parts expose text and typography; Application omits inherited text and
font controls for its iframe. Heading font size distinguishes H1–H6. Button link
can target all variants, primary or secondary. The panel shows one editable
context per property for the selected variant, falling back to an all-variant
context where the property has no variant-specific context. All/light/dark modes and
normal/hover/keyboard-focus/pressed colour states have separate contexts.
The initial panel edits the all-width context; preview width changes only the
scene viewport. Registered narrow/wide contexts are available through the API.
From 1.160.2, browser-measured inherited values populate visible controls while
separate submitted values retain empty inheritance until the operator edits.
Fractional computed sizes remain visible and native stepping starts there;
unitless line height is derived from computed line height/font size. Mixed or
unrepresentable scalar values remain visible as inherited text/placeholders,
not guessed overrides. Reset restores inheritance; merely loading, resizing or
changing preview mode never pins defaults. Explicit submitted values remain
server validated, including invalid/incomplete numeric input. Desktop settings
have a named keyboard-focusable scrolling region beside the preview. Narrow or
short layouts provide a Preview anchor. The preview header's Values and changes
icon button (`list-checks`) is available for site and block-type settings. It opens a shared, named
modal: Setting, Saved value, Current appearance, Edited appearance and Status.
Site rows include the preset, palette, fonts and every slot/mode colour, including
Header/Footer. The table keeps receiving measured values when the shared overlay
manager moves its dialog. Edited cells show measured values, or explicit draft
values when measurement is unavailable. Changed status includes submitted override
changes even when the effective appearance is identical. Computed differences
also count as changes; changed edited cells use accent-coloured bold text and an
assistive change label, without a background fill. Closing either inspection
modal does not save or discard the staged settings.


Properties can be added in SQL using existing typed controls, allowed bindings
and declared renderer parts. SQL labels/options support locale rows with English
fallback. New CSS behavior or a new renderer part requires code. No arbitrary
selector, CSS value, JavaScript or JSON settings bag is stored. Unsupported or
retired overrides remain inert and visible; reset type also removes those rows
when saved. Synchronization does not replace installation-owned properties. An unused schema
can be rolled back; rollback refuses to remove saved values, history, defaults
or custom definitions. Restore a verified backup for a data-bearing rollback.
Migration retry repairs missing unique/primary keys and foreign keys without
deleting saved values.

Current and Edited preview render identical fixed, unsaved samples with active
theme, palette, saved defaults and applicable site CSS. Edited adds only the
candidate form values. Customer scripts, visitor actions and remote data binding
are suppressed; a script-free sandbox/CSP protects the scene. The preview is a
static style comparison, not a full interaction or content check. Computed values
are advisory browser observations. The Contrast button immediately before the
preview mode menu uses the `palette` icon for colour-pair inspection. Both
inspection buttons have localized accessible names and shared hover/focus
tooltips, without browser title tooltips. Contrast opens a native named modal, with contextual help and separate
text/link/button rows for block types or text/background rows per site slot.
Measurements continue to update after the shared manager moves the dialog;
4.5:1 is a normal-text reference, not a complete
accessibility verdict. Unmeasurable pairs do not pass automatically. Ancestor opacity, filters,
backdrop filters and blend modes make the pair unmeasurable even when the local
background is opaque.

Save applies immediately using a site/asset lock, typed validation and optimistic
revision/dependency checks; no-op saves do not add events. Cancel discards unsaved
values. Field/type reset stages inheritance until Save. Absent SQL override means
inheritance, never a copied theme value. Events record revisions and actors but
are not complete appearance restoration snapshots. Page/Shared Slot revision
restore does not restore global styles. From 1.160.1, saved palette CSS and block defaults share a site-scoped
content-addressed `/cms/appearance/{site}/{sha256}/appearance.css` resource, after
theme CSS and before custom site CSS, without `!important`. SQL remains the
authority. Rendering atomically creates or repairs the derived file in
`storage/app/cms/appearance`; unchanged content retains the URL and file. Old
files remain for cached pages. The public resource verifies its checksum and
uses CSS MIME, nosniff, immutable caching and ETag/304 responses. Missing or
corrupt resources return 404 until a fresh page render repairs them. Multi-node
installs must share the generated-file directory. Appearance/theme candidate
previews use document-local data-URL stylesheets and never write shared files.
Block selector targets use `data-wb-style="type.part"`; existing type, part,
variant and explicit-setting hooks remain. The public body scope, context
qualifiers and explicit-setting exclusions still constrain each rule. Host
head overrides must adopt the stylesheet link, and custom block views must
retain the combined hook. Cascade and explicit settings can affect the result. Existing explicit text alignment on Heading, Plain text and
Content header remains protected. No override rows emit no new style rules.
From 1.160.2, compatible adjacent declarations share a rule; order, duplicate
declarations, shorthand/longhand relationships and mode/state/viewport/variant
contexts are retained. The native renderer's bounded explicit-setting bindings
retain exclusions; plugin/host view overrides retain the conservative per-binding
guards. Different guards and contexts are never merged merely to reduce size.


Assets continues to own CSS/JS and font files. Appearance selects declared site,
active theme and system font stacks; missing saved fonts are retained and shown
as unavailable, but are not emitted as active site overrides. It does not upload
files or alter custom CSS. Theme format 1 remains CSS based. Format 2 adds up to
400 literal typed `style_defaults` descriptors within a 65 KiB manifest; each
identifies type/property plus optional mode/state/variant/viewport and value.
Installation validates and writes immutable relational profile/default rows.
Installation alone does not activate a theme. Site overrides survive theme
switches; theme restoration does not roll back these overrides. Token-reference
defaults are not part of this format.

Plugins can opt in through `PluginBlockTypeDefinition::appearance(parts,
sampleClass)` and `PluginBlockStyleSample`. Existing plugin interfaces remain
compatible. Parts are root/title/body with root required; samples must be unsaved,
site-scoped fixed scenes. Enabled declarations opt into the same renderer hooks;
undeclared/disabled plugins are not given editable style support. No plugin is
installed or enabled by this feature.

Site transfer exports format 2 with `data/appearance.json`, using portable
property/context descriptors rather than installation IDs. Import accepts old
format 1 and new format 2. A matching intact compatible theme version must already
be installed; unsupported retained properties fail transfer explicitly. New-site
clones copy appearance settings by default; existing targets preserve theirs
unless `with_appearance` is explicit. Custom CSS/font files remain the separate
Assets workflow and clone reports this dependency. Full site export's existing
media/file option governs file transfer. The appearance payload is interchange,
not persistent JSON authority.


### Site fonts and asset recovery

Admin Assets has CSS, JS and Fonts tabs. Font upload opens a native modal from
the Fonts card header; validation retains the tab and reopens the form. Writers
have an explicit Actions column with an accessible trash icon and the shared
native destructive confirmation modal. CSS/JS metadata precedes full-size,
icon-labelled History and Download buttons at the card's inline end.
A user with the existing site asset
read permission can download current CSS/JS and review retained revisions only
within an assigned site. Upload and restore also require site settings mutation
and the existing site asset write permission. These operations do not require
full-system backup access. Restore is explicitly confirmed, verifies the saved
SHA-256 and the expected current checksum, snapshots current contents (including
an empty file) before replacing them, and takes effect immediately. Existing
timestamp/checksum revision files remain readable. The configured asset revision
retention policy still applies; this history is not a full site backup.

CSS/JS history row actions use accessible review/download icons and a native
dialog confirms bulk deletion. The back action belongs to the page header. Bulk
deletion requires the existing site asset write and site-settings mutation
permissions; a selection contains 1–100 distinct revision IDs of that site/type.
All IDs are checked before deletion, symlinked history directories are refused,
and the current public files and fonts are never deletion candidates. The shared
site mutation lock serializes deletion, save and the complete restore operation.
System settings → CSS/JS history owns `system.site_asset_history_limit`, bounded
to 1–1000 with a default of 5 saved versions per site and per CSS/JS file. On the
next successful save or restore, excess snapshots are permanently removed;
saving the setting or installing the update does not itself purge old history.
Existing age/minimum cleanup remains independent. Cleanup failures after saving
retain the saved outcome and surface persistent panel errors (the API asset
payload carries `history_cleanup_failed`). New snapshot IDs include six
microsecond digits after the original 14-digit timestamp to retain rapid saves
in order; both timestamp forms are readable and deletable. History and version
screens share one localized title for browser, heading and current breadcrumb:
`Assets: CSS history` for one site, adding the named site before the history
context for multiple sites. A version adds its saved timestamp. Site names are
not repeated as subtitles on these two screens.

Fonts are immutable WOFF2 binaries, at most 2 MiB each, in the site's own
`site/{handle}/fonts` directory. Upload validates the extension and bounded WOFF2
header, derives a safe descriptive filename with a SHA-256 suffix and deduplicates
identical bytes. It neither activates the font nor changes CSS. The returned
`css_url` is relative to `css/site.css`, so site export/import and handle changes
preserve the reference. Existing site exports and full-system backups include
these files. Confirmed deletion of unused files requires the existing write and
site-settings mutation permissions and the expected font checksum. Current
canonical CSS/JS and retained CSS/JS revisions are scanned for filename or hash
references, decoding URL and CSS escapes; references or damaged history stop
deletion. Site file writes, font uploads and deletion use one site-scoped
filesystem lock. There is no font overwrite operation; saved CSS revisions
keep their font dependencies. Independent backups retain deleted files.
No external font host, plugin or persistent JSON
metadata is involved.

The Internal Content API exposes GET/POST `/sites/{site}/fonts`, DELETE
`/sites/{site}/fonts/{font}`, GET
`/sites/{site}/assets/{type}/history`, GET
`/sites/{site}/assets/{type}/history/{revision}` and POST
`/sites/{site}/assets/{type}/history/{revision}/restore`. Reads require
`site-assets.read`; uploads/restores/deletion require `site-assets.write`. These are
system-token operations owned by an active Super admin and respect an explicit
allowed-site list. Font deletion requires `confirmed: true` and the non-null
`expected_checksum`; it uses the same reference protection as the panel.
Restore requires `confirmed: true` and a present nullable
`expected_checksum`. Missing, foreign-site, wrong-type or invalid revision IDs
are not readable. The existing CSS/JS PUT also accepts explicit empty contents;
the 300,000-character editor/API limit remains unchanged.

DELETE `/sites/{site}/assets/{type}/history` uses the same system-token and
allowed-site rules, requires `site-assets.write`, `confirmed: true` and
`revision_ids: [...]`, and returns the verified `deleted` count. This does not
grant site users access to system updates, installation backups or automation.

Site backups are available from the assigned site's overflow menu through
`/webadmin/sites/{site}/backups`. The panel creates and downloads the existing
portable site-export format with media and site files included. It is not a
database/full-installation backup and adds no import or restoration authority.
The delegated listing is restricted to that site, and a download rechecks both
the live site permission and the archive's site ID. Status is shown without
system-only logs or archive filesystem paths. Native exports/imports and full
system backups remain system-owned.

`cms.site-backups.read` allows listing/download; `cms.site-backups.create`
additionally allows creation and requires read access. Both are part of fresh
standard Site Admin and Editor role defaults. A transactional, one-time upgrade
adopts them only for the existing protected standard roles, increments changed
role versions, preserves unrelated grants and custom roles, and never restores
later revocations on retry. Administrators can edit both permissions in the
native role editor. This change grants no personal API capability. Creating
packages is throttled and archive names include an export ID to avoid same-second
collisions. No cron, daemon, plugin or new persistence schema is required.

### Catalog installation and updates through the Internal Content API

Theme and language packages can be obtained directly from Extensions through
`GET /webadmin/api/themes/catalog` and
`GET /webadmin/api/language-packs/catalog`. Reads never install or update a
package. Theme listing accepts `page` and returns compatible releases and local
installation state; language listing prefers native CMS source compatibility,
with exact running-version matching retained for legacy releases.

Use `POST /webadmin/api/themes/catalog/{handle}/install` or `/update`, or
`POST /webadmin/api/language-packs/catalog/{code}/install` or `/update`, with
JSON `version` and lowercase SHA-256 `checksum`. Theme operations require
`themes.manage`; language operations require `panel-languages.manage`. The
existing package policies require an installation-wide system token owned by
an active Super admin. Personal or site-limited credentials cannot manage
installation-wide packages. Catalog publisher credentials are not CMS tokens.

Installation downloads the selected package and verifies the requested checksum,
manifest identity and compatibility before using the native package installer.
Install/update state conflicts return 409. Invalid or changed artifacts return
422 with a diagnostic operation reference. Theme updates install a separate
version and preserve every site's selected appearance. Site preview and
confirmation-based activation remain separate operations. Language updates
preserve personal/default language choices and the exact CMS source contract.
When a newer language package version contains identical verified bytes, the
installed release version still advances without rewriting translations. Older releases are also rejected under the SQL package lock, including when their artifact bytes match, so a concurrent stale request cannot report a downgrade as successful.

From 1.151.7, panel catalog forms, installed-package updates and Internal Content
API writes share `InstallCatalogExtension::execute`. `CatalogPackageSelection` records
selection intent independently of transport: native catalog installation or
reinstallation, a freshly revalidated installed-list update, explicit install,
or explicit update. The installed list must still match the current compatible
candidate's version/checksum. Explicit install requires an absent package;
explicit update requires an existing package and a higher known release version.
Unknown historical language release versions retain their existing handling.

A theme API request can pin a particular newer release even if the latest
candidate has advanced. The native theme catalog form selects its version and
resolves that version's fresh checksum; API and installed-list requests also
require the submitted checksum to match. Language packages keep their native
source-compatible preferred-release selection and exact version/checksum check;
an API pin does not introduce arbitrary historical language downloads. Native
catalog resubmission remains idempotent while explicit update and installed-list
update reject an already-current selection.

All paths dispatch through the same action to the existing type-specific
catalog client and native installer. Manifest/size/checksum/source compatibility,
SQL safeguards, retained theme versions, selected site appearance and personal/
default language choices remain authoritative there. Authorization, redirects,
field errors and API status/JSON adaptation remain channel responsibilities.

Plugin publication/install/update APIs remain unchanged.


## Background system update API (1.145.0)

The `1.153.5` preparation updater supports a later signed CMS release that raises
the Laravel requirement. It resolves Laravel and its dependency graph in an
isolated Composer workspace within the host's existing requirements, preserving
unrelated root packages and platform settings. Required downloads and permission
checks precede application changes. Framework changes retain the complete vendor
tree for recovery through runtime verification. An incompatible host pin or
unwritable affected file blocks apply; no CMS token gains hosting/root authority.
The normal update chain supplies preparation before the stricter release.
Dependencies whose versions, source references and distribution references remain
unchanged retain their complete existing lock records, including repository URLs.
This preserves the metadata Composer retains for unchanged installed code while
keeping exact final installed metadata verification; changed identities still
undergo the same scope and artifact checks.

Installation-wide system tokens with `system-updates.run` can select
`execution: background` on `POST /system/updates`. The response is HTTP 202
with a durable receipt; the same detached worker used by the panel executes
one approved target/checksum through the shared backup, verification and
recovery engine. The legacy default remains synchronous. Exact retries return
the same receipt and never launch a second worker; changing approval or
execution mode under the same key is refused.

`GET /system/updates/operations/{operation}` with `system-updates.read` exposes
receipt-scoped phases and durations, worker state, attention reasons, stable
failure codes and sanitized terminal results. A read does not start, resolve or
retry work. Unknown evidence is not success or verified stoppage. Maintenance
may temporarily return 503; retain the same receipt rather than starting again.

The panel groups related unfinished records and separates recorded status from
verified activity. Related identifiers and saved evidence open in the shared
native modal, keeping the Actions column compact; resolution requires a bounded
operator review note in its own native dialog. Its explicit **Check and resolve interruption** action and
`POST /system/updates/operations/{operation}/resolve-pre-apply` require existing
system authority and a review note; the API also requires `confirmed: true`.
A non-chain backup-only interruption, or a chain whose current step has a
finished failed backup-only journal, may qualify. From CMS 1.148.10, chain review
also requires a contiguous plan, matching run/step worker identity, unchanged
current checkpoint, completed successful earlier steps and untouched queued
later steps. Stopped same-host workers, ordinary acquired admission/run/worker/
backup locks, matching runtime and Composer metadata, ready chain schema, and
absence of maintenance/recovery copies remain mandatory. No forced unlock, database restore or update occurs.
The current failed step and its parent/related receipts retain failed status
with a relational review audit; earlier successful steps, original exit times,
logs and partial backup evidence remain intact. Queued steps are not executed.
A newly failing chain can leave its own maintenance automatically only after
fresh-process verification of the same proven backup-only checkpoint. Uncertain
checkpoint verification retains maintenance and blocks another update. The
default direct MySQL dump timeout is 600 seconds; an explicit
`CMS_BACKUP_DUMP_TIMEOUT_SECONDS` value remains authoritative. Later phases, unknown or
live workers, held locks and changed installations require manual recovery.


## Opt-in card media

`card_media` is a core image block, independent of the parent card background.
One managed image belongs to a card, directly or through its Header, Body or
Footer region. Placement is selected through native radio cards with miniature
layout diagrams. Options are hidden (retained), top, header-first, body, header,
footer, bottom, start, end and overlay. Fit, aspect, thumbnail size, background,
focal percentages and horizontal width are independent typed relational settings.
Native image translations keep caption and alternative text separate. The existing
media picker, responsive/mobile sources and shared Gallery Viewer are reused.
Placement writes preserve the media block identity and move it transactionally;
duplicate managed images and ambiguous duplicate target regions are rejected.
Old cards, generic Image/Gallery blocks and historical aspect-auto sizing remain
unchanged unless an image placement is explicitly enabled. Linked cards never
receive nested interactive media. API/MCP authoring, revisions and import/export
use the same core type and typed settings declarations. Layout styling uses the WebBlocks UI card-media frame API and remains owned
by the shared UI runtime.

## Installation UUID and full recovery

Installation identity uses the existing scalar `telemetry.installation_id` system
setting. Upgrade preserves the UUID before retiring the six identity tracking
and eight recovery tables. Fresh installs do not create them. Identity reads do
not create UUIDs; relocation preserves the value and an explicit fork uses a
new one. No machine/storage fingerprint is required. Existing management
response fields stay compatible; retired tracking lists are empty and unknown
timestamps/counters are null. Private catalog credentials remain separately
stored and paired. Forks require private catalog pairing again and reject
configured Publisher test credentials before mutation.

Full backup/restore retains all content and complete page/Shared Slot revision
snapshots. MySQL uses native dump/import tools. SQL format preflight reads at
most 64 KiB and is not a SQL sandbox; only trusted, authorized backups may be
restored. Full-archive SHA-256, path/manifest validation and the process-held
backup lease remain. Restore requires file-based Laravel maintenance mode,
creates a full pre-restore safety backup and enters maintenance before import.
Failure retains maintenance mode and the safety archive; recovery uses that
archive rather than persistent identity checkpoints. Existing recover,
replace-content and clone choices keep their UUID selection semantics.

## Installation private catalog connection

Super admins manage a single official Extensions private catalog connection at
`/webadmin/plugins/catalog-connection`, also linked from Plugins and its catalog.
The screen shows a durable SQL installation UUID and canonical application URL,
connection state, expiry and last check. Register the UUID/URL and assign unlisted
plugins in Extensions before entering its five-minute, single-use pairing code.
Pairing requires no installed plugin. Successful pairing replaces the encrypted
SQL credential; failed pairing retains the existing credential. No stored token
or signed artifact URL is exposed through connection or catalog API responses.

From 1.158.0, the Plugins page header places Private catalog connection beside
Browse plugins. One Connection card displays status and, when configured, a
compact table of connection name, access expiry and last check. Disconnected or
invalid connections show the code form; a connected installation can open
Reconnect explicitly without a remote read. Pairing failures retain the form and
existing credential without flashing its code. Independent native UI accordions
hold pairing instructions and installation identity; UI owns their chevrons and
browser-owned open state. Check, Connect/Reconnect and confirmed Disconnect stay
in the owning card footer. The shared UI runtime is pinned to 2.47.0, retaining
its light/dark dropdown open, hover, selection and keyboard-focus states.

`GET /webadmin/api/plugins/catalog-connection` reads safe status. POST the same
path with `/pair` (`code`), `/check` or `/disconnect` to manage the connection.
All four endpoints require `plugins.manage` on an installation-wide system token
owned by an active Super admin. Personal and site-scoped tokens cannot use them.
The web and API transports share the policy and action. Reads do not pair,
check the remote server, install a package or change activation state.

The client merges entitled unlisted packages into normal catalog list/detail
and installed-update metadata. Requests evaluate consumer CMS, PHP and Laravel
versions and send installation credentials only to the official Extensions
origin over HTTPS, without redirects. A loopback-only origin override is honored
only in local/testing environments. Public catalog configuration and legacy
endpoints retain their existing contract. Private failures have explicit source
availability and persistent feedback; they never become successful empty private
results or prevent public catalog operations. A valid connection with no assigned
packages is an available empty private source.

Private packages use the native checksum-verifying ZIP installer, compatibility
and migration checks. First installs remain disabled; updates preserve the enabled
state and existing rollback behavior. Disconnect removes the local encrypted
credential and attempts remote revocation. An unconfirmed remote revocation keeps
a visible warning directing the operator to Extensions. Installation UUID survives
disconnect. Revoked catalog access never disables or deletes installed plugins.
Connection scalar records reuse the existing SQL system settings table outside
its readable/exported settings allowlist; no schema migration is required.

### Extension installation dates (1.158.0)

Installed plugin and native language-pack lists show Installed on in the panel
time zone. Nullable SQL `installed_at` columns record successful first native ZIP
installations in UTC. Plugin dates belong to the handle's root-scoped lifecycle
row (empty version), not an activation or retained package version. Updates,
checks, enable/disable and source-compatible language-pack refreshes preserve
the date, including an unknown date. Successful removal clears the plugin date
or removes the language-pack row; a later fresh installation records a new date.
Failed installation does not record a success date. Application-registered or
historical installations without evidence show Not recorded; no file/activation/
upgrade time is inferred. The language-pack list API adds nullable ISO 8601
`installed_at`. SQL datetime values are parsed explicitly as UTC before panel
time-zone conversion, independently of the host's default PHP time zone.
Fresh and update migration paths add each column independently
and preserve data on partial DDL retry. Migration rollback retains recorded dates.

The installation-date heading is Installed on for themes, plugins and language
packs, with matching bundled translations. Technical `installed_at` identifiers
are unchanged. Theme rows describe an installed version and use that version's
existing creation timestamp; plugin and language-pack rows retain their existing
first-installation date semantics.

The Sites index also shows Created on from the existing site `created_at`
timestamp, with an explicit unrecorded state when it is absent. Known dates use
the panel time zone and native `time`/`datetime` markup. The shared server-side
sorting allowlist includes `created_at`; the existing primary-first/name default,
access scope and pagination are preserved. No schema change or inferred date is
introduced. The shared administration list-date convention below governs presentation.


### Administration list dates and labels (1.159.0)

Administration dates share `AdminDate` and native `time[datetime]` rendering,
with the panel/application zone labeled once beside each date-bearing table.
Normal records show YYYY-MM-DD HH:mm; operation, revision and security history
shows seconds. Values are LTR-isolated without mutating their source timestamps.
Created on, Updated on, Installed on, Saved on and event-specific headings name
the actual source. A generic updated_at is not a separate human editing event.
Missing data is Not recorded, an event that never happened is Never, and a field
that does not apply is Not applicable; operation history also distinguishes Not
started and Not finished. Update history uses separate started_at and finished_at
columns without coalescing them. Storage, date inputs and API formats are unchanged.

Sites and Users add sortable Created on columns using existing created_at fields.
Pages and Media offer created alongside updated as optional personal-view columns;
the standard view includes both. Existing stored views retain visibility and
filters without adding fields to their saved configuration. Normal list sorting,
authorization and pagination remain server-owned. Ordered definition/settings
matrices and daily statistics retain their domain meanings rather than synthetic
lifecycle dates. No new schema or JSON persistence is introduced.

Collection creation actions (Add/New, import and upload) stay beside the list/card
title. Navigation can stay in the page header. Each collection count appears once
beside its list title, with matching/total scope stated when different. Native
row actions remain in Actions. Name, Title, Subject and Label retain distinct
record meanings. CONTRIBUTING.md and the separate documentation repository's
administration UI ownership rules record this contract.


## Shared structural mutation and metadata lifecycle (1.151.8)

Panel block forms, delete/step moves, panel and API sibling reorder, API
page-slot block create/delete, and MCP draft structure mutations share
`MutatePageBlocks`. `UpdateBlockContent` delegates its existing content-edit
lifecycle to the same action. Owner locking, SQL writes, modification time,
personal user attribution, Shared Slot assignments and result revision capture
are atomic. Capture failure rolls back the mutation and audit fields. A panel
step move without a destination remains a no-op. API system calls have no
personal actor; personal bearer calls retain their delegated user. MCP retains
its draft-only scope, consent, version/base and editable-block restrictions.

Panel and API Shared Slot metadata creation/update, including content plans,
share `SaveSharedSlot`. Source-page synchronization, assignments, actor fields
and metadata/status revisions run in the same transaction. `SharedSlotMetadata`
admits active Page Layout handles plus the record's existing selection, allowing
unchanged inactive/historical references but refusing new unknown/inactive
selections. Omission preserves a PATCH field; explicit null/blank clears the
layout. Site transfers are also available through explicit native management API capabilities with installation-wide Super admin token authority. Existing slot-type and permission
boundaries remain unchanged.

`BlockLinkUrl` defines new editorial link admission for panel buttons, typed
settings/content plans and existing-block API `url`/`settings.url` aliases:
internal root paths, nonempty anchors, valid HTTP(S), nonempty `mailto:` and
`tel:` destinations, at most 2048 characters, without control characters,
backslashes or protocol-relative URLs. Setting-backed links update the same
canonical destination; explicit top-level `url` wins if both aliases are sent.
Omission preserves and null/blank clears supported API links. Unchanged
historical settings and the public legacy read fallback remain intact. MCP
block-copy editing does not gain a URL-writing permission or tool.


## Shared plugin catalog, site and global locale writes (1.151.9)

`InstallCatalogPlugin` selects a fresh catalog detail once, dispatches to the
native install/update bridge and performs the matching runtime refresh for both
panel and API. Compatibility, immutable versions, artifact integrity and SQL
setup remain native installer responsibilities. Initial API installation may
register routes in the current request; the panel follows its redirect. Updates
publish only the incoming package's static assets and clear compiled views,
without loading new provider classes over the already-loaded version. Activation
and setup remain separate; channel authorization and error/status/redirect
formatting stay in adapters. Catalog unavailability is a shared typed outcome.

`SaveSite` owns atomic site persistence and optional locale replacement. Narrow
API PATCH fields retain omission/clear behavior; full panel forms retain their
validation, ACL/schema adaptation and public-directory handling. Locale-only
writes do not save unrelated site fields. A replacement must explicitly choose
`SiteLocaleSelection::Interactive` or `Automated`. Both keep the global default,
validate identifiers and use `SiteLocaleAssignments` for the pivot write.
Interactive selection may retain already-assigned disabled locales and
intentionally detach languages with content; automated selection requires all
selected locales globally enabled and refuses removal while page translations
remain. New disabled assignments are refused on both paths. SQL failure rolls
back site fields and partial pivot changes together.

`SaveLocale` owns global locale creation/update and panel enable/disable/delete
transactions. Models continue to enforce primary/default invariants for other
callers. Global default changes retain one enabled default, site assignments and
the system default-language setting in the transaction. Full forms can enable a
disabled language when promoting it; the API requires an explicitly enabled
default state. API partial updates preserve omitted fields and selected catalog
options keep their canonical code/name. Personal delegated API tokens still
cannot write global locales. No MCP management tools or scopes are added.

## Shared media, slot and page write lifecycle (1.151.10)

`MediaUploader` uses the common actor resolver when an uploader was not supplied.
Personal API file uploads and remote fetches retain the delegated user, matching
panel and MCP ownership and immediate read access to unused uploads. Existing
media is not reassigned. Bearer requests resolve only their delegated identity;
system tokens never inherit an ambient session user. MCP retains its base64,
size, file-type, site and explicit consent restrictions.

Shared Slot API block creation uses `MutatePageBlocks`; panel status writes and
Shared Slot API publication use `UpdateBlockStatus` with the same mutation
lifecycle. Owner locks, assignments, modification time, actor and revision are
atomic. Failed capture rolls back content and both owner records. Empty or
already-published scopes make no owner/revision write. Initial Shared Slot
content-plan creation retains its single completed aggregate snapshot.

Existing-page slot synchronization uses `PageLayoutSlotSyncer::syncMissingSlots`
in panel and API, including owner attribution and revision. It adds only missing
automatic slots and leaves optional Columns sidebars, existing content and
bindings intact. Repeating a completed sync is a no-op. Initial page creation
continues to use `seedInitialSlots` within its aggregate operation.
`WritePageSlotSource::save` wraps the common source writer with owner locking,
actor and revision; panel source edits, API source changes and standalone API
Shared Slot binding use it. Content plans keep their complete result revision.
Protected Main, consent, compatible bindings and channel authority remain.

`MutatePage` provides the atomic page owner/revision boundary used by
`SavePageSettings`, `SavePageTranslation`, `WritePageAsset` and slot source
writes. Page and revision use the same personal actor or no personal actor for
system tokens. Full panel fields, API PATCH omission, staged translation route
proposals, changed-only form metadata and MCP draft/version/base/consent guards
keep their existing meanings. No new MCP operation or capability is introduced.

Panel and API CSS/JS page assets share path/order/flag rules and write actions.
Paths must be strings of at most 2048 characters satisfying the existing local
`/site/` CSS/JS path contract; sort order is a nonnegative integer and supplied
flags must satisfy Laravel boolean validation. Malformed input is rejected with
422 rather than silently coerced. API PATCH preserves omitted fields; panel
forms retain full-form defaults. Executable assets remain system-authorized and
unavailable through delegated personal API tokens.


## Native management API authority and operations (1.152.0)

Native installation administration uses explicit operations registered by `NativeManagementOperations`. Writes share their panel controller, FormRequest, action/service and native policy. Curated reads reuse native models, queries and services; JSON responses contain safe structured results rather than redirects. The current OpenAPI advertises request bodies, path/query parameters, confirmation headers and explicit capabilities. Existing `GET /sites`, `/sites/{site}/domains`, `/page-layouts` and `/block-types` are included. Branding PATCH discovery includes all six native palette/font fields in addition to display/media metadata.

New management capabilities are opt-in, excluded from default and personal/legacy token grants. Native management routes accept only installation-wide system tokens owned by active Super admins retaining system access; personal/site-scoped/revoked/expired tokens and demoted/inactive owners are refused. A browser session does not lend authority to a token. Existing delegated content/site/workflow APIs retain their own scope. Dangerous lifecycle requests require `X-WebBlocks-Confirm: 1` in addition to native acknowledgements. Existing API activity logging records route/capability decisions without request payloads or secrets.

Settings have separate `system-settings.read/write`, `mail.read/write/test`, `mcp-settings.write` and `request-security.write` authority. Mail reads expose only redacted summaries and readiness; SMTP username/password are never returned. Test mail is an explicit send. General and mail section writes cannot cross capabilities. Verification templates retain escaped text, allowed placeholders and synthetic read-only preview. MCP settings change availability/allowed scopes without changing account consent, connection grants or draft restrictions. User/role/API key, sign-in, 2FA policy/enrollment and account recovery management remain panel-owned.

Definition creation/update requires `definitions.write`; deletion of optional layout slots/custom block types requires `definitions.delete` and confirmation. Native layout/slot validation, parent ownership and system protections remain. API edits reject slot wrapper HTML fields and preserve existing wrapper HTML during other slot edits. Custom block types cannot acquire `is_system` through client input. Definition registration neither installs renderer code nor expands supported block APIs. Native panel has no page-layout deletion operation and none is exposed.

Dynamic authoring reads return native destinations, targets and a page version. Draft writes use `dynamic-content.write`, existing source access/template/binding validation, a locked stale fingerprint and normal revisions. Published pages first need native staged preparation. Configured preview renders the actual unsaved design with separate available/empty/denied/invalid/unavailable states and never saves it. Automatic rule configuration uses `automatic-pages.write`; activation/pause requires separate `automatic-pages.activate`, confirmation and native digest/revision. Existing public-route and source checks remain. No configuration request implicitly activates a rule.

Site creation/full-form update uses `sites.manage`; domain/primary inputs additionally need `domains.write`. Clone uses separate `sites.clone`, explicit confirmation and native dry-run/options; overwrite additionally requires `sites.promote`. Site deletion requires `sites.delete`, native inspection/acknowledgement and confirmation. Promotion accepts uploaded packages, returns a safe stored plan and applies only with `sites.promote`, confirmation and its plan token. API admission consumes the existing relational plan once under its row lock before side effects, then invokes the same native applier. A failure or transport loss requires inspection of the target/backups and a new reviewed dry run, never an automatic replay of the consumed plan. An admitted runtime failure reports `requires_attention` and `effects_may_have_committed` without claiming the target stayed unchanged. Transfers expose list/detail/download, export, inspect, synchronous/resumable import and cleanup under `site-transfers.read/write/delete`; import execution/steps additionally require `domains.write` for package-carried aliases. Clone domain changes/clearance retain `domains.write/delete` checks. HTTP imports reuse the same bounded step lock, saved options and committed recovery state; passive reads never execute work. Responses omit archive paths, raw manifests and logs. Native lifecycle routes preserve existing HTML using their own operation permissions; new/direct HTML authoring stays refused. Automatic activation retains native source/template/digest checks without a site-wide HTML ban.

Jobs expose code-owned definitions, saved progress, supported manual starts/steps/transitions and optional automation schedule/disable under separate `jobs.read/run/automation.write`. No HTTP command/argument injection or new runner exists; CLI-only jobs remain refused. Scheduler credential rotation stays in the panel. Search rebuild uses `search.rebuild` and confirmation. Icon catalog updates require `icons.write`; plugin appearance uses existing `plugins.manage`, native icon validation and `PluginAppearancePolicy`, without install/activation authority.

Backup metadata/progress, explicit background creation, validated upload, dedicated-capability binary download and deletion use the existing managed archive resolver, operations lease and native retention/recovery protections. Reads omit paths, output and raw errors. New upload/download/recovery authority is separate (`backups.upload`, `backups.download`, `backups.restore`) from cleanup/read/default content grants. Full restore requires acknowledgement plus an approved SHA-256, verified under the existing backup lease before the native engine creates its safety backup and restores the snapshot. Archive checksum/validation is not a general restore-integrity certificate. After an unknown transport outcome inspect saved lifecycle state before retrying; creation endpoints do not invent idempotency receipts, and native resumable operations continue their original record. No new persistence schema or replacement JSON authority is introduced.

Full database restore is a distinct, explicitly authorized native recovery operation at `POST /system/backups/{backup}/restore`. It requires `backups.restore`, an installation-wide system token owned by an active Super admin, `X-WebBlocks-Confirm: 1`, `acknowledge_restore_risk: true` and `expected_checksum`. It can replace historical HTML, users, roles, API credentials and 2FA state from the selected snapshot. Direct user/role/API key CRUD, authentication policy/enrollment and account recovery management remain panel-owned. A restore engine failure reports `requires_attention` and `effects_may_have_committed` without raw diagnostics or a rollback claim; inspect saved state before retrying. No live restore or content publication is implied by capability discovery.


## Page restore-to-draft API (1.152.0)

`POST /webadmin/api/pages/{page}/restore-draft` uses existing explicit
`content.publish` authority and requires `X-WebBlocks-Confirm: 1`. It is a
page-scoped content operation, not installation-wide management. System tokens
retain their content capability and declared site limits; they never borrow a
browser actor. Personal tokens retain the intersection of token/user sites and
the native workflow permission: `cms.pages.unpublish` for a published page,
`cms.pages.return-to-draft` otherwise. This permission is checked again on the
fresh row under its transaction lock. The shared `PageWorkflowManager`
authorizer also serves the panel; token grant selection permits the capability
for either exact workflow permission but grants no publish/archive permission.

Published, archived and in-review pages become draft. The native transition
clears publication/review timestamps, preserves editorial content, all existing
HTML, block states, translations, slots and assets, and captures one complete
`workflow_changed` revision atomically. Native page saves may advance translation `updated_at` bookkeeping metadata;
editorial values and block/slot states remain unchanged. Revision failure rolls
back the status change. Public page routing then returns 404. Already-draft retry is a no-op:
`changed: false`, `revision_id: null`, no new revision or page/content timestamp write. Normal token usage/activity
audit tracking still runs. Other responses include `from_status`, `changed`, updated page and revision identity.
Shared Slot source pages and revision candidates are unavailable; staged update
pages cannot use ordinary workflow. No page publication, account management,
new token capability, persistence schema or MCP tool is introduced.

## Shared-group media storage

From 1.154.2, installations with separate web and command accounts may opt in through
`webblocks-cms.media.shared_group_writes`, configured by
`WEBBLOCKS_CMS_MEDIA_SHARED_GROUP_WRITES`. The default remains false. For the
public local filesystem disk, missing public permission defaults become files
`0660` and directories `02770`. Explicit host permission maps, private visibility,
remote disks and Unix account ownership remain unchanged. The host must provide
a private setgid parent and group-writable process umask. Existing files and ACLs
are not repaired automatically.

`php artisan webblocks:media:check --shared-group --json` writes and reads bounded
synthetic files through the configured public adapter in a randomly reserved
media transform probe, then removes that probe. It preserves unrelated media and
returns sanitized JSON plus a failure exit status for unavailable policy, failed
writes, inadequate shared-group modes or failed cleanup. It does not disclose
paths, credentials or application data. The command checks its invoking account;
a hosting provider must separately verify the actual web identity. Local tests
with one account do not establish Linux cross-user ACL behavior.


## Brand media preparation (1.156.0)

Site Branding favicon selection prepares transparent PNG canvases at 16, 32, 48
and 180 pixels before saving. Complete source proportions are fitted without
cropping or enlarging source pixels. Public heads, including the package 404,
use the prepared sizes/types; existing unsupported selections retain their
original-URL fallback. Navbar/Sidebar Brand keep the 1024×128 logo box. Generic
Image blocks opt into the 1024×320 logo box through declared typed relational
`image_usage` (`content` default, `logo` or `decorative` opt-in), including Shared Slot sources.
No automatic reclassification, original replacement or workflow transition occurs.

The native picker adds purpose guidance, prepared light/dark previews, original
and output dimensions/bytes, vector and small-source notices. Opening a form
does not prepare brand outputs; explicit preparation/selection does. Inline
uploads return the stored media payload, add/select without reloading, and
retain unrelated form values. An upload is not a parent-form save. A failed
preparation retains the existing selection, while a confirmed upload remains
available in the library. Image-only pickers enforce image MIME types server-side.

Panel and API expose POST `media/{media}/prepare-branding` with `purpose` in
`logo`, `logo-large`, `favicon`. API requires `media.read`; delegated/session
requests retain record/site read scope, with 30 requests per minute. Preparation
writes derived cache only. Normal branding/block write permissions remain
required for saved selection. New raster assignments require valid public
PNG/JPEG/WebP up to 16 megapixels, supported GD codecs and writable storage;
failures preserve saved bindings. Existing SVG records remain vectors without
enabling SVG uploads. New system variants merge into older published maps
without overwriting configured entries. Image purpose upgrades require the additive 1.156.1 live/snapshot scalar-column migration; each column is checked independently for safe partial-DDL retries. No UI pin change.

Missing image derivatives are admitted before GD decoding using actual source
headers, a 50 MiB compressed-source ceiling, 64-million-pixel ceiling and
256 MiB estimated transformation ceiling from `media_transforms.limits`.
The remaining PHP memory budget can reduce the ceiling; the CMS does not
increase `memory_limit`. Input/output use temporary-file streams. Variants of
one source use a nonblocking Laravel cache lock; web workers need a shared
atomic-lock store for cross-request serialization. Busy, unavailable or
oversized conversions retain the original public URL; existing derivatives
remain reusable. Branding preparation keeps its 16-megapixel assignment limit
and preserves saved selections when preparation fails.

Site transfer archives retain their existing JSON fields and format versions.
Production exports use memory-sized SQL batches and temporary JSON files;
imports validate all entries before content writes and spool rows with
request-local disk-backed offsets. Resumed imports revalidate their archive.
File copies and handle rebasing stream their contents. Single JSON records and
metadata documents have an 8 MiB ceiling and conservative decoded-memory
admission; import also admits the saved identity maps before starting content
writes. A budget failure reports localized feedback and retains committed
progress. Page selection, native Shared Slot bindings and import phase order
remain intact. Temporary storage must accommodate expanded data; this does not
add a scheduler, queue service, database migration or new package format.

### Outlined administration selections

From CMS 1.156.6, page-layout, Card Media and gallery radio-card choices use
WebBlocks UI 2.45.0's `wb-radio-card--outline`, shared title and check indicator,
and responsive choice grid. Selected cards retain the normal surface and text
color; domain-specific layout/media diagrams remain CMS-owned. Native inputs,
accessible labelled groups, disabled choices, submitted values, recovery and
the owning form's save operation are unchanged. The check identifies selection,
not persistence, workflow publication or active runtime configuration. No
project-owned outline/check styles or choice-state JavaScript are introduced.

### Alert and button controls

CMS 1.167.0 bundles UI v2.49.0 for the opt-in button appearance/tone family and
soft/structured alerts. CMS-owned administration, authentication and recovery
controls use the new classes, keeping forms, payloads, permissions and native
modal contracts intact. The legacy feedback adapter excludes soft alerts while
retaining field-error and semantic-text contrast support. Embedded Publisher
Client views retain their compatible legacy classes and detailed progress.

Block visibility in page and Shared Slot block lists uses a compact native switch,
green when published and off when draft. Its localized accessible name identifies
the action and block. Activation opens a named native confirmation through the
shared modal trigger; the switch retains the saved state on opening or cancellation.
Only confirming submits the existing status endpoint with CSRF, locale and
return context; the redirect retains expanded rows and persistent results.
Plugin enable/disable buttons also require the native confirmation. Reversible
interruption uses warning; deletion keeps danger and existing typed confirmation.
No content record, Shared Slot binding or publication state is automatically migrated.

Feedback settings discovery advertises enum constraints. Invalid new choices
are rejected before writes; omitted PATCH fields preserve saved choices, and
null clears only explicitly supplied appearance/icon settings. Translation-only
panel edits preserve shared appearance, icon, tone, URL and target. Staged-page,
revision and export payloads retain these existing typed settings and shared
ownership rather than converting rendered classes into stored content.


## Persistent administration header (1.169.15)

Normal administration and extension recovery use the bundled UI v2.50.1
brand-first persistent header. One direct split header in the native dashboard
shell contains the sole product brand and a separate stacked navbar. The
external sidebar toggle follows the fixed sidebar-width brand column. Hiding
desktop navigation removes only the lower menu/footer and releases that space
to the main content; the complete header, divider and toggle stay in place.

The existing `webblocks-cms.admin.sidebar` browser preference, localized Show/Hide
action labels/tooltips, static panel icon, ARIA, inertness and keyboard/focus
behavior remain shared-runtime-owned. Mobile drawer state is independent of the
desktop preference. At 640 CSS px and below, the brand has a separate full-width
row; the drawer and backdrop start below the actual combined header, retaining
one close control, Escape and navigation-link closing. No host height measurement
or second sidebar controller exists. Existing public shell markup, authoring
fields, stored content, permissions and native Shared Slot ownership are unchanged.


## Accessibility behavior (1.170.0)

WebBlocks UI 2.52.2 supports Up and Down Arrow, Home and End in standard
dropdowns, including language buttons inside separate forms. Moving focus
after opening the menu leaves the current selection unchanged. The shared
runtime handles navigation without additional block settings or scripts.

WebBlocks UI 2.52.1 keeps route links styled as tabs in their original navigation
role when there are no paired in-page controls and panels. Error borders use
the shared control error token, including on focus. The visible choice-card
control is opt-in. Existing cards and stored block settings are unchanged.

The bundled runtime supplies modal containment for implicit
contenteditable controls, tab/tab-panel relationships and nested-group keyboard
navigation, control boundary contrast, hoverable and dismissible tooltips, and
templated slider pagination labels. CMS Slider supplies a localized template
with literal `{index}` and `{count}` placeholders. Existing authored labels remain
independent. These are bounded regression checks, not a full conformance claim.

Image purpose distinguishes inherited Content/Logo descriptions, contextual
locale alt text and explicit Decorative output. Native/default-locale editors
and API writes accept `decorative`; translation-only edits retain the shared
purpose. Existing typed live/revision purpose fields hold the choice. Empty
Content/Logo alt text still inherits Media alt/title/caption; Decorative emits
`alt=""` in the page and viewer while preserving named interactive wrappers.
For linked images the editor must supply text describing the destination.
The hidden viewer fallback has no ID; the checkbox retains its native label.

Gallery item actions move up/down without dragging, retain keyboard focus and
announce item/position/count. Boundary actions expose `aria-disabled` and do
nothing. Both existing rows and picker-created rows synchronize visible indices,
field names, saved order and nested prefixes. Pointer dragging remains available.

Public contact validation presents all errors in a focused named summary,
links visible fields, and sets `aria-invalid`/`aria-describedby` only on the
submitted form's erroneous fields. From 1.170.1 its server-only
`data-wb-contact-error-summary` marker is focused by `contact-form.js` after
load and initial fragment navigation, preserving focus already held by another
control. Ordinary renders and unsubmitted forms have no focus marker.
Existing text errors and success status remain
persistent. Admin and public shells reveal a skip-to-main link on focus; the
public link preserves an existing main-slot ID and is omitted without a target.


### Public search focus (1.170.1)

Public search uses `WBModal` from the pinned UI for its existing named dialog.
The shared manager owns keyboard containment, Escape/backdrop/dismissal, body
scroll locking and focus return. CMS owns the query, current site/locale/path
scope, safe results and request cancellation. Its query focus follows the shared
opening frame and is canceled on close. Inline submissions retain their initiating form control as opener. No second overlay layer, backdrop or host focus trap is used.

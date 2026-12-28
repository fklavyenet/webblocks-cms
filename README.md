# WebBlocks CMS

**A modern block-based CMS**

An open-source Laravel-native CMS for structured, multi-site publishing and automation.

[WebBlocks CMS official website](https://cms.webblocksui.com/) · [Features](https://cms.webblocksui.com/features) · [Live Demo](https://demo.webblocksui.com/) · [Documentation](https://cms.webblocksui.com/docs) · [Installation](https://cms.webblocksui.com/docs/installation) · [Admin Tour](https://cms.webblocksui.com/guides/admin-tour)

[![Package CI](https://github.com/fklavyenet/webblocks-cms/actions/workflows/ci.yml/badge.svg)](https://github.com/fklavyenet/webblocks-cms/actions/workflows/ci.yml)
[![Latest Stable Version](https://img.shields.io/packagist/v/fklavyenet/webblocks-cms.svg)](https://packagist.org/packages/fklavyenet/webblocks-cms)
[![Total Downloads](https://img.shields.io/packagist/dt/fklavyenet/webblocks-cms.svg)](https://packagist.org/packages/fklavyenet/webblocks-cms)
[![PHP 8.3+](https://img.shields.io/badge/PHP-8.3%2B-777bb4.svg)](composer.json)
[![Laravel 12.77+ / 13](https://img.shields.io/badge/Laravel-12.77%2B%20%7C%2013.46%2B-ff2d20.svg)](composer.json)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)

WebBlocks CMS is a modern block-based CMS for content operations across multiple sites and locales. It adds structured pages, media, navigation, editorial workflows, and an operator admin under `/webadmin` to a host Laravel application.

```bash
composer require fklavyenet/webblocks-cms
```

> [!IMPORTANT]
> This repository is Composer package source, not a complete deployable Laravel application. Install `fklavyenet/webblocks-cms` into a supported Laravel 12.77+ or Laravel 13.46+ host application; the host continues to own its bootstrap, `.env`, database, queues, mail, deployment, backups, and public document root.

![WebBlocks CMS operator dashboard](.github/assets/webblocks-cms-dashboard.png)

_The operator dashboard brings recent visitor activity, publishing state, common actions, recent pages, and media into one package-owned admin._

## What WebBlocks CMS provides

- **Block-based publishing** — reusable page layouts, slots, nested blocks, drafts, review, publishing, revisions, and restore.
- **Multisite and localization** — multiple sites, domains, locales, translated content, and site-scoped navigation and presentation.
- **Media management** — a shared Media Library, responsive image variants, focal-point-aware crops, metadata, folders, and usage guards.
- **Reusable content** — Shared Slots, navigation trees, block catalogs, native Stack/Split/Cluster/Grid layout composition, and package-owned public renderers built on WebBlocks UI classes.
- **Operator workflows** — users and permissions, search, contact messages, engagement, backups, site transfer, cloning, and package-native updates.
- **Local submission protection** — signed form proof, honeypots, content and burst scoring, site-local learned reputation, quarantine, delivery suppression, and privacy-preserving 30-day metrics shared with compatible plugins—without CAPTCHA or an external service.
- **User-delegated AI and trusted automation APIs** — personal AI tokens inherit the user's live role and selected-site boundaries, while separate system tokens cover explicitly authorized installation-level tools.
- **Static package assets** — no Node, npm, Vite, or frontend build chain is required by the CMS package.
- **Consistent administration choices** — shared outlined selection cards distinguish the selected option from saved or active state, with native keyboard behavior and product-owned previews.

![WebBlocks CMS Pages listing](.github/assets/webblocks-cms-pages.png)

_The Pages listing combines site and status filters with publishing state, block counts, previews, and page actions._

## Requirements

- PHP `^8.3`
- Laravel Framework `^12.77 || ^13.46`.
- Existing installations first receive preparation release `1.153.5` through the signed update chain. CMS `1.153.6` and later require that metadata-preserving updater before applying the patched framework baseline.
- Composer 2
- PHP extensions: `mbstring`, `sodium`, and `zip`
- A database supported by the host Laravel application
- Optional: GD for CMS image and media transformations

The supported ranges come from [`composer.json`](composer.json). CI runs the package suite on PHP 8.3 with Laravel 12 and 13, clean consumer installations for both framework majors, Laravel `12.77.*` and `13.46.*` resolution-floor checks, distribution validation, and documentation checks.

Existing panel installations follow the signed preparation/update chain. When a later CMS release needs a newer Laravel version, the preparation updater resolves Laravel and its dependencies within the host's existing constraints, verifies the isolated plan and downloads before changing the installation. Unrelated root requirements remain locked. An incompatible exact host pin or incorrect file ownership stops before apply and identifies the hosting prerequisite; normal CMS updates do not require root or sudo.

## Installation

Start with a fresh or existing Laravel 12.77+ or Laravel 13.46+ host whose application key and database are configured. The normal host `App\Models\User` model must exist and be writable during initial CMS setup.

```bash
composer require fklavyenet/webblocks-cms

php artisan webblocks:install \
  --name="Admin User" \
  --email="admin@example.com" \
  --password="use-a-strong-password"
```

Laravel discovers `WebBlocks\Cms\WebBlocksCmsServiceProvider` through the package manifest. The idempotent install command:

- publishes missing CMS configuration and static assets;
- patches the host User model with CMS access behavior;
- removes only Laravel's untouched welcome route;
- installs the package-owned schema and required Laravel support tables;
- prepares storage and seeds the core CMS catalog; and
- creates the first site and super administrator.

Review [Hosting Requirements](https://cms.webblocksui.com/docs/hosting-requirements), the qualification method in [Hosting Capacity Validation](https://cms.webblocksui.com/docs/hosting-capacity-validation), the explicitly provisional [Hosting Capacity Results](https://cms.webblocksui.com/docs/hosting-capacity-results), and the [Hosting Readiness Checklist](https://cms.webblocksui.com/docs/hosting-readiness-checklist) before provisioning production hosting. Current measurements are workload evidence, not a production-certified universal minimum. Review [Installation](https://cms.webblocksui.com/docs/installation) before using repair options or integrating with an application that already has data. For route and user-identity boundaries in an existing product, see [Laravel coexistence](https://cms.webblocksui.com/docs/coexistence).

## Host integration

After the CMS 1.112.3 preparation update, the panel or `php artisan webblocks:updates:run` manages
the complete Publisher update, delegating package installation to Composer.
Running Composer separately requires `php artisan webblocks:updates:finalize`
afterwards and a deployment-owned backup/maintenance procedure. Read
[UPGRADING.md](UPGRADING.md) for first adoption from older updaters and recovery.

The host remains the application boundary. It owns authentication decisions outside the CMS, environment configuration, database connectivity, scheduled work, mail and queue drivers, deployment, and backups. WebBlocks CMS uses the host User identity and adds CMS membership and role authorization; host product administrators are not automatically CMS administrators.

After installation, open `/webadmin`. Package-owned CMS authentication uses `/webadmin/login` unless the host intentionally supplies an integrated authentication flow. `/cms` is reserved for published static assets and is not an admin prefix.

## Configuration and assets

The package supports these publish tags:

```bash
php artisan vendor:publish --tag=webblocks-cms-config
php artisan vendor:publish --tag=webblocks-cms-assets
php artisan vendor:publish --tag=webblocks-cms-stubs
```

Views, translations, and migrations load from the installed package and do not have separate publish tags. Avoid `--force` unless you intentionally want to replace package-owned published files in a controlled host environment.

CMS static assets are published under `public/cms`. Site-owned overrides belong under `public/site/{site_handle}` in the host application. See [Public assets](https://cms.webblocksui.com/docs/public-assets) and [media image variants](https://cms.webblocksui.com/docs/media-image-variants).

## Package development

This repository is directly package-rooted. For package development:

```bash
composer install --no-interaction --prefer-dist
composer validate --strict
composer check-platform-reqs
composer format:test
composer test
```

Additional package checks are available as `composer test:consumer`, `composer test:dist`, `composer test:docs`, and `composer test:floor`. See [CONTRIBUTING.md](CONTRIBUTING.md) and the [package testing strategy](https://cms.webblocksui.com/docs/testing-strategy).

## Upgrading

WebBlocks CMS `1.37.0` is the first release tagged from the package-only repository root. The package identity remains `fklavyenet/webblocks-cms`; the repository transition does not turn this source tree into a standalone Laravel application.

Existing full-repository clones must preserve host-owned `.env`, database, storage, uploads, plugins, project content, application files, and public overrides. Do not pull the package-only tree across a historical full-application checkout. Follow [UPGRADING.md](UPGRADING.md) for Composer, legacy clone, source-maintained, and Publisher/System Updates topologies.

## Documentation

- Use the canonical product name, slogan, and package description from [Brand identity](https://cms.webblocksui.com/docs/brand-identity).
- The CMS mark and tab icon use `#118AB2` on light surfaces and `#4CC9F0` on dark surfaces. After running package migrations, choose light and dark favicons in Site Branding and light and dark logos on navbar and sidebar brand blocks. One image covers both modes. Site favicons follow browser preferences, and logos follow page mode.
- Start with [Hosting Requirements](https://cms.webblocksui.com/docs/hosting-requirements), [Hosting Capacity Validation](https://cms.webblocksui.com/docs/hosting-capacity-validation), the provisional [Hosting Capacity Results](https://cms.webblocksui.com/docs/hosting-capacity-results), [Installation](https://cms.webblocksui.com/docs/installation), [Getting Started](https://cms.webblocksui.com/docs/getting-started), and [Core Concepts](https://cms.webblocksui.com/docs/core-concepts).
- Build content with [Page Layouts](https://cms.webblocksui.com/docs/page-layouts), [Block Type Contracts](https://cms.webblocksui.com/docs/block-type-contracts), [Editorial Workflow](https://cms.webblocksui.com/docs/editorial-workflow), and [Revisions](https://cms.webblocksui.com/docs/revisions).
- Operate sites with [Multisite](https://cms.webblocksui.com/docs/multisite), [Localization](https://cms.webblocksui.com/docs/localization), [Users and Permissions](https://cms.webblocksui.com/docs/users-and-permissions), [Media Image Variants](https://cms.webblocksui.com/docs/media-image-variants), and [Operations](https://cms.webblocksui.com/docs/operations).
- Connect user-owned assistants with [Personal AI Tokens](https://cms.webblocksui.com/docs/personal-ai-tokens), integrate trusted tools through the [Internal Content API](https://cms.webblocksui.com/docs/internal-content-api), [API Discovery](https://cms.webblocksui.com/docs/api-discovery), and [AI Page Building Guide](https://cms.webblocksui.com/docs/ai-page-building-guide), and check [API and Panel Alignment](https://cms.webblocksui.com/docs/api-panel-alignment) for what the API deliberately does not cover.
- Understand runtime boundaries in [Package Architecture](https://cms.webblocksui.com/docs/package-architecture), [Laravel Coexistence](https://cms.webblocksui.com/docs/coexistence), [Plugin System](https://cms.webblocksui.com/docs/plugin-system), and [Updates](https://cms.webblocksui.com/docs/updates).
- Read planned work in the [Appointments Plugin Plan](https://cms.webblocksui.com/docs/appointments-plugin-plan), which is a design record rather than shipped behavior.

## Security

Do not disclose vulnerabilities in public issues. Follow [SECURITY.md](SECURITY.md) for private reporting and read the [security guide](https://cms.webblocksui.com/docs/security) for host hardening, authorization, token, upload, and update-integrity boundaries.

## Contributing and support

Contributions are welcome through [CONTRIBUTING.md](CONTRIBUTING.md) and the [Code of Conduct](CODE_OF_CONDUCT.md). Use the [issue tracker](https://github.com/fklavyenet/webblocks-cms/issues) for reproducible bugs and feature requests. [SUPPORT.md](SUPPORT.md) explains support boundaries and the distinction between public support and private security reports.

## Acknowledgements

WebBlocks CMS is designed, directed, and maintained by Osman Bozdağ.

Development has been supported with AI-assisted engineering, primarily
through OpenAI ChatGPT, with limited contributions from Anthropic Claude.

## License

WebBlocks CMS is open-source software licensed under the [MIT License](LICENSE).

Documentation source is maintained independently in the `webblocks-cms-docs` repository. This product repository contains no documentation publishing tree. The public documentation site is a publication target; it does not define the canonical source.

System Updates uses the shared Publisher Client progress modal with recorded step durations and elapsed time. CMS retains SQL operation admission, backups and recovery receipts; release summaries and raw notes are not rendered twice. Publisher availability and installation remain separate; publishing does not update an installed application.

CMS 1.113.0 enables automatic required bridges through one panel
or `webblocks:updates:run` operation. Optional releases are skipped. Publisher
plan protocol 1 is required; see UPGRADING for checkpoints, recovery and adoption.

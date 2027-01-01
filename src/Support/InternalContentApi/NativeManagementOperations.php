<?php

namespace WebBlocks\Cms\Support\InternalContentApi;

use Illuminate\Support\Facades\Route;
use WebBlocks\Cms\Http\Controllers\Admin\AutomaticPageController;
use WebBlocks\Cms\Http\Controllers\Admin\BlockTypeController;
use WebBlocks\Cms\Http\Controllers\Admin\DynamicContentAuthoringController;
use WebBlocks\Cms\Http\Controllers\Admin\ExtensionResidualController;
use WebBlocks\Cms\Http\Controllers\Admin\IconCatalogController;
use WebBlocks\Cms\Http\Controllers\Admin\JobController;
use WebBlocks\Cms\Http\Controllers\Admin\PageLayoutController;
use WebBlocks\Cms\Http\Controllers\Admin\PageLayoutSlotController;
use WebBlocks\Cms\Http\Controllers\Admin\RequestSecuritySettingsController;
use WebBlocks\Cms\Http\Controllers\Admin\SiteController;
use WebBlocks\Cms\Http\Controllers\Admin\SiteExportController;
use WebBlocks\Cms\Http\Controllers\Admin\SiteImportController;
use WebBlocks\Cms\Http\Controllers\Admin\SitePromotionController;
use WebBlocks\Cms\Http\Controllers\Admin\SystemBackupController;
use WebBlocks\Cms\Http\Controllers\Admin\SystemPluginController;
use WebBlocks\Cms\Http\Controllers\Admin\SystemSearchController;
use WebBlocks\Cms\Http\Controllers\Admin\SystemSettingsController;
use WebBlocks\Cms\Http\Controllers\Admin\VerificationEmailSettingsController;
use WebBlocks\Cms\Http\Controllers\InternalContentApi\InternalNativeManagementController;
use WebBlocks\Cms\Http\Middleware\AuthorizeNativeManagementApi;
use WebBlocks\Cms\Support\Extensions\Ownership\ResidualInventory;

/** Explicit native operations; controller and FormRequest are shared with the panel. */
final class NativeManagementOperations
{
  public const OPERATIONS = [
    ['post', '/extension-removal-plans/{id}', ExtensionResidualController::class, 'plan', 'extensions.residuals.erase', 'extension-removal-plans.store', false],
    ['post', '/extension-removal-plans/{id}/execute', ExtensionResidualController::class, 'execute', 'extensions.residuals.erase', 'extension-removal-plans.execute', true],
    ['get', '/extension-removals/{id}', ExtensionResidualController::class, 'result', 'extensions.residuals.erase', 'extension-removals.show', false],
    ['get', '/extensions/residuals', ExtensionResidualController::class, 'index', 'extensions.residuals.read', 'extensions.residuals', false],
    ['post', '/extensions/{id}/removal-plans', ExtensionResidualController::class, 'preview', 'extensions.residuals.read', 'extensions.removal-plans', false],
    ['post', '/system/backups/{backup}/restore', SystemBackupController::class, 'restore', 'backups.restore', 'system.backups.restore', true],
    ['get', '/dynamic-content/use', DynamicContentAuthoringController::class, 'edit', 'content.read', 'dynamic-content.author', false],
    ['get', '/system/settings', InternalNativeManagementController::class, 'settings', 'system-settings.read', 'system.settings.show', false],
    ['put', '/system/settings', SystemSettingsController::class, 'update', 'system-settings.write', 'system.settings.update', false],
    ['get', '/system/settings/mail', InternalNativeManagementController::class, 'mail', 'mail.read', 'system.settings.mail.show', false],
    ['put', '/system/settings/mail', SystemSettingsController::class, 'update', 'mail.write', 'system.settings.mail.update', false],
    ['post', '/system/settings/mail/test', SystemSettingsController::class, 'sendMailTest', 'mail.test', 'system.settings.mail.test', true],
    ['get', '/system/settings/mail/verification', InternalNativeManagementController::class, 'verification', 'mail.read', 'system.settings.mail.verification.show', false],
    ['post', '/system/settings/mail/verification', VerificationEmailSettingsController::class, 'update', 'mail.write', 'system.settings.mail.verification.update', false],
    ['put', '/system/settings/mcp', SystemSettingsController::class, 'updateMcp', 'mcp-settings.write', 'system.settings.mcp.update', true],
    ['put', '/system/settings/security', RequestSecuritySettingsController::class, 'update', 'request-security.write', 'system.settings.security.update', true],
    ['post', '/page-layouts', PageLayoutController::class, 'store', 'definitions.write', 'page-layouts.store', false],
    ['get', '/page-layouts/{page_layout}', InternalNativeManagementController::class, 'layout', 'content.read', 'page-layouts.show', false],
    ['put', '/page-layouts/{page_layout}', PageLayoutController::class, 'update', 'definitions.write', 'page-layouts.update', false],
    ['post', '/page-layouts/{page_layout}/slots', PageLayoutSlotController::class, 'store', 'definitions.write', 'page-layouts.slots.store', false],
    ['put', '/page-layouts/{page_layout}/slots/{page_layout_slot}', PageLayoutSlotController::class, 'update', 'definitions.write', 'page-layouts.slots.update', false],
    ['delete', '/page-layouts/{page_layout}/slots/{page_layout_slot}', PageLayoutSlotController::class, 'destroy', 'definitions.delete', 'page-layouts.slots.destroy', true],
    ['post', '/block-types', BlockTypeController::class, 'store', 'definitions.write', 'block-types.store', false],
    ['get', '/block-types/{block_type}', InternalNativeManagementController::class, 'blockType', 'content.read', 'block-types.show', false],
    ['put', '/block-types/{block_type}', BlockTypeController::class, 'update', 'definitions.write', 'block-types.update', false],
    ['delete', '/block-types/{block_type}', BlockTypeController::class, 'destroy', 'definitions.delete', 'block-types.destroy', true],
    ['post', '/dynamic-content/use', DynamicContentAuthoringController::class, 'save', 'dynamic-content.write', 'dynamic-content.save', false],
    ['post', '/dynamic-content/use/stage', DynamicContentAuthoringController::class, 'stage', 'dynamic-content.write', 'dynamic-content.stage', false],
    ['post', '/dynamic-content/use/starter', DynamicContentAuthoringController::class, 'starter', 'dynamic-content.write', 'dynamic-content.starter', false],
    ['post', '/dynamic-content/use/preview', DynamicContentAuthoringController::class, 'preview', 'content.read', 'dynamic-content.preview', false],
    ['get', '/automatic-pages', AutomaticPageController::class, 'index', 'content.read', 'automatic-pages.index', false],
    ['post', '/automatic-pages', AutomaticPageController::class, 'store', 'automatic-pages.write', 'automatic-pages.store', false],
    ['get', '/automatic-pages/{automaticPage}', InternalNativeManagementController::class, 'automaticPage', 'content.read', 'automatic-pages.show', false],
    ['put', '/automatic-pages/{automaticPage}', AutomaticPageController::class, 'update', 'automatic-pages.write', 'automatic-pages.update', false],
    ['get', '/automatic-pages/{automaticPage}/records', AutomaticPageController::class, 'records', 'content.read', 'automatic-pages.records', false],
    ['get', '/automatic-pages/{automaticPage}/transition', AutomaticPageController::class, 'transition', 'content.read', 'automatic-pages.transition', false],
    ['post', '/automatic-pages/{automaticPage}/pause', AutomaticPageController::class, 'pause', 'automatic-pages.activate', 'automatic-pages.pause', true],
    ['post', '/automatic-pages/{automaticPage}/activate', AutomaticPageController::class, 'activate', 'automatic-pages.activate', 'automatic-pages.activate', true],
    ['get', '/automatic-pages/{automaticPage}/preview', AutomaticPageController::class, 'preview', 'content.read', 'automatic-pages.preview', false],
    ['post', '/sites', SiteController::class, 'store', 'sites.manage', 'sites.store', false],
    ['put', '/sites/{site}', SiteController::class, 'update', 'sites.manage', 'sites.update', false],
    ['get', '/sites/{site}/deletion', InternalNativeManagementController::class, 'siteDeletion', 'sites.delete', 'sites.deletion.show', false],
    ['delete', '/sites/{site}', SiteController::class, 'destroy', 'sites.delete', 'sites.destroy', true],
    ['post', '/sites/clone', SiteController::class, 'cloneStore', 'sites.clone', 'sites.clone.store', true],
    ['post', '/sites/promote/dry-run', SitePromotionController::class, 'dryRun', 'sites.promote', 'sites.promote.dry-run', false],
    ['get', '/sites/promote/plans/{plan}', InternalNativeManagementController::class, 'promotion', 'sites.promote', 'sites.promote.show', false],
    ['post', '/sites/promote/apply', SitePromotionController::class, 'apply', 'sites.promote', 'sites.promote.apply', true],
    ['get', '/site-transfers/exports', InternalNativeManagementController::class, 'exports', 'site-transfers.read', 'site-transfers.exports.index', false],
    ['post', '/site-transfers/exports', SiteExportController::class, 'store', 'site-transfers.write', 'site-transfers.exports.store', false],
    ['get', '/site-transfers/exports/{siteExport}', InternalNativeManagementController::class, 'export', 'site-transfers.read', 'site-transfers.exports.show', false],
    ['get', '/site-transfers/exports/{siteExport}/download', SiteExportController::class, 'download', 'site-transfers.read', 'site-transfers.exports.download', false],
    ['delete', '/site-transfers/exports/{siteExport}', SiteExportController::class, 'destroy', 'site-transfers.delete', 'site-transfers.exports.destroy', true],
    ['get', '/site-transfers/imports', InternalNativeManagementController::class, 'imports', 'site-transfers.read', 'site-transfers.imports.index', false],
    ['post', '/site-transfers/imports/inspect', SiteImportController::class, 'inspect', 'site-transfers.write', 'site-transfers.imports.inspect', false],
    ['get', '/site-transfers/imports/{siteImport}', InternalNativeManagementController::class, 'import', 'site-transfers.read', 'site-transfers.imports.show', false],
    ['post', '/site-transfers/imports/{siteImport}/run', SiteImportController::class, 'run', 'site-transfers.write', 'site-transfers.imports.run', true],
    ['post', '/site-transfers/imports/{siteImport}/steps', SiteImportController::class, 'step', 'site-transfers.write', 'site-transfers.imports.step', true],
    ['delete', '/site-transfers/imports/{siteImport}/imported-site', SiteImportController::class, 'discard', 'site-transfers.delete', 'site-transfers.imports.discard', true],
    ['delete', '/site-transfers/imports/{siteImport}', SiteImportController::class, 'destroy', 'site-transfers.delete', 'site-transfers.imports.destroy', true],
    ['get', '/jobs', InternalNativeManagementController::class, 'jobs', 'jobs.read', 'jobs.index', false],
    ['post', '/jobs', JobController::class, 'store', 'jobs.run', 'jobs.store', true],
    ['post', '/jobs/{jobRun}/step', JobController::class, 'step', 'jobs.run', 'jobs.step', true],
    ['get', '/jobs/{jobRun}/progress', JobController::class, 'progress', 'jobs.read', 'jobs.progress', false],
    ['post', '/jobs/{jobRun}/transition', JobController::class, 'transition', 'jobs.run', 'jobs.transition', true],
    ['post', '/jobs/automation/{operation}', JobController::class, 'automation', 'jobs.automation.write', 'jobs.automation', true],
    ['get', '/system/search', SystemSearchController::class, 'index', 'jobs.read', 'system.search.index', false],
    ['post', '/system/search/rebuild', SystemSearchController::class, 'rebuild', 'search.rebuild', 'system.search.rebuild', true],
    ['put', '/system/icons/{iconCatalogItem}', IconCatalogController::class, 'update', 'icons.write', 'system.icons.update', false],
    ['put', '/system/plugins/{plugin}/appearance', SystemPluginController::class, 'updateAppearance', 'plugins.manage', 'system.plugins.appearance.update', false],
    ['get', '/system/backups', InternalNativeManagementController::class, 'backups', 'backups.read', 'system.backups.index', false],
    ['post', '/system/backups', SystemBackupController::class, 'store', 'backups.create', 'system.backups.store', true],
    ['post', '/system/backups/upload', SystemBackupController::class, 'upload', 'backups.upload', 'system.backups.upload.store', false],
    ['get', '/system/backups/{backup}', InternalNativeManagementController::class, 'backup', 'backups.read', 'system.backups.show', false],
    ['get', '/system/backups/{backup}/progress', SystemBackupController::class, 'progress', 'backups.read', 'system.backups.progress', false],
    ['get', '/system/backups/{backup}/download', SystemBackupController::class, 'download', 'backups.download', 'system.backups.download', false],
    ['delete', '/system/backups/{backup}', SystemBackupController::class, 'destroy', 'backups.delete', 'system.backups.destroy', true],
  ];

  public static function routes(): void
  {
    foreach (self::OPERATIONS as [$method, $path, $controller, $action, $capability, $name, $confirmed]) {
      $route = Route::{$method}($path, [$controller, $action])->name($name)
        ->middleware([AuthorizeNativeManagementApi::class.($confirmed ? ':confirmed' : ''), 'internal-api.capability:'.$capability]);
      $throttle = match ($name) {
      'extension-removal-plans.store', 'extension-removal-plans.execute', 'extensions.removal-plans' => '12,1', 'jobs.store' => '12,1', 'jobs.step', 'jobs.progress' => '60,1', 'jobs.automation' => '6,1', default => null
      };
      if ($throttle !== null) {
      $route->middleware('throttle:'.$throttle);
      }
      if ($name === 'extension-removals.show') {
        $route->whereUuid('id');
      }
      if ($name === 'extensions.removal-plans' || str_starts_with($name, 'extension-removal-plans.')) {
        $route->where('id', '[1-9][0-9]{0,17}');
      }
      if ($name === 'sites.promote.show') {
      $route->where('plan', '[a-z0-9]{24}');
      }
      if ($name === 'jobs.automation') {
        $route->where('operation', 'disable|schedule');
      }
    }
  }

  public static function paths(): array
  {
    $paths = [];
    foreach (self::OPERATIONS as [$method, $path, $controller, $action, $capability, $name, $confirmed]) {
      $parameters = [];
      preg_match_all('/\{([^}]+)\}/', $path, $matches);
      foreach ($matches[1] as $parameter) {
        $parameters[] = ['name' => $parameter, 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']];
      }
      if ($confirmed) {
        $parameters[] = ['name' => 'X-WebBlocks-Confirm', 'in' => 'header', 'required' => true, 'schema' => ['type' => 'string', 'const' => '1']];
      }
      if ($method === 'get') {
        $queries = match ($name) {
          'extensions.residuals' => ['kind', 'package', 'version', 'removed', 'since', 'site', 'size', 'verification', 'blocker', 'page'],
          'dynamic-content.author' => ['source', 'site', 'page_id', 'block_id', 'template_id', 'locale'],
          'automatic-pages.preview' => ['record', 'locale'], 'automatic-pages.records' => ['cursor', 'record'],
          'system.settings.mail.verification.show' => ['locale'],
          'automatic-pages.index' => ['site', 'page'], 'jobs.index', 'site-transfers.exports.index', 'site-transfers.imports.index', 'system.backups.index' => ['page'], default => [],
        };
        foreach ($queries as $query) {
        $parameters[] = ['name' => $query, 'in' => 'query', 'required' => in_array($name, ['automatic-pages.preview', 'system.settings.mail.verification.show'], true) || ($name === 'dynamic-content.author' && $query === 'source'), 'schema' => ['type' => 'string']];
        }
      }
      $body = ! in_array($method, ['get', 'delete'], true) ? NativeManagementSchemas::body($name) : ($method === 'delete' ? NativeManagementSchemas::body($name) : null);
      $paths[$path][$method] = [
        'operationId' => 'native.'.$name, 'summary' => $name,
        ...($body ? ['requestBody' => $body] : []),
        'x-required-capability' => $capability, 'x-token-policy' => 'active-super-admin-installation-wide-system-token',
        'x-additional-capabilities' => match ($name) {
          'sites.store', 'sites.update' => ['domains.write when domain or is_primary is submitted'],
          'sites.clone.store' => ['sites.promote for overwrite_target', 'domains.write for target_domain', 'domains.delete to clear existing target domains'],
          'site-transfers.imports.run', 'site-transfers.imports.step' => ['domains.write'], default => [],
        },
        'x-retry-policy' => $name === 'sites.promote.apply' ? 'One-use plan; inspect state and prepare a new approved plan after an unknown outcome.' : 'Inspect saved state before retrying; no new idempotency receipt is implied.',
        'parameters' => $parameters,
        'responses' => ['200' => ['description' => 'Native operation result'], '201' => ['description' => 'Native record created'], '202' => ['description' => 'Native background operation admitted'], '404' => ['description' => 'Record or unused plan not found'], '403' => ['description' => 'Token authority or native policy denied'], '409' => ['description' => 'State conflict; inspect saved state before retry'], '422' => ['description' => 'Native validation or confirmation failed']],
      ];
      if ($capability === 'extensions.residuals.erase') {
        $paths[$path][$method]['x-additional-capabilities'] = ['extensions.residuals.read'];
        $paths[$path][$method]['description'] = match ($name) {
          'extension-removal-plans.store' => 'Disabled by default. In maintenance, request an installation-wide Polls or Forms approval using the retained installation ID. Check executable, site_ids, tables, files and migrations. Expires in five minutes.',
          'extension-removal-plans.execute' => 'Use the installation ID, encrypted plan, exact package, idempotency_key, confirm=1 and an offered action. Inspect status and blocked even on HTTP 200.',
          default => 'Use the operation UUID with the same actor. Interrupted operations return fresh recovery options.',
        };
        $paths[$path][$method]['x-retry-policy'] = 'Repeat the same execution key to read the receipt. Recovery requires a fresh approval from the result.';
      }
      if (str_starts_with($name, 'extensions.')) {
        $preview = $method === 'post';
        $entry = &$paths[$path][$method];
        $entry['summary'] = $preview ? 'Preview retained resources without executing removal' : 'List retained resources by installation generation';
        $entry['description'] = $preview
          ? 'Use the id returned by the residuals list. A five-minute preview is bound to the caller, scope, release history and observed dependencies. It cannot authorize execution. Optional measurement reads at most 1001 rows per eligible table, up to five tables. exact=false denotes a lower bound.'
          : 'Read-only metadata, including retained versions after code removal. Site IDs indicate known links. Estimated bytes can be null. Filter by removal date with since (YYYY-MM-DD). Size buckets split at 1 MiB.';
        foreach ($entry['parameters'] as $index => $parameter) {
          $choices = ResidualInventory::FILTERS[$parameter['name']] ?? null;
          if ($choices) {
            $entry['parameters'][$index]['schema']['enum'] = $choices;
          }
        }
        $entry['x-retry-policy'] = 'Read-only. Request a fresh preview after changes or expiry.';
        $entry['responses'] = [
          '200' => ['description' => $preview ? 'Non-executable preview with delete (empty), keep, blocked and external groups' : 'Paginated data, page, last_page and total'],
          '403' => ['description' => 'Explicit installation review capability required'],
          '404' => ['description' => 'Installation not found'], '422' => ['description' => 'Invalid filters or preview options'],
          '503' => ['description' => 'Ownership history unavailable'],
        ];
        unset($entry);
      }
    }

    $site = ['name' => 'site', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']];
    $domain = ['name' => 'domain', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']];
    $domainBody = ['required' => true, 'content' => ['application/json' => ['schema' => ['type' => 'object', 'required' => ['domain'], 'properties' => [
      'domain' => ['type' => 'string', 'maxLength' => 255], 'is_primary' => ['type' => 'boolean'],
      'redirect_to_primary' => ['type' => 'boolean'], 'status' => ['type' => 'string', 'enum' => ['active', 'inactive']]]]]]];
    $operation = fn (string $summary, string $capability, array $parameters, ?array $body = null) => [
      'summary' => $summary, 'x-required-capability' => $capability, 'parameters' => $parameters,
      ...($body ? ['requestBody' => $body] : []), 'responses' => ['200' => ['description' => 'Native domain result'], '403' => ['description' => 'Capability or site access denied'], '422' => ['description' => 'Native domain validation failed']]];
    $paths['/sites/{site}/domains']['post'] = $operation('Add a site domain', 'domains.write', [$site], $domainBody);
    $paths['/sites/{site}/domains/{domain}'] = [
      'put' => $operation('Update a site domain', 'domains.write', [$site, $domain], $domainBody),
      'delete' => $operation('Delete a site domain', 'domains.delete', [$site, $domain])];
    $paths['/sites/{site}/domains/{domain}/primary']['post'] = $operation('Make an existing site domain primary', 'domains.write', [$site, $domain]);
    $domain['schema'] = ['type' => 'string'];
    $paths['/domains/{domain}/status']['get'] = $operation('Read a domain status', 'content.read', [$domain]);

    return $paths;
  }
}

<?php

namespace WebBlocks\Cms;

use FilesystemIterator;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Foundation\Exceptions\Handler as ExceptionsHandler;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Http\Request;
use Illuminate\Log\Logger;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;
use WebBlocks\Cms\Console\AdminTranslationAuditCommand;
use WebBlocks\Cms\Console\BlockSettingsAuditCommand;
use WebBlocks\Cms\Console\BlockTypeContractsAuditCommand;
use WebBlocks\Cms\Console\CatalogRepairCommand;
use WebBlocks\Cms\Console\CheckMediaStorageCommand;
use WebBlocks\Cms\Console\ContactMailDiagnoseCommand;
use WebBlocks\Cms\Console\DependencyCheckpointCommand;
use WebBlocks\Cms\Console\DependencySecurityCommand;
use WebBlocks\Cms\Console\DispatchSiteNotificationsCommand;
use WebBlocks\Cms\Console\DoctorNativeLocalCommand;
use WebBlocks\Cms\Console\ExtensionRemovalCommand;
use WebBlocks\Cms\Console\ExtensionResidualsCommand;
use WebBlocks\Cms\Console\FinalizeSystemUpdateCommand;
use WebBlocks\Cms\Console\GenerateUpdateSigningKeyCommand;
use WebBlocks\Cms\Console\ImportDemoMedia;
use WebBlocks\Cms\Console\InstallationCommand;
use WebBlocks\Cms\Console\InstallWebBlocksCmsCommand;
use WebBlocks\Cms\Console\MaintenanceCleanupCommand;
use WebBlocks\Cms\Console\MediaVariantsCommand;
use WebBlocks\Cms\Console\PackageStatusCommand;
use WebBlocks\Cms\Console\PairPublisherTestCommand;
use WebBlocks\Cms\Console\PluginMigrateCommand;
use WebBlocks\Cms\Console\PluginProbeCommand;
use WebBlocks\Cms\Console\PruneEditorRecoveriesCommand;
use WebBlocks\Cms\Console\PrunePromotedStagedUpdatesCommand;
use WebBlocks\Cms\Console\PublishUpdateCommand;
use WebBlocks\Cms\Console\RefreshSystemReportsCommand;
use WebBlocks\Cms\Console\ResetPrimitiveBlocksCommand;
use WebBlocks\Cms\Console\ResetTwoFactorCommand;
use WebBlocks\Cms\Console\ResolvePreApplySystemUpdateCommand;
use WebBlocks\Cms\Console\RunSystemUpdateCommand;
use WebBlocks\Cms\Console\RunUpdateChainStepCommand;
use WebBlocks\Cms\Console\SchedulerSetupCommand;
use WebBlocks\Cms\Console\SchedulerStatusCommand;
use WebBlocks\Cms\Console\SearchRebuildCommand;
use WebBlocks\Cms\Console\SiteCloneCommand;
use WebBlocks\Cms\Console\SiteDeleteCommand;
use WebBlocks\Cms\Console\SiteExportCommand;
use WebBlocks\Cms\Console\SiteImportCommand;
use WebBlocks\Cms\Console\SitePromotionApplyCommand;
use WebBlocks\Cms\Console\SitePromotionDryRunCommand;
use WebBlocks\Cms\Console\SitePromotionInspectCommand;
use WebBlocks\Cms\Console\SmokeNativeLocalCommand;
use WebBlocks\Cms\Console\StarterContentCommand;
use WebBlocks\Cms\Console\SyncCoreBlockTypesCommand;
use WebBlocks\Cms\Console\SyncWebBlocksUiIconsCommand;
use WebBlocks\Cms\Console\SystemBackupCleanupCommand;
use WebBlocks\Cms\Console\SystemBackupRestoreCommand;
use WebBlocks\Cms\Console\SystemUpdatePruneRunsCommand;
use WebBlocks\Cms\Console\SystemUpdateRunsCommand;
use WebBlocks\Cms\Console\VerifyDependencySecurityCommand;
use WebBlocks\Cms\Console\VerifyUpdateChainCommand;
use WebBlocks\Cms\Console\VisitorReportCleanupCommand;
use WebBlocks\Cms\Console\WorkAdminSystemUpdateCommand;
use WebBlocks\Cms\Console\WorkJobsCommand;
use WebBlocks\Cms\Console\WorkSeoAuditsCommand;
use WebBlocks\Cms\Console\WorkSystemBackupCommand;
use WebBlocks\Cms\Http\Middleware\AuthorizePluginPermission;
use WebBlocks\Cms\Http\Middleware\CleanupDisposableFiles;
use WebBlocks\Cms\Http\Middleware\PreventAdministrativeIndexing;
use WebBlocks\Cms\Http\Middleware\RecordPublicPageViews;
use WebBlocks\Cms\Http\Middleware\RedirectIfInstalled;
use WebBlocks\Cms\Http\Middleware\RedirectIfNotInstalled;
use WebBlocks\Cms\Http\Middleware\RequireAdminAccess;
use WebBlocks\Cms\Http\Middleware\RequireCmsTwoFactor;
use WebBlocks\Cms\Http\Middleware\RequireInternalApiCapability;
use WebBlocks\Cms\Http\Middleware\RequireInternalApiToken;
use WebBlocks\Cms\Http\Middleware\RevokeResetCmsSessions;
use WebBlocks\Cms\Http\Middleware\UseAdminLocale;
use WebBlocks\Cms\Http\Middleware\UseCmsAuthenticationRedirect;
use WebBlocks\Cms\Http\Requests\PublicSearchRequest;
use WebBlocks\Cms\Models\AutomaticPageRule;
use WebBlocks\Cms\Models\BlockMedia;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Models\PageRevision;
use WebBlocks\Cms\Models\SharedSlotRevision;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SiteExport;
use WebBlocks\Cms\Models\SiteImport;
use WebBlocks\Cms\Models\SystemBackup;
use WebBlocks\Cms\Models\SystemSetting;
use WebBlocks\Cms\Policies\AutomaticPagePolicy;
use WebBlocks\Cms\Policies\PanelLanguagePolicy;
use WebBlocks\Cms\Policies\PublicThemePolicy;
use WebBlocks\Cms\Policies\SystemBackupPolicy;
use WebBlocks\Cms\Support\Access\CmsAuthorization;
use WebBlocks\Cms\Support\Access\PermissionCatalog;
use WebBlocks\Cms\Support\Admin\PanelNotificationsComposer;
use WebBlocks\Cms\Support\Admin\PanelNotificationSources;
use WebBlocks\Cms\Support\Admin\PluginAppearanceComposer;
use WebBlocks\Cms\Support\Admin\PublicSiteMenuComposer;
use WebBlocks\Cms\Support\Admin\QuickSettingsComposer;
use WebBlocks\Cms\Support\Auth\Module\Storage as TwoFactorStorage;
use WebBlocks\Cms\Support\Auth\TwoFactorAccountState;
use WebBlocks\Cms\Support\Auth\TwoFactorSession;
use WebBlocks\Cms\Support\Blocks\BlockCopyCatalog;
use WebBlocks\Cms\Support\Blocks\CoreBlockTypeCatalogSyncer;
use WebBlocks\Cms\Support\Consent\ConsentIntegrations;
use WebBlocks\Cms\Support\ContentSources\ContentBindingResolver;
use WebBlocks\Cms\Support\ContentSources\ContentCollectionRenderer;
use WebBlocks\Cms\Support\ContentSources\ContentSourceEditor;
use WebBlocks\Cms\Support\ContentSources\ContentSourceRegistry;
use WebBlocks\Cms\Support\ContentSources\ContentSourceRuntime;
use WebBlocks\Cms\Support\Database\ContentVersionUpdates;
use WebBlocks\Cms\Support\InternalContentApi\NativeManagementExceptions;
use WebBlocks\Cms\Support\Jobs\CommerceDelivery;
use WebBlocks\Cms\Support\Logging\CmsLogTap;
use WebBlocks\Cms\Support\Logging\LogFormatSettings;
use WebBlocks\Cms\Support\Media\MediaStoragePermissions;
use WebBlocks\Cms\Support\NativeLocal\NativeLocalProbe;
use WebBlocks\Cms\Support\NativeLocal\SystemNativeLocalProbe;
use WebBlocks\Cms\Support\Navigation\NavigationCache;
use WebBlocks\Cms\Support\Pages\Contracts\PublicRouteDiscoveryProvider;
use WebBlocks\Cms\Support\Pages\PageListCache;
use WebBlocks\Cms\Support\Pages\RedirectManagerDiscovery;
use WebBlocks\Cms\Support\Plugins\InstalledPluginDefinitionFactory;
use WebBlocks\Cms\Support\Plugins\InstalledPluginRepository;
use WebBlocks\Cms\Support\Plugins\PluginAccessResolver;
use WebBlocks\Cms\Support\Plugins\PluginAdminExtensionRegistry;
use WebBlocks\Cms\Support\Plugins\PluginAppearance;
use WebBlocks\Cms\Support\Plugins\PluginAuthorizationRegistrar;
use WebBlocks\Cms\Support\Plugins\PluginBlockCatalog;
use WebBlocks\Cms\Support\Plugins\PluginBlockRegistry;
use WebBlocks\Cms\Support\Plugins\PluginBlockTypeCatalogSyncer;
use WebBlocks\Cms\Support\Plugins\PluginCommandRegistrar;
use WebBlocks\Cms\Support\Plugins\PluginDefinition;
use WebBlocks\Cms\Support\Plugins\PluginMigrationRunner;
use WebBlocks\Cms\Support\Plugins\PluginPermissionRegistry;
use WebBlocks\Cms\Support\Plugins\PluginPublicAssetRegistry;
use WebBlocks\Cms\Support\Plugins\PluginRecoveryMode;
use WebBlocks\Cms\Support\Plugins\PluginRecoveryNoticeComposer;
use WebBlocks\Cms\Support\Plugins\PluginRegistry;
use WebBlocks\Cms\Support\Plugins\PluginRouteRegistrar;
use WebBlocks\Cms\Support\Plugins\PluginRuntimeGuard;
use WebBlocks\Cms\Support\Plugins\PluginRuntimeRefresher;
use WebBlocks\Cms\Support\Plugins\PluginRuntimeRegistrar;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;
use WebBlocks\Cms\Support\Relational\PersistentDocuments;
use WebBlocks\Cms\Support\Relational\RelationalDocuments;
use WebBlocks\Cms\Support\Relational\RestoredSettingWrites;
use WebBlocks\Cms\Support\Relational\StructuredSettings;
use WebBlocks\Cms\Support\Relational\TokenRelations;
use WebBlocks\Cms\Support\Revisions\BlockMutationBatch;
use WebBlocks\Cms\Support\Revisions\RestoredBlockReads;
use WebBlocks\Cms\Support\Revisions\RestoredIndexTargets;
use WebBlocks\Cms\Support\Revisions\RestoreLookups;
use WebBlocks\Cms\Support\Revisions\RevisionGraphStore;
use WebBlocks\Cms\Support\Search\BlockIndexTargets;
use WebBlocks\Cms\Support\Search\PublicSearchResolver;
use WebBlocks\Cms\Support\Seo\SeoSourceVersion;
use WebBlocks\Cms\Support\SiteNotifications\SchedulerHealth;
use WebBlocks\Cms\Support\SiteNotifications\SiteNotificationChannels;
use WebBlocks\Cms\Support\Sites\ExportImport\SiteTransferDisk;
use WebBlocks\Cms\Support\System\BackupOperations;
use WebBlocks\Cms\Support\System\RequestSecuritySettings;
use WebBlocks\Cms\Support\System\SystemMaintenanceReports;
use WebBlocks\Cms\Support\System\Updates\CmsChainAdmission;
use WebBlocks\Cms\Support\System\Updates\CmsChainContext;
use WebBlocks\Cms\Support\System\Updates\CmsPackageRollback;
use WebBlocks\Cms\Support\System\Updates\CmsPublisherArtifact;
use WebBlocks\Cms\Support\System\Updates\CmsPublisherClientConfigurator;
use WebBlocks\Cms\Support\System\Updates\CmsUpdateAdmissionContext;
use WebBlocks\Cms\Support\System\Updates\CmsUpdateDownloader;
use WebBlocks\Cms\Support\System\Updates\CmsUpdateExtractor;
use WebBlocks\Cms\Support\System\Updates\CmsUpdateProgress;
use WebBlocks\Cms\Support\System\Updates\DependencySecurityContext;
use WebBlocks\Cms\Support\System\Updates\ManagedComposerTool;
use WebBlocks\Cms\Support\SystemPages\PayloadTooLargeResponse;
use WebBlocks\Cms\Support\SystemPages\SystemPageRenderer;
use WebBlocks\Cms\Support\Translations\NativeLanguageLoader;
use WebBlocks\Cms\Support\Translations\SiteLocaleValidation;
use WebBlocks\Cms\Support\Updates\Client\Contracts\BackupManager as ClientBackupManager;
use WebBlocks\Cms\Support\Updates\Client\Contracts\InstalledVersionStore as ClientInstalledVersionStore;
use WebBlocks\Cms\Support\Updates\Client\Contracts\PostApplyRunner as ClientPostApplyRunner;
use WebBlocks\Cms\Support\Updates\Client\Contracts\ProgressReporter;
use WebBlocks\Cms\Support\Updates\Client\Contracts\RunRecorder as ClientRunRecorder;
use WebBlocks\Cms\Support\Updates\Client\Contracts\UpdateAdmission;
use WebBlocks\Cms\Support\Updates\Client\EmbeddedRuntimeServiceProvider;
use WebBlocks\Cms\Support\Updates\Client\Updates\SystemUpdater;
use WebBlocks\Cms\Support\Updates\Client\Updates\UpdateCommandRunner;
use WebBlocks\Cms\Support\Updates\Client\Updates\UpdatePackageDownloader;
use WebBlocks\Cms\Support\Updates\Client\Updates\UpdatePackageExtractor;
use WebBlocks\Cms\Support\Updates\CmsClientBackupManager;
use WebBlocks\Cms\Support\Updates\CmsClientCommandRunner;
use WebBlocks\Cms\Support\Updates\CmsClientInstalledVersionStore;
use WebBlocks\Cms\Support\Updates\CmsClientPostApplyRunner;
use WebBlocks\Cms\Support\Updates\CmsClientRunRecorder;
use WebBlocks\Cms\Support\Updates\CmsClientSystemUpdater;
use WebBlocks\Cms\Support\Updates\CmsProgressReporter;
use WebBlocks\Cms\Support\Updates\CmsRuntimeAssetSynchronizer;
use WebBlocks\Cms\Support\WebBlocks;

class WebBlocksCmsServiceProvider extends ServiceProvider
{
  public const PACKAGE_NAME = 'webblocks-cms';

  public const VIEW_NAMESPACE = 'webblocks-cms';

  public const DIAGNOSTIC_ROUTE_FILE = 'diagnostics.php';

  public const PACKAGE_ADMIN_ROUTE_FILE = 'admin.php';

  public const PACKAGE_AUTH_ROUTE_FILE = 'auth.php';

  public const PACKAGE_INSTALL_ROUTE_FILE = 'install.php';

  public const PACKAGE_PUBLIC_ROUTE_FILE = 'public.php';

  public const DIAGNOSTIC_ROUTE_NAME = 'webblocks-cms.diagnostics.package-status';

  public const PACKAGE_ADMIN_ROUTE_NAME = 'admin.webblocks-cms.runtime-status';

  public const PACKAGE_PUBLIC_ROUTE_NAME = 'webblocks-cms.public.runtime-status';

  public const DIAGNOSTIC_ROUTE_PATH = '/_webblocks-cms/diagnostics/package-status';

  public const PACKAGE_ADMIN_ROUTE_PATH = '/webadmin/_webblocks-cms/runtime-status';

  public const PACKAGE_PUBLIC_ROUTE_PATH = '/_webblocks-cms/runtime-status';

  public const DIAGNOSTIC_ROUTE_LOADING_CONFIG = 'webblocks-cms.diagnostics.load_routes';

  public const PACKAGE_ADMIN_ROUTE_LOADING_CONFIG = 'webblocks-cms.admin.load_routes';

  public const PACKAGE_ADMIN_STATUS_ROUTE_LOADING_CONFIG = 'webblocks-cms.admin.load_status_route';

  public const PACKAGE_PUBLIC_ROUTE_LOADING_CONFIG = 'webblocks-cms.public.load_routes';

  public const PACKAGE_PUBLIC_STATUS_ROUTE_LOADING_CONFIG = 'webblocks-cms.public.load_status_route';

  public const PACKAGE_MIGRATION_LOADING_CONFIG = 'webblocks-cms.boundaries.load_migrations';

  public const PACKAGE_CONFIG_DEFAULTS = [
    'webblocks-cms.php',
    'cms.php',
    'contact.php',
    'contact-antispam.php',
    'design_fixtures.php',
    'demo_media.php',
    'media_transforms.php',
    'public-submissions.php',
    'webblocks-plugins.php',
    'webblocks-updates.php',
  ];

  public const PACKAGE_ROUTE_FILES = [
    'admin.php',
    'auth.php',
    'diagnostics.php',
    'install.php',
    'public.php',
    'plugin-recovery.php',
    'two-factor.php',
  ];

  public const PACKAGE_VIEW_FILES = [
    'emails/two-factor.blade.php',
    'emails/themes/verification.blade.php',
    'admin/system/partials/verification-email.blade.php',
    'admin/system/jobs.blade.php',
    'admin/system/job-runs.blade.php',
    'admin/system/job-catalog.blade.php',
    'admin/system/job-state.blade.php',
    'admin/system/job-definition-details.blade.php',
    'admin/system/job-run-details.blade.php',
    'admin/system/job-run-controls.blade.php',
    'admin/system/job-token.blade.php',
    'admin/sites/seo-index.blade.php',
    'admin/runtime-status.blade.php',
    'admin/system/plugins/recovery.blade.php',
    'auth/forgot-password.blade.php',
    'auth/login.blade.php',
    'auth/two-factor.blade.php',
    'auth/two-factor-challenge.blade.php',
    'auth/partials/two-factor-fields.blade.php',
    'auth/partials/two-factor-send-code.blade.php',
    'admin/system/partials/two-factor-policy.blade.php',
    'admin/users/partials/two-factor-reset.blade.php',
    'auth/reset-password.blade.php',
    'admin/partials/audit-actor.blade.php',
    'admin/partials/flash.blade.php',
    'admin/partials/listing-filters.blade.php',
    'admin/partials/page-actions.blade.php',
    'admin/partials/page-header.blade.php',
    'admin/partials/pagination.blade.php',
    'admin/system/icons/index.blade.php',
    'admin/system/icons/partials/edit-modal.blade.php',
    'admin/plugins/catalog/index.blade.php',
    'admin/plugins/catalog/connection.blade.php',
    'admin/system/plugins/index.blade.php',
    'admin/system/plugins/settings.blade.php',
    'admin/system/plugins/show.blade.php',
    'admin/system/plugins/setup-required.blade.php',
    'components/brand-mark.blade.php',
    'components/admin/form-actions.blade.php',
    'diagnostics/package-status.blade.php',
    'layouts/admin.blade.php',
    'layouts/public.blade.php',
    'partials/product-favicons.blade.php',
    'partials/site-favicons.blade.php',
    'pages/show.blade.php',
    'pages/partials/block.blade.php',
    'pages/partials/slot.blade.php',
    'public/pages/show.blade.php',
    'search/show.blade.php',
    'search/partials/modal.blade.php',
    'public/search/show.blade.php',
    'public/runtime-status.blade.php',
  ];

  public const PUBLIC_RENDERING_RUNTIME_FILES = [
    'Support/Blocks/CardMedia.php',
    'Support/Blocks/PublicBodyEndRegistry.php',
    'Support/Blocks/PublicNavbarDrawerRegistry.php',
    'Support/Blocks/PublicOverlayRegistry.php',
    'Support/Blocks/TrustedHtmlOverlayExtractor.php',
    'Support/Pages/PageRouteResolver.php',
    'Support/Pages/Contracts/PublicRouteDiscoveryProvider.php',
    'Support/Pages/PublicPageDiscovery.php',
    'Support/Pages/PublicPagePresenter.php',
    'Support/Pages/PublicRouteDiscovery.php',
    'Support/Pages/PublicSharedSlotResolver.php',
    'Support/Pages/RedirectManagerDiscovery.php',
    'Support/PublicRendering/SiteAssetResolver.php',
    'Support/PublicRendering/SlotWrapperResolver.php',
    'Support/Search/PublicSearchQuery.php',
    'Support/Sites/ResolvedSite.php',
    'Support/Sites/SiteResolver.php',
    'Support/Visitors/VisitorEventLogger.php',
  ];

  public const PUBLIC_MODEL_FOUNDATION_FILES = [
    'Models/Block.php',
    'Models/ContactMessage.php',
    'Models/Locale.php',
    'Models/Page.php',
    'Models/PageSlot.php',
    'Models/PageTranslation.php',
    'Models/PublicSearchIndex.php',
    'Models/Site.php',
    'Models/SiteDomain.php',
    'Models/SystemSetting.php',
    'Models/VisitorEvent.php',
  ];

  public const ROOT_PUBLIC_MODEL_WRAPPER_FILES = [
    'Models/Block.php',
    'Models/ContactMessage.php',
    'Models/Locale.php',
    'Models/Page.php',
    'Models/PageSlot.php',
    'Models/PageTranslation.php',
    'Models/PublicSearchIndex.php',
    'Models/Site.php',
    'Models/SiteDomain.php',
    'Models/SystemSetting.php',
    'Models/VisitorEvent.php',
  ];

  public const ROOT_PUBLIC_RENDERING_RUNTIME_WRAPPER_FILES = [
    'Support/Blocks/PublicBodyEndRegistry.php',
    'Support/Blocks/PublicNavbarDrawerRegistry.php',
    'Support/Blocks/PublicOverlayRegistry.php',
    'Support/Blocks/TrustedHtmlOverlayExtractor.php',
    'Support/Pages/PageRouteResolver.php',
    'Support/Pages/PublicPagePresenter.php',
    'Support/Pages/PublicSharedSlotResolver.php',
    'Support/PublicRendering/SiteAssetResolver.php',
    'Support/PublicRendering/SlotWrapperResolver.php',
    'Support/Search/PublicSearchQuery.php',
    'Support/Sites/ResolvedSite.php',
    'Support/Sites/SiteResolver.php',
    'Support/Visitors/VisitorEventLogger.php',
  ];

  public const ICON_VIEW_FILES = [
    'admin/system/icons/index.blade.php',
    'admin/system/icons/partials/edit-modal.blade.php',
  ];

  public const ADMIN_RUNTIME_VIEW_FILES = [
    'layouts/admin.blade.php',
    'admin/block-types/_form.blade.php',
    'admin/block-types/create.blade.php',
    'admin/block-types/edit.blade.php',
    'admin/block-types/index.blade.php',
    'admin/block-types/partials/contract-items.blade.php',
    'admin/block-types/partials/contract-modal.blade.php',
    'admin/block-types/partials/edit-modal.blade.php',
    'admin/blocks/_form.blade.php',
    'admin/blocks/_type-picker.blade.php',
    'admin/blocks/create.blade.php',
    'admin/blocks/edit.blade.php',
    'admin/blocks/index.blade.php',
    'admin/blocks/partials/column-items-editor-row.blade.php',
    'admin/blocks/partials/column-items-editor.blade.php',
    'admin/contact-messages/index.blade.php',
    'admin/contact-messages/show.blade.php',
    'admin/dashboard.blade.php',
    'admin/media/_asset-card.blade.php',
    'admin/media/asset-picker-panel.blade.php',
    'admin/media/edit.blade.php',
    'admin/media/index.blade.php',
    'admin/navigation/_form.blade.php',
    'admin/navigation/create.blade.php',
    'admin/navigation/edit.blade.php',
    'admin/navigation/index.blade.php',
    'admin/navigation/partials/modal.blade.php',
    'admin/navigation/partials/tree-list.blade.php',
    'admin/domains/index.blade.php',
    'admin/locales/form.blade.php',
    'admin/locales/index.blade.php',
    'admin/page-layout-slots/_form.blade.php',
    'admin/page-layout-slots/create.blade.php',
    'admin/page-layout-slots/edit.blade.php',
    'admin/page-layouts/_form.blade.php',
    'admin/page-layouts/create.blade.php',
    'admin/page-layouts/edit.blade.php',
    'admin/page-layouts/index.blade.php',
    'admin/page-layouts/partials/slots-card.blade.php',
    'admin/pages/_form.blade.php',
    'admin/pages/create.blade.php',
    'admin/pages/duplicate.blade.php',
    'admin/pages/edit.blade.php',
    'admin/pages/index.blade.php',
    'admin/pages/move-site.blade.php',
    'admin/pages/partials/block-outline-item.blade.php',
    'admin/pages/partials/details-modal.blade.php',
    'admin/pages/partials/import-modal.blade.php',
    'admin/pages/partials/inline-block-builder.blade.php',
    'admin/pages/partials/inline-block-fields.blade.php',
    'admin/pages/partials/inline-block-item.blade.php',
    'admin/pages/partials/layout-slot-summary-card.blade.php',
    'admin/pages/partials/page-assets-modal-form.blade.php',
    'admin/pages/partials/page-assets-modals.blade.php',
    'admin/pages/partials/page-assets-tab.blade.php',
    'admin/pages/partials/page-layout-picker.blade.php',
    'admin/pages/partials/slot-block-delete-modal.blade.php',
    'admin/pages/partials/slot-block-modal.blade.php',
    'admin/pages/partials/slot-block-picker-cards.blade.php',
    'admin/pages/partials/slot-block-picker.blade.php',
    'admin/pages/partials/slot-block-row.blade.php',
    'admin/pages/partials/slots-card.blade.php',
    'admin/pages/revisions/index.blade.php',
    'admin/pages/show.blade.php',
    'admin/pages/slot-blocks.blade.php',
    'admin/pages/translations/form.blade.php',
    'admin/sites/clone.blade.php',
    'admin/sites/delete.blade.php',
    'admin/sites/domains/index.blade.php',
    'admin/sites/domains/partials/manage-modal.blade.php',
    'admin/sites/domains/partials/remove-modal.blade.php',
    'admin/sites/seo.blade.php',
    'admin/sites/form.blade.php',
    'admin/sites/index.blade.php',
    'admin/sites/assets.blade.php',
    'admin/sites/partials/assets-tab.blade.php',
    'admin/sites/partials/details-modal.blade.php',
    'admin/sites/partials/site-variable-modal-form.blade.php',
    'admin/sites/partials/site-variable-modals.blade.php',
    'admin/sites/partials/theme-tab.blade.php',
    'admin/sites/partials/variables-tab.blade.php',
    'admin/reports/visitors/index.blade.php',
    'admin/reports/visitors/insights.blade.php',
    'admin/reports/visitors/page-details.blade.php',
    'admin/slot-types/index.blade.php',
    'admin/plugins/catalog/index.blade.php',
    'admin/plugins/catalog/connection.blade.php',
    'admin/shared-slots/_form.blade.php',
    'admin/shared-slots/create.blade.php',
    'admin/shared-slots/edit.blade.php',
    'admin/shared-slots/index.blade.php',
    'admin/shared-slots/revisions/index.blade.php',
    'admin/shared-slots/revisions/show.blade.php',
    'admin/shared-slots/slot-blocks.blade.php',
    'admin/system/plugins/index.blade.php',
    'admin/system/plugins/settings.blade.php',
    'admin/system/plugins/show.blade.php',
    'admin/system/plugins/setup-required.blade.php',
    'admin/system/search.blade.php',
    'admin/system/settings.blade.php',
  ];

  public const ROOT_ICON_VIEW_WRAPPER_FILES = [
    'admin/system/icons/index.blade.php',
    'admin/system/icons/partials/edit-modal.blade.php',
  ];

  public const ROOT_ADMIN_RUNTIME_VIEW_WRAPPER_FILES = [
    'layouts/admin.blade.php',
    'admin/block-types/_form.blade.php',
    'admin/block-types/create.blade.php',
    'admin/block-types/edit.blade.php',
    'admin/block-types/index.blade.php',
    'admin/block-types/partials/contract-items.blade.php',
    'admin/block-types/partials/contract-modal.blade.php',
    'admin/block-types/partials/edit-modal.blade.php',
    'admin/blocks/_form.blade.php',
    'admin/blocks/_type-picker.blade.php',
    'admin/blocks/create.blade.php',
    'admin/blocks/edit.blade.php',
    'admin/blocks/index.blade.php',
    'admin/blocks/partials/column-items-editor-row.blade.php',
    'admin/blocks/partials/column-items-editor.blade.php',
    'admin/contact-messages/index.blade.php',
    'admin/contact-messages/show.blade.php',
    'admin/dashboard.blade.php',
    'admin/media/_asset-card.blade.php',
    'admin/media/asset-picker-panel.blade.php',
    'admin/media/edit.blade.php',
    'admin/media/index.blade.php',
    'admin/navigation/_form.blade.php',
    'admin/navigation/create.blade.php',
    'admin/navigation/edit.blade.php',
    'admin/navigation/index.blade.php',
    'admin/navigation/partials/modal.blade.php',
    'admin/navigation/partials/tree-list.blade.php',
    'admin/domains/index.blade.php',
    'admin/locales/form.blade.php',
    'admin/locales/index.blade.php',
    'admin/page-layout-slots/_form.blade.php',
    'admin/page-layout-slots/create.blade.php',
    'admin/page-layout-slots/edit.blade.php',
    'admin/page-layouts/_form.blade.php',
    'admin/page-layouts/create.blade.php',
    'admin/page-layouts/edit.blade.php',
    'admin/page-layouts/index.blade.php',
    'admin/page-layouts/partials/slots-card.blade.php',
    'admin/pages/_form.blade.php',
    'admin/pages/create.blade.php',
    'admin/pages/duplicate.blade.php',
    'admin/pages/edit.blade.php',
    'admin/pages/index.blade.php',
    'admin/pages/move-site.blade.php',
    'admin/pages/partials/block-outline-item.blade.php',
    'admin/pages/partials/details-modal.blade.php',
    'admin/pages/partials/import-modal.blade.php',
    'admin/pages/partials/inline-block-builder.blade.php',
    'admin/pages/partials/inline-block-fields.blade.php',
    'admin/pages/partials/inline-block-item.blade.php',
    'admin/pages/partials/layout-slot-summary-card.blade.php',
    'admin/pages/partials/page-assets-modal-form.blade.php',
    'admin/pages/partials/page-assets-modals.blade.php',
    'admin/pages/partials/page-assets-tab.blade.php',
    'admin/pages/partials/page-layout-picker.blade.php',
    'admin/pages/partials/slot-block-delete-modal.blade.php',
    'admin/pages/partials/slot-block-modal.blade.php',
    'admin/pages/partials/slot-block-picker-cards.blade.php',
    'admin/pages/partials/slot-block-picker.blade.php',
    'admin/pages/partials/slot-block-row.blade.php',
    'admin/pages/partials/slots-card.blade.php',
    'admin/pages/revisions/index.blade.php',
    'admin/pages/show.blade.php',
    'admin/pages/slot-blocks.blade.php',
    'admin/pages/translations/form.blade.php',
    'admin/reports/visitors/index.blade.php',
    'admin/reports/visitors/insights.blade.php',
    'admin/reports/visitors/page-details.blade.php',
    'admin/slot-types/index.blade.php',
    'admin/sites/clone.blade.php',
    'admin/sites/delete.blade.php',
    'admin/sites/domains/index.blade.php',
    'admin/sites/domains/partials/manage-modal.blade.php',
    'admin/sites/domains/partials/remove-modal.blade.php',
    'admin/sites/seo.blade.php',
    'admin/sites/form.blade.php',
    'admin/sites/index.blade.php',
    'admin/sites/assets.blade.php',
    'admin/sites/partials/details-modal.blade.php',
    'admin/sites/partials/site-variable-modal-form.blade.php',
    'admin/sites/partials/site-variable-modals.blade.php',
    'admin/sites/partials/theme-tab.blade.php',
    'admin/sites/partials/variables-tab.blade.php',
    'admin/shared-slots/_form.blade.php',
    'admin/shared-slots/create.blade.php',
    'admin/shared-slots/edit.blade.php',
    'admin/shared-slots/index.blade.php',
    'admin/shared-slots/revisions/index.blade.php',
    'admin/shared-slots/revisions/show.blade.php',
    'admin/shared-slots/slot-blocks.blade.php',
    'admin/system/search.blade.php',
    'admin/system/settings.blade.php',
  ];

  public const SHARED_ADMIN_VIEW_FILES = [
    'admin/partials/audit-actor.blade.php',
    'admin/partials/flash.blade.php',
    'admin/partials/listing-filters.blade.php',
    'admin/partials/page-actions.blade.php',
    'admin/partials/page-header.blade.php',
    'admin/partials/pagination.blade.php',
    'components/admin/form-actions.blade.php',
  ];

  public const ROOT_SHARED_ADMIN_VIEW_WRAPPER_FILES = [
    'admin/partials/audit-actor.blade.php',
    'admin/partials/flash.blade.php',
    'admin/partials/listing-filters.blade.php',
    'admin/partials/page-actions.blade.php',
    'admin/partials/page-header.blade.php',
    'admin/partials/pagination.blade.php',
    'components/admin/form-actions.blade.php',
  ];

  public const PACKAGE_SEEDER_FILES = [
    'CoreCatalogSeeder.php',
    'IconCatalogSeeder.php',
    'PageTypeSeeder.php',
    'LayoutTypeSeeder.php',
    'SlotTypeSeeder.php',
  ];

  public const PACKAGE_PUBLIC_ASSET_FILES = [
    'cms/brand/apple-touch-icon.png',
    'cms/brand/favicon.svg',
    'cms/brand/favicon-dark.svg',
    'cms/brand/favicon.ico',
    'cms/brand/favicon-16x16.png',
    'cms/brand/favicon-32x32.png',
    'cms/brand/logo-mark-dark.svg',
    'cms/brand/logo-mark-on-accent.svg',
    'cms/brand/logo-mark.svg',
    'cms/css/admin.css',
    'cms/css/email.css',
    'cms/css/guest.css',
    'cms/css/feedback.css',
    'cms/css/public.css',
    'cms/images/error-404.webp',
    'cms/images/error-503.webp',
    'cms/js/admin/asset-picker.js',
    'cms/js/admin/card-media.js',
    'cms/js/admin/api-token-capabilities.js',
    'cms/js/admin/builder-items.js',
    'cms/js/admin/core.js',
    'cms/js/component-tooltips.js',
    'cms/js/admin/jobs.js',
    'cms/js/admin/consent.js',
    'cms/js/admin/embedded-application-settings.js',
    'cms/js/admin/gallery-items.js',
    'cms/js/admin/inline-block-builder.js',
    'cms/js/admin/listing-bulk-actions.js',
    'cms/js/admin/page-builder-modals.js',
    'cms/js/admin/page-slot-source-modals.js',
    'cms/js/admin/rich-text-editor.js',
    'cms/js/admin/slot-block-delete-modal.js',
    'cms/js/admin/slot-block-tree.js',
    'cms/js/admin/two-factor-policy.js',
    'cms/js/admin-sortable-list.js',
    'cms/js/public/public-search-modal.js',
    'cms/js/public/sidebar-navigation.js',
    'cms/js/privacy-consent-sync.js',
    'cms/package-boundary.json',
  ];

  public const ROOT_PUBLIC_ASSET_COMPATIBILITY_FILES = [
    'cms/brand/apple-touch-icon.png',
    'cms/brand/favicon.svg',
    'cms/brand/favicon-dark.svg',
    'cms/brand/favicon.ico',
    'cms/brand/favicon-16x16.png',
    'cms/brand/favicon-32x32.png',
    'cms/brand/logo-mark-dark.svg',
    'cms/brand/logo-mark-on-accent.svg',
    'cms/brand/logo-mark.svg',
    'cms/css/admin.css',
    'cms/css/email.css',
    'cms/css/guest.css',
    'cms/css/feedback.css',
    'cms/css/public.css',
    'cms/images/error-404.webp',
    'cms/images/error-503.webp',
    'cms/js/admin/asset-picker.js',
    'cms/js/admin/card-media.js',
    'cms/js/admin/api-token-capabilities.js',
    'cms/js/admin/builder-items.js',
    'cms/js/admin/core.js',
    'cms/js/component-tooltips.js',
    'cms/js/admin/jobs.js',
    'cms/js/admin/consent.js',
    'cms/js/admin/embedded-application-settings.js',
    'cms/js/admin/gallery-items.js',
    'cms/js/admin/inline-block-builder.js',
    'cms/js/admin/listing-bulk-actions.js',
    'cms/js/admin/page-builder-modals.js',
    'cms/js/admin/page-slot-source-modals.js',
    'cms/js/admin/rich-text-editor.js',
    'cms/js/admin/slot-block-delete-modal.js',
    'cms/js/admin/slot-block-tree.js',
    'cms/js/admin/two-factor-policy.js',
    'cms/js/admin-sortable-list.js',
    'cms/js/public/public-search-modal.js',
    'cms/js/public/sidebar-navigation.js',
    'cms/js/privacy-consent-sync.js',
  ];

  public const PACKAGE_STUB_FILES = [
    'starter/README.md',
    'starter/composer.json.stub',
    'starter/env.example.stub',
  ];

  public const LOW_RISK_RUNTIME_SUPPORT_FILES = [
    'Admin/AdminPagination.php',
    'BlockTypes/BlockTypeIndexState.php',
    'Media/MediaIndexState.php',
    'Pages/PageIndexState.php',
  ];

  public const ICON_RUNTIME_FILES = [
    'Console/SyncWebBlocksUiIconsCommand.php',
    'Http/Controllers/Admin/IconCatalogController.php',
    'Http/Requests/Admin/IconCatalogItemUpdateRequest.php',
    'Support/Icons/IconCatalog.php',
    'Support/Icons/WebBlocksIconManifestSyncer.php',
  ];

  public const ROOT_ICON_RUNTIME_WRAPPER_FILES = [
    'Console/Commands/SyncWebBlocksUiIconsCommand.php',
    'Http/Controllers/Admin/IconCatalogController.php',
    'Http/Requests/Admin/IconCatalogItemUpdateRequest.php',
    'Support/Icons/IconCatalog.php',
    'Support/Icons/WebBlocksIconManifestSyncer.php',
  ];

  public const ADMIN_RUNTIME_FILES = [
    'Http/Controllers/Admin/BlockController.php',
    'Http/Controllers/Admin/BlockTypeController.php',
    'Http/Controllers/Admin/ContactMessageController.php',
    'Http/Controllers/Admin/DashboardController.php',
    'Http/Controllers/Admin/LocaleController.php',
    'Http/Controllers/Admin/MediaController.php',
    'Http/Controllers/Admin/NavigationItemController.php',
    'Http/Controllers/Admin/PageAssetController.php',
    'Http/Controllers/Admin/PageController.php',
    'Http/Controllers/Admin/PageDuplicateController.php',
    'Http/Controllers/Admin/PageImportController.php',
    'Http/Controllers/Admin/PageLayoutController.php',
    'Http/Controllers/Admin/PageLayoutSlotController.php',
    'Http/Controllers/Admin/PageRevisionController.php',
    'Http/Controllers/Admin/PageSiteMoveController.php',
    'Http/Controllers/Admin/PageSlotController.php',
    'Http/Controllers/Admin/PageTranslationController.php',
    'Http/Controllers/Admin/SharedSlotController.php',
    'Http/Controllers/Admin/SharedSlotRevisionController.php',
    'Http/Controllers/Admin/SiteController.php',
    'Http/Controllers/Admin/SiteDomainController.php',
    'Http/Controllers/Admin/SiteVariableController.php',
    'Http/Controllers/Admin/SlotTypeController.php',
    'Http/Controllers/Admin/SystemSearchController.php',
    'Http/Controllers/Admin/SystemSettingsController.php',
    'Http/Controllers/Admin/VisitorReportController.php',
    'Http/Requests/Admin/BlockRequest.php',
    'Http/Requests/Admin/BlockTypeRequest.php',
    'Http/Requests/Admin/DuplicatePageRequest.php',
    'Http/Requests/Admin/LocaleRequest.php',
    'Http/Requests/Admin/MediaFolderRequest.php',
    'Http/Requests/Admin/MediaUpdateRequest.php',
    'Http/Requests/Admin/MediaUploadRequest.php',
    'Http/Requests/Admin/MovePageSiteRequest.php',
    'Http/Requests/Admin/NavigationItemReorderRequest.php',
    'Http/Requests/Admin/NavigationItemRequest.php',
    'Http/Requests/Admin/PageAssetRequest.php',
    'Http/Requests/Admin/PageImportRequest.php',
    'Http/Requests/Admin/PageLayoutRequest.php',
    'Http/Requests/Admin/PageLayoutSlotRequest.php',
    'Http/Requests/Admin/PageRequest.php',
    'Http/Requests/Admin/PageTranslationRequest.php',
    'Http/Requests/Admin/SharedSlotRequest.php',
    'Http/Requests/Admin/SiteCloneRequest.php',
    'Http/Requests/Admin/SiteDeleteRequest.php',
    'Http/Requests/Admin/SiteDomainStoreRequest.php',
    'Http/Requests/Admin/SiteDomainUpdateRequest.php',
    'Http/Requests/Admin/SiteRequest.php',
    'Http/Requests/Admin/SiteVariableRequest.php',
    'Http/Requests/Admin/SystemSettingsRequest.php',
    'Http/Requests/Admin/StorePageSlotRequest.php',
    'Http/Requests/Admin/SyncPageLayoutSlotsRequest.php',
    'Http/Requests/Admin/UpdatePageSlotSourceRequest.php',
    'Models/SiteLocale.php',
    'Models/SiteVariable.php',
    'Support/BlockTypes/BlockTypeContractRegistry.php',
    'Support/Blocks/BlockDeletionManager.php',
    'Support/Blocks/BlockPayloadWriter.php',
    'Support/Blocks/BlockTranslationResolver.php',
    'Support/Locales/LocaleLifecycleGuard.php',
    'Support/Locales/LocaleLifecycleReport.php',
    'Support/Media/MediaKindResolver.php',
    'Support/Media/MediaUsageFilter.php',
    'Support/Media/MediaUsageResolver.php',
    'Support/Navigation/NavigationTree.php',
    'Support/Pages/PageDuplicateResult.php',
    'Support/Pages/PageDuplicateValidationResult.php',
    'Support/Pages/PageDuplicateValidator.php',
    'Support/Pages/PageDuplicator.php',
    'Support/Pages/PageJsonImporter.php',
    'Support/Pages/PageLayoutManager.php',
    'Support/Pages/PageLayoutSlotComparison.php',
    'Support/Pages/PageLayoutSlotSyncer.php',
    'Support/Pages/PageRevisionManager.php',
    'Support/Pages/PageSiteMoveResult.php',
    'Support/Pages/PageSiteMoveValidationResult.php',
    'Support/Pages/PageSiteMoveValidator.php',
    'Support/Pages/PageSiteMover.php',
    'Support/Pages/PageWorkflowManager.php',
    'Support/Search/PublicSearchSchema.php',
    'Support/SharedSlots/SharedSlotRevisionManager.php',
    'Support/SharedSlots/SharedSlotSchema.php',
    'Support/SharedSlots/SharedSlotSourcePageManager.php',
    'Support/Sites/SiteCloneOptions.php',
    'Support/Sites/SiteCloneResult.php',
    'Support/Sites/SiteCloneService.php',
    'Support/Sites/SiteDeleteResult.php',
    'Support/Sites/SiteDeleteService.php',
    'Support/Sites/SiteDomainManager.php',
    'Support/Sites/SiteDomainNormalizer.php',
    'Support/Sites/SiteHandle.php',
    'Support/Visitors/VisitorReportsQuery.php',
  ];

  public const ROOT_ADMIN_RUNTIME_WRAPPER_FILES = [
    'Http/Controllers/Admin/BlockController.php',
    'Http/Controllers/Admin/BlockTypeController.php',
    'Http/Controllers/Admin/ContactMessageController.php',
    'Http/Controllers/Admin/DashboardController.php',
    'Http/Controllers/Admin/LocaleController.php',
    'Http/Controllers/Admin/MediaController.php',
    'Http/Controllers/Admin/NavigationItemController.php',
    'Http/Controllers/Admin/PageAssetController.php',
    'Http/Controllers/Admin/PageController.php',
    'Http/Controllers/Admin/PageDuplicateController.php',
    'Http/Controllers/Admin/PageImportController.php',
    'Http/Controllers/Admin/PageLayoutController.php',
    'Http/Controllers/Admin/PageLayoutSlotController.php',
    'Http/Controllers/Admin/PageRevisionController.php',
    'Http/Controllers/Admin/PageSiteMoveController.php',
    'Http/Controllers/Admin/PageSlotController.php',
    'Http/Controllers/Admin/PageTranslationController.php',
    'Http/Controllers/Admin/SharedSlotController.php',
    'Http/Controllers/Admin/SharedSlotRevisionController.php',
    'Http/Controllers/Admin/SiteAssetController.php',
    'Http/Controllers/Admin/SiteController.php',
    'Http/Controllers/Admin/SiteDomainController.php',
    'Http/Controllers/Admin/SiteVariableController.php',
    'Http/Controllers/Admin/SlotTypeController.php',
    'Http/Controllers/Admin/SystemSearchController.php',
    'Http/Controllers/Admin/SystemSettingsController.php',
    'Http/Controllers/Admin/VisitorReportController.php',
    'Http/Requests/Admin/BlockRequest.php',
    'Http/Requests/Admin/BlockTypeRequest.php',
    'Http/Requests/Admin/DuplicatePageRequest.php',
    'Http/Requests/Admin/LocaleRequest.php',
    'Http/Requests/Admin/MediaFolderRequest.php',
    'Http/Requests/Admin/MediaUpdateRequest.php',
    'Http/Requests/Admin/MediaUploadRequest.php',
    'Http/Requests/Admin/MovePageSiteRequest.php',
    'Http/Requests/Admin/NavigationItemReorderRequest.php',
    'Http/Requests/Admin/NavigationItemRequest.php',
    'Http/Requests/Admin/PageAssetRequest.php',
    'Http/Requests/Admin/PageImportRequest.php',
    'Http/Requests/Admin/PageLayoutRequest.php',
    'Http/Requests/Admin/PageLayoutSlotRequest.php',
    'Http/Requests/Admin/PageRequest.php',
    'Http/Requests/Admin/PageTranslationRequest.php',
    'Http/Requests/Admin/SharedSlotRequest.php',
    'Http/Requests/Admin/SiteAssetRequest.php',
    'Http/Requests/Admin/SiteCloneRequest.php',
    'Http/Requests/Admin/SiteDeleteRequest.php',
    'Http/Requests/Admin/SiteDomainStoreRequest.php',
    'Http/Requests/Admin/SiteDomainUpdateRequest.php',
    'Http/Requests/Admin/SiteRequest.php',
    'Http/Requests/Admin/SiteVariableRequest.php',
    'Http/Requests/Admin/SystemSettingsRequest.php',
    'Http/Requests/Admin/StorePageSlotRequest.php',
    'Http/Requests/Admin/SyncPageLayoutSlotsRequest.php',
    'Http/Requests/Admin/UpdatePageSlotSourceRequest.php',
    'Models/SiteLocale.php',
    'Models/SiteVariable.php',
    'Support/BlockTypes/BlockTypeContractRegistry.php',
    'Support/Blocks/BlockDeletionManager.php',
    'Support/Blocks/BlockPayloadWriter.php',
    'Support/Blocks/BlockTranslationResolver.php',
    'Support/Locales/LocaleLifecycleGuard.php',
    'Support/Locales/LocaleLifecycleReport.php',
    'Support/Media/MediaKindResolver.php',
    'Support/Media/MediaUsageFilter.php',
    'Support/Media/MediaUsageResolver.php',
    'Support/Navigation/NavigationTree.php',
    'Support/Pages/PageDuplicateResult.php',
    'Support/Pages/PageDuplicateValidationResult.php',
    'Support/Pages/PageDuplicateValidator.php',
    'Support/Pages/PageDuplicator.php',
    'Support/Pages/PageJsonImporter.php',
    'Support/Pages/PageLayoutManager.php',
    'Support/Pages/PageLayoutSlotComparison.php',
    'Support/Pages/PageLayoutSlotSyncer.php',
    'Support/Pages/PageRevisionManager.php',
    'Support/Pages/PageSiteMoveResult.php',
    'Support/Pages/PageSiteMoveValidationResult.php',
    'Support/Pages/PageSiteMoveValidator.php',
    'Support/Pages/PageSiteMover.php',
    'Support/Pages/PageWorkflowManager.php',
    'Support/Search/PublicSearchSchema.php',
    'Support/SharedSlots/SharedSlotRevisionManager.php',
    'Support/SharedSlots/SharedSlotSchema.php',
    'Support/SharedSlots/SharedSlotSourcePageManager.php',
    'Support/Sites/SiteCloneOptions.php',
    'Support/Sites/SiteCloneResult.php',
    'Support/Sites/SiteCloneService.php',
    'Support/Sites/SiteAssetStore.php',
    'Support/Sites/SiteAssetWriteException.php',
    'Support/Sites/SiteDeleteResult.php',
    'Support/Sites/SiteDeleteService.php',
    'Support/Sites/SiteDomainManager.php',
    'Support/Sites/SiteDomainNormalizer.php',
    'Support/Sites/SiteHandle.php',
    'Support/Sites/SitePublicDirectoryManager.php',
    'Support/Visitors/VisitorReportsQuery.php',
  ];

  public const ICON_ADMIN_INDEX_ROUTE_NAME = 'admin.system.icons.index';

  public const ICON_ADMIN_UPDATE_ROUTE_NAME = 'admin.system.icons.update';

  public const ICON_SYNC_COMMAND_NAME = 'icons:sync-webblocks-ui';

  public const PACKAGE_CONSOLE_COMMANDS = [
    CheckMediaStorageCommand::class,
    WorkSeoAuditsCommand::class,
    WorkJobsCommand::class,
    ResetTwoFactorCommand::class,
    BlockSettingsAuditCommand::class,
    PruneEditorRecoveriesCommand::class,
    SchedulerStatusCommand::class,
    SchedulerSetupCommand::class,
    DispatchSiteNotificationsCommand::class,
    ExtensionResidualsCommand::class,
    ExtensionRemovalCommand::class,
    PluginMigrateCommand::class,
    PluginProbeCommand::class,
    PackageStatusCommand::class,
    InstallationCommand::class,
    PublishUpdateCommand::class,
    PairPublisherTestCommand::class,
    PrunePromotedStagedUpdatesCommand::class,
    GenerateUpdateSigningKeyCommand::class,
    ContactMailDiagnoseCommand::class,
    DoctorNativeLocalCommand::class,
    SmokeNativeLocalCommand::class,
    SearchRebuildCommand::class,
    SyncWebBlocksUiIconsCommand::class,
    AdminTranslationAuditCommand::class,
    BlockTypeContractsAuditCommand::class,
    ImportDemoMedia::class,
    MediaVariantsCommand::class,
    MaintenanceCleanupCommand::class,
    RefreshSystemReportsCommand::class,
    VisitorReportCleanupCommand::class,
    ResetPrimitiveBlocksCommand::class,
    SiteCloneCommand::class,
    SiteDeleteCommand::class,
    SiteExportCommand::class,
    SiteImportCommand::class,
    SitePromotionApplyCommand::class,
    SitePromotionDryRunCommand::class,
    SitePromotionInspectCommand::class,
    SyncCoreBlockTypesCommand::class,
    CatalogRepairCommand::class,
    StarterContentCommand::class,
    SystemBackupRestoreCommand::class,
    SystemBackupCleanupCommand::class,
    WorkSystemBackupCommand::class,
    SystemUpdateRunsCommand::class,
    RunSystemUpdateCommand::class,
    FinalizeSystemUpdateCommand::class,
    WorkAdminSystemUpdateCommand::class,
    RunUpdateChainStepCommand::class,
    VerifyUpdateChainCommand::class,
    VerifyDependencySecurityCommand::class,
      ResolvePreApplySystemUpdateCommand::class,
    DependencySecurityCommand::class,
    DependencyCheckpointCommand::class,
    SystemUpdatePruneRunsCommand::class,
  ];

  public const CONFIG_PUBLISH_TAG = 'webblocks-cms-config';

  public const ASSETS_PUBLISH_TAG = 'webblocks-cms-assets';

  public const STUBS_PUBLISH_TAG = 'webblocks-cms-stubs';

  public const ASSETS_PUBLISH_TARGET = 'public/cms';

  public const STUBS_PUBLISH_TARGET = 'stubs/vendor/webblocks-cms';

  public const PACKAGE_COMPOSER_NAME = 'fklavyenet/webblocks-cms';

  public const STARTER_PACKAGE_NAME = 'fklavyenet/webblocks-cms-starter';

  public const TARGET_INSTALL_COMMAND = 'composer require fklavyenet/webblocks-cms';

  public const TARGET_UPDATE_COMMAND = 'composer update fklavyenet/webblocks-cms';

  public const ROOT_RUNTIME_ASSET_COMPATIBILITY_PATH = 'public/cms';

  public const PACKAGE_SOURCE_AUTHORITY_DOMAINS = [
    'CMS admin and public route trees',
    'package-owned admin controllers, requests, support, and views for safely movable CMS runtime slices',
    'package-owned public layout, page/search shells, and shipped public block renderers',
    'package-owned CMS model foundation except the install-owned User model',
    'package-owned shared admin partials and admin layout, with no root admin layout alias preserved',
    'package-owned seeder, stub, and movable public asset source files',
  ];

  public const ROOT_COMPATIBILITY_WRAPPER_DOMAINS = [
    'minimal host-owned app shell files for auth, install, profile, User, providers, and project-layer boundaries',
    'small operational transition app files that still serve source-maintained install or legacy asset workflows',
    'root Blade wrappers for moved admin/public views and shared admin partials, excluding the removed admin layout alias',
    'root seeder wrappers for moved package seeders',
    'root public/cms runtime copies that keep active asset URLs stable',
  ];

  public const STARTER_SPLIT_BLOCKERS = [
    'install, auth, and profile runtime remain host-owned',
    'App\\Models\\User remains install-owned',
    'root public/cms remains the active runtime asset compatibility path',
    'root migration authority and root update/install operational flows remain authoritative',
  ];

  public function register(): void
  {
    $this->app->scoped(LogFormatSettings::class);
    $this->app->booting(function (): void {
      $channels = $this->app['config']->get('logging.channels', []);
      foreach ($channels as $name => &$channel) {
        if (! in_array($channel['driver'] ?? null, ['single', 'daily'], true)) {
          continue;
        }
        $tap = CmsLogTap::class;
        $channel['tap'] = array_values(array_unique([...($channel['tap'] ?? []), $tap]));
        if ($this->app->resolved('log')) {
          $logger = $this->app['log']->getChannels()[$name] ?? null;
          if ($logger instanceof Logger) {
            (new CmsLogTap)($logger);
          }
        }
      }
      unset($channel);
      $this->app['config']->set('logging.channels', $channels);
    });
    $this->app->singleton(ConsentIntegrations::class);
    $this->app->scoped(RequestMemo::class);
    $this->app->tag([RedirectManagerDiscovery::class], PublicRouteDiscoveryProvider::class);
    $this->app->extend('translation.loader', fn ($loader) => new NativeLanguageLoader($loader));
    $this->app->scoped(SiteLocaleValidation::class);
    $this->app->scoped(BlockCopyCatalog::class);
    $this->app->scoped(BlockIndexTargets::class);
    $this->app->scoped(ContentVersionUpdates::class);
    $this->app->scoped(BlockMutationBatch::class);
    $this->app->scoped(RestoredBlockReads::class);
    $this->app->scoped(RestoredIndexTargets::class);
    $this->app->scoped(RestoreLookups::class);
    $this->app->singleton(PageListCache::class);
    $this->app->singleton(NavigationCache::class);
    $this->app->singleton(SeoSourceVersion::class);
    // Resolve the current scope at call time, including from long-lived helpers.
    // Pivot/raw writes bypass model events; they must invalidate negative lookups too.
    $this->app['events']->listen(QueryExecuted::class, static function (QueryExecuted $query): void {
      $app = app();
      if ($app->resolved(RequestMemo::class)) {
        $app->make(RequestMemo::class)->onQuery($query);
      }
      if ($app->resolved(SiteLocaleValidation::class)) {
        $app->make(SiteLocaleValidation::class)->invalidate($query->sql);
      }
      if ($app->resolved(BlockCopyCatalog::class)) {
        $app->make(BlockCopyCatalog::class)->invalidate($query->sql);
      }
      if ($app->resolved(BlockIndexTargets::class)) {
        $app->make(BlockIndexTargets::class)->invalidate($query->sql);
      }
      if ($app->resolved(StructuredSettings::class)) {
        $app->make(StructuredSettings::class)->onQuery($query);
      }
      if ($app->resolved(RestoredBlockReads::class)) {
        $app->make(RestoredBlockReads::class)->onQuery($query);
      }
      if ($app->resolved(RestoredIndexTargets::class)) {
        $app->make(RestoredIndexTargets::class)->onQuery($query);
      }
      if ($app->resolved(RestoreLookups::class)) {
        $app->make(RestoreLookups::class)->onQuery($query);
      }
      $app->make(PageListCache::class)->onQuery($query);
      $app->make(NavigationCache::class)->onQuery($query);
      $app->make(SeoSourceVersion::class)->onQuery($query);
    });
    $this->app['events']->listen(TransactionRolledBack::class, static function ($event): void {
      $app = app();
      if ($app->resolved(PersistentDocuments::class)) {
        $app->make(PersistentDocuments::class)->rollbackRestoreMetadata($event->connection);
      }
      if ($app->resolved(RestoredSettingWrites::class)) {
        $app->make(RestoredSettingWrites::class)->rollback($event->connection);
      }
      if ($app->resolved(SeoSourceVersion::class)) {
        $app->make(SeoSourceVersion::class)->forgetSnapshotOwners();
      }
      if ($app->resolved(RestoredBlockReads::class)) {
        $app->make(RestoredBlockReads::class)->invalidate();
      }
      if ($app->resolved(RestoredIndexTargets::class)) {
        $app->make(RestoredIndexTargets::class)->invalidate();
      }
      if ($app->resolved(RestoreLookups::class)) {
        $app->make(RestoreLookups::class)->invalidate();
      }
      if ($app->resolved(RequestMemo::class)) {
        $app->make(RequestMemo::class)->clear();
      }
      if ($app->resolved(SiteLocaleValidation::class)) {
        $app->make(SiteLocaleValidation::class)->invalidate();
      }
      if ($app->resolved(BlockCopyCatalog::class)) {
        $app->make(BlockCopyCatalog::class)->invalidate();
      }
      if ($app->resolved(BlockIndexTargets::class)) {
        $app->make(BlockIndexTargets::class)->invalidate();
      }
    });
    $this->app['events']->listen(TransactionCommitted::class, static function ($event): void {
      $app = app();
      if ($event->connection->transactionLevel() === 0 && $app->resolved(SeoSourceVersion::class)) {
        $app->make(SeoSourceVersion::class)->forgetSnapshotOwners();
      }
      if ($event->connection->transactionLevel() === 0 && $app->resolved(RestoredBlockReads::class)) {
        $app->make(RestoredBlockReads::class)->invalidate();
      }
      if ($event->connection->transactionLevel() === 0 && $app->resolved(RestoredIndexTargets::class)) {
        $app->make(RestoredIndexTargets::class)->invalidate();
      }
      if ($event->connection->transactionLevel() === 0 && $app->resolved(RestoreLookups::class)) {
        $app->make(RestoreLookups::class)->invalidate();
      }
      if ($event->connection->transactionLevel() === 0 && $app->resolved(SiteLocaleValidation::class)) {
        $app->make(SiteLocaleValidation::class)->invalidate();
      }
      if ($event->connection->transactionLevel() === 0 && $app->resolved(BlockCopyCatalog::class)) {
        $app->make(BlockCopyCatalog::class)->invalidate();
      }
      if ($event->connection->transactionLevel() === 0 && $app->resolved(BlockIndexTargets::class)) {
        $app->make(BlockIndexTargets::class)->invalidate();
      }
    });
    $this->app->singleton(BackupOperations::class);
    $this->app->instance(TwoFactorStorage::class, new TwoFactorStorage('wbcms_two_factor_', 'wbcms.two_factor'));

    $this->app->register(EmbeddedRuntimeServiceProvider::class);

    require_once __DIR__.'/Support/helpers.php';

    $this->registerClassAliases();
    $this->registerConfig();
    $this->app->singleton(SiteNotificationChannels::class);
    $this->app->singleton(PanelNotificationSources::class);
    $this->registerNativeLocalDoctor();
    $this->registerPlugins();

    $this->app->bind(SystemUpdater::class, CmsClientSystemUpdater::class);
    $this->app->bind(UpdateCommandRunner::class, CmsClientCommandRunner::class);
    $this->app->bind(ClientBackupManager::class, CmsClientBackupManager::class);
    $this->app->bind(ClientInstalledVersionStore::class, CmsClientInstalledVersionStore::class);
    $this->app->bind(ClientPostApplyRunner::class, CmsClientPostApplyRunner::class);
    $this->app->singleton(CmsUpdateProgress::class);
    $this->app->singleton(ProgressReporter::class, CmsProgressReporter::class);
    $this->app->singleton(CmsPackageRollback::class);
    $this->app->singleton(CmsPublisherArtifact::class);
    $this->app->singleton(CmsChainContext::class);
    $this->app->singleton(CmsUpdateAdmissionContext::class);
    $this->app->singleton(DependencySecurityContext::class);
    $this->app->singleton(ManagedComposerTool::class);
    $this->app->bind(UpdateAdmission::class, CmsChainAdmission::class);
    $this->app->bind(UpdatePackageDownloader::class, CmsUpdateDownloader::class);
    $this->app->bind(UpdatePackageExtractor::class, CmsUpdateExtractor::class);
    $this->app->singleton(PersistentDocuments::class);
    $this->app->scoped(RevisionGraphStore::class);
    $this->app->singleton(StructuredSettings::class);
    $this->app->singleton(RestoredSettingWrites::class);
    $this->app->singleton(RelationalDocuments::class);
    $this->app->singleton(TokenRelations::class);
    $this->app->bind(ClientRunRecorder::class, CmsClientRunRecorder::class);
  }

  public function boot(): void
  {
    CommerceDelivery::tagLegacyEnvelopes();
    $this->app['events']->listen(JobProcessing::class,
      static fn ($event) => CommerceDelivery::guardLegacy($event));
    MediaStoragePermissions::configure();
    $this->configureEmbeddedPublisherClient();
    $this->callAfterResolving(ExceptionHandler::class, function (ExceptionHandler $handler): void {
      if ($handler instanceof ExceptionsHandler) {
      NativeManagementExceptions::register($handler);
      }
    });
    $this->bootMiddlewareAliases();
    $httpKernel = $this->app->make(HttpKernel::class);
    $httpKernel->pushMiddleware(CleanupDisposableFiles::class);
    $httpKernel->pushMiddleware(RecordPublicPageViews::class);
    // Minimal console-only hosts (including plugin probes) have no web group.
    if (array_key_exists('web', $httpKernel->getMiddlewareGroups())) {
      $httpKernel->appendMiddlewareToGroup('web', RevokeResetCmsSessions::class);
      $httpKernel->appendMiddlewareToGroup('web', RequireCmsTwoFactor::class);
      $httpKernel->addToMiddlewarePriorityBefore(SubstituteBindings::class, RequireCmsTwoFactor::class);
      $httpKernel->addToMiddlewarePriorityBefore(RequireCmsTwoFactor::class, RevokeResetCmsSessions::class);
    }
    Event::listen(Login::class, function (Login $event): void {
      if ($event->guard === 'web' && request()->hasSession()) {
        request()->session()->forget([TwoFactorSession::VERIFIED, TwoFactorSession::SETUP]);
        app(TwoFactorAccountState::class)->stamp(request(), $event->user);
      }
    });
    // Include authentication, plugin and API responses without changing public pages.
    $this->app->make(HttpKernel::class)->prependMiddleware(PreventAdministrativeIndexing::class);
    $this->bootAuthorization();
    $this->bootRateLimiters();
    $this->bootCommands();
    $this->bootSchedule();
    foreach ([SystemBackup::class, SystemSetting::class,
      Media::class, PageRevision::class,
      SharedSlotRevision::class, SiteExport::class,
      SiteImport::class] as $model) {
      $invalidate = fn () => app(SystemMaintenanceReports::class)->invalidate();
      $model::saved($invalidate);
      $model::deleted($invalidate);
    }
    $this->bootInternalApiCsrfExclusions();
    $this->bootRoutes();
    if (Route::has('admin.system.updates.indicator')) {
      PreventRequestsDuringMaintenance::except([
        ltrim(route('admin.system.updates.indicator', [], false), '/'),
      ]);
    }
    $this->bootViews();
    $this->bootNotFoundView();
    $this->bootPanelErrorViews();
    \Illuminate\Support\Facades\View::composer('webblocks-cms::layouts.public', function (View $view): void {
      app(SystemPageRenderer::class)->compose($view);
    });
    \Illuminate\Support\Facades\View::composer('webblocks-cms::search.partials.noscript', function (View $view): void {
      if (request()->boolean('cms_search') && ! ($view->getData()['previewMode'] ?? false)) {
        $data = app(PublicSearchResolver::class)->resolve(app(PublicSearchRequest::class));
        $view->with($data);
      }
    });
    $this->bootMigrations();
    $this->bootPublishing();
    $this->bootRuntimeAssetCompatibility();

    // Run after the whole application has booted so every route (including the
    // host app's own routes such as login/register) is registered and can be
    // reserved from plugin catch-all routes.
    $this->app->booted(function (): void {
      $this->preserveHostPublicRouteNames();
      if (! app(PluginRecoveryMode::class)->active()) {
        app(PluginRouteRegistrar::class)->protectCorePublicRoutesFromPluginCatchAlls();
      }
    });
  }

  protected function configureEmbeddedPublisherClient(): void
  {
    $configuredProduct = $this->app['config']->get('publisher-client.product');

    if (is_string($configuredProduct) && $configuredProduct !== '' && $configuredProduct !== 'webblocks-cms') {
      return;
    }

    $this->app->make(CmsPublisherClientConfigurator::class)->configure();
  }

  protected function bootRateLimiters(): void
  {
    RateLimiter::for('webblocks-auth', function (Request $request) {
      // Per-IP backstop across all admin auth endpoints. The precise
      // per-email+IP lockout lives in LoginController; this caps floods and
      // email-rotation attempts from a single source.
      return Limit::perMinute(30)->by($request->ip());
    });

    RateLimiter::for('webblocks-two-factor', function (Request $request) {
      $identity = $request->user('web')?->getAuthIdentifier() ?? $request->session()->get('wbcms.two_factor.pending.user_id', 'guest');

      return [Limit::perMinute(5)->by('two-factor-user:'.$identity), Limit::perMinute(30)->by('two-factor-ip:'.$request->ip())];
    });

    RateLimiter::for('contact-form-submissions', function (Request $request) {
      return Limit::perMinute((int) config('contact.rate_limit_per_minute', 5))
        ->by($request->ip().'|'.((string) $request->input('block_id')));
    });

    RateLimiter::for('engagement-ratings', function (Request $request) {
      return Limit::perMinute(20)->by($request->ip().'|'.((string) $request->input('block_id')));
    });

    RateLimiter::for('engagement-comments', function (Request $request) {
      return Limit::perMinute(3)->by($request->ip().'|'.((string) $request->input('block_id')));
    });

    RateLimiter::for('internal-content-api', function (Request $request) {
      $limits = app(RequestSecuritySettings::class)->values();

      return [
        Limit::perMinute($limits['api_ip_per_minute'])->by('ip:'.$request->ip()),
        Limit::perMinute($limits['api_per_minute'])
          ->by('token:'.$request->ip().'|'.hash('sha256', trim((string) $request->bearerToken()))),
      ];
    });

    foreach (['pages', 'search'] as $surface) {
      RateLimiter::for('cms-public-'.$surface, function (Request $request) use ($surface) {
        $limits = app(RequestSecuritySettings::class)->values();

        return [
          Limit::perMinute($limits[$surface.'_per_minute'])->by('minute:'.$request->ip()),
          Limit::perHour($limits[$surface.'_per_hour'])->by('hour:'.$request->ip()),
        ];
      });
    }

    // Group backstop for every plugin-owned public route. It is deliberately
    // loose enough not to break a read endpoint a block polls, and a plugin
    // that writes is expected to add its own stricter per-route throttle. The
    // key includes the plugin prefix so one noisy plugin cannot exhaust the
    // budget of another.
    RateLimiter::for('plugin-public-routes', function (Request $request) {
      $segments = $request->segments();

      return Limit::perMinute((int) config('webblocks-plugins.public_routes.rate_limit_per_minute', 60))
        ->by($request->ip().'|'.((string) ($segments[1] ?? '')));
    });
  }

  protected function bootCommands(): void
  {
    if (! $this->app->runningInConsole()) {
      return;
    }

    $this->commands(self::PACKAGE_CONSOLE_COMMANDS);
    $this->commands(app(PluginCommandRegistrar::class)->enabledCommands());

    if ($this->installCommandShouldLoad()) {
      $this->commands([InstallWebBlocksCmsCommand::class]);
    }
  }

  protected function bootSchedule(): void
  {
    $this->app->booted(function (): void {
      if (! $this->app->bound(Schedule::class)) {
        return;
      }

      $this->app->make(Schedule::class)
        ->call(fn () => app(SchedulerHealth::class)->scheduledHeartbeat())
        ->name('webblocks-scheduler-heartbeat')
        ->everyMinute();

      $this->app->make(Schedule::class)
        ->command('webblocks:jobs:work', ['--scheduled'])->everyMinute()->withoutOverlapping(15);

    });
  }

  protected function bootInternalApiCsrfExclusions(): void
  {
    /*
     * The internal API only. Plugin webhook endpoints used to be listed here by
     * path, one hardcoded pair per plugin core happened to know about; they now
     * declare `routes.webhooks` and the public route registrar drops the check
     * from that group alone, so the exemption belongs to the routes it covers
     * instead of to a list nothing keeps in step with them.
     */
    $paths = [
      'webadmin/api',
      'webadmin/api/*',
    ];

    foreach ($this->internalApiCsrfMiddlewareClasses() as $middleware) {
      if (class_exists($middleware) && method_exists($middleware, 'except')) {
        $middleware::except($paths);
      }
    }
  }

  /**
   * @return array<int, class-string|string>
   */
  protected function internalApiCsrfMiddlewareClasses(): array
  {
    return [
      'App\\Http\\Middleware\\VerifyCsrfToken',
      'Illuminate\\Foundation\\Http\\Middleware\\PreventRequestForgery',
      'Illuminate\\Foundation\\Http\\Middleware\\ValidateCsrfToken',
      'Illuminate\\Foundation\\Http\\Middleware\\VerifyCsrfToken',
    ];
  }

  protected function registerConfig(): void
  {
    foreach ($this->configFiles() as $file) {
      $this->mergeConfigFrom($file, pathinfo($file, PATHINFO_FILENAME));
    }

    // Older published maps must receive newly shipped system variants.
    $mediaDefaults = require __DIR__.'/../config/media_transforms.php';
    $this->app['config']->set('media_transforms.variants', array_replace(
      $mediaDefaults['variants'], $this->app['config']->get('media_transforms.variants', []),
    ));

    SiteTransferDisk::registerDefaultConfigIfMissing();
  }

  protected function registerPlugins(): void
  {
    $this->app->singleton(InstalledPluginRepository::class, fn (): InstalledPluginRepository => new InstalledPluginRepository);
    $this->app->singleton(InstalledPluginDefinitionFactory::class, fn (): InstalledPluginDefinitionFactory => new InstalledPluginDefinitionFactory);
    $this->app->singleton(PluginMigrationRunner::class, fn (): PluginMigrationRunner => new PluginMigrationRunner);
    $this->app->singleton(PluginAccessResolver::class, fn (): PluginAccessResolver => new PluginAccessResolver);
    $this->app->singleton(PluginRuntimeRefresher::class, fn (): PluginRuntimeRefresher => new PluginRuntimeRefresher);

    $this->app->singleton(PluginRegistry::class, function (): PluginRegistry {
      $enabled = config('webblocks-plugins.enabled', []);
      $registry = new PluginRegistry(is_array($enabled) ? $enabled : [], useLiveConfig: true);
      $repository = app(InstalledPluginRepository::class);
      $factory = app(InstalledPluginDefinitionFactory::class);

      if (app(PluginRecoveryMode::class)->active()) {
        return $registry;
      }

      $selected = $repository->installed();
      $configured = [];
      foreach ($selected as $entry) {
        $manifest = $entry['manifest'];
        $handle = (string) $manifest['handle'];
        $configured[$handle] = ! $repository->isDisabled($handle)
          && ! $repository->setupBlocksBoot($handle, (string) $manifest['version'])
          && ($entry['enabled'] || (bool) config("webblocks-plugins.enabled.{$handle}", false));
      }
      $metadata = new PluginRegistry($configured, respectRecoveryMode: false);
      foreach ($selected as $entry) {
        try {
          $metadata->register($factory->make($entry['manifest'], $entry['path'], false));
        } catch (Throwable) {
          $metadata->suppress((string) $entry['manifest']['handle']);
        }
      }
      foreach ($selected as $installed) {
        $handle = (string) ($installed['manifest']['handle'] ?? '');
        $enabledByConfig = $handle !== '' && (bool) config("webblocks-plugins.enabled.{$handle}", false);
        $databaseReady = ! $repository->setupBlocksBoot($handle, (string) ($installed['manifest']['version'] ?? ''));

        $shouldLoad = $metadata->isActive($handle) && $databaseReady && ! $repository->isDisabled($handle) && ($installed['enabled'] || $enabledByConfig);
        try {
          $registry->register($factory->make($installed['manifest'], $installed['path'], $shouldLoad));
        } catch (Throwable) {
          $fallback = PluginDefinition::make($handle)
            ->label((string) ($installed['manifest']['label'] ?? $handle))
            ->version((string) $installed['manifest']['version'])
            ->requiresCms($installed['manifest']['required_cms_version'] ?? null)
            ->source('manual upload')->installPath($installed['path']);
          app(PluginRuntimeGuard::class)->quarantineIn($registry, $fallback, 'source');
          $registry->register($fallback);
        }
      }

      return $registry;
    });
    $this->app->scoped(PluginAppearance::class);

    $this->app->singleton(PluginPermissionRegistry::class, fn ($app): PluginPermissionRegistry => new PluginPermissionRegistry(
      $app->make(PluginRegistry::class)
    ));

    $this->app->singleton(PluginAuthorizationRegistrar::class, fn ($app): PluginAuthorizationRegistrar => new PluginAuthorizationRegistrar(
      $app->make(PluginPermissionRegistry::class),
      $app->make(PluginAccessResolver::class)
    ));

    $this->app->singleton(PluginAdminExtensionRegistry::class, fn ($app): PluginAdminExtensionRegistry => new PluginAdminExtensionRegistry(
      $app->make(PluginRegistry::class)
    ));

    $this->app->singleton(PluginBlockRegistry::class, fn ($app): PluginBlockRegistry => new PluginBlockRegistry(
      $app->make(PluginRegistry::class)
    ));

    $this->app->singleton(PluginBlockCatalog::class, fn ($app): PluginBlockCatalog => new PluginBlockCatalog(
      $app->make(PluginRegistry::class)
    ));

    $this->app->singleton(ContentSourceRegistry::class, fn ($app): ContentSourceRegistry => new ContentSourceRegistry(
      $app->make(PluginRegistry::class)
    ));
    $this->app->singleton(ContentBindingResolver::class);
    $this->app->singleton(ContentCollectionRenderer::class);
    $this->app->singleton(ContentSourceEditor::class);
    $this->app->singleton(ContentSourceRuntime::class);

    /*
     * Deliberately not a singleton: it is resolved right after a plugin
     * lifecycle change forgets the registry, and a memoized instance would
     * sync the plugin set that the change replaced.
     */
    $this->app->bind(PluginBlockTypeCatalogSyncer::class, fn ($app): PluginBlockTypeCatalogSyncer => new PluginBlockTypeCatalogSyncer(
      $app->make(PluginRegistry::class),
      $app->make(PluginBlockCatalog::class),
      $app->make(CoreBlockTypeCatalogSyncer::class)
    ));

    $this->app->singleton(PluginPublicAssetRegistry::class, fn ($app): PluginPublicAssetRegistry => new PluginPublicAssetRegistry(
      $app->make(PluginRegistry::class)
    ));
  }

  protected function registerNativeLocalDoctor(): void
  {
    $this->app->singleton(NativeLocalProbe::class, fn (): NativeLocalProbe => new SystemNativeLocalProbe);
  }

  protected function bootRoutes(): void
  {
    $this->loadGuardedRouteFiles(
      $this->packageInstallRoutesShouldLoad(),
      $this->installRouteFiles()
    );

    $this->loadGuardedRouteFiles(
      $this->packageAuthRoutesShouldLoad(),
      $this->authRouteFiles()
    );

    $this->loadGuardedRouteFiles(
      $this->diagnosticRoutesShouldLoad(),
      $this->diagnosticRouteFiles()
    );

    $this->loadGuardedRouteFiles(
      $this->packageAdminRoutesShouldLoad(),
      $this->adminRouteFiles()
    );

    $this->loadGuardedRouteFiles(
      $this->packageAdminRoutesShouldLoad() || $this->packagePublicRoutesShouldLoad(),
      $this->namedRouteFiles('theme-assets.php')
    );

    $this->loadGuardedRouteFiles(
      $this->packagePublicRoutesShouldLoad(),
      $this->publicRouteFiles()
    );

    if (! $this->app->routesAreCached()) {
      require __DIR__.'/../routes/plugin-recovery.php';
      require __DIR__.'/../routes/two-factor.php';
    }
    if (! app(PluginRecoveryMode::class)->isolatesRuntime()) {
      app(PluginRuntimeRegistrar::class)->register();
    }
  }

  protected function preserveHostPublicRouteNames(): void
  {
    if ($this->app->routesAreCached()) {
      return;
    }

    $routes = $this->app->make('router')->getRoutes();
    $hostNames = [];

    foreach ($routes->getRoutes() as $route) {
      if (! $route->isFallback && $route->getName() !== null) {
        $hostNames[$route->getName()] = true;
      }
    }

    foreach ($routes->getRoutes() as $route) {
      $name = $route->getName();

      if ($route->isFallback && isset($hostNames[$name])
        && str_starts_with(ltrim($route->getActionName(), '\\'), 'WebBlocks\\Cms\\Http\\Controllers\\Public\\PageController@')) {
        // A mounted CMS homepage and a host's named home coexist as different
        // URIs. Preserve the host name and avoid duplicate names in route:cache.
        $route->setAction([...$route->getAction(), 'as' => 'webblocks.public.'.$name]);
      }
    }

    $routes->refreshNameLookups();
  }

  protected function diagnosticRoutesShouldLoad(): bool
  {
    return (bool) config(self::DIAGNOSTIC_ROUTE_LOADING_CONFIG, false);
  }

  protected function packageAdminRoutesShouldLoad(): bool
  {
    if (! (bool) config(self::PACKAGE_ADMIN_ROUTE_LOADING_CONFIG, false)) {
      return false;
    }

    if ((bool) config(self::PACKAGE_ADMIN_STATUS_ROUTE_LOADING_CONFIG, false)
      && app('router')->getRoutes()->getByName(self::PACKAGE_ADMIN_ROUTE_NAME) === null) {
      return true;
    }

    return app('router')->getRoutes()->getByName(self::ICON_ADMIN_INDEX_ROUTE_NAME) === null;
  }

  protected function packageAuthRoutesShouldLoad(): bool
  {
    return app('router')->getRoutes()->getByName('webblocks.auth.login') === null;
  }

  protected function packageInstallRoutesShouldLoad(): bool
  {
    $configured = config('webblocks-cms.install.load_routes');

    if ($configured !== null) {
      return (bool) $configured
        && app('router')->getRoutes()->getByName('webblocks-cms.install.notice') === null;
    }

    return ! $this->runningInsideMaintenanceRepository()
      && app('router')->getRoutes()->getByName('webblocks-cms.install.notice') === null;
  }

  protected function installCommandShouldLoad(): bool
  {
    return $this->app->runningUnitTests() || ! $this->runningInsideMaintenanceRepository();
  }

  protected function packagePublicRoutesShouldLoad(): bool
  {
    if (! (bool) config(self::PACKAGE_PUBLIC_ROUTE_LOADING_CONFIG, false)) {
      return false;
    }

    if ((bool) config(self::PACKAGE_PUBLIC_STATUS_ROUTE_LOADING_CONFIG, false)
      && app('router')->getRoutes()->getByName(self::PACKAGE_PUBLIC_ROUTE_NAME) === null) {
      return true;
    }

    // A host homepage must not disable CMS search, sitemap or content fallback.
    return true;
  }

  /**
     * @return array<int, string>
     */
  protected function diagnosticRouteFiles(): array
  {
    return $this->namedRouteFiles(self::DIAGNOSTIC_ROUTE_FILE);
  }

  /**
     * @return array<int, string>
     */
  protected function adminRouteFiles(): array
  {
    return [...$this->namedRouteFiles(self::PACKAGE_ADMIN_ROUTE_FILE), ...$this->namedRouteFiles('mcp.php')];
  }

  protected function authRouteFiles(): array
  {
    return $this->namedRouteFiles(self::PACKAGE_AUTH_ROUTE_FILE);
  }

  protected function installRouteFiles(): array
  {
    return $this->namedRouteFiles(self::PACKAGE_INSTALL_ROUTE_FILE);
  }

  /**
     * @return array<int, string>
     */
  protected function publicRouteFiles(): array
  {
    return $this->namedRouteFiles(self::PACKAGE_PUBLIC_ROUTE_FILE);
  }

  protected function bootViews(): void
  {
    $this->app->make('view')->composer('webblocks-cms::admin.partials.flash', PluginRecoveryNoticeComposer::class);
    $this->loadTranslationsFrom($this->langPath(), self::VIEW_NAMESPACE);
    $this->bootPluginTranslations();

    if (! is_dir($this->viewsPath())) {
      return;
    }

    $this->loadViewsFrom($this->viewsPath(), self::VIEW_NAMESPACE);
    $this->app->make('view')->composer([
      self::VIEW_NAMESPACE.'::layouts.admin',
      self::VIEW_NAMESPACE.'::admin.system.plugins.show',
    ], PluginAppearanceComposer::class);
    $this->app->make('view')->composer(self::VIEW_NAMESPACE.'::layouts.admin', PanelNotificationsComposer::class);
    $this->app->make('view')->composer(self::VIEW_NAMESPACE.'::layouts.admin', QuickSettingsComposer::class);
    $this->app->make('view')->composer(self::VIEW_NAMESPACE.'::layouts.admin', PublicSiteMenuComposer::class);
  }

  /**
   * Renders the package's branded 404 for HTML requests. The host
   * app's own resources/views/errors/404.blade.php keeps winning — Laravel's
   * error-view flow resolves it before this renderable's fallback matters,
   * and the file check below keeps this renderable from shadowing it. JSON
   * requests keep their JSON 404.
   */
  protected function bootNotFoundView(): void
  {
    $this->callAfterResolving(ExceptionHandler::class, function (ExceptionHandler $handler): void {
      if (! $handler instanceof ExceptionsHandler) {
        return;
      }

      $handler->renderable(function (NotFoundHttpException $exception, Request $request) {
        if ($request->expectsJson() || is_file(resource_path('views/errors/404.blade.php'))) {
          return null;
        }

        if ($request->is('webadmin', 'webadmin/*') && ! $request->is('webadmin/api', 'webadmin/api/*') && Route::has('admin.dashboard')) {
          return app(UseAdminLocale::class)->handle($request, fn () => response()
            ->view('webblocks-cms::errors.admin-404', ['title' => __('webblocks-cms::admin-feedback.not_found.title')], 404)
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'private, no-store'));
        }

        $systemHtml = app(SystemPageRenderer::class)->notFound($request);

        return $systemHtml !== null
          ? response($systemHtml, 404)->header('X-Robots-Tag', 'noindex, nofollow')->header('Cache-Control', 'private, no-store')
          : response()->view('webblocks-cms::errors.404', ['request' => $request], 404);
      });
    });
  }

  protected function bootPanelErrorViews(): void
  {
    $this->callAfterResolving(ExceptionHandler::class, function (ExceptionHandler $handler): void {
      if (! $handler instanceof ExceptionsHandler) {
        return;
      }

      $handler->renderable(function (HttpExceptionInterface $exception, Request $request) {
        if ($request->expectsJson()) {
          return null;
        }

        $status = $exception->getStatusCode();
        if ($status === 413) {
          try {
            return app(PayloadTooLargeResponse::class)->render($request, $exception);
          } catch (Throwable) {
            // An unknown site or an incomplete installation must keep the original 413.
            return null;
          }
        }

        $message = match (true) {
          $status === 400 && $request->routeIs('webblocks.mcp.authorize') => 'mcp_bad_request',
          $status === 403 && $request->routeIs('admin.*', 'webblocks.mcp.authorize')
            && ! $request->is('webadmin/api', 'webadmin/api/*') => 'forbidden',
          default => null,
        };

        if ($message === null || is_file(resource_path('views/errors/'.$status.'.blade.php'))) {
          return null;
        }

        return app(UseAdminLocale::class)->handle($request, fn () => response()
          ->view('webblocks-cms::errors.admin-http', [
            'title' => __('webblocks-cms::admin-feedback.panel_http.'.$message.'_title'),
            'body' => __('webblocks-cms::admin-feedback.panel_http.'.$message.'_body'),
          ], $status, $exception->getHeaders())
          ->header('X-Robots-Tag', 'noindex, nofollow')
          ->header('Cache-Control', 'private, no-store'));
      });
    });
  }

  protected function bootPluginTranslations(): void
  {
    foreach (app(PluginRegistry::class)->all() as $plugin) {
      $installPath = $plugin->installPathValue();

      if ($installPath === null) {
        continue;
      }

      $langPath = $installPath.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'lang';

      if (is_dir($langPath)) {
        $this->loadTranslationsFrom($langPath, $plugin->handle());
      }
    }
  }

  protected function bootMigrations(): void
  {
    if (! $this->packageMigrationsShouldLoad()) {
      return;
    }

    if ($this->migrationFiles() === []) {
      return;
    }

    $this->loadMigrationsFrom($this->migrationsPath());
  }

  protected function packageMigrationsShouldLoad(): bool
  {
    return (bool) config(self::PACKAGE_MIGRATION_LOADING_CONFIG, false);
  }

  protected function runningInsideMaintenanceRepository(): bool
  {
    return $this->packagePath() === base_path('packages/webblocks-cms');
  }

  protected function bootMiddlewareAliases(): void
  {
    if (! (bool) config('webblocks-cms.middleware.register_aliases', true)) {
      return;
    }

    Route::aliasMiddleware('admin.access', RequireAdminAccess::class);
    Route::aliasMiddleware('internal-api.capability', RequireInternalApiCapability::class);
    Route::aliasMiddleware('internal-api.token', RequireInternalApiToken::class);
    Route::aliasMiddleware('install.complete', RedirectIfInstalled::class);
    Route::aliasMiddleware('install.required', RedirectIfNotInstalled::class);
    Route::aliasMiddleware('webblocks.auth.redirect', UseCmsAuthenticationRedirect::class);
    Route::aliasMiddleware('plugin.permission', AuthorizePluginPermission::class);
  }

  protected function bootAuthorization(): void
  {
    Gate::policy(SystemBackup::class, SystemBackupPolicy::class);
    Gate::policy(AutomaticPageRule::class, AutomaticPagePolicy::class);
    Gate::define('access-admin', fn ($user) => is_object($user) && method_exists($user, 'canAccessAdmin') && $user->canAccessAdmin());
    Gate::define('manage-public-themes', fn ($user) => app(PublicThemePolicy::class)->managePackages($user));
    Gate::define('manage-panel-languages', fn ($user) => app(PanelLanguagePolicy::class)->manage($user));
    Gate::define('manage-users', fn ($user) => app(PluginAccessResolver::class)->isSuperAdmin($user));
    Gate::define('access-system', fn ($user) => app(PluginAccessResolver::class)->canAccessSystem($user));
    Gate::define('manage-site-operations', fn ($user) => app(CmsAuthorization::class)->allows($user, 'cms.messages.read') || app(CmsAuthorization::class)->allows($user, 'cms.engagement.read'));
    Gate::define('view-visitor-reports', fn ($user) => app(CmsAuthorization::class)->allows($user, 'cms.reports.read'));

    foreach (PermissionCatalog::GROUPS as $group => $actions) {
      foreach ($actions as $action) {
        $permission = 'cms.'.$group.'.'.$action;
        Gate::define($permission, fn ($user, $site = null) => app(CmsAuthorization::class)->allows($user, $permission, $site instanceof Site ? $site->id : $site));
      }
    }
    app(PluginAuthorizationRegistrar::class)->register();
  }

  protected function registerClassAliases(): void
  {
    $aliases = [
      'App\\Models\\BlockAsset' => BlockMedia::class,
      'App\\Support\\WebBlocks' => WebBlocks::class,
    ];

    foreach ($aliases as $alias => $target) {
      if (! class_exists($alias) && class_exists($target)) {
        class_alias($target, $alias);
      }
    }
  }

  protected function bootPublishing(): void
  {
    if (! $this->app->runningInConsole()) {
      return;
    }

    $this->bootConfigPublishing();
    $this->bootAssetPublishing();
    $this->bootStubPublishing();
  }

  /**
   * Package updates execute follow-up Artisan commands in fresh PHP
   * processes. That is the earliest point at which newly swapped package code
   * can repair a missing host-public UI runtime, even when the web request
   * that started the update still has the previous post-apply class loaded.
   */
  protected function bootRuntimeAssetCompatibility(): void
  {
    if (! $this->app->runningInConsole() || $this->app->runningUnitTests()) {
      return;
    }

    $sourceManifest = $this->publicPath('cms/webblocks-ui/'.WebBlocks::UI_VERSION.'/manifest.json');
    $targetManifest = public_path('cms/webblocks-ui/'.WebBlocks::UI_VERSION.'/manifest.json');

    if (! File::isFile($sourceManifest) || File::isFile($targetManifest)) {
      return;
    }

    $output = [];
    app(CmsRuntimeAssetSynchronizer::class)->sync(dirname(__DIR__), base_path(), $output);
  }

  protected function bootConfigPublishing(): void
  {
    foreach ($this->configFiles() as $file) {
      $this->publishes([
        $file => config_path(basename($file)),
      ], self::CONFIG_PUBLISH_TAG);
    }
  }

  protected function bootAssetPublishing(): void
  {
    if (! $this->packageAssetsArePublishable()) {
      return;
    }

    $this->publishes([
      $this->publicPath('cms') => public_path(str_replace('public/', '', self::ASSETS_PUBLISH_TARGET)),
    ], self::ASSETS_PUBLISH_TAG);
  }

  protected function bootStubPublishing(): void
  {
    if (! $this->packageStubsArePublishable()) {
      return;
    }

    $this->publishes([
      $this->stubsPath() => base_path(self::STUBS_PUBLISH_TARGET),
    ], self::STUBS_PUBLISH_TAG);
  }

  protected function packageAssetsArePublishable(): bool
  {
    return $this->directoryHasRealFiles($this->publicPath());
  }

  protected function packageStubsArePublishable(): bool
  {
    return $this->directoryHasRealFiles($this->stubsPath());
  }

  protected function packagePath(string $path = ''): string
  {
    $packagePath = dirname(__DIR__);

    if ($path === '') {
      return $packagePath;
    }

    return $packagePath.DIRECTORY_SEPARATOR.ltrim($path, DIRECTORY_SEPARATOR);
  }

  protected function configPath(): string
  {
    return $this->packagePath('config');
  }

  protected function routesPath(): string
  {
    return $this->packagePath('routes');
  }

  protected function viewsPath(): string
  {
    return $this->packagePath('resources/views');
  }

  protected function langPath(): string
  {
    return $this->packagePath('resources/lang');
  }

  protected function migrationsPath(): string
  {
    return $this->packagePath((string) config('webblocks-cms.migrations.fresh_path', 'database/migrations/fresh'));
  }

  protected function publicPath(string $path = ''): string
  {
    return $this->packagePath('public'.($path !== '' ? DIRECTORY_SEPARATOR.ltrim($path, DIRECTORY_SEPARATOR) : ''));
  }

  protected function stubsPath(): string
  {
    return $this->packagePath('stubs');
  }

  /**
     * @return array<int, string>
     */
  protected function configFiles(): array
  {
    $files = [];

    foreach (self::PACKAGE_CONFIG_DEFAULTS as $file) {
      $path = $this->configPath().DIRECTORY_SEPARATOR.$file;

      if (is_file($path)) {
        $files[] = $path;
      }
    }

    return $files;
  }

  /**
     * @return array<int, string>
     */
  protected function routeFiles(): array
  {
    return $this->phpFiles($this->routesPath());
  }

  /**
     * @return array<int, string>
     */
  protected function migrationFiles(): array
  {
    return $this->phpFiles($this->migrationsPath());
  }

  /**
     * @return array<int, string>
     */
  protected function phpFiles(string $path): array
  {
    if (! is_dir($path)) {
      return [];
    }

    $files = [];

    foreach ($this->packageFiles($path) as $file) {
      if ($file->getExtension() !== 'php') {
        continue;
      }

      $files[] = $file->getPathname();
    }

    sort($files);

    return $files;
  }

  /**
     * @param  array<int, string>  $files
     */
  protected function loadGuardedRouteFiles(bool $shouldLoad, array $files): void
  {
    if (! $shouldLoad) {
      return;
    }

    foreach ($files as $file) {
      $this->loadRoutesFrom($file);
    }
  }

  /**
     * @return array<int, string>
     */
  protected function namedRouteFiles(string $fileName): array
  {
    return array_values(array_filter(
      $this->routeFiles(),
      static fn (string $file): bool => basename($file) === $fileName
    ));
  }

  protected function directoryHasRealFiles(string $path): bool
  {
    if (! is_dir($path)) {
      return false;
    }

    foreach ($this->packageFiles($path) as $file) {
      if ($file->isFile()) {
        return true;
      }
    }

    return false;
  }

  /**
     * @return \Generator<int, SplFileInfo>
     */
  protected function packageFiles(string $path): \Generator
  {
    $iterator = new RecursiveIteratorIterator(
      new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($iterator as $file) {
      if (! $file instanceof SplFileInfo || ! $file->isFile()) {
        continue;
      }

      if ($this->isPlaceholderFile($file)) {
        continue;
      }

      yield $file;
    }
  }

  protected function isPlaceholderFile(SplFileInfo $file): bool
  {
    return in_array($file->getFilename(), ['.gitkeep', '.DS_Store', 'README.md'], true)
      || str_starts_with($file->getFilename(), '.');
  }
}

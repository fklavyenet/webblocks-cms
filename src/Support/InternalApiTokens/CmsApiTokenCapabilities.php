<?php

namespace WebBlocks\Cms\Support\InternalApiTokens;

use WebBlocks\Cms\Models\CmsApiToken;
use WebBlocks\Cms\Policies\NativeManagementApiPolicy;
use WebBlocks\Cms\Policies\PanelLanguagePolicy;
use WebBlocks\Cms\Policies\PublicThemePolicy;
use WebBlocks\Cms\Policies\SystemHealthPolicy;
use WebBlocks\Cms\Policies\SystemUpdateApiPolicy;
use WebBlocks\Cms\Support\Plugins\PluginApiCapabilityRegistrar;
use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
use WebBlocks\Cms\Support\Translations\CmsTranslator;

class CmsApiTokenCapabilities
{
  public function __construct(
    private readonly PluginApiCapabilityRegistrar $pluginCapabilities,
  ) {}

  public const CONSENT_READ = 'consent.read';

  public const CONSENT_WRITE = 'consent.write';

  public const CONSENT_CODE_WRITE = 'consent.code.write';

  public const CONTENT_READ = 'content.read';

  public const CONTENT_VALIDATE = 'content.validate';

  public const CONTENT_APPLY = 'content.apply';

  public const CONTENT_PUBLISH = 'content.publish';

  public const ADMIN_RENDER = 'admin.render';

  public const PAGES_DELETE = 'pages.delete';

  public const CONTENT_BLOCKS_DELETE = 'content.blocks.delete';

  public const CONTENT_HISTORY_DELETE = 'content.history.delete';

  public const BACKUPS_CREATE = 'backups.create';

  public const BACKUPS_READ = 'backups.read';

  public const BACKUPS_SETTINGS_WRITE = 'backups.settings.write';

  public const BACKUPS_DELETE = 'backups.delete';

  public const SYSTEM_UPDATES_READ = 'system-updates.read';

  public const SYSTEM_UPDATES_RUN = 'system-updates.run';

  public const THEMES_MANAGE = 'themes.manage';

  public const PANEL_LANGUAGES_MANAGE = 'panel-languages.manage';

  public const INSTALLATION_READ = 'installation.read';

  public const INSTALLATION_MANAGE = 'installation.manage';

  public const SYSTEM_HEALTH_READ = 'system-health.read';

  public const MAINTENANCE_READ = 'maintenance.read';

  public const MAINTENANCE_SETTINGS_WRITE = 'maintenance.settings.write';

  public const MAINTENANCE_DELETE = 'maintenance.delete';

  public const PAGE_ASSETS_WRITE = 'page-assets.write';

  public const NAVIGATION_WRITE = 'navigation.write';

  public const NAVIGATION_DELETE = 'navigation.delete';

  public const SHARED_SLOTS_WRITE = 'shared-slots.write';

  public const SHARED_SLOTS_DELETE = 'shared-slots.delete';

  public const MEDIA_READ = 'media.read';

  public const MEDIA_WRITE = 'media.write';

  public const MEDIA_UPLOAD = 'media.upload';

  public const MEDIA_REPLACE = 'media.replace';

  public const MEDIA_MOVE = 'media.move';

  public const MEDIA_DELETE = 'media.delete';

  public const SITE_SETTINGS_WRITE = 'site-settings.write';

  public const DOMAINS_WRITE = 'domains.write';

  public const DOMAINS_DELETE = 'domains.delete';

  public const SITE_ASSETS_READ = 'site-assets.read';

  public const SITE_ASSETS_WRITE = 'site-assets.write';

  public const ENGAGEMENT_READ = 'engagement.read';

  public const ENGAGEMENT_MODERATE = 'engagement.moderate';

  public const PLUGINS_READ = 'plugins.read';

  public const PLUGINS_INSTALL = 'plugins.install';

  public const PLUGINS_MANAGE = 'plugins.manage';

  public const PLUGINS_SETUP = 'plugins.setup';

  public const PLUGINS_UNINSTALL = 'plugins.uninstall';

  public const APPLICATIONS_READ = 'applications.read';

  public const APPLICATIONS_WRITE = 'applications.write';

  public const APPLICATIONS_DELETE = 'applications.delete';

  public const NOTES_READ = 'notes.read';

  public const NOTES_WRITE = 'notes.write';

  public const NOTES_DELETE = 'notes.delete';

  public const SYSTEM_SETTINGS_READ = 'system-settings.read';

  public const SYSTEM_SETTINGS_WRITE = 'system-settings.write';

  public const MAIL_READ = 'mail.read';

  public const MAIL_WRITE = 'mail.write';

  public const MAIL_TEST = 'mail.test';

  public const MCP_SETTINGS_WRITE = 'mcp-settings.write';

  public const REQUEST_SECURITY_WRITE = 'request-security.write';

  public const DEFINITIONS_WRITE = 'definitions.write';

  public const DEFINITIONS_DELETE = 'definitions.delete';

  public const DYNAMIC_CONTENT_WRITE = 'dynamic-content.write';

  public const AUTOMATIC_PAGES_WRITE = 'automatic-pages.write';

  public const AUTOMATIC_PAGES_ACTIVATE = 'automatic-pages.activate';

  public const SITES_CLONE = 'sites.clone';

  public const SITES_MANAGE = 'sites.manage';

  public const SITES_DELETE = 'sites.delete';

  public const SITES_PROMOTE = 'sites.promote';

  public const SITE_TRANSFERS_READ = 'site-transfers.read';

  public const SITE_TRANSFERS_WRITE = 'site-transfers.write';

  public const SITE_TRANSFERS_DELETE = 'site-transfers.delete';

  public const JOBS_READ = 'jobs.read';

  public const JOBS_RUN = 'jobs.run';

  public const JOBS_AUTOMATION_WRITE = 'jobs.automation.write';

  public const SEARCH_REBUILD = 'search.rebuild';

  public const ICONS_WRITE = 'icons.write';

  public const BACKUPS_RESTORE = 'backups.restore';

  public const BACKUPS_UPLOAD = 'backups.upload';

  public const BACKUPS_DOWNLOAD = 'backups.download';

  public const EXTENSION_RESIDUALS_READ = 'extensions.residuals.read';

  public const MANAGEMENT = [
    self::EXTENSION_RESIDUALS_READ,
    'extensions.residuals.erase',
    self::INSTALLATION_READ,
    self::INSTALLATION_MANAGE,
    self::BACKUPS_RESTORE,
    self::SITES_CLONE,
    self::SYSTEM_SETTINGS_READ,
    self::SYSTEM_SETTINGS_WRITE,
    self::MAIL_READ,
    self::MAIL_WRITE,
    self::MAIL_TEST,
    self::MCP_SETTINGS_WRITE,
    self::REQUEST_SECURITY_WRITE,
    self::DEFINITIONS_WRITE,
    self::DEFINITIONS_DELETE,
    self::DYNAMIC_CONTENT_WRITE,
    self::AUTOMATIC_PAGES_WRITE,
    self::AUTOMATIC_PAGES_ACTIVATE,
    self::SITES_MANAGE,
    self::SITES_DELETE,
    self::SITES_PROMOTE,
    self::SITE_TRANSFERS_READ,
    self::SITE_TRANSFERS_WRITE,
    self::SITE_TRANSFERS_DELETE,
    self::JOBS_READ,
    self::JOBS_RUN,
    self::JOBS_AUTOMATION_WRITE,
    self::SEARCH_REBUILD,
    self::ICONS_WRITE,
    self::BACKUPS_UPLOAD,
    self::BACKUPS_DOWNLOAD,
  ];

  public const PERSONAL_ONLY = [self::NOTES_READ, self::NOTES_WRITE, self::NOTES_DELETE];

  public const DEFAULT = [
    self::CONTENT_READ,
    self::CONTENT_VALIDATE,
    self::CONTENT_APPLY,
    self::ADMIN_RENDER,
    self::NAVIGATION_WRITE,
    self::SHARED_SLOTS_WRITE,
    self::MEDIA_READ,
    self::SITE_SETTINGS_WRITE,
  ];

  private const LEGACY_DEFAULT_BEFORE_ADMIN_RENDER = [
    self::CONTENT_READ,
    self::CONTENT_VALIDATE,
    self::CONTENT_APPLY,
    self::NAVIGATION_WRITE,
    self::SHARED_SLOTS_WRITE,
    self::MEDIA_READ,
    self::SITE_SETTINGS_WRITE,
  ];

  public const ADVANCED = [
    ...self::MANAGEMENT,
    self::CONSENT_READ,
    self::CONSENT_WRITE,
    self::CONSENT_CODE_WRITE,
    self::THEMES_MANAGE,
    self::PANEL_LANGUAGES_MANAGE,
    self::SYSTEM_UPDATES_READ,
    self::SYSTEM_UPDATES_RUN,
    self::DOMAINS_WRITE,
    self::DOMAINS_DELETE,
    self::SITE_ASSETS_READ,
    self::SITE_ASSETS_WRITE,
    self::ENGAGEMENT_READ,
    self::ENGAGEMENT_MODERATE,
    self::PLUGINS_READ,
    self::PLUGINS_INSTALL,
    self::PLUGINS_MANAGE,
    self::PLUGINS_SETUP,
    self::PLUGINS_UNINSTALL,
    self::APPLICATIONS_READ,
    self::APPLICATIONS_WRITE,
    self::APPLICATIONS_DELETE,
    self::MEDIA_WRITE,
    self::MEDIA_UPLOAD,
    self::MEDIA_REPLACE,
    self::MEDIA_MOVE,
    self::MEDIA_DELETE,
    self::NAVIGATION_DELETE,
    self::SHARED_SLOTS_DELETE,
    self::CONTENT_PUBLISH,
    self::PAGES_DELETE,
    self::CONTENT_BLOCKS_DELETE,
    self::CONTENT_HISTORY_DELETE,
    self::BACKUPS_CREATE,
    self::BACKUPS_READ,
    self::BACKUPS_SETTINGS_WRITE,
    self::BACKUPS_DELETE,
    self::SYSTEM_HEALTH_READ,
    self::MAINTENANCE_READ,
    self::MAINTENANCE_SETTINGS_WRITE,
    self::MAINTENANCE_DELETE,
    self::PAGE_ASSETS_WRITE,
  ];

  public const DESTRUCTIVE = [
    'extensions.residuals.erase',
    self::INSTALLATION_MANAGE,
    self::BACKUPS_RESTORE,
    self::SITES_CLONE,
    self::DEFINITIONS_DELETE,
    self::AUTOMATIC_PAGES_ACTIVATE,
    self::SITES_DELETE,
    self::SITES_PROMOTE,
    self::SITE_TRANSFERS_DELETE,
    self::BACKUPS_DOWNLOAD,

    self::NOTES_DELETE,
    self::SYSTEM_UPDATES_RUN,
    self::MEDIA_REPLACE,
    self::MEDIA_DELETE,
    self::NAVIGATION_DELETE,
    self::SHARED_SLOTS_DELETE,
    self::DOMAINS_DELETE,
    self::CONTENT_PUBLISH,
    self::PAGES_DELETE,
    self::CONTENT_BLOCKS_DELETE,
    self::CONTENT_HISTORY_DELETE,
    self::APPLICATIONS_DELETE,
    self::BACKUPS_DELETE,
    self::MAINTENANCE_DELETE,
  ];

  public const ALL = [
    ...self::MANAGEMENT,
    ...self::PERSONAL_ONLY,
    self::CONSENT_READ,
    self::CONSENT_WRITE,
    self::CONSENT_CODE_WRITE,
    self::THEMES_MANAGE,
    self::PANEL_LANGUAGES_MANAGE,
    self::SYSTEM_UPDATES_READ,
    self::SYSTEM_UPDATES_RUN,
    self::CONTENT_READ,
    self::CONTENT_VALIDATE,
    self::CONTENT_APPLY,
    self::ADMIN_RENDER,
    self::NAVIGATION_WRITE,
    self::NAVIGATION_DELETE,
    self::SHARED_SLOTS_WRITE,
    self::SHARED_SLOTS_DELETE,
    self::MEDIA_READ,
    self::SITE_SETTINGS_WRITE,
    self::DOMAINS_WRITE,
    self::DOMAINS_DELETE,
    self::MEDIA_WRITE,
    self::MEDIA_UPLOAD,
    self::MEDIA_REPLACE,
    self::MEDIA_MOVE,
    self::MEDIA_DELETE,
    self::CONTENT_PUBLISH,
    self::PAGES_DELETE,
    self::CONTENT_BLOCKS_DELETE,
    self::CONTENT_HISTORY_DELETE,
    self::BACKUPS_CREATE,
    self::BACKUPS_READ,
    self::BACKUPS_SETTINGS_WRITE,
    self::BACKUPS_DELETE,
    self::SYSTEM_HEALTH_READ,
    self::MAINTENANCE_READ,
    self::MAINTENANCE_SETTINGS_WRITE,
    self::MAINTENANCE_DELETE,
    self::PAGE_ASSETS_WRITE,
    self::SITE_ASSETS_READ,
    self::SITE_ASSETS_WRITE,
    self::ENGAGEMENT_READ,
    self::ENGAGEMENT_MODERATE,
    self::PLUGINS_READ,
    self::PLUGINS_INSTALL,
    self::PLUGINS_MANAGE,
    self::PLUGINS_SETUP,
    self::PLUGINS_UNINSTALL,
    self::APPLICATIONS_READ,
    self::APPLICATIONS_WRITE,
    self::APPLICATIONS_DELETE,
  ];

  public const LABELS = [
    self::NOTES_READ => 'List and read notes and change your own read state',
    self::NOTES_WRITE => 'Create and edit notes and list eligible recipients',
    self::NOTES_DELETE => 'Delete notes you wrote',
    self::CONSENT_READ => 'Read site consent settings and services',
    self::CONSENT_WRITE => 'Manage site consent settings, services and translations',
    self::CONSENT_CODE_WRITE => 'Manage executable consent service sources',
    self::THEMES_MANAGE => 'Install and remove public theme packages',
    self::PANEL_LANGUAGES_MANAGE => 'Manage panel language catalogs and the default panel language',
    self::SYSTEM_UPDATES_READ => 'Read system update status and results',
    self::SYSTEM_UPDATES_RUN => 'Run an approved installation-wide system update',
    self::CONTENT_READ => 'Read content metadata and contracts',
    self::CONTENT_VALIDATE => 'Validate content plans',
    self::CONTENT_APPLY => 'Apply draft content plans',
    self::ADMIN_RENDER => 'Render allowlisted admin screen snapshots',
    self::NAVIGATION_WRITE => 'Write navigation menu items',
    self::NAVIGATION_DELETE => 'Delete navigation menu items',
    self::SHARED_SLOTS_WRITE => 'Write Shared Slots',
    self::SHARED_SLOTS_DELETE => 'Delete unreferenced Shared Slots',
    self::MEDIA_READ => 'Read Media Library records',
    self::SITE_SETTINGS_WRITE => 'Write safe site presentation settings',
    self::DOMAINS_WRITE => 'Add and change site domains',
    self::DOMAINS_DELETE => 'Remove site domains',
    self::SITE_ASSETS_READ => 'Read canonical site CSS and JS override files',
    self::SITE_ASSETS_WRITE => 'Write canonical site CSS and JS override files',
    self::ENGAGEMENT_READ => 'Read public comments and ratings',
    self::ENGAGEMENT_MODERATE => 'Moderate public comments',
    self::PLUGINS_READ => 'Read installed plugin status',
    self::PLUGINS_INSTALL => 'Install manually uploaded plugin ZIP artifacts',
    self::APPLICATIONS_READ => 'Read Embedded Application definitions',
    self::APPLICATIONS_WRITE => 'Create and update Embedded Application definitions',
    self::APPLICATIONS_DELETE => 'Delete unused Embedded Application definitions',
    self::PLUGINS_MANAGE => 'Enable or disable installed plugins and manage the private catalog connection',
    self::PLUGINS_SETUP => 'Run plugin setup migrations',
    self::PLUGINS_UNINSTALL => 'Uninstall disabled manually uploaded plugins',
    self::MEDIA_WRITE => 'Write safe Media Library metadata',
    self::MEDIA_UPLOAD => 'Upload Media Library files',
    self::MEDIA_REPLACE => 'Replace Media Library files',
    self::MEDIA_MOVE => 'Move Media Library files between folders',
    self::MEDIA_DELETE => 'Delete unused Media Library files',
    self::CONTENT_PUBLISH => 'Publish content',
    self::PAGES_DELETE => 'Delete pages',
    self::CONTENT_BLOCKS_DELETE => 'Delete page-owned blocks',
    self::CONTENT_HISTORY_DELETE => 'Delete revision history',
    self::BACKUPS_CREATE => 'Create system backup restore points',
    self::BACKUPS_READ => 'Read backup metadata, cleanup policy and previews',
    self::BACKUPS_SETTINGS_WRITE => 'Change the automatic backup cleanup policy',
    self::BACKUPS_DELETE => 'Delete unprotected system backups and run automatic cleanup',
    self::SYSTEM_HEALTH_READ => 'Read installation-wide system health',
    self::MAINTENANCE_READ => 'Read maintenance cleanup policy and previews',
    self::MAINTENANCE_SETTINGS_WRITE => 'Change maintenance cleanup retention policy',
    self::MAINTENANCE_DELETE => 'Run destructive maintenance cleanup categories',
    self::PAGE_ASSETS_WRITE => 'Attach page-specific /site CSS and JS assets to pages',
  ];

  /**
   * All grantable capabilities: CMS core plus capabilities contributed by
   * currently-enabled plugins. Used to validate token grants and drive the UI.
   *
   * @return list<string>
   */
  public function grantable(): array
  {
    return array_values(array_unique([...array_diff(self::ALL, self::PERSONAL_ONLY), ...$this->pluginCapabilities->names()]));
  }

  /**
   * Advanced (opt-in) grantable capabilities, core plus enabled-plugin ones.
   *
   * @return list<string>
   */
  public function advancedGrantable(): array
  {
    return array_values(array_unique([...self::ADVANCED, ...$this->pluginCapabilities->names()]));
  }

  /**
   * Capability => label for every grantable capability, core plus plugin.
   *
   * @return array<string, string>
   */
  public function labelsAll(): array
  {
    $management = [];
    $locale = app(AdminLocaleResolver::class)->locale();
    $translator = app(CmsTranslator::class);
    foreach (self::MANAGEMENT as $capability) {
      $management[$capability] = $translator->get('management-api.'.str_replace(['.', '-'], '_', $capability), $locale);
    }

    return [...self::LABELS, ...$management, self::CONTENT_HISTORY_DELETE => $translator->get('revision-storage.capability', $locale), ...$this->pluginCapabilities->labels()];
  }

  public function capabilitiesFor(?CmsApiToken $token): array
  {
    if (! $token) {
      return [];
    }

    $capabilities = $token->capabilities;

    if (! is_array($capabilities) || $capabilities === []) {
      return self::DEFAULT;
    }

    $normalized = collect($capabilities)
      ->filter(fn ($capability) => is_string($capability) && $capability !== '')
      ->unique()
      ->values()
      ->all();

    if ($this->usesLegacyDefaultWithoutAdminRender($normalized)) {
      array_splice($normalized, 3, 0, [self::ADMIN_RENDER]);
    }

    return $normalized;
  }

  public function has(?CmsApiToken $token, string $capability): bool
  {
    if (! in_array($capability, $this->capabilitiesFor($token), true)) {
      return false;
    }

    if (in_array($capability, self::MANAGEMENT, true)) {
      return app(NativeManagementApiPolicy::class)->allows($token);
    }

    if ($capability === self::THEMES_MANAGE) {
      return app(PublicThemePolicy::class)->managePackagesWithToken($token);
    }

    if ($capability === self::PANEL_LANGUAGES_MANAGE) {
      return app(PanelLanguagePolicy::class)->allowsToken($token);
    }

    if ($capability === self::SYSTEM_HEALTH_READ) {
      return app(SystemHealthPolicy::class)->readApi($token);
    }

    if (in_array($capability, [self::SYSTEM_UPDATES_READ, self::SYSTEM_UPDATES_RUN], true)) {
      return app(SystemUpdateApiPolicy::class)->allows($token);
    }

    if (! $token?->isPersonal()) {
      return ! in_array($capability, self::PERSONAL_ONLY, true);
    }

    $token->loadMissing('creator');

    return $token->creator !== null
      && app(PersonalApiTokenPolicy::class)->canUse($token->creator, $capability);
  }

  public function publicDescription(?CmsApiToken $token): array
  {
    $capabilities = $this->capabilitiesFor($token);

    return [
      'capabilities' => $capabilities,
      'token_type' => $token?->token_type ?: 'system',
      'network_policy' => $token?->isPersonal() ? [
        'allowed_ip_ranges' => $token->allowed_ip_ranges ?? [],
        'requests_per_minute' => (int) ($token->requests_per_minute ?: 60),
      ] : null,
      'destructive_capabilities' => array_values(array_intersect($capabilities, self::DESTRUCTIVE)),
      'destructive_requires_explicit_capability' => true,
      'native_management_authorized' => app(NativeManagementApiPolicy::class)->allows($token),
      'native_management' => array_combine(self::MANAGEMENT, array_map(fn ($capability) => $this->has($token, $capability), self::MANAGEMENT)),
      'can' => [
        'read_system_health' => $this->has($token, self::SYSTEM_HEALTH_READ),
        'read_system_updates' => $this->has($token, self::SYSTEM_UPDATES_READ),
        'run_system_updates' => $this->has($token, self::SYSTEM_UPDATES_RUN),
        'read_content' => $this->has($token, self::CONTENT_READ),
        'validate_content_plans' => $this->has($token, self::CONTENT_VALIDATE),
        'apply_draft_content_plans' => $this->has($token, self::CONTENT_APPLY),
        'create_staged_update' => $this->has($token, self::CONTENT_APPLY),
        'replace_staged_update' => $this->has($token, self::CONTENT_APPLY),
        'promote_staged_update' => $this->has($token, self::CONTENT_APPLY) && $this->has($token, self::CONTENT_PUBLISH),
        'publish_page' => $this->has($token, self::CONTENT_PUBLISH),
        'archive_page' => $this->has($token, self::CONTENT_PUBLISH),
        'restore_page_to_draft' => $this->has($token, self::CONTENT_PUBLISH),
        'render_admin_snapshots' => $this->has($token, self::ADMIN_RENDER),
        'delete_page' => $this->has($token, self::PAGES_DELETE),
        'delete_revision_history' => $this->has($token, self::CONTENT_HISTORY_DELETE),
        'write_navigation_items' => $this->has($token, self::NAVIGATION_WRITE),
        'delete_navigation_items' => $this->has($token, self::NAVIGATION_DELETE),
        'write_shared_slots' => $this->has($token, self::SHARED_SLOTS_WRITE),
        'delete_shared_slots' => $this->has($token, self::SHARED_SLOTS_DELETE),
        'read_media' => $this->has($token, self::MEDIA_READ) || $this->has($token, self::CONTENT_READ),
        'write_media_metadata' => $this->has($token, self::MEDIA_WRITE),
        'upload_media' => $this->has($token, self::MEDIA_UPLOAD),
        'replace_media_files' => $this->has($token, self::MEDIA_REPLACE),
        'move_media' => $this->has($token, self::MEDIA_MOVE),
        'delete_media' => $this->has($token, self::MEDIA_DELETE),
        'write_site_presentation_settings' => $this->has($token, self::SITE_SETTINGS_WRITE),
        'write_site_domains' => $this->has($token, self::DOMAINS_WRITE),
        'delete_site_domains' => $this->has($token, self::DOMAINS_DELETE),
        'read_site_assets' => $this->has($token, self::SITE_ASSETS_READ),
        'write_site_assets' => $this->has($token, self::SITE_ASSETS_WRITE),
        'read_notes' => $this->has($token, self::NOTES_READ),
        'write_notes' => $this->has($token, self::NOTES_WRITE),
        'delete_notes' => $this->has($token, self::NOTES_DELETE),
        'read_engagement' => $this->has($token, self::ENGAGEMENT_READ),
        'moderate_engagement_comments' => $this->has($token, self::ENGAGEMENT_MODERATE),
        'read_plugins' => $this->has($token, self::PLUGINS_READ),
        'install_plugins' => $this->has($token, self::PLUGINS_INSTALL),
        'manage_plugins' => $this->has($token, self::PLUGINS_MANAGE),
        'setup_plugins' => $this->has($token, self::PLUGINS_SETUP),
        'uninstall_plugins' => $this->has($token, self::PLUGINS_UNINSTALL),
      ],
    ];
  }

  public function summary(?CmsApiToken $token): string
  {
    $capabilities = $this->capabilitiesFor($token);
    $visible = array_slice($capabilities, 0, 3);
    $remaining = count($capabilities) - count($visible);

    return implode(', ', $visible).($remaining > 0 ? ' +'.$remaining : '');
  }

  private function usesLegacyDefaultWithoutAdminRender(array $capabilities): bool
  {
    if (in_array(self::ADMIN_RENDER, $capabilities, true)) {
      return false;
    }

    foreach (self::LEGACY_DEFAULT_BEFORE_ADMIN_RENDER as $capability) {
      if (! in_array($capability, $capabilities, true)) {
        return false;
      }
    }

    return true;
  }
}

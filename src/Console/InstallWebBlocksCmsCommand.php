<?php

namespace WebBlocks\Cms\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;
use WebBlocks\Cms\Actions\Installation\AdoptInstallationIdentity;
use WebBlocks\Cms\Database\Seeders\CoreCatalogSeeder;
use WebBlocks\Cms\Database\Seeders\FoundationSiteLocaleSeeder;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SiteDomain;
use WebBlocks\Cms\Support\Database\CmsTable;
use WebBlocks\Cms\Support\Install\DefaultHomepageProvisioner;
use WebBlocks\Cms\Support\Install\InitialSiteNameResolver;
use WebBlocks\Cms\Support\Install\InstallState;
use WebBlocks\Cms\Support\Install\LaravelSupportTableInstaller;
use WebBlocks\Cms\Support\Install\LaravelWelcomeRouteCleaner;
use WebBlocks\Cms\Support\Install\PartialInstallState;
use WebBlocks\Cms\Support\Install\StarterContentInstaller;
use WebBlocks\Cms\Support\Pages\PublicMount;
use WebBlocks\Cms\Support\Sites\ExportImport\SiteTransferDisk;
use WebBlocks\Cms\Support\System\InstalledVersionStore;
use WebBlocks\Cms\Support\System\SystemBackupArchiveResolver;
use WebBlocks\Cms\Support\System\Updates\InstallationTelemetry;
use WebBlocks\Cms\Support\System\Updates\UpdateServerClient;
use WebBlocks\Cms\Support\Users\EnsuresCmsUserAccess;
use WebBlocks\Cms\Support\WebBlocks;

class InstallWebBlocksCmsCommand extends Command
{
  private const DEFAULT_ADMIN_NAME = 'WebBlocks Admin';

  private const DEFAULT_ADMIN_EMAIL = 'admin@example.com';

  private const DEFAULT_ADMIN_PASSWORD = 'password';

  protected $signature = 'webblocks:install
    {--name= : First super admin name}
    {--email= : First super admin email}
    {--password= : First super admin password}
    {--site-name= : Default site name}
    {--site-handle= : Default site handle}
    {--repair-partial : Rename empty partial CMS tables before running fresh-install migrations}
    {--skip-starter-content : Leave the new home page empty instead of filling it with the shipped starter blocks}
    {--force : Overwrite package-owned assets}';

  protected $description = 'Install WebBlocks CMS into the current Laravel application';

  public function __construct(
    private readonly Filesystem $files,
    private readonly DefaultHomepageProvisioner $defaultHomepageProvisioner,
    private readonly EnsuresCmsUserAccess $ensuresCmsUserAccess,
    private readonly InstallState $installState,
    private readonly InitialSiteNameResolver $initialSiteNameResolver,
    private readonly InstalledVersionStore $installedVersionStore,
    private readonly LaravelSupportTableInstaller $laravelSupportTableInstaller,
    private readonly LaravelWelcomeRouteCleaner $laravelWelcomeRouteCleaner,
    private readonly PartialInstallState $partialInstallState,
    private readonly StarterContentInstaller $starterContentInstaller,
  ) {
    parent::__construct();
  }

  public function handle(): int
  {
    $this->components->info('Installing WebBlocks CMS');
    $this->components->warn(__('webblocks-cms::notifications.health_install_help'));
    $this->components->warn(__('webblocks-cms::notifications.health_setup'));

    $this->ensureCmsConfigIsResolvable();
    $this->publishPackageConfigIfMissing();
    $this->ensurePublicRoutesCanResolveToCms();
    $this->ensureUserModelIsCmsAware();
    $this->runPackageMigrations();
    $freshInstallation = ! $this->installState->installMarkerExists()
      && $this->installedVersionStore->storedVersion() === null;
    $this->ensureLaravelSupportTables();
    $this->ensureSiteTransferStorage();
    $this->ensureBackupStorage();
    $this->installAssets();
    $this->ensureStorageLink();
    $this->seedCoreData();
    $site = $this->ensureDefaultSite();
    $this->ensureDefaultSiteDomain($site);
    $this->ensureStarterContent($this->defaultHomepageProvisioner->provision($site));
    $this->ensureFirstSuperAdmin($site);
    DB::transaction(function () use ($freshInstallation): void {
      $this->installedVersionStore->persist(WebBlocks::version());
      $this->installState->markInstalled($freshInstallation);
    });

    app(AdoptInstallationIdentity::class)->execute($freshInstallation);

    if ($freshInstallation) {
      $this->reportInstallation();
    }

    $this->components->info('WebBlocks CMS is ready. Open /webadmin to sign in.');
    $this->line(__('webblocks-cms::scheduler.title').': php artisan webblocks:scheduler:setup');

    return self::SUCCESS;
  }

  private function reportInstallation(): void
  {
    try {
      if (config('webblocks-updates.enabled', true) && app(InstallationTelemetry::class)->enabled() && app(InstallationTelemetry::class)->installationId() !== null) {
        app(UpdateServerClient::class)->check();
      }
    } catch (Throwable) {
      // The installation is already complete. The usual update check can report it later.
    }
  }

  private function ensurePublicRoutesCanResolveToCms(): void
  {
    if (app(PublicMount::class)->prefix() !== '') {
      return;
    }

    $result = $this->laravelWelcomeRouteCleaner->clean(config('webblocks-cms.install.web_routes_path'));

    if ($result->removedWelcomeRoute()) {
      $message = 'Removed untouched Laravel welcome route so WebBlocks CMS can serve public routes.';

      if ($result->backupPath) {
        $message .= ' Backup created at '.$result->backupPath.'.';
      }

      $this->components->info($message);

      return;
    }

    if ($result->skippedCustomRouteFile()) {
      $this->components->warn('Skipped welcome route cleanup because routes/web.php is custom.');
    }
  }

  private function ensureUserModelIsCmsAware(): void
  {
    if (! $this->shouldPatchUserModel()) {
      return;
    }

    if ($this->ensuresCmsUserAccess->ensure()) {
      $message = 'Patched App\\Models\\User with the CMS access trait.';

      if ($backupPath = $this->ensuresCmsUserAccess->lastBackupPath()) {
        $message .= ' Backup created at '.$backupPath.'.';
      }

      $this->components->info($message);

      return;
    }

    $this->components->info('App\\Models\\User already contains the CMS access trait.');
  }

  private function runPackageMigrations(): void
  {
    $this->handlePartialInstallState();

    if ($this->cmsSchemaAlreadyExists()) {
      $this->components->info('CMS schema already exists. Skipping fresh-install migrations.');

      return;
    }

    $migrationPath = realpath(__DIR__.'/../../database/migrations/fresh');

    if (! $migrationPath) {
      throw new \RuntimeException('Package fresh-install migrations were not found.');
    }

    Artisan::call('migrate', [
      '--path' => $migrationPath,
      '--realpath' => true,
      '--force' => true,
    ]);

    $this->output->write(Artisan::output());
  }

  private function handlePartialInstallState(): void
  {
    if (! $this->partialInstallState->hasPartialSchema()) {
      return;
    }

    $this->writePartialInstallReport();

    if (! $this->option('repair-partial')) {
      throw new \RuntimeException('Partial WebBlocks CMS schema detected. Re-run with --repair-partial to rename empty CMS tables, or inspect the listed non-empty tables manually.');
    }

    $renamed = $this->partialInstallState->repairEmptyPartialSchema();

    foreach ($renamed as $from => $to) {
      $this->line('Renamed empty partial CMS table '.$from.' to '.$to.'.');
    }
  }

  private function writePartialInstallReport(): void
  {
    $report = $this->partialInstallState->report();

    $this->components->warn('Partial WebBlocks CMS schema detected before fresh-install migrations.');

    if ($report['tables'] !== []) {
      $this->table(['CMS table', 'Rows'], array_map(
        fn (array $table): array => [$table['table'], (string) $table['rows']],
        $report['tables'],
      ));
    }

    $this->line('CMS migration rows: '.count($report['migration_rows']));

    foreach ($report['migration_rows'] as $migration) {
      $this->line(' - '.$migration);
    }

    if ($report['foreign_keys'] === []) {
      $this->line('Known conflicting foreign keys: none detected.');

      return;
    }

    $this->line('Known conflicting foreign keys:');

    foreach ($report['foreign_keys'] as $foreignKey) {
      $this->line(' - '.$foreignKey['table'].'.'.$foreignKey['constraint']);
    }
  }

  private function ensureLaravelSupportTables(): void
  {
    $this->laravelSupportTableInstaller->ensureRequiredTables();
  }

  private function ensureSiteTransferStorage(): void
  {
    app(SiteTransferDisk::class)->ensureReady();

    $this->components->info('Site transfer storage is ready.');
  }

  private function ensureBackupStorage(): void
  {
    app(SystemBackupArchiveResolver::class)->archiveDisk();

    $this->components->info('Backup storage is ready.');
  }

  private function installAssets(): void
  {
    $source = realpath(__DIR__.'/../../public/cms');

    if (! $source) {
      return;
    }

    $target = public_path('cms');

    if (! is_dir($target)) {
      File::ensureDirectoryExists($target);
    }

    foreach ($this->files->allFiles($source) as $file) {
      $relative = ltrim(str_replace($source, '', $file->getPathname()), DIRECTORY_SEPARATOR);
      $destination = $target.DIRECTORY_SEPARATOR.$relative;
      $destinationDirectory = dirname($destination);

      if (! is_dir($destinationDirectory)) {
        File::ensureDirectoryExists($destinationDirectory);
      }

      if (is_file($destination) && ! $this->option('force')) {
        continue;
      }

      $this->files->copy($file->getPathname(), $destination);
    }

    $this->components->info('Installed CMS assets into public/cms.');
  }

  private function ensureStorageLink(): void
  {
    if (file_exists(public_path('storage'))) {
      return;
    }

    try {
      Artisan::call('storage:link');
    } catch (Throwable) {
      // Ignore local environments that cannot create symlinks.
    }
  }

  private function seedCoreData(): void
  {
    $this->components->info('Seeding CMS baseline data.');

    $this->callSilent('db:seed', ['--class' => FoundationSiteLocaleSeeder::class, '--force' => true]);
    $this->callSilent('db:seed', ['--class' => CoreCatalogSeeder::class, '--force' => true]);
    $this->callSilent('block-types:sync-core', ['--force' => true]);
  }

  private function ensureDefaultSite(): Site
  {
    $siteName = $this->initialSiteNameResolver->resolve($this->option('site-name'));
    $siteHandle = Str::slug((string) ($this->option('site-handle') ?: config('webblocks-cms.defaults.site_handle', 'default')));

    $site = Site::query()->updateOrCreate(
      ['handle' => $siteHandle],
      [
        'name' => $siteName,
        'display_name' => $siteName,
        'is_primary' => true,
      ],
    );

    Locale::query()->where('code', config('webblocks-cms.defaults.locale', 'en'))->update([
      'is_default' => true,
      'is_enabled' => true,
    ]);

    Locale::query()->firstOrCreate(
      ['code' => config('webblocks-cms.defaults.locale', 'en')],
      [
        'name' => strtoupper((string) config('webblocks-cms.defaults.locale', 'en')),
        'is_default' => true,
        'is_enabled' => true,
      ],
    );

    $defaultLocale = Locale::query()->where('is_default', true)->first();

    if ($defaultLocale) {
      $site->locales()->syncWithoutDetaching([$defaultLocale->id => ['is_enabled' => true]]);
    }

    Site::query()->whereKeyNot($site->id)->update(['is_primary' => false]);

    return $site->fresh();
  }

  private function ensureDefaultSiteDomain(Site $site): void
  {
    $host = parse_url((string) config('app.url'), PHP_URL_HOST);
    $host = is_string($host) && $host !== '' ? $host : 'localhost';

    SiteDomain::query()->updateOrCreate(
      ['site_id' => $site->id, 'domain' => $host],
      [
        'is_primary' => true,
        'redirect_to_primary' => false,
        'status' => SiteDomain::STATUS_ACTIVE,
      ],
    );

    $site->forceFill(['domain' => $host])->save();
  }

  private function ensureStarterContent(Page $homePage): void
  {
    if ($this->option('skip-starter-content')) {
      $this->components->info('Skipped starter content. The home page is published and empty.');

      return;
    }

    $result = $this->starterContentInstaller->install($homePage);

    if (! $result->installed) {
      $this->components->warn('Starter content was not installed: '.$result->reason);

      return;
    }

    $this->components->info('Installed '.$result->blocksCreated.' starter content blocks on the home page.');

    if ($result->skippedBlockTypes !== []) {
      $this->components->warn('Skipped starter blocks with unavailable block types: '.implode(', ', $result->skippedBlockTypes).'.');
    }
  }

  private function ensureFirstSuperAdmin(Site $site): void
  {
    $userModel = config('auth.providers.users.model', 'App\\Models\\User');

    if (! is_string($userModel) || ! class_exists($userModel)) {
      throw new \RuntimeException('Configured auth user model was not found.');
    }

    $existingAdmin = $userModel::query()
      ->where('role', 'super_admin')
      ->where('is_active', true)
      ->first();

    if ($existingAdmin) {
      $this->components->info('An active super admin already exists. Leaving existing admin users unchanged.');

      return;
    }

    $name = (string) ($this->option('name') ?: ($this->input->isInteractive() ? $this->ask('First super admin name', self::DEFAULT_ADMIN_NAME) : self::DEFAULT_ADMIN_NAME));
    $email = (string) ($this->option('email') ?: ($this->input->isInteractive() ? $this->ask('First super admin email', self::DEFAULT_ADMIN_EMAIL) : self::DEFAULT_ADMIN_EMAIL));
    $password = (string) ($this->option('password') ?: ($this->input->isInteractive() ? $this->secret('First super admin password') : self::DEFAULT_ADMIN_PASSWORD));

    if ($password === '') {
      throw new \RuntimeException('A non-empty admin password is required.');
    }

    if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
      throw new \RuntimeException('A valid admin email address is required.');
    }

    $user = $userModel::query()->firstOrNew(['email' => Str::lower($email)]);
    $user->forceFill([
      'name' => $name !== '' ? $name : self::DEFAULT_ADMIN_NAME,
      'email' => Str::lower($email),
      'password' => Hash::make($password),
      'role' => 'super_admin',
      'is_admin' => true,
      'is_active' => true,
    ])->save();

    if (method_exists($user, 'sites')) {
      $user->sites()->sync([]);
    }

    $this->components->info('Created the first super admin: '.$user->email);
  }

  private function ensureCmsConfigIsResolvable(): void
  {
    if (! is_array(config('webblocks-cms'))) {
      throw new \RuntimeException('The webblocks-cms config is not available. Make sure the package service provider is loaded.');
    }
  }

  private function shouldPatchUserModel(): bool
  {
    $userModel = config('auth.providers.users.model', 'App\\Models\\User');

    return $userModel === 'App\\Models\\User';
  }

  private function publishPackageConfigIfMissing(): void
  {
    $source = realpath(__DIR__.'/../../config/webblocks-cms.php');

    if (! $source) {
      return;
    }

    $target = config_path('webblocks-cms.php');

    if (is_file($target) && ! $this->option('force')) {
      return;
    }

    File::ensureDirectoryExists(dirname($target));
    $this->files->copy($source, $target);
  }

  private function cmsSchemaAlreadyExists(): bool
  {
    foreach (['page_types', 'layout_types', 'slot_types', 'block_types', 'sites', 'locales', 'system_settings'] as $table) {
      if (! Schema::hasTable(CmsTable::name($table))) {
        return false;
      }
    }

    return true;
  }
}

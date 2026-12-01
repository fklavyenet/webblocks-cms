<?php

namespace WebBlocks\Cms\Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use WebBlocks\Cms\Models\EmbeddedApplication;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Queries\EmbeddedApplicationPackageQuery;
use WebBlocks\Cms\Support\Applications\ApplicationPackageStore;
use WebBlocks\Cms\Support\Translations\CmsTranslator;
use WebBlocks\Cms\Tests\TestCase;
use ZipArchive;

class ApplicationPackageStoreTest extends TestCase
{
  private string $temporaryStoragePath;

  private string $temporaryPublicPath;

  protected function setUp(): void
  {
    parent::setUp();

    $this->temporaryStoragePath = sys_get_temp_dir().'/webblocks-application-packages-'.bin2hex(random_bytes(8));
    $this->temporaryPublicPath = sys_get_temp_dir().'/webblocks-application-packages-public-'.bin2hex(random_bytes(8));
    File::ensureDirectoryExists($this->temporaryStoragePath);
    File::ensureDirectoryExists($this->temporaryPublicPath);
    $this->app->useStoragePath($this->temporaryStoragePath);
    $this->app->usePublicPath($this->temporaryPublicPath);

    Schema::create('wbcms_embedded_applications', function (Blueprint $table): void {
      $table->id();
      $table->string('handle')->unique();
      $table->string('name');
      $table->string('version');
      $table->string('render_mode');
      $table->string('entry_url')->nullable();
      $table->boolean('is_enabled')->default(true);
      $table->timestamps();
    });
  }

  protected function tearDown(): void
  {
    File::deleteDirectory($this->temporaryStoragePath);
    File::deleteDirectory($this->temporaryPublicPath);
    parent::tearDown();
  }

  #[Test]
  public function it_installs_an_immutable_versioned_package_and_activates_its_entry(): void
  {
    $application = EmbeddedApplication::query()->create([
      'handle' => 'balloon-pop', 'name' => 'Balloon Pop', 'version' => '2.3.0', 'render_mode' => 'iframe', 'is_enabled' => true,
    ]);
    $store = $this->app->make(ApplicationPackageStore::class);
    $result = $store->install($this->site(), $application, $this->package([
      'index.html' => '<script src="./assets/game.js"></script>',
      'assets/game.js' => 'fetch("./metadata.json")',
      'assets/background.webp' => 'webp',
      'metadata.json' => '{"name":"Balloon Pop"}',
      'locales/tr/manifest.json' => '{"play":"Oyna"}',
    ]));

    $this->assertSame('/webblocks-applications/balloon-pop/2.3.0/index.html', $result['entry_url']);
    $this->assertSame(5, $result['files']);
    $this->assertSame($result['entry_url'], $application->fresh()->entry_url);
    $this->assertSame('webp', file_get_contents($store->read($this->site(), $application, '2.3.0', 'assets/background.webp')['absolute_path']));

    $this->expectException(RuntimeException::class);
    $store->install($this->site(), $application, $this->package(['index.html' => 'replacement']));
  }

  #[Test]
  public function it_rejects_packages_without_an_entry_or_with_unsafe_files(): void
  {
    $application = EmbeddedApplication::query()->create([
      'handle' => 'typing', 'name' => 'Typing', 'version' => '1.0.0', 'render_mode' => 'iframe', 'is_enabled' => true,
    ]);
    $store = $this->app->make(ApplicationPackageStore::class);

    foreach ([['assets/game.js' => 'x'], ['index.html' => 'x', '../escape.js' => 'x'], ['index.html' => 'x', 'server.php' => 'x']] as $files) {
      try {
        $store->install($this->site(), $application, $this->package($files));
        $this->fail('Unsafe application package was accepted.');
      } catch (RuntimeException) {
        $this->addToAssertionCount(1);
      }
    }
  }

  #[Test]
  public function it_lists_existing_packages_without_reinstalling_or_using_the_next_configured_version(): void
  {
    $application = EmbeddedApplication::query()->create([
      'handle' => 'sample-reader', 'name' => 'Sample reader', 'version' => '1.0.0', 'render_mode' => 'iframe',
    ]);
    $store = $this->app->make(ApplicationPackageStore::class);
    $store->install($this->site(), $application, $this->package(['index.html' => 'entry', 'data/nested.json' => '{}']));
    $application->forceFill(['version' => '2.0.0', 'entry_url' => $application->entry_url.'?lang=de'])->save();
    $before = $application->fresh()->getAttributes();
    $listing = $this->listing($application);

    $this->assertSame('1.0.0', $listing['package']['version']);
    $this->assertTrue($listing['package']['active']);
    $this->assertSame(['data/nested.json', 'index.html'], $listing['packageFiles']->pluck('path')->all());
    $this->assertSame(7, $listing['packageSize']);
    $this->assertSame($before, $application->fresh()->getAttributes());
    $this->assertFileDoesNotExist($this->temporaryPublicPath.'/site/webblocks-play/applications/sample-reader/releases/2.0.0');

    $otherSite = (new Site)->forceFill(['id' => 2, 'handle' => 'unrelated-site']);
    $this->assertSame([], $store->installed($otherSite, $application));
    $otherApplication = (new EmbeddedApplication)->forceFill(['handle' => 'unrelated-app', 'version' => '1.0.0']);
    $this->assertSame([], $store->installed($this->site(), $otherApplication));
    $this->assertNull($this->app->make(EmbeddedApplicationPackageQuery::class)->listing(null, $application, null)['package']);
  }

  #[Test]
  public function it_selects_retained_versions_and_paginates_nested_package_files_with_site_context(): void
  {
    $application = EmbeddedApplication::query()->create([
      'handle' => 'sample-reader', 'name' => 'Sample reader', 'version' => '1.9.0', 'render_mode' => 'iframe',
    ]);
    $store = $this->app->make(ApplicationPackageStore::class);
    $store->install($this->site(), $application, $this->package(['index.html' => 'retained']));
    $application->forceFill(['version' => '1.10.0'])->save();
    $files = ['index.html' => 'entry'];
    for ($index = 1; $index <= 150; $index++) {
      $files[sprintf('data/%03d.json', $index)] = '{}';
    }
    $store->install($this->site(), $application, $this->package($files));

    $first = $this->listing($application, ['site' => 1, 'package_version' => '1.10.0']);
    $this->assertSame(['1.10.0', '1.9.0'], $first['packages']->pluck('version')->all());
    $this->assertSame(151, $first['packageFiles']->total());
    $this->assertCount(50, $first['packageFiles']);
    $this->assertNull($first['packageFiles']->previousPageUrl());
    $this->assertStringContainsString('site=1', $first['packageFiles']->nextPageUrl());
    $this->assertStringContainsString('package_version=1.10.0', $first['packageFiles']->nextPageUrl());
    $this->assertStringContainsString('package_page=2', $first['packageFiles']->nextPageUrl());
    $firstHtml = $this->renderPackage($application, $first);
    $this->assertStringContainsString('Showing 1-50 of 151', $firstHtml);
    $this->assertStringContainsString('data/001.json', $firstHtml);
    $this->assertStringNotContainsString('data/051.json', $firstHtml);

    $middle = $this->listing($application, ['site' => 1, 'package_version' => '1.10.0', 'package_page' => 2]);
    $this->assertCount(50, $middle['packageFiles']);
    $this->assertNotNull($middle['packageFiles']->previousPageUrl());
    $this->assertNotNull($middle['packageFiles']->nextPageUrl());
    $this->assertStringContainsString('Showing 51-100 of 151', $this->renderPackage($application, $middle));

    $last = $this->listing($application, ['site' => 1, 'package_version' => '1.10.0', 'package_page' => 4]);
    $this->assertCount(1, $last['packageFiles']);
    $this->assertNull($last['packageFiles']->nextPageUrl());
    $this->assertStringContainsString('Showing 151-151 of 151', $this->renderPackage($application, $last));

    $retained = $this->listing($application, ['site' => 1, 'package_version' => '1.9.0']);
    $this->assertFalse($retained['package']['active']);
    $html = $this->renderPackage($application, $retained);
    $this->assertStringContainsString('Retained version', $html);
    $this->assertStringNotContainsString('data-admin-pagination', $html);
    $this->assertStringNotContainsString('data-wb-target="#application-asset-edit', $html);
    $this->assertStringNotContainsString('expected_checksum', $html);

    $invalid = $this->listing($application, ['package_version' => '../../outside']);
    $this->assertSame('1.10.0', $invalid['package']['version']);
    $this->assertSame('1.10.0', $this->listing($application, ['package_version' => ['1.9.0']])['package']['version']);
  }

  #[Test]
  public function it_omits_staging_incomplete_and_symlinked_releases_and_members(): void
  {
    $application = EmbeddedApplication::query()->create([
      'handle' => 'sample-reader', 'name' => 'Sample reader', 'version' => '1.0.0', 'render_mode' => 'iframe',
    ]);
    $store = $this->app->make(ApplicationPackageStore::class);
    $store->install($this->site(), $application, $this->package(['index.html' => 'entry']));
    $root = $this->temporaryPublicPath.'/site/webblocks-play/applications/sample-reader/releases';
    File::ensureDirectoryExists($root.'/1.1.0.installing-0123456789ab');
    File::put($root.'/1.1.0.installing-0123456789ab/index.html', 'staging');
    File::ensureDirectoryExists($root.'/1.2.0');
    File::put($root.'/1.2.0/data.json', '{}');
    File::ensureDirectoryExists($this->temporaryStoragePath.'/outside');
    File::put($this->temporaryStoragePath.'/outside/index.html', 'outside');
    symlink($this->temporaryStoragePath.'/outside', $root.'/2.0.0');
    symlink($this->temporaryStoragePath.'/outside/index.html', $root.'/1.0.0/secret.html');
    symlink($this->temporaryStoragePath.'/outside', $root.'/1.0.0/nested');

    $listing = $this->listing($application);
    $this->assertSame(['1.0.0'], $listing['packages']->pluck('version')->all());
    $this->assertSame(['index.html'], $listing['packageFiles']->pluck('path')->all());
    $this->assertSame([], $store->files($this->site(), $application, '2.0.0'));
  }

  #[Test]
  public function it_renders_truthful_empty_states_and_localized_package_labels(): void
  {
    $application = (new EmbeddedApplication)->forceFill(['id' => 1, 'handle' => 'sample-reader', 'version' => '1.0.0']);
    $listing = $this->listing($application);
    $this->assertNull($listing['package']);
    $html = $this->renderPackage($application, $listing);
    $this->assertStringContainsString('No ZIP package is installed', $html);
    $this->assertStringNotContainsString('data-admin-pagination', $html);
    $translator = app(CmsTranslator::class);
    foreach (['en', 'de', 'tr', 'es', 'it', 'fr'] as $locale) {
      foreach (['installed_package', 'installed_version', 'package_active', 'package_retained', 'select_version',
        'file_count', 'package_files', 'package_files_description', 'packages_empty', 'individual_files', 'individual_files_description'] as $key) {
        $text = $translator->admin('embedded_applications.'.$key, $locale);
        $this->assertNotSame('embedded_applications.'.$key, $text);
        $this->assertNotSame('', $text);
      }
    }
    $this->assertSame('No files have been uploaded individually for this site.', $translator->admin('embedded_applications.assets_empty', 'en'));
    $this->assertSame('Bu siteye tek tek yüklenmiş dosya yok.', $translator->admin('embedded_applications.assets_empty', 'tr'));
  }

  private function listing(EmbeddedApplication $application, array $query = []): array
  {
    $this->app->instance('request', Request::create('/webadmin/embedded-applications/1/assets', 'GET', $query));

    return $this->app->make(EmbeddedApplicationPackageQuery::class)->listing($this->site(), $application, $query['package_version'] ?? null);
  }

  private function renderPackage(EmbeddedApplication $application, array $listing): string
  {
    Route::get('/webadmin/embedded-applications/{embedded_application}/assets', fn () => null)->name('admin.embedded-applications.assets.index');
    $text = fn (string $key): string => app(CmsTranslator::class)->admin('embedded_applications.'.$key, 'en');

    return view('webblocks-cms::admin.embedded-applications.partials.installed-package', [
      'application' => $application, 'site' => $this->site(), 'text' => $text,
    ] + $listing)->render();
  }

  private function package(array $files): UploadedFile
  {
    $path = tempnam(sys_get_temp_dir(), 'wbcms-app-package-');
    $archive = new ZipArchive;
    $archive->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($files as $name => $contents) {
      $archive->addFromString($name, $contents);
    }
    $archive->close();

    return new UploadedFile($path, 'application.zip', 'application/zip', null, true);
  }

  private function site(): Site
  {
    return (new Site)->forceFill(['id' => 1, 'handle' => 'webblocks-play']);
  }
}

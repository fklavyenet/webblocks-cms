<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use WebBlocks\Cms\Models\EmbeddedApplication;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Applications\ApplicationAssetStore;
use WebBlocks\Cms\Support\System\CountRetentionSettings;
use WebBlocks\Cms\Support\System\SystemSettings;
use WebBlocks\Cms\Tests\Support\RefreshDatabaseFromSnapshot;
use WebBlocks\Cms\Tests\TestCase;

class ApplicationAssetRetentionTest extends TestCase
{
  use RefreshDatabaseFromSnapshot;

  private string $root;

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function setUp(): void
  {
    parent::setUp();
    $this->root = sys_get_temp_dir().'/application-history-'.bin2hex(random_bytes(6));
    $this->app->useStoragePath($this->root.'/storage');
    $this->app->usePublicPath($this->root.'/public');
  }

  protected function tearDown(): void
  {
    $this->travelBack();
    File::deleteDirectory($this->root);
    parent::tearDown();
  }

  #[Test]
  public function each_file_prunes_on_successful_write_without_touching_other_histories(): void
  {
    $site = Site::create(['name' => 'Synthetic', 'handle' => 'synthetic']);
    $application = EmbeddedApplication::create(['handle' => 'synthetic', 'name' => 'Synthetic', 'version' => '1.0.0', 'render_mode' => 'inline', 'is_enabled' => true]);
    $store = app(ApplicationAssetStore::class);
    $checksums = ['first.css' => null, 'other.css' => null];
    foreach (array_keys($checksums) as $filename) {
      for ($i = 0; $i < 4; $i++) {
        $this->travelTo(now()->addMicrosecond());
        $checksums[$filename] = $store->write($site, $application, 'css', $filename, 'state '.$i, $checksums[$filename])['checksum'];
      }
    }
    $directory = storage_path('app/cms/application-assets/'.$site->id.'/'.$application->handle.'/css');
    $this->assertCount(6, File::files($directory));
    app(SystemSettings::class)->save([CountRetentionSettings::REVISIONS => 1]);
    $this->assertCount(6, File::files($directory));
    $this->travelTo(now()->addMicrosecond());
    $store->write($site, $application, 'css', 'first.css', 'state 4', $checksums['first.css']);
    $files = File::files($directory);
    $first = array_filter($files, fn ($file) => str_ends_with($file->getFilename(), '-first.css'));
    $other = array_filter($files, fn ($file) => str_ends_with($file->getFilename(), '-other.css'));
    $this->assertCount(1, $first);
    $this->assertSame('state 3', File::get(array_values($first)[0]->getPathname()));
    $this->assertCount(3, $other);
    $this->assertSame('state 4', $store->read($site, $application, 'css', 'first.css')['contents']);
    $this->assertSame('state 3', $store->read($site, $application, 'css', 'other.css')['contents']);
  }
}

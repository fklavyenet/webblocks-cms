<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use WebBlocks\Cms\Models\CmsApiToken;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenAuthenticator;
use WebBlocks\Cms\Support\Sites\SiteAssetStore;
use WebBlocks\Cms\Support\Sites\SiteFontStore;
use WebBlocks\Cms\Support\Sites\SitePublicDirectoryManager;
use WebBlocks\Cms\Support\System\CountRetentionSettings;
use WebBlocks\Cms\Support\System\SystemSettings;
use WebBlocks\Cms\Tests\Support\MaintenanceTestUser;
use WebBlocks\Cms\Tests\TestCase;

class SiteAssetManagementTest extends TestCase
{
  private string $publicRoot;

  private string $revisionRoot;

  private Site $site;

  private Site $other;

  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set('webblocks-cms.routes.admin', true);
  }

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function setUp(): void
  {
    if (! class_exists('App\\Models\\User')) {
      class_alias(MaintenanceTestUser::class, 'App\\Models\\User');
    }
    parent::setUp();
    $this->publicRoot = sys_get_temp_dir().'/cms-font-test-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($this->publicRoot);
    $this->app->usePublicPath($this->publicRoot);
    $this->revisionRoot = storage_path('app/cms/site-assets');
    File::deleteDirectory($this->revisionRoot);
    $this->site = Site::create(['name' => 'Alpha', 'handle' => 'alpha', 'is_primary' => true]);
    $this->other = Site::create(['name' => 'Beta', 'handle' => 'beta', 'is_primary' => false]);
    $this->withoutMiddleware('install.required');
  }

  protected function tearDown(): void
  {
    File::deleteDirectory($this->publicRoot);
    File::deleteDirectory($this->revisionRoot);
    parent::tearDown();
  }

  private function actor(string $role = 'site_admin'): User
  {
    return $this->cmsActor((new User)->forceFill(['role' => $role, 'is_active' => true]), [$this->site->id]);
  }

  private function token(array $caps, ?array $sites = null): void
  {
    $actor = $this->actor('super_admin');
    $token = CmsApiToken::create([
      'name' => 'Synthetic assets token', 'token_hash' => hash('sha256', random_bytes(20)), 'token_preview' => 'synthetic',
      'token_type' => 'system', 'created_by_user_id' => $actor->id, 'capabilities' => $caps, 'allowed_site_ids' => $sites,
    ]);
    $token->setRelation('creator', $actor);
    $this->mock(CmsApiTokenAuthenticator::class)->shouldReceive('authenticate')->andReturn($token);
  }

  /** A bounded WOFF2 envelope, for storage validation rather than glyph rendering. */
  private function fontBytes(): string
  {
    return pack('a4NNnnNNnnNNNNN', 'wOF2', 0x00010000, 64, 1, 0, 28, 8, 1, 0, 0, 0, 0, 0, 0).str_repeat("\x01", 16);
  }

  private function font(string $name = 'Example Sans.woff2', ?string $contents = null): UploadedFile
  {
    return UploadedFile::fake()->createWithContent($name, $contents ?? $this->fontBytes());
  }

  private function store(): SiteAssetStore
  {
    return app(SiteAssetStore::class);
  }

  private function savedRevision(): string
  {
    $old = $this->store()->write($this->site, 'css', 'a { color: red; }', null);
    $this->store()->write($this->site, 'css', '', $old['checksum']);

    return $this->store()->revisions($this->site, 'css')[0]['id'];
  }

  #[Test]
  public function newest_five_versions_are_retained_per_file_including_rapid_saves_and_restore(): void
  {
    app(SystemSettings::class)->save([CountRetentionSettings::REVISIONS => 5]);
    $font = app(SiteFontStore::class)->upload($this->site, $this->font());
    $js = $this->store()->write($this->site, 'js', 'original js', null);
    $this->store()->write($this->site, 'js', 'current js', $js['checksum']);
    $checksum = null;
    for ($i = 0; $i < 9; $i++) {
      $this->travelTo(Carbon::parse('2026-12-12 10:00:00')->addMicroseconds($i));
      $checksum = $this->store()->write($this->site, 'css', 'version '.$i, $checksum)['checksum'];
    }
    $revisions = $this->store()->revisions($this->site, 'css');
    $this->assertCount(5, $revisions);
    $this->assertSame(['version 7', 'version 6', 'version 5', 'version 4', 'version 3'], array_map(fn ($r) => $this->store()->revision($this->site, 'css', $r['id'])['contents'], $revisions));
    $this->travelTo(now()->addMicrosecond());
    $this->store()->restore($this->site, 'css', $revisions[4]['id'], $checksum);
    $this->assertSame('version 3', $this->store()->read($this->site, 'css')['contents']);
    $this->assertCount(5, $this->store()->revisions($this->site, 'css'));
    $latest = $this->store()->revisions($this->site, 'css')[0];
    $this->assertSame('version 8', $this->store()->revision($this->site, 'css', $latest['id'])['contents']);
    $this->assertCount(1, $this->store()->revisions($this->site, 'js'));
    $this->assertSame('current js', $this->store()->read($this->site, 'js')['contents']);
    $this->assertFileExists($this->publicRoot.$font['public_path']);
    $this->travelBack();
  }

  #[Test]
  public function site_writers_can_confirm_bulk_history_deletion_without_changing_current_files(): void
  {
    $revision = $this->savedRevision();
    $checksum = $this->store()->read($this->site, 'css')['checksum'];
    $this->actingAs($this->actor());
    $url = '/webadmin/sites/'.$this->site->id.'/assets/css/history';
    $html = $this->get($url)->assertOk()->assertSee('wb-icon-eye', false)->assertSee('data-wb-admin-row-select', false)->getContent();
    $dom = new \DOMDocument;
    @$dom->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $this->assertSame(1, (new \DOMXPath($dom))->query('//dialog[@id="delete-asset-history"]')->length);
    $this->delete($url, ['revision_ids' => [$revision]])->assertSessionHasErrors('confirmed');
    $this->delete($url, ['revision_ids' => [], 'confirmed' => 1])->assertSessionHasErrors('revision_ids');
    $this->delete($url, ['revision_ids' => [$revision, '../site.css'], 'confirmed' => 1])->assertSessionHasErrors('revision_ids.1');
    $this->assertCount(1, $this->store()->revisions($this->site, 'css'));
    $this->delete($url, ['revision_ids' => [$revision], 'confirmed' => 1])->assertRedirect($url)->assertSessionHas('status');
    $this->assertSame([], $this->store()->revisions($this->site, 'css'));
    $this->assertSame($checksum, $this->store()->read($this->site, 'css')['checksum']);
    $this->get($url.'/'.$revision)->assertNotFound();
  }

  #[Test]
  public function history_deletion_rejects_readers_foreign_sites_and_wrong_types_before_deleting_anything(): void
  {
    $revision = $this->savedRevision();
    $body = ['revision_ids' => [$revision], 'confirmed' => 1];
    $base = '/webadmin/sites/'.$this->site->id.'/assets/';
    $this->actingAs($this->actor('editor'));
    $this->get($base.'css/history')->assertOk()->assertDontSee('data-wb-admin-row-select', false);
    $this->delete($base.'css/history', $body)->assertForbidden();
    $this->actingAs($this->actor());
    $this->delete('/webadmin/sites/'.$this->other->id.'/assets/css/history', $body)->assertForbidden();
    $this->delete($base.'js/history', $body)->assertNotFound();
    $this->delete($base.'css/history', ['confirmed' => 1, 'revision_ids' => [$revision, '20200101000000-'.str_repeat('a', 64).'.css']])->assertNotFound();
    $this->assertCount(1, $this->store()->revisions($this->site, 'css'));
  }

  #[Test]
  public function history_api_bulk_deletion_keeps_the_existing_system_token_and_site_scope_rules(): void
  {
    $revision = $this->savedRevision();
    $body = ['confirmed' => true, 'revision_ids' => [$revision]];
    $url = '/webadmin/api/sites/'.$this->site->id.'/assets/css/history';
    $this->token(['site-assets.read']);
    $this->deleteJson($url, $body)->assertForbidden();
    $this->token(['site-assets.write'], [$this->other->id]);
    $this->deleteJson($url, $body)->assertForbidden();
    $this->token(['site-assets.write'], [$this->site->id]);
    $this->deleteJson($url, $body)->assertOk()->assertJsonPath('deleted', 1);
    $this->assertSame([], $this->store()->revisions($this->site, 'css'));
  }

  #[Test]
  public function history_limit_settings_are_bounded_system_only_and_apply_on_the_next_save(): void
  {
    $this->savedRevision();
    $this->actingAs($this->actor());
    $url = '/webadmin/system/settings';
    $this->put($url, ['section' => 'assets', 'site_asset_history_limit' => 2])->assertForbidden();
    $this->actingAs($this->actor('super_admin'));
    $this->get($url.'?tab=assets')->assertOk()->assertDontSee('settings-history-limit', false)->assertDontSee('admin.common.save_changes');
    foreach ([0, 1001, 'invalid'] as $limit) {
      $this->put($url, ['section' => 'assets', 'site_asset_history_limit' => $limit])->assertSessionHasErrors('site_asset_history_limit');
    }
    $this->put($url, ['section' => 'assets', 'site_asset_history_limit' => 2])->assertRedirect($url.'?tab=assets')
      ->assertSessionHas('status', __('webblocks-cms::site-assets.history_settings_saved'));
    $this->assertSame(2, app(SystemSettings::class)->siteAssetHistoryLimit());
    $checksum = hash('sha256', '');
    for ($i = 0; $i < 4; $i++) {
      $this->travelTo(now()->addSecond());
      $checksum = $this->store()->write($this->site, 'css', 'setting '.$i, $checksum)['checksum'];
    }
    $this->assertCount(2, $this->store()->revisions($this->site, 'css'));
    $this->travelBack();
  }

  #[Test]
  public function history_heading_breadcrumb_and_browser_title_share_one_record_title(): void
  {
    $revision = $this->savedRevision();
    $this->actingAs($this->actor());
    $url = '/webadmin/sites/'.$this->site->id.'/assets/css/history';
    $this->get($url)->assertOk()->assertSee('Assets: Alpha — CSS history');
    $this->other->delete();
    $html = $this->get($url)->assertOk()->assertSee('<title>Assets: CSS history - WebBlocks CMS</title>', false)->getContent();
    $this->assertStringContainsString('aria-current="page">Assets: CSS history</span>', $html);
    $this->assertStringContainsString('<h1 class="wb-page-header-title">Assets: CSS history</h1>', $html);
    $this->assertStringNotContainsString('class="wb-page-subtitle">Alpha', $html);
    $this->get($url.'/'.$revision)->assertOk()->assertSee('Assets: CSS version:');
  }

  #[Test]
  public function bulk_delete_keeps_legacy_revision_support_and_refuses_symlinked_history(): void
  {
    $directory = $this->revisionRoot.'/'.$this->site->id.'/revisions/css';
    File::ensureDirectoryExists($directory);
    $ids = [];
    foreach (['old a', 'old b'] as $contents) {
      $id = '20200101000000-'.hash('sha256', $contents).'.css';
      File::put($directory.'/'.$id, $contents);
      $ids[] = $id;
    }
    $this->actingAs($this->actor());
    $url = '/webadmin/sites/'.$this->site->id.'/assets/css/history';
    $this->delete($url, ['confirmed' => 1, 'revision_ids' => $ids])->assertRedirect($url);
    $this->assertSame([], $this->store()->revisions($this->site, 'css'));
    $outside = $this->publicRoot.'/protected-history';
    File::ensureDirectoryExists($outside);
    File::put($outside.'/'.$ids[0], 'old a');
    File::deleteDirectory($directory);
    symlink($outside, $directory);
    try {
      $this->delete($url, ['confirmed' => 1, 'revision_ids' => [$ids[0]]])->assertRedirect($url)->assertSessionHasErrors('history');
      $this->assertFileExists($outside.'/'.$ids[0]);
    } finally {
      unlink($directory);
    }
  }

  #[Test]
  public function a_history_cleanup_failure_reports_the_saved_file_truthfully(): void
  {
    $current = $this->store()->write($this->site, 'css', 'first', null);
    $current = $this->store()->write($this->site, 'css', 'second', $current['checksum']);
    app(SystemSettings::class)->save([SystemSettings::SITE_ASSET_HISTORY_LIMIT => 1]);
    File::partialMock()->shouldReceive('delete')->andReturn(false);
    $this->actingAs($this->actor());
    $this->put('/webadmin/sites/'.$this->site->id.'/assets/css', ['contents' => 'saved despite cleanup failure', 'expected_checksum' => $current['checksum']])
      ->assertRedirect()->assertSessionHas('status')->assertSessionHasErrors('history');
    $this->assertSame('saved despite cleanup failure', $this->store()->read($this->site, 'css')['contents']);
    $this->assertCount(2, $this->store()->revisions($this->site, 'css'));
  }

  #[Test]
  public function history_writer_selection_and_pagination_are_scoped_to_each_visible_page(): void
  {
    $directory = getenv('WEBBLOCKS_HISTORY_FIXTURE');
    if ($directory) {
      File::copyDirectory(dirname(__DIR__, 2).'/public/cms', $this->publicRoot.'/cms');
    }
    $this->site->update(['name' => 'Northstar Studio']);
    $this->actingAs($this->actor('super_admin'));
    $root = $this->revisionRoot.'/'.$this->site->id.'/revisions/css';
    File::ensureDirectoryExists($root);
    for ($i = 0; $i < 45; $i++) {
      $contents = '/* Synthetic saved CSS '.$i.' */';
      File::put($root.'/'.now()->subSeconds($i)->format('YmdHis').'-'.hash('sha256', $contents).'.css', $contents);
    }
    $base = '/webadmin/sites/'.$this->site->id.'/assets/css/history';
    foreach ([1, 2, 3] as $page) {
      $html = $this->get($base.'?page='.$page)->assertOk()->getContent();
      $this->assertSame($page === 3 ? 5 : 20, substr_count($html, 'data-wb-admin-row-select'));
      $this->assertStringContainsString('Showing '.($page === 1 ? '1-20' : ($page === 2 ? '21-40' : '41-45')).' of 45', $html);
      if ($directory) {
        File::put($directory.'/history-'.$page.'.html', $html);
      }
    }
    if ($directory) {
      File::put($directory.'/settings.html', $this->get('/webadmin/system/settings?tab=assets')->assertOk()->getContent());
      File::put($directory.'/jobs.html', $this->get('/webadmin/jobs')->assertOk()->getContent());
    }
  }

  #[Test]
  public function panel_font_actions_use_native_modals_and_confirm_unused_deletion(): void
  {
    $font = app(SiteFontStore::class)->upload($this->site, $this->font());
    $this->actingAs($this->actor());
    $this->get('/webadmin/assets?site='.$this->site->id.'&tab=fonts')->assertOk()
      ->assertSee('wb-table-actions', false)->assertSee('wb-icon-trash', false)
      ->assertSee('<dialog class="wb-modal" id="site-font-upload"', false)
      ->assertSee('data-wb-target="#site-font-upload"', false)
      ->assertSee('aria-label="Delete font '.$font['filename'].'"', false);
    $url = '/webadmin/sites/'.$this->site->id.'/fonts/'.$font['filename'];
    $this->delete($url, ['expected_checksum' => $font['checksum']])->assertSessionHasErrors('confirmed');
    $this->assertFileExists($this->publicRoot.$font['public_path']);
    $this->delete($url, ['expected_checksum' => $font['checksum'], 'confirmed' => 1])
      ->assertRedirect(route('admin.site-assets.index', ['site' => $this->site, 'tab' => 'fonts']))
      ->assertSessionHas('status', __('webblocks-cms::site-assets.font_deleted'));
    $this->assertFileDoesNotExist($this->publicRoot.$font['public_path']);
  }

  public static function fontReferenceCases(): array
  {
    return [['css', false], ['js', false], ['css', true]];
  }

  #[Test]
  #[DataProvider('fontReferenceCases')]
  public function current_files_and_retained_history_protect_referenced_fonts(string $type, bool $escaped): void
  {
    $font = app(SiteFontStore::class)->upload($this->site, $this->font());
    $name = $escaped ? implode('', array_map(fn ($c) => '\\'.dechex(ord($c)).' ', str_split($font['filename']))) : $font['filename'];
    $asset = $this->store()->write($this->site, $type, '@font-face{src:url("../fonts/'.$name.'")}', null);
    $this->actingAs($this->actor());
    $url = '/webadmin/sites/'.$this->site->id.'/fonts/'.$font['filename'];
    $payload = ['confirmed' => 1, 'expected_checksum' => $font['checksum']];
    $this->delete($url, $payload)->assertSessionHasErrors(['font_delete' => __('webblocks-cms::site-assets.font_in_use')]);
    $this->store()->write($this->site, $type, '', $asset['checksum']);
    $this->delete($url, $payload)->assertSessionHasErrors(['font_delete' => __('webblocks-cms::site-assets.font_in_use')]);
    $this->assertFileExists($this->publicRoot.$font['public_path']);
  }

  #[Test]
  public function damaged_history_or_changed_font_bytes_prevent_deletion(): void
  {
    $font = app(SiteFontStore::class)->upload($this->site, $this->font());
    $this->actingAs($this->actor());
    $url = '/webadmin/sites/'.$this->site->id.'/fonts/'.$font['filename'];
    $payload = ['confirmed' => 1, 'expected_checksum' => $font['checksum']];
    $this->delete($url, ['confirmed' => 1, 'expected_checksum' => str_repeat('0', 64)])->assertSessionHasErrors('font_delete');
    File::put($this->publicRoot.$font['public_path'], 'changed bytes');
    $this->delete($url, $payload)->assertSessionHasErrors('font_delete');
    File::put($this->publicRoot.$font['public_path'], $this->fontBytes());
    $revision = $this->savedRevision();
    File::put($this->revisionRoot.'/'.$this->site->id.'/revisions/css/'.$revision, 'damaged');
    $this->delete($url, $payload)->assertSessionHasErrors(['font_delete' => __('webblocks-cms::site-assets.corrupt_revision')]);
    $this->assertFileExists($this->publicRoot.$font['public_path']);
  }

  #[Test]
  public function font_deletion_preserves_read_only_and_site_scope_boundaries(): void
  {
    $font = app(SiteFontStore::class)->upload($this->site, $this->font());
    $payload = ['confirmed' => 1, 'expected_checksum' => $font['checksum']];
    $this->actingAs($this->actor('editor'));
    $this->get('/webadmin/assets?site='.$this->site->id.'&tab=fonts')->assertOk()
      ->assertDontSee('data-wb-target="#site-font-upload"', false)->assertDontSee('wb-icon-trash', false);
    $this->delete('/webadmin/sites/'.$this->site->id.'/fonts/'.$font['filename'], $payload)->assertForbidden();
    $this->actingAs($this->actor());
    $this->delete('/webadmin/sites/'.$this->other->id.'/fonts/'.$font['filename'], $payload)->assertForbidden();
    $this->assertFileExists($this->publicRoot.$font['public_path']);
  }

  #[Test]
  public function api_font_deletion_requires_write_scope_confirmation_and_matching_checksum(): void
  {
    $font = app(SiteFontStore::class)->upload($this->site, $this->font());
    $payload = ['confirmed' => true, 'expected_checksum' => $font['checksum']];
    $url = '/webadmin/api/sites/'.$this->site->id.'/fonts/'.$font['filename'];
    $this->token(['site-assets.read'], [$this->site->id]);
    $this->deleteJson($url, $payload)->assertForbidden();
    $this->token(['site-assets.write'], [$this->other->id]);
    $this->deleteJson($url, $payload)->assertForbidden();
    $this->token(['site-assets.write'], [$this->site->id]);
    $this->deleteJson($url, ['expected_checksum' => $font['checksum']])->assertUnprocessable();
    $this->deleteJson($url, ['confirmed' => true, 'expected_checksum' => str_repeat('0', 64)])->assertUnprocessable();
    $this->deleteJson($url, $payload)->assertOk()->assertJsonPath('ok', true);
    $this->deleteJson($url, $payload)->assertNotFound();
    $this->assertFileDoesNotExist($this->publicRoot.$font['public_path']);
  }

  #[Test]
  public function upload_validation_keeps_the_fonts_tab_and_reopens_its_native_dialog(): void
  {
    $this->actingAs($this->actor());
    $this->post('/webadmin/sites/'.$this->site->id.'/fonts', ['file' => $this->font('invalid.txt'), '_site_asset_type' => 'fonts'])
      ->assertRedirect(route('admin.site-assets.index', ['site' => $this->site, 'tab' => 'fonts']))->assertSessionHasErrors('file');
    $this->get('/webadmin/assets?site='.$this->site->id.'&tab=fonts')->assertOk()->assertSee('data-wb-admin-autoload-overlay', false);
  }

  #[Test]
  public function fonts_are_immutable_deduplicated_and_keep_a_portable_relative_url(): void
  {
    $fonts = app(SiteFontStore::class);
    $uploaded = $fonts->upload($this->site, $this->font());
    $this->assertSame($uploaded, $fonts->upload($this->site, $this->font('renamed.woff2')));
    $this->assertCount(1, $fonts->all($this->site));
    $this->assertSame([], $fonts->all($this->other));
    $this->assertSame($this->fontBytes(), file_get_contents($this->publicRoot.$uploaded['public_path']));
    $this->assertStringStartsWith('../fonts/example-sans-', $uploaded['css_url']);
    $this->assertFalse($this->store()->read($this->site, 'css')['exists']);
  }

  #[Test]
  public function forged_fonts_wrong_extensions_and_oversize_payloads_are_rejected(): void
  {
    foreach ([['font.woff2', 'not a font'], ['font.php', $this->fontBytes()], ['font.woff2', str_replace('wOF2', 'wOFF', $this->fontBytes())], ['font.woff2', $this->fontBytes().'trailing'], ['font.woff2', str_repeat('x', SiteFontStore::MAX_BYTES + 1)]] as [$name, $contents]) {
      try {
        app(SiteFontStore::class)->upload($this->site, $this->font($name, $contents));
        $this->fail('Invalid font accepted.');
      } catch (RuntimeException $exception) {
        $this->assertSame(__('webblocks-cms::site-assets.invalid_font'), $exception->getMessage());
      }
    }
    $this->assertSame([], app(SiteFontStore::class)->all($this->site));
  }

  #[Test]
  public function font_upload_refuses_a_symlinked_directory(): void
  {
    File::ensureDirectoryExists($this->publicRoot.'/site/alpha');
    symlink($this->publicRoot, $this->publicRoot.'/site/alpha/fonts');
    try {
      $this->expectException(RuntimeException::class);
      app(SiteFontStore::class)->upload($this->site, $this->font());
    } finally {
      unlink($this->publicRoot.'/site/alpha/fonts');
    }
  }

  #[Test]
  public function restoring_after_clearing_css_saves_the_empty_current_version_too(): void
  {
    $revision = $this->savedRevision();
    $restored = $this->store()->restore($this->site, 'css', $revision, hash('sha256', ''));
    $this->assertSame('a { color: red; }', $restored['contents']);
    $empty = collect($this->store()->revisions($this->site, 'css'))->firstWhere('checksum', hash('sha256', ''));
    $this->assertNotNull($empty);
    $this->assertSame('', $this->store()->revision($this->site, 'css', $empty['id'])['contents']);
  }

  #[Test]
  public function a_stale_restore_never_overwrites_a_newer_edit(): void
  {
    $revision = $this->savedRevision();
    $this->store()->write($this->site, 'css', 'new edit', hash('sha256', ''));
    try {
      $this->store()->restore($this->site, 'css', $revision, hash('sha256', ''));
      $this->fail('Stale restore accepted.');
    } catch (RuntimeException) {
      $this->assertSame('new edit', $this->store()->read($this->site, 'css')['contents']);
    }
  }

  #[Test]
  public function atomic_replacement_does_not_bypass_a_read_only_asset(): void
  {
    $current = $this->store()->write($this->site, 'css', 'keep current contents', null);
    $directories = \Mockery::mock(SitePublicDirectoryManager::class);
    $directories->shouldReceive('readiness')->andReturn(['writable' => false, 'problem' => 'Synthetic read-only file']);
    try {
      (new SiteAssetStore($directories))->write($this->site, 'css', '', $current['checksum']);
      $this->fail('A read-only asset was replaced.');
    } catch (RuntimeException) {
      $this->assertSame('keep current contents', $this->store()->read($this->site, 'css')['contents']);
      $this->assertSame([], $this->store()->revisions($this->site, 'css'));
    }
  }

  #[Test]
  public function a_tampered_revision_is_not_restored(): void
  {
    $revision = $this->savedRevision();
    File::put($this->revisionRoot.'/'.$this->site->id.'/revisions/css/'.$revision, 'tampered');
    try {
      $this->store()->restore($this->site, 'css', $revision, hash('sha256', ''));
      $this->fail('Corrupt restore accepted.');
    } catch (RuntimeException) {
      $this->assertSame('', $this->store()->read($this->site, 'css')['contents']);
    }
  }

  #[Test]
  public function a_site_user_can_upload_review_download_and_restore_without_system_access(): void
  {
    $this->actingAs($this->actor());
    $this->post('/webadmin/sites/'.$this->site->id.'/fonts', ['file' => $this->font()])->assertRedirect();
    $assetsResponse = $this->get('/webadmin/assets?site='.$this->site->id.'&tab=fonts')->assertOk()->assertSee('example-sans-');
    if ($directory = getenv('WEBBLOCKS_SITE_ASSETS_FIXTURE')) {
      File::ensureDirectoryExists($directory);
      file_put_contents($directory.'/assets.html', $assetsResponse->getContent());
    }
    $revision = $this->savedRevision();
    $base = '/webadmin/sites/'.$this->site->id.'/assets/css';
    $historyResponse = $this->get($base.'/history')->assertOk()->assertSee('Review version');
    if ($directory = getenv('WEBBLOCKS_SITE_ASSETS_FIXTURE')) {
      file_put_contents($directory.'/history.html', $historyResponse->getContent());
    }
    $revisionResponse = $this->get($base.'/history/'.$revision)->assertOk()->assertSee('Restore this version');
    if ($directory = getenv('WEBBLOCKS_SITE_ASSETS_FIXTURE')) {
      file_put_contents($directory.'/revision.html', $revisionResponse->getContent());
    }
    $this->get($base.'/history/'.$revision.'?download=1')->assertOk()->assertDownload();
    $this->get($base.'/download')->assertOk()->assertDownload('site.css');
    $this->post($base.'/history/'.$revision.'/restore', ['expected_checksum' => hash('sha256', ''), 'confirmed' => 1])->assertRedirect();
    $this->assertSame('a { color: red; }', $this->store()->read($this->site, 'css')['contents']);
    $this->get('/webadmin/system/backups')->assertForbidden();
  }

  #[Test]
  public function site_users_cannot_read_or_change_another_sites_fonts_or_history(): void
  {
    $this->actingAs($this->actor());
    $base = '/webadmin/sites/'.$this->other->id;
    $this->post($base.'/fonts', ['file' => $this->font()])->assertForbidden();
    $this->get($base.'/assets/css/history')->assertForbidden();
    $this->get($base.'/assets/css/download')->assertForbidden();
    $this->post($base.'/assets/css/history/invalid/restore', ['expected_checksum' => null, 'confirmed' => 1])->assertForbidden();
  }

  #[Test]
  public function read_only_users_can_review_but_cannot_upload_or_restore(): void
  {
    $revision = $this->savedRevision();
    $this->actingAs($this->actor('editor'));
    $base = '/webadmin/sites/'.$this->site->id;
    $this->get($base.'/assets/css/history/'.$revision)->assertOk()->assertDontSee('data-wb-target="#site-asset-restore"', false);
    $this->post($base.'/fonts', ['file' => $this->font()])->assertForbidden();
    $this->post($base.'/assets/css/history/'.$revision.'/restore', ['expected_checksum' => hash('sha256', ''), 'confirmed' => 1])->assertForbidden();
  }

  #[Test]
  public function api_upload_and_history_require_their_explicit_capabilities_and_site_scope(): void
  {
    $this->token(['site-assets.read'], [$this->site->id]);
    $base = '/webadmin/api/sites/'.$this->site->id;
    $this->getJson($base.'/fonts')->assertOk()->assertJsonPath('fonts', []);
    $this->postJson($base.'/fonts', ['file' => $this->font()])->assertForbidden();
    $this->getJson('/webadmin/api/sites/'.$this->other->id.'/fonts')->assertForbidden();
  }

  #[Test]
  public function api_font_upload_and_empty_css_restore_use_the_same_files_as_the_panel(): void
  {
    $this->token(['site-assets.read', 'site-assets.write']);
    $base = '/webadmin/api/sites/'.$this->site->id;
    $this->post($base.'/fonts', ['file' => $this->font()], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('font.checksum', hash('sha256', $this->fontBytes()));
    $revision = $this->savedRevision();
    $this->getJson($base.'/assets/css/history')->assertOk()->assertJsonPath('pagination.total', 1);
    $this->getJson($base.'/assets/css/history/'.$revision)->assertOk()->assertJsonPath('revision.contents', 'a { color: red; }');
    $this->postJson($base.'/assets/css/history/'.$revision.'/restore', ['expected_checksum' => hash('sha256', '')])->assertUnprocessable();
    $this->postJson($base.'/assets/css/history/'.$revision.'/restore', ['expected_checksum' => hash('sha256', ''), 'confirmed' => true])->assertOk()->assertJsonPath('asset.contents', 'a { color: red; }');
    $checksum = $this->store()->read($this->site, 'css')['checksum'];
    $this->putJson($base.'/assets/css', ['contents' => '', 'expected_checksum' => $checksum])->assertOk()->assertJsonPath('asset.contents', '');
  }

  #[Test]
  public function legacy_history_is_paginated_and_invalid_or_cross_site_revision_ids_are_not_read(): void
  {
    $revision = $this->savedRevision();
    for ($i = 1; $i <= 45; $i++) {
      $text = 'version '.$i;
      File::put($this->revisionRoot.'/'.$this->site->id.'/revisions/css/'.sprintf('20260101%06d', $i).'-'.hash('sha256', $text).'.css', $text);
    }
    $this->actingAs($this->actor());
    $base = '/webadmin/sites/'.$this->site->id.'/assets/css/history';
    $this->get($base)->assertOk()->assertSee('data-admin-pagination', false)->assertSee('page=2', false);
    $this->get($base.'?page=2')->assertOk()->assertSee('aria-current="page">2', false);
    $this->get($base.'?page=3')->assertOk()->assertSee('aria-current="page">3', false)->assertDontSee('rel="next"', false);
    $this->get($base.'?page=4')->assertRedirect($base.'?page=3');
    $this->get($base.'/not-a-revision')->assertNotFound();
    $this->get('/webadmin/sites/'.$this->site->id.'/assets/js/history/'.$revision)->assertNotFound();
    $this->token(['site-assets.read']);
    $this->getJson('/webadmin/api/sites/'.$this->other->id.'/assets/css/history/'.$revision)->assertNotFound();
  }

  #[Test]
  public function fonts_keep_the_site_and_tab_on_first_middle_and_last_pages(): void
  {
    for ($i = 1; $i <= 41; $i++) {
      $bytes = substr($this->fontBytes(), 0, 48).str_pad((string) $i, 16, 'x');
      app(SiteFontStore::class)->upload($this->site, $this->font('example-'.$i.'.woff2', $bytes));
    }
    $this->actingAs($this->actor());
    $base = '/webadmin/assets?site='.$this->site->id.'&tab=fonts';
    $this->get($base)->assertOk()->assertSee('fonts_page=2', false)->assertSee('rel="next"', false);
    $this->get($base.'&fonts_page=2')->assertOk()->assertSee('aria-current="page">2', false)->assertSee('rel="prev"', false)->assertSee('rel="next"', false);
    $this->get($base.'&fonts_page=3')->assertOk()->assertSee('aria-current="page">3', false)->assertDontSee('rel="next"', false);
    $this->get($base.'&fonts_page=4')->assertRedirect($base.'&fonts_page=3');
  }
}

<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ViewErrorBag;
use WebBlocks\Cms\Http\Middleware\RedirectIfNotInstalled;
use WebBlocks\Cms\Models;
use WebBlocks\Cms\Support\Admin\AdminScreenTitle;
use WebBlocks\Cms\Support\Plugins\PluginDefinition;
use WebBlocks\Cms\Support\Plugins\PluginRegistry;
use WebBlocks\Cms\Support\Plugins\PluginSettingsDefinition;
use WebBlocks\Cms\Support\SharedSlots\SharedSlotRevisionManager;
use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
use WebBlocks\Cms\Tests\Support\MaintenanceTestUser;
use WebBlocks\Cms\Tests\TestCase;

class AdminScreenTitlesTest extends TestCase
{
  private Models\Site $site;

  private Models\Page $page;

  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set('webblocks-cms.routes.admin', true);
    $app['config']->set('auth.providers.users.model', User::class);
  }

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function setUp(): void
  {
    parent::setUp();
    (require dirname(__DIR__, 2).'/database/migrations/updates/2026_07_12_140000_ensure_prefixed_engagement_tables.php')->up();
    if (! class_exists(User::class)) {
      class_alias(MaintenanceTestUser::class, User::class);
    }
    $this->withoutMiddleware(RedirectIfNotInstalled::class);
    $this->actingAs($this->cmsActor((new User)->forceFill(['name' => 'Synthetic operator', 'role' => 'super_admin', 'admin_locale' => 'en'])));
    $locale = Models\Locale::firstOrCreate(['code' => 'en'], ['name' => 'English', 'is_enabled' => true, 'is_default' => true]);
    $this->site = Models\Site::create(['name' => 'Synthetic studio', 'handle' => 'title-fixture', 'is_primary' => true, 'default_locale_id' => $locale->id]);
    $this->site->locales()->sync([$locale->id => ['is_enabled' => true]]);
    Models\PageLayout::firstOrCreate(['handle' => 'default'], ['name' => 'Default', 'is_active' => true, 'is_system' => true]);
    $this->page = Models\Page::create(['site_id' => $this->site->id, 'title' => 'ART <&> WebBlocks CMS', 'slug' => 'art', 'status' => 'draft', 'public_shell' => 'default']);
    $this->page->translations()->updateOrCreate(['locale_id' => $locale->id], ['site_id' => $this->site->id, 'locale_id' => $locale->id, 'name' => $this->page->title, 'slug' => 'art', 'path' => '/art']);
    Http::preventStrayRequests();
  }

  public function test_page_context_is_escaped_consistent_and_keeps_navigation_and_id_metadata(): void
  {
    $return = route('admin.pages.index', ['site' => $this->site->id, 'search' => 'ART']);
    $edit = route('admin.pages.edit', ['page' => $this->page, 'return_url' => $return]);
    $html = $this->get($edit)->assertOk()->getContent();
    $xpath = $this->assertScreen($html, 'Pages: '.$this->page->title);
    $this->assertSame(['Pages', $this->site->name], $this->parents($xpath));
    $this->assertStringContainsString(e($return), $html);
    $details = $this->get(route('admin.pages.index', ['site' => $this->site->id, 'details' => $this->page->id]))->assertOk()->getContent();
    $this->assertStringContainsString('<td>'.$this->page->id.'</td>', $details);

    $slotType = Models\SlotType::firstOrCreate(['slug' => 'main'], ['name' => 'Main <&>', 'status' => 'published', 'is_system' => true]);
    $slot = Models\PageSlot::firstOrCreate(['page_id' => $this->page->id, 'slot_type_id' => $slotType->id], ['source_type' => 'page']);
    $html = $this->get(route('admin.pages.slots.blocks', [$this->page, $slot, 'return_url' => $return]))->assertOk()->getContent();
    $xpath = $this->assertScreen($html, 'Page blocks: '.$this->page->title.' — '.$slotType->name);
    $this->assertSame(['Pages', $this->site->name, $this->page->title], $this->parents($xpath));
    $this->assertStringContainsString(e($return), $html);
    $this->assertScreen($this->get(route('admin.pages.duplicate.create', $this->page))->assertOk()->getContent(), 'Duplicate page: '.$this->page->title);
  }

  public function test_workspace_titles_omit_the_only_site_and_include_selected_or_all_sites_when_needed(): void
  {
    $screens = [
      [route('admin.pages.index', ['site' => $this->site->id]), 'Pages'],
      [route('admin.sites.backups.index', $this->site), 'Site backups'],
      [route('admin.sites.domains.index', $this->site), 'Site domains'],
      [route('admin.sites.seo-audits.index', $this->site), 'SEO audits'],
      [route('admin.sites.themes.index', $this->site), 'Site theme'],
    ];
    foreach ($screens as [$url, $label]) {
      $this->assertScreen($this->get($url)->assertOk()->getContent(), $label);
    }
    $this->assertScreen($this->get(route('admin.sites.clone.prefill', $this->site))->assertOk()->getContent(), 'Clone site: '.$this->site->name);
    $this->assertScreen($this->get(route('admin.sites.clone'))->assertOk()->getContent(), 'Clone site');
    $this->assertScreen($this->get(route('admin.sites.delete', $this->site))->assertOk()->getContent(), 'Delete site: '.$this->site->name);
    Models\Site::create(['name' => 'Second studio', 'handle' => 'title-second']);
    foreach ($screens as [$url, $label]) {
      $this->assertScreen($this->get($url)->assertOk()->getContent(), $label.': '.$this->site->name);
    }
    $this->assertScreen($this->get(route('admin.pages.index', ['site' => 'all']))->assertOk()->getContent(), 'Pages: All sites');
    $this->assertScreen($this->get(route('admin.sites.clone.prefill', $this->site))->assertOk()->getContent(), 'Clone site: '.$this->site->name);
    $this->assertScreen($this->get(route('admin.sites.delete', $this->site))->assertOk()->getContent(), 'Delete site: '.$this->site->name);
    $this->assertScreen($this->get(route('admin.pages.move-site.create', $this->page))->assertOk()->getContent(), 'Move page: '.$this->page->title);
  }

  public function test_site_operator_sees_record_titles_and_keeps_system_update_restrictions(): void
  {
    $operator = $this->cmsActor((new User)->forceFill(['role' => 'editor', 'name' => 'Synthetic editor']), [$this->site->id]);
    $this->actingAs($operator);
    $this->assertScreen($this->get(route('admin.pages.index', ['site' => $this->site->id]))->assertOk()->getContent(), 'Pages');
    $this->assertScreen($this->get(route('admin.pages.edit', $this->page))->assertOk()->getContent(), 'Pages: '.$this->page->title);
    $this->get(route('admin.system.updates.index'))->assertForbidden();
  }

  public function test_layout_and_shared_source_titles_keep_the_exact_record_names_and_real_parents(): void
  {
    $layout = Models\PageLayout::create(['name' => 'ART <&> layout', 'handle' => 'title-layout', 'is_active' => true]);
    $slot = Models\PageLayoutSlot::create(['page_layout_id' => $layout->id, 'slot_type_id' => Models\SlotType::create(['name' => 'Main', 'slug' => 'main', 'status' => 'published'])->id, 'slot_name' => 'main', 'label' => 'Main <&>', 'is_active' => true]);
    $this->assertScreen($this->get(route('admin.page-layouts.edit', $layout))->assertOk()->getContent(), 'Edit page layout: '.$layout->name);
    $xpath = $this->assertScreen($this->get(route('admin.page-layouts.slots.edit', [$layout, $slot]))->assertOk()->getContent(), 'Edit layout slot: '.$layout->name.' — '.$slot->label);
    $this->assertSame(['Page layouts', $layout->name], $this->parents($xpath));
    $shared = Models\SharedSlot::create(['site_id' => $this->site->id, 'name' => 'Header <&>', 'handle' => 'title-header', 'slot_name' => 'header', 'is_active' => true]);
    $this->assertScreen($this->get(route('admin.shared-slots.edit', $shared))->assertOk()->getContent(), 'Edit shared slot: '.$shared->name);
    $revision = app(SharedSlotRevisionManager::class)->capture($shared, auth()->user());
    $this->assertScreen($this->get(route('admin.shared-slots.revisions.show', [$shared, $revision]))->assertOk()->getContent(), 'Shared slot revision: '.$shared->name.' — #'.$revision->id);
  }

  public function test_file_operations_use_record_ids_and_retain_full_archive_names_in_metadata(): void
  {
    $export = Models\SiteExport::create(['site_id' => $this->site->id, 'status' => 'failed', 'archive_name' => 'synthetic-long-export-name.zip']);
    $import = Models\SiteImport::create(['status' => 'failed', 'source_archive_name' => 'synthetic-long-import-name.zip']);
    $backup = Models\SystemBackup::create(['status' => 'failed', 'archive_filename' => 'synthetic-long-backup-name.zip']);
    foreach ([
      [route('admin.site-transfers.exports.show', $export), 'Site export: #'.$export->id, $export->archive_name],
      [route('admin.site-transfers.imports.show', $import), 'Site import: #'.$import->id, $import->source_archive_name],
      [route('admin.system.backups.show', $backup), 'Backup: #'.$backup->id, $backup->archive_filename],
    ] as [$url, $title, $filename]) {
      $html = $this->get($url)->assertOk()->getContent();
      $this->assertScreen($html, $title);
      $this->assertStringContainsString($filename, $html);
    }
  }

  public function test_application_and_comment_titles_identify_records_without_comment_personal_data(): void
  {
    $application = Models\EmbeddedApplication::create(['name' => 'App <&>', 'handle' => 'title-app', 'render_mode' => 'iframe', 'entry_url' => 'https://example.test/synthetic', 'is_enabled' => false]);
    $this->assertScreen($this->get(route('admin.embedded-applications.edit', $application))->assertOk()->getContent(), 'Edit application: '.$application->name);
    $url = route('admin.embedded-applications.assets.index', [$application, 'site' => $this->site->id]);
    $this->assertScreen($this->get($url)->assertOk()->getContent(), 'Application files: '.$application->name);
    Models\Site::create(['name' => 'Second studio', 'handle' => 'second']);
    $this->assertScreen($this->get($url)->assertOk()->getContent(), 'Application files: '.$this->site->name.' — '.$application->name);
    $comment = Models\CommentEntry::create(['site_id' => $this->site->id, 'page_id' => $this->page->id, 'author_name' => 'PRIVATE AUTHOR', 'body' => 'PRIVATE BODY', 'status' => 'pending']);
    $this->assertScreen($this->get(route('admin.engagement.comments.show', $comment))->assertOk()->getContent(), 'Comment: '.$this->page->title.' — #'.$comment->id);
    $comment->update(['page_id' => null]);
    $this->assertScreen($this->get(route('admin.engagement.comments.show', $comment))->assertOk()->getContent(), 'Comment: #'.$comment->id);
  }

  public function test_plugin_settings_preserve_plugin_and_settings_labels(): void
  {
    $this->withoutMiddleware();
    $registry = new PluginRegistry(['title-plugin' => true]);
    $registry->register(PluginDefinition::make('title-plugin')->label('ART <&> plugin')->version('1.0.0')
      ->source(PluginDefinition::MANUAL_UPLOAD_SOURCE)->installPath(base_path())
      ->settings(PluginSettingsDefinition::make()->label('Custom <&> settings')));
    $this->app->instance(PluginRegistry::class, $registry);
    $this->assertScreen($this->get('/webadmin/system/plugins/title-plugin')->assertOk()->getContent(), 'Plugin: ART <&> plugin');
    $this->assertScreen(view('webblocks-cms::admin.system.plugins.settings', ['plugin' => $registry->get('title-plugin'), 'settings' => $registry->get('title-plugin')->settingsDefinition()])->render(), 'Plugin settings: ART <&> plugin — Custom <&> settings');
  }

  public function test_localized_title_composition_preserves_record_case_and_never_composes_the_product_suffix(): void
  {
    $actor = User::query()->findOrFail(auth()->id());
    $expected = ['en' => 'Edit application: ART WebBlocks CMS', 'tr' => 'Uygulamayı düzenle: ART WebBlocks CMS', 'de' => 'Anwendung bearbeiten: ART WebBlocks CMS', 'es' => 'Editar aplicación: ART WebBlocks CMS', 'fr' => 'Modifier l’application : ART WebBlocks CMS', 'it' => 'Modifica applicazione: ART WebBlocks CMS'];
    foreach (AdminLocaleResolver::SUPPORTED_LOCALES as $locale) {
      $actor->forceFill(['admin_locale' => $locale])->save();
      request()->setUserResolver(fn () => $actor);
      $this->assertSame($expected[$locale], AdminScreenTitle::make('edit_application', 'ART WebBlocks CMS'));
    }
    view()->share('errors', new ViewErrorBag);
    $type = new Models\SlotType(['name' => 'ART slot']);
    $actor->forceFill(['admin_locale' => 'en'])->save();
    $this->assertScreen(view('webblocks-cms::admin.slot-types.edit', ['slotType' => $type])->render(), 'Edit slot type: ART slot');
  }

  private function assertScreen(string $html, string $title): DOMXPath
  {
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8" ?>'.$html);
    $xpath = new DOMXPath($document);
    $this->assertSame($title.' - WebBlocks CMS', trim($xpath->evaluate('string(//title)')));
    $this->assertSame($title, trim($xpath->evaluate('string(//h1)')));
    $this->assertSame(1, $xpath->query('//h1')->length);
    $this->assertSame($title, trim($xpath->evaluate('string(//nav[contains(@class,"wb-breadcrumb")]//*[@aria-current="page"])')));

    return $xpath;
  }

  private function parents(DOMXPath $xpath): array
  {
    return array_map(fn ($node) => trim($node->textContent), iterator_to_array($xpath->query('//nav[contains(@class,"wb-breadcrumb")]//a')));
  }
}

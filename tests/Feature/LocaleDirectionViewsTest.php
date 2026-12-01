<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Http\Middleware\EnsureInstalled;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\CmsRole;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Models\NavigationItem;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageSlot;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
use WebBlocks\Cms\Support\Translations\PanelLanguageSource;
use WebBlocks\Cms\Tests\Support\MaintenanceTestUser;
use WebBlocks\Cms\Tests\TestCase;

class LocaleDirectionViewsTest extends TestCase
{
  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set('webblocks-cms.routes.admin', true);
    $app['config']->set('auth.providers.users.model', User::class);
    $app['config']->set('cms.multisite.unknown_host_fallback', true);
  }

  protected function setUp(): void
  {
    parent::setUp();
    if (! class_exists(User::class)) {
      class_alias(MaintenanceTestUser::class, User::class);
    }
    $this->withoutMiddleware(EnsureInstalled::class);
    // Test availability only: no Arabic pack is installed or manufactured here.
    $this->mock(PanelLanguageSource::class)->shouldReceive('nativeOptions')->andReturn(
      AdminLocaleResolver::PACKAGED_OPTIONS + ['ar' => 'AR - العربية'],
    );
  }

  private function actor(string $locale): User
  {
    $actor = $this->cmsActor((new User)->forceFill([
      'name' => 'مشغّل تجريبي', 'email' => 'operator@example.test', 'role' => 'super_admin',
    ]));

    $actor = User::findOrFail($actor->id);
    $actor->forceFill(['admin_locale' => $locale])->save();

    return $actor;
  }

  private function root(string $html, string $language, string $direction): void
  {
    $dom = new \DOMDocument;
    @$dom->loadHTML($html);
    $root = $dom->getElementsByTagName('html')->item(0);
    $this->assertSame($language, $root->getAttribute('lang'));
    $this->assertSame($direction, $root->getAttribute('dir'));
    $this->assertSame(1, substr_count($html, '<html '));
  }

  private function fixture(string $name, string $html): void
  {
    if ($directory = getenv('WEBBLOCKS_RTL_FIXTURE_DIR')) {
      if (! is_dir($directory)) {
        mkdir($directory, 0700, true);
      }
      file_put_contents($directory.'/'.$name.'.html', str_replace('http://localhost/', '/', $html));
    }
  }

  public function test_native_panel_preference_controls_panel_and_recovery_roots(): void
  {
    Locale::create(['code' => 'en', 'name' => 'English', 'is_enabled' => true, 'is_default' => true]);
    $actor = $this->actor('ar');
    $this->actingAs($actor);
    $site = Site::create(['name' => 'استوديو تجريبي Northstar', 'handle' => 'rtl-fixture', 'is_primary' => true]);
    for ($i = 1; $i <= 27; $i++) {
      Page::create(['site_id' => $site->id, 'title' => 'صفحة تجريبية '.$i, 'slug' => 'fixture-'.$i, 'status' => 'draft']);
    }
    $html = $this->followingRedirects()->get(route('admin.pages.index'))->assertOk()->assertSee('صفحة تجريبية')->getContent();
    $this->root($html, 'ar', 'rtl');
    $this->assertStringContainsString('cms/css/direction.css', $html);
    $this->assertStringContainsString('cms/js/direction.js', $html);
    $this->assertStringContainsString('Admin panel language: العربية', $html);
    $this->assertStringNotContainsString('Current language: English', $html);
    $this->fixture('panel-ar', $html);
    $this->root(view('webblocks-cms::layouts.admin-recovery', ['title' => 'استعادة تجريبية'])->render(), 'ar', 'rtl');
    $this->root($this->get('/webadmin/rtl-missing-fixture')->assertNotFound()->getContent(), 'ar', 'rtl');
    $actor->forceFill(['admin_locale' => 'en'])->save();
    $html = $this->followingRedirects()->get(route('admin.pages.index'))->assertOk()->assertSee('صفحة تجريبية')->getContent();
    $this->root($html, 'en', 'ltr');
    $this->fixture('panel-en', $html);
  }

  public function test_media_usage_drawer_uses_the_trailing_edge_in_both_directions(): void
  {
    Locale::create(['code' => 'en', 'name' => 'English', 'is_enabled' => true, 'is_default' => true]);
    $actor = $this->actor('ar');
    $this->actingAs($actor);
    $media = Media::create(['disk' => 'public', 'path' => 'synthetic-rtl.txt', 'filename' => 'synthetic-rtl.txt', 'title' => 'ملف تجريبي Northstar', 'kind' => 'document']);
    $url = route('admin.media.index', ['usage_media' => $media->id]);
    $html = $this->followingRedirects()->get($url)->assertOk()->getContent();
    $this->assertStringContainsString('wb-drawer-left', $html);
    $this->fixture('drawer-ar', $html);
    $actor->forceFill(['admin_locale' => 'en'])->save();
    $html = $this->followingRedirects()->get($url)->assertOk()->getContent();
    $this->assertStringContainsString('wb-drawer-right', $html);
  }

  public function test_navigation_editor_renders_nested_direction_without_changing_saved_order(): void
  {
    Locale::create(['code' => 'en', 'name' => 'English', 'is_enabled' => true, 'is_default' => true]);
    $site = Site::create(['name' => 'استوديو تجريبي', 'handle' => 'rtl-navigation', 'is_primary' => true]);
    $group = NavigationItem::create(['site_id' => $site->id, 'menu_key' => 'primary', 'title' => 'مجموعة تجريبية', 'link_type' => 'group', 'sort_order' => 1, 'is_active' => true]);
    NavigationItem::create(['site_id' => $site->id, 'menu_key' => 'primary', 'title' => 'رابط تجريبي Northstar', 'link_type' => 'url', 'url' => '/fixture', 'sort_order' => 2, 'is_active' => true]);
    $this->actingAs($this->actor('ar'));
    $html = $this->get(route('admin.navigation.index', ['site_id' => $site->id, 'menu_key' => 'primary']))->assertOk()->getContent();
    $this->root($html, 'ar', 'rtl');
    $this->assertStringContainsString('data-navigation-tree-editor', $html);
    $this->assertStringContainsString('data-navigation-handle', $html);
    $this->assertStringContainsString('رابط تجريبي Northstar', $html);
    $this->assertNull($group->fresh()->parent_id);
    $this->fixture('navigation-ar', $html);
  }

  public function test_guest_auth_uses_configured_native_locale_and_isolates_credentials(): void
  {
    config(['app.locale' => 'ar']);
    $html = $this->get(route('webblocks.auth.login'))->assertOk()->getContent();
    $this->root($html, 'ar', 'rtl');
    $dom = new \DOMDocument;
    @$dom->loadHTML($html);
    $this->assertSame('ltr', $dom->getElementById('email')->getAttribute('dir'));
    $this->fixture('login-ar', $html);
  }

  public function test_public_page_and_preview_direction_follow_content_not_panel_language(): void
  {
    $locale = Locale::create(['code' => 'ar', 'name' => 'العربية', 'is_enabled' => true, 'is_default' => true]);
    $site = Site::create(['name' => 'استوديو تجريبي', 'handle' => 'rtl-public', 'is_primary' => true]);
    $site->locales()->syncWithoutDetaching([$locale->id => ['is_enabled' => true]]);
    $page = Page::create(['site_id' => $site->id, 'title' => 'صفحة تجريبية', 'slug' => 'home', 'status' => 'published']);
    $main = SlotType::firstOrCreate(['slug' => 'main'], ['name' => 'Main', 'status' => 'published']);
    PageSlot::create(['page_id' => $page->id, 'slot_type_id' => $main->id]);
    foreach (['header-actions', 'plain_text', 'contact_form'] as $type) {
      Block::create(['page_id' => $page->id, 'slot_type_id' => $main->id, 'type' => $type, 'title' => 'محتوى تجريبي Northstar', 'content' => 'نص عربي تجريبي مع Latin 123.', 'status' => 'published']);
    }
    $slider = Block::create(['page_id' => $page->id, 'slot_type_id' => $main->id, 'type' => 'slider', 'title' => 'عرض تجريبي', 'status' => 'published', 'settings' => ['autoplay' => false, 'height' => 'medium']]);
    foreach ([1, 2] as $number) {
      $slide = Block::create(['page_id' => $page->id, 'slot_type_id' => $main->id, 'parent_id' => $slider->id, 'type' => 'slide', 'title' => 'شريحة '.$number, 'status' => 'published', 'sort_order' => $number]);
      Block::create(['page_id' => $page->id, 'slot_type_id' => $main->id, 'parent_id' => $slide->id, 'type' => 'plain_text', 'content' => 'شريحة تجريبية '.$number, 'status' => 'published']);
    }
    $this->actingAs($this->actor('en'));
    $html = $this->get('/')->assertOk()->getContent();
    $this->root($html, 'ar', 'rtl');
    $this->assertStringContainsString('class="wb-slider-track" dir="ltr"', $html);
    $dom = new \DOMDocument;
    @$dom->loadHTML($html);
    $this->assertSame(2, (new \DOMXPath($dom))->query('//*[contains(concat(" ", normalize-space(@class), " "), " wb-slide ")][@dir="rtl"]')->length);
    $this->fixture('public-ar', $html);
    $this->root(view('webblocks-cms::layouts.public', ['page' => $page, 'publicLocaleCode' => 'en', 'previewMode' => true])->render(), 'en', 'ltr');
    $this->root($this->get('/rtl-missing-fixture')->assertNotFound()->getContent(), 'ar', 'rtl');
    $html = $this->get(route('admin.consent.preview', ['site' => $site, 'locale' => 'ar']))->assertOk()->getContent();
    $this->root($html, 'ar', 'rtl');
    $this->fixture('consent-ar', $html);
  }

  public function test_content_editor_direction_is_independent_of_the_panel(): void
  {
    Locale::create(['code' => 'en', 'name' => 'English', 'is_enabled' => true, 'is_default' => true]);
    $this->actingAs($this->actor('en'));
    $html = view('webblocks-cms::admin.blocks.types.partials.rich-text-editor', [
      'activeLocale' => new Locale(['code' => 'ar']), 'value' => '<p>نص تجريبي Northstar</p>',
    ])->render();
    $this->assertStringContainsString('dir="rtl"', $html);
    $this->assertStringContainsString('data-wb-content-direction="rtl"', $html);
    $this->actingAs($this->actor('ar'));
    $html = view('webblocks-cms::admin.blocks.types.partials.rich-text-editor', [
      'activeLocale' => new Locale(['code' => 'en']), 'value' => '<p>Synthetic prose</p>',
    ])->render();
    $this->assertStringContainsString('dir="ltr"', $html);
    $this->assertStringContainsString('data-wb-content-direction="ltr"', $html);

    request()->setUserResolver(fn () => auth()->user());
    foreach (['ar', 'en'] as $locale) {
      $html = Blade::render(<<<'BLADE'
@extends('webblocks-cms::layouts.admin', ['title' => 'اختبار اتجاه المحتوى Northstar'])
@section('content')
<section class="wb-card"><div class="wb-card-body">
@include('webblocks-cms::admin.blocks.types.partials.rich-text-editor', ['value' => '<p>نص تجريبي Northstar 123.</p>'])
</div></section>
<section class="wb-card"><div class="wb-card-body">
@include('webblocks-cms::admin.blocks.types.table', ['block' => $table])
</div></section>
<div class="wb-tabs" data-wb-tabs><div class="wb-tabs-nav">
<button type="button" class="wb-tabs-btn is-active" data-wb-tab="rtl-first">القسم الأول</button>
<button type="button" class="wb-tabs-btn" data-wb-tab="rtl-second">القسم الثاني</button>
</div><div class="wb-tabs-panel is-active" id="rtl-first">محتوى تجريبي 1</div><div class="wb-tabs-panel" id="rtl-second">محتوى تجريبي 2</div></div>
@endsection
BLADE, ['activeLocale' => new Locale(['code' => $locale]), 'table' => new Block(['type' => 'table', 'content' => "أول | Second\nثالث | Fourth"])]);
      $this->root($html, 'ar', 'rtl');
      $this->fixture('editors-'.$locale, $html);
    }
  }

  public function test_technical_code_fields_keep_ltr_order_and_values_in_either_panel_direction(): void
  {
    $contentLocale = Locale::create(['code' => 'en', 'name' => 'English', 'is_enabled' => true, 'is_default' => true]);
    $site = Site::create(['name' => 'Synthetic code fixture', 'handle' => 'code-fixture', 'is_primary' => true]);
    $site->locales()->syncWithoutDetaching([$contentLocale->id => ['is_enabled' => true]]);
    $actor = $this->actor('ar');
    $this->actingAs($actor);
    $code = '<meta name="qa" content="fixture-123">';

    foreach (['ar' => 'rtl', 'en' => 'ltr'] as $locale => $direction) {
      $actor->forceFill(['admin_locale' => $locale])->save();
      $this->withSession(['_old_input' => ['custom_head_html' => $code, 'source_html' => $code]]);
      foreach ([
        [route('admin.sites.create'), ['site_custom_head_html']],
        [route('admin.embedded-applications.create'), ['version', 'entry_url', 'mount_classes', 'css_urls']],
        [route('admin.pages.converter.index'), ['page_converter_source_html', 'page_converter_page_path']],
      ] as [$url, $ids]) {
        $html = $this->get($url)->assertOk()->getContent();
        $this->root($html, $locale, $direction);
        $dom = new \DOMDocument;
        @$dom->loadHTML($html);
        foreach ($ids as $id) {
          $field = $dom->getElementById($id);
          $this->assertNotNull($field, $id);
          $this->assertSame('ltr', $field->getAttribute('dir'), $id);
          if (in_array($id, ['site_custom_head_html', 'page_converter_source_html'], true)) {
            $this->assertSame($code, $field->textContent);
          }
        }
      }
    }
  }

  public function test_builtin_user_role_labels_localize_without_changing_role_values_or_custom_names(): void
  {
    Locale::create(['code' => 'en', 'name' => 'English', 'is_enabled' => true, 'is_default' => true]);
    $site = Site::create(['name' => 'Synthetic role fixture', 'handle' => 'role-fixture', 'is_primary' => true]);
    $customRole = CmsRole::create(['name' => 'News desk – QA', 'handle' => 'custom-news']);
    $actor = $this->actor('en');
    $managedUser = $this->cmsActor((new User)->forceFill(['name' => 'Synthetic editor', 'email' => 'editor@example.test', 'role' => 'editor']), [$site->id]);
    $managedUser = User::findOrFail($managedUser->id);
    DB::table('wbcms_site_user')->where('user_id', $managedUser->id)->where('site_id', $site->id)->update(['role_id' => $customRole->id]);
    $this->actingAs($actor);

    foreach (['en', 'de', 'ar'] as $locale) {
      $actor->forceFill(['admin_locale' => $locale])->save();
      $expected = [
        'super_admin' => __('webblocks-cms::acl.event_values.super_admin', [], $locale),
        'site_admin' => __('webblocks-cms::admin-feedback.panel_copy.role_site_admin', [], $locale),
        'editor' => __('webblocks-cms::admin-feedback.panel_copy.role_editor', [], $locale),
      ];
      foreach ([route('admin.users.create'), route('admin.users.edit', $managedUser)] as $url) {
        $html = $this->get($url)->assertOk()->getContent();
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new \DOMXPath($dom);
        $options = [];
        foreach ($xpath->query('//*[@id="user_role"]/option') as $option) {
          $options[$option->getAttribute('value')] = trim($option->textContent);
        }
        $this->assertSame($expected, $options);
        $this->assertSame('editor', $xpath->query('//*[@id="user_role"]/option[@selected]')->item(0)->getAttribute('value'));
        $this->assertSame($customRole->name, $xpath->query('//select[@name="site_roles['.$site->id.']"]/option[@value="'.$customRole->id.'"]')->item(0)->textContent);
      }
    }

    $html = $this->withSession(['_old_input' => ['role' => 'site_admin']])->get(route('admin.users.edit', $managedUser))->assertOk()->getContent();
    $dom = new \DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
    $this->assertSame('site_admin', (new \DOMXPath($dom))->query('//*[@id="user_role"]/option[@selected]')->item(0)->getAttribute('value'));
    $this->assertSame('editor', $managedUser->fresh()->role);
    $this->assertDatabaseHas('wbcms_site_user', ['user_id' => $managedUser->id, 'site_id' => $site->id, 'role_id' => $customRole->id]);
    $this->assertSame('News desk – QA', $customRole->fresh()->name);
  }

  public function test_maintenance_and_localized_mail_roots_have_explicit_direction(): void
  {
    $this->app->setLocale('ar');
    $this->root(view('webblocks-cms::errors.503')->render(), 'ar', 'rtl');
    $this->root(view('webblocks-cms::emails.contact-message-batch', ['messages' => collect()])->render(), 'ar', 'rtl');
    $this->app->setLocale('en');
    $this->root(view('webblocks-cms::errors.503')->render(), 'en', 'ltr');
  }

  public function test_compact_pagination_keeps_the_range_order_and_semantic_links(): void
  {
    $this->actingAs($this->actor('ar'));
    $paginator = new LengthAwarePaginator(range(11, 20), 30, 10, 2);
    $html = view('webblocks-cms::admin.partials.pagination', ['paginator' => $paginator, 'compact' => true])->render();
    $this->assertStringContainsString('<bdi dir="ltr">11-20/30</bdi>', $html);
    $this->assertStringContainsString('rel="prev"', $html);
    $this->assertStringContainsString('rel="next"', $html);
  }
}

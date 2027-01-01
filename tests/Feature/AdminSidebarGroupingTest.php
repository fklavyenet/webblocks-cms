<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ViewErrorBag;
use PHPUnit\Framework\Attributes\Test;
use WebBlocks\Cms\Models\CmsRole;
use WebBlocks\Cms\Models\CmsSiteMembership;
use WebBlocks\Cms\Models\IconCatalogItem;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Plugins\PluginDefinition;
use WebBlocks\Cms\Support\Plugins\PluginMenuItem;
use WebBlocks\Cms\Support\Plugins\PluginPermission;
use WebBlocks\Cms\Support\Plugins\PluginRegistry;
use WebBlocks\Cms\Support\WebBlocks;
use WebBlocks\Cms\Tests\CmsSqlTestUser;
use WebBlocks\Cms\Tests\TestCase;

class AdminSidebarGroupingTest extends TestCase
{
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
    parent::setUp();
    if (! class_exists('App\\Models\\User')) {
      class_alias(SidebarGroupingUser::class, 'App\\Models\\User');
    }
  }

  private function user(string $role = 'super_admin'): User
  {
    return User::forceCreate(['name' => 'Synthetic operator', 'email' => uniqid().'@example.test', 'password' => 'unused', 'role' => $role, 'is_active' => true]);
  }

  private function sidebar(User $user, string $activeRoute = 'admin.dashboard'): DOMXPath
  {
    $this->actingAs($user);
    request()->setUserResolver(fn () => $user);
    request()->setRouteResolver(fn () => Route::getRoutes()->getByName($activeRoute));
    view()->share('errors', new ViewErrorBag);
    $html = Blade::render("@extends('webblocks-cms::layouts.admin', ['title' => 'Sidebar QA']) @section('content') @endsection");
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="UTF-8">'.$html);

    return new DOMXPath($document);
  }

  private function sidebarGroups(DOMXPath $xpath): array
  {
    $groups = [];
    foreach ($xpath->query('//aside[@id="admin-sidebar"]/nav/details[@data-wb-nav-group]') as $node) {
      $label = trim($xpath->query('./summary/span[@class="wb-nav-group-label"]', $node)->item(0)->textContent);
      $groups[$label] = $node;
    }

    return $groups;
  }

  #[Test]
  public function desktop_sidebar_toggle_and_preference_are_shared_by_normal_and_recovery_layouts(): void
  {
    $user = $this->user();
    $normal = $this->sidebar($user);
    $recoveryHtml = Blade::render("@extends('webblocks-cms::layouts.admin-recovery', ['title' => 'Sidebar QA']) @section('content') <h1>Sidebar QA</h1> @endsection");
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="UTF-8">'.$recoveryHtml);
    $recovery = new DOMXPath($document);

    foreach ([$normal, $recovery] as $xpath) {
      $sidebar = $xpath->query('//aside[@id="admin-sidebar"]')->item(0);
      $this->assertSame('collapsible', $sidebar->getAttribute('data-wb-sidebar-desktop'));
      $this->assertSame('webblocks-cms.admin.sidebar', $sidebar->getAttribute('data-wb-sidebar-storage'));
      $toggle = $xpath->query('//header//button[@data-wb-toggle="sidebar" and @data-wb-target="#admin-sidebar"]')->item(0);
      $this->assertNotNull($toggle);
      $this->assertTrue($toggle->hasAttribute('data-wb-sidebar-desktop-toggle'));
      $this->assertSame('admin-sidebar', $toggle->getAttribute('aria-controls'));
      $this->assertSame('Show sidebar', $toggle->getAttribute('aria-label'));
      $this->assertSame('Hide sidebar', $toggle->getAttribute('data-wb-sidebar-label-expanded'));
      $this->assertSame('Show sidebar', $toggle->getAttribute('data-wb-sidebar-label-collapsed'));
      $this->assertSame(1, $xpath->query('./i[contains(@class,"wb-icon-panel-left") and not(@data-wb-sidebar-icon) and @aria-hidden="true"]', $toggle)->length);
      $this->assertSame(1, $xpath->query('//aside[@id="admin-sidebar"]/div[contains(@class,"wb-visible-mobile")]/button[@data-wb-toggle="sidebar"]')->length);
      $shell = $sidebar->parentNode;
      $this->assertStringContainsString('wb-dashboard-shell--header', $shell->getAttribute('class'));
      $header = $xpath->query('./header[contains(@class,"wb-dashboard-header--split")]', $shell)->item(0);
      $this->assertNotNull($header);
      $this->assertSame('header', $shell->firstElementChild->tagName);
      $this->assertSame('a', $header->firstElementChild->tagName);
      $this->assertStringContainsString('wb-dashboard-header-brand', $header->firstElementChild->getAttribute('class'));
      $this->assertSame(1, $xpath->query('./a/*[local-name()="svg"][@aria-hidden="true"]', $header)->length);
      $this->assertSame(1, $xpath->query('./a/span/span[normalize-space(.)="WebBlocks CMS"]', $header)->length);
      $this->assertSame(1, $xpath->query('./div[contains(@class,"wb-dashboard-header-navbar")]/div[@class="wb-navbar-row"]/div[@class="wb-navbar-start"]/button[@data-wb-sidebar-desktop-toggle]', $header)->length);
      $this->assertSame(0, $xpath->query('//aside[@id="admin-sidebar"]//*[local-name()="svg"]')->length);
      $this->assertSame(0, $xpath->query('//div[contains(@class,"wb-dashboard-body")]/header')->length);
    }

    if ($path = getenv('WEBBLOCKS_SIDEBAR_FIXTURE')) {
      file_put_contents($path, getenv('WEBBLOCKS_SIDEBAR_RECOVERY') ? $recoveryHtml : $normal->document->saveHTML());
    }
  }

  private function paths(DOMXPath $xpath, DOMElement $node): array
  {
    $paths = [];
    foreach ($xpath->query('.//a', $node) as $link) {
      $paths[] = parse_url($link->getAttribute('href'), PHP_URL_PATH);
    }

    return $paths;
  }

  #[Test]
  public function core_destinations_are_grouped_once_and_primary_links_stay_direct(): void
  {
    $xpath = $this->sidebar($this->user());
    $groups = $this->sidebarGroups($xpath);
    $this->assertSame(['Content', 'Contact & analytics', 'Users & access', 'Cookies and privacy', 'Structure and design', 'System', 'Extensions', 'Maintenance'], array_keys($groups));
    $this->assertSame(['/webadmin/blocks', '/webadmin/dynamic-content', '/webadmin/shared-slots', '/webadmin/navigation'], $this->paths($xpath, $groups['Content']));
    $this->assertSame(['/webadmin/contact-messages', '/webadmin/engagement', '/webadmin/reports/visitors', '/webadmin/seo-audits'], $this->paths($xpath, $groups['Contact & analytics']));
    $this->assertSame(['/webadmin/users', '/webadmin/access/roles', '/webadmin/system/api-tokens'], $this->paths($xpath, $groups['Users & access']));
    $this->assertSame(['/webadmin/privacy', '/webadmin/privacy/services', '/webadmin/privacy/texts'], $this->paths($xpath, $groups['Cookies and privacy']));
    $this->assertNotContains('/webadmin/users', $this->paths($xpath, $groups['System']));
    $this->assertNotContains('/webadmin/system/api-tokens', $this->paths($xpath, $groups['System']));
    $this->assertSame([
      '/webadmin/system/plugins',
      '/webadmin/embedded-applications',
      '/webadmin/system/themes',
      '/webadmin/system/extensions/residuals',
      '/webadmin/system/panel-languages',
    ], $this->paths($xpath, $groups['Extensions']));
    $labels = [];
    foreach ($xpath->query('.//a/span', $groups['Extensions']) as $label) {
      $labels[] = trim($label->textContent);
    }
    $this->assertSame(['Plugins', 'Embedded applications', 'Public themes', 'Retained data', 'Language packs'], $labels);
    $nav = $xpath->query('//aside[@id="admin-sidebar"]/nav')->item(0);
    $primary = $xpath->query('./div[1]', $nav)->item(0);
    $this->assertSame(['/webadmin', '/webadmin/sites', '/webadmin/pages', '/webadmin/media', '/webadmin/notes', '/webadmin/assets'], $this->paths($xpath, $primary));
    $allPaths = $this->paths($xpath, $nav);
    $this->assertSame($allPaths, array_values(array_unique($allPaths)));
    $bundledIcons = array_column(json_decode(file_get_contents(dirname(__DIR__, 2).'/public/cms/webblocks-ui/'.WebBlocks::UI_VERSION.'/webblocks-icons.json'), true), 'css_class');
    foreach ($xpath->query('.//a', $nav) as $link) {
      $icons = $xpath->query('./i[@aria-hidden="true"]', $link);
      $this->assertSame(1, $icons->length, $link->textContent);
      preg_match('/\bwb-icon-[a-z0-9-]+\b/', $icons->item(0)->getAttribute('class'), $matches);
      $this->assertContains($matches[0] ?? '', $bundledIcons, $link->textContent);
    }
  }

  #[Test]
  public function active_routes_open_only_their_own_group_including_nested_screens(): void
  {
    $user = $this->user();
    foreach ([
      'admin.dynamic-content.index' => 'Content',
      'admin.engagement.index' => 'Contact & analytics',
      'admin.access.inspect' => 'Users & access',
      'admin.system.api-tokens.index' => 'Users & access',
      'admin.system.settings.edit' => 'System',
      'admin.embedded-applications.index' => 'Extensions',
      'admin.embedded-applications.catalog.index' => 'Extensions',
      'admin.embedded-applications.edit' => 'Extensions',
      'admin.embedded-applications.assets.index' => 'Extensions',
      'admin.system.themes.catalog.index' => 'Extensions',
      'admin.plugins.catalog.show' => 'Extensions',
      'admin.system.panel-languages.extensions.index' => 'Extensions',
      'admin.system.health.index' => 'Maintenance',
    ] as $route => $expectedGroup) {
      $xpath = $this->sidebar($user, $route);
      $openGroups = array_filter($this->sidebarGroups($xpath), fn ($group) => $group->hasAttribute('open'));
      $this->assertSame([$expectedGroup], array_keys($openGroups), $route);
      $group = $openGroups[$expectedGroup];
      $this->assertSame(1, $xpath->query('./*[1][self::summary]', $group)->length);
      $this->assertSame(0, $xpath->query('./summary[@aria-expanded or @role or @tabindex]', $group)->length);
      $this->assertFalse($group->hasAttribute('data-wb-nav-group-open'));
      $this->assertSame(1, $xpath->query('.//a[@aria-current="page"]', $openGroups[$expectedGroup])->length);
    }
    foreach (['admin.pages.edit', 'admin.media.edit', 'admin.notes.edit', 'admin.site-assets.index', 'admin.sites.assets.history', 'admin.sites.assets.revision', 'admin.sites.backups.index'] as $route) {
      $xpath = $this->sidebar($user, $route);
      $this->assertSame([], array_keys(array_filter($this->sidebarGroups($xpath), fn ($group) => $group->hasAttribute('open'))));
      $this->assertSame(1, $xpath->query('//aside[@id="admin-sidebar"]/nav/div[1]//a[@aria-current="page"]')->length);
    }

    foreach (['admin.system.diagnostics.index', 'admin.system.diagnostics.prepare'] as $route) {
      $xpath = $this->sidebar($user, $route);
      $maintenance = $this->sidebarGroups($xpath)['Maintenance'];
      $activeItems = $xpath->query('.//a[@aria-current="page"]', $maintenance);
      $this->assertTrue($maintenance->hasAttribute('open'));
      $this->assertSame(1, $activeItems->length);
      $this->assertSame(route('admin.system.health.index'), $activeItems->item(0)->getAttribute('href'));
    }
  }

  #[Test]
  public function application_links_and_breadcrumbs_follow_the_localized_extensions_group(): void
  {
    $actor = $this->user();
    $actor->forceFill(['admin_locale' => 'tr'])->save();
    $xpath = $this->sidebar($actor, 'admin.embedded-applications.edit');
    $groups = $this->sidebarGroups($xpath);
    $this->assertNotContains('/webadmin/embedded-applications', $this->paths($xpath, $groups['Sistem']));
    $link = $xpath->query('//aside//a[normalize-space(.)="Gömülü uygulamalar"]');
    $this->assertSame(1, $link->length);
    $this->assertSame(route('admin.embedded-applications.index'), $link->item(0)->getAttribute('href'));
    $breadcrumb = $xpath->query('//nav[contains(@class,"wb-breadcrumb")]')->item(0);
    $this->assertStringContainsString('Gömülü uygulamalar', $breadcrumb->textContent);
    $this->assertStringContainsString(trim($xpath->query('//aside/nav/details[@open]/summary/span')->item(0)->textContent), $breadcrumb->textContent);
    $this->assertContains('/webadmin/system/search', $this->paths($xpath, $groups['Bakım']));
  }

  #[Test]
  public function sql_grants_filter_children_and_remove_empty_groups_without_system_access(): void
  {
    $user = $this->user('editor');
    $site = Site::create(['name' => 'Synthetic site', 'handle' => 'synthetic']);
    $role = CmsRole::create(['name' => 'Media and reports', 'handle' => 'custom-media-reports']);
    foreach (['cms.panel.access', 'cms.media.read', 'cms.navigation.read', 'cms.reports.read'] as $permission) {
      DB::table('wbcms_acl_role_permissions')->insert(['role_id' => $role->id, 'permission' => $permission]);
    }
    $user->sites()->attach($site->id, ['role_id' => $role->id]);
    $xpath = $this->sidebar($user, 'admin.media.index');
    $groups = $this->sidebarGroups($xpath);
    $this->assertSame(['Content', 'Contact & analytics'], array_keys($groups));
    $this->assertSame(['/webadmin/navigation'], $this->paths($xpath, $groups['Content']));
    $this->assertSame(['/webadmin/reports/visitors'], $this->paths($xpath, $groups['Contact & analytics']));
    $this->assertSame(['/webadmin', '/webadmin/media', '/webadmin/notes'], $this->paths($xpath, $xpath->query('//aside[@id="admin-sidebar"]/nav/div[1]')->item(0)));
    DB::table('wbcms_acl_role_permissions')->where('role_id', $role->id)->whereIn('permission', ['cms.media.read', 'cms.navigation.read'])->delete();
    $xpath = $this->sidebar($user);
    $this->assertSame(['Contact & analytics'], array_keys($this->sidebarGroups($xpath)));
    $this->assertSame(['/webadmin', '/webadmin/notes'], $this->paths($xpath, $xpath->query('//aside[@id="admin-sidebar"]/nav/div[1]')->item(0)));
  }

  #[Test]
  public function plugin_groups_permissions_and_localized_core_buckets_are_preserved(): void
  {
    IconCatalogItem::create(['source' => 'webblocks-ui', 'slug' => 'message-square', 'label' => 'Chat', 'is_active' => true, 'contexts' => ['navigation']]);
    $registry = new PluginRegistry(['chat' => true]);
    $registry->register(PluginDefinition::make('chat')->label('Synthetic chat')->version('1.0.0')->icon('message-square')
      ->permissions([PluginPermission::make('chat.read')->siteDelegable()])
      ->menu([
        PluginMenuItem::make('inbox')->label('Inbox')->group('Live Chat')->route('plugins.chat.inbox.index')->permission('chat.read')->icon('wb-icon-inbox'),
        PluginMenuItem::make('system')->label('Chat setup')->group('System')->route('plugins.chat.setup.index')->permission('chat.read'),
        PluginMenuItem::make('maintenance')->label('Chat health')->group('Maintenance')->route('plugins.chat.health.index')->permission('chat.read'),
      ]));
    $this->app->instance(PluginRegistry::class, $registry);
    foreach (['inbox', 'setup', 'health'] as $screen) {
      Route::get('/synthetic-chat/'.$screen, fn () => 'Fixture')->name('plugins.chat.'.$screen.'.index');
    }
    Route::getRoutes()->refreshNameLookups();
    $root = $this->user();
    $root->forceFill(['admin_locale' => 'tr'])->save();
    $xpath = $this->sidebar($root, 'plugins.chat.inbox.index');
    $groups = $this->sidebarGroups($xpath);
    $this->assertArrayHasKey('İçerik', $groups);
    $this->assertArrayHasKey('Kullanıcılar ve erişim', $groups);
    $this->assertContains('/synthetic-chat/setup', $this->paths($xpath, $groups['Sistem']));
    $this->assertContains('/synthetic-chat/health', $this->paths($xpath, $groups['Bakım']));
    $this->assertSame(['/synthetic-chat/inbox'], $this->paths($xpath, $groups['Live Chat']));
    $this->assertTrue($groups['Live Chat']->hasAttribute('open'));
    $this->assertSame('wb-icon wb-icon-message-square wb-nav-group-icon', $xpath->query('./summary/i', $groups['Live Chat'])->item(0)->getAttribute('class'));
    $this->assertSame('wb-icon wb-icon-inbox', $xpath->query('.//a/i', $groups['Live Chat'])->item(0)->getAttribute('class'));
    $this->assertSame('wb-icon wb-icon-palette', $xpath->query('.//a[contains(@href,"/synthetic-chat/setup")]/i', $groups['Sistem'])->item(0)->getAttribute('class'));
    $this->assertSame('wb-icon wb-icon-file', $xpath->query('.//a[contains(@href,"/synthetic-chat/health")]/i', $groups['Bakım'])->item(0)->getAttribute('class'));
    $this->assertSame('Eklenti: Synthetic chat', $xpath->query('./summary', $groups['Live Chat'])->item(0)->getAttribute('data-wb-tooltip'));
    $this->assertSame(1, $xpath->query('./summary/span/i[contains(@class,"wb-cms-menu-origin")]', $groups['Live Chat'])->length);
    foreach (['Sistem', 'Bakım'] as $coreGroup) {
      $this->assertFalse($xpath->query('./summary', $groups[$coreGroup])->item(0)->hasAttribute('data-wb-tooltip'));
    }
    foreach (['inbox', 'setup', 'health'] as $screen) {
      $link = $xpath->query('//aside[@id="admin-sidebar"]//a[contains(@href,"/synthetic-chat/'.$screen.'")]')->item(0);
      $this->assertSame('Eklenti: Synthetic chat', $link->getAttribute('data-wb-tooltip'));
      $this->assertSame('Eklenti: Synthetic chat', $link->getAttribute('aria-description'));
      $this->assertFalse($link->hasAttribute('title'));
      $this->assertSame(1, $xpath->query('./span/i[contains(@class,"wb-cms-menu-origin")][@aria-hidden="true"]', $link)->length);
    }
    $this->assertSame(0, $xpath->query('//aside[@id="admin-sidebar"]//a[contains(@href,"/webadmin/system/health")]//i[contains(@class,"wb-cms-menu-origin")]')->length);
    $editor = $this->user('editor');
    $editorSidebar = $this->sidebar($editor);
    $this->assertArrayNotHasKey('Live Chat', $this->sidebarGroups($editorSidebar));
    $this->assertSame(0, $editorSidebar->query('//aside[@id="admin-sidebar"]//i[contains(@class,"wb-cms-menu-origin")]')->length);
    $site = Site::create(['name' => 'Synthetic chat site', 'handle' => 'chat-fixture']);
    $role = CmsRole::create(['name' => 'Chat operator', 'handle' => 'custom-chat']);
    foreach (['cms.panel.access', 'chat.read'] as $permission) {
      DB::table('wbcms_acl_role_permissions')->insert(['role_id' => $role->id, 'permission' => $permission]);
    }
    $editor->sites()->attach($site->id, ['role_id' => $role->id]);
    $xpath = $this->sidebar($editor, 'plugins.chat.inbox.index');
    $groups = $this->sidebarGroups($xpath);
    $this->assertSame(['/synthetic-chat/inbox'], $this->paths($xpath, $groups['Live Chat']));
    $this->assertSame(['/synthetic-chat/setup'], $this->paths($xpath, $groups['System']));
    $this->assertTrue($groups['Live Chat']->hasAttribute('open'));
  }

  #[Test]
  public function existing_plugin_heading_is_not_absorbed_into_a_new_core_group_with_the_same_label(): void
  {
    $registry = new PluginRegistry(['example' => true]);
    $registry->register(PluginDefinition::make('example')->label('Example')->version('1.0.0')->icon('plug')
      ->menu([PluginMenuItem::make('items')->label('Example items')->group('Content')->route('plugins.example.items.index')]));
    $this->app->instance(PluginRegistry::class, $registry);
    Route::get('/synthetic-example/items', fn () => 'Fixture')->name('plugins.example.items.index');
    Route::getRoutes()->refreshNameLookups();
    $xpath = $this->sidebar($this->user(), 'plugins.example.items.index');
    $groups = $xpath->query('//aside[@id="admin-sidebar"]/nav/details[@data-wb-nav-group][summary/span[@class="wb-nav-group-label"]="Content"]');
    $this->assertSame(2, $groups->length);
    $this->assertNotContains('/synthetic-example/items', $this->paths($xpath, $groups->item(0)));
    $this->assertFalse($groups->item(0)->hasAttribute('open'));
    $this->assertSame(['/synthetic-example/items'], $this->paths($xpath, $groups->item(1)));
    $this->assertTrue($groups->item(1)->hasAttribute('open'));
  }
}

class SidebarGroupingUser extends CmsSqlTestUser
{
  protected $table = 'users';

  public function sites(): BelongsToMany
  {
    return $this->belongsToMany(Site::class, 'wbcms_site_user', 'user_id', 'site_id')->using(CmsSiteMembership::class)->withTimestamps();
  }
}

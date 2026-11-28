<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use WebBlocks\Cms\Http\Middleware\RedirectIfNotInstalled;
use WebBlocks\Cms\Models\IconCatalogItem;
use WebBlocks\Cms\Tests\CmsSqlTestUser;
use WebBlocks\Cms\Tests\TestCase;

class IconCatalogAdminTest extends TestCase
{
  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set('webblocks-cms.routes.admin', true);
  }

  protected function setUp(): void
  {
    parent::setUp();
    $this->withoutMiddleware(RedirectIfNotInstalled::class);
    if (! class_exists(User::class)) {
      class_alias(CmsSqlTestUser::class, User::class);
    }
    $actor = (new User)->setTable('users');
    $actor->forceFill(['name' => 'Synthetic operator', 'email' => 'icons@example.test', 'password' => 'unused', 'role' => 'super_admin', 'is_active' => true])->save();
    $this->actingAs($this->cmsActor($actor));
  }

  #[Test]
  public function the_empty_catalog_renders_without_retired_json_columns(): void
  {
    $this->assertFalse(Schema::hasColumn('wbcms_icon_catalog_items', 'categories'));
    $this->assertFalse(Schema::hasColumn('wbcms_icon_catalog_items', 'contexts'));

    $this->get(route('admin.system.icons.index'))
      ->assertOk()
      ->assertViewHas('tags', [])
      ->assertViewHas('totalCount', 0);
  }

  #[Test]
  public function category_and_context_filters_use_relational_values_across_the_catalog(): void
  {
    $rocket = IconCatalogItem::create([
      'source' => 'synthetic', 'slug' => 'rocket', 'label' => 'Rocket',
      'categories' => ['space', 'shared-tag'], 'contexts' => ['navigation', 'shared-tag'],
      'is_active' => true,
    ]);
    IconCatalogItem::create([
      'source' => 'synthetic', 'slug' => 'file-text', 'label' => 'File Text',
      'categories' => ['documents'], 'contexts' => ['content'], 'is_active' => false,
    ]);
    $tags = ['content' => 'Content', 'documents' => 'Documents', 'navigation' => 'Navigation', 'shared-tag' => 'Shared Tag', 'space' => 'Space'];

    $this->get(route('admin.system.icons.index'))
      ->assertOk()
      ->assertViewHas('tags', $tags)
      ->assertViewHas('totalCount', 2);

    foreach (['space', 'navigation'] as $tag) {
      $this->get(route('admin.system.icons.index', ['tag' => $tag]))
        ->assertOk()
        ->assertViewHas('tags', $tags)
        ->assertViewHas('icons', fn ($icons) => $icons->pluck('id')->all() === [$rocket->id])
        ->assertSee('wb-icon-rocket');
    }
  }
}

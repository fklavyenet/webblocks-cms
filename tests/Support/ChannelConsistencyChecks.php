<?php

namespace WebBlocks\Cms\Tests\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Models\NavigationItem;
use WebBlocks\Cms\Models\NavigationItemTranslation;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageRevision;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenIssuer;
use WebBlocks\Cms\Support\InternalContentApi\InternalContentPlanService;
use WebBlocks\Cms\Support\SharedSlots\SharedSlotRevisionManager;
use WebBlocks\Cms\Support\SharedSlots\SharedSlotSourcePageManager;

/** Runs in RemoteMcpTest so every comparison uses its real session, bearer and OAuth fixtures. */
trait ChannelConsistencyChecks
{
  public static function contentChannels(): array
  {
    return [['panel'], ['api'], ['mcp']];
  }

  #[DataProvider('contentChannels')]
  public function test_content_channels_record_the_same_draft_edit_without_changing_published_content(string $channel): void
  {
    [$page, $source] = $this->pageFixture();
    $actor = $this->operator();
    $type = BlockType::firstOrCreate(['slug' => 'hero'], ['name' => 'Hero', 'source_type' => 'static', 'status' => 'published']);
    $source->update(['block_type_id' => $type->id]);
    $source->textTranslations()->whereHas('locale', fn ($query) => $query->where('code', 'en'))
      ->update(['subtitle' => 'Keep subtitle', 'content' => 'Keep body']);
    $media = Media::create(['title' => 'Synthetic image', 'disk' => 'public', 'path' => 'synthetic.png', 'original_name' => 'synthetic.png', 'filename' => 'synthetic.png', 'kind' => 'image', 'mime_type' => 'image/png', 'size' => 1]);
    $source->update(['media_id' => $media->id]);
    $draft = app(InternalContentPlanService::class)->prepareAuthoringDraft($page, $actor, ['main']);
    $block = $draft->blocks()->where('revision_key', $source->revision_key)->sole();
    $before = $draft->fresh()->updated_at;
    $count = $draft->revisions()->count();
    $this->travel(2)->minutes();
    $this->editChannelBlock($channel, $actor, $page, $source, $block, 'Same edited title');

    $this->assertSame('Same edited title', $block->fresh()->textTranslations()->whereHas('locale', fn ($q) => $q->where('code', 'en'))->sole()->title);
    $this->assertSame('Keep subtitle', $block->fresh()->textTranslations()->whereHas('locale', fn ($q) => $q->where('code', 'en'))->sole()->subtitle);
    $this->assertSame('Keep body', $block->fresh()->textTranslations()->whereHas('locale', fn ($q) => $q->where('code', 'en'))->sole()->content);
    $this->assertSame($media->id, $block->fresh()->media_id);
    $this->assertSame('Türkçe başlık', $block->fresh()->textTranslations()->whereHas('locale', fn ($q) => $q->where('code', 'tr'))->sole()->title);
    $this->assertSame('English heading', $source->fresh()->textTranslations()->whereHas('locale', fn ($q) => $q->where('code', 'en'))->sole()->title);
    $this->assertTrue($draft->fresh()->updated_at->greaterThan($before));
    $this->assertSame($actor->id, $draft->fresh()->updated_by_user_id);
    $this->assertGreaterThan($count, $draft->revisions()->count());
    $latest = $draft->revisions()->latest('id')->firstOrFail();
    $this->assertSame($actor->id, $latest->created_by_user_id);
    $this->assertSame(match ($channel) {
    'api' => 'internal-content-api', 'mcp' => 'mcp', default => 'admin'
    }, $latest->source);
    $this->assertStringContainsString('Same edited title', json_encode($latest->snapshot));
    $this->assertSame('draft', $draft->fresh()->status);
    $this->assertSame('published', $page->fresh()->status);
  }

  #[DataProvider('contentChannels')]
  public function test_content_channels_roll_back_the_edit_when_revision_capture_fails(string $channel): void
  {
    [$page, $source] = $this->pageFixture();
    $actor = $this->operator();
    $type = BlockType::firstOrCreate(['slug' => 'hero'], ['name' => 'Hero', 'source_type' => 'static', 'status' => 'published']);
    $source->update(['block_type_id' => $type->id]);
    $draft = app(InternalContentPlanService::class)->prepareAuthoringDraft($page, $actor, ['main']);
    $block = $draft->blocks()->where('revision_key', $source->revision_key)->sole();
    $updatedAt = $draft->fresh()->updated_at->toISOString();
    $revisions = $draft->revisions()->count();
    $events = DB::table('wbcms_revision_capture_events')->count();
    $this->travel(2)->minutes();
    PageRevision::creating(function (): void {
      throw new RuntimeException('Synthetic revision failure');
    });
    $this->editChannelBlock($channel, $actor, $page, $source, $block, 'Must roll back', fails: true);
    $this->assertSame('English heading', $block->fresh()->textTranslations()->whereHas('locale', fn ($q) => $q->where('code', 'en'))->sole()->title);
    $this->assertSame($updatedAt, $draft->fresh()->updated_at->toISOString());
    $this->assertSame($revisions, $draft->revisions()->count());
    $this->assertSame($events, DB::table('wbcms_revision_capture_events')->count());
  }

  private function editChannelBlock(string $channel, User $actor, Page $page, Block $source, Block $block, string $title, bool $fails = false): void
  {
    if ($channel === 'mcp') {
      $token = $this->connect($actor, $page->site_id, scope: 'pages:read pages:read-content pages:write-content-draft');
      $ref = ['page_id' => $page->id, 'locale' => 'en'];
      $version = $this->tool('get_page_content', $ref, $token)->json('result.structuredContent.version');
      $response = $this->tool('update_draft_block', $ref + ['block_id' => $source->id, 'version' => $version, 'text' => ['title' => $title]], $token, status: $fails ? 500 : 200);
      if (! $fails) {
        $response->assertJsonPath('result.structuredContent.draft_id', $block->page_id);
      }
    } elseif ($channel === 'api') {
      $auth = $this->channelBearer($actor, $page->site_id, ['content.apply']);
      $this->patchJson(self::ORIGIN.'/webadmin/api/blocks/'.$block->id, ['locale' => 'en', 'translations' => ['title' => $title]], $auth)->assertStatus($fails ? 500 : 200);
    } else {
      $copy = $block->textTranslations()->whereHas('locale', fn ($q) => $q->where('code', 'en'))->sole();
      $response = $this->actingAs($actor)->put(self::ORIGIN.'/webadmin/blocks/'.$block->id, [
        'page_id' => $block->page_id, 'slot_type_id' => $block->slot_type_id, 'block_type_id' => $block->block_type_id,
        'sort_order' => $block->sort_order, 'status' => $block->status, 'title' => $title, 'subtitle' => $copy->subtitle, 'content' => $copy->content,
        'locale' => 'en', 'media_id' => $block->media_id,
      ]);
      if ($fails) {
        $response->assertStatus(500);
      } else {
        $response->assertRedirect()->assertSessionHasNoErrors();
      }
    }
  }

  private function channelBearer(User $actor, int $site, array $capabilities): array
  {
    $token = app(CmsApiTokenIssuer::class)->issue('Channel comparison', $actor, $capabilities, 'personal', [$site])->plainToken;

    return ['Authorization' => 'Bearer '.$token];
  }

  public function test_panel_and_api_reject_unsafe_navigation_urls_on_create_and_update(): void
  {
    [$page] = $this->pageFixture();
    $actor = $this->operator();
    $auth = $this->channelBearer($actor, $page->site_id, ['navigation.write']);
    $base = ['site_id' => $page->site_id, 'menu_key' => 'primary', 'title' => 'Safe link', 'link_type' => 'custom_url', 'visibility' => 'visible'];
    $item = NavigationItem::create($base + ['url' => '/safe', 'position' => 1]);
    foreach (['javascript:alert(1)', 'data:text/html,test', 'vbscript:msgbox(1)', '//outside.example.test/path', '/\\outside.example.test', "/bad\npath"] as $url) {
      $this->actingAs($actor)->post(self::ORIGIN.'/webadmin/navigation', $base + ['url' => $url])->assertRedirect()->assertSessionHasErrors('url');
      $this->postJson(self::ORIGIN.'/webadmin/api/navigation-menus/primary/items', $base + ['url' => $url], $auth)->assertUnprocessable();
      $this->actingAs($actor)->put(self::ORIGIN.'/webadmin/navigation/'.$item->id, $base + ['url' => $url])->assertRedirect()->assertSessionHasErrors('url');
      $this->patchJson(self::ORIGIN.'/webadmin/api/navigation-menus/primary/items/'.$item->id, ['url' => $url], $auth)->assertUnprocessable();
      $this->assertSame('/safe', $item->fresh()->url);
      $this->assertDatabaseCount('wbcms_navigation_items', 1);
    }
    $legacy = NavigationItem::create($base + ['url' => 'javascript:legacy()', 'position' => 2]);
    $this->assertNull($legacy->resolvedUrl());
    $this->assertSame('javascript:legacy()', $legacy->fresh()->url);
    foreach (['/docs/start?from=menu#intro', 'https://example.test/guide', 'http://example.test/guide'] as $url) {
      $this->actingAs($actor)->put(self::ORIGIN.'/webadmin/navigation/'.$item->id, $base + ['url' => $url])->assertRedirect()->assertSessionHasNoErrors();
      $this->assertSame($url, $item->fresh()->url);
      $this->patchJson(self::ORIGIN.'/webadmin/api/navigation-menus/primary/items/'.$item->id, ['url' => $url], $auth)->assertOk();
      $this->assertSame($url, $item->fresh()->url);
    }
  }

  public function test_panel_and_api_validate_the_whole_navigation_subtree_on_moves(): void
  {
    [$page] = $this->pageFixture();
    $actor = $this->operator();
    $auth = $this->channelBearer($actor, $page->site_id, ['navigation.write']);
    $base = ['site_id' => $page->site_id, 'menu_key' => 'primary', 'link_type' => 'group', 'visibility' => 'visible', 'position' => 1];
    $root = NavigationItem::create($base + ['title' => 'Root']);
    $target = NavigationItem::create($base + ['title' => 'Target', 'parent_id' => $root->id]);
    $moving = NavigationItem::create($base + ['title' => 'Moving']);
    $child = NavigationItem::create($base + ['title' => 'Child', 'parent_id' => $moving->id]);
    $this->actingAs($actor)->put(self::ORIGIN.'/webadmin/navigation/'.$moving->id, $base + ['title' => 'Moving', 'parent_id' => $target->id])
      ->assertRedirect()->assertSessionHasErrors('parent_id');
    $this->patchJson(self::ORIGIN.'/webadmin/api/navigation-menus/primary/items/'.$moving->id, ['parent_id' => $target->id], $auth)->assertUnprocessable();
    $this->assertNull($moving->fresh()->parent_id);
    $this->assertSame($moving->id, $child->fresh()->parent_id);
    $this->actingAs($actor)->put(self::ORIGIN.'/webadmin/navigation/'.$moving->id, $base + ['title' => 'Moving', 'parent_id' => $root->id])
      ->assertRedirect()->assertSessionHasNoErrors();
    $this->assertSame($root->id, $moving->fresh()->parent_id);
    $this->patchJson(self::ORIGIN.'/webadmin/api/navigation-menus/primary/items/'.$moving->id, ['parent_id' => null], $auth)->assertOk();
    $this->patchJson(self::ORIGIN.'/webadmin/api/navigation-menus/primary/items/'.$moving->id, ['parent_id' => $root->id], $auth)->assertOk();
    $this->assertSame($root->id, $moving->fresh()->parent_id);
  }

  public static function panelApiChannels(): array
  {
    return [['panel'], ['api']];
  }

  #[DataProvider('panelApiChannels')]
  public function test_navigation_translation_failure_rolls_back_shared_fields(string $channel): void
  {
    [$page] = $this->pageFixture();
    $actor = $this->operator();
    $base = ['site_id' => $page->site_id, 'menu_key' => 'primary', 'title' => 'Original', 'link_type' => 'custom_url', 'url' => '/original', 'visibility' => 'visible', 'position' => 1];
    $item = NavigationItem::create($base);
    NavigationItemTranslation::creating(function (): void {
      throw new RuntimeException('Synthetic translation failure');
    });
    if ($channel === 'panel') {
      $this->actingAs($actor)->put(self::ORIGIN.'/webadmin/navigation/'.$item->id, array_replace($base, ['locale' => 'tr', 'title' => 'Yeni başlık', 'visibility' => 'hidden']))->assertStatus(500);
    } else {
      $this->patchJson(self::ORIGIN.'/webadmin/api/navigation-menus/primary/items/'.$item->id,
        ['locale' => 'tr', 'label' => 'Yeni başlık', 'visibility' => 'hidden'], $this->channelBearer($actor, $page->site_id, ['navigation.write']))->assertStatus(500);
    }
    $this->assertSame('visible', $item->fresh()->visibility);
    $this->assertSame('Original', $item->fresh()->title);
    $this->assertSame(0, $item->translations()->count());
  }

  #[DataProvider('panelApiChannels')]
  public function test_panel_and_api_shared_slot_edits_record_shared_revisions(string $channel): void
  {
    [$page] = $this->pageFixture();
    $actor = $this->operator();
    $shared = SharedSlot::create(['site_id' => $page->site_id, 'name' => 'Shared footer', 'handle' => 'shared-footer', 'slot_name' => 'footer', 'is_active' => true]);
    $sources = app(SharedSlotSourcePageManager::class);
    $owner = $sources->ensureFor($shared);
    $type = BlockType::firstOrCreate(['slug' => 'plain_text'], ['name' => 'Plain Text', 'source_type' => 'static', 'status' => 'published']);
    $block = $owner->blocks()->create(['block_type_id' => $type->id, 'type' => 'plain_text', 'slot_type_id' => $owner->slots()->sole()->slot_type_id, 'status' => 'published']);
    $block->textTranslations()->create(['locale_id' => $page->defaultTranslation()->locale_id, 'content' => 'Original shared text']);
    $sources->rebuildAssignments($shared);
    app(SharedSlotRevisionManager::class)->capture($shared, $actor);
    $before = $shared->fresh()->updated_at;
    $count = $shared->revisions()->count();
    $pageCount = PageRevision::count();
    $this->travel(2)->minutes();
    $auth = $this->channelBearer($actor, $page->site_id, ['content.apply', 'shared-slots.write']);
    if ($channel === 'api') {
      $this->patchJson(self::ORIGIN.'/webadmin/api/blocks/'.$block->id, ['locale' => 'en', 'translations' => ['content' => 'Updated shared text']], $auth)->assertOk();
    } else {
      $this->actingAs($actor)->put(self::ORIGIN.'/webadmin/blocks/'.$block->id, [
        'page_id' => $owner->id, 'block_type_id' => $type->id, 'slot_type_id' => $block->slot_type_id,
        'locale' => 'en', 'text' => 'Updated shared text', 'status' => 'published', 'sort_order' => 0,
      ])->assertRedirect()->assertSessionHasNoErrors();
    }
    $this->assertGreaterThan($count, $shared->revisions()->count());
    $this->assertTrue($shared->fresh()->updated_at->greaterThan($before));
    $this->assertSame($pageCount, PageRevision::count());
    $this->assertStringContainsString('Updated shared text', json_encode($shared->revisions()->latest('id')->firstOrFail()->snapshot));
    $this->assertSame($channel === 'api' ? 'internal-content-api' : 'admin', $shared->revisions()->latest('id')->firstOrFail()->source);
  }
}

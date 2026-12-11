<?php

namespace WebBlocks\Cms\Tests\Support;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageRevision;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Models\SharedSlotRevision;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\Catalog\CoreLayoutCatalogSyncer;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenIssuer;
use WebBlocks\Cms\Support\Pages\PageRevisionManager;
use WebBlocks\Cms\Support\Revisions\SnapshotContent;
use WebBlocks\Cms\Support\SharedSlots\SharedSlotRevisionManager;
use WebBlocks\Cms\Support\SharedSlots\SharedSlotSourcePageManager;

/** Real session, bearer and OAuth comparisons run in RemoteMcpTest. */
trait OperationChannelChecks
{
  private function operationBearer(User $actor, int $site, array $caps, bool $system = false): array
  {
    return ['Authorization' => 'Bearer '.app(CmsApiTokenIssuer::class)->issue('Operation comparison', $actor, $caps, $system ? 'system' : 'personal', $system ? null : [$site])->plainToken];
  }

  public static function operationWrites(): array
  {
    $cases = [];
    foreach (['shared-create', 'shared-publish', 'sync', 'source', 'layout', 'translation', 'asset'] as $kind) {
      foreach (['panel', 'api'] as $channel) {
        foreach ([false, true] as $fails) {
          $cases[$kind.'-'.$channel.($fails ? '-rollback' : '')] = [$kind, $channel, $fails];
        }
      }
    }

    return $cases;
  }

  #[DataProvider('operationWrites')]
  public function test_operation_writes_share_owner_revision_and_rollback(string $kind, string $channel, bool $fails): void
  {
    [$page] = $this->pageFixture();
    app(CoreLayoutCatalogSyncer::class)->sync();
    $actor = $this->operator();
    $previous = $this->operator();
    $page->update(['status' => Page::STATUS_DRAFT, 'updated_by_user_id' => $previous->id]);
    $shared = null;
    $target = $page;
    $text = BlockType::firstOrCreate(['slug' => 'text'], ['name' => 'Text', 'source_type' => 'static', 'status' => 'published']);
    if (str_starts_with($kind, 'shared-')) {
      $shared = SharedSlot::create(['site_id' => $page->site_id, 'name' => 'Synthetic shared', 'handle' => 'synthetic-shared', 'slot_name' => 'main', 'is_active' => true, 'updated_by_user_id' => $previous->id]);
      $target = app(SharedSlotSourcePageManager::class)->ensureFor($shared);
      if ($kind === 'shared-publish') {
        $block = $target->blocks()->create(['type' => 'text', 'block_type_id' => $text->id, 'slot_type_id' => $target->slots()->sole()->slot_type_id, 'status' => 'draft']);
        $block->textTranslations()->create(['locale_id' => $page->defaultTranslation()->locale_id, 'content' => 'Synthetic block']);
        app(SharedSlotSourcePageManager::class)->rebuildAssignments($shared);
      }
      app(SharedSlotRevisionManager::class)->capture($shared, $previous, 'initial');
    } else {
      if ($kind === 'source') {
        $slot = $page->slots()->create(['slot_type_id' => SlotType::where('slug', 'footer')->sole()->id, 'source_type' => 'page']);
      }
      app(PageRevisionManager::class)->capture($page, $previous, 'Initial');
    }
    $owner = $shared ?? $page;
    $before = $owner->fresh()->getAttributes();
    $targetBefore = $target->fresh()->getAttributes();
    $snapshot = SnapshotContent::hash(app(PageRevisionManager::class)->snapshotForInspection($target->fresh()));
    $count = $owner->revisions()->count();
    $this->travel(2)->minutes();
    if ($fails) {
      ($shared ? SharedSlotRevision::class : PageRevision::class)::creating(fn () => throw new RuntimeException('Synthetic revision failure'));
    }
    $auth = $this->operationBearer($actor, $page->site_id, ['content.apply', 'shared-slots.write', 'content.publish', 'page-assets.write'], $kind === 'asset');
    if ($channel === 'panel') {
      $this->actingAs($actor);
      $response = match ($kind) {
        'shared-create' => $this->post('/webadmin/blocks', ['page_id' => $target->id, 'slot_type_id' => $target->slots()->sole()->slot_type_id, 'block_type_id' => $text->id, 'sort_order' => 1, 'status' => 'draft', 'text' => 'Synthetic block', 'content' => 'Synthetic block']),
        'shared-publish' => $this->patch('/webadmin/blocks/'.$block->id.'/status', ['status' => 'published']),
        'sync' => $this->post('/webadmin/pages/'.$page->id.'/sync-layout-slots'),
        'source' => $this->put('/webadmin/pages/'.$page->id.'/slots/'.$slot->id.'/source', ['source_type' => 'disabled']),
        'layout' => $this->put('/webadmin/pages/'.$page->id, ['site_id' => $page->site_id, 'title' => $page->title, 'slug' => $page->slug, 'public_shell' => 'docs']),
        'translation' => $this->put('/webadmin/pages/'.$page->id.'/translations/'.$page->defaultTranslation()->id, ['name' => 'Edited title', 'slug' => $page->defaultTranslation()->slug, 'path' => $page->defaultTranslation()->path]),
        'asset' => $this->post('/webadmin/pages/'.$page->id.'/assets/js', ['path' => '/site/synthetic.js']),
      };
    } else {
      $response = match ($kind) {
        'shared-create' => $this->postJson('/webadmin/api/shared-slots/'.$shared->id.'/blocks', ['type' => 'text', 'locale' => 'en', 'translations' => ['content' => 'Synthetic block']], $auth),
        'shared-publish' => $this->postJson('/webadmin/api/shared-slots/'.$shared->id.'/publish-blocks', [], $auth),
        'sync' => $this->postJson('/webadmin/api/pages/'.$page->id.'/sync-layout-slots', [], $auth),
        'source' => $this->putJson('/webadmin/api/pages/'.$page->id.'/slots/footer/source', ['source_type' => 'disabled'], $auth),
        'layout' => $this->patchJson('/webadmin/api/pages/'.$page->id.'/layout', ['layout' => 'docs'], $auth),
        'translation' => $this->patchJson('/webadmin/api/pages/'.$page->id.'/translations/'.$page->defaultTranslation()->id, ['name' => 'Edited title'], $auth),
        'asset' => $this->postJson('/webadmin/api/pages/'.$page->id.'/assets/js', ['path' => '/site/synthetic.js'], $auth),
      };
    }
    $response->assertStatus($fails ? 500 : ($channel === 'panel' ? 302 : (in_array($kind, ['shared-create', 'asset']) ? 201 : 200)));
    if ($fails) {
      $this->assertSame($before, $owner->fresh()->getAttributes());
      $this->assertSame($targetBefore, $target->fresh()->getAttributes());
      $this->assertSame($snapshot, SnapshotContent::hash(app(PageRevisionManager::class)->snapshotForInspection($target->fresh())));
      $this->assertSame($count, $owner->revisions()->count());
    } else {
      $expectedActor = $kind === 'asset' && $channel === 'api' ? null : $actor->id;
      $this->assertSame($expectedActor, $owner->fresh()->updated_by_user_id);
      $this->assertGreaterThan($before['updated_at'], $owner->fresh()->getRawOriginal('updated_at'));
      $this->assertSame($count + 1, $owner->revisions()->count());
      $revision = $owner->revisions()->latest('id')->firstOrFail();
      $this->assertSame($expectedActor, $revision->created_by_user_id);
      $this->assertSame($channel === 'api' ? 'internal-content-api' : 'admin', $revision->source);
      $this->assertNotSame($snapshot, SnapshotContent::hash(app(PageRevisionManager::class)->snapshotForInspection($target->fresh())));
    }
  }

  public static function operationMediaChannels(): array
  {
    return [['panel'], ['api'], ['mcp'], ['system']];
  }

  #[DataProvider('operationMediaChannels')]
  public function test_operation_media_uploads_keep_owner_and_immediate_read_access(string $channel): void
  {
    Storage::fake('public');
    [$page] = $this->pageFixture();
    $actor = $this->cmsActor((new User)->forceFill(['role' => 'editor', 'is_active' => true]), [$page->site_id]);
    $file = UploadedFile::fake()->image('synthetic.png', 16, 12);
    $metadata = ['title' => 'Synthetic', 'alt_text' => 'Synthetic square', 'caption' => 'Independent caption'];
    $auth = $this->operationBearer($actor, $page->site_id, ['media.upload', 'media.read'], $channel === 'system');
    if ($channel === 'panel') {
      $this->actingAs($actor)->post('/webadmin/media', ['file' => $file] + $metadata)->assertRedirect()->assertSessionHasNoErrors();
    } elseif ($channel === 'mcp') {
      $token = $this->connect($actor, $page->site_id, 'pages:read media:upload media:read');
      $this->tool('upload_media', ['filename' => 'synthetic.png', 'content_base64' => base64_encode($file->get())] + $metadata, $token)->assertJsonMissingPath('result.structuredContent.code');
    } else {
      // Even an ambient session must not turn a system token into a personal actor.
      if ($channel === 'system') {
        $this->actingAs($this->operator());
      }
      $this->post('/webadmin/api/media', ['file' => $file] + $metadata, $auth + ['Accept' => 'application/json'])->assertCreated();
    }
    $media = Media::sole();
    $this->assertSame($channel === 'system' ? null : $actor->id, $media->uploaded_by);
    $this->assertSame($metadata['alt_text'], $media->alt_text);
    $this->assertSame($metadata['caption'], $media->caption);
    $this->getJson('/webadmin/api/media/'.$media->id, $auth)->assertOk();
    $this->assertSame($file->get(), Storage::disk('public')->get($media->path));
  }

  #[DataProvider('managementChannels')]
  public function test_operation_remote_media_keeps_the_same_personal_owner(string $channel): void
  {
    Storage::fake('public');
    [$page] = $this->pageFixture();
    $actor = $this->cmsActor((new User)->forceFill(['role' => 'editor', 'is_active' => true]), [$page->site_id]);
    $bytes = UploadedFile::fake()->image('remote.png')->get();
    Http::preventStrayRequests();
    Http::fake(['https://93.184.216.34/remote.png' => Http::response($bytes, 200, ['Content-Type' => 'image/png'])]);
    $input = ['source_url' => 'https://93.184.216.34/remote.png', 'title' => 'Synthetic remote'];
    $auth = $this->operationBearer($actor, $page->site_id, ['media.upload', 'media.read']);
    if ($channel === 'panel') {
      $this->actingAs($actor)->post('/webadmin/media/fetch', $input)->assertRedirect()->assertSessionHasNoErrors();
    } else {
      $this->postJson('/webadmin/api/media/fetch', $input, $auth)->assertCreated();
    }
    $media = Media::sole();
    $this->assertSame($actor->id, $media->uploaded_by);
    $this->getJson('/webadmin/api/media/'.$media->id, $auth)->assertOk();
    $this->assertSame($bytes, Storage::disk('public')->get($media->path));
  }

  #[DataProvider('managementChannels')]
  public function test_operation_asset_validation_matches_across_channels(string $channel): void
  {
    [$page] = $this->pageFixture();
    $actor = $this->operator();
    $page->update(['status' => Page::STATUS_DRAFT]);
    $auth = $this->operationBearer($actor, $page->site_id, ['page-assets.write'], true);
    foreach ([['sort_order', -5], ['sort_order', 'bad'], ['is_defer', 'not-a-boolean'], ['path', null], ['path', ['/site/wrong.js']], ['path', '/site/'.str_repeat('a', 2050).'.js']] as [$field, $value]) {
      $input = [$field => $value] + ['path' => '/site/synthetic.js'];
      if ($channel === 'panel') {
        $this->actingAs($actor)->post('/webadmin/pages/'.$page->id.'/assets/js', $input)->assertRedirect()->assertSessionHasErrors($field);
      } else {
        $this->postJson('/webadmin/api/pages/'.$page->id.'/assets/js', $input, $auth)->assertUnprocessable()->assertJsonPath('code', 'invalid_page_asset');
      }
    }
    $this->assertSame(0, $page->pageAssets()->count());
  }

  public function test_operation_asset_patch_preserves_omitted_flags_and_type_while_panel_keeps_full_form_defaults(): void
  {
    [$page] = $this->pageFixture();
    $page->update(['status' => Page::STATUS_DRAFT]);
    $actor = $this->operator();
    $auth = $this->operationBearer($actor, $page->site_id, ['page-assets.write'], true);
    $asset = $page->pageAssets()->create(['type' => 'js', 'path' => '/site/first.js', 'is_enabled' => false, 'is_defer' => false, 'is_async' => true, 'is_module' => true, 'sort_order' => 7]);
    $this->patchJson('/webadmin/api/pages/'.$page->id.'/assets/'.$asset->id, ['path' => '/site/second.js'], $auth)->assertOk();
    $this->assertSame([false, false, true, true, 7], array_values($asset->fresh()->only(['is_enabled', 'is_defer', 'is_async', 'is_module', 'sort_order'])));
    $this->patchJson('/webadmin/api/pages/'.$page->id.'/assets/'.$asset->id, ['path' => null], $auth)->assertUnprocessable();
    $this->actingAs($actor)->put('/webadmin/pages/'.$page->id.'/assets/'.$asset->id, ['path' => '/site/third.js'])->assertRedirect()->assertSessionHasNoErrors();
    $this->assertSame([true, true, false, false, 0], array_values($asset->fresh()->only(['is_enabled', 'is_defer', 'is_async', 'is_module', 'sort_order'])));
    $this->postJson('/webadmin/api/pages/'.$page->id.'/assets/js', ['path' => '/site/no.js'], $this->operationBearer($actor, $page->site_id, ['page-assets.write']))->assertForbidden();
  }

  #[DataProvider('managementChannels')]
  public function test_operation_slot_sync_noop_does_not_change_owner_or_revision(string $channel): void
  {
    [$page] = $this->pageFixture();
    $page->update(['status' => Page::STATUS_DRAFT]);
    app(CoreLayoutCatalogSyncer::class)->sync();
    $actor = $this->operator();
    $auth = $this->operationBearer($actor, $page->site_id, ['content.apply']);
    $this->postJson('/webadmin/api/pages/'.$page->id.'/sync-layout-slots', [], $auth)->assertOk();
    $before = $page->fresh()->getAttributes();
    $count = $page->revisions()->count();
    $this->travel(2)->minutes();
    if ($channel === 'panel') {
      $this->actingAs($actor)->post('/webadmin/pages/'.$page->id.'/sync-layout-slots')->assertRedirect()->assertSessionHasNoErrors();
    } else {
      $this->postJson('/webadmin/api/pages/'.$page->id.'/sync-layout-slots', [], $auth)->assertOk()->assertJsonPath('added_count', 0);
    }
    $this->assertSame($before, $page->fresh()->getAttributes());
    $this->assertSame($count, $page->revisions()->count());
  }

  public static function operationPanelApiFailures(): array
  {
    return [['panel', false], ['panel', true], ['api', false], ['api', true]];
  }

  #[DataProvider('operationPanelApiFailures')]
  public function test_operation_shared_slot_binding_has_atomic_owner_and_revision(string $channel, bool $fails): void
  {
    [$page] = $this->pageFixture();
    $page->update(['status' => Page::STATUS_DRAFT]);
    app(CoreLayoutCatalogSyncer::class)->sync();
    $actor = $this->operator();
    $slot = $page->slots()->create(['slot_type_id' => SlotType::where('slug', 'footer')->sole()->id, 'source_type' => 'page']);
    $shared = SharedSlot::create(['site_id' => $page->site_id, 'name' => 'Synthetic footer', 'handle' => 'synthetic-footer', 'slot_name' => 'footer', 'is_active' => true]);
    app(PageRevisionManager::class)->capture($page, $actor, 'Initial');
    $count = $page->revisions()->count();
    if ($fails) {
      PageRevision::creating(fn () => throw new RuntimeException('Synthetic revision failure'));
    }
    $input = ['source_type' => 'shared_slot', 'shared_slot_id' => $shared->id];
    if ($channel === 'panel') {
      $response = $this->actingAs($actor)->put('/webadmin/pages/'.$page->id.'/slots/'.$slot->id.'/source', $input);
    } else {
      $response = $this->postJson('/webadmin/api/pages/'.$page->id.'/slots/footer/shared-slot', $input, $this->operationBearer($actor, $page->site_id, ['shared-slots.write']));
    }
    $response->assertStatus($fails ? 500 : ($channel === 'panel' ? 302 : 200));
    $this->assertSame($fails ? 'page' : 'shared_slot', $slot->fresh()->source_type);
    $this->assertSame($fails ? null : $shared->id, $slot->fresh()->shared_slot_id);
    $this->assertSame($fails ? null : $actor->id, $page->fresh()->updated_by_user_id);
    $this->assertSame($count + ($fails ? 0 : 1), $page->revisions()->count());
  }

  #[DataProvider('operationPanelApiFailures')]
  public function test_operation_translation_addition_keeps_owner_and_rolls_back_with_revision(string $channel, bool $fails): void
  {
    [$page] = $this->pageFixture();
    $page->update(['status' => Page::STATUS_DRAFT]);
    $translation = $page->translations()->whereHas('locale', fn ($query) => $query->where('code', 'tr'))->sole();
    $locale = $translation->locale;
    $translation->delete();
    $actor = $this->operator();
    app(PageRevisionManager::class)->capture($page, $actor, 'Initial');
    $count = $page->revisions()->count();
    if ($fails) {
      PageRevision::creating(fn () => throw new RuntimeException('Synthetic revision failure'));
    }
    $input = ['name' => 'Synthetic translation', 'slug' => 'synthetic-translation', 'path' => '/synthetic-translation'];
    if ($channel === 'panel') {
      $response = $this->actingAs($actor)->post('/webadmin/pages/'.$page->id.'/translations/'.$locale->id, $input);
    } else {
      $response = $this->postJson('/webadmin/api/pages/'.$page->id.'/translations/tr', $input, $this->operationBearer($actor, $page->site_id, ['content.apply']));
    }
    $response->assertStatus($fails ? 500 : ($channel === 'panel' ? 302 : 201));
    $this->assertSame(! $fails, $page->translations()->where('locale_id', $locale->id)->exists());
    $this->assertSame($fails ? null : $actor->id, $page->fresh()->updated_by_user_id);
    $this->assertSame($count + ($fails ? 0 : 1), $page->revisions()->count());
  }

  public static function operationFailures(): array
  {
    return [[false], [true]];
  }

  #[DataProvider('operationFailures')]
  public function test_operation_mcp_translation_uses_the_same_owner_and_atomic_revision(bool $fails): void
  {
    [$page] = $this->pageFixture();
    $page->update(['status' => Page::STATUS_DRAFT]);
    $actor = $this->operator();
    app(PageRevisionManager::class)->capture($page, $actor, 'Initial');
    $before = $page->fresh()->getAttributes();
    $count = $page->revisions()->count();
    $ref = ['page_id' => $page->id, 'locale' => 'en'];
    $token = $this->connect($actor, $page->site_id, 'pages:read pages:read-draft-translation pages:write-draft-translation');
    $version = $this->tool('get_draft_translation', $ref, $token)->json('result.structuredContent.version');
    if ($fails) {
      PageRevision::creating(fn () => throw new RuntimeException('Synthetic revision failure'));
    }
    $this->travel(2)->minutes();
    $this->tool('update_draft_translation', $ref + ['version' => $version, 'name' => 'Edited title'], $token, $fails ? 500 : 200);
    $this->assertSame($fails ? 'Home' : 'Edited title', $page->fresh()->defaultTranslation()->name);
    $this->assertSame($count + ($fails ? 0 : 1), $page->revisions()->count());
    if ($fails) {
      $this->assertSame($before, $page->fresh()->getAttributes());
    } else {
      $this->assertSame($actor->id, $page->fresh()->updated_by_user_id);
      $this->assertSame($actor->id, $page->revisions()->latest('id')->firstOrFail()->created_by_user_id);
      $this->assertSame('mcp', $page->revisions()->latest('id')->firstOrFail()->source);
    }
  }

  public static function operationSystemPageWrites(): array
  {
    return [['layout'], ['translation'], ['sync'], ['source']];
  }

  #[DataProvider('operationSystemPageWrites')]
  public function test_operation_system_writes_do_not_claim_an_ambient_session_actor(string $kind): void
  {
    [$page] = $this->pageFixture();
    $actor = $this->operator();
    $page->update(['status' => Page::STATUS_DRAFT, 'updated_by_user_id' => $actor->id]);
    app(CoreLayoutCatalogSyncer::class)->sync();
    if ($kind === 'source') {
      $page->slots()->create(['slot_type_id' => SlotType::where('slug', 'footer')->sole()->id, 'source_type' => 'page']);
    }
    $auth = $this->operationBearer($actor, $page->site_id, ['content.apply'], true);
    $this->actingAs($actor);
    $response = match ($kind) {
      'layout' => $this->patchJson('/webadmin/api/pages/'.$page->id.'/layout', ['layout' => 'docs'], $auth),
      'translation' => $this->patchJson('/webadmin/api/pages/'.$page->id.'/translations/'.$page->defaultTranslation()->id, ['name' => 'System title'], $auth),
      'sync' => $this->postJson('/webadmin/api/pages/'.$page->id.'/sync-layout-slots', [], $auth),
      'source' => $this->putJson('/webadmin/api/pages/'.$page->id.'/slots/footer/source', ['source_type' => 'disabled'], $auth),
    };
    $response->assertOk();
    $this->assertNull($page->fresh()->updated_by_user_id);
    $this->assertNull($page->revisions()->latest('id')->firstOrFail()->created_by_user_id);
  }

  public function test_operation_shared_slot_publish_noop_does_not_create_another_revision(): void
  {
    [$page] = $this->pageFixture();
    $actor = $this->operator();
    $shared = SharedSlot::create(['site_id' => $page->site_id, 'name' => 'Empty synthetic', 'handle' => 'empty-synthetic', 'slot_name' => 'main', 'is_active' => true]);
    $source = app(SharedSlotSourcePageManager::class)->ensureFor($shared);
    app(SharedSlotRevisionManager::class)->capture($shared, $actor, 'Initial');
    $count = $shared->revisions()->count();
    $before = $shared->fresh()->getAttributes();
    $sourceBefore = $source->fresh()->getAttributes();
    $this->travel(2)->minutes();
    $this->postJson('/webadmin/api/shared-slots/'.$shared->id.'/publish-blocks', [], $this->operationBearer($actor, $page->site_id, ['shared-slots.write', 'content.publish']))
      ->assertOk()->assertJsonPath('published_blocks_count', 0);
    $this->assertSame($count, $shared->revisions()->count());
    $this->assertSame($before, $shared->fresh()->getAttributes());
    $this->assertSame($sourceBefore, $source->fresh()->getAttributes());
  }
}

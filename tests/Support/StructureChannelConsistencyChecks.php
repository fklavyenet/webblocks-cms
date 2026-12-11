<?php

namespace WebBlocks\Cms\Tests\Support;

use PHPUnit\Framework\Attributes\DataProvider;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageRevision;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Models\SharedSlotRevision;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenIssuer;
use WebBlocks\Cms\Support\Pages\PageRevisionManager;
use WebBlocks\Cms\Support\SharedSlots\SharedSlotSourcePageManager;

/** Real session, bearer and OAuth comparisons run inside RemoteMcpTest. */
trait StructureChannelConsistencyChecks
{
    #[DataProvider('sharedMetadataChannels')]
    public function test_shared_slot_creation_records_the_same_personal_actor_and_complete_revision(string $channel): void
    {
        [$page] = $this->pageFixture();
        $actor = $this->operator();
        if ($channel === 'panel') {
            $this->actingAs($actor)->post('/webadmin/shared-slots', ['site_id' => $page->site_id, 'name' => 'Shared main', 'handle' => 'shared-main', 'slot_name' => 'main', 'is_active' => true])->assertRedirect()->assertSessionHasNoErrors();
        } else {
            $this->postJson('/webadmin/api/shared-slots', ['site_id' => $page->site_id, 'label' => 'Shared main', 'handle' => 'shared-main', 'slot' => 'main', 'locale' => 'en'], $this->lifecycleBearer($actor, $page->site_id, ['shared-slots.write']))->assertCreated();
        }
        $shared = SharedSlot::where('handle', 'shared-main')->sole();
        $this->assertSame($actor->id, $shared->created_by_user_id);
        $this->assertSame($actor->id, $shared->updated_by_user_id);
        $this->assertSame(1, $shared->revisions()->count());
        $this->assertSame($actor->id, $shared->revisions()->sole()->created_by_user_id);
        $this->assertNotNull(app(SharedSlotSourcePageManager::class)->findFor($shared));
    }

    public function test_api_link_alias_precedence_clear_and_unrelated_legacy_settings_are_preserved(): void
    {
        [$page, $block] = $this->pageFixture('button_link');
        $page->update(['status' => Page::STATUS_DRAFT]);
        $actor = $this->operator();
        $auth = $this->lifecycleBearer($actor, $page->site_id, ['content.apply']);
        $block->update(['settings' => ['url' => '/before', 'target' => '_blank']]);
        $this->patchJson('/webadmin/api/blocks/'.$block->id, ['url' => 'mailto:team@example.test', 'settings' => ['url' => '/other']], $auth)->assertOk();
        $this->assertSame('mailto:team@example.test', $block->fresh()->buttonLinkUrl());
        $this->assertSame('_blank', $block->fresh()->buttonLinkTarget());
        foreach (['url' => null, 'settings' => ['url' => null]] as $key => $value) {
            $block->update(['settings' => ['url' => '/before']]);
            $this->patchJson('/webadmin/api/blocks/'.$block->id, [$key => $value], $auth)->assertOk();
            $this->assertNull($block->fresh()->buttonLinkUrl());
        }
        $block->update(['settings' => ['url' => 'javascript:legacy()', 'target' => '_self']]);
        $this->patchJson('/webadmin/api/blocks/'.$block->id, ['settings' => ['target' => '_blank']], $auth)->assertOk();
        $this->assertSame('javascript:legacy()', $block->fresh()->setting('url'));
        $this->assertNull($block->fresh()->buttonLinkUrl());
    }

    public function test_shared_slot_layouts_preserve_existing_inactive_references_and_allow_explicit_clear(): void
    {
        [$page] = $this->pageFixture();
        $actor = $this->operator();
        $shared = SharedSlot::create(['site_id' => $page->site_id, 'name' => 'Shared main', 'handle' => 'shared-main', 'slot_name' => 'main', 'public_shell' => 'retired-layout', 'is_active' => true]);
        $auth = $this->lifecycleBearer($actor, $page->site_id, ['shared-slots.write']);
        $this->actingAs($actor)->put('/webadmin/shared-slots/'.$shared->id, ['site_id' => $page->site_id, 'name' => 'Panel rename', 'handle' => $shared->handle, 'slot_name' => 'main', 'public_shell' => 'retired-layout', 'is_active' => true])->assertRedirect()->assertSessionHasNoErrors();
        $this->patchJson('/webadmin/api/shared-slots/'.$shared->id, ['label' => 'API rename', 'layout' => 'retired-layout'], $auth)->assertOk();
        $this->assertSame('retired-layout', $shared->fresh()->public_shell);
        $this->patchJson('/webadmin/api/shared-slots/'.$shared->id, ['layout' => null], $auth)->assertOk();
        $this->assertNull($shared->fresh()->public_shell);
        $this->patchJson('/webadmin/api/shared-slots/'.$shared->id, ['public_shell' => null], $auth)->assertOk();
        $this->patchJson('/webadmin/api/shared-slots/'.$shared->id, ['layout' => 'retired-layout'], $auth)->assertUnprocessable();
        $this->assertNull($shared->fresh()->public_shell);
    }

    public static function sharedMetadataChannels(): array
    {
        return [['panel'], ['api']];
    }

    #[DataProvider('sharedMetadataChannels')]
    public function test_shared_metadata_revision_failure_rolls_back_owner_and_source_page(string $channel): void
    {
        [$page] = $this->pageFixture();
        $actor = $this->operator();
        $shared = SharedSlot::create(['site_id' => $page->site_id, 'name' => 'Original', 'handle' => 'shared-main', 'slot_name' => 'main', 'is_active' => true]);
        $source = app(SharedSlotSourcePageManager::class)->ensureFor($shared);
        $before = $shared->fresh()->getAttributes();
        $sourceBefore = $source->fresh()->getAttributes();
        $this->travel(2)->minutes();
        SharedSlotRevision::creating(fn () => throw new \RuntimeException('Synthetic revision failure'));
        if ($channel === 'panel') {
            $this->actingAs($actor)->put('/webadmin/shared-slots/'.$shared->id, ['site_id' => $page->site_id, 'name' => 'Changed', 'handle' => $shared->handle, 'slot_name' => 'main', 'is_active' => true])->assertStatus(500);
        } else {
            $this->patchJson('/webadmin/api/shared-slots/'.$shared->id, ['label' => 'Changed'], $this->lifecycleBearer($actor, $page->site_id, ['shared-slots.write']))->assertStatus(500);
        }
        $this->assertSame($before, $shared->fresh()->getAttributes());
        $this->assertSame($sourceBefore, $source->fresh()->getAttributes());
        $this->assertSame(0, $shared->revisions()->count());
    }

    private function lifecycleBearer($actor, int $site, array $caps, bool $system = false): array
    {
        $token = app(CmsApiTokenIssuer::class)->issue('Local audit', $actor, $caps, $system ? 'system' : 'personal', $system ? null : [$site])->plainToken;

        return ['Authorization' => 'Bearer '.$token];
    }

    public static function structureReorderChannels(): array
    {
        return [['panel', false], ['api', false], ['mcp', false], ['panel-move', false], ['panel', true], ['api', true], ['mcp', true], ['panel-move', true]];
    }

    #[DataProvider('structureReorderChannels')]
    public function test_structure_channels_update_the_same_owner_metadata_and_revision(string $channel, bool $fails): void
    {
        [$page, $first] = $this->pageFixture();
        $actor = $this->operator();
        $page->update(['status' => Page::STATUS_DRAFT]);
        $type = BlockType::firstOrCreate(['slug' => 'hero'], ['name' => 'Hero', 'source_type' => 'static', 'status' => 'published']);
        $first->update(['block_type_id' => $type->id]);
        $second = Block::create(['page_id' => $page->id, 'block_type_id' => $type->id, 'type' => 'hero', 'slot_type_id' => $first->slot_type_id, 'status' => 'draft', 'sort_order' => 1]);
        app(PageRevisionManager::class)->capture($page, $actor);
        $count = $page->revisions()->count();
        $before = $page->fresh()->updated_at->toISOString();
        $this->travel(2)->minutes();
        $order = [$second->id, $first->id];
        if ($fails) {
            PageRevision::creating(fn () => throw new \RuntimeException('Synthetic revision failure'));
        }
        if ($channel === 'mcp') {
            $token = $this->connect($actor, $page->site_id, 'pages:read pages:write-draft-structure pages:read-draft-structure');
            $ref = ['page_id' => $page->id, 'locale' => 'en'];
            $version = $this->tool('get_draft_structure', $ref, $token)->json('result.structuredContent.version');
            $this->tool('edit_draft_structure', $ref + ['version' => $version, 'operation' => 'reorder', 'slot' => 'main', 'block_ids' => $order], $token, $fails ? 500 : 200)->assertStatus($fails ? 500 : 200);
        } elseif ($channel === 'api') {
            $this->patchJson('/webadmin/api/pages/'.$page->id.'/slots/main/blocks/reorder', ['blocks' => $order], $this->lifecycleBearer($actor, $page->site_id, ['content.apply']))->assertStatus($fails ? 500 : 200);
        } elseif ($channel === 'panel-move') {
            $this->actingAs($actor)->post('/webadmin/blocks/'.$second->id.'/move-up')->assertStatus($fails ? 500 : 302);
        } else {
            $this->actingAs($actor)->postJson('/webadmin/pages/'.$page->id.'/slots/'.$page->slots()->sole()->id.'/blocks/reorder', ['blocks' => $order])->assertStatus($fails ? 500 : 200);
        }
        if ($fails) {
            $this->assertSame([$first->id, $second->id], $page->blocks()->orderBy('sort_order')->orderBy('id')->pluck('id')->all());
            $this->assertSame($count, $page->revisions()->count());
            $this->assertSame($before, $page->fresh()->updated_at->toISOString());
            $this->assertNull($page->fresh()->updated_by_user_id);

            return;
        }
        $this->assertSame($order, $page->blocks()->orderBy('sort_order')->orderBy('id')->pluck('id')->all());
        $this->assertGreaterThan($count, $page->revisions()->count());
        $this->assertNotSame($before, $page->fresh()->updated_at->toISOString());
        $this->assertSame($actor->id, $page->fresh()->updated_by_user_id);
        $this->assertSame($actor->id, $page->revisions()->latest('id')->firstOrFail()->created_by_user_id);
    }

    public function test_panel_and_api_shared_slots_reject_unknown_layouts_on_create_and_update(): void
    {
        [$page] = $this->pageFixture();
        $actor = $this->operator();
        $shared = SharedSlot::create(['site_id' => $page->site_id, 'name' => 'Shared main', 'handle' => 'shared-main', 'slot_name' => 'main', 'is_active' => true]);
        $this->actingAs($actor)->put('/webadmin/shared-slots/'.$shared->id, ['site_id' => $page->site_id, 'name' => $shared->name, 'handle' => $shared->handle, 'slot_name' => 'main', 'public_shell' => 'does-not-exist', 'is_active' => true])->assertRedirect()->assertSessionHasErrors('public_shell');
        $this->assertNull($shared->fresh()->public_shell);
        $this->patchJson('/webadmin/api/shared-slots/'.$shared->id, ['layout' => 'does-not-exist'], $this->lifecycleBearer($actor, $page->site_id, ['shared-slots.write']))->assertUnprocessable();
        $this->assertNull($shared->fresh()->public_shell);
        $this->postJson('/webadmin/api/shared-slots', ['site_id' => $page->site_id, 'handle' => 'new-main', 'label' => 'New main', 'slot' => 'main', 'layout' => 'does-not-exist', 'locale' => 'en'], $this->lifecycleBearer($actor, $page->site_id, ['shared-slots.write']))->assertUnprocessable();
        $this->assertFalse(SharedSlot::where('handle', 'new-main')->exists());
        $this->actingAs($actor)->post('/webadmin/shared-slots', ['site_id' => $page->site_id, 'name' => 'New main', 'handle' => 'new-main', 'slot_name' => 'main', 'public_shell' => 'does-not-exist', 'is_active' => true])->assertRedirect()->assertSessionHasErrors('public_shell');
        $this->assertSame(1, SharedSlot::count());
    }

    public function test_panel_and_api_block_url_aliases_accept_the_same_editorial_links(): void
    {
        [$page, $block] = $this->pageFixture('button_link');
        $actor = $this->operator();
        $page->update(['status' => Page::STATUS_DRAFT]);
        $type = BlockType::firstOrCreate(['slug' => 'button_link'], ['name' => 'Button Link', 'source_type' => 'static', 'status' => 'published']);
        $block->update(['block_type_id' => $type->id]);
        $auth = $this->lifecycleBearer($actor, $page->site_id, ['content.apply']);
        $form = ['page_id' => $page->id, 'slot_type_id' => $block->slot_type_id, 'block_type_id' => $type->id, 'sort_order' => 0, 'status' => 'draft', 'label' => 'Contact'];
        foreach (['mailto:team@example.test', 'tel:+493012345', '/docs/start?x=1#intro', '#intro', 'https://example.test/guide'] as $url) {
            foreach (['panel', 'api-url', 'api-settings'] as $channel) {
                $block->update(['settings' => ['url' => '/before']]);
                if ($channel === 'panel') {
                    $this->actingAs($actor)->put('/webadmin/blocks/'.$block->id, $form + ['url' => $url])->assertRedirect()->assertSessionHasNoErrors();
                } else {
                    $this->patchJson('/webadmin/api/blocks/'.$block->id, $channel === 'api-url' ? ['url' => $url] : ['settings' => ['url' => $url]], $auth)->assertOk();
                }
                $this->assertSame($url, $block->fresh()->buttonLinkUrl());
            }
        }
        foreach (['javascript:alert(1)', '//outside.example.test', '/\\outside.example.test', 'https://', "/bad\npath", '#'] as $url) {
            $block->update(['settings' => ['url' => '/before']]);
            $revisions = $page->revisions()->count();
            $this->actingAs($actor)->put('/webadmin/blocks/'.$block->id, $form + ['url' => $url])->assertRedirect()->assertSessionHasErrors('url');
            $this->patchJson('/webadmin/api/blocks/'.$block->id, ['url' => $url], $auth)->assertUnprocessable()->assertJsonPath('code', 'unsafe_url');
            $this->patchJson('/webadmin/api/blocks/'.$block->id, ['settings' => ['url' => $url]], $auth)->assertUnprocessable();
            $this->assertSame('/before', $block->fresh()->buttonLinkUrl());
            $this->assertSame($revisions, $page->revisions()->count());
        }
    }

    public static function structureOwnerChannels(): array
    {
        return [['panel', 'block'], ['api', 'block'], ['mcp', 'block'], ['api-system', 'block'], ['panel', 'shared'], ['api', 'shared'], ['api-system', 'shared']];
    }

    #[DataProvider('structureOwnerChannels')]
    public function test_panel_and_personal_api_preserve_owner_actor_on_block_create_and_shared_metadata(string $channel, string $kind): void
    {
        [$page] = $this->pageFixture();
        $actor = $this->operator();
        $page->update(['status' => Page::STATUS_DRAFT]);
        $shared = SharedSlot::create(['site_id' => $page->site_id, 'name' => 'Shared main', 'handle' => 'shared-main', 'slot_name' => 'main', 'is_active' => true, 'updated_by_user_id' => $actor->id]);
        $owner = $kind === 'block' ? $page : $shared;
        $before = $owner->fresh()->updated_at->toISOString();
        $this->travel(2)->minutes();
        if ($kind === 'block') {
            $type = BlockType::firstOrCreate(['slug' => 'plain_text'], ['name' => 'Plain Text', 'source_type' => 'static', 'status' => 'published']);
            if ($channel === 'panel') {
                $this->actingAs($actor)->post('/webadmin/blocks', ['page_id' => $page->id, 'slot_type_id' => $page->slots()->sole()->slot_type_id, 'block_type_id' => $type->id, 'sort_order' => 1, 'status' => 'draft', 'text' => 'Synthetic text', 'content' => 'Synthetic text'])->assertRedirect()->assertSessionHasNoErrors();
            } elseif ($channel === 'mcp') {
                $token = $this->connect($actor, $page->site_id, 'pages:read pages:write-draft-structure pages:read-draft-structure');
                $ref = ['page_id' => $page->id, 'locale' => 'en'];
                $version = $this->tool('get_draft_structure', $ref, $token)->json('result.structuredContent.version');
                $this->tool('edit_draft_structure', $ref + ['version' => $version, 'operation' => 'add', 'slot' => 'main', 'type' => 'plain_text', 'text' => ['content' => 'Synthetic text']], $token)->assertJsonPath('result.structuredContent.draft_id', $page->id);
            } else {
                $this->postJson('/webadmin/api/pages/'.$page->id.'/slots/main/blocks', ['type' => 'plain_text', 'locale' => 'en', 'translations' => ['content' => 'Synthetic text']], $this->lifecycleBearer($actor, $page->site_id, ['content.apply'], $channel === 'api-system'))->assertCreated();
            }
            $this->assertSame(2, $page->blocks()->count());
        } elseif ($channel === 'panel') {
            $this->actingAs($actor)->put('/webadmin/shared-slots/'.$shared->id, ['site_id' => $page->site_id, 'name' => 'Renamed shared', 'handle' => $shared->handle, 'slot_name' => 'main', 'is_active' => true])->assertRedirect()->assertSessionHasNoErrors();
        } else {
            $this->patchJson('/webadmin/api/shared-slots/'.$shared->id, ['label' => 'Renamed shared'], $this->lifecycleBearer($actor, $page->site_id, ['shared-slots.write'], $channel === 'api-system'))->assertOk();
        }
        $this->assertNotSame($before, $owner->fresh()->updated_at->toISOString());
        $this->assertSame($channel === 'api-system' ? null : $actor->id, $owner->fresh()->updated_by_user_id);
        $this->assertSame($channel === 'api-system' ? null : $actor->id, $owner->revisions()->latest('id')->firstOrFail()->created_by_user_id);
    }
}

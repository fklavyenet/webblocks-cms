<?php

namespace WebBlocks\Cms\Support\Pages;

use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Throwable;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockGalleryItemTranslation;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageAsset;
use WebBlocks\Cms\Models\PageRevision;
use WebBlocks\Cms\Models\PageSlot;
use WebBlocks\Cms\Models\PageTranslation;
use WebBlocks\Cms\Support\Access\CmsAuthorization;
use WebBlocks\Cms\Support\Audit\CurrentActorResolver;
use WebBlocks\Cms\Support\Blocks\BlockTranslationWriter;
use WebBlocks\Cms\Support\Contact\ContactConsentRequirements;
use WebBlocks\Cms\Support\Contact\ContactFormFields;
use WebBlocks\Cms\Support\Media\GalleryLayout;
use WebBlocks\Cms\Support\Media\LegacyAssetPayloadNormalizer;
use WebBlocks\Cms\Support\Relational\PersistentDocuments;
use WebBlocks\Cms\Support\Revisions\RestoredBlockReads;
use WebBlocks\Cms\Support\Revisions\RestoreWriteCancelledException;
use WebBlocks\Cms\Support\Revisions\RevisionCaptureRecorder;
use WebBlocks\Cms\Support\Revisions\RevisionContentUpdates;

class PageRevisionManager
{
  private const SNAPSHOT_SCHEMA_VERSION = 2;

  public function __construct(
    private readonly PageWorkflowManager $workflowManager,
    private readonly BlockTranslationWriter $blockTranslationWriter,
    private readonly CurrentActorResolver $currentActorResolver,
    private readonly LegacyAssetPayloadNormalizer $legacyAssetPayloadNormalizer,
    private readonly RevisionCaptureRecorder $recorder,
  ) {}

  public function canView(User $user, Page $page): bool
  {
    $acl = app(CmsAuthorization::class);
    if ($acl->ready()) {
    return $acl->allows($user, 'cms.revisions.read', $page->site_id);
    }

    return $user->canAccessAdmin()
      && $user->hasSiteAccess($page->site_id)
      && ($user->isSuperAdmin() || $user->isSiteAdmin() || $user->isEditor());
  }

  public function canRestore(User $user, Page $page): bool
  {
    $acl = app(CmsAuthorization::class);
    if ($acl->ready()) {
    return $acl->allows($user, 'cms.revisions.apply', $page->site_id);
    }

    return ($user->isSuperAdmin() || $user->isSiteAdmin())
      && $user->hasSiteAccess($page->site_id);
  }

  public function revisionsTableExists(): bool
  {
    try {
      return Schema::hasTable('wbcms_page_revisions');
    } catch (Throwable) {
      return false;
    }
  }

  public function capture(
    Page $page,
    ?User $actor = null,
    ?string $label = null,
    ?string $reason = null,
    ?PageRevision $restoredFrom = null,
    ?string $event = null,
    ?string $source = null,
    bool $force = false,
  ): PageRevision {
    if (! $this->revisionsTableExists()) {
      throw new \RuntimeException('Page revisions are not ready. Run the latest migrations before using revisions.');
    }

    $resolvedActor = $this->currentActorResolver->resolve($actor, $source);

    return $this->recorder->record($page, PageRevision::class, 'page_id', fn (Page $lockedPage): array => $this->snapshotForInspection($lockedPage), [
      'created_by' => $resolvedActor['user_id'],
      'created_by_user_id' => $resolvedActor['user_id'],
      'source' => $resolvedActor['source'],
      'event' => $event,
      'label' => $label,
      'reason' => $reason,
      'restored_from_page_revision_id' => $restoredFrom?->id,
    ], $force || $restoredFrom !== null);
  }

  public function translationRemovals(Page $page, PageRevision $revision): array
  {
    $retainedLocaleIds = array_map('intval', array_column($revision->snapshot['translations'] ?? [], 'locale_id'));

    return $page->translations()->with('locale')
      ->whereNotIn('locale_id', $retainedLocaleIds)
      ->orderBy('locale_id')
      ->get()
      ->map(fn (PageTranslation $translation): array => [
        'locale_id' => (int) $translation->locale_id,
        'code' => $translation->locale?->code ?? (string) $translation->locale_id,
        'name' => $translation->locale?->name ?? (string) $translation->locale_id,
        'path' => $translation->path,
      ])->all();
  }

  /** Record a translation change in the caller's transaction. */
  public function recordTranslationChange(
    Page $page,
    ?User $actor,
    ?string $label = null,
    ?string $reason = null,
    ?string $source = null,
    bool $touch = false,
  ): void {
    $actor = $this->currentActorResolver->resolve($actor, $source)['user'];
    $page->forceFill(['updated_by_user_id' => $actor?->id]);
    if ($touch) {
      $page->touch();
    } else {
      $page->save();
    }

    $this->capture($page->fresh(), $actor, $label, $reason, event: 'page_updated', source: $source);
  }

  public function restore(Page $page, PageRevision $revision, User $actor, array $confirmedTranslationRemovalLocaleIds = []): void
  {
    if (! $this->revisionsTableExists()) {
      throw new \RuntimeException('Page revisions are not ready. Run the latest migrations before using revisions.');
    }

    abort_unless($page->id === $revision->page_id, 404);
    abort_unless((int) $page->site_id === (int) $revision->site_id, 404);

    app(RevisionContentUpdates::class)->during(function () use ($page, $revision, $actor, $confirmedTranslationRemovalLocaleIds): void {
      $page = Page::query()->lockForUpdate()->findOrFail($page->id);
      $restoreSnapshot = $revision->snapshot ?? [];
      $removals = $this->translationRemovals($page, $revision);
      $requiredLocaleIds = array_column($removals, 'locale_id');
      $confirmedLocaleIds = array_values(array_unique(array_map('intval', $confirmedTranslationRemovalLocaleIds)));
      sort($requiredLocaleIds);
      sort($confirmedLocaleIds);
      if ($removals !== [] && $requiredLocaleIds !== $confirmedLocaleIds) {
        throw new TranslationRemovalConfirmationRequired($removals);
      }

      $this->capture(
        $page->fresh(),
        $actor,
        'Pre-restore safety snapshot',
        'Current page state was saved before restore.',
        event: 'revision_restored',
        source: 'restore',
        force: true,
      );

      $hadMain = PageSlot::hasEnabledMain($page);
      $wasPublished = $page->isPublished();
      $this->applySnapshot($page->fresh(), $restoreSnapshot);
      $restored = $page->fresh();
      if ($hadMain || (! $wasPublished && $restored->isPublished())) {
        PageSlot::assertMainForPublication($restored);
      }
      if ($restored->isPublished()) {
        app(ContactConsentRequirements::class)->assertPage($restored);
      }

      $this->capture(
        $page->fresh(),
        $actor,
        'Revision restored',
        'Page content was restored from revision #'.$revision->id.'.',
        $revision,
        'revision_restored',
        'restore',
      );
    });
  }

  public function snapshotForInspection(Page $page): array
  {
    $page->load([
      'site',
      'translations.locale',
      'slots.slotType',
      'pageAssets',
      'blocks.blockAssets.galleryItemTranslations',
      'blocks.textTranslations',
      'blocks.buttonTranslations',
      'blocks.imageTranslations',
      'blocks.contactFormTranslations',
      'blocks.pluginTranslations',
    ]);

    return $this->snapshot($page);
  }

  public function applySnapshotToCandidate(Page $candidate, array $snapshot, array $metadata): void
  {
    $snapshot['page']['status'] = Page::STATUS_DRAFT;
    $snapshot['page']['published_at'] = null;
    $snapshot['page']['review_requested_at'] = null;
    $settings = $snapshot['page']['settings'] ?? [];
    $settings = is_array($settings) ? $settings : (json_decode((string) $settings, true) ?: []);
    $settings['revision_restore_candidate'] = $metadata;
    $snapshot['page']['settings'] = $settings;

    $basePath = '/version-previews/page-'.$metadata['source_page_id'].'/revision-'.$metadata['revision_id'].'/candidate-'.$candidate->id;
    $snapshot['translations'] = collect($snapshot['translations'] ?? [])
      ->map(function (array $translation) use ($basePath): array {
        $path = $basePath.'/locale-'.$translation['locale_id'];
        $translation['slug'] = trim(str_replace('/', '-', $path), '-');
        $translation['path'] = $path;

        return $translation;
      })->all();

    $this->applySnapshot($candidate, $snapshot);
  }

  private function snapshot(Page $page): array
  {
    $defaultTranslation = $page->defaultTranslation();
    $blocks = $page->blocks
      ->sortBy(fn (Block $block) => sprintf('%04d-%04d', $block->parent_id ?? 0, $block->sort_order))
      ->values();

    return [
      'schema_version' => self::SNAPSHOT_SCHEMA_VERSION,
      'captured_at' => now()->toIso8601String(),
      'page' => [
        'title' => $defaultTranslation?->name ?? $page->name,
        'slug' => $defaultTranslation?->slug ?? $page->slug,
        'page_type' => $page->page_type,
        'page_type_id' => $page->page_type_id,
        'layout_id' => $page->layout_id,
        'status' => $page->status,
        'settings' => $page->serializedSettings(),
        'published_at' => $page->published_at?->toIso8601String(),
        'review_requested_at' => $page->review_requested_at?->toIso8601String(),
      ],
      'translations' => $page->translations
        ->sortBy('locale_id')
        ->values()
        ->map(fn ($translation) => [
          'locale_id' => $translation->locale_id,
          'name' => $translation->name,
          'slug' => $translation->slug,
          'path' => $translation->path,
          'seo_title' => $translation->seo_title,
          'seo_description' => $translation->seo_description,
          'seo_keywords' => $translation->seo_keywords,
          'list_excerpt' => $translation->list_excerpt,
          'og_title' => $translation->og_title,
          'og_description' => $translation->og_description,
          'og_image_media_id' => $translation->og_image_media_id,
        ])
        ->all(),
      'slots' => $page->slots
        ->sortBy('sort_order')
        ->values()
        ->map(fn ($slot) => [
          'slot_type_id' => $slot->slot_type_id,
          'source_type' => Schema::hasColumn('wbcms_page_slots', 'source_type')
            ? PageSlot::normalizeRuntimeSourceType($slot->source_type)
            : PageSlot::SOURCE_TYPE_PAGE,
          'shared_slot_id' => Schema::hasColumn('wbcms_page_slots', 'shared_slot_id')
            ? $slot->shared_slot_id
            : null,
          'sort_order' => $slot->sort_order,
          'settings' => PageSlot::sanitizeSettings($slot->settings),
        ])
        ->all(),
      'page_assets' => $page->pageAssets
        ->sortBy(fn (PageAsset $asset) => sprintf('%010d-%010d', (int) $asset->sort_order, (int) $asset->id))
        ->values()
        ->map(fn (PageAsset $asset) => [
          'type' => $asset->type,
          'path' => $asset->path,
          'load_position' => $asset->load_position,
          'is_defer' => $asset->is_defer,
          'is_async' => $asset->is_async,
          'is_module' => $asset->is_module,
          'is_enabled' => $asset->is_enabled,
          'sort_order' => $asset->sort_order,
        ])
        ->all(),
      'blocks' => $blocks
        ->map(fn (Block $block) => [
          'snapshot_id' => $block->id,
          'revision_key' => $block->revision_key,
          'parent_snapshot_id' => $block->parent_id,
          'type' => $block->type,
          'block_type_id' => $block->block_type_id,
          'source_type' => $block->source_type,
          'slot' => $block->slot,
          'slot_type_id' => $block->slot_type_id,
          'sort_order' => $block->sort_order,
          'title' => $block->getRawOriginal('title'),
          'subtitle' => $block->getRawOriginal('subtitle'),
          'content' => $block->getRawOriginal('content'),
          'url' => $block->url,
          'media_id' => $block->media_id,
          'variant' => $block->variant,
          'meta' => $block->meta,
          'settings' => $block->serializedSettings(),
          'status' => $block->status,
          'is_system' => $block->is_system,
          'block_media' => $block->blockAssets
            ->sortBy('position')
            ->values()
            ->map(fn ($asset) => [
              'snapshot_id' => $asset->id,
              'revision_key' => $asset->revision_key,
              'media_id' => $asset->media_id,
              'role' => $asset->role,
              'position' => $asset->position,
              ...$asset->galleryDimensions(),
              'gallery_item_translations' => $asset->galleryItemTranslations
                ->sortBy('locale_id')
                ->values()
                ->map(fn (BlockGalleryItemTranslation $translation) => [
                  'locale_id' => $translation->locale_id,
                  'alt_text' => $translation->alt_text,
                  'caption' => $translation->caption,
                  'overlay_title' => $translation->overlay_title,
                  'overlay_text' => $translation->overlay_text,
                ])
                ->all(),
            ])
            ->all(),
          'plugin_translations' => $block->pluginTranslations->sortBy(fn ($row) => sprintf('%010d:%s', $row->locale_id, $row->field))->values()->map(fn ($row) => ['locale_id' => $row->locale_id, 'field' => $row->field, 'value' => $row->value])->all(),
          'text_translations' => $block->textTranslations
            ->sortBy('locale_id')
            ->values()
            ->map(fn ($translation) => [
              'locale_id' => $translation->locale_id,
              'title' => $translation->title,
              'eyebrow' => $translation->eyebrow,
              'subtitle' => $translation->subtitle,
              'content' => $translation->content,
              'meta' => $translation->meta,
            ])
            ->all(),
          'button_translations' => $block->buttonTranslations
            ->sortBy('locale_id')
            ->values()
            ->map(fn ($translation) => [
              'locale_id' => $translation->locale_id,
              'title' => $translation->title,
            ])
            ->all(),
          'image_translations' => $block->imageTranslations
            ->sortBy('locale_id')
            ->values()
            ->map(fn ($translation) => [
              'locale_id' => $translation->locale_id,
              'caption' => $translation->caption,
              'alt_text' => $translation->alt_text,
            ])
            ->all(),
          'contact_form_translations' => $block->contactFormTranslations
            ->sortBy('locale_id')
            ->values()
            ->map(fn ($translation) => [
              'locale_id' => $translation->locale_id,
              'title' => $translation->title,
              'content' => $translation->content,
              'submit_label' => $translation->submit_label,
              'success_message' => $translation->success_message,
              'consent_label' => $translation->consent_label,
              ...$translation->only(ContactFormFields::LABELS),
            ])
            ->all(),
        ])
        ->all(),
    ];
  }

  private function applySnapshot(Page $page, array $snapshot): void
  {
    $snapshot = $this->legacyAssetPayloadNormalizer->normalizeRevisionSnapshot($snapshot);
    $pageData = Arr::get($snapshot, 'page', []);

    $page->forceFill([
      'page_type' => Arr::get($pageData, 'page_type', $page->page_type),
      'page_type_id' => Arr::get($pageData, 'page_type_id', $page->page_type_id),
      'layout_id' => Arr::get($pageData, 'layout_id', $page->layout_id),
      'status' => Arr::get($pageData, 'status', $page->status),
      'settings' => Arr::get($pageData, 'settings', $page->serializedSettings()),
      'published_at' => $this->dateOrNull(Arr::get($pageData, 'published_at')),
      'review_requested_at' => $this->dateOrNull(Arr::get($pageData, 'review_requested_at')),
    ])->save();

    $page->translations()->delete();

    foreach (Arr::get($snapshot, 'translations', []) as $translation) {
      $page->translations()->create([
        'locale_id' => $translation['locale_id'],
        'name' => $translation['name'],
        'slug' => $translation['slug'],
        'path' => $translation['path'] ?? null,
        'seo_title' => $translation['seo_title'] ?? null,
        'seo_description' => $translation['seo_description'] ?? null,
        'seo_keywords' => $translation['seo_keywords'] ?? null,
        'list_excerpt' => $translation['list_excerpt'] ?? null,
        'og_title' => $translation['og_title'] ?? null,
        'og_description' => $translation['og_description'] ?? null,
        'og_image_media_id' => $translation['og_image_media_id'] ?? null,
      ]);
    }

    $page->slots()->delete();

    foreach (Arr::get($snapshot, 'slots', []) as $slot) {
      $attributes = [
        'slot_type_id' => $slot['slot_type_id'],
        'sort_order' => $slot['sort_order'],
        'settings' => PageSlot::sanitizeSettings($slot['settings'] ?? null),
      ];

      if (Schema::hasColumn('wbcms_page_slots', 'source_type')) {
        $attributes['source_type'] = PageSlot::normalizeRuntimeSourceType($slot['source_type'] ?? PageSlot::SOURCE_TYPE_PAGE);
      }

      if (Schema::hasColumn('wbcms_page_slots', 'shared_slot_id')) {
        $attributes['shared_slot_id'] = $attributes['source_type'] === PageSlot::SOURCE_TYPE_SHARED_SLOT
          ? ($slot['shared_slot_id'] ?? null)
          : null;
      }

      $page->slots()->create($attributes);
    }

    $page->pageAssets()->delete();

    foreach (Arr::get($snapshot, 'page_assets', []) as $pageAsset) {
      $page->pageAssets()->create([
        'type' => $pageAsset['type'],
        'path' => $pageAsset['path'],
        'load_position' => $pageAsset['load_position'] ?? PageAsset::defaultLoadPositionFor($pageAsset['type']),
        'is_defer' => (bool) ($pageAsset['is_defer'] ?? false),
        'is_async' => (bool) ($pageAsset['is_async'] ?? false),
        'is_module' => (bool) ($pageAsset['is_module'] ?? false),
        'is_enabled' => (bool) ($pageAsset['is_enabled'] ?? true),
        'sort_order' => (int) ($pageAsset['sort_order'] ?? 0),
      ]);
    }

    $page->blocks()->delete();

    $snapshotBlocks = collect(Arr::get($snapshot, 'blocks', []));
    $idMap = [];
    $remaining = $snapshotBlocks->values();

    while ($remaining->isNotEmpty()) {
      $createdThisPass = 0;

      $nextRemaining = $remaining->reject(function (array $block) use ($page, &$idMap, &$createdThisPass) {
        $parentSnapshotId = $block['parent_snapshot_id'] ?? null;

        if ($parentSnapshotId !== null && ! array_key_exists($parentSnapshotId, $idMap)) {
          return false;
        }

        $created = $page->blocks()->make([
          'parent_id' => $parentSnapshotId === null ? null : $idMap[$parentSnapshotId],
          'type' => $block['type'],
          'block_type_id' => $block['block_type_id'],
          'source_type' => $block['source_type'],
          'slot' => $block['slot'],
          'slot_type_id' => $block['slot_type_id'],
          'sort_order' => $block['sort_order'],
          'title' => $block['title'],
          'subtitle' => $block['subtitle'],
          'content' => $block['content'],
          'url' => $block['url'],
          'media_id' => $block['media_id'] ?? null,
          'variant' => $block['variant'],
          'meta' => $block['meta'],
          'settings' => $block['settings'],
          'status' => $block['status'],
          'is_system' => $block['is_system'],
        ]);

        $created->withRevisionIdentity($block['revision_key'] ?? null);
        if (! app(PersistentDocuments::class)->createRestored($created)) {
          throw new RestoreWriteCancelledException;
        }

        $idMap[$block['snapshot_id']] = $created->id;
        $createdThisPass++;

        return true;
      })->values();

      if ($createdThisPass === 0) {
        throw new \RuntimeException('Page revision restore could not resolve block parent relationships.');
      }

      $remaining = $nextRemaining;
    }

    app(RestoredBlockReads::class)->each($snapshotBlocks, $idMap, function (Block $restoredBlock, array $block): void {
      foreach ($block['block_media'] ?? [] as $asset) {
        $restoredBlockAsset = $restoredBlock->blockAssets()->make([
          'media_id' => $asset['media_id'] ?? null,
          'role' => $asset['role'],
          'position' => $asset['position'],
          ...GalleryLayout::dimensions($asset),
        ]);

        $restoredBlockAsset->withRevisionIdentity($asset['revision_key'] ?? null)->save();

        foreach ($asset['gallery_item_translations'] ?? [] as $translation) {
          $restoredBlockAsset->galleryItemTranslations()->create($translation);
        }
      }

      foreach ($block['plugin_translations'] ?? [] as $translation) {
        $restoredBlock->pluginTranslations()->create($translation);
      }

      foreach ($block['text_translations'] ?? [] as $translation) {
        $row = $restoredBlock->textTranslations()->make($translation);
        if (! app(PersistentDocuments::class)->createRestored($row)) {
          throw new RestoreWriteCancelledException;
        }
      }

      foreach ($block['button_translations'] ?? [] as $translation) {
        $restoredBlock->buttonTranslations()->create($translation);
      }

      foreach ($block['image_translations'] ?? [] as $translation) {
        $restoredBlock->imageTranslations()->create($translation);
      }

      foreach ($block['contact_form_translations'] ?? [] as $translation) {
        $restoredBlock->contactFormTranslations()->create($translation);
      }

      $this->normalizeRestoredBlock($restoredBlock, $block);
    });
  }

  private function normalizeRestoredBlock(Block $block, array $snapshotBlock): void
  {
    $legacyFallbackUsed = $this->ensureLegacySnapshotFallbackTranslations($block, $snapshotBlock);

    $target = app(RestoredBlockReads::class)->forNormalization($block, $legacyFallbackUsed);
    if ($target !== null) {
      $this->blockTranslationWriter->normalizeCanonicalStorage($target);
    }
  }

  private function ensureLegacySnapshotFallbackTranslations(Block $block, array $snapshotBlock): bool
  {
    if (
      ($snapshotBlock['text_translations'] ?? []) !== []
      || ($snapshotBlock['button_translations'] ?? []) !== []
      || ($snapshotBlock['image_translations'] ?? []) !== []
      || ($snapshotBlock['contact_form_translations'] ?? []) !== []
    ) {
      return false;
    }

    $defaultLocaleId = Locale::query()->where('is_default', true)->value('id');

    if (! $defaultLocaleId) {
      return false;
    }

    $rawTitle = $snapshotBlock['title'] ?? null;
    $rawSubtitle = $snapshotBlock['subtitle'] ?? null;
    $rawContent = $snapshotBlock['content'] ?? null;
    $rawSettings = $snapshotBlock['settings'] ?? null;

    return match ($block->type) {
      'accordion', 'accordion-item', 'header', 'plain_text', 'content_header', 'button_link', 'card', 'column_item', 'feature-grid', 'feature-item', 'link-list', 'link-list-item', 'section', 'cta', 'text', 'rich-text', 'callout', 'quote', 'faq' => $this->seedLegacyTextSnapshotFallback($block, $defaultLocaleId, $rawTitle, $rawSubtitle, $rawContent),
      'button' => $this->seedLegacyButtonSnapshotFallback($block, $defaultLocaleId, $rawTitle),
      'image' => $this->seedLegacyImageSnapshotFallback($block, $defaultLocaleId, $rawTitle, $rawSubtitle),
      'contact_form' => $this->seedLegacyContactFormSnapshotFallback($block, $defaultLocaleId, $rawTitle, $rawContent, $rawSettings),
      default => false,
    };
  }

  private function seedLegacyTextSnapshotFallback(Block $block, int $defaultLocaleId, mixed $title, mixed $subtitle, mixed $content): bool
  {
    if (! is_string($title) && ! is_string($subtitle) && ! is_string($content)) {
      return false;
    }

    $block->textTranslations()->updateOrCreate(
      ['locale_id' => $defaultLocaleId],
      [
        'title' => $title,
        'subtitle' => $subtitle,
        'content' => $content,
      ],
    );

    return true;
  }

  private function seedLegacyButtonSnapshotFallback(Block $block, int $defaultLocaleId, mixed $title): bool
  {
    if (! is_string($title) || trim($title) === '') {
      return false;
    }

    $block->buttonTranslations()->updateOrCreate(
      ['locale_id' => $defaultLocaleId],
      ['title' => $title],
    );

    return true;
  }

  private function seedLegacyImageSnapshotFallback(Block $block, int $defaultLocaleId, mixed $title, mixed $subtitle): bool
  {
    if (! is_string($title) && ! is_string($subtitle)) {
      return false;
    }

    $block->imageTranslations()->updateOrCreate(
      ['locale_id' => $defaultLocaleId],
      [
        'caption' => $title,
        'alt_text' => $subtitle,
      ],
    );

    return true;
  }

  private function seedLegacyContactFormSnapshotFallback(Block $block, int $defaultLocaleId, mixed $title, mixed $content, mixed $settings): bool
  {
    $decodedSettings = is_array($settings)
      ? $settings
      : (is_string($settings) && trim($settings) !== '' ? (json_decode($settings, true) ?: []) : []);

    if (! is_string($title) && ! is_string($content) && ! isset($decodedSettings['submit_label'], $decodedSettings['success_message'])) {
      return false;
    }

    $block->contactFormTranslations()->updateOrCreate(
      ['locale_id' => $defaultLocaleId],
      [
        'title' => $title,
        'content' => $content,
        'submit_label' => trim((string) ($decodedSettings['submit_label'] ?? '')) ?: 'Send message',
        'success_message' => trim((string) ($decodedSettings['success_message'] ?? '')) ?: config('contact.success_message'),
      ],
    );

    return true;
  }

  private function dateOrNull(mixed $value): ?Carbon
  {
    if (! is_string($value) || trim($value) === '') {
      return null;
    }

    return Carbon::parse($value);
  }
}

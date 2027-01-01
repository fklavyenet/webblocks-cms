<?php

namespace WebBlocks\Cms\Support\Plugins;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Support\Blocks\CoreBlockTypeCatalogSyncer;

/**
 * Mirrors plugin-declared block types into the database block type catalog.
 *
 * Block pickers read `wbcms_block_types`, and `PluginBlockCatalog` only filters
 * that list: it hides a plugin's blocks while the plugin is disabled, but it
 * cannot add rows. Without this syncer a plugin could declare a block type,
 * ship both of its views, and still leave an editor with no way to place it.
 *
 * Rows are written for every installed plugin, enabled or not. A disabled
 * plugin's blocks stay out of pickers through the catalog filter, and blocks
 * already placed on a page still need their type row to resolve.
 */
class PluginBlockTypeCatalogSyncer
{
  public function __construct(
    private readonly PluginRegistry $plugins,
    private readonly PluginBlockCatalog $catalog,
    private readonly CoreBlockTypeCatalogSyncer $coreBlockTypes,
  ) {}

  /**
   * @return array{created: int, updated: int, unchanged: int, skipped: int}
   */
  public function sync(bool $dryRun = false, ?PluginDefinition $plugin = null): array
  {
    $summary = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0];
    $definitions = $this->declarations($plugin);

    if ($definitions === []) {
      return $summary;
    }

    if (! Schema::hasTable((new BlockType)->getTable())) {
      $summary['skipped'] = count($definitions);

      return $summary;
    }

    $coreSlugs = $this->coreBlockTypes->slugs();

    $track = Schema::hasTable('wbcms_plugin_block_owners');
    foreach ($definitions as [$definition, $provider, $block]) {
      /*
       * A plugin handle always carries a namespace, so its catalog slug cannot
       * collide with a core slug by accident. Refusing to write anyway keeps a
       * malformed plugin from silently rewriting a shipped core block type.
       */
      if (in_array($definition['slug'], $coreSlugs, true)) {
        $summary['skipped']++;

        continue;
      }

      $blockType = BlockType::query()->where('slug', $definition['slug'])->first();

      if (! $blockType && ! $dryRun) {
        $blockType = BlockType::query()->firstOrCreate(['slug' => $definition['slug']], $definition);
      }

      if ($track && $blockType) {
        $owner = PluginBlockOwnership::owners()[$definition['slug']] ?? null;
        $matches = $owner
          ? $owner->plugin_handle === $provider->handle() && $owner->block_handle === $block->handle()
          : $blockType->wasRecentlyCreated || ($provider->handle() === 'webblocks-commerce'
            && $block->handle() === 'webblocks-commerce::buy-button' && $blockType->slug === 'webblocks-commerce-buy-button'
            && $blockType->name === $definition['name'] && $blockType->description === $definition['description']
            && ! $blockType->is_system && $blockType->source_type === 'static'
            && DB::table('migrations')
              ->where('migration', '2026_07_02_130000_seed_webblocks_commerce_buy_button_block_type')->exists());
        if (! $matches || (! $dryRun && ! PluginBlockOwnership::record($blockType->id, $provider->handle(),
          (string) $provider->versionText(), $block->handle()))) {
          $summary['skipped']++;
          logger()->warning('Plugin block ownership requires review.', ['type_id' => $blockType->id]);

          continue;
        }
      }

      if (! $blockType || $blockType->wasRecentlyCreated) {
        $summary['created']++;

        continue;
      }

      $changes = [];

      foreach ($this->updatableColumns() as $column) {
        if ($blockType->{$column} !== $definition[$column]) {
          $changes[$column] = $definition[$column];
        }
      }

      if ($changes === []) {
        $summary['unchanged']++;

        continue;
      }

      $summary['updated']++;

      if (! $dryRun) {
        $blockType->forceFill($changes)->save();
      }
    }

    return $summary;
  }

  /**
   * Catalog rows for every block type declared by an installed plugin.
   *
   * @return array<int, array<string, mixed>>
   */
  public function definitions(?PluginDefinition $plugin = null): array
  {
    return array_column($this->declarations($plugin), 0);
  }

  private function declarations(?PluginDefinition $plugin): array
  {
    $definitions = [];

    foreach ($plugin ? [$plugin] : $this->plugins->all() as $definition) {
      foreach ($this->catalog->blockTypeDefinitionsFor($definition) as $blockType) {
        $slug = $this->catalog->catalogSlugForDefinition($blockType);

        if ($slug === '' || isset($definitions[$slug])) {
          continue;
        }

        $definitions[$slug] = [$this->rowFor($slug, $blockType), $definition, $blockType];
      }
    }

    return array_values($definitions);
  }

  /**
   * @return array<string, mixed>
   */
  private function rowFor(string $slug, PluginBlockTypeDefinition $blockType): array
  {
    $metadata = $blockType->metadataValues();
    $label = trim($blockType->labelText());
    $category = is_string($metadata['category'] ?? null) ? trim((string) $metadata['category']) : '';

    return [
      'slug' => $slug,
      'name' => $label !== '' ? $label : Str::headline(str_replace('-', ' ', $slug)),
      'description' => $blockType->descriptionText(),
      /*
       * Picker tabs are keyed by category, and a category nothing recognizes
       * leaves the block reachable only from "All". Content is the honest
       * default for a plugin block; a plugin that knows better says so in its
       * block metadata.
       */
      'category' => $category !== '' ? $category : 'content',
      'source_type' => 'static',
      'is_system' => false,
      'is_container' => (bool) ($metadata['is_container'] ?? false),
      'sort_order' => (int) ($metadata['sort_order'] ?? 0),
      'status' => 'published',
    ];
  }

  /**
   * Columns a re-sync is allowed to correct on an existing row.
   *
   * Category, sort order and status are deliberately absent: an operator who
   * retabbed a block, reordered it, or set it to draft to hide it made a
   * curation decision, and repairing the catalog should not undo it. The
   * columns listed here describe what the block *is*, which only the plugin
   * gets to say.
   *
   * @return array<int, string>
   */
  private function updatableColumns(): array
  {
    return [
      'name',
      'description',
      'source_type',
      'is_system',
      'is_container',
    ];
  }
}

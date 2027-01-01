<?php

namespace WebBlocks\Cms\Support\Plugins;

use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Support\Blocks\BlockCopyCatalog;
use WebBlocks\Cms\Support\Database\RequestSchema;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;

final class PluginBlockOwnership
{
  private const TABLE = 'wbcms_plugin_block_owners';

  public static function owners(): array
  {
    $read = static function (bool $lock = false): array {
      if (! app(RequestSchema::class)->hasTable(self::TABLE)) {
        return [];
      }

      return DB::table(self::TABLE.' as o')->join('wbcms_block_types as t', 't.id', '=', 'o.block_type_id')
        ->when($lock, fn ($query) => $query->sharedLock())
        ->get(['o.*', 't.slug'])->keyBy('slug')->all();
    };

    return app(BlockCopyCatalog::class)->pluginOwners(static fn (bool $lock) => $lock
      ? $read(true)
      : app(RequestMemo::class)->remember('plugins.owners', [], $read));
  }

  public static function record(int $id, string $handle, string $version, string $block): bool
  {
    $query = DB::table(self::TABLE)->where('block_type_id', $id);
    DB::table(self::TABLE)->insertOrIgnore(['block_type_id' => $id, 'plugin_handle' => $handle,
      'plugin_version' => $version, 'block_handle' => $block]);
    $owner = $query->first();
    if ($owner?->plugin_handle !== $handle || $owner->block_handle !== $block) {
      return false;
    }
    if ($owner->plugin_version !== $version) {
      $query->update(['plugin_version' => $version]);
    }

    return true;
  }

  /** Only called for the installation administrator on the detail screen. */
  public static function usage(string $handle): array
  {
    $owners = collect(self::owners())->where('plugin_handle', $handle)->pluck('block_type_id');
    if ($owners->isEmpty()) {
      return [];
    }
    $blocks = DB::table('wbcms_blocks as b')
      ->leftJoin('wbcms_pages as p', 'b.page_id', '=', 'p.id')
      ->leftJoin('wbcms_shared_slot_blocks as link', 'link.block_id', '=', 'b.id')
      ->leftJoin('wbcms_shared_slots as slot', 'slot.id', '=', 'link.shared_slot_id')
      ->join('wbcms_sites as s', 's.id', '=', DB::raw('COALESCE(slot.site_id, p.site_id)'))
      ->leftJoin('wbcms_block_plugin_translations as tr', 'tr.block_id', '=', 'b.id')
      ->leftJoin('wbcms_locales as l', 'l.id', '=', 'tr.locale_id')
      ->whereIn('b.block_type_id', $owners)
      ->select(['s.name as site', 'p.id as page', 'p.page_type', 'slot.id as slot', 'b.type', 'l.code'])
      ->distinct()->orderBy('s.name')->orderBy('p.id')->get();

    return $blocks->all();
  }

  public static function backfill(): void
  {
    // Verified release definitions, including provider-only declarations. Never infer ownership from a prefix.
    $root = app(InstalledPluginRepository::class)->rootPath();
    $hash = hash('sha256', realpath($root) ?: $root);
    foreach ([
      ['0.2.6', 'webblocks-memberships::packages', 'webblocks-memberships-packages', 'Available free packages', null],
      ['0.2.6', 'webblocks-memberships::account', 'webblocks-memberships-account', 'My membership account', null],
      ['0.2.0', 'webblocks-polls::poll', 'webblocks-polls-poll', 'Poll', 'Places a published poll on a page.'],
      ['0.2.0', 'webblocks-polls::results', 'webblocks-polls-results', 'Poll Results', 'Places the results of a published or closed poll on a page.'],
      ['0.4.6', 'webblocks-quiztem::catalogue', 'webblocks-quiztem-catalogue', 'QuizTem Catalogue', 'Renders a searchable public collection catalogue from QuizTem.'],
      ['0.4.6', 'webblocks-quiztem::collection', 'webblocks-quiztem-collection', 'QuizTem Collection', 'Renders one QuizTem collection and its published quizzes.'],
      ['0.4.6', 'webblocks-quiztem::quiz-introduction', 'webblocks-quiztem-quiz-introduction', 'QuizTem Quiz Introduction', 'Renders public quiz metadata and a secure start action.'],
      ['0.10.11', 'webblocks-forms::form', 'webblocks-forms-form', 'Form', 'Places a form you built under Forms. The block only chooses which form; the fields and copy live on the form itself.'],
      ['0.7.11', 'webblocks-campaigns::subscribe', 'webblocks-campaigns-subscribe', 'Newsletter Sign-up', 'Lets a visitor subscribe from a page. Confirmed by email before anything is sent.'],
      ['0.18.0', 'webblocks-appointments::form', 'webblocks-appointments-form', 'Appointment Form', 'Lets a visitor pick a service, a date and a free time, and book it without leaving the site.'],
      ['0.22.2', 'webblocks-commerce::buy-button', 'webblocks-commerce-buy-button', 'Commerce Buy Button', 'Adds a selected WebBlocks Commerce product to the public shopping cart.'],
      ['0.22.2', 'webblocks-commerce::withdrawal-labels', 'webblocks-commerce-withdrawal-labels', 'Commerce Withdrawal Field Labels', 'Customizes the field labels on the Commerce withdrawal System Page.'],
    ] as [$version, $block, $slug, $name, $description]) {
      $handle = explode('::', $block)[0];
      $type = DB::table('wbcms_block_types')->where(compact('slug', 'name', 'description'))
        ->where('is_system', false)->where('source_type', 'static')->first();
      if (! $type || $type->slug !== $slug || $type->name !== $name || $type->description !== $description
        || DB::table(self::TABLE)->where('block_type_id', $type->id)->exists()) {
        continue;
      }
      if (DB::table('wbcms_plugin_lifecycles')->where(compact('handle', 'version'))->where('root_hash', $hash)->exists()) {
        self::record($type->id, $handle, $version, $block);
      }
    }
  }
}

<?php

namespace WebBlocks\Cms\Actions\Pages;

use App\Models\User;
use Closure;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Support\Pages\PageLayoutSlotSyncer;

final class SavePageSettings
{
  /** Adapters supply canonical full-form or PATCH fields and optional sidebars. */
  public function execute(Page $page, array $data, ?array $sidebars = null, ?User $actor = null, string $source = 'admin', ?Closure $translation = null): void
  {
    app(MutatePage::class)->execute($page, function (Page $owner) use ($data, $sidebars, $translation): void {
      $settings = ($data['settings'] ?? []) + (is_array($owner->settings) ? $owner->settings : []);
      $layout = Page::normalizePublicShellHandle($settings['public_shell'] ?? $owner->publicShellPreset());
      $slots = app(PageLayoutSlotSyncer::class);
      $slots->changeLayout($owner, $layout);
      if ($layout === 'columns' && $sidebars !== null) {
        $slots->applyColumnSidebars($owner, $sidebars);
      }
      unset($data['updated_by_user_id']);
      $data['settings'] = $settings;
      $owner->fill($data)->save();
      if ($translation) {
        $translation($owner);
      }
    }, $actor, $source, $source === 'admin' ? 'page_updated' : 'layout_changed', 'Page settings updated');
  }
}

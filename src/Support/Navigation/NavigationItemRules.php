<?php

namespace WebBlocks\Cms\Support\Navigation;

use WebBlocks\Cms\Models\NavigationItem;

final class NavigationItemRules
{
  public function __construct(private readonly NavigationTree $tree) {}

  public function isSafeUrl(string $url): bool
  {
    if ($url === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $url) || str_contains($url, '..')) {
      return false;
    }
    if (str_starts_with($url, '/')) {
      return ! str_starts_with($url, '//');
    }

    return (bool) filter_var($url, FILTER_VALIDATE_URL)
      && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
  }

  public function placementIssue(?NavigationItem $parent, int $siteId, string $menu, ?NavigationItem $item): ?string
  {
    return $this->tree->parentPlacementIssue($parent, $siteId, $menu, $item, includeSubtree: true);
  }

  public function placementMessage(string $issue): string
  {
    return __('webblocks-cms::admin-feedback.navigation.'.match ($issue) {
      'scope' => 'parent_scope',
      'group' => 'parent_group',
      default => 'parent_depth',
    });
  }
}

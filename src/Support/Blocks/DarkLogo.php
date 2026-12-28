<?php

namespace WebBlocks\Cms\Support\Blocks;

use App\Models\User;
use WebBlocks\Cms\Support\Media\BrandMedia;

final class DarkLogo
{
  public const ROLE = 'dark_logo';

  public static function supports(?string $type): bool
  {
    return in_array($type, ['navbar-brand', 'sidebar-brand'], true);
  }

  public static function rules(?string $type, ?User $actor): array
  {
    return self::supports($type) ? BrandMedia::selectionRules($actor) : ['prohibited'];
  }
}

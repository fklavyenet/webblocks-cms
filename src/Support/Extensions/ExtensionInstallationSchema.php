<?php

namespace WebBlocks\Cms\Support\Extensions;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

final class ExtensionInstallationSchema
{
  public static function ensure(): void
  {
    foreach (['wbcms_plugin_lifecycles', 'wbcms_native_language_packs'] as $name) {
      if (Schema::hasTable($name) && ! Schema::hasColumn($name, 'installed_at')) {
        Schema::table($name, function (Blueprint $table): void {
          $table->dateTime('installed_at')->nullable();
        });
      }
    }
  }
}

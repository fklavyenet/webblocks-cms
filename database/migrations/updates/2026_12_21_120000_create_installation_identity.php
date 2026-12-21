<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Actions\Installation\AdoptInstallationIdentity;
use WebBlocks\Cms\Support\Installation\InstallationSchema;

return new class extends Migration
{
  public function up(): void
  {
    InstallationSchema::ensure();
    if (DB::table('wbcms_system_settings')->whereIn('key', ['system.install_completed_at', 'system.installed_version'])->whereNotNull('value')->exists()) {
      app(AdoptInstallationIdentity::class)->execute();
    }
  }

  public function down(): void
  {
    InstallationSchema::rollbackUnused();
  }
};

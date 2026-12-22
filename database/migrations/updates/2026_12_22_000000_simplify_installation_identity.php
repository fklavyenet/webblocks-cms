<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Actions\Installation\AdoptInstallationIdentity;
use WebBlocks\Cms\Support\Installation\InstallationSchema;

return new class extends Migration
{
  public function up(): void
  {
    InstallationSchema::migrate();
    if (DB::table('wbcms_system_settings')->whereIn('key', ['system.install_completed_at', 'system.installed_version'])->whereNotNull('value')->exists()
      && app(AdoptInstallationIdentity::class)->execute(allowMaintenance: true) === null) {
      throw new RuntimeException(__('webblocks-cms::installation.conflict'));
    }
  }

  public function down(): void
  {
    // The UUID remains in system settings. Do not recreate retired tracking tables.
  }
};

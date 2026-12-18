<?php

use Illuminate\Database\Migrations\Migration;
use WebBlocks\Cms\Support\Blocks\NavbarLogoSchema;

return new class extends Migration
{
  public function up(): void
  {
    NavbarLogoSchema::ensure();
  }

  public function down(): void
  {
    // Retain authored measurements and independent revision snapshots.
  }
};

<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
  public function up(): void
  {
    // Superseded by the scalar-setting migration; no identity tables on new installs.
  }

  public function down(): void {}
};

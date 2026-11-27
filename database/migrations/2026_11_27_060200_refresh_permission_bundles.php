<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;

// Re-writes the bundles after `participant` gained `view` (read pages now
// require `view`); install() is idempotent.
return new class extends Migration
{
    public function up(): void
    {
        Permissions::install();
    }

    public function down(): void {}
};

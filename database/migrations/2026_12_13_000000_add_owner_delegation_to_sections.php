<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A section a delegation leader wrote for their own delegation (null = the host's official exam),
// and the `author` permission in the leader bundle.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sections', function (Blueprint $table) {
            $table->foreignId('owner_delegation_id')->nullable()->after('description')->constrained('delegations')->cascadeOnDelete();
        });
        Permissions::install();
    }

    public function down(): void
    {
        Schema::table('sections', function (Blueprint $table) {
            $table->dropConstrainedForeignId('owner_delegation_id');
        });
    }
};

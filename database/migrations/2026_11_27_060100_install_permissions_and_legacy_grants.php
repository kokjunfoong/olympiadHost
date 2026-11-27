<?php

use App\Models\Delegation;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Installs the permission bundles and turns every user's role_id + team into
// delegation grants. role_id becomes nullable: users created from now on get
// grants only, and a null role_id means "no legacy role".
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role_id')->nullable()->default(null)->change();
        });

        Permissions::install();

        foreach (DB::table('users')->whereNotNull('team')->where('team', '!=', '')->distinct()->pluck('team') as $team) {
            if (! Delegation::findByTeam($team)) {
                Delegation::create(['name' => $team, 'tag' => strtoupper(substr($team, 0, 3))]);
            }
        }

        User::query()->each(fn (User $user) => $user->syncLegacyGrants());
    }

    public function down(): void
    {
        DB::table('model_has_roles')->delete();
        DB::table('model_has_permissions')->delete();
    }
};

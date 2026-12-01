<?php

use App\Models\User;
use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

// Voting rule: only a delegation's leader votes, and an account leads at most one
// delegation. Rewrites the bundles (vote now only in `leader`), then brings old grants
// in line: direct `vote` grants go, `voter` grants become `read-only`, a global leader
// grant becomes `participant`, and an account leading several delegations keeps the
// lowest id and is an `examiner` on the others (same rights minus vote, author and
// manage-students). No down(): the old rule cannot be rebuilt from the new data.
return new class extends Migration
{
    public function up(): void
    {
        $roles = config('permission.table_names.roles');
        $mhr = config('permission.table_names.model_has_roles');
        $mhp = config('permission.table_names.model_has_permissions');

        Permissions::install();
        $roleId = fn (string $name) => DB::table($roles)->where('name', $name)->whereNull('team_id')->value('id');

        $vote = DB::table(config('permission.table_names.permissions'))->where('name', 'vote')->value('id');
        if ($vote) {
            DB::table($mhp)->where('permission_id', $vote)->delete();
        }

        if ($voter = $roleId('voter')) {
            $readOnly = $roleId('read-only');
            foreach (DB::table($mhr)->where('role_id', $voter)->get() as $row) {
                DB::table($mhr)->insertOrIgnore(['role_id' => $readOnly, 'model_type' => $row->model_type, 'model_id' => $row->model_id, 'team_id' => $row->team_id]);
            }
            DB::table($mhr)->where('role_id', $voter)->delete();
            DB::table('role_has_permissions')->where('role_id', $voter)->delete();
            DB::table($roles)->where('id', $voter)->delete();
        }

        $leader = $roleId('leader');
        $participant = $roleId('participant');
        $examiner = $roleId('examiner');
        $move = function ($row, int $to) use ($mhr, $leader) {
            DB::table($mhr)->insertOrIgnore(['role_id' => $to, 'model_type' => $row->model_type, 'model_id' => $row->model_id, 'team_id' => $row->team_id]);
            DB::table($mhr)->where(['role_id' => $leader, 'model_type' => $row->model_type, 'model_id' => $row->model_id, 'team_id' => $row->team_id])->delete();
        };

        foreach (DB::table($mhr)->where('role_id', $leader)->where('team_id', Permissions::GLOBAL_TEAM)->get() as $row) {
            $move($row, $participant);
        }

        $rows = DB::table($mhr)->where('role_id', $leader)->where('model_type', User::class)->orderBy('team_id')->get()->groupBy('model_id');
        foreach ($rows as $grants) {
            foreach ($grants->slice(1) as $row) {
                $move($row, $examiner);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void {}
};

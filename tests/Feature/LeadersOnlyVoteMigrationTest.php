<?php

use App\Models\Delegation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

// Old grants written the way the previous rule allowed, then the migration run again.
test('the leaders-only migration brings old grants in line with the voting rule', function () {
    $t = config('permission.table_names');
    $role = fn (string $name) => DB::table($t['roles'])->where('name', $name)->whereNull('team_id')->value('id');
    $a = Delegation::factory()->create(['name' => 'Gaul']);
    $b = Delegation::factory()->create(['name' => 'Rome']);
    $now = now();
    DB::table($t['roles'])->insert(['name' => 'voter', 'guard_name' => 'web', 'team_id' => null, 'created_at' => $now, 'updated_at' => $now]);
    $vote = DB::table($t['permissions'])->where('name', 'vote')->value('id');

    $twoLeads = User::factory()->withoutRole()->create();
    $globalLead = User::factory()->withoutRole()->create();
    $voter = User::factory()->withoutRole()->create();
    $direct = User::factory()->withoutRole()->create();
    $row = fn (User $u, string $r, int $team) => ['role_id' => $role($r), 'model_type' => User::class, 'model_id' => $u->id, 'team_id' => $team];
    DB::table($t['model_has_roles'])->insert([$row($twoLeads, 'leader', $b->id), $row($twoLeads, 'leader', $a->id), $row($globalLead, 'leader', 0), $row($voter, 'voter', $a->id)]);
    DB::table($t['model_has_permissions'])->insert(['permission_id' => $vote, 'model_type' => User::class, 'model_id' => $direct->id, 'team_id' => $a->id]);

    (require database_path('migrations/2026_12_22_000000_leaders_only_vote.php'))->up();

    $grants = fn (User $u) => User::find($u->id)->grants()->map(fn ($g) => [(int) $g->team_id, $g->name])->sortBy(fn ($g) => $g[0])->values()->all();
    expect($grants($twoLeads))->toBe([[$a->id, 'leader'], [$b->id, 'examiner']])
        ->and(User::find($twoLeads->id)->votingDelegationId())->toBe($a->id)
        ->and($grants($globalLead))->toBe([[0, 'participant']])
        ->and($grants($voter))->toBe([[$a->id, 'read-only']])
        ->and(User::find($direct->id)->votingDelegationId())->toBeNull()
        ->and($role('voter'))->toBeNull();
});

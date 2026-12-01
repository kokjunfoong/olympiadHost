<?php

namespace App\Support;

use App\Enums\Role;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * The permission catalogue. A grant is a spatie role (a bundle of these
 * permissions) given to a user on one delegation (spatie team id = delegation
 * id), or on GLOBAL_TEAM, which means every delegation.
 */
final class Permissions
{
    public const GLOBAL_TEAM = 0;

    public const ALL = [
        'view',
        'translate',
        'comment',
        'vote',
        'grade',
        'set-questions',
        'manage-polls',
        'manage-exam',
        'manage-users',
        // Write the delegation's own sections and questions; only counts while olym.demo.leader_authoring is on.
        'author',
        // Add and edit the profiles of the delegation's own students.
        'manage-students',
        // Approve or send back a delegation's submitted marks before the host moderates them.
        'review',
    ];

    /** Shown wherever a bundle name is listed to people. */
    public const LABELS = [
        'reviewer' => 'Reviewer — organising team, not part of the delegation',
    ];

    public const BUNDLES = [
        'read-only' => ['view'],
        'translator' => ['view', 'translate'],
        'grader' => ['view', 'grade'],
        'reviewer' => ['view', 'review'],
        'participant' => ['view', 'comment'],
        'examiner' => ['view', 'translate', 'comment', 'grade'],
        'leader' => ['view', 'translate', 'comment', 'vote', 'grade', 'author', 'manage-students'],
        'delegation-full' => ['view', 'translate', 'comment', 'grade', 'manage-polls'],
        'admin' => ['view', 'translate', 'comment', 'grade', 'set-questions', 'manage-polls', 'manage-exam', 'manage-students'],
        'host' => ['view', 'translate', 'comment', 'grade', 'set-questions', 'manage-polls', 'manage-exam', 'manage-users', 'author', 'manage-students', 'review'],
    ];

    /**
     * Voting rule: only a delegation's leader votes, one vote per account. `vote` comes
     * only with this bundle, never as a direct permission or with another bundle, and an
     * account holds this bundle on at most one delegation and never globally.
     */
    public const VOTING_BUNDLE = 'leader';

    /** Permissions that come only with a bundle and are never granted on their own. */
    public const BUNDLE_ONLY = ['vote'];

    public static function label(string $bundle): string
    {
        return self::LABELS[$bundle] ?? $bundle;
    }

    /** Bundles the legacy role_id sync owns; it replaces only these. */
    public const LEGACY_BUNDLES = ['host', 'admin', 'leader', 'examiner', 'participant'];

    /**
     * The grant a legacy role_id maps to: [bundle, onOwnDelegation].
     * Host and admin act on every delegation; leaders and examiners on their
     * team's delegation, or only view and comment when they have none.
     */
    public static function legacyGrant(?int $roleId, bool $hasDelegation): ?array
    {
        return match (Role::tryFrom((int) $roleId)) {
            Role::Host => ['host', false],
            Role::Admin => ['admin', false],
            Role::Leader => $hasDelegation ? ['leader', true] : ['participant', false],
            Role::Examiner => $hasDelegation ? ['examiner', true] : ['participant', false],
            default => null,
        };
    }

    /** Write the catalogue into the spatie tables; safe to run repeatedly. */
    public static function install(): void
    {
        $now = now();
        $db = fn (string $table) => DB::table($table);

        foreach (self::ALL as $name) {
            $db('permissions')->updateOrInsert(['name' => $name, 'guard_name' => 'web'], ['updated_at' => $now, 'created_at' => $now]);
        }
        $permIds = $db('permissions')->pluck('id', 'name');

        foreach (self::BUNDLES as $role => $perms) {
            $db(config('permission.table_names.roles'))->updateOrInsert(['name' => $role, 'guard_name' => 'web', 'team_id' => null], ['updated_at' => $now, 'created_at' => $now]);
            $roleId = $db(config('permission.table_names.roles'))->where(['name' => $role, 'guard_name' => 'web'])->whereNull('team_id')->value('id');
            $db('role_has_permissions')->where('role_id', $roleId)->delete();
            $db('role_has_permissions')->insert(array_map(fn ($p) => ['role_id' => $roleId, 'permission_id' => $permIds[$p]], $perms));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

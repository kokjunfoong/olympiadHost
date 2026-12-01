<?php

namespace App\Models\Concerns;

use App\Models\Delegation;
use App\Support\LeaderGrantRefused;
use App\Support\Permissions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Per-delegation grants stored in the spatie tables (team id = delegation id,
 * Permissions::GLOBAL_TEAM = every delegation). Spatie's HasRoles trait is not
 * used: its hasRole()/assignRole() would clash with the legacy role_id API, and
 * reading grants per delegation needs no global "current team" state.
 */
trait HasDelegationGrants
{
    /** @var array<int, array<string, true>>|null team id => permission set */
    protected ?array $permissionMap = null;

    public static function teamIdOf(Delegation|int|string|null $delegation): int
    {
        if ($delegation instanceof Delegation) {
            return $delegation->id;
        }
        if ($delegation === null) {
            return Permissions::GLOBAL_TEAM;
        }

        // A malformed route id ("10abc", "-1") must not cast to a real team or to GLOBAL_TEAM.
        return is_int($delegation) || ctype_digit((string) $delegation) ? (int) $delegation : -1;
    }

    public function grantRole(string $bundle, Delegation|int|null $delegation = null): void
    {
        $roleId = DB::table(config('permission.table_names.roles'))->where('name', $bundle)->whereNull('team_id')->value('id');
        throw_unless($roleId, \InvalidArgumentException::class, "Unknown role bundle [$bundle].");
        if ($bundle === Permissions::VOTING_BUNDLE) {
            $team = static::teamIdOf($delegation);
            throw_if($team === Permissions::GLOBAL_TEAM, LeaderGrantRefused::class, __('admin.leader_needs_delegation'));
            throw_if(array_diff($this->leaderDelegationIds(), [$team]) !== [], LeaderGrantRefused::class, __('admin.leader_of_one_delegation'));
        }

        DB::table(config('permission.table_names.model_has_roles'))->insertOrIgnore([
            'role_id' => $roleId,
            'model_type' => static::class,
            'model_id' => $this->getKey(),
            'team_id' => static::teamIdOf($delegation),
        ]);
        $this->forgetGrants();
    }

    public function grantPermission(string $permission, Delegation|int|null $delegation = null): void
    {
        $permId = DB::table(config('permission.table_names.permissions'))->where('name', $permission)->value('id');
        throw_unless($permId, \InvalidArgumentException::class, "Unknown permission [$permission].");
        throw_if(in_array($permission, Permissions::BUNDLE_ONLY, true), \InvalidArgumentException::class, "Permission [$permission] comes only with the leader bundle.");

        DB::table(config('permission.table_names.model_has_permissions'))->insertOrIgnore([
            'permission_id' => $permId,
            'model_type' => static::class,
            'model_id' => $this->getKey(),
            'team_id' => static::teamIdOf($delegation),
        ]);
        $this->forgetGrants();
    }

    /** Remove role bundles; null $delegation with $everywhere removes them on every team. */
    public function revokeRoles(array $bundles, Delegation|int|null $delegation = null, bool $everywhere = false): void
    {
        $roles = config('permission.table_names.roles');
        DB::table(config('permission.table_names.model_has_roles'))
            ->where('model_type', static::class)
            ->where('model_id', $this->getKey())
            ->whereIn('role_id', DB::table($roles)->whereIn('name', $bundles)->select('id'))
            ->when(! $everywhere, fn ($q) => $q->where('team_id', static::teamIdOf($delegation)))
            ->delete();
        $this->forgetGrants();
    }

    /** Every grant as rows of [team_id, kind (role|permission), name], for the admin UI. */
    public function grants(): Collection
    {
        $t = config('permission.table_names');
        $roles = DB::table($t['model_has_roles'].' as m')->join($t['roles'].' as r', 'r.id', '=', 'm.role_id')
            ->where('m.model_type', static::class)->where('m.model_id', $this->getKey())
            ->select('m.team_id', DB::raw("'role' as kind"), 'r.name');
        $perms = DB::table($t['model_has_permissions'].' as m')->join($t['permissions'].' as p', 'p.id', '=', 'm.permission_id')
            ->where('m.model_type', static::class)->where('m.model_id', $this->getKey())
            ->select('m.team_id', DB::raw("'permission' as kind"), 'p.name');

        return $roles->unionAll($perms)->get();
    }

    /** @return array<int, array<string, true>> */
    public function permissionMap(): array
    {
        if ($this->permissionMap !== null || ! $this->exists) {
            return $this->permissionMap ?? [];
        }

        $t = config('permission.table_names');
        $viaRoles = DB::table($t['model_has_roles'].' as m')
            ->join($t['role_has_permissions'].' as rp', 'rp.role_id', '=', 'm.role_id')
            ->join($t['permissions'].' as p', 'p.id', '=', 'rp.permission_id')
            ->where('m.model_type', static::class)->where('m.model_id', $this->getKey())
            ->select('m.team_id', 'p.name');
        $direct = DB::table($t['model_has_permissions'].' as m')
            ->join($t['permissions'].' as p', 'p.id', '=', 'm.permission_id')
            ->where('m.model_type', static::class)->where('m.model_id', $this->getKey())
            ->select('m.team_id', 'p.name');

        $map = [];
        foreach ($viaRoles->unionAll($direct)->get() as $row) {
            $map[(int) $row->team_id][$row->name] = true;
        }

        return $this->permissionMap = $map;
    }

    public function forgetGrants(): void
    {
        $this->permissionMap = null;
    }

    /**
     * With a delegation: granted on it or globally. Without one: granted
     * anywhere, for actions on things no delegation owns (polls, comments).
     */
    public function hasPermissionIn(string $permission, Delegation|int|string|null $delegation = null): bool
    {
        $map = $this->permissionMap();

        if ($delegation === null) {
            foreach ($map as $perms) {
                if (isset($perms[$permission])) {
                    return true;
                }
            }

            return false;
        }

        return isset($map[Permissions::GLOBAL_TEAM][$permission]) || isset($map[static::teamIdOf($delegation)][$permission]);
    }

    /** Holds this role bundle on exactly this delegation (not through a global grant). */
    public function hasBundleOn(string $bundle, Delegation|int|string $delegation): bool
    {
        $t = config('permission.table_names');

        return DB::table($t['model_has_roles'].' as m')->join($t['roles'].' as r', 'r.id', '=', 'm.role_id')
            ->where('m.model_type', static::class)->where('m.model_id', $this->getKey())
            ->where('r.name', $bundle)->where('m.team_id', static::teamIdOf($delegation))
            ->exists();
    }

    public function isGloballyGranted(string $permission): bool
    {
        return isset($this->permissionMap()[Permissions::GLOBAL_TEAM][$permission]);
    }

    /**
     * The one draft-visibility rule (gate view-drafts, Translation::visibleTo):
     * null = every delegation (translate granted globally), else the ids of the
     * delegations the user is a member of.
     *
     * @return int[]|null
     */
    public function draftDelegationIds(): ?array
    {
        if ($this->isGloballyGranted('translate')) {
            return null;
        }

        return array_values(array_filter(
            array_keys($this->permissionMap()),
            fn (int $id) => $id !== Permissions::GLOBAL_TEAM && ! empty($this->permissionMap()[$id]),
        ));
    }

    public function canViewDraftsOf(Delegation|int|string|null $delegation): bool
    {
        $ids = $this->draftDelegationIds();

        return $delegation !== null && ($ids === null || in_array(static::teamIdOf($delegation), $ids, true));
    }

    /**
     * The delegation this user votes for: the one they lead. Only the leader bundle
     * carries `vote` and an account leads at most one delegation, so there is at most
     * one; if old data still shows several, the account has no vote until that is fixed
     * rather than a silently chosen one.
     */
    public function votingDelegationId(): ?int
    {
        $ids = [];
        foreach ($this->permissionMap() as $team => $perms) {
            if ($team !== Permissions::GLOBAL_TEAM && isset($perms['vote'])) {
                $ids[] = (int) $team;
            }
        }

        return count($ids) === 1 ? $ids[0] : null;
    }

    /** Ids of the delegations this user leads (the leader bundle on that delegation itself, not a global grant). */
    public function leaderDelegationIds(): array
    {
        $t = config('permission.table_names');

        return DB::table($t['model_has_roles'].' as m')->join($t['roles'].' as r', 'r.id', '=', 'm.role_id')
            ->where('m.model_type', static::class)->where('m.model_id', $this->getKey())
            ->where('r.name', 'leader')->where('m.team_id', '!=', Permissions::GLOBAL_TEAM)
            ->pluck('m.team_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /** Holds any grant on exactly this delegation (not a global one). */
    public function isMemberOf(Delegation|int|string $delegation): bool
    {
        $id = static::teamIdOf($delegation);

        return $id !== Permissions::GLOBAL_TEAM && ! empty($this->permissionMap()[$id] ?? []);
    }

    /** No permission beyond `view` anywhere: the server refuses every write. */
    public function isReadOnly(): bool
    {
        foreach ($this->permissionMap() as $perms) {
            if (array_diff(array_keys($perms), ['view'])) {
                return false;
            }
        }

        return true;
    }

    /** Replace the grants the legacy role_id + team imply (see Permissions::legacyGrant). */
    public function syncLegacyGrants(): void
    {
        if ($this->role_id === null) {
            return;
        }

        $delegation = Delegation::findByTeam($this->team);
        $this->revokeRoles(Permissions::LEGACY_BUNDLES, everywhere: true);

        if ($grant = Permissions::legacyGrant((int) $this->role_id, (bool) $delegation)) {
            [$bundle, $own] = $grant;
            $this->grantRole($bundle, $own ? $delegation : null);
        }
    }
}

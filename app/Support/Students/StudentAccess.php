<?php

namespace App\Support\Students;

use App\Models\Delegation;
use App\Models\Student;
use App\Models\User;
use App\Support\Permissions;
use App\Support\Results\ResultsBoard;
use App\Support\Results\ResultsPublication;

/**
 * Who may write a student's profile and who may read its name, age and school.
 * Reading follows the results rule (ResultsBoard::visibleDelegationIds): the host and the
 * student's own delegation always, other delegations only once the results are published.
 */
final class StudentAccess
{
    /** Delegation ids this user may add or edit students in; null means every delegation. */
    public static function manageableDelegationIds(User $user): ?array
    {
        if ($user->isGloballyGranted('manage-exam')) {
            return null;
        }

        return array_values(array_map('intval', array_keys(array_filter(
            $user->permissionMap(),
            fn ($perms, $team) => $team !== Permissions::GLOBAL_TEAM && isset($perms['manage-students']),
            ARRAY_FILTER_USE_BOTH,
        ))));
    }

    public static function canManage(User $user, int $delegationId): bool
    {
        $ids = self::manageableDelegationIds($user);

        return $ids === null || in_array($delegationId, $ids, true);
    }

    /**
     * Delegations whose students appear on this user's list: their own delegations;
     * null (every delegation, with a filter) for the host.
     */
    public static function listDelegationIds(User $user): ?array
    {
        if ($user->isGloballyGranted('manage-exam')) {
            return null;
        }

        return array_values(array_map('intval', array_keys(array_filter(
            $user->permissionMap(),
            fn ($perms, $team) => $team !== Permissions::GLOBAL_TEAM && ! empty($perms),
            ARRAY_FILTER_USE_BOTH,
        ))));
    }

    /** @return list<int> */
    public static function visibleDelegationIds(User $user): array
    {
        return ResultsBoard::visibleDelegationIds($user, ResultsPublication::isPublished());
    }

    public static function canSee(User $user, Student $student): bool
    {
        return in_array((int) $student->delegation_id, self::visibleDelegationIds($user), true);
    }

    /** The delegations a user may pick when adding a student. */
    public static function delegationsFor(User $user)
    {
        $ids = self::manageableDelegationIds($user);

        return Delegation::when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->orderBy('name')->get();
    }
}

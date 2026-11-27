<?php

namespace App\Support;

use App\Models\AuditEvent;
use App\Models\Delegation;
use App\Models\User;

/**
 * Writes the unified audit trail. Call it inside the transaction of the change
 * it describes, so the trail and the data cannot disagree.
 */
final class Audit
{
    /** Keys whose values never reach the trail, at any depth. */
    private const SECRET_KEY = '/pass|secret|token|api[_-]?key|credential|authorization/i';

    /**
     * @param  string  $action  dotted verb, e.g. marks.update, moderation.state, grant.add
     * @param  string  $subjectType  short noun of what was acted on, e.g. mark, user, results
     */
    public static function record(
        string $action,
        string $subjectType,
        int|string|null $subjectId = null,
        Delegation|int|null $delegation = null,
        ?array $before = null,
        ?array $after = null,
        ?string $reason = null,
        User|false|null $actor = null,
    ): AuditEvent {
        $actor = $actor === false ? null : ($actor ?? auth()->user());

        return AuditEvent::create([
            'actor_id' => $actor?->id,
            'actor_name' => $actor?->name,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId === null ? null : (string) $subjectId,
            'delegation_id' => $delegation instanceof Delegation ? $delegation->id : $delegation,
            'before' => $before === null ? null : self::scrub($before),
            'after' => $after === null ? null : self::scrub($after),
            'reason' => $reason === null ? null : mb_substr($reason, 0, 255),
            'ip' => app()->runningInConsole() ? null : request()->ip(),
            'created_at' => now(),
        ]);
    }

    public static function scrub(array $data): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match(self::SECRET_KEY, $key)) {
                $out[$key] = '[hidden]';
            } else {
                $out[$key] = is_array($value) ? self::scrub($value) : $value;
            }
        }

        return $out;
    }
}

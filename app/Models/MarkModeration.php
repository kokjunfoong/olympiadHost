<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Moderation state of one delegation's marks in one section:
 * open (examiners edit) -> submitted (examiners locked, host may still edit)
 * -> moderated (locked for everyone until the host unlocks it with a reason).
 * No row means open.
 */
class MarkModeration extends Model
{
    public const OPEN = 'open';

    public const SUBMITTED = 'submitted';

    public const MODERATED = 'moderated';

    protected $fillable = ['delegation_id', 'section_id', 'state', 'changed_by', 'changed_at'];

    protected $casts = ['changed_at' => 'datetime'];

    public static function stateOf(int|string $delegationId, int|string $sectionId): string
    {
        return static::where('delegation_id', $delegationId)->where('section_id', $sectionId)->value('state') ?? self::OPEN;
    }

    /** Examiners edit only while open; the host (manage-exam) also while submitted; nobody once moderated. */
    public static function allowsEdit(string $state, User $user, int|string $delegationId): bool
    {
        return match ($state) {
            self::OPEN => true,
            self::SUBMITTED => $user->hasPermissionIn('manage-exam', $delegationId),
            default => false,
        };
    }

    /** The row for this pair, created if missing and locked until the transaction ends. */
    public static function lock(int|string $delegationId, int|string $sectionId): self
    {
        DB::table('mark_moderations')->insertOrIgnore([
            'delegation_id' => $delegationId, 'section_id' => $sectionId, 'state' => self::OPEN,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return static::where('delegation_id', $delegationId)->where('section_id', $sectionId)->lockForUpdate()->firstOrFail();
    }

    /**
     * Moves the state under a row lock and writes the audit row. Returns an error message,
     * or null when the move was made. $allowedFrom guards against a stale page.
     */
    public static function move(int|string $delegationId, int|string $sectionId, array $allowedFrom, string $to, User $by, ?string $reason = null): ?string
    {
        return DB::transaction(function () use ($delegationId, $sectionId, $allowedFrom, $to, $by, $reason) {
            $row = static::lock($delegationId, $sectionId);
            if (! in_array($row->state, $allowedFrom, true)) {
                return "The marks are {$row->state}; they cannot be moved to $to from there.";
            }

            MarkModerationEvent::create([
                'delegation_id' => $delegationId, 'section_id' => $sectionId, 'user_id' => $by->id,
                'from_state' => $row->state, 'to_state' => $to, 'reason' => $reason,
            ]);
            $row->update(['state' => $to, 'changed_by' => $by->id, 'changed_at' => now()]);

            return null;
        });
    }
}

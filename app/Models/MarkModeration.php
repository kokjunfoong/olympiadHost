<?php

namespace App\Models;

use App\Support\Audit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Moderation state of one delegation's marks in one section:
 * open (examiners edit) -> submitted (examiners locked, host may still edit)
 * -> moderated (locked for everyone until the host unlocks it with a reason).
 * A submitted pair is also reviewed: a reviewer approves it for the host or sends it back
 * (open again, with a reason); the host may only moderate approved marks. No row means open.
 */
class MarkModeration extends Model
{
    public const OPEN = 'open';

    public const SUBMITTED = 'submitted';

    public const MODERATED = 'moderated';

    public const APPROVED = 'approved';

    public const SENT_BACK = 'sent_back';

    protected $fillable = ['delegation_id', 'section_id', 'state', 'changed_by', 'changed_at', 'review_status', 'reviewed_by', 'review_reason', 'reviewed_at'];

    protected $casts = ['changed_at' => 'datetime', 'reviewed_at' => 'datetime'];

    /** approved, sent_back (marks are open again, with the reviewer's reason) or null (awaiting review / never reviewed). */
    public static function reviewOf(int|string $delegationId, int|string $sectionId): ?self
    {
        return static::where('delegation_id', $delegationId)->where('section_id', $sectionId)->first();
    }

    /**
     * A reviewer decision on submitted marks: approve keeps them submitted and ready for the host;
     * sending back reopens them for the grader and stores the reason. Returns an error message or null.
     */
    public static function review(int|string $delegationId, int|string $sectionId, bool $approve, User $by, ?string $reason = null): ?string
    {
        return DB::transaction(function () use ($delegationId, $sectionId, $approve, $by, $reason) {
            $row = static::lock($delegationId, $sectionId);
            if ($row->state !== self::SUBMITTED) {
                return __('moderation.err_not_submitted', ['state' => __('moderation.state_'.$row->state)]);
            }
            if ($row->review_status === self::APPROVED) {
                return __('moderation.err_already_approved');
            }
            $to = $approve ? self::APPROVED : self::SENT_BACK;
            Audit::record('moderation.review', 'moderation', $sectionId, (int) $delegationId, ['review' => $row->review_status, 'state' => $row->state], ['review' => $to, 'state' => $approve ? $row->state : self::OPEN], $reason, $by);
            $row->update([
                'review_status' => $to, 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'review_reason' => $approve ? null : $reason,
                'state' => $approve ? $row->state : self::OPEN, 'changed_by' => $by->id, 'changed_at' => now(),
            ]);

            return null;
        });
    }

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
                return __('moderation.err_cannot_move', ['state' => __('moderation.state_'.$row->state), 'to' => __('moderation.state_'.$to)]);
            }

            Audit::record('moderation.state', 'moderation', $sectionId, (int) $delegationId, ['state' => $row->state], ['state' => $to], $reason, $by);
            $row->update(['state' => $to, 'changed_by' => $by->id, 'changed_at' => now()] + ($to === self::MODERATED ? [] : ['review_status' => null, 'review_reason' => null]));

            return null;
        });
    }
}

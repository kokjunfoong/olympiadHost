<?php

namespace App\Support\Results;

use App\Models\Delegation;
use App\Models\MarkModeration;
use App\Models\AuditEvent;
use App\Models\Section;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/** Publishing the results: host-only, audited, and gated on every pair being moderated. */
final class ResultsPublication
{
    public const PUBLISH = 'results.publish';

    public const UNPUBLISH = 'results.unpublish';

    /** The newest publish or unpublish event in the audit trail is the state; none means unpublished. */
    public static function isPublished(): bool
    {
        return AuditEvent::latestOf([self::PUBLISH, self::UNPUBLISH])?->action === self::PUBLISH;
    }

    /** @return list<array{delegation:string,section:string,state:string}> the pairs not yet moderated */
    public static function pending(): array
    {
        $states = MarkModeration::all()->mapWithKeys(fn ($m) => [$m->delegation_id.'-'.$m->section_id => $m->state]);
        $sections = Section::official()->orderBy('id')->get(['id', 'title']);
        $pending = [];
        foreach (Delegation::orderBy('id')->get(['id', 'name']) as $d) {
            foreach ($sections as $s) {
                $state = $states[$d->id.'-'.$s->id] ?? MarkModeration::OPEN;
                if ($state !== MarkModeration::MODERATED) {
                    $pending[] = ['delegation' => $d->name, 'section' => $s->title, 'state' => $state];
                }
            }
        }

        return $pending;
    }

    /** Returns an error message, or null when the results are now published. */
    public static function publish(User $by, ?string $overrideReason): ?string
    {
        return DB::transaction(function () use ($by, $overrideReason) {
            if (self::isPublished()) {
                return 'The results are already published.';
            }
            $pending = count(self::pending());
            $reason = trim((string) $overrideReason);
            if ($pending > 0 && $reason === '') {
                return "$pending delegation and section pairs are not moderated yet. Moderate them, or confirm the override with a reason.";
            }
            Audit::record(self::PUBLISH, 'results', null, null, ['published' => false], ['published' => true, 'pending_pairs' => $pending], $pending > 0 ? $reason : null, $by);

            return null;
        });
    }

    public static function unpublish(User $by, string $reason): ?string
    {
        return DB::transaction(function () use ($by, $reason) {
            if (! self::isPublished()) {
                return 'The results are not published.';
            }
            Audit::record(self::UNPUBLISH, 'results', null, null, ['published' => true], ['published' => false], $reason, $by);

            return null;
        });
    }
}

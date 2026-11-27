<?php

namespace App\Support;

use App\Events\PollStateChanged;
use App\Events\VoteChanged;
use App\Models\Poll;
use Throwable;

/** Pushes poll changes to listeners; a dead broadcaster must never fail the request, pages fall back to polling. */
final class LivePolls
{
    public static function votes(Poll $poll): void
    {
        self::send(fn () => event(VoteChanged::for($poll)));
    }

    public static function state(Poll $poll, bool $deleted = false): void
    {
        self::send(fn () => event(PollStateChanged::for($poll, $deleted)));
    }

    private static function send(callable $dispatch): void
    {
        try {
            $dispatch();
        } catch (Throwable $e) {
            report($e);
        }
    }
}

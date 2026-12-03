<?php

namespace App\Ai\AnswerReading;

use App\Ai\Limits\FeatureLimits;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

/** Rate and cost guards of answer sheet reading; returns a friendly refusal or null. */
final class ReadingLimits
{
    public const FEATURE = 'answer_reading';

    public function refusal(User $user): ?string
    {
        // Counted before the budget checks so a flood of refused requests is throttled too.
        $key = 'answer-reading:'.$user->getKey();
        if (RateLimiter::tooManyAttempts($key, (int) config('ai.answer_reading.per_minute', 5))) {
            return __('ai.reading_too_quick');
        }
        RateLimiter::hit($key, 60);

        // Readings on the server's keys today; own-key readings skip this check (FeatureLimits::guarded).
        $daily = (int) config('ai.answer_reading.daily_per_user', 10);
        if ($daily > 0 && FeatureLimits::callsToday(self::FEATURE, $user) >= $daily) {
            return __('ai.reading_daily_allowance');
        }

        $cap = (float) config('ai.answer_reading.daily_cost_cap', 10.0);
        $spent = FeatureLimits::spentToday(self::FEATURE);
        if ($cap > 0 && $spent >= $cap) {
            return __('ai.reading_cost_limit');
        }

        return null;
    }
}

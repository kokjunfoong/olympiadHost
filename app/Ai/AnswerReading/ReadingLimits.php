<?php

namespace App\Ai\AnswerReading;

use App\Models\AiUsageLog;
use App\Models\AnswerReading;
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
            return 'You are reading sheets too quickly. Please wait a minute and try again.';
        }
        RateLimiter::hit($key, 60);

        $daily = (int) config('ai.answer_reading.daily_per_user', 200);
        $mine = AnswerReading::where('user_id', $user->getKey())->where('created_at', '>=', now()->startOfDay())->count();
        if ($mine >= $daily) {
            return 'You have read your allowance of answer sheets for today. It resets tomorrow.';
        }

        $cap = (float) config('ai.answer_reading.daily_cost_cap', 10.0);
        $spent = (float) AiUsageLog::where('feature', self::FEATURE)->where('created_at', '>=', now()->startOfDay())->sum('cost');
        if ($cap > 0 && $spent >= $cap) {
            return 'Answer sheet reading has reached its daily cost limit. Please enter marks by hand or try again tomorrow.';
        }

        return null;
    }
}

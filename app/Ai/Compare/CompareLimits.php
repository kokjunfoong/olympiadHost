<?php

namespace App\Ai\Compare;

use App\Models\AiUsageLog;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

/** Abuse and cost guards for comparing models; a comparison makes one paid call per model. */
final class CompareLimits
{
    public const FEATURE = 'translation';

    public static function minModels(): int
    {
        return 2;
    }

    public static function maxModels(): int
    {
        return max(2, (int) config('ai.compare.max_models', 3));
    }

    /** Checked once when a comparison starts; counts the start whether or not it is refused. */
    public function startRefusal(User $user): ?string
    {
        $key = 'compare:'.$user->getKey();
        if (RateLimiter::tooManyAttempts($key.':minute', (int) config('ai.compare.per_minute', 2))) {
            return 'You are comparing too quickly. Please wait a minute and try again.';
        }
        RateLimiter::hit($key.':minute', 60);

        $perDay = (int) config('ai.compare.daily_runs_per_user', 10);
        if (RateLimiter::tooManyAttempts($key.':day', $perDay)) {
            return "You have used your $perDay model comparisons for today. A single AI translation still works.";
        }
        RateLimiter::hit($key.':day', 86400);

        return $this->costRefusal($user);
    }

    /** Checked before every model call, so a cap reached mid-comparison stops the remaining models. */
    public function costRefusal(User $user): ?string
    {
        $today = AiUsageLog::where('feature', self::FEATURE)->where('created_at', '>=', now()->startOfDay());

        $perUser = (float) config('ai.compare.daily_cost_per_user', 0.50);
        if ($perUser > 0 && (float) (clone $today)->where('user_id', $user->getKey())->sum('cost') >= $perUser) {
            return 'You have reached your daily AI translation spending limit. It resets tomorrow.';
        }

        $cap = (float) config('ai.compare.daily_cost_cap', 5.00);
        if ($cap > 0 && (float) $today->sum('cost') >= $cap) {
            return 'AI translation has reached its daily limit for everyone. Please try again tomorrow.';
        }

        return null;
    }
}

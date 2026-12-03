<?php

namespace App\Ai\Compare;

use App\Ai\Limits\FeatureLimits;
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

    /**
     * Checked once when a comparison starts; counts the start whether or not it is refused. With $ownKey
     * (every picked model runs on the user's own key) only the per-minute limit applies.
     */
    public function startRefusal(User $user, bool $ownKey = false): ?string
    {
        $key = 'compare:'.$user->getKey();
        if (RateLimiter::tooManyAttempts($key.':minute', (int) config('ai.compare.per_minute', 2))) {
            return __('ai.compare_too_quick');
        }
        RateLimiter::hit($key.':minute', 60);
        if ($ownKey) {
            return null;
        }

        // 0 turns the daily cap off, like every other cap in config/ai.php.
        $perDay = (int) config('ai.compare.daily_runs_per_user', 5);
        if ($perDay > 0 && RateLimiter::tooManyAttempts($key.':day', $perDay)) {
            return __('ai.compare_daily_runs', ['count' => $perDay]);
        }
        RateLimiter::hit($key.':day', 86400);

        return $this->costRefusal($user);
    }

    /** Checked before every model call: the translation call cap (comparisons are translation calls) and the cost caps. */
    public function stepRefusal(User $user): ?string
    {
        return (new FeatureLimits)->callRefusal($user, self::FEATURE, (int) config('ai.limits.translation.daily_calls_per_user', 30))
            ?? $this->costRefusal($user);
    }

    /** Checked before every model call, so a cap reached mid-comparison stops the remaining models. */
    public function costRefusal(User $user): ?string
    {
        return (new FeatureLimits)->costRefusal(
            $user, self::FEATURE, (float) config('ai.compare.daily_cost_per_user', 0.50), (float) config('ai.compare.daily_cost_cap', 5.00),
        );
    }
}

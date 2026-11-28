<?php

namespace App\Ai\Limits;

use App\Ai\AiAccess;
use App\Models\AiUsageLog;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Shared rate and cost guards of the paid AI features: per-user calls per minute, per-user
 * daily cost and global daily cost, configured per feature in config('ai.limits').
 */
final class FeatureLimits
{
    /** Feature => lang key of the name shown in refusals. */
    public const LABELS = [
        'translation' => 'ai.label_translation',
        'critique' => 'ai.label_critique',
        'comment_grouping' => 'ai.label_comment_grouping',
    ];

    /**
     * USD the feature cost today, one user's share when $user is given. Calls of a model with no
     * price are counted at config('ai.fallback_price') so an unpriced model cannot skip the caps.
     */
    public static function spentToday(string $feature, ?User $user = null): float
    {
        $in = (float) config('ai.fallback_price.input', 0);
        $out = (float) config('ai.fallback_price.output', 0);
        $query = AiUsageLog::where('feature', $feature)->where('created_at', '>=', now()->startOfDay());
        if ($user) {
            $query->where('user_id', $user->getKey());
        }

        return (float) $query->selectRaw('COALESCE(SUM(COALESCE(cost, (input_tokens * ? + output_tokens * ?) / 1000000.0)), 0) as spent', [$in, $out])->value('spent');
    }

    /** Checked before every call of a config('ai.limits') feature; counts the call whether or not it is refused. */
    public function refusal(User $user, string $feature): ?string
    {
        $limits = (array) config("ai.limits.$feature", []);
        $label = self::label($feature);

        // Counted before the budget checks so a flood of refused requests is throttled too.
        $key = "ai-limit:$feature:".$user->getKey();
        if (RateLimiter::tooManyAttempts($key, max(1, (int) ($limits['per_minute'] ?? 5)))) {
            return __('ai.limit_too_quick', ['label' => $label]);
        }
        RateLimiter::hit($key, 60);

        return $this->costRefusal($user, $feature, (float) ($limits['daily_cost_per_user'] ?? 0), (float) ($limits['daily_cost_cap'] ?? 0));
    }

    /** The two cost caps alone; a cap of 0 is off. */
    public function costRefusal(User $user, string $feature, float $perUser, float $cap): ?string
    {
        $label = self::label($feature);
        if ($perUser > 0 && self::spentToday($feature, $user) >= $perUser) {
            return __('ai.limit_user_daily', ['label' => $label]);
        }
        if ($cap > 0 && self::spentToday($feature) >= $cap) {
            return __('ai.limit_global_daily', ['label' => $label]);
        }

        return null;
    }

    /**
     * Runs $refusal then $call while holding this user's lock for the feature, so parallel requests of
     * one user cannot all pass the checks before any cost is logged: the cap is overshot by at most
     * the one call in flight. The global cap is guarded by config('ai.concurrent_calls') slots per
     * feature, so everyone together overshoots it by at most that many calls.
     * Returns the refusal shown to the user, or null after $call ran (its exceptions pass through).
     *
     * @param  Closure(): ?string  $refusal
     */
    public function guarded(User $user, string $feature, Closure $refusal, Closure $call): ?string
    {
        if (AiAccess::denied($user)) {
            return AiAccess::refusal();
        }
        $label = self::label($feature);
        $mine = Cache::lock("ai-run:$feature:user:".$user->getKey(), self::lockSeconds());
        if (! $mine->get()) {
            return __('ai.limit_still_running', ['label' => $label]);
        }

        try {
            if ($message = $refusal()) {
                return $message;
            }
            $slot = $this->slot($feature);
            if (! $slot) {
                return __('ai.limit_busy', ['label' => $label]);
            }
            try {
                $call();

                return null;
            } finally {
                $slot->release();
            }
        } finally {
            $mine->release();
        }
    }

    private function slot(string $feature): ?Lock
    {
        for ($i = 0; $i < max(1, (int) config('ai.concurrent_calls', 3)); $i++) {
            $lock = Cache::lock("ai-run:$feature:slot:$i", self::lockSeconds());
            if ($lock->get()) {
                return $lock;
            }
        }

        return null;
    }

    /** Longer than a primary plus a fallback call with retries, so a lock outlives its call; a crashed request frees it at expiry. */
    private static function lockSeconds(): int
    {
        return 2 * (int) config('ai.timeout', 30) * (1 + max(0, (int) config('ai.retries', 1))) + 30;
    }

    public static function label(string $feature): string
    {
        return isset(self::LABELS[$feature]) ? __(self::LABELS[$feature]) : __('ai.label_generic', ['name' => str_replace('_', ' ', $feature)]);
    }
}

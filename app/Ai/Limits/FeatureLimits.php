<?php

namespace App\Ai\Limits;

use App\Models\AiUsageLog;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Shared rate and cost guards of the paid AI features: per-user calls per minute, per-user
 * daily cost and global daily cost, configured per feature in config('ai.limits').
 */
final class FeatureLimits
{
    /** Feature => the name shown in refusals. */
    public const LABELS = [
        'translation' => 'AI translation',
        'critique' => 'AI critique',
        'comment_grouping' => 'AI comment grouping',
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
            return "You are using $label too quickly. Please wait a minute and try again.";
        }
        RateLimiter::hit($key, 60);

        return $this->costRefusal($user, $feature, (float) ($limits['daily_cost_per_user'] ?? 0), (float) ($limits['daily_cost_cap'] ?? 0));
    }

    /** The two cost caps alone; a cap of 0 is off. */
    public function costRefusal(User $user, string $feature, float $perUser, float $cap): ?string
    {
        $label = self::label($feature);
        if ($perUser > 0 && self::spentToday($feature, $user) >= $perUser) {
            return "You have reached your daily $label spending limit. It resets tomorrow.";
        }
        if ($cap > 0 && self::spentToday($feature) >= $cap) {
            return ucfirst($label).' has reached its daily limit for everyone. Please try again tomorrow.';
        }

        return null;
    }

    public static function label(string $feature): string
    {
        return self::LABELS[$feature] ?? 'AI '.str_replace('_', ' ', $feature);
    }
}

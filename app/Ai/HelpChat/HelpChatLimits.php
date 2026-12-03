<?php

namespace App\Ai\HelpChat;

use App\Ai\Limits\FeatureLimits;
use App\Models\AiUsageLog;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

/** The help chat's abuse and cost guards; each returns a friendly refusal or null. */
final class HelpChatLimits
{
    public const FEATURE = 'help_chat';

    public function refusal(User $user, string $text): ?string
    {
        return $this->inputRefusal($text) ?? $this->budgetRefusal($user);
    }

    /** The question itself: not empty, not too long. Checked for every question, own key or not. */
    public function inputRefusal(string $text): ?string
    {
        $max = (int) config('ai.help_chat.max_chars', 1000);
        if ($text === '') {
            return 'Please type a question first.';
        }
        if (mb_strlen($text) > $max) {
            return "Please keep your question under $max characters.";
        }

        return null;
    }

    /** Rate, call, token and cost caps of the server's keys; skipped for a call on the user's own key. */
    public function budgetRefusal(User $user): ?string
    {
        // Counted before the budget checks so a flood of refused requests is throttled too.
        $key = 'help-chat:'.$user->getKey();
        if (RateLimiter::tooManyAttempts($key, (int) config('ai.help_chat.per_minute', 10))) {
            return 'You are sending questions too quickly. Please wait a minute and try again.';
        }
        RateLimiter::hit($key, 60);

        if ($message = (new FeatureLimits)->callRefusal($user, self::FEATURE, (int) config('ai.help_chat.daily_calls_per_user', 30))) {
            return $message;
        }

        $today = AiUsageLog::where('feature', self::FEATURE)->where('created_at', '>=', now()->startOfDay())->where('user_key', false);

        $budget = (int) config('ai.help_chat.daily_tokens_per_user', 40000);
        $used = (int) (clone $today)->where('user_id', $user->getKey())->selectRaw('COALESCE(SUM(input_tokens + output_tokens), 0) as t')->value('t');
        if ($used >= $budget) {
            return 'You have used your help chat allowance for today. It resets tomorrow; the help icons on each page still work.';
        }

        $cap = (float) config('ai.help_chat.daily_cost_cap', 2.0);
        if ($cap > 0 && FeatureLimits::spentToday(self::FEATURE) >= $cap) {
            return 'The help chat has reached its daily limit for everyone. Please try again tomorrow; the help icons on each page still work.';
        }

        return null;
    }
}

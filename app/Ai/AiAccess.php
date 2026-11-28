<?php

namespace App\Ai;

use App\Models\User;

/**
 * Who may use AI features at all. Checked by every AiClient's available() (which hides the buttons and
 * pickers) and before every call, so a user with users.ai_disabled (login-page generated test teams)
 * can neither see nor run any AI feature.
 */
final class AiAccess
{
    /** English source text; refusal() returns it in the user's language. */
    public const REFUSAL = 'AI features are turned off for this account.';

    public static function refusal(): string
    {
        return __('common.ai_disabled');
    }

    public static function denied(?User $user = null): bool
    {
        $user ??= auth()->user();

        return $user instanceof User && (bool) $user->ai_disabled;
    }
}

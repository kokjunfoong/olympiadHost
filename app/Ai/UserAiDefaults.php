<?php

namespace App\Ai;

use App\Ai\Exceptions\ModelNotApproved;
use App\Models\User;
use App\Models\UserAiDefault;
use App\Support\GuestSession;
use Illuminate\Validation\ValidationException;

/** Each user's own default model per feature. Writes only that user's row. */
final class UserAiDefaults
{
    public function __construct(private ModelAllowlist $allowlist, private AiSettings $settings) {}

    /** @return list<string> */
    public function featuresFor(User $user): array
    {
        if ($user->ai_disabled || GuestSession::active()) {
            return [];
        }

        return array_values(array_filter(
            $this->settings->features(),
            fn (string $feature) => $this->canUse($user, $feature),
        ));
    }

    public function set(User $user, string $feature, string $choice): void
    {
        $this->guard($user, $feature);
        $choice = trim($choice);
        $match = $this->allowlist->for($feature)->first(fn ($row) => $row->provider.'|'.$row->model === $choice);
        if ($match === null) {
            throw ValidationException::withMessages(['choice' => ModelNotApproved::MESSAGE]);
        }

        UserAiDefault::updateOrCreate(
            ['user_id' => $user->id, 'feature' => $feature],
            ['provider' => $match->provider, 'model' => $match->model],
        );
    }

    public function clear(User $user, string $feature): void
    {
        $this->guard($user, $feature);
        UserAiDefault::where('user_id', $user->id)->where('feature', $feature)->delete();
    }

    /**
     * @return list<array{feature:string,label:string,yours:?string,global:?string,settings:?string,stale:bool}>
     */
    public function rows(User $user): array
    {
        $rows = [];
        foreach ($this->featuresFor($user) as $feature) {
            $yours = $this->allowlist->userDefault($feature);
            $global = $this->allowlist->globalDefault($feature);
            $saved = $this->allowlist->savedDefault($feature);
            $configured = $this->settings->for($feature);
            $rows[] = [
                'feature' => $feature,
                'label' => (string) __('ai.feature_'.$feature),
                'yours' => $yours ? $this->allowlist->label($yours->provider, $yours->model) : null,
                'global' => $global ? $this->allowlist->label($global->provider, $global->model) : null,
                'settings' => $configured->provider !== 'none' && $configured->model !== ''
                    ? $this->allowlist->label($configured->provider, $configured->model) : null,
                'stale' => $saved !== null && $yours === null,
            ];
        }

        return $rows;
    }

    private function guard(User $user, string $feature): void
    {
        if (GuestSession::active() || $user->ai_disabled || ! in_array($feature, $this->featuresFor($user), true)) {
            abort(403);
        }
    }

    private function canUse(User $user, string $feature): bool
    {
        return match ($feature) {
            'translation', 'critique' => $user->hasPermissionIn('translate'),
            'comment_grouping' => $user->isGloballyGranted('manage-polls'),
            'help_chat' => $user->permissionMap() !== [],
            'answer_reading' => $user->hasPermissionIn('grade'),
            default => false,
        };
    }
}

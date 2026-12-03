<?php

namespace App\Ai;

use App\Ai\Exceptions\ModelNotApproved;
use App\Models\AiFeatureModel;
use App\Models\User;
use App\Models\UserAiDefault;
use App\Support\GuestSession;
use Illuminate\Support\Collection;

/** The models the host approved per feature, and the check that a user's pick is one of them. */
final class ModelAllowlist
{
    private ?ModelCatalog $catalog = null;

    /** @return Collection<int,AiFeatureModel> default first, then provider and model order */
    public function for(string $feature): Collection
    {
        return AiFeatureModel::where('feature', $feature)
            ->orderByDesc('is_default')->orderBy('provider')->orderBy('model')->get()
            ->filter(fn ($row) => ProviderKeys::usable($row->provider))
            ->filter(fn ($row) => ! config("ai.features.$feature.vision") || $this->catalog()->isVision($row->provider, $row->model))
            ->values();
    }

    private function catalog(): ModelCatalog
    {
        return $this->catalog ??= new ModelCatalog;
    }

    /** The preselected choice: the user's own default when it is still offered, else the global default. */
    public function default(string $feature): ?ModelChoice
    {
        $allowed = $this->for($feature);

        return $this->defaultFrom($allowed, $this->savedDefault($feature));
    }

    /** The host's marked default, else the first approved model. Null when nothing is approved. */
    public function globalDefault(string $feature): ?ModelChoice
    {
        return $this->globalDefaultFrom($this->for($feature));
    }

    /**
     * The signed-in user's default, only while that model is still approved for the feature
     * (and vision-capable when the feature needs it). A guest session shares one account row,
     * so it never reads a default from there.
     */
    public function userDefault(string $feature): ?ModelChoice
    {
        return $this->userDefaultFrom($this->for($feature), $this->savedDefault($feature));
    }

    /** @param  Collection<int,AiFeatureModel>  $allowed the list from for() */
    public function globalDefaultFrom(Collection $allowed): ?ModelChoice
    {
        $row = $allowed->first();

        return $row ? new ModelChoice($row->provider, $row->model, false, ModelChoice::GLOBAL) : null;
    }

    /** @param  Collection<int,AiFeatureModel>  $allowed the list from for() */
    public function userDefaultFrom(Collection $allowed, ?UserAiDefault $saved): ?ModelChoice
    {
        if ($saved === null) {
            return null;
        }
        $match = $allowed->first(fn ($row) => $row->provider === $saved->provider && $row->model === $saved->model);

        return $match ? new ModelChoice($match->provider, $match->model, false, ModelChoice::USER) : null;
    }

    /** @param  Collection<int,AiFeatureModel>  $allowed the list from for() */
    public function defaultFrom(Collection $allowed, ?UserAiDefault $saved): ?ModelChoice
    {
        return $this->userDefaultFrom($allowed, $saved) ?? $this->globalDefaultFrom($allowed);
    }

    /** The stored row even when the model is no longer offered, so the picker can say so. */
    public function savedDefault(string $feature): ?UserAiDefault
    {
        $user = auth()->user();
        if (! $user instanceof User || GuestSession::active()) {
            return null;
        }

        return UserAiDefault::where('user_id', $user->id)->where('feature', $feature)->first();
    }

    public function label(string $provider, string $model): string
    {
        $adapters = $this->catalog()->adapters();

        return ($adapters[$provider]['label'] ?? $provider).' / '.$model;
    }

    /**
     * Turn a submitted "provider|model" into a choice. No allowlist means no override (feature settings apply).
     * With an allowlist: an explicit pick (the preselected default submitted back is not a pick), else the user's default, else the global default.
     * Anything not on the list is a 422.
     */
    public function resolve(string $feature, mixed $raw): ?ModelChoice
    {
        $allowed = $this->for($feature);
        if ($allowed->isEmpty()) {
            return null;
        }
        $default = $this->defaultFrom($allowed, $this->savedDefault($feature));
        if ($raw === null || $raw === '') {
            return $default;
        }

        $match = is_string($raw)
            ? $allowed->first(fn ($row) => $row->provider.'|'.$row->model === $raw)
            : null;
        if ($match === null) {
            throw new ModelNotApproved;
        }
        if ($default !== null && $default->key() === $raw) {
            return $default;
        }

        return new ModelChoice($match->provider, $match->model, true, ModelChoice::PICK);
    }
}

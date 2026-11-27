<?php

namespace App\Ai;

use App\Ai\Exceptions\ModelNotApproved;
use App\Models\AiFeatureModel;
use Illuminate\Support\Collection;

/** The models the host approved per feature, and the check that a user's pick is one of them. */
final class ModelAllowlist
{
    /** @return Collection<int,AiFeatureModel> default first, then provider and model order */
    public function for(string $feature): Collection
    {
        return AiFeatureModel::where('feature', $feature)
            ->orderByDesc('is_default')->orderBy('provider')->orderBy('model')->get()
            ->filter(fn ($row) => ProviderKeys::isSet($row->provider))
            ->values();
    }

    /** The preselected choice: the marked default, else the first approved model. */
    public function default(string $feature): ?ModelChoice
    {
        $row = $this->for($feature)->first();

        return $row ? new ModelChoice($row->provider, $row->model, false) : null;
    }

    /**
     * Turn a submitted "provider|model" into a choice. No allowlist means no override (feature settings apply).
     * With an allowlist, nothing submitted means its default; anything not on the list is a 422.
     */
    public function resolve(string $feature, mixed $raw): ?ModelChoice
    {
        $allowed = $this->for($feature);
        if ($allowed->isEmpty()) {
            return null;
        }
        if ($raw === null || $raw === '') {
            return $this->default($feature);
        }

        $match = is_string($raw)
            ? $allowed->first(fn ($row) => $row->provider.'|'.$row->model === $raw)
            : null;
        if ($match === null) {
            throw new ModelNotApproved();
        }

        return new ModelChoice($match->provider, $match->model, true);
    }
}

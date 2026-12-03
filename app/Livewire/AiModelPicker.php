<?php

namespace App\Livewire;

use App\Ai\ModelAllowlist;
use App\Ai\UserAiDefaults;
use App\Models\User;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** The model picker plus the signed-in user's own default for that feature. */
class AiModelPicker extends Component
{
    #[Locked]
    public string $feature;

    #[Locked]
    public string $name;

    #[Locked]
    public string $labelClass = 'text-gray-700 dark:text-gray-200';

    public string $choice = '';

    public ?string $notice = null;

    public function mount(string $feature, string $name, string $labelClass = 'text-gray-700 dark:text-gray-200'): void
    {
        $this->feature = $feature;
        $this->name = $name;
        $this->labelClass = $labelClass;
        $this->choice = app(ModelAllowlist::class)->default($feature)?->key() ?? '';
    }

    public function setDefault(UserAiDefaults $defaults): void
    {
        $defaults->set($this->user(), $this->feature, $this->choice);
        $this->notice = __('ai.default_saved');
    }

    public function clearDefault(UserAiDefaults $defaults): void
    {
        $defaults->clear($this->user(), $this->feature);
        $this->choice = app(ModelAllowlist::class)->globalDefault($this->feature)?->key() ?? '';
        $this->notice = __('ai.default_cleared');
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(ModelAllowlist $allowlist, UserAiDefaults $defaults)
    {
        $allowed = $allowlist->for($this->feature);
        $saved = $allowlist->savedDefault($this->feature);
        $userChoice = $allowlist->userDefaultFrom($allowed, $saved);
        $user = auth()->user();

        return view('livewire.ai-model-picker', [
            'allowed' => $allowed,
            'stale' => $saved !== null && $userChoice === null,
            'userKey' => $userChoice?->key(),
            'globalKey' => $allowlist->globalDefaultFrom($allowed)?->key(),
            'canSetDefault' => $allowed->count() > 1 && $user instanceof User
                && in_array($this->feature, $defaults->featuresFor($user), true),
            'labels' => $allowed->mapWithKeys(fn ($row) => [
                $row->provider.'|'.$row->model => $allowlist->label($row->provider, $row->model),
            ]),
        ]);
    }
}

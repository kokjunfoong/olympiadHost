<?php

namespace App\Livewire;

use App\Ai\UserAiDefaults;
use App\Models\User;
use Livewire\Component;

/** Profile list of this user's AI defaults. Clearing one writes only their row. */
class AiDefaults extends Component
{
    public function clearDefault(string $feature, UserAiDefaults $defaults): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        $defaults->clear($user, $feature);
    }

    public function render(UserAiDefaults $defaults)
    {
        $user = auth()->user();

        return view('livewire.ai-defaults', [
            'rows' => $user instanceof User ? $defaults->rows($user) : [],
        ]);
    }
}

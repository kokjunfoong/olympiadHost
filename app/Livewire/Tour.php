<?php

namespace App\Livewire;

use App\Support\Tour\TourSteps;
use Livewire\Component;

/**
 * The first-login tour. Marking it done or restarting it writes only the
 * user's own tour columns, so read-only users may call both (AppServiceProvider).
 */
class Tour extends Component
{
    public bool $autostart = false;

    public function mount(): void
    {
        $user = auth()->user();
        $this->autostart = $user !== null && $user->needsTour() && TourSteps::for($user) !== [];
        if ($this->autostart) {
            // Shown once: a reload, a locale switch or closing the tab counts as dismissing it.
            // The user can still start it again from the menu (restart()).
            $this->complete();
        }
    }

    public function complete(): void
    {
        $user = auth()->user() ?? abort(403);

        $user->forceFill(['tour_version' => (int) config('olym.tour_version', 1), 'tour_completed_at' => now()])->save();
    }

    public function restart(): void
    {
        $user = auth()->user() ?? abort(403);

        $user->forceFill(['tour_version' => null, 'tour_completed_at' => null])->save();
    }

    public function render()
    {
        $user = auth()->user();
        $steps = $user ? TourSteps::for($user) : [];
        return view('livewire.tour', [
            'steps' => $steps,
            'autostart' => $this->autostart,
        ]);
    }
}

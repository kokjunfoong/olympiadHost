<?php

namespace App\Livewire;

use App\Support\GuestSession;
use App\Support\Tour\TourSteps;
use Livewire\Component;

/**
 * The first-login tour. Marking it done or restarting it writes only the
 * user's own tour columns, so read-only users may call both (AppServiceProvider).
 */
class Tour extends Component
{
    public function complete(): void
    {
        $user = auth()->user() ?? abort(403);
        if (GuestSession::active()) {
            session()->put(GuestSession::TOUR_DONE, true);

            return;
        }

        $user->forceFill(['tour_version' => (int) config('olym.tour_version', 1), 'tour_completed_at' => now()])->save();
    }

    public function restart(): void
    {
        $user = auth()->user() ?? abort(403);
        if (GuestSession::active()) {
            session()->forget(GuestSession::TOUR_DONE);

            return;
        }

        $user->forceFill(['tour_version' => null, 'tour_completed_at' => null])->save();
    }

    public function render()
    {
        $user = auth()->user();
        $steps = $user ? TourSteps::for($user) : [];

        return view('livewire.tour', [
            'steps' => $steps,
            'autostart' => $steps !== [] && (GuestSession::active() ? ! session(GuestSession::TOUR_DONE) : $user->needsTour()),
        ]);
    }
}

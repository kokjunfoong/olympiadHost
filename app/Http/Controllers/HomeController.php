<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Providers\RouteServiceProvider;
use App\Support\GuestSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\View;

class HomeController extends Controller
{
    /** Anchor of the login-page team generator; the overview links there. */
    public const TEAM_GENERATOR_ID = 'team-generator';

    public function index(): RedirectResponse|View
    {
        if (Auth::check()) {
            return redirect(RouteServiceProvider::home());
        }

        if (config('olym.home') === 'login') {
            return redirect()->route('login');
        }

        return view('home', [
            'showGenerator' => (bool) config('olym.team_generator.enabled'),
            'generatorUrl' => route('login').'#'.self::TEAM_GENERATOR_ID,
            'showGuest' => $this->guestUser() instanceof User,
            'cards' => ['sections', 'translation', 'voting', 'grading', 'results', 'permissions'],
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $user = $this->guestUser();
        if (! $user instanceof User) {
            abort(404);
        }

        Auth::login($user, false);
        $request->session()->regenerate();
        GuestSession::start($request);

        return redirect(RouteServiceProvider::home());
    }

    /**
     * The one account guest login may use, or null when it must not proceed.
     * The account must be read-only and have AI off.
     * Expired matches LoginForm: expires_at null, or still strictly in the future.
     */
    private function guestUser(): ?User
    {
        if (! config('olym.guest_login')) {
            return null;
        }

        $email = Str::lower(trim((string) config('olym.demo_readonly_email')));
        if ($email === '') {
            return null;
        }

        $users = User::query()->whereRaw('lower(email) = ?', [$email])->limit(2)->get();
        $user = $users->count() === 1 ? $users->first() : null;
        // AI must be off too: anonymous visitors would otherwise spend the shared provider quota.
        if (! $user instanceof User || ! $user->isReadOnly() || ! $user->ai_disabled) {
            return null;
        }

        if ($user->expires_at && now()->gte($user->expires_at)) {
            return null;
        }

        return $user;
    }
}

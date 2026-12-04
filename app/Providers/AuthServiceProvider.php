<?php

namespace App\Providers;

use App\Models\Delegation;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        //
    ];

    /**
     * Each permission is a gate taking an optional delegation (model or id):
     * `can:grade,delegation_id`, `@can('translate', $delegation)`.
     * The host holds every permission on every delegation through its bundle,
     * so no Gate::before bypass is needed.
     */
    public function boot(): void
    {
        foreach (Permissions::ALL as $permission) {
            Gate::define($permission, fn (User $user, $delegation = null) => $user->hasPermissionIn($permission, $delegation));
        }

        // A delegation's translation drafts: its own members and global translators only.
        Gate::define('view-drafts', fn (User $user, $delegation) => $user->canViewDraftsOf($delegation));

        // Marks and answer sheets before release: members of that delegation, or a global grader,
        // host or reviewer. A global read-only or participant grant does not open every delegation's
        // marks (it is `view` everywhere, meant for official content). No delegation: global ones only.
        Gate::define('view-sheets', function (User $user, $delegation = null) {
            if ($user->isGloballyGranted('grade') || $user->isGloballyGranted('manage-exam') || $user->isGloballyGranted('review')) {
                return true;
            }

            return $delegation !== null && $user->hasPermissionIn('view', $delegation) && $user->isMemberOf($delegation);
        });

        // Whether the user may upload at all; the delegation of the chosen student is checked in the controller.
        Gate::define('upload-submissions', fn (User $user) => $user->hasPermissionIn('grade') || $user->hasPermissionIn('manage-exam'));

        Gate::define('upload-images', fn (User $user) => $user->hasPermissionIn('set-questions')
            || $user->hasPermissionIn('translate') || $user->hasPermissionIn('manage-exam'));
    }
}

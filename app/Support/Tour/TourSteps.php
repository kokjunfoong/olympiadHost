<?php

namespace App\Support\Tour;

use App\Livewire\HelpChat;
use App\Models\User;

/**
 * The first-login tour, built from what the user can actually do. Each step
 * names the page it is about (`route`), and is offered only when that page
 * opens for this user, so the tour never points at a 403.
 */
final class TourSteps
{
    /** Welcome and the profile step always bracket the tour; the rest fills the remaining slots by priority. */
    public const MAX = 7;

    public const IDS = ['welcome', 'content', 'delegations', 'users', 'results_publish', 'ai', 'translate', 'vote', 'polls', 'moderation', 'results', 'browse', 'comment', 'help', 'profile'];

    /** @return list<array{id:string,title:string,body:string,targets:list<string>,route:?string}> */
    public static function for(User $user): array
    {
        if ($user->permissionMap() === []) {
            return [];
        }

        $can = fn (string $p) => $user->hasPermissionIn($p);
        $global = fn (string $p) => $user->isGloballyGranted($p);

        $middle = array_values(array_filter([
            $global('set-questions') ? self::step('content', 'create', 'nav-dashboard') : null,
            $global('manage-exam') ? self::step('delegations', 'delegations.index', 'dashboard-delegations', 'nav-dashboard') : null,
            $global('manage-users') ? self::step('users', 'users.index', 'dashboard-users', 'nav-dashboard') : null,
            $global('manage-exam') ? self::step('results_publish', 'results.index', 'nav-results') : null,
            $global('manage-users') ? self::step('ai', 'ai.settings', 'dashboard-ai', 'nav-dashboard') : null,
            $can('translate') ? self::step('translate', 'translation.index', 'nav-translations') : null,
            $global('manage-polls') ? self::step('polls', 'voting.index', 'nav-voting') : ($can('vote') ? self::step('vote', 'voting.index', 'nav-voting') : null),
            ($can('grade') || $global('manage-exam')) ? self::step('moderation', 'moderation.index', 'nav-moderation') : null,
            $global('manage-exam') ? null : self::step('results', 'results.index', 'nav-results'),
            $global('set-questions') ? null : self::step('browse', 'sections.index', 'nav-dashboard'),
            HelpChat::visibleTo($user) ? self::step('help', null, 'help') : null,
            $can('comment') ? self::step('comment', 'comments', 'nav-comments') : null,
        ]));

        $middle = array_slice($middle, 0, self::MAX - 2);

        return [
            self::step('welcome', null),
            ...$middle,
            self::step('profile', null, 'profile'),
        ];
    }

    private static function step(string $id, ?string $route, string ...$targets): array
    {
        $selectors = array_map(fn ($t) => '[data-tour="'.$t.'"]', $targets);
        if ($targets !== []) {
            $selectors[] = '[data-tour="menu"]';
        }

        return [
            'id' => $id,
            'title' => __("help.tour.$id.title"),
            'body' => __("help.tour.$id.body"),
            'targets' => $selectors,
            'route' => $route,
        ];
    }
}

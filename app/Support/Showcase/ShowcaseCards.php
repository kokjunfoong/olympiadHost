<?php

namespace App\Support\Showcase;

use App\Ai\AiAccess;
use App\Ai\Contracts\AiClient;
use App\Livewire\HelpChat;
use App\Models\MarkModeration;
use App\Models\QuestionTranslation;
use App\Models\ShowcaseItem;
use App\Models\Submission;
use App\Models\User;
use App\Support\Tour\TourSteps;
use Illuminate\Support\Collection;

/**
 * The Showcase page's feature cards, built from what the user can do (the same
 * permission checks as App\Support\Tour\TourSteps and the routes' middleware),
 * so a card links only to a page that opens for this user.
 *
 * Each card's state is one of:
 *  - link: `href` (plus optional `extra` links) opens a live example;
 *  - action: a button with `action` = help-chat | tour;
 *  - locked: the user lacks `needs`; shown greyed;
 *  - missing: the example object is not set up (the host sees how to fix it);
 *  - info: text only, optionally with `code` to copy.
 */
final class ShowcaseCards
{
    /** @return list<array{id:string,icon:string,title:string,body:string,state:string,href?:string,extra?:list<array{label:string,href:string}>,action?:string,needs?:string,note?:string,code?:string}> */
    public static function for(User $user): array
    {
        $can = fn (string $p) => $user->hasPermissionIn($p);
        $global = fn (string $p) => $user->isGloballyGranted($p);
        $host = $global('manage-users');
        $aiOff = AiAccess::denied($user);
        $aiNote = fn (string $feature) => app(AiClient::class)->available($feature) ? null : __('No AI provider is set up for this feature yet, so its button is hidden (host: AI settings).');

        $qt = self::translationFor($user);
        $translation = fn (string $id, string $icon, string $title, string $body, string $anchor = '', ?string $aiFeature = null) => match (true) {
            ! $can('translate') => self::locked($id, $icon, $title, $body, 'translate'),
            $aiFeature !== null && $aiOff => self::card($id, $icon, $title, $body, 'locked', ['needs' => __('AI is turned off for this account.')]),
            $qt === null => self::missing($id, $icon, $title, $body, $host),
            default => self::card($id, $icon, $title, $body, 'link', ['href' => route('question-translation.editor', $qt).$anchor, 'note' => $aiFeature ? $aiNote($aiFeature) : null]),
        };

        $poll = ShowcaseItem::target('poll');
        $question = ShowcaseItem::target('question');
        $reading = self::firstGradable($user, ShowcaseItem::targets('reading'), fn (Submission $s) => $s->student?->delegation_id);
        $moderation = self::firstGradable($user, ShowcaseItem::targets('moderation'), fn (MarkModeration $m) => $m->delegation_id, 'manage-exam');

        $reviewable = ShowcaseItem::targets('moderation')->filter(fn (MarkModeration $m) => $m->delegation_id && $user->hasPermissionIn('review', $m->delegation_id));
        $review = $reviewable->first(fn (MarkModeration $m) => $user->isMemberOf($m->delegation_id)) ?? $reviewable->first();

        return [
            match (true) {
                ! $can('vote') && ! $global('manage-polls') => self::locked('voting', 'check', __('Live voting'), __('Delegations vote on a poll and the result updates live.'), 'vote'),
                $poll === null => self::missing('voting', 'check', __('Live voting'), __('Delegations vote on a poll and the result updates live.'), $host),
                default => self::card('voting', 'check', __('Live voting'), __('Delegations vote on a poll and the result updates live.'), 'link', ['href' => route('voting.show', $poll)]),
            },
            $translation('translation', 'language', __('Translation'), __('Translate a question side by side with the original and save drafts.')),
            $translation('ai_translation', 'sparkles', __('AI translation'), __('Draft a translation with AI and get a critique of it.'), '#ai-translate', 'translation'),
            $translation('model_compare', 'columns', __('Model compare'), __('Run two AI models on the same draft and keep the better one.'), '#model-compare', 'translation'),
            HelpChat::visibleTo($user) && ! $aiOff
                ? self::card('help_chat', 'chat', __('Help chat'), __('Ask in your own words how to do something on this site.'), 'action', ['action' => 'help-chat'])
                : self::card('help_chat', 'chat', __('Help chat'), __('Ask in your own words how to do something on this site.'), 'locked', ['needs' => $aiOff ? __('AI is turned off for this account.') : __('No AI provider is set up for the help chat (host: AI settings).')]),
            TourSteps::for($user) === []
                ? self::locked('tour', 'map', __('Guided tour'), __('A short tour of what your account can do.'), 'view')
                : self::card('tour', 'map', __('Guided tour'), __('A short tour of what your account can do.'), 'action', ['action' => 'tour']),
            match (true) {
                ! $can('comment') && ! $global('manage-polls') => self::locked('comments', 'comment', __('Comments'), __('Leaders comment on a question; the host groups the comments with AI.'), 'comment'),
                $question === null => self::missing('comments', 'comment', __('Comments'), __('Leaders comment on a question; the host groups the comments with AI.'), $host),
                default => self::card('comments', 'comment', __('Comments'), __('Leaders comment on a question; the host groups the comments with AI.'), 'link', ['href' => route('comment.show', $question)]),
            },
            match (true) {
                ! \App\Models\Section::authoringEnabled() => self::card('leader_authoring', 'document', __('Write your own questions'), __('Leaders write practice sections and questions that only their delegation and the host see.'), 'locked', ['needs' => __('Turned off on this site (OLYM_LEADER_AUTHORING).')]),
                \App\Models\Section::authoringDelegationFor($user) === null => self::locked('leader_authoring', 'document', __('Write your own questions'), __('Leaders write practice sections and questions that only their delegation and the host see.'), 'author'),
                default => self::card('leader_authoring', 'document', __('Write your own questions'), __('Leaders write practice sections and questions that only their delegation and the host see.'), 'link', ['href' => route('create'), 'extra' => [['label' => __('Your sections'), 'href' => route('dashboard')]]]),
            },
            match (true) {
                ! $can('grade') => self::locked('answer_reading', 'document', __('AI answer reading'), __('AI reads a scanned answer sheet and suggests marks to review.'), 'grade'),
                $aiOff => self::card('answer_reading', 'document', __('AI answer reading'), __('AI reads a scanned answer sheet and suggests marks to review.'), 'locked', ['needs' => __('AI is turned off for this account.')]),
                $reading === null => self::missing('answer_reading', 'document', __('AI answer reading'), __('AI reads a scanned answer sheet and suggests marks to review.'), $host),
                default => self::card('answer_reading', 'document', __('AI answer reading'), __('AI reads a scanned answer sheet and suggests marks to review.'), 'link', [
                    'href' => route('moderation.show', ['delegation_id' => $reading->student->delegation_id, 'section_id' => $reading->section_id]),
                    'note' => $aiNote('answer_reading'),
                ]),
            },
            match (true) {
                ! $can('grade') && ! $global('manage-exam') => self::locked('moderation', 'scale', __('Marks and moderation'), __('Graders enter marks, submit them, and the host moderates.'), 'grade'),
                $moderation === null => self::missing('moderation', 'scale', __('Marks and moderation'), __('Graders enter marks, submit them, and the host moderates.'), $host),
                default => self::card('moderation', 'scale', __('Marks and moderation'), __('Graders enter marks, submit them, and the host moderates.'), 'link', [
                    'href' => route('moderation.show', ['delegation_id' => $moderation->delegation_id, 'section_id' => $moderation->section_id]),
                ]),
            },
            match (true) {
                ! $can('review') => self::locked('review', 'check', __('Review step'), __('A reviewer approves submitted marks or sends them back with a reason; only approved marks reach host moderation.'), 'review'),
                $review === null => self::missing('review', 'check', __('Review step'), __('A reviewer approves submitted marks or sends them back with a reason; only approved marks reach host moderation.'), $host),
                default => self::card('review', 'check', __('Review step'), __('A reviewer approves submitted marks or sends them back with a reason; only approved marks reach host moderation.'), 'link', [
                    'href' => route('moderation.show', ['delegation_id' => $review->delegation_id, 'section_id' => $review->section_id]),
                    'note' => __(\App\Support\Permissions::LABELS['reviewer']),
                ]),
            },
            self::card('results', 'trophy', __('Results'), __('Rankings, medals and the CSV or PDF export.'), 'link', [
                'href' => route('results.index'), 'extra' => [['label' => __('CSV export'), 'href' => route('results.csv')]],
            ]),
            $host
                ? self::card('ai_admin', 'chip', __('AI adapters and usage'), __('Choose providers and models per feature and see what they cost.'), 'link', [
                    'href' => route('ai.adapters'), 'extra' => [['label' => __('Usage'), 'href' => route('ai.usage')]],
                ])
                : self::locked('ai_admin', 'chip', __('AI adapters and usage'), __('Choose providers and models per feature and see what they cost.'), 'manage-users'),
            match (true) {
                $host => self::card('audit', 'clock', __('Audit log'), __('Every change to marks, grants and translations, with who and when.'), 'link', ['href' => route('audit.index')]),
                $user->leaderDelegationIds() !== [] => self::card('audit', 'clock', __('Audit log'), __('Every change to your delegation\'s marks, grants and translations.'), 'link', ['href' => route('audit.mine')]),
                default => self::locked('audit', 'clock', __('Audit log'), __('Every change to marks, grants and translations, with who and when.'), 'manage-users or leader'),
            },
            $host
                ? self::card('users', 'users', __('Users and permissions'), __('Create accounts and grant bundles per delegation.'), 'link', ['href' => route('users.index')])
                : self::locked('users', 'users', __('Users and permissions'), __('Create accounts and grant bundles per delegation.'), 'manage-users'),
            self::card('team_generator', 'sparkles', __('Team generator'), __('A guest generates a test delegation with a leader, a grader, a translator and a reviewer.'), 'info', [
                'note' => config('olym.team_generator.enabled')
                    ? __('It is on the login page: sign out to try it.')
                    : __('It is on the login page when OLYM_TEAM_GENERATOR=true; sign out to try it.'),
            ]),
            self::card('simulation', 'play', __('Tournament simulation'), __('Runs a whole tournament through the real routes, for demos and as a test.'), 'info', [
                'code' => 'php artisan olym:simulate --countries=4 --students=5 --fresh',
            ]),
        ];
    }

    /** The showcase draft of a delegation the user translates for: their own first, else any they may translate (the host). */
    private static function translationFor(User $user): ?QuestionTranslation
    {
        $allowed = ShowcaseItem::targets('translation')
            ->filter(fn (QuestionTranslation $qt) => $qt->translation?->delegation && $user->can('translate', $qt->translation->delegation));

        return $allowed->first(fn (QuestionTranslation $qt) => $user->isMemberOf($qt->translation->delegation_id)) ?? $allowed->first();
    }

    /** The first object of a delegation the user grades (own delegation first), or that `$or` allows globally. */
    private static function firstGradable(User $user, Collection $items, \Closure $delegationOf, ?string $or = null)
    {
        $allowed = $items->filter(fn ($item) => ($id = $delegationOf($item)) && ($user->hasPermissionIn('grade', $id) || ($or && $user->hasPermissionIn($or, $id))));

        return $allowed->first(fn ($item) => $user->isMemberOf($delegationOf($item))) ?? $allowed->first();
    }

    private static function locked(string $id, string $icon, string $title, string $body, string $permission): array
    {
        return self::card($id, $icon, $title, $body, 'locked', ['needs' => __('Needs :permission (ask the host)', ['permission' => $permission])]);
    }

    private static function missing(string $id, string $icon, string $title, string $body, bool $host): array
    {
        return self::card($id, $icon, $title, $body, 'missing', ['note' => $host ? __('Example not set up — run php artisan olym:demo') : __('No example is set up for your account yet.')]);
    }

    private static function card(string $id, string $icon, string $title, string $body, string $state, array $extra = []): array
    {
        return array_filter(compact('id', 'icon', 'title', 'body', 'state') + $extra, fn ($v) => $v !== null);
    }
}

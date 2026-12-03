<?php

namespace App\Support\Showcase;

use App\Ai\AiAccess;
use App\Ai\Contracts\AiClient;
use App\Livewire\HelpChat;
use App\Models\MarkModeration;
use App\Models\QuestionTranslation;
use App\Models\Section;
use App\Models\ShowcaseItem;
use App\Models\Submission;
use App\Models\User;
use App\Support\Permissions;
use App\Support\Tour\TourSteps;
use Illuminate\Support\Collection;
use LogicException;

/**
 * The Showcase page's feature cards, built from what the user can do (the same
 * permission checks as App\Support\Tour\TourSteps and the routes' middleware),
 * so a card links only to a page that opens for this user.
 *
 * Each card's state is one of:
 *  - link: `href` (plus optional `extra` links) opens a live example;
 *  - action: a button with `action` = help-chat | tour;
 *  - locked: the user lacks `needs`; shown greyed; `scope` => 'site' when the limit is the same
 *    for every account (a site setting), so it is not listed as an account limit;
 *  - missing: the example object is not set up (the host sees how to fix it);
 *  - info: text only, optionally with `code` to copy.
 */
final class ShowcaseCards
{
    /** Page order. AI is first. A heading is omitted when this viewer has no card in that group. */
    public const CATEGORY_ORDER = ['ai', 'exam', 'translation', 'voting', 'grading', 'access', 'comments', 'site'];

    /** @var array<string, string> card id => category. Every card is in exactly one. */
    public const CATEGORIES = [
        'ai_translation' => 'ai',
        'model_compare' => 'ai',
        'help_chat' => 'ai',
        'answer_reading' => 'ai',
        'ai_admin' => 'ai',
        'leader_authoring' => 'exam',
        'translation' => 'translation',
        'voting' => 'voting',
        'moderation' => 'grading',
        'review' => 'grading',
        'results' => 'grading',
        'users' => 'access',
        'team_generator' => 'access',
        'audit' => 'access',
        'comments' => 'comments',
        'tour' => 'site',
        'language' => 'site',
        'simulation' => 'site',
    ];

    /** @return list<array{id:string,icon:string,title:string,body:string,state:string,category:string,href?:string,extra?:list<array{label:string,href:string}>,action?:string,needs?:string,note?:string,code?:string}> */
    public static function for(User $user): array
    {
        $can = fn (string $p) => $user->hasPermissionIn($p);
        $global = fn (string $p) => $user->isGloballyGranted($p);
        $host = $global('manage-users');
        $aiOff = AiAccess::denied($user);
        $aiNote = fn (string $feature) => app(AiClient::class)->available($feature) ? null : __('showcase.no_ai_provider_is_set');

        $qt = self::translationFor($user);
        $translation = fn (string $id, string $icon, string $title, string $body, string $anchor = '', ?string $aiFeature = null) => match (true) {
            ! $can('translate') => self::locked($id, $icon, $title, $body, 'translate'),
            $aiFeature !== null && $aiOff => self::card($id, $icon, $title, $body, 'locked', ['needs' => __('showcase.ai_is_turned_off_for')]),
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
                ! $can('vote') && ! $global('manage-polls') => self::locked('voting', 'check', __('showcase.live_voting'), __('showcase.delegations_vote_on_a_poll'), 'vote'),
                $poll === null => self::missing('voting', 'check', __('showcase.live_voting'), __('showcase.delegations_vote_on_a_poll'), $host),
                default => self::card('voting', 'check', __('showcase.live_voting'), __('showcase.delegations_vote_on_a_poll'), 'link', ['href' => route('voting.show', $poll)]),
            },
            $translation('translation', 'language', __('showcase.translation'), __('showcase.translate_a_question_side_by')),
            $translation('ai_translation', 'sparkles', __('showcase.ai_translation'), __('showcase.draft_a_translation_with_ai'), '#ai-translate', 'translation'),
            $translation('model_compare', 'columns', __('showcase.model_compare'), __('showcase.run_two_ai_models_on'), '#model-compare', 'translation'),
            HelpChat::visibleTo($user) && ! $aiOff
                ? self::card('help_chat', 'chat', __('showcase.help_chat'), __('showcase.ask_in_your_own_words'), 'action', ['action' => 'help-chat'])
                : self::card('help_chat', 'chat', __('showcase.help_chat'), __('showcase.ask_in_your_own_words'), 'locked', $aiOff ? ['needs' => __('showcase.ai_is_turned_off_for')] : ['needs' => __('showcase.no_ai_provider_is_set_2'), 'scope' => 'site']),
            TourSteps::for($user) === []
                ? self::locked('tour', 'map', __('showcase.guided_tour'), __('showcase.a_short_tour_of_what'), 'view')
                : self::card('tour', 'map', __('showcase.guided_tour'), __('showcase.a_short_tour_of_what'), 'action', ['action' => 'tour']),
            match (true) {
                ! $can('comment') && ! $global('manage-polls') => self::locked('comments', 'comment', __('showcase.comments'), __('showcase.leaders_comment_on_a_question'), 'comment'),
                $question === null => self::missing('comments', 'comment', __('showcase.comments'), __('showcase.leaders_comment_on_a_question'), $host),
                default => self::card('comments', 'comment', __('showcase.comments'), __('showcase.leaders_comment_on_a_question'), 'link', ['href' => route('comment.show', $question)]),
            },
            match (true) {
                ! Section::authoringEnabled() => self::card('leader_authoring', 'document', __('showcase.write_your_own_questions'), __('showcase.leaders_write_practice_sections_and'), 'locked', ['needs' => __('showcase.turned_off_on_this_site'), 'scope' => 'site']),
                Section::authoringDelegationFor($user) === null => self::locked('leader_authoring', 'document', __('showcase.write_your_own_questions'), __('showcase.leaders_write_practice_sections_and'), 'author'),
                default => self::card('leader_authoring', 'document', __('showcase.write_your_own_questions'), __('showcase.leaders_write_practice_sections_and'), 'link', ['href' => route('create'), 'extra' => [['label' => __('showcase.your_sections'), 'href' => route('dashboard')]]]),
            },
            match (true) {
                ! $can('grade') => self::locked('answer_reading', 'document', __('showcase.ai_answer_reading'), __('showcase.ai_reads_a_scanned_answer'), 'grade'),
                $aiOff => self::card('answer_reading', 'document', __('showcase.ai_answer_reading'), __('showcase.ai_reads_a_scanned_answer'), 'locked', ['needs' => __('showcase.ai_is_turned_off_for')]),
                $reading === null => self::missing('answer_reading', 'document', __('showcase.ai_answer_reading'), __('showcase.ai_reads_a_scanned_answer'), $host),
                default => self::card('answer_reading', 'document', __('showcase.ai_answer_reading'), __('showcase.ai_reads_a_scanned_answer'), 'link', [
                    'href' => route('moderation.show', ['delegation_id' => $reading->student->delegation_id, 'section_id' => $reading->section_id]),
                    'note' => $aiNote('answer_reading'),
                ]),
            },
            match (true) {
                ! $can('grade') && ! $global('manage-exam') => self::locked('moderation', 'scale', __('showcase.marks_and_moderation'), __('showcase.graders_enter_marks_submit_them'), 'grade'),
                $moderation === null => self::missing('moderation', 'scale', __('showcase.marks_and_moderation'), __('showcase.graders_enter_marks_submit_them'), $host),
                default => self::card('moderation', 'scale', __('showcase.marks_and_moderation'), __('showcase.graders_enter_marks_submit_them'), 'link', [
                    'href' => route('moderation.show', ['delegation_id' => $moderation->delegation_id, 'section_id' => $moderation->section_id]),
                ]),
            },
            match (true) {
                ! $can('review') => self::locked('review', 'check', __('showcase.review_step'), __('showcase.a_reviewer_approves_submitted_marks'), 'review'),
                $review === null => self::missing('review', 'check', __('showcase.review_step'), __('showcase.a_reviewer_approves_submitted_marks'), $host),
                default => self::card('review', 'check', __('showcase.review_step'), __('showcase.a_reviewer_approves_submitted_marks'), 'link', [
                    'href' => route('moderation.show', ['delegation_id' => $review->delegation_id, 'section_id' => $review->section_id]),
                    'note' => __(Permissions::LABELS['reviewer']),
                ]),
            },
            self::card('results', 'trophy', __('showcase.results'), __('showcase.rankings_medals_and_the_csv'), 'link', [
                'href' => route('results.index'), 'extra' => [['label' => __('showcase.csv_export'), 'href' => route('results.csv')]],
            ]),
            $host
                ? self::card('ai_admin', 'chip', __('showcase.ai_adapters_and_usage'), __('showcase.choose_providers_and_models_per'), 'link', [
                    'href' => route('ai.adapters'), 'extra' => [['label' => __('showcase.usage'), 'href' => route('ai.usage')]],
                ])
                : self::locked('ai_admin', 'chip', __('showcase.ai_adapters_and_usage'), __('showcase.choose_providers_and_models_per'), 'manage-users'),
            match (true) {
                $host => self::card('audit', 'clock', __('showcase.audit_log'), __('showcase.every_change_to_marks_grants'), 'link', ['href' => route('audit.index')]),
                $user->leaderDelegationIds() !== [] => self::card('audit', 'clock', __('showcase.audit_log'), __('showcase.every_change_to_your_delegation'), 'link', ['href' => route('audit.mine')]),
                default => self::locked('audit', 'clock', __('showcase.audit_log'), __('showcase.every_change_to_marks_grants'), 'manage-users or leader'),
            },
            $host
                ? self::card('users', 'users', __('showcase.users_and_permissions'), __('showcase.create_accounts_and_grant_bundles'), 'link', ['href' => route('users.index')])
                : self::locked('users', 'users', __('showcase.users_and_permissions'), __('showcase.create_accounts_and_grant_bundles'), 'manage-users'),
            $host
                ? self::card('language', 'sparkles', __('showcase.use_in_your_language'), __('showcase.pick_a_language_in_the'), 'link', ['href' => route('ui-translations.index'), 'note' => __('showcase.language_note')])
                : self::card('language', 'sparkles', __('showcase.use_in_your_language'), __('showcase.pick_a_language_in_the'), 'info', ['note' => __('showcase.language_note')]),
            self::card('team_generator', 'sparkles', __('showcase.team_generator'), __('showcase.a_guest_generates_a_test'), 'info', [
                'note' => config('olym.team_generator.enabled')
                    ? __('showcase.it_is_on_the_login')
                    : __('showcase.it_is_on_the_login_2'),
            ]),
            self::card('simulation', 'play', __('showcase.tournament_simulation'), __('showcase.runs_a_whole_tournament_through'), 'info', [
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
        return self::card($id, $icon, $title, $body, 'locked', ['needs' => __('showcase.needs_permission_ask_the_host', ['permission' => $permission])]);
    }

    private static function missing(string $id, string $icon, string $title, string $body, bool $host): array
    {
        return self::card($id, $icon, $title, $body, 'missing', ['note' => $host ? __('showcase.example_not_set_up_run') : __('showcase.no_example_is_set_up')]);
    }

    /**
     * Groups already-filtered cards. Empty groups are left out, so a tab that hides
     * locked cards also hides their headings. Order inside a group stays the card order.
     *
     * @param  list<array{id?:string,category?:string}>  $cards
     * @return list<array{category:string,cards:list<array>}>
     */
    public static function grouped(array $cards): array
    {
        $by = [];
        foreach ($cards as $card) {
            $category = $card['category'] ?? null;
            if (! is_string($category) || ! in_array($category, self::CATEGORY_ORDER, true)) {
                throw new LogicException('Showcase card ['.($card['id'] ?? '?').'] has no known category.');
            }
            $by[$category][] = $card;
        }

        $groups = [];
        foreach (self::CATEGORY_ORDER as $category) {
            if (! empty($by[$category])) {
                $groups[] = ['category' => $category, 'cards' => $by[$category]];
            }
        }

        return $groups;
    }

    private static function card(string $id, string $icon, string $title, string $body, string $state, array $extra = []): array
    {
        if (! isset(self::CATEGORIES[$id])) {
            throw new LogicException("Showcase card [$id] has no category.");
        }
        $category = self::CATEGORIES[$id];

        return array_filter(compact('id', 'icon', 'title', 'body', 'state', 'category') + $extra, fn ($v) => $v !== null);
    }
}

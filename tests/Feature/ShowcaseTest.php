<?php

use App\Ai\Contracts\AiClient;
use App\Ai\Testing\FakeAiClient;
use App\Models\Delegation;
use App\Models\Poll;
use App\Models\ShowcaseItem;
use App\Models\Student;
use App\Models\TestAccountRequest;
use App\Models\Translation;
use App\Models\User;
use App\Support\Permissions;
use App\Support\Showcase\DemoLogins;
use App\Support\Showcase\ShowcaseCards;
use App\Support\Showcase\ShowcaseSetup;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;

const SHOWCASE_AI = ['translation', 'critique', 'comment_grouping', 'help_chat', 'answer_reading'];

beforeEach(function () {
    Permissions::install();
    Storage::fake(config('submissions.disk'));
    app()->instance(AiClient::class, new FakeAiClient(array_fill_keys(SHOWCASE_AI, 'reply')));
});

/** Two numbered US delegations with a translation and students each, the fixed logins and the showcase objects. */
function showcaseWorld(): User
{
    foreach ([10, 11] as $n) {
        $d = Delegation::create(['name' => "United States $n", 'tag' => 'USA', 'number' => $n]);
        Translation::create(['language' => 'English', 'delegation_id' => $d->id]);
        Student::factory()->count(2)->sequence(fn ($s) => ['serialNo' => "USA-$n-00".($s->index + 1)])->create(['delegation_id' => $d->id]);
    }
    DemoLogins::ensure();
    ShowcaseSetup::ensure(DemoLogins::host());

    return DemoLogins::host();
}

function demoUser(string $email): User
{
    return User::where('email', $email)->sole();
}

/** @return array<string, array> card id => card */
function cardsOf(User $user): array
{
    return collect(ShowcaseCards::for($user->fresh()))->keyBy('id')->all();
}

function generatedLeader(): User
{
    RateLimiter::clear('team-generator:'.sha1('127.0.0.1'));
    config(['olym.team_generator.enabled' => true, 'olym.provision.daily_cap' => 100]);
    Volt::test('pages.auth.login')->set('teamCountry', 'FRA')->call('generateTeam')->assertHasNoErrors();

    return User::whereIn('id', TestAccountRequest::latest('id')->first()->user_ids)->orderBy('id')->firstOrFail();
}

/** Generated teams have capped AI; the host's per-account switch (users.ai_disabled) turns it off. */
function aiOffGeneratedLeader(): User
{
    $leader = generatedLeader();
    $leader->forceFill(['ai_disabled' => true])->save();

    return $leader;
}

it('shows one no-personal-data warning when an AI card can be used', function () {
    $sentence = 'DO NOT ENTER ANY PERSONAL OR SENSITIVE DATA. Text you send to the AI features goes to third-party AI providers, which may store it or use it for training.';
    $host = showcaseWorld();

    $html = $this->actingAs($host)->get('/showcase')->assertOk()->assertSee($sentence, false)->getContent();
    expect(substr_count($html, 'data-showcase-ai-warning'))->toBe(1);
    $banner = strpos($html, 'data-showcase-ai-warning');
    $cards = strpos($html, 'data-showcase>');
    expect($banner)->toBeInt()->and($cards)->toBeInt()->and($banner)->toBeLessThan($cards);

    $host->forceFill(['ai_disabled' => true])->save();
    $this->actingAs($host->fresh())->get('/showcase')->assertOk()->assertDontSee('data-ai-warning', false);

    $host->forceFill(['ai_disabled' => false])->save();
    app()->instance(AiClient::class, new FakeAiClient([]));
    $this->actingAs($host->fresh())->get('/showcase')->assertOk()->assertDontSee('data-showcase-ai-warning', false)->assertDontSee('data-ai-warning', false);
});

it('lands on the showcase after login, or on the dashboard with OLYM_LANDING=dashboard', function (string $landing, string $path) {
    config(['olym.landing' => $landing]);
    $user = User::factory()->create();

    Volt::test('pages.auth.login')->set('form.login', $user->email)->set('form.password', 'password')->call('login')
        ->assertHasNoErrors()->assertRedirect($path);
})->with([['showcase', '/showcase'], ['dashboard', '/dashboard']]);

it('lands a generated team account on the configured page too', function (string $landing, string $path) {
    config(['olym.landing' => $landing]);
    $leader = generatedLeader();
    $leader->forceFill(['password' => Hash::make('team-pass-1')])->save();
    auth()->logout();

    Volt::test('pages.auth.login')->set('form.login', $leader->email)->set('form.password', 'team-pass-1')->call('login')
        ->assertHasNoErrors()->assertRedirect($path);
})->with([['showcase', '/showcase'], ['dashboard', '/dashboard']]);

it('reads an unknown landing value as the showcase', function () {
    putenv('OLYM_LANDING=nonsense');
    $config = require config_path('olym.php');
    putenv('OLYM_LANDING');

    expect($config['landing'])->toBe('showcase');
});

it('links or greys each card by what the role can do', function (string $email, array $links, array $locked) {
    showcaseWorld();
    $cards = cardsOf(demoUser($email));

    foreach ($links as $id) {
        expect($cards[$id]['state'])->toBeIn(['link', 'action'], "$email: $id should link");
    }
    foreach ($locked as $id) {
        expect($cards[$id]['state'])->toBe('locked', "$email: $id should be locked")
            ->and($cards[$id]['needs'])->toContain('ask the host');
    }
    expect($cards['team_generator']['state'])->toBe('info')->and($cards['simulation']['code'])->toContain('olym:simulate');
})->with([
    'host' => ['host@demo.test', ['voting', 'translation', 'ai_translation', 'model_compare', 'help_chat', 'tour', 'comments', 'answer_reading', 'moderation', 'review', 'results', 'ai_admin', 'audit', 'users'], []],
    'leader' => ['leader.usa11@demo.test', ['voting', 'translation', 'ai_translation', 'model_compare', 'help_chat', 'tour', 'comments', 'answer_reading', 'moderation', 'results', 'audit'], ['ai_admin', 'users', 'review']],
    'grader' => ['grader.usa10@demo.test', ['help_chat', 'tour', 'answer_reading', 'moderation', 'results'], ['audit', 'voting', 'translation', 'ai_translation', 'model_compare', 'comments', 'ai_admin', 'users', 'review']],
    'reviewer' => ['reviewer.usa10@demo.test', ['review', 'tour', 'results'], ['audit', 'voting', 'translation', 'ai_translation', 'model_compare', 'comments', 'answer_reading', 'ai_admin', 'users']],
    'translator' => ['translator.usa10@demo.test', ['translation', 'ai_translation', 'model_compare', 'tour', 'results'], ['audit', 'voting', 'comments', 'answer_reading', 'moderation', 'ai_admin', 'users', 'review']],
    'read-only' => ['readonly@demo.test', ['tour', 'results'], ['audit', 'voting', 'translation', 'ai_translation', 'model_compare', 'comments', 'answer_reading', 'moderation', 'ai_admin', 'users', 'review']],
]);

it('opens every Try it link with 200 for every role', function () {
    showcaseWorld();
    $users = array_map('demoUser', array_keys(DemoLogins::ACCOUNTS));
    $users[] = generatedLeader();

    foreach ($users as $user) {
        $page = $this->actingAs($user->fresh())->get('/showcase')->assertOk()->getContent();
        preg_match_all('/<a href="([^"]+)"[^>]*data-try/', $page, $m);
        expect($m[1])->not->toBeEmpty();
        foreach ($m[1] as $href) {
            $path = parse_url(html_entity_decode($href), PHP_URL_PATH);
            expect($this->actingAs($user->fresh())->get($path)->status())->toBe(200, "{$user->email} GET $path");
        }
    }
});

it('points each delegation account at its own delegation\'s example', function () {
    showcaseWorld();
    $usa10 = Delegation::where('code', 'USA-10')->sole();
    $usa11 = Delegation::where('code', 'USA-11')->sole();

    expect(cardsOf(demoUser('translator.usa10@demo.test'))['translation']['href'])->toContain((string) ShowcaseItem::targets('translation')->firstWhere('translation.delegation_id', $usa10->id)->id)
        ->and(cardsOf(demoUser('leader.usa11@demo.test'))['moderation']['href'])->toContain("/moderation/{$usa11->id}/")
        ->and(cardsOf(demoUser('grader.usa10@demo.test'))['answer_reading']['href'])->toContain("/moderation/{$usa10->id}/");
});

it('greys the AI cards of a generated team the host turned AI off for and links nothing it cannot open', function () {
    showcaseWorld();
    $cards = cardsOf(aiOffGeneratedLeader());

    foreach (['ai_translation', 'model_compare', 'answer_reading', 'help_chat'] as $id) {
        expect($cards[$id]['state'])->toBe('locked')->and($cards[$id]['needs'])->toContain('AI is turned off');
    }
    expect($cards['translation']['state'])->toBe('missing')->and($cards['translation']['note'])->not->toContain('olym:demo')
        ->and($cards['results']['state'])->toBe('link');
});

it('tells the host to run olym:demo when an example is missing, and hides the link for others', function () {
    showcaseWorld();
    ShowcaseItem::targets('poll')->each->delete();
    ShowcaseItem::where('key', 'question')->delete();

    $host = $this->actingAs(demoUser('host@demo.test'))->get('/showcase')->assertOk();
    $host->assertSee('Example not set up — run php artisan olym:demo');
    expect(cardsOf(demoUser('host@demo.test'))['voting']['state'])->toBe('missing');

    $leader = cardsOf(demoUser('leader.usa11@demo.test'));
    expect($leader['voting']['state'])->toBe('missing')->and($leader['voting'])->not->toHaveKey('href')
        ->and($leader['comments']['note'])->not->toContain('olym:demo');

    expect(ShowcaseSetup::ensure(demoUser('host@demo.test')))->toContain('poll', 'question')
        ->and(cardsOf(demoUser('host@demo.test'))['voting']['state'])->toBe('link');
});

it('shows the Showcase in the top and phone nav and renders the help keys', function () {
    showcaseWorld();
    $html = $this->actingAs(demoUser('leader.usa11@demo.test'))->get('/dashboard')->assertOk()->getContent();

    expect(substr_count($html, 'data-tour="nav-showcase"'))->toBe(2);
    $this->get('/showcase')->assertOk()->assertSee('data-open-help-chat', false)->assertSee('data-restart-tour', false)->assertSee('Needs manage-users (ask the host)');
});

it('keeps the showcase poll open forever, through the poll list, the scheduler and the years', function () {
    showcaseWorld();
    $poll = ShowcaseItem::target('poll');
    expect($poll->fresh()->end_time->format('Y-m-d H:i:s'))->toBe(ShowcaseSetup::POLL_END)->and($poll->isOpen())->toBeTrue();

    $this->travel(60)->years();
    $this->actingAs(demoUser('leader.usa11@demo.test'))->get(route('voting.index'))->assertOk();
    Artisan::call('olym:expire-test-accounts');
    Artisan::call('schedule:run');

    expect($poll->fresh()->state)->toBe('live')->and($poll->fresh()->isOpen())->toBeTrue();
    $option = $poll->options()->first();
    $this->actingAs(demoUser('leader.usa11@demo.test'))->post(route('vote', $option))->assertSessionHasNoErrors();
    expect($poll->fresh()->state)->toBe('live');
});

it('still closes an ordinary poll whose end time has passed', function () {
    $host = showcaseWorld();
    $old = Poll::create(['user_id' => $host->id, 'title' => 'Old', 'state' => 'live', 'end_time' => now()->addMinute()]);
    $this->travel(2)->minutes();

    $this->actingAs($host)->get(route('voting.index'))->assertOk();
    expect($old->fresh()->state)->toBe('closed')->and(ShowcaseItem::target('poll')->fresh()->state)->toBe('live');
});

it('has exactly one help text per card', function () {
    showcaseWorld();
    $ids = array_keys(cardsOf(demoUser('host@demo.test')));

    expect(array_diff(array_keys(trans('help.showcase')), ['page']))->toEqualCanonicalizing($ids);
});

it('shows only the features the account can open on the What I can do tab', function () {
    showcaseWorld();
    $grader = demoUser('grader.usa10@demo.test');
    $open = collect(ShowcaseCards::for($grader->fresh()))->whereIn('state', ['link', 'action'])->values();
    $usable = [];
    foreach (ShowcaseCards::CATEGORY_ORDER as $category) {
        foreach ($open as $card) {
            if ($card['category'] === $category) {
                $usable[] = $card['id'];
            }
        }
    }

    $mine = $this->actingAs($grader->fresh())->get('/showcase?tab=mine')->assertOk()->getContent();
    preg_match_all('/data-card="([^"]+)" data-state="([^"]+)"/', $mine, $m);
    expect($m[1])->toBe($usable)
        ->and(array_values(array_unique($m[2])))->each->toBeIn(['link', 'action']);
    expect($mine)->toContain('aria-current="page"')->not->toContain('data-needs')->not->toContain('data-card="ai_admin"')
        ->toContain('What I can do <span')->toContain('>'.count($usable).'</span>');

    $all = $this->actingAs($grader->fresh())->get('/showcase')->assertOk()->getContent();
    expect(substr_count($all, 'data-card='))->toBe(count(ShowcaseCards::for($grader->fresh())))
        ->and($all)->toContain('data-needs');
    // An unknown tab value falls back to all features.
    expect(substr_count($this->actingAs($grader->fresh())->get('/showcase?tab=x')->getContent(), 'data-card='))->toBe(substr_count($all, 'data-card='));
});

it('groups every card into one known category, AI first, and hides empty headings', function () {
    showcaseWorld();
    $host = demoUser('host@demo.test');
    $cards = ShowcaseCards::for($host->fresh());
    $ids = array_column($cards, 'id');

    expect($ids)->toHaveCount(count(ShowcaseCards::CATEGORIES))
        ->and(array_diff($ids, array_keys(ShowcaseCards::CATEGORIES)))->toBe([])
        ->and(array_diff(array_keys(ShowcaseCards::CATEGORIES), $ids))->toBe([]);
    foreach ($cards as $card) {
        expect($card['category'])->toBe(ShowcaseCards::CATEGORIES[$card['id']]);
    }

    $html = $this->actingAs($host->fresh())->get('/showcase')->assertOk()->assertSee('AI features')->getContent();
    preg_match_all('/data-category="([^"]+)"/', $html, $groups);
    expect($groups[1])->toBe(ShowcaseCards::CATEGORY_ORDER)->and($groups[1][0])->toBe('ai');
    $ai = strpos($html, 'data-category="ai"');
    foreach (array_slice(ShowcaseCards::CATEGORY_ORDER, 1) as $category) {
        expect($ai)->toBeLessThan(strpos($html, 'data-category="'.$category.'"'));
    }
    expect(strpos($html, 'data-showcase-ai-warning'))->toBeLessThan(strpos($html, 'data-showcase>'));

    $grader = demoUser('grader.usa10@demo.test');
    $mineCards = array_values(array_filter(
        ShowcaseCards::for($grader->fresh()),
        fn ($card) => in_array($card['state'], ['link', 'action'], true)
    ));
    $present = [];
    foreach (ShowcaseCards::CATEGORY_ORDER as $category) {
        if (array_filter($mineCards, fn ($card) => $card['category'] === $category)) {
            $present[] = $category;
        }
    }
    $mine = $this->actingAs($grader->fresh())->get('/showcase?tab=mine')->assertOk()->getContent();
    preg_match_all('/data-category="([^"]+)"/', $mine, $mineGroups);
    expect($present)->not->toBe(ShowcaseCards::CATEGORY_ORDER)
        ->and($mineGroups[1])->toBe($present)
        ->and($mine)->not->toContain('data-category="exam"')
        ->and($mine)->toContain('data-category="ai"');
});

it('lists cards this account cannot use once, in a muted section with no links', function () {
    showcaseWorld();

    $once = function (string $html, User $user): void {
        foreach (array_column(ShowcaseCards::for($user->fresh()), 'id') as $id) {
            expect(substr_count($html, 'data-card="'.$id.'"'))->toBe(1, $user->email.' '.$id);
        }
    };

    $readonly = demoUser('readonly@demo.test');
    $html = $this->actingAs($readonly->fresh())->get('/showcase')->assertOk()->assertSee('Not available with your account')->getContent();
    $lockedAt = strpos($html, 'data-showcase-locked');
    expect($lockedAt)->toBeInt();
    $section = substr($html, $lockedAt);
    $top = substr($html, 0, $lockedAt);
    foreach (['voting', 'translation', 'comments', 'moderation', 'ai_admin', 'users', 'review'] as $id) {
        expect($top)->not->toContain('data-card="'.$id.'"')
            ->and($section)->toContain('data-card="'.$id.'"');
    }
    expect($top)->toContain('data-card="results"')->toContain('data-card="tour"');
    preg_match_all('/<li data-card="([^"]+)" data-state="locked".*?<\/li>/s', $section, $lis);
    expect($lis[1])->not->toBeEmpty();
    foreach ($lis[0] as $li) {
        expect($li)->not->toContain('href=')->not->toContain('<button')->not->toContain('data-try');
    }
    $aiHeading = strpos($section, 'data-category="ai"');
    expect($aiHeading)->toBeInt()->and($aiHeading)->toBeLessThan(strpos($section, 'data-category="voting"'));
    $once($html, $readonly);

    $host = demoUser('host@demo.test');
    $hostHtml = $this->actingAs($host->fresh())->get('/showcase')->assertOk()->getContent();
    expect($hostHtml)->not->toContain('data-showcase-locked')->not->toContain('Not available with your account')
        ->and(substr_count($hostHtml, 'data-card="leader_authoring"'))->toBe(1)
        ->and($hostHtml)->toContain('Turned off on this site');
    $once($hostHtml, $host);

    $leader = aiOffGeneratedLeader();
    $leaderHtml = $this->actingAs($leader->fresh())->get('/showcase')->assertOk()->getContent();
    $leaderLocked = strpos($leaderHtml, 'data-showcase-locked');
    expect($leaderLocked)->toBeInt();
    $leaderSection = substr($leaderHtml, $leaderLocked);
    foreach (['ai_translation', 'model_compare', 'answer_reading', 'help_chat'] as $id) {
        expect(substr($leaderHtml, 0, $leaderLocked))->not->toContain('data-card="'.$id.'"')
            ->and($leaderSection)->toContain('data-card="'.$id.'"')
            ->and($leaderSection)->toContain('AI is turned off for this account');
    }
    $once($leaderHtml, $leader);
});

it('keeps a site-wide limit such as no AI provider out of the account section, even for the host', function () {
    showcaseWorld();
    app()->instance(AiClient::class, new FakeAiClient(array_fill_keys(array_diff(SHOWCASE_AI, ['help_chat']), 'reply')));

    $host = demoUser('host@demo.test');
    expect(cardsOf($host)['help_chat']['state'])->toBe('locked')
        ->and(cardsOf($host)['help_chat']['scope'] ?? null)->toBe('site');
    $html = $this->actingAs($host->fresh())->get('/showcase')->assertOk()->getContent();
    expect($html)->not->toContain('data-showcase-locked')
        ->and(substr_count($html, 'data-card="help_chat"'))->toBe(1);
});

it('fails loudly for a card without a known category', function () {
    expect(fn () => ShowcaseCards::grouped([['id' => 'x', 'category' => 'nope']]))->toThrow(LogicException::class);
});

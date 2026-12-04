<?php

use App\Models\Delegation;
use App\Models\Poll;
use App\Models\Student;
use App\Models\Translation;
use App\Models\User;
use Database\Factories\QuestionFactory;

function frHost(): User
{
    return User::factory()->create(['role_id' => 1, 'locale' => 'fr']);
}

test('the AI model pages show feature labels and status words in French', function () {
    config(['prism.providers.openai.api_key' => '']);
    $host = frHost();

    foreach ([route('ai.models'), route('ai.adapters'), route('ai.settings')] as $url) {
        $html = $this->actingAs($host)->get($url)->assertOk()->getContent();
        expect($html)->not->toContain('Draft translation')->not->toContain('Answer sheet reading')
            ->and($html)->toContain('Brouillon de traduction');
    }

    $this->actingAs($host)->get(route('ai.models'))->assertSee('non configuré')->assertDontSee('not set up');
    $this->actingAs($host)->get(route('ai.settings'))->assertSee('valeurs par défaut de la configuration')->assertDontSee('defaults from config');
});

test('the showcase tabs and the disabled-feature note are translated and name no env variable', function () {
    config(['olym.demo.leader_authoring' => false, 'olym.team_generator.enabled' => false]);
    $html = $this->actingAs(frHost())->get(route('showcase'))->assertOk()->getContent();

    expect($html)->toContain('Toutes les fonctions')->toContain('Ce que je peux faire')
        ->not->toContain('All features')->not->toContain('What I can do')
        ->not->toContain('OLYM_LEADER_AUTHORING')->not->toContain('OLYM_TEAM_GENERATOR');
});

test('language texts: a key the locale file defines is not flagged missing even if equal to English', function () {
    $host = User::factory()->create(['role_id' => 1]);
    $html = $this->actingAs($host)->get(route('ui-translations.index', ['locale' => 'fr', 'missing' => 1, 'q' => 'admin.id']))->assertOk()->getContent();

    expect($html)->not->toContain('aria-label="admin.id"');
});

test('language texts: a refused save keeps the typed value, shows the error once and the page defaults to the UI locale', function () {
    $host = User::factory()->create(['role_id' => 1, 'locale' => 'ms']);

    $this->actingAs($host)->get(route('ui-translations.index'))->assertOk()->assertSee('<option value="ms" selected', false);

    $this->actingAs($host)->from(route('ui-translations.index', ['locale' => 'fr']))
        ->post(route('ui-translations.update'), ['locale' => 'fr', 'key' => 'nav.dashboard', 'value' => 'Bad <b>html</b>'])
        ->assertRedirect()->assertSessionHasErrors('value');

    $html = $this->actingAs($host)->get(route('ui-translations.index', ['locale' => 'fr', 'q' => 'nav.dashboard']))->getContent();
    expect(substr_count($html, 'role="alert"'))->toBe(1)
        ->and($html)->toContain('Bad &lt;b&gt;html&lt;/b&gt;');
});

test('country and language names are translated in the results table and the translations list', function () {
    $japan = Delegation::factory()->create(['name' => 'Japan', 'country_code' => 'JPN']);
    Student::factory()->create(['delegation_id' => $japan->id]);
    Translation::factory()->create(['language' => 'Malay', 'delegation_id' => $japan->id]);
    $host = frHost();

    $this->actingAs($host)->get(route('results.index'))->assertOk()->assertSee('Japon')->assertDontSee('Japan');
    $this->actingAs($host)->get(route('translation.index'))->assertOk()->assertSee('Malais')->assertDontSee('>Malay<', false);
});

test('saving question source content stores it sanitised', function () {
    $question = QuestionFactory::new()->create(['content' => '<p>before</p>']);

    $this->actingAs(User::factory()->create(['role_id' => 2]))
        ->post(route('questions.save-content', $question->id), ['content' => '<p onclick="x()">Keep</p><script>alert(1)</script><img src="http://evil.test/a.png">'])
        ->assertSessionHas('success');

    $stored = $question->fresh()->content;
    expect($stored)->toContain('Keep')->not->toContain('<script')->not->toContain('onclick')->not->toContain('evil.test');
});

test('the main layout has a translated skip link that targets the main content', function () {
    $html = $this->actingAs(frHost())->get(route('dashboard'))->assertOk()->getContent();

    expect($html)->toContain('href="#main-content"')->toContain('Aller au contenu')->toContain('<main id="main-content"');
    auth()->logout();
    $this->get('/login')->assertOk()->assertSee('href="#main-content"', false)->assertSee('<main id="main-content"', false);
});

test('the voting list shows a localised closing date and lists an ended live poll as closed', function () {
    $when = now()->addDays(3)->setTime(1, 57);
    Poll::factory()->create(['title' => 'OpenPoll', 'state' => 'live', 'end_time' => $when]);
    $ended = Poll::factory()->create(['title' => 'EndedPoll', 'state' => 'live', 'end_time' => now()->subMinute()]);

    $html = $this->actingAs(frHost())->get(route('voting.index'))->assertOk()->getContent();
    [$liveSection, $closedSection] = explode('Votes clos', $html, 2);

    expect($html)->not->toContain($when->format('Y-m-d H:i:s'))
        ->and($html)->toContain($when->copy()->locale('fr')->isoFormat('LLL'))
        ->and($liveSection)->toContain('OpenPoll')->not->toContain('EndedPoll')
        ->and($closedSection)->toContain('EndedPoll')
        ->and($ended->fresh()->state)->toBe('closed');
});

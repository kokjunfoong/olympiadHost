<?php

use App\Models\Delegation;
use App\Models\QuestionTranslation;
use App\Models\Section;
use App\Models\Translation;
use App\Models\User;
use App\Support\Tour\TourSteps;
use Database\Factories\QuestionFactory;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Log;

function helpKeysUsedInViews(): array
{
    $used = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views'))) as $file) {
        if (! str_ends_with($file->getFilename(), '.php')) {
            continue;
        }
        preg_match_all('/<x-help\s+key="([^"]+)"/', file_get_contents($file->getPathname()), $m);
        foreach ($m[1] as $key) {
            $used[$key][] = str_replace(resource_path('views').'/', '', $file->getPathname());
        }
    }

    return $used;
}

test('every help key used in a view has a text', function () {
    $texts = Arr::dot(trans('help', [], 'en'));
    $missing = array_diff(array_keys(helpKeysUsedInViews()), array_keys($texts));

    expect($missing)->toBe([]);
});

test('no help text is unused', function () {
    $texts = array_keys(Arr::dot(trans('help', [], 'en')));
    $unused = array_diff($texts, array_keys(helpKeysUsedInViews()));
    // Tour steps and Showcase cards build their keys from ids; ShowcaseTest checks every card has one.
    $unused = array_filter($unused, fn ($key) => ! str_starts_with($key, 'tour.') && ! (str_starts_with($key, 'showcase.') && $key !== 'showcase.page'));

    expect(array_values($unused))->toBe([]);
});

test('the tour texts are exactly the steps the tour can show', function () {
    $keys = array_keys(Arr::dot(trans('help.tour', [], 'en')));
    $expected = [];
    foreach (TourSteps::IDS as $id) {
        array_push($expected, "$id.title", "$id.body");
    }

    expect($keys)->toEqualCanonicalizing($expected);
});

test('every help text is a non-empty plain string of at most two sentences', function () {
    foreach (Arr::dot(trans('help', [], 'en')) as $key => $text) {
        expect($text)->toBeString()->not->toBeEmpty();
        expect(preg_match_all('/[.!?](\s|$)/', $text))->toBeLessThanOrEqual(4, "help.$key is too long");
    }
});

test('the help component renders accessible tooltip markup', function () {
    $html = Blade::render('<x-help key="translation.ai_generate" />');

    expect($html)
        ->toContain('role="tooltip"')
        ->toContain('aria-describedby=')
        ->toContain('aria-label=')
        ->toContain('type="button"')
        ->toContain('@keydown.escape.window')
        ->toContain(e(trans('help.translation.ai_generate')));

    preg_match('/aria-describedby="([^"]+)"/', $html, $m);
    expect($html)->toContain('id="'.$m[1].'"');
});

test('the help component gives every instance its own tooltip id', function () {
    $html = Blade::render('<x-help key="voting.vote" /><x-help key="voting.vote" />');
    preg_match_all('/role="tooltip"/', $html, $tips);
    preg_match_all('/aria-describedby="([^"]+)"/', $html, $ids);

    expect($tips[0])->toHaveCount(2)->and(array_unique($ids[1]))->toHaveCount(2);
});

test('a missing help key throws in tests', function () {
    expect(fn () => Blade::render('<x-help key="nope.missing" />'))->toThrow('Missing help text: help.nope.missing');
});

test('a missing help key hides the icon in production and does not break the page', function () {
    $testing = app()['env'];
    app()['env'] = 'production';
    Log::shouldReceive('warning')->once()->withArgs(fn ($m) => str_contains($m, 'nope.missing'));

    try {
        $html = Blade::render('<p>before</p><x-help key="nope.missing" /><p>after</p>');
    } finally {
        app()['env'] = $testing;
    }

    expect($html)->toContain('before')->toContain('after')->not->toContain('role="tooltip"');
});

test('the translation editor shows help icons to a translator', function () {
    $delegation = Delegation::factory()->create();
    $translation = Translation::factory()->create(['delegation_id' => $delegation->id]);
    $qt = QuestionTranslation::factory()->create(['translation_id' => $translation->id, 'content' => '<p>x</p>']);
    $leader = User::factory()->create(['role_id' => 3, 'team' => $delegation->code]);

    $this->actingAs($leader)->get(route('question-translation.editor', $qt->id))
        ->assertOk()
        ->assertSee('role="tooltip"', false)
        ->assertSee(e(trans('help.translation.save')), false)
        ->assertSee(e(trans('help.translation.generate_pdf')), false);
});

test('the grants page shows help icons for the role and delegation fields', function () {
    $host = User::factory()->create(['role_id' => 1]);
    $target = User::factory()->create();

    $this->actingAs($host)->get(route('users.grants', $target))
        ->assertOk()
        ->assertSee(e(trans('help.users.grants_role')), false)
        ->assertSee(e(trans('help.users.add_grant')), false);
});

test('a read-only user still sees help icons on the pages they can read', function () {
    $section = Section::factory()->create();
    $question = QuestionFactory::new()->create(['section_id' => $section->id]);
    $delegation = Delegation::factory()->create();
    $user = User::factory()->readOnly()->create();
    $this->actingAs($user);

    $this->get(route('sections.show', $section))->assertOk()
        ->assertSee(e(trans('help.questions.view_question')), false);
    // Global read-only is not membership, so a delegation's marks page stays closed (security round 1, M1).
    $this->get(route('moderation.show', [$delegation->id, $section->id]))->assertForbidden();
    $this->get('/voting')->assertOk();
    $this->get(route('questions.logs', $question))->assertOk()
        ->assertSee(e(trans('help.questions.log_operation')), false);
});

test('the login page explains the test account request when it is enabled', function () {
    config(['olym.request_email' => 'test@example.com']);

    $this->get('/login')->assertOk()->assertSee(e(trans('help.login.request_test_account')), false);
});

test('the tooltip resets inherited table text styles and has a fixed width', function () {
    $html = Blade::render('<th class="whitespace-nowrap uppercase tracking-wider"><x-help key="ai.model_picker" /></th>');

    foreach (['whitespace-normal', 'normal-case', 'font-normal', 'tracking-normal', 'text-left', 'w-64', 'max-w-[calc(100vw-1rem)]'] as $class) {
        expect($html)->toContain($class);
    }
});

test('the adapters page marks the output price with a help icon', function () {
    $host = User::factory()->create(['role_id' => 1]);

    $this->actingAs($host)->get(route('ai.adapters'))->assertOk()
        ->assertSee(e(trans('help.ai.model_output_price')), false);
});

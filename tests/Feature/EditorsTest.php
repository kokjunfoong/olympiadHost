<?php

use App\Models\Delegation;
use App\Models\QuestionLog;
use App\Models\QuestionTranslation;
use App\Models\Translation;
use App\Models\User;
use Database\Factories\QuestionFactory;

test('the question logs page shows the edit history after saveContent', function () {
    $admin = User::factory()->create(['role_id' => 2]);
    $question = QuestionFactory::new()->create(['content' => '<p>before-edit</p>']);

    $this->actingAs($admin)
        ->post(route('questions.save-content', $question->id), ['content' => '<p>after-edit</p>'])
        ->assertSessionHas('success');

    expect(QuestionLog::where('question_id', $question->id)->where('operation', 'update')->count())->toBe(1);

    $this->actingAs($admin)->get(route('questions.logs', $question))
        ->assertOk()
        ->assertSee($question->title)
        ->assertSee('update')
        ->assertSee('before-edit', false)
        ->assertSee('after-edit', false);
});

test('the logs page of a question without edits renders', function () {
    $admin = User::factory()->create(['role_id' => 2]);
    $question = QuestionFactory::new()->create();

    $this->actingAs($admin)->get(route('questions.logs', $question))->assertOk();
});

describe('question translation editing', function () {
    beforeEach(function () {
        $this->delegation = Delegation::factory()->create(['name' => 'Narnia']);
        $this->translation = Translation::factory()->create(['delegation_id' => $this->delegation->id]);
        $this->qt = QuestionTranslation::factory()->create([
            'translation_id' => $this->translation->id,
            'content' => '<p>old</p>',
        ]);
    });

    test('a leader of the owning delegation can save a translation', function () {
        $leader = User::factory()->create(['role_id' => 3, 'team' => 'Narnia']);

        $this->actingAs($leader)
            ->put(route('translations.update', $this->qt->id), ['content' => '<p>new</p>', 'base_updated_at' => $this->qt->fresh()->versionToken()])
            ->assertRedirect(route('question-translation.editor', $this->qt->id))
            ->assertSessionHas('success');

        expect($this->qt->fresh()->content)->toBe('<p>new</p>');
    });

    test('the editor saves the translated title, trimmed, and an empty one clears it', function () {
        $leader = User::factory()->create(['role_id' => 3, 'team' => 'Narnia']);

        $this->actingAs($leader)->put(route('translations.update', $this->qt->id), ['content' => '<p>x</p>', 'title' => '  Montrer 1<n<10 et a>b  ', 'base_updated_at' => $this->qt->fresh()->versionToken()])->assertRedirect();
        expect($this->qt->fresh()->title)->toBe('Montrer 1<n<10 et a>b');

        $this->actingAs($leader)->put(route('translations.update', $this->qt->id), ['content' => '<p>y</p>', 'base_updated_at' => $this->qt->fresh()->versionToken()])->assertRedirect();
        expect($this->qt->fresh()->title)->toBe('Montrer 1<n<10 et a>b');

        $this->actingAs($leader)->put(route('translations.update', $this->qt->id), ['content' => '<p>y</p>', 'title' => '', 'base_updated_at' => $this->qt->fresh()->versionToken()])->assertRedirect();
        expect($this->qt->fresh()->title)->toBeNull();
    });

    test('a leader of another delegation cannot set the title', function () {
        $other = User::factory()->create(['role_id' => 3, 'team' => 'Atlantis']);

        $this->actingAs($other)->put(route('translations.update', $this->qt->id), ['content' => '<p>x</p>', 'title' => 'Hacked'])->assertForbidden();

        expect($this->qt->fresh()->title)->toBeNull();
    });

    test('the editor shows the title field', function () {
        $leader = User::factory()->create(['role_id' => 3, 'team' => 'Narnia']);
        $this->qt->update(['title' => 'Mon titre']);

        $this->actingAs($leader)->get(route('question-translation.editor', $this->qt->id))->assertOk()->assertSee('name="title"', false)->assertSee('Mon titre');
    });

    test('a leader of another delegation gets 403 and nothing changes', function () {
        $other = User::factory()->create(['role_id' => 3, 'team' => 'Atlantis']);

        $this->actingAs($other)
            ->put(route('translations.update', $this->qt->id), ['content' => '<p>hacked</p>'])
            ->assertForbidden();

        expect($this->qt->fresh()->content)->toBe('<p>old</p>');
    });

    test('an admin can open the editor and save regardless of team', function () {
        $admin = User::factory()->create(['role_id' => 2, 'team' => 'Atlantis']);

        $this->actingAs($admin)->get(route('question-translation.editor', $this->qt->id))->assertOk();
        $this->actingAs($admin)
            ->put(route('translations.update', $this->qt->id), ['content' => '<p>admin</p>', 'base_updated_at' => $this->qt->fresh()->versionToken()])
            ->assertRedirect();

        expect($this->qt->fresh()->content)->toBe('<p>admin</p>');
    });

    test('a leader of the owning delegation can open the editor', function () {
        $leader = User::factory()->create(['role_id' => 3, 'team' => 'Narnia']);

        $this->actingAs($leader)->get(route('question-translation.editor', $this->qt->id))->assertOk();
    });

    test('a leader of another delegation cannot open the editor', function () {
        $other = User::factory()->create(['role_id' => 3, 'team' => 'Atlantis']);

        $this->actingAs($other)->get(route('question-translation.editor', $this->qt->id))->assertForbidden();
    });
});

test('the question history renders a git-style diff with escaped text', function () {
    $admin = User::factory()->create(['role_id' => 2]);
    $question = QuestionFactory::new()->create(['content' => '<p>keep</p><p>old line</p>']);

    $this->actingAs($admin)
        ->post(route('questions.save-content', $question->id), ['content' => '<p>keep</p><p>new line</p><p>&lt;img src=x onerror=alert(1)&gt;</p>'])
        ->assertSessionHas('success');

    $this->actingAs($admin)->get(route('questions.logs', $question))
        ->assertOk()
        ->assertSee('+2', false)
        ->assertSee('−1', false)
        ->assertSee('<mark', false)->assertSee('old')
        ->assertSee('new')
        ->assertDontSee('<img src=x', false)
        ->assertSee('&lt;img src=x', false);
});

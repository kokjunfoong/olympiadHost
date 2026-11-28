<?php

use App\Models\Section;
use App\Models\User;

beforeEach(function () {
    $this->host = User::factory()->create(['role_id' => 1]);
});

test('empty lists show the empty state with the create action for the host', function () {
    $this->actingAs($this->host)->get(route('sections.index'))
        ->assertSuccessful()->assertSee('data-empty-state', false)->assertSee(__('common.no_sections_found'))->assertSee(__('common.create_new_section'));

    $this->actingAs($this->host)->get(route('translation.index'))
        ->assertSuccessful()->assertSee(__('translation.no_translations_found'))->assertSee(__('translation.create_new_translation'));

    $this->actingAs($this->host)->get(route('delegations.index'))
        ->assertSuccessful()->assertSee(__('admin.no_delegations_yet'));

    $this->actingAs($this->host)->get(route('students.index'))
        ->assertSuccessful()->assertSee(__('students.no_students_in_your_delegation'));
});

test('a section without questions shows the empty state with a create question button', function () {
    $section = Section::factory()->create();
    $this->actingAs($this->host)->get(route('sections.show', $section))
        ->assertSuccessful()->assertSee(__('sections.no_questions_found'))->assertSee(__('sections.create_new_question'));
});

test('a field error appears once, next to the field, with no summary box', function (string $page, string $action, array $data, string $field) {
    $html = $this->actingAs($this->host)->from(route($page))->followingRedirects()->post(route($action), $data)->assertSuccessful()->getContent();
    $message = app('translator')->get('validation.required', ['attribute' => $field]);
    expect(substr_count($html, e($message)))->toBe(1)
        ->and($html)->toContain('text-red-700 dark:text-red-300')
        ->and($html)->toContain('border-red-500');
})->with([
    'section create' => ['create', 'sections.store', ['title' => '', 'description' => 'x'], 'title'],
    'user create' => ['users.create', 'users.store', ['name' => '', 'email' => 'a@b.test', 'password' => 'secret-pass-1', 'team' => 'T'], 'name'],
    'delegation create' => ['delegations.create', 'delegations.store', ['name' => '', 'tag' => 'ABC'], 'name'],
]);

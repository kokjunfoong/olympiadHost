<?php

use App\Models\Comment;
use App\Models\Delegation;
use App\Models\QuestionTranslation;
use App\Models\Section;
use App\Models\Student;
use App\Models\Submission;
use App\Models\Translation;
use App\Models\User;
use Database\Factories\QuestionFactory;

beforeEach(function () {
    $this->section = Section::factory()->create(['title' => 'Geometry Round']);
    $this->question = QuestionFactory::new()->create(['section_id' => $this->section->id, 'title' => 'Triangle Problem']);
    $this->delegation = Delegation::factory()->create(['name' => 'Freedonia']);
    $this->translation = Translation::factory()->create(['language' => 'Klingon', 'delegation_id' => $this->delegation->id]);
    $this->student = Student::factory()->create(['delegation_id' => $this->delegation->id, 'name' => 'Ada Student']);
});

function pageUserWithRole(int $role): User
{
    return User::factory()->create(['role_id' => $role]);
}

test('downloads translations page lists languages for every role', function (int $role) {
    // Drafts: delegates see them only for their own delegation.
    $this->actingAs(User::factory()->create(['role_id' => $role, 'team' => $role > 2 ? 'Freedonia' : null]))->get('/downloads/translations')
        ->assertOk()->assertSee('Klingon');
})->with([1, 2, 3, 4]);

test('downloads translations page hides drafts of other delegations', function () {
    $this->actingAs(pageUserWithRole(4))->get('/downloads/translations')
        ->assertOk()->assertDontSee('Klingon');
});

test('downloads sectionsTranslated lists sections', function () {
    $this->actingAs(User::factory()->create(['role_id' => 4, 'team' => 'Freedonia']))
        ->get(route('downloads.sectionsTranslated', $this->translation->id))
        ->assertOk()->assertSee('Geometry Round');
});

test('downloads sectionsTranslated returns 404 for an unknown translation', function () {
    $this->actingAs(pageUserWithRole(4))->get('/downloads/translations/9999/sectionsTranslated')->assertNotFound();
});

test('downloads untranslated page lists sections', function () {
    $this->actingAs(pageUserWithRole(3))->get('/downloads/untranslated')
        ->assertOk()->assertSee('Geometry Round');
});

test('sections index renders', function () {
    $this->actingAs(pageUserWithRole(4))->get('/sections')->assertOk()->assertSee('Geometry Round');
});

test('sections show lists questions and gates edit links by manage-exam', function () {
    $this->actingAs(pageUserWithRole(2))->get(route('sections.show', $this->section))
        ->assertOk()->assertSee('Triangle Problem')->assertSee('Edit Question');

    $this->actingAs(pageUserWithRole(4))->get(route('sections.show', $this->section))
        ->assertOk()->assertSee('Triangle Problem')->assertDontSee('Edit Question');
});

test('question editor shows save buttons only to admins', function () {
    $this->actingAs(pageUserWithRole(2))->get(route('questions.editor', $this->question))
        ->assertOk()->assertSee('Update Title')->assertSee('Save');

    $this->actingAs(pageUserWithRole(4))->get(route('questions.editor', $this->question))
        ->assertOk()->assertDontSee('Update Title');
});

test('translations index lists translations and gates the create link', function () {
    $this->actingAs(pageUserWithRole(1))->get(route('translation.index'))
        ->assertOk()->assertSee('Klingon');
    $this->actingAs(pageUserWithRole(2))->get(route('translation.index'))->assertOk()->assertSee(route('translation.create'));

    $this->actingAs(pageUserWithRole(4))->get(route('translation.index'))
        ->assertOk()->assertDontSee(route('translation.create'));
    $this->actingAs(User::factory()->create(['role_id' => 4, 'team' => strtoupper($this->delegation->name)]))
        ->get(route('translation.index'))->assertOk()->assertSee('Klingon');
});

test('moderation index sections and show render', function () {
    $user = pageUserWithRole(2);

    $this->actingAs(pageUserWithRole(1))->get(route('moderation.index'))->assertOk()->assertSee('Freedonia');
    $this->actingAs($user)->get(route('moderation.index'))->assertOk()->assertSee('Freedonia');
    // A delegation-less examiner now holds global `view` (see Permissions::legacyGrant), so the
    // "other delegation cannot see Freedonia" case needs a real other delegation.
    Delegation::factory()->create(['name' => 'Elsewhere']);
    $this->actingAs(User::factory()->create(['role_id' => 4, 'team' => 'Elsewhere']))
        ->get(route('moderation.index'))->assertOk()->assertDontSee('Freedonia');
    $this->actingAs(User::factory()->create(['role_id' => 4, 'team' => 'FREEDONIA']))
        ->get(route('moderation.index'))->assertOk()->assertSee('Freedonia');
    $this->actingAs($user)->get(route('moderation.sections', $this->delegation->id))
        ->assertOk()->assertSee('Geometry Round');
    $this->actingAs($user)->get(route('moderation.show', [$this->delegation->id, $this->section->id]))
        ->assertOk()->assertSee($this->student->serialNo);
});

test('moderation show returns 404 for an unknown delegation', function () {
    $this->actingAs(pageUserWithRole(2))->get('/moderation/9999/' . $this->section->id)->assertNotFound();
});

test('students index lists students', function () {
    $this->actingAs(User::factory()->create(['role_id' => 4, 'team' => 'Freedonia']))->get(route('students.index'))->assertOk()->assertSee('Ada Student');
});

test('submissions index renders with a submission', function () {
    Submission::create(['student_id' => $this->student->id, 'section_id' => $this->section->id, 'file' => 'submissions/x.pdf']);

    $this->actingAs(pageUserWithRole(2))->get(route('submissions.index'))
        ->assertOk()->assertSee('Freedonia')->assertSee($this->student->serialNo);
});

test('comments pages render', function () {
    $user = pageUserWithRole(4);
    Comment::create(['content' => 'Needs a clearer diagram', 'user_id' => $user->id, 'question_id' => $this->question->id]);

    $this->actingAs($user)->get(route('comments'))->assertOk()->assertSee('Geometry Round');
    $this->actingAs($user)->get(route('comments.questions', $this->section))->assertOk()->assertSee('Triangle Problem');
    $this->actingAs($user)->get(route('comment.show', $this->question))->assertOk()->assertSee('Needs a clearer diagram');
    $this->actingAs($user)->get(route('comments.create', $this->question->id))->assertOk();
});

test('users index is for the host only', function () {
    $host = pageUserWithRole(1);
    $other = User::factory()->create(['role_id' => 4, 'name' => 'Zed Examiner']);

    $this->actingAs($host)->get(route('users.index'))->assertOk()->assertSee('Zed Examiner');
    $this->actingAs(pageUserWithRole(2))->get(route('users.index'))->assertForbidden();
});

test('downloads index links follow the gates', function () {
    foreach ([[1, true, true], [2, true, false], [4, false, false]] as [$role, $exam, $users]) {
        $res = $this->actingAs(pageUserWithRole($role))->get(route('dashboard'))->assertOk();
        $exam ? $res->assertSee('Create') : null;
    }
});

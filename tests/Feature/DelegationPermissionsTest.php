<?php

use App\Http\Middleware\VerifyCsrfToken;
use App\Livewire\CreateTranslationForm;
use App\Livewire\PollForm;
use App\Livewire\TranslationQuestionList;
use App\Livewire\UpdatePoll;
use App\Models\Delegation;
use App\Models\Mark;
use App\Models\Option;
use App\Models\Poll;
use App\Models\QuestionTranslation;
use App\Models\Section;
use App\Models\Student;
use App\Models\Translation;
use App\Models\User;
use App\Support\Permissions;
use Database\Factories\QuestionFactory;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

/**
 * Every non-GET route: the abilities that let a request through, and the kind
 * of check: true = on the delegation that owns the resource, false = on any
 * delegation, 'global' = only a grant on every delegation (tournament-wide actions). The coverage test
 * below fails when a write route is added without an entry here.
 */
const WRITE_ROUTES = [
    'footer.save-footer' => [['set-questions'], 'global'],
    'header.save-header' => [['set-questions'], 'global'],
    'footer.upload-image' => [['set-questions'], 'global'],
    'header.upload-image' => [['set-questions'], 'global'],
    'footer.generate-pdf' => [['set-questions'], 'global'],
    'header.generate-pdf' => [['set-questions'], 'global'],
    'ckeditor.upload' => [['set-questions', 'translate', 'manage-exam'], false],
    'upload-image' => [['set-questions', 'translate', 'manage-exam'], false],
    'comments.store' => [['comment'], false],
    'delegations.store' => [['manage-exam'], 'global'],
    'delegations.destroy' => [['manage-exam'], 'global'],
    'moderation.saveMarks' => [['grade'], true],
    'moderation.readSheet' => [['grade'], true],
    'moderation.submit' => [['grade'], true],
    'moderation.approve' => [['review'], true],
    'moderation.sendBack' => [['review'], true],
    'moderation.moderate' => [['manage-exam'], true],
    'moderation.unlock' => [['manage-exam'], true],
    'results.publish' => [['manage-exam'], 'global'],
    'results.unpublish' => [['manage-exam'], 'global'],
    'results.medals' => [['manage-exam'], 'global'],
    'translations.finalise' => [['translate'], true],
    'translations.finaliseSection' => [['translate'], true],
    'translations.reopen' => [[], true],
    'translations.reopenSection' => [[], true],
    'questions.store' => [['set-questions'], 'global'],
    'questions.save-content' => [['set-questions'], 'global'],
    'questions.destroy' => [['set-questions'], 'global'],
    'questions.updateTitle' => [['set-questions'], 'global'],
    'sections.store' => [['set-questions'], 'global'],
    'sections.update' => [['set-questions'], 'global'],
    'sections.share' => [['set-questions'], 'global'],
    'sections.delete' => [['set-questions'], 'global'],
    'front-pages.store' => [['set-questions'], 'global'],
    'front-pages.update' => [['set-questions'], 'global'],
    'front-pages.destroy' => [['set-questions'], 'global'],
    'front-pages.move' => [['set-questions'], 'global'],
    'translations.frontPage.update' => [['translate'], true],
    'student.store' => [['manage-students', 'manage-exam'], false],
    'students.update' => [['manage-students', 'manage-exam'], false],
    'students.destroy' => [['manage-exam'], 'global'],
    'submissions.store' => [['grade', 'manage-exam'], false],
    'submissions.destroy' => [['manage-exam'], 'global'],
    'translations.update' => [['translate'], true],
    'glossary.store' => [['translate'], true],
    'glossary.update' => [['translate'], true],
    'glossary.destroy' => [['translate'], true],
    'glossary.import' => [['translate'], true],
    'glossary.site.store' => [['manage-exam'], 'global'],
    'glossary.site.update' => [['manage-exam'], 'global'],
    'glossary.site.destroy' => [['manage-exam'], 'global'],
    'glossary.site.import' => [['manage-exam'], 'global'],
    'translations.markChecked' => [['translate'], true],
    'unvote' => [['vote'], false],
    'vote' => [['vote'], false],
    'users.store' => [['manage-users'], 'global'],
    'users.destroy' => [['manage-users'], 'global'],
    'users.grants.store' => [['manage-users'], 'global'],
    'users.grants.destroy' => [['manage-users'], 'global'],
    'ai.settings.update' => [['manage-users'], 'global'],
    'ai.settings.reset' => [['manage-users'], 'global'],
    'ai.adapters.feature.update' => [['manage-users'], 'global'],
    'ai.adapters.models.store' => [['manage-users'], 'global'],
    'ai.adapters.models.destroy' => [['manage-users'], 'global'],
    'AItranslation' => [['translate'], true],
    'translationPDF' => [['translate'], true],
    'questions.generate-pdf' => [['set-questions'], 'global'],
    'comments.categorize' => [['manage-polls'], 'global'],
    'ui-translations.update' => [['manage-users'], 'global'],
    'settings.source-language.update' => [['manage-users'], 'global'],
    'voting.store' => [['manage-polls'], 'global'],
    'voting.destroy' => [['manage-polls'], 'global'],
];

/** Routes whose middleware only needs the permission on some delegation; the controller checks the student's own delegation (StudentProfileTest). */
const CONTROLLER_CHECKED = ['student.store', 'students.update'];

/** Shared livewire endpoints: checked per action (AppServiceProvider), not per route. */
const LIVEWIRE_ROUTES = ['default.livewire.update', 'livewire.upload-file'];

function writeRoutes(): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->reject(fn ($r) => array_diff($r->methods(), ['GET', 'HEAD']) === [] || $r->getName() === 'locale.update')
        ->all();
}

function permFixtures(): array
{
    $section = Section::factory()->create();
    $question = QuestionFactory::new()->create(['section_id' => $section->id]);
    $fx = ['section' => $section, 'question' => $question, 'frontPage' => $section->frontPages()->create(['position' => 1, 'title' => 'Cover'])];

    foreach ([10, 11] as $n) {
        $d = Delegation::create(['name' => "United States $n", 'tag' => 'USA', 'number' => $n]);
        $t = Translation::factory()->create(['delegation_id' => $d->id]);
        $fx[$n] = [
            'delegation' => $d,
            'qt' => QuestionTranslation::factory()->create(['translation_id' => $t->id, 'question_id' => $question->id]),
            'student' => Student::factory()->create(['delegation_id' => $d->id]),
        ];
    }

    $poll = Poll::factory()->create();
    $fx['option'] = Option::factory()->create(['poll_id' => $poll->id]);
    $fx['poll'] = $poll;
    $fx['victim'] = User::factory()->withoutRole()->create();

    return $fx;
}

/** [method, url] for a write route, aimed at delegation $n's resources. */
function writeRequest(string $name, array $fx, int $n): array
{
    $route = Route::getRoutes()->getByName($name);
    $params = [
        'question' => $fx['question']->id, 'questionId' => $fx['question']->id, 'question_id' => $fx['question']->id,
        'section' => $fx['section']->id, 'section_id' => $fx['section']->id,
        'delegation' => $fx[$n]['delegation']->id, 'delegation_id' => $fx[$n]['delegation']->id,
        'student' => $fx[$n]['student']->id, 'id' => 999999, 'submission' => 999999, 'page' => $fx['frontPage']->id, 'pageId' => $fx['frontPage']->id,
        'questionTranslationId' => $fx[$n]['qt']->id, 'translationId' => $fx[$n]['qt']->translation_id, 'sectionId' => $fx['section']->id,
        'feature' => 'translation', 'option' => $fx['option']->id, 'poll' => $fx['poll']->id, 'user' => $fx['victim']->id,
    ];
    $url = route($name, array_intersect_key($params, array_flip($route->parameterNames())));
    $method = collect($route->methods())->reject(fn ($m) => $m === 'HEAD')->first();

    return [$method, $url];
}

beforeEach(function () {
    $this->withoutMiddleware(VerifyCsrfToken::class);
});

test('every write route is in the matrix and declares a permission check', function () {
    $names = [];
    foreach (writeRoutes() as $route) {
        $name = $route->getName();
        // guest.login is a public sign-in, gated by the read-only account check, not a can: permission.
        // It stays in writeRoutes() so a signed-in read-only user still gets 403 from ReadOnlyGuard.
        if (in_array($name, LIVEWIRE_ROUTES, true) || $route->uri() === 'broadcasting/auth' || $name === 'guest.login') {
            continue;
        }
        $names[] = $name;
        $checks = array_filter($route->gatherMiddleware(), fn ($m) => is_string($m)
            && (str_starts_with($m, 'can:') || str_starts_with($m, 'can.global:') || str_starts_with($m, 'check.translation.delegation:') || $m === 'section.author'));
        expect($checks)->not->toBeEmpty("$name has no permission middleware");
        // section.author is can.global:set-questions plus, with the demo flag, the section's own leader.
        $isGlobal = (bool) array_filter($checks, fn ($m) => str_starts_with($m, 'can.global:') || $m === 'section.author');
        expect($isGlobal)->toBe((WRITE_ROUTES[$name][1] ?? null) === 'global', "$name: matrix kind and middleware disagree");
    }

    expect($names)->toEqualCanonicalizing(array_keys(WRITE_ROUTES));
});

test('a user holding only one permission on USA-10 passes only the matching routes, and only on USA-10', function (string $permission) {
    $fx = permFixtures();
    $user = User::factory()->withoutRole()->create();
    $user->grantPermission($permission, $fx[10]['delegation']);

    foreach (WRITE_ROUTES as $name => [$abilities, $scoped]) {
        if (in_array($name, CONTROLLER_CHECKED, true)) {
            continue;
        }
        $allowed = in_array($permission, $abilities, true);
        // Roll back each route's writes so a delete cannot hide the next route's fixtures.
        DB::beginTransaction();
        try {

            [$method, $url] = writeRequest($name, $fx, 11);
            $status = $this->actingAs($user)->call($method, $url)->status();
            if ($scoped || ! $allowed) {
                expect($status)->toBe(403, "$permission on $name for USA-11 gave $status");
            } else {
                expect($status)->not->toBe(403, "$permission on unscoped $name was refused")->toBeLessThan(500, "$permission on $name gave $status");
            }

            [$method, $url] = writeRequest($name, $fx, 10);
            $status = $this->actingAs($user)->call($method, $url)->status();
            if ($allowed && $scoped !== 'global') {
                expect($status)->not->toBe(403, "$permission on $name for USA-10 was refused")->toBeLessThan(500, "$permission on $name gave $status");
            } else {
                expect($status)->toBe(403, "$permission on $name for USA-10 gave $status");
            }
        } finally {
            DB::rollBack();
        }
    }
})->with(array_values(array_diff(Permissions::ALL, Permissions::BUNDLE_ONLY)));

test('a tournament-wide action needs the permission on every delegation, a single delegation is not enough', function (string $permission) {
    $fx = permFixtures();
    $single = User::factory()->withoutRole()->create();
    $single->grantPermission($permission, $fx[10]['delegation']);
    $everywhere = User::factory()->withoutRole()->create();
    $everywhere->grantPermission($permission);

    foreach (WRITE_ROUTES as $name => [$abilities, $kind]) {
        if ($kind !== 'global' || ! in_array($permission, $abilities, true)) {
            continue;
        }
        DB::beginTransaction();
        try {
            [$method, $url] = writeRequest($name, $fx, 10);
            expect($this->actingAs($single)->call($method, $url)->status())->toBe(403, "$permission on one delegation passed $name");
            expect($this->actingAs($everywhere)->call($method, $url)->status())->not->toBe(403, "$permission on every delegation was refused on $name")->toBeLessThan(500);
        } finally {
            DB::rollBack();
        }
    }
})->with(['set-questions', 'manage-exam', 'manage-users']);

test('the read pages of tournament-wide admin follow the same global rule', function () {
    $fx = permFixtures();
    $single = User::factory()->withoutRole()->create();
    $single->grantRole('admin', $fx[10]['delegation']);
    $global = User::factory()->withoutRole()->create();
    $global->grantRole('admin');

    foreach (['delegations.index', 'delegations.create', 'translation.create'] as $name) {
        $this->actingAs($single)->get(route($name))->assertForbidden();
    }
    $this->actingAs($single)->post(route('header.generate-pdf'))->assertForbidden();
    foreach (['delegations.index', 'delegations.create', 'student.create'] as $name) {
        $this->actingAs($global)->get(route($name))->assertOk();
    }
    $this->actingAs($single)->get(route('users.index'))->assertForbidden();
    $this->actingAs($single)->get(route('ai.settings'))->assertForbidden();
});

test('a global grant reaches every delegation', function () {
    $fx = permFixtures();
    $user = User::factory()->withoutRole()->create();
    $user->grantRole('grader');

    foreach ([10, 11] as $n) {
        [$method, $url] = writeRequest('moderation.saveMarks', $fx, $n);
        expect($this->actingAs($user)->call($method, $url)->status())->not->toBe(403);
    }
});

test('a read-only user gets 403 on every write route, including ones not in the matrix', function () {
    $fx = permFixtures();
    $user = User::factory()->readOnly()->create();

    foreach (writeRoutes() as $route) {
        if ($route->getName() === 'default.livewire.update' || $route->uri() === 'broadcasting/auth') {
            continue;
        }
        $name = $route->getName();
        $methods = array_diff($route->methods(), ['GET', 'HEAD']);
        $url = $name && isset(WRITE_ROUTES[$name]) ? writeRequest($name, $fx, 10)[1] : url($route->uri());
        foreach ($methods as $method) {
            expect($this->actingAs($user)->call($method, $url)->status())->toBe(403, "$method {$route->uri()}");
        }
    }
});

test('a read-only user gets 403 on every Livewire write action', function () {
    $fx = permFixtures();
    $user = User::factory()->readOnly()->create();

    Livewire::actingAs($user)->test(PollForm::class)->call('submitForm')->assertForbidden();
    Livewire::actingAs($user)->test(UpdatePoll::class, ['poll' => $fx['poll']])->call('submitForm')->assertForbidden();
    Livewire::actingAs($user)->test(CreateTranslationForm::class)->call('submitForm')->assertForbidden();
    foreach (['createTranslation', 'deleteTranslation', 'updateTranslation'] as $action) {
        Livewire::actingAs($user)->test(TranslationQuestionList::class, ['translation' => $fx[10]['qt']->translation, 'section' => $fx['section']])
            ->call($action, $fx['question']->id)->assertForbidden();
    }
    // Deny by default: even a harmless action no list names is refused.
    Livewire::actingAs($user)->test(PollForm::class)->call('addOption')->assertForbidden();

    expect(QuestionTranslation::count())->toBe(2)->and(Poll::count())->toBe(1);
});

test('Livewire write actions check the permission for users who are not read-only', function () {
    $fx = permFixtures();
    $grader = User::factory()->withoutRole()->create();
    $grader->grantRole('grader', $fx[10]['delegation']);
    $translator = User::factory()->withoutRole()->create();
    $translator->grantRole('translator', $fx[10]['delegation']);

    Livewire::actingAs($grader)->test(PollForm::class)->call('submitForm')->assertForbidden();
    Livewire::actingAs($translator)->test(TranslationQuestionList::class, ['translation' => $fx[11]['qt']->translation, 'section' => $fx['section']])
        ->call('deleteTranslation', $fx['question']->id)->assertForbidden();
    Livewire::actingAs($translator)->test(TranslationQuestionList::class, ['translation' => $fx[10]['qt']->translation, 'section' => $fx['section']])
        ->call('deleteTranslation', $fx['question']->id);

    expect(QuestionTranslation::find($fx[10]['qt']->id))->toBeNull()
        ->and(QuestionTranslation::find($fx[11]['qt']->id))->not->toBeNull();
});

test('a read-only user can still sign out', function () {
    $user = User::factory()->readOnly()->create();

    Livewire::actingAs($user)->test('layout.navigation')->call('logout')->assertRedirect('/');
    $this->assertGuest();
});

test('a read-only user sees the shared pages but no other delegation drafts', function () {
    $fx = permFixtures();
    $user = User::factory()->readOnly()->create();
    $this->actingAs($user);

    foreach (['/dashboard', '/sections', '/voting', '/students', '/submissions', '/comments', '/translation',
        route('sections.show', $fx['section']), route('comment.show', $fx['question']), route('voting.show', $fx['poll'])] as $url) {
        $this->get($url)->assertOk();
    }
    // A global read-only grant is not membership: no delegation's marks or sheets before release.
    $this->get(route('moderation.sections', $fx[10]['delegation']))->assertForbidden();
    $this->get(route('moderation.show', [$fx[11]['delegation']->id, $fx['section']->id]))->assertForbidden();

    // ...so the moderation list offers no delegation links that would only answer 403.
    $this->get('/moderation')->assertOk()->assertDontSee('United States 10')->assertDontSee('United States 11')
        ->assertDontSee('Save Marks');
    $this->get(route('voting.show', $fx['poll']))->assertDontSee(route('vote', $fx['option']->id), false);
    $this->get(route('comment.show', $fx['question']))->assertDontSee(route('comments.create', ['question_id' => $fx['question']->id]), false);
    $this->get(route('translation.sections', $fx[10]['qt']->translation_id))->assertForbidden();
    $this->post(route('AItranslation', $fx[10]['qt']->id))->assertForbidden();
    $this->post(route('comments.categorize', $fx['question']->id))->assertForbidden();
});

test('read-only on one delegation reads its drafts but cannot edit them', function () {
    $fx = permFixtures();
    $user = User::factory()->withoutRole()->create();
    $user->grantRole('read-only', $fx[10]['delegation']);
    $this->actingAs($user);

    $this->get(route('translation.sections', $fx[10]['qt']->translation_id))->assertOk();
    $this->get(route('translation.sections', $fx[11]['qt']->translation_id))->assertForbidden();
    $this->get(route('question-translation.editor', $fx[10]['qt']->id))->assertForbidden();
    $this->put(route('translations.update', $fx[10]['qt']->id), ['content' => 'x'])->assertForbidden();
});

test('the owner scenarios: grade but not vote, translate but not grade, everything but set questions and vote', function () {
    $fx = permFixtures();
    $mk = function (string $bundle) use ($fx) {
        $u = User::factory()->withoutRole()->create();
        $u->grantRole($bundle, $fx[10]['delegation']);

        return $u;
    };
    $marks = fn ($n) => route('moderation.saveMarks', [$fx[$n]['delegation']->id, $fx['section']->id]);

    $grader = $mk('grader');
    $this->actingAs($grader)->post($marks(10))->assertRedirect();
    $this->actingAs($grader)->post($marks(11))->assertForbidden();
    $this->actingAs($grader)->post(route('vote', $fx['option']))->assertForbidden();

    $translator = $mk('translator');
    $this->actingAs($translator)->put(route('translations.update', $fx[10]['qt']->id), ['content' => '<p>ok</p>', 'base_updated_at' => $fx[10]['qt']->versionToken()])->assertRedirect();
    $this->actingAs($translator)->put(route('translations.update', $fx[11]['qt']->id), ['content' => '<p>no</p>'])->assertForbidden();
    $this->actingAs($translator)->post($marks(10))->assertForbidden();

    $full = $mk('delegation-full');
    $this->actingAs($full)->post($marks(10))->assertRedirect();
    $this->actingAs($full)->post(route('vote', $fx['option']))->assertForbidden();
    $this->actingAs($full)->post(route('sections.store'), ['title' => 'T', 'description' => 'D'])->assertForbidden();
    $this->actingAs($full)->post($marks(11))->assertForbidden();
});

test('delegation codes: country plus number, unique, and several per country', function () {
    $a = Delegation::create(['name' => 'United States', 'tag' => 'usa', 'number' => 10]);
    $b = Delegation::create(['name' => 'United States', 'tag' => 'USA', 'number' => 11]);
    $c = Delegation::create(['name' => 'Freedonia', 'tag' => 'FRE']);
    $d = Delegation::create(['name' => 'Freedonia B', 'tag' => 'FRE']);

    expect([$a->code, $b->code, $c->code, $d->code])->toBe(['USA-10', 'USA-11', 'FRE', 'FRE-2'])
        ->and($a->country_code)->toBe('USA')
        ->and(Delegation::findByTeam('usa-10')?->id)->toBe($a->id)
        ->and(Delegation::findByTeam('freedonia')?->id)->toBe($c->id)
        ->and(Delegation::findByTeam(''))->toBeNull();

    expect(fn () => Delegation::create(['name' => 'Dup', 'tag' => 'USA', 'code' => 'usa-10']))
        ->toThrow(QueryException::class);
});

test('the delegations form makes numbered codes and refuses a duplicate', function () {
    $admin = User::factory()->create(['role_id' => 2]);
    $this->actingAs($admin)->post(route('delegations.store'), ['name' => 'US', 'tag' => 'USA', 'number' => 10])->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('delegations.store'), ['name' => 'US', 'tag' => 'USA', 'number' => 10])->assertSessionHasErrors('number');

    expect(Delegation::where('code', 'USA-10')->count())->toBe(1);
});

test('legacy role ids and teams map to grants, and changing them re-maps', function () {
    $own = Delegation::create(['name' => 'Narnia', 'tag' => 'NAR']);
    $leader = User::factory()->create(['role_id' => 3, 'team' => 'NARNIA']);

    expect($leader->hasPermissionIn('translate', $own))->toBeTrue()
        ->and($leader->hasPermissionIn('translate', Delegation::create(['name' => 'X', 'tag' => 'XXX'])))->toBeFalse()
        ->and($leader->isReadOnly())->toBeFalse();

    $leader->update(['role_id' => 2]);
    $leader->forgetGrants();
    expect($leader->isAdmin())->toBeTrue()->and($leader->grants()->pluck('name')->all())->toBe(['admin']);

    $teamless = User::factory()->create(['role_id' => 4, 'team' => null]);
    expect($teamless->hasPermissionIn('vote'))->toBeFalse()
        ->and($teamless->hasPermissionIn('translate', $own))->toBeFalse()
        ->and($teamless->hasPermissionIn('view', $own))->toBeTrue()
        ->and($teamless->canViewDraftsOf($own))->toBeFalse();
});

test('legacy sync keeps grants given through the admin page', function () {
    $d = Delegation::create(['name' => 'Narnia', 'tag' => 'NAR']);
    $user = User::factory()->create(['role_id' => 4]);
    $user->grantRole('grader', $d);
    $user->update(['team' => 'Narnia']);

    expect($user->grants()->pluck('name')->sort()->values()->all())->toBe(['examiner', 'grader']);
});

test('the host assigns and removes grants; nobody else can', function () {
    $d = Delegation::create(['name' => 'US', 'tag' => 'USA', 'number' => 10]);
    $host = User::factory()->create(['role_id' => 1]);
    $target = User::factory()->withoutRole()->create();

    $this->actingAs($host)->get(route('users.grants', $target))->assertOk()->assertSee('No grants');
    $this->actingAs($host)->post(route('users.grants.store', $target), ['role' => 'grader', 'delegation_id' => $d->id])->assertRedirect();
    $this->actingAs($host)->get(route('users.grants', $target))->assertSee('USA-10');
    expect($target->fresh()->hasPermissionIn('grade', $d))->toBeTrue();

    $this->actingAs($host)->post(route('users.grants.store', $target), ['role' => 'superuser'])->assertSessionHasErrors('role');
    $this->actingAs($host)->post(route('users.grants.store', $target), ['role' => 'grader', 'delegation_id' => 99999])->assertSessionHasErrors('delegation_id');

    $this->actingAs(User::factory()->create(['role_id' => 2]))
        ->post(route('users.grants.store', $target), ['role' => 'host'])->assertForbidden();
    $this->actingAs($target)->post(route('users.grants.store', $target), ['role' => 'host'])->assertForbidden();

    $this->actingAs($host)->delete(route('users.grants.destroy', $target), ['role' => 'grader', 'team_id' => $d->id])->assertRedirect();
    expect($target->fresh()->hasPermissionIn('grade', $d))->toBeFalse();
});

test('the demo seeder creates the read-only and USA test logins', function () {
    $this->seed(DemoSeeder::class);

    $ro = User::where('email', 'readonly@demo.test')->first();
    $grader = User::where('email', 'grader.usa10@demo.test')->first();
    $usa10 = Delegation::where('code', 'USA-10')->first();
    $usa11 = Delegation::where('code', 'USA-11')->first();

    expect($ro->isReadOnly())->toBeTrue()
        ->and($grader->hasPermissionIn('grade', $usa10))->toBeTrue()
        ->and($grader->hasPermissionIn('grade', $usa11))->toBeFalse()
        ->and($grader->hasPermissionIn('vote'))->toBeFalse()
        ->and(User::where('email', 'full.usa10@demo.test')->first()->hasPermissionIn('set-questions'))->toBeFalse();
});

test('a grader cannot write another delegation\'s marks through their own delegation\'s URL', function () {
    $fx = permFixtures();
    $grader = User::factory()->withoutRole()->create();
    $grader->grantRole('grader', $fx[10]['delegation']);
    $foreign = $fx[11]['student']->id;

    $this->actingAs($grader)->post(route('moderation.saveMarks', [$fx[10]['delegation']->id, $fx['section']->id]), [
        'students' => [$foreign],
        'marks' => [$foreign => [$fx['question']->id => '9']],
    ])->assertSessionHasErrors('students.0');

    expect(Mark::count())->toBe(0);
});

test('malformed delegation ids in the URL never match a grant', function (string $pattern) {
    $fx = permFixtures();
    $grader = User::factory()->withoutRole()->create();
    $grader->grantRole('grader', $fx[10]['delegation']);

    $id = rawurlencode(sprintf($pattern, $fx[10]['delegation']->id));

    $this->actingAs($grader)->post(url("moderation/$id/{$fx['section']->id}/save"))->assertNotFound();
})->with(['%dabc', '0', '-1', ' %d', '%d.0']);

test('draft downloads follow the workspace rule: own delegation lists, other ids are 403', function () {
    $fx = permFixtures();
    $member = User::factory()->withoutRole()->create();
    $member->grantRole('read-only', $fx[10]['delegation']);
    [$t10, $t11] = [$fx[10]['qt']->translation, $fx[11]['qt']->translation];
    $t10->update(['language' => 'Lang-Ten']);
    $t11->update(['language' => 'Lang-Eleven']);
    $this->actingAs($member);

    $this->get('/downloads/translations')->assertOk()->assertSee('Lang-Ten')->assertDontSee('Lang-Eleven');
    $this->get('/translation')->assertOk()->assertSee('Lang-Ten')->assertDontSee('Lang-Eleven');
    $this->get(route('downloads.sectionsTranslated', $t10->id))->assertOk();

    // Guessing the other delegation's ids.
    $this->get(route('downloads.sectionsTranslated', $t11->id))->assertForbidden();
    $this->get(route('downloads.downloadTranslatedPdf', [$t11->id, $fx['section']->id]))->assertForbidden();
    $this->post(route('translationPDF', $fx[11]['qt']->id))->assertForbidden();
    $this->get('/downloads/translations/999999/sectionsTranslated')->assertNotFound();
});

test('global read-only sees no drafts anywhere; a global translator sees them all', function () {
    $fx = permFixtures();
    $ro = User::factory()->readOnly()->create();
    $this->actingAs($ro)->get('/downloads/translations')->assertOk()->assertDontSee($fx[10]['qt']->translation->language);
    foreach ([10, 11] as $n) {
        $this->actingAs($ro)->post(route('translationPDF', $fx[$n]['qt']->id))->assertForbidden();
        $this->actingAs($ro)->get(route('downloads.downloadTranslatedPdf', [$fx[$n]['qt']->translation_id, $fx['section']->id]))->assertForbidden();
    }

    $translator = User::factory()->withoutRole()->create();
    $translator->grantRole('translator');
    expect(Translation::visibleTo($translator)->count())->toBe(2)
        ->and(Translation::visibleTo($ro)->count())->toBe(0);
});

test('the list scope and the single-record check agree for every user', function () {
    $fx = permFixtures();
    $users = [User::factory()->readOnly()->create(), User::factory()->withoutRole()->create(), User::factory()->create(['role_id' => 2])];
    $users[1]->grantRole('grader', $fx[11]['delegation']);

    foreach ($users as $u) {
        $listed = Translation::visibleTo($u)->pluck('id')->sort()->values()->all();
        $single = Translation::all()->filter(fn ($t) => $u->can('view-drafts', $t->delegation))->pluck('id')->sort()->values()->all();
        expect($listed)->toBe($single);
    }
});

test('a signed-in user without any view grant gets 403 on read pages but keeps profile, logout and the unauthorized page', function () {
    $fx = permFixtures();
    $nobody = User::factory()->withoutRole()->create();
    $this->actingAs($nobody);

    foreach (['/dashboard', '/sections', '/voting', '/students', '/submissions', '/comments', '/translation', '/moderation',
        '/downloads/translations', '/downloads/untranslated', route('sections.show', $fx['section'])] as $url) {
        $this->get($url)->assertForbidden();
    }
    $this->get('/profile')->assertOk();
    $this->get('/unauthorized')->assertOk();
    Livewire::actingAs($nobody)->test('layout.navigation')->call('logout')->assertRedirect('/');
});

test('read pages pass with view on a single delegation; a write-only grant still writes but cannot read', function () {
    $fx = permFixtures();
    $viewer = User::factory()->withoutRole()->create();
    $viewer->grantRole('read-only', $fx[11]['delegation']);
    $this->actingAs($viewer)->get('/dashboard')->assertOk();

    $gradeOnly = User::factory()->withoutRole()->create();
    $gradeOnly->grantPermission('grade', $fx[10]['delegation']);
    $this->actingAs($gradeOnly)->get('/dashboard')->assertForbidden();
    $this->actingAs($gradeOnly)->post(route('moderation.saveMarks', [$fx[10]['delegation']->id, $fx['section']->id]))->assertRedirect();
});

test('deleting a delegation removes the grants on it', function () {
    $d = Delegation::create(['name' => 'Gone', 'tag' => 'GON']);
    $u = User::factory()->withoutRole()->create();
    $u->grantRole('leader', $d);
    $d->delete();

    expect($u->fresh()->grants())->toBeEmpty();
});

<?php

use App\Models\AnswerReading;
use App\Models\AuditEvent;
use App\Models\Delegation;
use App\Models\Mark;
use App\Models\MarkModeration;
use App\Models\Section;
use App\Models\Student;
use App\Models\Submission;
use App\Models\Translation;
use App\Models\User;
use App\Support\Audit;
use App\Support\LeaderGrantRefused;
use App\Support\TestAccountProvisioner;
use Database\Factories\QuestionFactory;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->withoutMiddleware(VerifyCsrfToken::class);
    $this->host = User::factory()->create(['role_id' => 1]);
});

function auditWorld(): object
{
    $w = new stdClass;
    $w->d1 = Delegation::create(['name' => 'Land One', 'tag' => 'LND', 'number' => 1]);
    $w->d2 = Delegation::create(['name' => 'Land Two', 'tag' => 'LND', 'number' => 2]);
    $w->leader1 = User::factory()->withoutRole()->create();
    $w->leader1->grantRole('leader', $w->d1);
    $w->leader2 = User::factory()->withoutRole()->create();
    $w->leader2->grantRole('leader', $w->d2);

    return $w;
}

function auditEvent(string $action, ?int $delegation = null, array $extra = []): AuditEvent
{
    return Audit::record($action, 'test', 1, $delegation, ...$extra);
}

test('the model refuses update and delete, row or bulk', function () {
    $event = auditEvent('marks.update');

    expect(fn () => $event->update(['action' => 'x']))->toThrow(LogicException::class)
        ->and(fn () => $event->delete())->toThrow(LogicException::class)
        ->and(fn () => AuditEvent::query()->update(['action' => 'x']))->toThrow(LogicException::class)
        ->and(fn () => AuditEvent::query()->delete())->toThrow(LogicException::class)
        ->and(fn () => AuditEvent::where('id', $event->id)->forceDelete())->toThrow(LogicException::class)
        ->and(AuditEvent::count())->toBe(1)->and(AuditEvent::first()->action)->toBe('marks.update');
});

test('no route can change the trail: the only audit routes are GET', function () {
    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_contains($r->uri(), 'audit'));

    expect($routes)->toHaveCount(2);
    foreach ($routes as $r) {
        expect(array_diff($r->methods(), ['GET', 'HEAD']))->toBe([]);
    }
    $event = auditEvent('marks.update');
    foreach (['put', 'patch', 'delete', 'post'] as $m) {
        $this->actingAs($this->host)->call($m, "/admin/audit/{$event->id}")->assertStatus(404);
        $this->actingAs($this->host)->call($m, '/admin/audit')->assertStatus(405);
    }
});

test('secrets are hidden at any depth before storing', function () {
    $e = Audit::record('user.create', 'user', 1, null, null, [
        'email' => 'a@b.test', 'password' => 'hunter2hunter2', 'nested' => ['api_key' => 'sk-live', 'Authorization' => 'Bearer zzz', 'ok' => 1],
    ]);

    $stored = json_encode(AuditEvent::find($e->id)->after);
    expect($stored)->not->toContain('hunter2')->not->toContain('sk-live')->not->toContain('Bearer')
        ->and(AuditEvent::find($e->id)->after['nested']['ok'])->toBe(1);
});

test('creating a user stores no password, and deleting one keeps its trail', function () {
    $this->actingAs($this->host)->post(route('users.store'), ['name' => 'New One', 'email' => 'new@x.test', 'password' => 'Sup3rSecretPw', 'team' => 'LND', 'role_id' => '3'])->assertRedirect();
    $user = User::where('email', 'new@x.test')->first();

    $create = AuditEvent::where('action', 'user.create')->sole();
    expect($create->actor_id)->toBe($this->host->id)->and($create->subject_id)->toBe((string) $user->id);
    expect(json_encode(AuditEvent::all()->toArray()))->not->toContain('Sup3rSecretPw');

    $this->actingAs($this->host)->delete(route('users.destroy', $user))->assertRedirect();
    $delete = AuditEvent::where('action', 'user.delete')->sole();
    expect($delete->before['email'])->toBe('new@x.test')->and(User::find($user->id))->toBeNull()
        ->and(AuditEvent::where('action', 'user.create')->count())->toBe(1);
});

test('a role change on a user is recorded with before and after', function () {
    $u = User::factory()->create(['role_id' => 4, 'team' => null])->fresh();
    $u->update(['role_id' => 2]);

    $e = AuditEvent::where('action', 'user.role_change')->sole();
    expect((int) $e->before['role_id'])->toBe(4)->and((int) $e->after['role_id'])->toBe(2);
});

test('granting and revoking from the grants page are recorded', function () {
    $w = auditWorld();
    $target = User::factory()->withoutRole()->create();

    $this->actingAs($this->host)->post(route('users.grants.store', $target), ['role' => 'grader', 'delegation_id' => $w->d1->id])->assertRedirect();
    $this->actingAs($this->host)->post(route('users.grants.store', $target), ['role' => 'translator'])->assertRedirect();
    $this->actingAs($this->host)->delete(route('users.grants.destroy', $target), ['role' => 'grader', 'team_id' => $w->d1->id])->assertRedirect();

    $events = AuditEvent::whereIn('action', ['grant.add', 'grant.remove'])->orderBy('id')->get();
    expect($events->pluck('action')->all())->toBe(['grant.add', 'grant.add', 'grant.remove'])
        ->and($events[0]->delegation_id)->toBe($w->d1->id)->and($events[0]->after)->toBe(['role' => 'grader', 'team_id' => $w->d1->id])
        ->and($events[1]->delegation_id)->toBeNull()->and($events[1]->after['team_id'])->toBe(0)
        ->and($events[2]->before['role'])->toBe('grader')->and($events->every(fn ($e) => $e->subject_id === (string) $target->id && $e->actor_id === $this->host->id))->toBeTrue();
});

test('a refused grant leaves no audit row', function () {
    $target = User::factory()->withoutRole()->create();
    $this->actingAs(User::factory()->create(['role_id' => 2]))->post(route('users.grants.store', $target), ['role' => 'host'])->assertForbidden();
    $this->actingAs($this->host)->post(route('users.grants.store', $target), ['role' => 'nonsense'])->assertSessionHasErrors('role');

    expect(AuditEvent::count())->toBe(0);
});

test('saved marks record before and after, and whether the AI suggestion was kept or changed', function () {
    $w = auditWorld();
    $section = Section::factory()->create();
    $q1 = QuestionFactory::new()->create(['section_id' => $section->id, 'max_marks' => 5]);
    $q2 = QuestionFactory::new()->create(['section_id' => $section->id, 'max_marks' => 5]);
    $student = Student::factory()->create(['delegation_id' => $w->d1->id]);
    $sheet = Submission::create(['student_id' => $student->id, 'section_id' => $section->id, 'file' => 'x.pdf']);
    $reading = AnswerReading::create([
        'submission_id' => $sheet->id, 'user_id' => $this->host->id, 'status' => AnswerReading::OK,
        'parsed' => [
            ['question_id' => $q1->id, 'transcription' => 'a', 'suggested_mark' => 3, 'confidence' => 0.9, 'reasoning' => ''],
            ['question_id' => $q2->id, 'transcription' => 'b', 'suggested_mark' => 2, 'confidence' => 0.9, 'reasoning' => ''],
        ],
    ]);
    $examiner = User::factory()->withoutRole()->create();
    $examiner->grantPermission('grade', $w->d1);
    $url = route('moderation.saveMarks', [$w->d1->id, $section->id]);

    $this->actingAs($examiner)->post($url, ['students' => [$student->id], 'marks' => [$student->id => [$q1->id => '1']]])->assertRedirect();
    $this->actingAs($examiner)->post($url, ['students' => [$student->id], 'reading_id' => $reading->id, 'marks' => [$student->id => [$q1->id => '3', $q2->id => '4']]])->assertRedirect();
    $this->actingAs($examiner)->post($url, ['students' => [$student->id], 'marks' => [$student->id => [$q1->id => '3']]])->assertRedirect();

    $events = AuditEvent::where('action', 'marks.update')->orderBy('id')->get();
    expect($events)->toHaveCount(3)
        ->and($events[0]->before)->toBeNull()->and($events[0]->after)->toMatchArray(['marks' => 1.0, 'source' => 'hand'])
        ->and($events[1]->before['marks'])->toEqual(1.0)->and($events[1]->after)->toMatchArray(['marks' => 3.0, 'source' => 'ai-confirmed'])
        ->and($events[2]->after)->toMatchArray(['marks' => 4.0, 'source' => 'ai-edited', 'student_id' => $student->id, 'question_id' => $q2->id])
        ->and($events->every(fn ($e) => $e->delegation_id === $w->d1->id && $e->actor_id === $examiner->id))->toBeTrue()
        ->and(Mark::count())->toBe(2);
});

test('a reading of another student cannot label marks as AI-confirmed', function () {
    $w = auditWorld();
    $section = Section::factory()->create();
    $q = QuestionFactory::new()->create(['section_id' => $section->id, 'max_marks' => 5]);
    $mine = Student::factory()->create(['delegation_id' => $w->d1->id]);
    $other = Student::factory()->create(['delegation_id' => $w->d1->id]);
    $sheet = Submission::create(['student_id' => $other->id, 'section_id' => $section->id, 'file' => 'x.pdf']);
    $reading = AnswerReading::create(['submission_id' => $sheet->id, 'status' => AnswerReading::OK, 'parsed' => [['question_id' => $q->id, 'transcription' => '', 'suggested_mark' => 3, 'confidence' => null, 'reasoning' => '']]]);

    $this->actingAs($this->host)->post(route('moderation.saveMarks', [$w->d1->id, $section->id]), ['students' => [$mine->id], 'reading_id' => $reading->id, 'marks' => [$mine->id => [$q->id => '3']]])->assertRedirect();

    expect(AuditEvent::where('action', 'marks.update')->sole()->after['source'])->toBe('hand');
});

test('moderation moves, results publication and medal rules are recorded in one trail', function () {
    $w = auditWorld();
    $section = Section::factory()->create();
    $this->actingAs($this->host);
    $base = [$w->d1->id, $section->id];

    $this->post(route('moderation.submit', $base))->assertRedirect();
    $this->post(route('moderation.approve', $base))->assertRedirect();
    $this->post(route('moderation.moderate', $base))->assertRedirect();
    $this->post(route('moderation.unlock', $base), ['reason' => 'typo'])->assertRedirect();
    expect(MarkModeration::stateOf($w->d1->id, $section->id))->toBe('open');
    $this->post(route('results.publish'), ['reason' => 'agreed'])->assertSessionHas('success');
    $this->post(route('results.medals'), ['enabled' => 1, 'gold' => 10, 'silver' => 20, 'bronze' => 30])->assertSessionHas('success');
    $this->post(route('results.unpublish'), ['reason' => 'misread'])->assertSessionHas('success');

    expect(AuditEvent::where('action', 'moderation.state')->orderBy('id')->get()->map(fn ($e) => $e->before['state'].'>'.$e->after['state'])->all())
        ->toBe(['open>submitted', 'submitted>moderated', 'moderated>open']);
    $medals = AuditEvent::where('action', 'results.medals')->sole();
    expect($medals->before['gold'])->toEqual(8.0)->and($medals->after['gold'])->toEqual(10.0)
        ->and(AuditEvent::where('action', 'results.publish')->sole()->reason)->toBe('agreed')
        ->and(AuditEvent::where('action', 'results.unpublish')->sole()->reason)->toBe('misread');
});

test('finalising and reopening a translation are recorded once per real change', function () {
    $w = auditWorld();
    $section = Section::factory()->create();
    $t = Translation::factory()->create(['delegation_id' => $w->d1->id]);

    $this->actingAs($w->leader1)->post(route('translations.finaliseSection', [$t->id, $section->id]))->assertRedirect();
    $this->actingAs($w->leader1)->post(route('translations.finaliseSection', [$t->id, $section->id]))->assertRedirect();
    $this->actingAs($w->leader1)->post(route('translations.reopenSection', [$t->id, $section->id]), ['reason' => 'fix'])->assertRedirect();
    $this->actingAs($w->leader1)->post(route('translations.reopenSection', [$t->id, $section->id]))->assertRedirect();

    $events = AuditEvent::whereIn('action', ['translation.finalise', 'translation.reopen'])->orderBy('id')->get();
    expect($events->pluck('action')->all())->toBe(['translation.finalise', 'translation.reopen'])
        ->and($events->every(fn ($e) => $e->delegation_id === $w->d1->id && $e->actor_id === $w->leader1->id))->toBeTrue()
        ->and($events[1]->reason)->toBe('fix');
});

test('AI settings and the model allowlist changes are recorded', function () {
    $this->actingAs($this->host)->put(route('ai.settings.update', 'translation'), [
        'provider' => 'openai', 'model' => 'gpt-4o-mini', 'temperature' => 0.4, 'max_tokens' => 800, 'fallback_provider' => 'none',
    ])->assertSessionHas('success');
    $this->actingAs($this->host)->delete(route('ai.settings.reset', 'translation'))->assertSessionHas('success');
    $this->actingAs($this->host)->post(route('ai.adapters.models.store'), ['provider' => 'openai', 'model' => 'custom-model-1'])->assertSessionHas('success');

    $e = AuditEvent::where('action', 'ai.settings')->sole();
    expect($e->after['model'])->toBe('gpt-4o-mini')->and($e->subject_id)->toBe('translation')
        ->and(AuditEvent::where('action', 'ai.settings.reset')->sole()->before['model'])->toBe('gpt-4o-mini')
        ->and(AuditEvent::where('action', 'ai.model.add')->sole()->after['model'])->toBe('custom-model-1');
});

test('provisioning and expiring a test account are recorded and never store the password', function () {
    config(['olym.provision.first_number' => 10]);
    $out = app(TestAccountProvisioner::class)->provision('MYS', 'grade,translate', 'a@example.com');
    $password = $out['accounts'][0]['password'];

    $e = AuditEvent::where('action', 'test_account.provision')->sole();
    expect($e->after['delegation'])->toBe('MYS-10')->and($e->after['roles'])->toBe(['grade', 'translate'])->and($e->actor_id)->toBeNull()
        ->and(json_encode(AuditEvent::all()->toArray()))->not->toContain($password);

    $this->travel(40)->days();
    app(TestAccountProvisioner::class)->expire();
    expect(AuditEvent::where('action', 'test_account.expire')->count())->toBe(2)
        ->and(json_encode(AuditEvent::all()->toArray()))->not->toContain($password);
});

test('the host page lists everything and filters by actor, action, delegation and date', function () {
    $w = auditWorld();
    $a = User::factory()->withoutRole()->create(['name' => 'Alice Actor']);
    $b = User::factory()->withoutRole()->create(['name' => 'Bob Actor']);
    Audit::record('marks.update', 'mark', 1, $w->d1, null, null, 'why-one', $a);
    Audit::record('marks.update', 'mark', 2, $w->d2, null, null, 'why-two', $b);
    Audit::record('grant.add', 'user', 3, null, null, null, 'why-three', $b);
    $old = Audit::record('results.publish', 'results', null, null, null, null, 'why-old', $a);
    DB::table('audit_events')->where('id', $old->id)->update(['created_at' => '2020-01-05 10:00:00']);

    $page = fn (array $q = []) => $this->actingAs($this->host)->get('/admin/audit?'.http_build_query($q));
    $page()->assertOk()->assertSee('why-one')->assertSee('why-two')->assertSee('why-three')->assertSee('why-old');
    $page(['actor' => $b->id])->assertSee('why-three')->assertSee('why-two')->assertDontSee('why-one')->assertDontSee('why-old');
    $page(['action' => 'marks'])->assertSee('why-one')->assertDontSee('why-three')->assertDontSee('why-old');
    $page(['delegation' => $w->d2->id])->assertSee('why-two')->assertDontSee('why-one')->assertDontSee('why-three');
    $page(['from' => '2020-01-01', 'to' => '2020-01-31'])->assertSee('why-old')->assertDontSee('why-one');
    $page(['from' => '2021-01-01'])->assertDontSee('why-old')->assertSee('why-one');
});

test('the host page paginates and keeps the filters in the page links', function () {
    for ($i = 0; $i < 55; $i++) {
        auditEvent('marks.update');
    }

    $this->actingAs($this->host)->get('/admin/audit?action=marks')->assertOk()->assertSee('page=2', false)->assertSee('action=marks', false);
    $html = $this->actingAs($this->host)->get('/admin/audit?action=marks&page=2')->getContent();
    expect(substr_count($html, 'data-label="'.__('audit.when').'"'))->toBe(5);
});

test('hostile filter values are refused or matched literally', function () {
    Audit::record('marks.update', 'mark', 1, null, null, null, 'why-marks');
    Audit::record('grant.add', 'user', 1, null, null, null, 'why-grant');

    $get = fn (array $q) => $this->actingAs($this->host)->get('/admin/audit?'.http_build_query($q));
    $get(['action' => "x' OR '1'='1"])->assertSessionHasErrors('action');
    $get(['action' => 'MARKS'])->assertSessionHasErrors('action');
    $get(['actor' => 'abc'])->assertSessionHasErrors('actor');
    $get(['delegation' => '1 OR 1=1'])->assertSessionHasErrors('delegation');
    $get(['from' => 'not a date'])->assertSessionHasErrors('from');
    $get(['action' => ['a', 'b']])->assertSessionHasErrors('action');
    $get(['action' => '%'])->assertSessionHasErrors('action');
    $get(['action' => '_'])->assertOk()->assertDontSee('why-marks')->assertDontSee('why-grant');
    $get(['action' => 'ma_ks'])->assertOk()->assertDontSee('why-marks');
    $get(['action' => 'marks'])->assertOk()->assertSee('why-marks')->assertDontSee('why-grant');
});

test('only a global manage-users holder opens the host page', function () {
    $w = auditWorld();
    $single = User::factory()->withoutRole()->create();
    $single->grantPermission('manage-users', $w->d1);
    $single->grantPermission('view', $w->d1);

    foreach ([$single, $w->leader1, User::factory()->create(['role_id' => 2]), User::factory()->readOnly()->create()] as $user) {
        $this->actingAs($user)->get('/admin/audit')->assertForbidden();
    }
    auth()->logout();
    $this->get('/admin/audit')->assertRedirect();
});

test('a leader sees only their own delegation and nothing global', function () {
    $w = auditWorld();
    Audit::record('marks.update', 'mark', 1, $w->d1, null, null, 'own-event');
    Audit::record('marks.update', 'mark', 2, $w->d2, null, null, 'rival-event');
    Audit::record('grant.add', 'user', 3, null, null, null, 'global-grant-event');
    Audit::record('user.create', 'user', 4, null, null, ['email' => 'global@only.test'], 'global-user-event', $this->host);

    $this->actingAs($w->leader1)->get('/audit/mine')->assertOk()
        ->assertSee('own-event')->assertDontSee('rival-event')->assertDontSee('global-grant-event')->assertDontSee('global-user-event')->assertDontSee('global@only.test');
    $this->actingAs($w->leader2)->get('/audit/mine')->assertSee('rival-event')->assertDontSee('own-event');
});

test('a leader cannot reach another delegation through any filter', function () {
    $w = auditWorld();
    Audit::record('marks.update', 'mark', 2, $w->d2, null, null, 'rival-event', $w->leader2);
    Audit::record('marks.update', 'mark', 1, $w->d1, null, null, 'own-event');

    $mine = fn (array $q) => $this->actingAs($w->leader1)->get('/audit/mine?'.http_build_query($q));
    $mine(['delegation' => $w->d2->id])->assertSessionHasErrors('delegation');
    $mine(['delegation' => 0])->assertSessionHasErrors('delegation');
    $mine(['delegation' => [$w->d1->id, $w->d2->id]])->assertSessionHasErrors('delegation');
    $mine(['actor' => $w->leader2->id])->assertOk()->assertDontSee('rival-event');
    $mine(['action' => 'marks', 'from' => '2000-01-01', 'to' => '2999-01-01'])->assertOk()->assertDontSee('rival-event')->assertSee('own-event');
    $mine(['delegation' => $w->d1->id])->assertOk()->assertDontSee('rival-event')->assertSee('own-event');
    $mine([])->assertDontSee($w->leader2->name)->assertDontSee('Land Two')->assertDontSee('LND-2');
});

test('the delegation page hides the IP and the actor ids, and needs the leader bundle on that delegation', function () {
    $w = auditWorld();
    $e = Audit::record('marks.update', 'mark', 1, $w->d1, null, ['marks' => 11], null, $this->host);
    DB::table('audit_events')->where('id', $e->id)->update(['ip' => '203.0.113.9']);

    $actorId = '#'.$this->host->id.'</span>';
    $this->actingAs($w->leader1)->get('/audit/mine')->assertOk()->assertDontSee('203.0.113.9')->assertDontSee($actorId, false);
    $this->actingAs($this->host)->get('/admin/audit')->assertSee('203.0.113.9')->assertSee($actorId, false);

    $grader = User::factory()->withoutRole()->create();
    $grader->grantRole('grader', $w->d1);
    $globalLeader = User::factory()->withoutRole()->create();
    expect(fn () => $globalLeader->grantRole('leader'))->toThrow(LeaderGrantRefused::class);
    foreach ([$grader, $globalLeader, $this->host, User::factory()->readOnly()->create()] as $user) {
        $this->actingAs($user)->get('/audit/mine')->assertForbidden();
    }
});

test('every test account bundle that includes leader sees its own trail', function () {
    config(['olym.provision.first_number' => 10]);
    app(TestAccountProvisioner::class)->provision('MYS', 'leader', null);
    $user = User::where('email', 'like', 'mys-10@%')->first();

    $this->actingAs($user)->get('/audit/mine')->assertOk()->assertSee('test_account.provision');
});

<?php

use App\Models\Comment;
use App\Models\Delegation;
use App\Models\MarkModeration;
use App\Models\Poll;
use App\Models\ShowcaseItem;
use App\Models\Student;
use App\Models\Submission;
use App\Models\User;
use App\Support\Showcase\DemoLogins;
use App\Support\Showcase\ShowcaseSetup;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

afterEach(function () {
    foreach (File::directories(public_path('pdfs')) as $dir) {
        File::deleteDirectory($dir);
    }
});

it('sets up the demo tournament, fixed logins and showcase objects, and a second run adds nothing', function () {
    Storage::fake('public');
    Storage::fake(config('submissions.disk'));

    $this->artisan('olym:demo', ['--students' => 2])->assertExitCode(0)
        ->expectsOutputToContain('Showcase examples created')
        ->expectsOutputToContain('leader.usa11@demo.test');

    foreach (array_keys(DemoLogins::ACCOUNTS) as $email) {
        expect(User::where('email', $email)->exists())->toBeTrue($email);
    }
    $usa10 = Delegation::where('code', 'USA-10')->sole();
    $usa11 = Delegation::where('code', 'USA-11')->sole();
    expect(Student::where('delegation_id', $usa11->id)->count())->toBe(2)
        ->and(Student::where('delegation_id', $usa10->id)->count())->toBe(2)
        ->and(Student::where('delegation_id', $usa11->id)->pluck('serialNo')->intersect(Student::where('delegation_id', $usa10->id)->pluck('serialNo')))->toBeEmpty()
        ->and(User::where('email', 'leader.usa11@demo.test')->sole()->hasBundleOn('leader', $usa11))->toBeTrue()
        ->and(User::where('email', 'grader.usa10@demo.test')->sole()->hasBundleOn('grader', $usa10))->toBeTrue()
        ->and(ShowcaseItem::target('poll')->end_time->year)->toBe(9999)
        ->and(ShowcaseItem::target('question')->comments()->count())->toBeGreaterThanOrEqual(4)
        ->and(ShowcaseItem::targets('moderation')->every(fn (MarkModeration $m) => $m->state === MarkModeration::SUBMITTED))->toBeTrue()
        ->and(ShowcaseItem::targets('reading')->every(fn (Submission $s) => Storage::disk($s->disk)->exists($s->file)))->toBeTrue();

    $counts = fn () => [User::count(), Poll::count(), Comment::count(), Submission::count(), ShowcaseItem::count(), Delegation::count()];
    $before = $counts();
    $this->artisan('olym:demo')->assertExitCode(0)->expectsOutputToContain('all present');
    expect($counts())->toBe($before);

    // Deleting one example re-creates only that one.
    ShowcaseItem::target('poll')->delete();
    $this->artisan('olym:demo')->assertExitCode(0)->expectsOutputToContain('created: poll.');
    expect(Poll::count())->toBe($before[1])->and(User::count())->toBe($before[0]);
})->group('simulation');

it('refuses to run in production without --force, with or without --fresh', function (array $options) {
    app()->detectEnvironment(fn () => 'production');
    User::factory()->create();

    $this->artisan('olym:demo', $options)->assertExitCode(1)->expectsOutputToContain('Refusing to run in production');
    expect(User::count())->toBe(1);
})->with([[['--fresh' => true]], [[]]]);

it('adds the logins and examples to a database that already has delegations, without a simulation', function () {
    Storage::fake(config('submissions.disk'));
    $d = Delegation::create(['name' => 'Malaysia', 'tag' => 'MYS']);
    Student::factory()->create(['delegation_id' => $d->id]);

    $this->artisan('olym:demo')->assertExitCode(0)->expectsOutputToContain('adding only what is missing');

    expect(Delegation::where('code', 'USA-11')->exists())->toBeTrue()
        ->and(ShowcaseItem::target('poll'))->not->toBeNull()
        ->and(ShowcaseSetup::ensure(DemoLogins::host()))->toBe([]);
});

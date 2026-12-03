<?php

use App\Models\Comment;
use App\Models\Delegation;
use App\Models\FrontPageTranslation;
use App\Models\MarkModeration;
use App\Models\Poll;
use App\Models\Question;
use App\Models\QuestionTranslation;
use App\Models\Section;
use App\Models\SectionFrontPage;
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

    foreach (Section::pluck('title') as $title) {
        expect($title)->toStartWith('[Sample] ');
    }
    foreach (Question::pluck('title') as $title) {
        expect($title)->toStartWith('[Sample] ');
    }
    foreach (Poll::pluck('title') as $title) {
        expect($title)->toStartWith('[Sample] ');
    }
    expect(QuestionTranslation::whereNotNull('title')->count())->toBeGreaterThan(0)
        ->and(QuestionTranslation::whereNull('title')->count())->toBeGreaterThan(0);
    foreach (QuestionTranslation::whereNotNull('title')->pluck('title') as $title) {
        expect($title)->toStartWith('[Sample] ');
    }
    expect(SectionFrontPage::count())->toBeGreaterThan(0)
        ->and(SectionFrontPage::pluck('title'))->toContain('Cover', 'Rules');
    foreach (SectionFrontPage::pluck('title') as $title) {
        expect($title)->not->toStartWith('[Sample]');
    }
    expect(FrontPageTranslation::count())->toBeGreaterThan(0);
    foreach (FrontPageTranslation::pluck('title') as $title) {
        expect((string) $title)->not->toStartWith('[Sample]');
    }
    expect(Question::where('title', '[Sample] Showcase: moderated problem')->count())->toBe(1)
        ->and(Question::where('title', 'Showcase: moderated problem')->count())->toBe(0);

    $counts = fn () => [User::count(), Poll::count(), Comment::count(), Submission::count(), ShowcaseItem::count(), Delegation::count(), Section::count(), Question::count()];
    $before = $counts();
    $this->artisan('olym:demo')->assertExitCode(0)->expectsOutputToContain('all present');
    expect($counts())->toBe($before);
    foreach (Section::pluck('title')->merge(Question::pluck('title'))->merge(Poll::pluck('title'))->merge(QuestionTranslation::whereNotNull('title')->pluck('title')) as $title) {
        expect($title)->toStartWith('[Sample] ')->not->toStartWith('[Sample] [Sample]');
    }

    // Deleting one example re-creates only that one.
    ShowcaseItem::target('poll')->delete();
    $this->artisan('olym:demo')->assertExitCode(0)->expectsOutputToContain('created: poll.');
    expect(Poll::count())->toBe($before[1])->and(User::count())->toBe($before[0])
        ->and(Poll::where('title', '[Sample] Showcase: which day should the excursion be?')->count())->toBe(1);
})->group('simulation');

it('does not relabel a section that existed before olym:demo', function () {
    Storage::fake('public');
    Storage::fake(config('submissions.disk'));
    $delegation = Delegation::create(['name' => 'Malaysia', 'tag' => 'MYS']);
    Student::factory()->create(['delegation_id' => $delegation->id]);
    $kept = Section::create(['title' => 'Real exam paper', 'description' => 'Already on this install']);
    $question = Question::create(['section_id' => $kept->id, 'title' => 'Real problem', 'description' => '10 points', 'content' => '<p>Real</p>', 'max_marks' => 10]);

    $this->artisan('olym:demo')->assertExitCode(0);

    expect($kept->fresh()->only(['title', 'description']))->toBe(['title' => 'Real exam paper', 'description' => 'Already on this install'])
        ->and($question->fresh()->title)->toBe('Real problem');
    foreach (Section::whereKeyNot($kept->id)->pluck('title') as $title) {
        expect($title)->toStartWith('[Sample] ');
    }
    foreach (Question::whereKeyNot($question->id)->pluck('title') as $title) {
        expect($title)->toStartWith('[Sample] ');
    }

    $counts = [Section::count(), Question::count(), Poll::count(), ShowcaseItem::count()];
    $this->artisan('olym:demo')->assertExitCode(0)->expectsOutputToContain('all present');
    expect([Section::count(), Question::count(), Poll::count(), ShowcaseItem::count()])->toBe($counts)
        ->and($kept->fresh()->title)->toBe('Real exam paper')
        ->and($question->fresh()->title)->toBe('Real problem');
    foreach (Section::whereKeyNot($kept->id)->pluck('title')->merge(Question::whereKeyNot($question->id)->pluck('title'))->merge(Poll::pluck('title')) as $title) {
        expect($title)->toStartWith('[Sample] ')->not->toStartWith('[Sample] [Sample]');
    }
});

it('leaves demo titles bare when the sample label is empty', function () {
    config(['olym.demo.sample_label' => '']);
    Storage::fake('public');
    Storage::fake(config('submissions.disk'));
    $delegation = Delegation::create(['name' => 'Malaysia', 'tag' => 'MYS']);
    Student::factory()->create(['delegation_id' => $delegation->id]);

    $this->artisan('olym:demo')->assertExitCode(0);

    expect(Section::where('title', 'Optics')->exists())->toBeTrue()
        ->and(Poll::where('title', 'Showcase: which day should the excursion be?')->exists())->toBeTrue()
        ->and(Question::where('title', 'Showcase: moderated problem')->exists())->toBeTrue()
        ->and(Question::where('title', 'Showcase: thin lens')->exists())->toBeTrue();
    foreach (Section::pluck('title')->merge(Question::pluck('title'))->merge(Poll::pluck('title'))->merge(QuestionTranslation::whereNotNull('title')->pluck('title')) as $title) {
        expect($title)->not->toStartWith('[Sample]');
    }
});

it('does not label a tournament created by olym:simulate', function () {
    Storage::fake('public');
    Storage::fake(config('submissions.disk'));

    $this->artisan('olym:simulate', ['--countries' => 2, '--students' => 2])->assertExitCode(0);

    expect(Poll::where('title', 'Exam venue')->exists())->toBeTrue()
        ->and(Section::count())->toBeGreaterThan(0);
    foreach (Section::pluck('title')->merge(Question::pluck('title'))->merge(Poll::pluck('title'))->merge(QuestionTranslation::whereNotNull('title')->pluck('title')) as $title) {
        expect($title)->not->toContain('[Sample]');
    }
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

it('labels the generic simulate rows that olym:demo takes over', function () {
    $this->artisan('olym:simulate', ['--students' => 2])->assertSuccessful();
    expect(Section::where('title', 'like', 'Section %')->exists())->toBeTrue();

    $this->artisan('olym:demo', ['--no-pdfs' => true])->assertSuccessful();

    $plainSections = Section::whereNull('owner_delegation_id')->where('title', 'not like', '[Sample] %')->pluck('title');
    $plainQuestions = Question::whereIn('section_id', Section::where('title', 'like', '[Sample] %')->pluck('id'))
        ->where('title', 'not like', '[Sample] %')->pluck('title');
    $plainTranslations = QuestionTranslation::whereNotNull('title')->where('title', 'not like', '[Sample] %')
        ->whereIn('question_id', Question::where('title', 'like', '[Sample] %')->pluck('id'))->pluck('title');
    expect($plainSections->filter(fn ($t) => ! str_starts_with($t, 'Section '))->all())->toBe([])
        ->and($plainQuestions->all())->toBe([])
        ->and($plainTranslations->all())->toBe([]);
})->group('simulation');

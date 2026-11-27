<?php

namespace App\Support\Simulation;

use App\Ai\AiImage;
use App\Ai\AiResult;
use App\Ai\AiSettings;
use App\Ai\AnswerReading\SheetPages;
use App\Ai\Contracts\AiClient;
use App\Ai\ManagedAiClient;
use App\Ai\ModelAllowlist;
use App\Ai\Testing\FakeAiClient;
use App\Ai\Testing\FakeTransport;
use App\Livewire\CreateTranslationForm;
use App\Livewire\PollForm;
use App\Livewire\TranslationQuestionList;
use App\Models\AnswerReading;
use App\Models\Delegation;
use App\Models\Mark;
use App\Models\Option;
use App\Models\Poll;
use App\Models\Question;
use App\Models\QuestionTranslation;
use App\Models\Section;
use App\Models\Student;
use App\Models\Submission;
use App\Models\Translation;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;

/**
 * One whole tournament driven only through routes and Livewire components, as
 * the real users would act. Only the host account is written directly.
 * Phases are public so a browser run can replay them one at a time.
 */
final class TournamentScenario
{
    public const COUNTRIES = [
        ['Malaysia', 'MYS', null, 'Malay'],
        ['France', 'FRA', null, 'French'],
        ['Japan', 'JPN', null, 'Japanese'],
        ['United States', 'USA', 10, 'English'],
        ['Germany', 'GER', null, 'German'],
        ['Brazil', 'BRA', null, 'Portuguese'],
        ['India', 'IND', null, 'Hindi'],
        ['Kenya', 'KEN', null, 'Swahili'],
        ['Canada', 'CAN', null, 'Canadian French'],
        ['Italy', 'ITA', null, 'Italian'],
        ['Spain', 'ESP', null, 'Spanish'],
        ['Egypt', 'EGY', null, 'Arabic'],
    ];

    public const PASSWORD = 'simulation-pass-1';

    public const AI_TEXT = '<p>AI translated text</p>';

    public User $host;

    public User $admin;

    public User $observer;

    /** @var list<array{name:string,tag:string,number:?int,language:string,code:string,model:?Delegation,leader:?User,examiner:?User,translation:?Translation,students:list<Student>}> */
    public array $delegations = [];

    /** @var array<int,array<int,float>> student id => question id => expected mark */
    public array $expectedMarks = [];

    /** @var array<int,array<int,int>> option id => expected voter count */
    public array $expectedVotes = [];

    /** @var list<string> things a real tournament needs that the app does not do */
    public array $observations = [];

    /** @var list<Section> */
    private array $sections = [];

    /** @var array<int,list<Question>> */
    private array $questions = [];

    private string $run;

    public function __construct(
        private SimClient $c,
        public int $countries = 4,
        public int $studentsPer = 5,
        public int $sectionCount = 3,
        public int $questionsPer = 3,
        public bool $ocr = false,
    ) {
        $this->run = strtolower(substr(md5(uniqid('', true)), 0, 5));
        throw_if($countries < 2 || $countries > count(self::COUNTRIES), SimulationFailure::class, 'countries must be 2-'.count(self::COUNTRIES));
        foreach (array_slice(self::COUNTRIES, 0, $countries) as [$name, $tag, $number, $language]) {
            $this->delegations[] = compact('name', 'tag', 'number', 'language') + [
                'code' => $tag.($number ? "-$number" : ''), 'model' => null, 'leader' => null,
                'examiner' => null, 'translation' => null, 'students' => [],
            ];
        }
    }

    public function run(): self
    {
        foreach (['setup', 'content', 'delegationsAndPeople', 'comments', 'polls', 'translations', 'submissions', 'grading', 'answerReading', 'results'] as $phase) {
            if ($phase !== 'answerReading' || $this->ocr) {
                $this->$phase();
            }
        }

        return $this;
    }

    public function setup(): void
    {
        $this->host = User::forceCreate([
            'name' => 'Host '.$this->run, 'email' => "host.{$this->run}@sim.test",
            'password' => Hash::make(self::PASSWORD), 'role_id' => 1, 'email_verified_at' => now(),
        ]);

        $this->ai(['translation' => self::AI_TEXT, 'critique' => 'The translation is faithful.', 'comment_grouping' => "Category 1:\nClarity\nDescription: asks for wording changes"]);
        $this->c->send('host opens the dashboard', $this->host, 'GET', '/dashboard');
    }

    public function content(): void
    {
        $c = $this->c;
        $c->send('host saves the header', $this->host, 'POST', route('header.save-header', [], false), ['header' => '<p>International Olympiad {{run}}</p>']);
        $c->send('host saves the footer', $this->host, 'POST', route('footer.save-footer', [], false), ['footer' => '<p>Page footer</p>']);
        $c->send('host previews the header pdf', $this->host, 'GET', route('header.generate-pdf', [], false));

        for ($k = 1; $k <= $this->sectionCount; $k++) {
            $c->send("host creates section $k", $this->host, 'POST', '/sections', ['title' => "Section $k {$this->run}", 'description' => "Problems of day $k"], expect: 302);
            $section = Section::where('title', "Section $k {$this->run}")->firstOrFail();
            $this->sections[$k] = $section;
            for ($q = 1; $q <= $this->questionsPer; $q++) {
                $c->send("host creates question $k.$q", $this->host, 'POST', '/questions', ['title' => "S$k Q$q", 'description' => 'Prove it', 'section_id' => $section->id], expect: 302);
                $question = Question::where('section_id', $section->id)->where('title', "S$k Q$q")->firstOrFail();
                $c->send("host writes question $k.$q", $this->host, 'POST', "/questions/{$question->id}/save-content", ['content' => "<p>Statement of problem $k.$q</p>"], expect: 302);
                $c->send("host opens editor of $k.$q", $this->host, 'GET', "/questions/{$question->id}/editor");
                $this->questions[$k][$q] = $question;
            }
            $c->send("host lists section $k", $this->host, 'GET', "/sections/{$section->id}");
            $c->send("host downloads untranslated pdf $k", $this->host, 'GET', "/downloads/untranslated/sections/{$section->id}");
        }

        $first = $this->questions[1][1];
        $c->send('host generates question pdf', $this->host, 'GET', "/questions/generate-pdf/{$first->id}", expect: 302);
        $c->send('host reads the question log', $this->host, 'GET', "/questions/{$first->id}/logs");
    }

    public function delegationsAndPeople(): void
    {
        $c = $this->c;
        $this->admin = $this->makeUser('Admin', 2, 'ADMIN');

        foreach ($this->delegations as $i => &$d) {
            $payload = ['name' => $d['name'], 'tag' => $d['tag']] + ($d['number'] ? ['number' => $d['number']] : []);
            $c->send("host creates delegation {$d['code']}", $this->host, 'POST', '/delegations', $payload, expect: 302);
            $d['model'] = Delegation::where('code', $d['code'])->first()
                ?? throw new SimulationFailure("Delegation {$d['code']} was not created; it may already exist (use --fresh).");
            $d['leader'] = $this->makeUser("Leader {$d['code']}", 3, $d['code']);
            $d['examiner'] = $this->makeUser("Examiner {$d['code']}", 4, $d['code']);
        }
        unset($d);

        $this->observer = $this->makeUser('Observer', null, null);
        $c->send('host gives the observer read-only access', $this->host, 'POST', "/users/{$this->observer->id}/grants", ['role' => 'read-only'], expect: 302);

        foreach ($this->delegations as $di => &$d) {
            for ($s = 1; $s <= $this->studentsPer; $s++) {
                $c->send("admin registers student $s of {$d['code']}", $this->admin, 'POST', '/students', ['delegation_id' => $d['model']->id, 'name' => "Student {$d['code']} $s"], expect: 302);
            }
            $d['students'] = Student::where('delegation_id', $d['model']->id)->orderBy('serialNo')->get()->all();
            if (count($d['students']) !== $this->studentsPer) {
                throw new SimulationFailure("{$d['code']} has ".count($d['students']).' students, expected '.$this->studentsPer);
            }
        }
        unset($d);

        $lead = $this->delegations[0]['leader'];
        $c->send('leader cannot create a delegation', $lead, 'POST', '/delegations', ['name' => 'Rogue', 'tag' => 'ROG'], expect: 403);
        $c->send('leader cannot register a student', $lead, 'POST', '/students', ['delegation_id' => $this->delegations[1]['model']->id, 'name' => 'Ghost'], expect: 403);
        $c->send('leader cannot create a user', $lead, 'POST', '/users', ['name' => 'X', 'email' => "x.{$this->run}@sim.test", 'password' => 'password1', 'team' => 'MYS', 'role_id' => 3], expect: 403);
        $c->send('leader cannot create a section', $lead, 'POST', '/sections', ['title' => 'Rogue', 'description' => 'x'], expect: 403);
        $c->send('observer cannot register a student', $this->observer, 'POST', '/students', ['delegation_id' => $this->delegations[1]['model']->id, 'name' => 'Ghost'], expect: 403);
        $c->send('observer reads the student list', $this->observer, 'GET', '/students');
        $c->send('admin cannot create users', $this->admin, 'POST', '/users', ['name' => 'X', 'email' => "y.{$this->run}@sim.test", 'password' => 'password1', 'team' => 'MYS', 'role_id' => 3], expect: 403);
        if (Student::where('name', 'Ghost')->exists() || Delegation::where('name', 'Rogue')->exists()) {
            throw new SimulationFailure('A refused write left data behind.');
        }
    }

    public function comments(): void
    {
        $c = $this->c;
        foreach ($this->delegations as $di => $d) {
            foreach ($this->questions as $k => $qs) {
                foreach ($qs as $q => $question) {
                    $c->send("leader {$d['code']} comments on $k.$q", $d['leader'], 'POST', "/comments/{$question->id}", ['content' => "{$d['code']} asks about wording of $k.$q"], expect: 200);
                }
            }
        }
        $c->send('observer cannot comment', $this->observer, 'POST', "/comments/{$this->questions[1][1]->id}", ['content' => 'hi'], expect: 403);
        $c->send('observer reads comments', $this->observer, 'GET', "/comment/{$this->questions[1][1]->id}");

        $expected = $this->countries;
        foreach ($this->questions as $k => $qs) {
            foreach ($qs as $q => $question) {
                if ($question->comments()->count() !== $expected) {
                    throw new SimulationFailure("Question $k.$q has {$question->comments()->count()} comments, expected $expected.");
                }
                $r = $c->send("host categorises comments of $k.$q", $this->host, 'GET', "/comments/categorize/{$question->id}");
                $this->must(str_contains($r->getContent(), 'Clarity'), "categorised page of $k.$q lacks the AI reply");
            }
        }
        $c->send('leader cannot categorise', $this->delegations[0]['leader'], 'GET', "/comments/categorize/{$this->questions[1][1]->id}", expect: 403);
    }

    public function polls(): void
    {
        $c = $this->c;
        $lead0 = $this->delegations[0]['leader'];
        $c->send('leader cannot create a poll', $lead0, 'POST', '/voting', ['title' => 'x', 'description' => 'x', 'end_time' => 5, 'state' => 'live', 'options' => ['a']], expect: 403);

        foreach (['Exam venue' => ['Kuala Lumpur', 'Paris', 'Tokyo'], 'Working language' => ['English', 'French']] as $title => $options) {
            $this->c->livewire("host creates poll $title", $this->host, PollForm::class, [], function ($t) use ($title, $options) {
                $t->set('title', $title)->set('description', "Vote on $title")->set('end_time', 60)->set('state', 'live')->set('options', $options)->call('submitForm');
            });
        }
        $c->send('host creates a closed poll', $this->host, 'POST', '/voting', ['title' => 'Old', 'description' => 'old', 'end_time' => 5, 'state' => 'closed', 'options' => ['x', 'y']], expect: 302);
        $c->send('host creates a draft poll', $this->host, 'POST', '/voting', ['title' => 'Next', 'description' => 'next', 'end_time' => 5, 'state' => 'draft', 'options' => ['x', 'y']], expect: 302);
        $c->send('leader lists polls', $lead0, 'GET', '/voting');

        $venue = $this->optionsOf('Exam venue');
        $language = $this->optionsOf('Working language');
        foreach ($this->delegations as $di => $d) {
            $this->vote("leader {$d['code']} votes on venue", $d['leader'], $venue[$di % 3]);
            $this->vote("leader {$d['code']} votes on language", $d['leader'], $language[$di % 2]);
        }
        $c->send('leader reads poll results', $lead0, 'GET', '/voting/'.Poll::where('title', 'Exam venue')->value('id'));

        $before = $this->expectedVotes;
        $this->vote('leader votes twice for another venue', $lead0, $venue[1], expectError: 'already voted');
        $this->vote('leader votes twice for the same venue', $lead0, $venue[0], expectError: 'already voted');
        foreach (['Old', 'Next'] as $title) {
            $this->vote("vote on $title poll is refused", $lead0, $this->optionsOf($title)[0], expectError: 'not open');
        }
        $c->send('observer cannot vote', $this->observer, 'POST', "/vote/{$venue[0]->id}", expect: 403);
        $c->send('observer cannot unvote', $this->observer, 'POST', "/unvote/{$venue[0]->id}", expect: 403);
        $this->must($before === $this->expectedVotes, 'refused votes changed the tally');

        $last = $this->delegations[$this->countries - 1];
        $c->send('leader withdraws a vote', $last['leader'], 'POST', "/unvote/{$language[($this->countries - 1) % 2]->id}", expect: 302);
        $this->expectedVotes[$language[($this->countries - 1) % 2]->id]--;
        $this->vote('leader re-votes the other way', $last['leader'], $language[$this->countries % 2 === 0 ? 0 : 1]);

        $examiner = $this->delegations[0]['examiner'];
        $c->send('examiner of a voted delegation votes too', $examiner, 'POST', "/vote/{$language[1]->id}", expect: 302);
        if (session('success')) {
            $this->expectedVotes[$language[1]->id]++;
            $this->observations[] = 'Voting is per user, not per delegation: a second member of an already-voted delegation can also vote.';
        }

        foreach ([$venue, $language] as $opts) {
            foreach ($opts as $o) {
                $actual = $o->fresh()->votes;
                $this->must($actual === ($this->expectedVotes[$o->id] ?? 0), "option {$o->name} has $actual votes, expected ".($this->expectedVotes[$o->id] ?? 0));
            }
        }
    }

    public function translations(): void
    {
        $c = $this->c;
        $c->send('leader cannot open translation create page', $this->delegations[0]['leader'], 'GET', '/translation/create', expect: 403);
        $this->c->livewire('leader cannot create a translation', $this->delegations[0]['leader'], CreateTranslationForm::class, [], fn ($t) => $t->set('language', 'Rogue')->set('delegationId', $this->delegations[0]['model']->id)->call('submitForm'), expect: 403);

        foreach ($this->delegations as $di => &$d) {
            $this->c->livewire("host creates {$d['language']} translation for {$d['code']}", $this->host, CreateTranslationForm::class, [], fn ($t) => $t->set('language', $d['language'])->set('delegationId', $d['model']->id)->call('submitForm'));
            $d['translation'] = Translation::where('delegation_id', $d['model']->id)->firstOrFail();
        }
        unset($d);

        foreach ($this->delegations as $di => $d) {
            $leader = $d['leader'];
            $tid = $d['translation']->id;
            $c->send("{$d['code']} lists translations", $leader, 'GET', '/translation');
            $c->send("{$d['code']} opens sections", $leader, 'GET', "/translations/$tid/section");
            foreach ($this->questions as $k => $qs) {
                $c->send("{$d['code']} opens section $k", $leader, 'GET', "/translations/$tid/sections/{$this->sections[$k]->id}/questions");
                foreach ($qs as $q => $question) {
                    $this->c->livewire("{$d['code']} starts translating $k.$q", $leader, TranslationQuestionList::class, ['translation' => $d['translation'], 'section' => $this->sections[$k]], fn ($t) => $t->call('createTranslation', $question->id));
                    $qt = QuestionTranslation::where('translation_id', $tid)->where('question_id', $question->id)->firstOrFail();
                    $c->send("{$d['code']} opens editor $k.$q", $leader, 'GET', "/question-translation/{$qt->id}/editor");
                    if (($di + $q) % 2 === 1) {
                        $r = $c->send("{$d['code']} asks AI for $k.$q", $leader, 'GET', "/translation/ai/{$qt->id}");
                        $this->must(str_contains($r->getContent(), 'AI translated text'), 'AI comparison page lacks the fake translation');
                        $content = self::AI_TEXT;
                    } else {
                        $content = "<p>{$d['language']} text of $k.$q</p>";
                    }
                    $c->send("{$d['code']} saves translation $k.$q", $leader, 'PUT', "/translation/{$qt->id}", ['content' => $content], expect: 302);
                    $this->must($qt->fresh()->content === $content, "translation $k.$q of {$d['code']} not stored");
                }
            }
        }

        $this->translationRefusals();

        foreach ($this->delegations as $d) {
            $tid = $d['translation']->id;
            foreach (QuestionTranslation::where('translation_id', $tid)->get() as $qt) {
                $c->send("{$d['code']} generates translation pdf {$qt->id}", $d['leader'], 'GET', "/translationPDF/{$qt->id}", expect: 302);
                $path = public_path($qt->fresh()->file_path);
                $this->must(is_file($path) && str_starts_with(file_get_contents($path), '%PDF'), "pdf of translation {$qt->id} missing");
            }
            foreach ($this->sections as $section) {
                $r = $c->send("{$d['code']} downloads section {$section->id} pdf", $d['examiner'], 'GET', "/downloads/translations/$tid/sections/{$section->id}");
                $this->must(str_starts_with((string) $r->getContent(), '%PDF'), 'downloaded section is not a pdf');
            }
        }
    }

    private function translationRefusals(): void
    {
        $c = $this->c;
        foreach ($this->delegations as $di => $d) {
            $other = $this->delegations[($di + 1) % $this->countries];
            $qt = QuestionTranslation::where('translation_id', $other['translation']->id)->firstOrFail();
            $before = $qt->content;
            $count = QuestionTranslation::count();
            $tid = $other['translation']->id;
            $q1 = $this->questions[1][1];

            $c->send("{$d['code']} cannot edit {$other['code']} translation", $d['leader'], 'PUT', "/translation/{$qt->id}", ['content' => 'defaced'], expect: 403);
            $c->send("{$d['code']} cannot open {$other['code']} editor", $d['examiner'], 'GET', "/question-translation/{$qt->id}/editor", expect: 403);
            $c->send("{$d['code']} cannot ask AI on {$other['code']} translation", $d['leader'], 'GET', "/translation/ai/{$qt->id}", expect: 403);
            $c->send("{$d['code']} cannot open {$other['code']} sections", $d['leader'], 'GET', "/translations/$tid/section", expect: 403);
            $c->send("{$d['code']} cannot download {$other['code']} pdf", $d['leader'], 'GET', "/downloads/translations/$tid/sections/{$this->sections[1]->id}", expect: 403);
            $c->send("{$d['code']} cannot generate {$other['code']} translation pdf", $d['leader'], 'GET', "/translationPDF/{$qt->id}", expect: 403);
            $this->c->livewire("{$d['code']} cannot create a row in {$other['code']} translation", $d['leader'], TranslationQuestionList::class, ['translation' => $other['translation'], 'section' => $this->sections[1]], fn ($t) => $t->call('deleteTranslation', $q1->id), expect: 403);
            $this->must($qt->fresh()->content === $before && QuestionTranslation::count() === $count, "{$d['code']} changed {$other['code']} translation despite refusals");
        }

        $t = $this->delegations[0]['translation'];
        $qt = QuestionTranslation::where('translation_id', $t->id)->firstOrFail();
        $c->send('observer cannot read drafts', $this->observer, 'GET', "/translations/{$t->id}/section", expect: 403);
        $c->send('observer cannot edit a translation', $this->observer, 'PUT', "/translation/{$qt->id}", ['content' => 'x'], expect: 403);
        $this->c->livewire('observer cannot delete a translation row', $this->observer, TranslationQuestionList::class, ['translation' => $t, 'section' => $this->sections[1]], fn ($x) => $x->call('deleteTranslation', $this->questions[1][1]->id), expect: 403);
        $c->send('host reads any draft', $this->host, 'GET', "/translations/{$t->id}/section");
    }

    public function submissions(): void
    {
        $c = $this->c;
        foreach ($this->delegations as $d) {
            foreach ($d['students'] as $student) {
                foreach ($this->sections as $k => $section) {
                    $file = UploadedFile::fake()->createWithContent("{$student->serialNo}-$k.pdf", "%PDF-1.4\n% answers of {$student->serialNo}\n%%EOF");
                    $c->send("admin uploads {$student->serialNo} section $k", $this->admin, 'POST', '/submissions/store', ['student_id' => $student->id, 'section_id' => $section->id, 'file' => $file], expect: 302);
                }
            }
        }
        $expected = $this->countries * $this->studentsPer * $this->sectionCount;
        $this->must(Submission::count() === $expected, 'submission count '.Submission::count()." != $expected");

        $c->send('leader cannot upload a submission', $this->delegations[0]['leader'], 'POST', '/submissions/store', ['student_id' => $this->delegations[0]['students'][0]->id, 'section_id' => $this->sections[1]->id, 'file' => UploadedFile::fake()->createWithContent('x.pdf', '%PDF-1.4')], expect: 403);
        $c->send('observer cannot delete a submission', $this->observer, 'DELETE', '/submissions/'.Submission::first()->id, expect: 403);

        foreach ($this->delegations as $di => $d) {
            $own = Submission::whereIn('student_id', collect($d['students'])->pluck('id'))->first();
            $foreign = Submission::whereNotIn('student_id', collect($d['students'])->pluck('id'))->first();
            $c->send("examiner {$d['code']} downloads an own submission", $d['examiner'], 'GET', "/submissions/{$own->id}/download");
            $c->send("{$d['code']} cannot download another country's submission", $d['examiner'], 'GET', "/submissions/{$foreign->id}/download", expect: 403);
        }
        $c->send('host lists submissions', $this->host, 'GET', '/submissions');
    }

    public function grading(): void
    {
        $c = $this->c;
        foreach ($this->delegations as $di => $d) {
            $ids = collect($d['students'])->pluck('id')->all();
            foreach ($this->sections as $k => $section) {
                $marks = [];
                foreach ($d['students'] as $si => $student) {
                    foreach ($this->questions[$k] as $q => $question) {
                        $value = (($si * 7 + $k * 3 + $q * 5 + $di * 2) % 11) / 2;
                        $marks[$student->id][$question->id] = $value;
                        $this->expectedMarks[$student->id][$question->id] = $value;
                    }
                }
                $c->send("examiner {$d['code']} grades section $k", $d['examiner'], 'POST', "/moderation/{$d['model']->id}/{$section->id}/save", ['students' => $ids, 'marks' => $marks], expect: 302);
            }
        }

        $this->gradingRefusals();

        foreach ($this->delegations as $d) {
            $student = $d['students'][0];
            $question = $this->questions[1][1];
            $new = $this->expectedMarks[$student->id][$question->id] + 1;
            $c->send("host moderates {$student->serialNo}", $this->host, 'POST', "/moderation/{$d['model']->id}/{$this->sections[1]->id}/save", ['students' => [$student->id], 'marks' => [$student->id => [$question->id => $new]]], expect: 302);
            $this->expectedMarks[$student->id][$question->id] = $new;
        }
    }

    private function gradingRefusals(): void
    {
        $c = $this->c;
        $snapshot = fn () => Mark::orderBy('id')->get(['student_id', 'question_id', 'marks'])->toArray();
        $before = $snapshot();
        $s1 = $this->sections[1];
        $q1 = $this->questions[1][1];

        foreach ($this->delegations as $di => $d) {
            $other = $this->delegations[($di + 1) % $this->countries];
            $victim = $other['students'][0];
            $c->send("{$d['code']} cannot grade {$other['code']}", $d['examiner'], 'POST', "/moderation/{$other['model']->id}/{$s1->id}/save", ['students' => [$victim->id], 'marks' => [$victim->id => [$q1->id => 99]]], expect: 403);
            $c->send("{$d['code']} cannot view {$other['code']} marks", $d['leader'], 'GET', "/moderation/{$other['model']->id}/{$s1->id}", expect: 403);
            $c->send("{$d['code']} cannot list {$other['code']} sections", $d['leader'], 'GET', "/moderation/{$other['model']->id}/sections", expect: 403);
            $r = $c->send("{$d['code']} cannot smuggle {$other['code']} student into own grading", $d['examiner'], 'POST', "/moderation/{$d['model']->id}/{$s1->id}/save", ['students' => [$victim->id], 'marks' => [$victim->id => [$q1->id => 99]]], expect: 302, allowErrors: true);
            $this->must(session('errors') !== null && session('errors')->has('students.0'), 'foreign student id was not rejected');
            $own = $d['students'][0];
            $c->send("{$d['code']} cannot grade a question that does not exist", $d['examiner'], 'POST', "/moderation/{$d['model']->id}/{$s1->id}/save", ['students' => [$own->id], 'marks' => [$own->id => [999999 => 5]]], expect: 302, allowErrors: true);
        }
        $c->send('observer cannot grade', $this->observer, 'POST', "/moderation/{$this->delegations[0]['model']->id}/{$s1->id}/save", ['students' => [$this->delegations[0]['students'][0]->id], 'marks' => []], expect: 403);
        $c->send('observer reads marks (global read-only)', $this->observer, 'GET', "/moderation/{$this->delegations[0]['model']->id}/{$s1->id}");
        $this->must($snapshot() === $before, 'a refused grading request changed marks');
    }

    /**
     * Optional: an examiner has one sheet read by the AI (fake transport, fake page renderer),
     * corrects one suggestion and submits; marks change only on submit, and other delegations are refused.
     */
    public function answerReading(): void
    {
        $c = $this->c;
        $app = $c->app;
        $d = $this->delegations[0];
        $other = $this->delegations[1];
        $section = $this->sections[1];
        $questions = array_values($this->questions[1]);
        $student = $d['students'][0];
        $submission = Submission::where(['student_id' => $student->id, 'section_id' => $section->id])->firstOrFail();

        $first = $questions[0];
        $c->send('host sets max marks on a question', $this->host, 'PUT', "/questions/{$first->id}/update-title", ['title' => $first->title, 'max_marks' => 5], expect: 302);

        config([
            'prism.providers.openai.api_key' => config('prism.providers.openai.api_key') ?: 'sim-key',
            'ai.features.answer_reading' => array_merge(config('ai.features.answer_reading'), ['provider' => 'openai', 'model' => 'gpt-4o']),
        ]);
        $answers = collect($questions)->map(fn ($q, $i) => [
            'question_id' => $q->id, 'transcription' => "answer $i", 'suggested_mark' => $i === 0 ? 9 : 2, 'confidence' => 0.7, 'reasoning' => 'sim',
        ])->all();
        $transport = new FakeTransport([new AiResult(json_encode(['answers' => $answers]), 'openai', 'gpt-4o', 900, 150)]);
        $app->instance(AiClient::class, new ManagedAiClient($app->make(AiSettings::class), $transport, $app->make(ModelAllowlist::class)));
        $app->instance(SheetPages::class, new class extends SheetPages
        {
            protected function renderPdf(string $bytes): array
            {
                return [AiImage::fromBytes("\x89PNG\r\n\x1a\nsim page", 'image/png')];
            }
        });

        $snapshot = fn () => Mark::orderBy('id')->get(['student_id', 'question_id', 'marks'])->toArray();
        $before = $snapshot();
        $readUrl = "/moderation/{$d['model']->id}/{$section->id}/read/{$submission->id}";

        $c->send("{$other['code']} cannot read {$d['code']}'s sheet", $other['examiner'], 'POST', $readUrl, expect: 403);
        $c->send("{$other['code']} cannot read {$d['code']}'s sheet under its own delegation", $other['examiner'], 'POST', "/moderation/{$other['model']->id}/{$section->id}/read/{$submission->id}", expect: 403);
        $c->send('observer cannot read a sheet', $this->observer, 'POST', $readUrl, expect: 403);
        $this->must($transport->calls === [], 'a refused reading reached the AI');

        $r = $c->send("examiner {$d['code']} reads {$student->serialNo}'s sheet", $d['examiner'], 'POST', $readUrl, expect: 302);
        $reading = AnswerReading::latest('id')->firstOrFail();
        $this->must($reading->status === AnswerReading::OK && str_contains((string) $r->headers->get('Location'), "/readings/{$reading->id}"), 'the reading did not lead to its review');
        $this->must(count($transport->calls) === 1 && count($transport->calls[0]['images']) === 1, 'the sheet was not sent as one image');
        $this->must($snapshot() === $before, 'reading a sheet changed marks before the examiner submitted');

        $reviewUrl = "/moderation/{$d['model']->id}/{$section->id}/readings/{$reading->id}";
        $c->send("examiner {$d['code']} reviews the reading", $d['examiner'], 'GET', $reviewUrl, expect: 200);
        $c->send("{$other['code']} cannot see {$d['code']}'s reading", $other['examiner'], 'GET', "/moderation/{$other['model']->id}/{$section->id}/readings/{$reading->id}", expect: 403);

        $suggested = collect($reading->parsed)->pluck('suggested_mark', 'question_id');
        $this->must((float) $suggested[$first->id] === 5.0, 'the suggestion was not clamped to max marks');
        $marks = $suggested->all();
        $marks[$questions[1]->id] = 1.5;
        $c->send("examiner {$d['code']} adjusts one mark and submits", $d['examiner'], 'POST', "/moderation/{$d['model']->id}/{$section->id}/save", ['students' => [$student->id], 'marks' => [$student->id => $marks]], expect: 302);
        foreach ($marks as $qid => $value) {
            $this->expectedMarks[$student->id][$qid] = (float) $value;
        }
        $this->must(AnswerReading::count() === 1, 'answer reading audit rows: '.AnswerReading::count());
    }

    /** Totals read back from the moderation pages must equal the independent expectation. */
    public function results(): array
    {
        $rows = [];
        $total = 0.0;
        foreach ($this->delegations as $di => $d) {
            $expectedTotal = 0.0;
            $shownTotal = 0.0;
            foreach ($this->sections as $k => $section) {
                $html = $this->c->send("host reads marks of {$d['code']} section $k", $this->host, 'GET', "/moderation/{$d['model']->id}/{$section->id}")->getContent();
                $shown = $this->parseTotals($html);
                $leaderHtml = $this->c->send("leader {$d['code']} reads own marks section $k", $d['leader'], 'GET', "/moderation/{$d['model']->id}/{$section->id}")->getContent();
                $this->must($this->parseTotals($leaderHtml) === $shown, "leader of {$d['code']} sees other totals than the host");
                foreach ($d['students'] as $student) {
                    $expected = array_sum(array_map(fn ($q) => $this->expectedMarks[$student->id][$q->id], $this->questions[$k]));
                    $this->must(isset($shown[$student->serialNo]) && abs($shown[$student->serialNo] - $expected) < 0.001, "{$student->serialNo} section $k shows ".($shown[$student->serialNo] ?? 'nothing')." expected $expected");
                    $expectedTotal += $expected;
                    $shownTotal += $shown[$student->serialNo];
                }
            }
            $rows[] = ['delegation' => $d['code'], 'students' => count($d['students']), 'total' => $shownTotal, 'average' => round($shownTotal / max(1, count($d['students'])), 2)];
            $this->must(abs($expectedTotal - $shownTotal) < 0.001, "{$d['code']} total $shownTotal != $expectedTotal");
            $total += $shownTotal;
        }

        $expectedRows = $this->countries * $this->studentsPer * $this->sectionCount * $this->questionsPer;
        $this->must(Mark::count() === $expectedRows, 'mark rows '.Mark::count()." != $expectedRows");
        $this->must(abs(Mark::sum('marks') - $total) < 0.001, 'database mark sum differs from the pages');

        $this->observations = array_values(array_unique(array_merge($this->observations, [
            'No results or ranking page: totals exist only per section on the moderation screen.',
            'No export of marks (CSV/PDF); only translations and questions have PDFs.',
            'Translations have no finalise/lock state; a delegation can keep editing after its PDF is generated.',
            'Questions have an optional max_marks, but saveMarks does not enforce it: a hand-entered mark of any size is accepted.',
            'Marks are not locked after host moderation; an examiner can overwrite them.',
            'Examiners cannot upload submissions; only host/admin (manage-exam) can.',
            'No comment categorisation is stored; it is only shown once.',
        ])));

        return $rows;
    }

    /** @return array<string,float> serial number => total shown */
    private function parseTotals(string $html): array
    {
        preg_match_all('/<tr x-data[^>]*>(.*?)<\/tr>/s', $html, $rows);
        $out = [];
        foreach ($rows[1] as $row) {
            preg_match('/<td[^>]*>(.*?)<\/td>/s', $row, $serial);
            preg_match('/<td[^>]*data-total[^>]*>(.*?)<\/td>/s', $row, $total);
            $out[trim(strip_tags($serial[1]))] = (float) trim(strip_tags($total[1] ?? ''));
        }

        return $out;
    }

    private function makeUser(string $name, ?int $role, ?string $team): User
    {
        $email = strtolower(str_replace([' ', '-'], '.', $name)).".{$this->run}@sim.test";
        $this->c->send("host creates account $name", $this->host, 'POST', '/users', array_filter([
            'name' => $name, 'email' => $email, 'password' => self::PASSWORD, 'team' => $team, 'role_id' => $role === null ? null : (string) $role,
        ], fn ($v) => $v !== null), expect: 302);
        $user = User::where('email', $email)->firstOrFail();
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    /** @return list<Option> */
    private function optionsOf(string $title): array
    {
        return Poll::where('title', $title)->firstOrFail()->options()->orderBy('id')->get()->all();
    }

    private function vote(string $step, User $user, Option $option, ?string $expectError = null): void
    {
        $this->c->send($step, $user, 'POST', "/vote/{$option->id}", expect: 302);
        $error = session('error');
        if ($expectError === null) {
            $this->must($error === null, "$step failed: $error");
            $this->expectedVotes[$option->id] = ($this->expectedVotes[$option->id] ?? 0) + 1;
        } else {
            $this->must($error !== null && str_contains(strtolower($error), $expectError), "$step: expected a refusal containing '$expectError', got ".var_export($error, true));
        }
    }

    private function ai(array $replies): void
    {
        $this->c->app->instance(AiClient::class, new FakeAiClient($replies));
    }

    private function must(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new SimulationFailure($message);
        }
    }
}

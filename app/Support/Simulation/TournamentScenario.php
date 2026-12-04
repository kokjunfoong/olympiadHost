<?php

namespace App\Support\Simulation;

use App\Ai\AiResult;
use App\Ai\AiSettings;
use App\Ai\Contracts\AiClient;
use App\Ai\ManagedAiClient;
use App\Ai\ModelAllowlist;
use App\Ai\Testing\FakeAiClient;
use App\Ai\Testing\FakeTransport;
use App\Livewire\CreateTranslationForm;
use App\Livewire\PollForm;
use App\Livewire\TranslationCompare;
use App\Livewire\TranslationQuestionList;
use App\Models\AiFeatureModel;
use App\Models\AnswerReading;
use App\Models\AuditEvent;
use App\Models\CommentGrouping;
use App\Models\Delegation;
use App\Models\Mark;
use App\Models\MarkModeration;
use App\Models\Option;
use App\Models\Poll;
use App\Models\Question;
use App\Models\QuestionTranslation;
use App\Models\Section;
use App\Models\Student;
use App\Models\Submission;
use App\Models\Translation;
use App\Models\UiTranslation;
use App\Models\User;
use App\Models\Vote;
use App\Support\Results\ResultsPublication;
use App\Support\SourceLanguage;
use App\Support\TranslationPdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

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

    private const FIRST_NAMES = ['Mei', 'Hugo', 'Aiko', 'Noah', 'Lena', 'Tomas', 'Priya', 'Omar', 'Chloe', 'Kenji', 'Sara', 'Luca', 'Amina', 'Diego', 'Yuki', 'Ivan'];

    private const LAST_NAMES = ['Tan', 'Martin', 'Sato', 'Brown', 'Weber', 'Silva', 'Patel', 'Mwangi', 'Rossi', 'Lopez', 'Haddad', 'Novak', 'Lim', 'Dubois', 'Ito', 'Clark'];

    private const SCHOOLS = ['Hillcrest High School', 'Riverside College', 'Northgate Academy', 'Lakeview Secondary School', 'Maple Grove High School'];

    public const PASSWORD = 'simulation-pass-1';

    public const AI_TEXT = '<p>AI translated text</p>';

    public User $host;

    public User $admin;

    public User $observer;

    /** @var list<array{name:string,tag:string,number:?int,language:string,code:string,model:?Delegation,leader:?User,examiner:?User,reviewer:?User,translation:?Translation,students:list<Student>}> */
    public array $delegations = [];

    /** @var array<int,array<int,float>> student id => question id => expected mark */
    public array $expectedMarks = [];

    /** @var array<int,int> option id => expected number of delegations voting for it */
    public array $expectedVotes = [];

    /** @var array<int,array<int,int>> poll id => delegation id => option id the delegation voted for */
    private array $ballots = [];

    /** @var list<string> things a real tournament needs that the app does not do */
    public array $observations = [];

    /** @var list<Section> */
    private array $sections = [];

    /** @var array<int,list<Question>> */
    private array $questions = [];

    private ?array $resultRows = null;

    private string $run;

    public function __construct(
        private SimClient $c,
        public int $countries = 4,
        public int $studentsPer = 5,
        public int $sectionCount = 3,
        public int $questionsPer = 3,
        public bool $ocr = false,
        array $countryList = [],
    ) {
        // olym:demo passes its own list (rows shaped like COUNTRIES) so its fixed logins find their delegations.
        $countryList = $countryList ?: self::COUNTRIES;
        $this->run = strtolower(substr(md5(uniqid('', true)), 0, 5));
        throw_if($countries < 2 || $countries > count($countryList), SimulationFailure::class, 'countries must be 2-'.count($countryList));
        foreach (array_slice($countryList, 0, $countries) as [$name, $tag, $number, $language]) {
            $this->delegations[] = compact('name', 'tag', 'number', 'language') + [
                'code' => $tag.($number ? "-$number" : ''), 'model' => null, 'leader' => null,
                'examiner' => null, 'reviewer' => null, 'translation' => null, 'students' => [],
            ];
        }
    }

    public function run(): self
    {
        foreach (['setup', 'content', 'delegationsAndPeople', 'comments', 'polls', 'translations', 'finalTranslations', 'submissions', 'grading', 'answerReading', 'review', 'markLocking', 'leaderAuthoring', 'studentProfiles', 'results', 'auditTrail', 'localization'] as $phase) {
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

        $this->ai(['translation' => self::AI_TEXT, 'critique' => 'The translation is faithful.', 'comment_grouping' => 'unused until a question is categorised']);
        $this->c->send('host opens the dashboard', $this->host, 'GET', '/dashboard');
    }

    public function content(): void
    {
        $c = $this->c;
        $c->send('host saves the header', $this->host, 'POST', route('header.save-header', [], false), ['header' => '<p>International Olympiad {{run}}</p>']);
        $c->send('host saves the footer', $this->host, 'POST', route('footer.save-footer', [], false), ['footer' => '<p>Page footer</p>']);
        $c->send('host previews the header pdf', $this->host, 'POST', route('header.generate-pdf', [], false), expect: 302);

        for ($k = 1; $k <= $this->sectionCount; $k++) {
            $c->send("host creates section $k", $this->host, 'POST', '/sections', ['title' => "Section $k {$this->run}", 'description' => "Problems of day $k"], expect: 302);
            $section = Section::where('title', "Section $k {$this->run}")->firstOrFail();
            $this->sections[$k] = $section;
            for ($q = 1; $q <= $this->questionsPer; $q++) {
                $c->send("host creates question $k.$q", $this->host, 'POST', '/questions', ['title' => "S$k Q$q", 'description' => 'Prove it', 'max_marks' => 10, 'section_id' => $section->id], expect: 302);
                $question = Question::where('section_id', $section->id)->where('title', "S$k Q$q")->firstOrFail();
                $c->send("host writes question $k.$q", $this->host, 'POST', "/questions/{$question->id}/save-content", ['content' => "<p>Statement of problem $k.$q</p>"], expect: 302);
                $c->send("host opens editor of $k.$q", $this->host, 'GET', "/questions/{$question->id}/editor");
                $this->questions[$k][$q] = $question;
            }
            $c->send("host lists section $k", $this->host, 'GET', "/sections/{$section->id}");
            $c->send("host downloads untranslated pdf $k", $this->host, 'GET', "/downloads/untranslated/sections/{$section->id}");
        }

        $first = $this->questions[1][1];
        $c->send('host generates question pdf', $this->host, 'POST', "/questions/generate-pdf/{$first->id}", expect: 302);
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
            $d['reviewer'] = $this->makeUser("Reviewer {$d['code']}", null, null);
            $c->send("host makes the reviewer of {$d['code']}", $this->host, 'POST', "/users/{$d['reviewer']->id}/grants", ['role' => 'reviewer', 'delegation_id' => $d['model']->id], expect: 302);
        }
        unset($d);

        $this->observer = $this->makeUser('Observer', null, null);
        $c->send('host gives the observer read-only access', $this->host, 'POST', "/users/{$this->observer->id}/grants", ['role' => 'read-only'], expect: 302);

        foreach ($this->delegations as $di => &$d) {
            for ($s = 1; $s <= $this->studentsPer; $s++) {
                $c->send("admin registers student $s of {$d['code']}", $this->admin, 'POST', '/students', ['delegation_id' => $d['model']->id] + $this->profile($di, $s), expect: 302);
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
        // Checked with leader authoring off; leaderAuthoring() covers the flag-on case.
        $was = config('olym.demo.leader_authoring');
        config(['olym.demo.leader_authoring' => false]);
        try {
            $c->send('leader cannot create a section', $lead, 'POST', '/sections', ['title' => 'Rogue', 'description' => 'x'], expect: 403);
        } finally {
            config(['olym.demo.leader_authoring' => $was]);
        }
        $c->send('observer cannot register a student', $this->observer, 'POST', '/students', ['delegation_id' => $this->delegations[1]['model']->id, 'name' => 'Ghost'], expect: 403);
        $c->send('observer reads the student list', $this->observer, 'GET', '/students');
        $c->send('admin cannot create users', $this->admin, 'POST', '/users', ['name' => 'X', 'email' => "y.{$this->run}@sim.test", 'password' => 'password1', 'team' => 'MYS', 'role_id' => 3], expect: 403);
        if (Student::where('name', 'Ghost')->exists() || Delegation::where('name', 'Rogue')->exists()) {
            throw new SimulationFailure('A refused write left data behind.');
        }
    }

    /** A made-up, unique-per-delegation student profile; the name carries the run so a search cannot hit real people. */
    private function profile(int $di, int $s): array
    {
        $n = $di * 7 + $s;

        return [
            'name' => self::FIRST_NAMES[$n % count(self::FIRST_NAMES)].' '.self::LAST_NAMES[($n * 3 + $di) % count(self::LAST_NAMES)]." $s",
            'age' => 15 + $n % 5,
            'school' => self::SCHOOLS[$n % count(self::SCHOOLS)],
        ];
    }

    /**
     * With the demo flag on, a leader writes a section and question for their own delegation
     * through the real routes; another delegation cannot reach or list it and the results ignore it.
     */
    public function leaderAuthoring(): void
    {
        $c = $this->c;
        $was = config('olym.demo.leader_authoring');
        config(['olym.demo.leader_authoring' => true]);

        try {
            $mine = $this->delegations[0];
            $theirs = $this->delegations[1];
            $title = "Practice {$mine['code']} {$this->run}";

            $c->send('leader opens the section form', $mine['leader'], 'GET', '/create');
            $c->send('leader writes its own section', $mine['leader'], 'POST', '/sections', ['title' => $title, 'description' => 'Warm-up problems'], expect: 302);
            $section = Section::where('title', $title)->firstOrFail();
            $this->must((int) $section->owner_delegation_id === $mine['model']->id, 'the leader\'s section is not owned by their delegation');
            $c->send('leader writes a question in it', $mine['leader'], 'POST', '/questions', ['title' => 'Warm-up Q1', 'description' => 'Easy', 'max_marks' => 5, 'section_id' => $section->id], expect: 302);
            $question = Question::where('section_id', $section->id)->where('title', 'Warm-up Q1')->firstOrFail();
            $c->send('leader edits the section', $mine['leader'], 'PUT', "/sections/{$section->id}", ['title' => $title, 'description' => 'Warm-up problems, edited'], expect: 302);
            $c->send('leader opens the section', $mine['leader'], 'GET', "/sections/{$section->id}");
            $this->must(str_contains($c->send('leader lists sections', $mine['leader'], 'GET', '/sections')->getContent(), $title), 'the leader does not see their own section in the list');

            $c->send("{$theirs['code']} leader gets 404 for the section", $theirs['leader'], 'GET', "/sections/{$section->id}", expect: 404);
            $c->send("{$theirs['code']} leader cannot edit it", $theirs['leader'], 'PUT', "/sections/{$section->id}", ['title' => 'Hijack', 'description' => 'x'], expect: 404);
            $c->send("{$theirs['code']} leader cannot add a question", $theirs['leader'], 'POST', '/questions', ['title' => 'Hijack', 'description' => 'x', 'section_id' => $section->id], expect: 404);
            $c->send("{$theirs['code']} leader gets 404 for the question", $theirs['leader'], 'PUT', "/questions/{$question->id}/update-title", ['title' => 'Hijack'], expect: 404);
            foreach (['/sections', '/dashboard'] as $page) {
                $this->must(! str_contains($c->send("{$theirs['code']} leader opens $page", $theirs['leader'], 'GET', $page)->getContent(), $title), "{$theirs['code']} sees {$mine['code']}'s practice section on $page");
            }
            $c->send('host sees the practice section', $this->host, 'GET', "/sections/{$section->id}");
            $c->send("{$theirs['code']} leader cannot share it", $theirs['leader'], 'POST', "/sections/{$section->id}/share", ['shared' => 1], expect: 404);
            $c->send("{$mine['code']} leader shares it", $mine['leader'], 'POST', "/sections/{$section->id}/share", ['shared' => 1], expect: 302);
            $c->send("{$theirs['code']} leader downloads the shared section", $theirs['leader'], 'GET', "/downloads/untranslated/sections/{$section->id}");
            $c->send("{$theirs['code']} leader still gets 404 for the shared section page", $theirs['leader'], 'GET', "/sections/{$section->id}", expect: 404);
            $c->send("{$mine['code']} leader stops sharing", $mine['leader'], 'POST', "/sections/{$section->id}/share", ['shared' => 0], expect: 302);
            $c->send("{$theirs['code']} leader gets 404 again", $theirs['leader'], 'GET', "/downloads/untranslated/sections/{$section->id}", expect: 404);
            $c->send("{$mine['code']} leader cannot touch an official section", $mine['leader'], 'PUT', "/sections/{$this->sections[1]->id}", ['title' => 'Hijack', 'description' => 'x'], expect: 403);

            $results = $c->send('host opens the results with a practice section present', $this->host, 'GET', '/results')->getContent();
            $csv = $c->send('host exports the csv with a practice section present', $this->host, 'GET', '/results/export.csv')->getContent();
            $this->must(! str_contains($results, $title) && ! str_contains($csv, $title), 'a practice section is counted in the results');
        } finally {
            config(['olym.demo.leader_authoring' => $was]);
        }
    }

    /** Every student got a made-up profile; before publishing another delegation sees only serials, never names. */
    public function studentProfiles(): void
    {
        $c = $this->c;
        foreach ($this->delegations as $di => $d) {
            foreach ($d['students'] as $student) {
                $this->must($student->name && $student->school && $student->age >= 15 && $student->age <= 19 && $student->country === $d['model']->country_code, "{$student->serialNo} has an incomplete profile");
            }
            $other = $this->delegations[($di + 1) % $this->countries];
            $list = $c->send("leader {$d['code']} opens the students list", $d['leader'], 'GET', '/students')->getContent();
            $this->must(str_contains($list, $d['students'][0]->name) && str_contains($list, $d['students'][0]->serialNo), "{$d['code']} leader does not see its own students");
            $this->must(! str_contains($list, $other['students'][0]->name) && ! str_contains($list, $other['students'][0]->serialNo), "{$d['code']} leader's students list shows {$other['code']}'s students");
            $c->send("leader {$d['code']} opens its student's profile", $d['leader'], 'GET', "/students/{$d['students'][0]->id}");
            $c->send("leader {$d['code']} edits its student's school", $d['leader'], 'PUT', "/students/{$d['students'][0]->id}", ['name' => $d['students'][0]->name, 'age' => 16, 'school' => 'Edited School'], expect: 302);
            $c->send("leader {$d['code']} gets 404 for {$other['code']}'s profile", $d['leader'], 'GET', "/students/{$other['students'][0]->id}", expect: 404);
            $c->send("leader {$d['code']} cannot edit {$other['code']}'s student", $d['leader'], 'PUT', "/students/{$other['students'][0]->id}", ['name' => 'Hijack'], expect: 403);
            $c->send("leader {$d['code']} registers a student with a bad age", $d['leader'], 'POST', '/students', ['delegation_id' => $d['model']->id, 'name' => 'Too Young', 'age' => 3], expect: 302, allowErrors: true);
            $this->must(! Student::where('name', 'Too Young')->exists(), 'a student with an invalid age was saved');
        }
        $c->send('host reads a student profile', $this->host, 'GET', "/students/{$this->delegations[1]['students'][0]->id}");
        $first = $this->delegations[0];
        $second = $this->delegations[1];
        $all = $c->send('host lists every delegation\'s students', $this->host, 'GET', '/students')->getContent();
        $this->must(str_contains($all, $first['students'][0]->serialNo) && str_contains($all, $second['students'][0]->serialNo), 'host students list misses a delegation');
        $one = $c->send("host filters the students list to {$first['code']}", $this->host, 'GET', '/students?delegation='.$first['model']->id)->getContent();
        $this->must(str_contains($one, $first['students'][0]->serialNo) && ! str_contains($one, $second['students'][0]->serialNo), 'host delegation filter does not filter');
    }

    /** Names in the results page, CSV and PDF follow the publication state: own delegation always, others after publishing. */
    private function profileNames(bool $published): void
    {
        $c = $this->c;
        $when = $published ? 'after' : 'before';
        foreach ($this->delegations as $di => $d) {
            $other = $this->delegations[($di + 1) % $this->countries];
            $ownName = $d['students'][0]->name;
            $otherName = $other['students'][0]->name;
            foreach (['page' => '/results', 'csv' => '/results/export.csv'] as $kind => $uri) {
                $body = $c->send("leader {$d['code']} reads the results $kind $when publishing", $d['leader'], 'GET', $uri)->getContent();
                $this->must(str_contains($body, $ownName), "{$d['code']} does not see its own names in the results $kind");
                $this->must(str_contains($body, $otherName) === $published, "{$d['code']} results $kind $when publishing ".($published ? 'hides' : 'shows')." {$other['code']}'s names");
            }
            $c->send("leader {$d['code']} reads the results pdf $when publishing", $d['leader'], 'GET', '/results/export.pdf');
            $list = $c->send("leader {$d['code']} reads the students list $when publishing", $d['leader'], 'GET', '/students')->getContent();
            $this->must(str_contains($list, $ownName) && ! str_contains($list, $otherName), "{$d['code']} students list $when publishing is not scoped to its own delegation");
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
                $ids = $question->comments()->orderBy('id')->pluck('id')->all();
                $this->c->app->make(AiClient::class)->replies['comment_grouping'] = json_encode(['groups' => [['title' => 'Clarity', 'summary' => 'asks for wording changes', 'comment_ids' => array_merge($ids, [999999])]], 'suggestion' => 'State the units.']);
                $c->send("host categorises comments of $k.$q", $this->host, 'POST', "/comments/categorize/{$question->id}", expect: 302);
                $stored = CommentGrouping::where('question_id', $question->id)->latest('id')->first();
                $this->must($stored !== null && $stored->comment_count === $expected && $stored->groups[0]['comment_ids'] === $ids, "grouping of $k.$q was not stored with its own comment ids");
                $r = $c->send("host reloads the comments of $k.$q", $this->host, 'GET', "/comment/{$question->id}");
                $this->must(str_contains($r->getContent(), 'asks for wording changes'), "stored grouping of $k.$q is not shown on reload");
            }
        }
        $c->send('leader cannot categorise', $this->delegations[0]['leader'], 'POST', "/comments/categorize/{$this->questions[1][1]->id}", expect: 403);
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
        $this->vote('leader moves the delegation vote to another venue', $lead0, $venue[1]);
        $this->vote('leader votes twice for the same venue', $lead0, $venue[1], expectError: 'already voted');
        $this->vote('leader moves the delegation vote back', $lead0, $venue[0]);
        $this->must($before === $this->expectedVotes, 'moving a vote and back changed the tally');
        foreach (['Old', 'Next'] as $title) {
            $this->vote("vote on $title poll is refused", $lead0, $this->optionsOf($title)[0], expectError: 'not open');
        }
        $c->send('observer cannot vote', $this->observer, 'POST', "/vote/{$venue[0]->id}", expect: 403);
        $c->send('observer cannot unvote', $this->observer, 'POST', "/unvote/{$venue[0]->id}", expect: 403);
        // Only a delegation's leader votes: the host, admin and other members are refused at the route.
        $c->send('host has no vote', $this->host, 'POST', "/vote/{$venue[0]->id}", expect: 403);
        $c->send('admin has no vote', $this->admin, 'POST', "/vote/{$venue[0]->id}", expect: 403);
        $this->must($before === $this->expectedVotes, 'refused votes changed the tally');

        $last = $this->delegations[$this->countries - 1];
        $c->send('leader withdraws a vote', $last['leader'], 'POST', "/unvote/{$language[($this->countries - 1) % 2]->id}", expect: 302);
        unset($this->ballots[$language[0]->poll_id][$last['model']->id]);
        $this->tally();
        $this->vote('leader re-votes the other way', $last['leader'], $language[$this->countries % 2 === 0 ? 0 : 1]);

        $examiner = $this->delegations[0]['examiner'];
        $c->send('examiner cannot cast the delegation vote', $examiner, 'POST', "/vote/{$language[1]->id}", expect: 403);
        $c->send('examiner cannot withdraw the delegation vote', $examiner, 'POST', "/unvote/{$language[0]->id}", expect: 403);
        $this->must(Vote::where('poll_id', $language[0]->poll_id)->count() === $this->countries, 'language poll has more votes than delegations');

        // An account leads at most one delegation and never globally, so it has exactly one vote.
        if ($this->countries > 1) {
            $other = $this->delegations[1]['model']->id;
            $c->send('host cannot make a leader lead a second delegation', $this->host, 'POST', "/users/{$lead0->id}/grants", ['role' => 'leader', 'delegation_id' => $other], expect: 302, allowErrors: true);
            $this->must($lead0->fresh()->leaderDelegationIds() === [$this->delegations[0]['model']->id], 'a leader was granted a second delegation');
        }
        $c->send('host cannot grant leader globally', $this->host, 'POST', "/users/{$examiner->id}/grants", ['role' => 'leader'], expect: 302, allowErrors: true);
        $this->must($examiner->fresh()->votingDelegationId() === null, 'a global leader grant gave an examiner a vote');

        foreach ([$venue, $language] as $opts) {
            foreach ($opts as $o) {
                $actual = $o->fresh()->votes;
                $this->must($actual === ($this->expectedVotes[$o->id] ?? 0), "option {$o->name} has $actual votes, expected ".($this->expectedVotes[$o->id] ?? 0));
            }
        }
    }

    /** @return array{content: string, base_updated_at: string} */
    private function translationBody(QuestionTranslation $qt, string $content): array
    {
        return ['content' => $content, 'base_updated_at' => $qt->fresh()->versionToken()];
    }

    public function translations(): void
    {
        $c = $this->c;
        $c->send('leader cannot open translation create page', $this->delegations[0]['leader'], 'GET', '/translation/create', expect: 403);
        $this->c->livewire('leader cannot create a translation', $this->delegations[0]['leader'], CreateTranslationForm::class, [], fn ($t) => $t->set('language', 'Rogue')->set('delegationId', $this->delegations[0]['model']->id)->call('submitForm'), expect: 403);

        foreach ($this->delegations as $di => &$d) {
            if (SourceLanguage::same($d['language'])) {
                // The form refuses the source language. Demo content still needs the row: an English translation holds the master text.
                $this->c->livewire("host cannot create a {$d['language']} translation for {$d['code']}", $this->host, CreateTranslationForm::class, [], fn ($t) => $t->set('language', $d['language'])->set('delegationId', $d['model']->id)->call('submitForm')->assertHasErrors('language'));
                $d['translation'] = Translation::create([
                    'language' => $d['language'],
                    'delegation_id' => $d['model']->id,
                ]);

                continue;
            }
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
                        $r = $c->send("{$d['code']} asks AI for $k.$q", $leader, 'POST', "/translation/ai/{$qt->id}");
                        $this->must(str_contains($r->getContent(), 'AI translated text'), 'AI comparison page lacks the fake translation');
                        $content = self::AI_TEXT;
                    } else {
                        $content = "<p>{$d['language']} text of $k.$q</p>";
                    }
                    $c->send("{$d['code']} saves translation $k.$q", $leader, 'PUT', "/translation/{$qt->id}", $this->translationBody($qt, $content), expect: 302);
                    $this->must($qt->fresh()->content === $content, "translation $k.$q of {$d['code']} not stored");
                }
            }
        }

        $sample = $this->questions[1][1];
        $sampleQt = QuestionTranslation::where('translation_id', $this->delegations[0]['translation']->id)->where('question_id', $sample->id)->firstOrFail();
        $openedAt = $sampleQt->source_log_id;
        $c->send('host changes English after it was translated', $this->host, 'POST', "/questions/{$sample->id}/save-content", ['content' => '<p>ENGLISH-AFTER-TRANSLATION</p>'], expect: 302);
        $this->must($sampleQt->fresh()->isOutdated(), 'an English edit did not flag the translation');
        $c->send('leader saves against the English they had open', $this->delegations[0]['leader'], 'PUT', "/translation/{$sampleQt->id}", ['content' => $sampleQt->content, 'source_log_id' => $openedAt], expect: 302);
        $this->must($sampleQt->fresh()->isOutdated() && $sampleQt->fresh()->source_log_id === $openedAt, 'saving the English version from the open form cleared the flag');
        $c->send('leader marks the new English checked', $this->delegations[0]['leader'], 'POST', "/translation/{$sampleQt->id}/mark-checked", expect: 302);
        $this->must(! $sampleQt->fresh()->isOutdated(), 'mark checked did not clear the flag');

        $this->compareModels();
        $this->translationRefusals();

        foreach ($this->delegations as $d) {
            $tid = $d['translation']->id;
            foreach (QuestionTranslation::where('translation_id', $tid)->get() as $qt) {
                $c->send("{$d['code']} generates translation pdf {$qt->id}", $d['leader'], 'POST', "/translationPDF/{$qt->id}", expect: 302);
                $path = Storage::disk(TranslationPdf::DISK)->path($qt->fresh()->file_path);
                $this->must(is_file($path) && str_starts_with(file_get_contents($path), '%PDF'), "pdf of translation {$qt->id} missing");
            }
            foreach ($this->sections as $section) {
                $r = $c->send("{$d['code']} downloads section {$section->id} pdf", $d['examiner'], 'GET', "/downloads/translations/$tid/sections/{$section->id}");
                $this->must(str_starts_with((string) $r->getContent(), '%PDF'), 'downloaded section is not a pdf');
            }
        }
    }

    /** A translator compares two approved models on one draft and loads one output without saving it. */
    private function compareModels(): void
    {
        $d = $this->delegations[0];
        $qt = QuestionTranslation::where('translation_id', $d['translation']->id)->orderBy('id')->firstOrFail();
        $before = $qt->content;
        $audits = AuditEvent::where('action', 'ai.compare')->count();

        config(['prism.providers.openai.api_key' => 'simulation', 'prism.providers.anthropic.api_key' => 'simulation']);
        foreach ([['openai', 'gpt-4o-mini', true], ['anthropic', 'claude-haiku-4-5', false]] as [$provider, $model, $default]) {
            AiFeatureModel::firstOrCreate(['feature' => 'translation', 'provider' => $provider, 'model' => $model], ['is_default' => $default]);
        }

        $this->c->livewire("{$d['code']} compares two models on a draft", $d['leader'], TranslationCompare::class, ['questionTranslationId' => $qt->id], function ($t) {
            $t->set('selected', ['openai|gpt-4o-mini', 'anthropic|claude-haiku-4-5'])->call('start')->call('step')->call('step')->call('use', 1);
            $this->must(str_contains($t->html(), 'Comparison finished') && str_contains($t->html(), '<p>AI translated text') && ! str_contains($t->html(), '&lt;p&gt;AI translated text'), 'comparison did not finish or did not render the sanitised draft');
            $used = collect(data_get($t->effects, 'dispatches'))->first(fn ($e) => $e['name'] === 'compare-use');
            $this->must($used !== null && ($used['params']['text'] ?? null) === self::AI_TEXT, 'using a model output did not dispatch compare-use with its text');
        });

        $this->must(AuditEvent::where('action', 'ai.compare')->count() === $audits + 1, 'comparison was not audited');
        $this->must($qt->fresh()->content === $before, 'comparing models saved a translation');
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
            $c->send("{$d['code']} cannot ask AI on {$other['code']} translation", $d['leader'], 'POST', "/translation/ai/{$qt->id}", expect: 403);
            $c->send("{$d['code']} cannot open {$other['code']} sections", $d['leader'], 'GET', "/translations/$tid/section", expect: 403);
            $c->send("{$d['code']} cannot download {$other['code']} pdf", $d['leader'], 'GET', "/downloads/translations/$tid/sections/{$this->sections[1]->id}", expect: 403);
            $c->send("{$d['code']} cannot generate {$other['code']} translation pdf", $d['leader'], 'POST', "/translationPDF/{$qt->id}", expect: 403);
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

    /**
     * A delegation marks a section final: read-only for everyone but the host or its leader, who can reopen it.
     * Refused attempts (edits through HTTP and Livewire, other delegations, examiners reopening) must change nothing.
     */
    public function finalTranslations(): void
    {
        $c = $this->c;
        $s1 = $this->sections[1];
        $q1 = $this->questions[1][1];

        foreach ($this->delegations as $di => $d) {
            $tid = $d['translation']->id;
            $other = $this->delegations[($di + 1) % $this->countries];
            $qt = QuestionTranslation::where('translation_id', $tid)->where('question_id', $q1->id)->firstOrFail();
            $before = $qt->content;

            $c->send("{$other['code']} cannot finalise {$d['code']} translation", $other['leader'], 'POST', "/translations/$tid/sections/{$s1->id}/finalise", expect: 403);
            $c->send('observer cannot finalise a translation', $this->observer, 'POST', "/translations/$tid/sections/{$s1->id}/finalise", expect: 403);
            $this->must(! $d['translation']->isFinal($s1->id), 'a refused finalise made the translation final');

            $who = $di % 2 === 0 ? $d['leader'] : $d['examiner'];
            $c->send("{$d['code']} marks section 1 final", $who, 'POST', "/translations/$tid/sections/{$s1->id}/finalise", expect: 302);
            $this->must($d['translation']->isFinal($s1->id), "{$d['code']} section 1 is not final");

            foreach ([$d['leader'], $d['examiner'], $this->host] as $user) {
                $c->send("{$user->name} cannot edit a final translation", $user, 'PUT', "/translation/{$qt->id}", ['content' => 'late edit'], expect: 403);
            }
            $this->c->livewire("{$d['code']} cannot add a row to a final section", $d['leader'], TranslationQuestionList::class, ['translation' => $d['translation'], 'section' => $s1], fn ($t) => $t->call('createTranslation', $q1->id), expect: 403);
            $this->c->livewire("{$d['code']} cannot delete a row of a final section", $d['leader'], TranslationQuestionList::class, ['translation' => $d['translation'], 'section' => $s1], fn ($t) => $t->call('deleteTranslation', $q1->id), expect: 403);
            $c->send("{$d['code']} cannot ask AI on a final translation", $d['leader'], 'POST', "/translation/ai/{$qt->id}", expect: 302);
            $this->must(session('error') !== null && str_contains(session('error'), 'final'), 'AI on a final translation was not refused');
            $c->send("{$d['code']} examiner cannot reopen", $d['examiner'], 'POST', "/translations/$tid/sections/{$s1->id}/reopen", expect: 403);
            $c->send("{$other['code']} leader cannot reopen {$d['code']}", $other['leader'], 'POST', "/translations/$tid/sections/{$s1->id}/reopen", expect: 403);
            $this->must($qt->fresh()->content === $before && $d['translation']->isFinal($s1->id), "{$d['code']} final translation changed despite refusals");

            if ($this->sectionCount > 1) {
                $s2 = $this->sections[2];
                $qt2 = QuestionTranslation::where('translation_id', $tid)->where('question_id', $this->questions[2][1]->id)->firstOrFail();
                $c->send("{$d['code']} still edits a draft section", $d['leader'], 'PUT', "/translation/{$qt2->id}", $this->translationBody($qt2, $qt2->content), expect: 302);
            }

            $r = $c->send("{$d['code']} downloads the final section pdf", $d['examiner'], 'GET', "/downloads/translations/$tid/sections/{$s1->id}");
            $this->must(str_contains((string) $r->headers->get('content-disposition'), '-final.pdf'), 'the final section pdf is not marked final');
            if ($this->sectionCount > 1) {
                $r = $c->send("{$d['code']} downloads a draft section pdf", $d['examiner'], 'GET', "/downloads/translations/$tid/sections/{$this->sections[2]->id}");
                $this->must(! str_contains((string) $r->headers->get('content-disposition'), '-final'), 'a draft section pdf is marked final');
            }
            $this->must(QuestionTranslation::where('translation_id', $tid)->whereHas('question', fn ($q) => $q->where('section_id', $s1->id))->whereNull('file_path')->doesntExist(), "{$d['code']} final section has a question without its final pdf");
        }

        $html = $this->c->send('host sees which delegations finalised', $this->host, 'GET', '/dashboard')->getContent();
        $this->must(substr_count($html, 'data-final="1"') === $this->countries, 'the dashboard does not show every delegation with one final section');
        $c->send('leader does not see the finalisation table', $this->delegations[0]['leader'], 'GET', '/dashboard');

        $first = $this->delegations[0];
        $tid = $first['translation']->id;
        $c->send('leader reopens section 1', $first['leader'], 'POST', "/translations/$tid/sections/{$s1->id}/reopen", expect: 302);
        $qt = QuestionTranslation::where('translation_id', $tid)->where('question_id', $q1->id)->firstOrFail();
        $this->must(! $first['translation']->isFinal($s1->id) && $qt->fresh()->file_path === null, 'reopening left the translation final or its final pdf');
        $c->send('examiner edits after the leader reopened', $first['examiner'], 'PUT', "/translation/{$qt->id}", $this->translationBody($qt, $qt->content), expect: 302);
        $c->send('host reopens another delegation', $this->host, 'POST', '/translations/'.$this->delegations[1]['translation']->id."/sections/{$s1->id}/reopen", expect: 302);

        foreach ($this->delegations as $di => $d) {
            $c->send("{$d['code']} marks every section final", $d['leader'], 'POST', "/translations/{$d['translation']->id}/finalise", expect: 302);
            $this->must($d['translation']->fresh()->isFinalOlympiad(), "{$d['code']} is not final in every section");
        }
        $html = $this->c->send('host sees every delegation fully final', $this->host, 'GET', '/dashboard')->getContent();
        $this->must(substr_count($html, '(final)') === $this->countries, 'the dashboard does not mark every delegation final');
    }

    public function submissions(): void
    {
        $c = $this->c;
        foreach ($this->delegations as $d) {
            foreach ($d['students'] as $si => $student) {
                foreach ($this->sections as $k => $section) {
                    if ($si === 0 && $k === 1) {
                        continue;
                    }
                    $file = UploadedFile::fake()->createWithContent("{$student->serialNo}-$k.pdf", SheetFiles::pdf("answers of {$student->serialNo}"));
                    $c->send("admin uploads {$student->serialNo} section $k", $this->admin, 'POST', '/submissions/store', ['student_id' => $student->id, 'section_id' => $section->id, 'file' => $file], expect: 302);
                }
            }
        }

        $photos = fn () => [
            UploadedFile::fake()->createWithContent('page1.jpg', SheetFiles::jpeg(gps: true)),
            UploadedFile::fake()->createWithContent('page2.png', SheetFiles::png()),
            UploadedFile::fake()->createWithContent('page3.jpg', SheetFiles::jpeg(orientation: 6)),
        ];
        foreach ($this->delegations as $di => $d) {
            $own = $d['students'][0];
            $foreign = $this->delegations[($di + 1) % $this->countries]['students'][0];
            $upload = fn (string $step, ?User $user, Student $student, array $payload, int $expect = 302) => $c->send($step, $user, 'POST', '/submissions/store', ['student_id' => $student->id, 'section_id' => $this->sections[1]->id] + $payload, expect: $expect, allowErrors: true);

            $upload("examiner {$d['code']} cannot upload for another delegation", $d['examiner'], $foreign, ['files' => $photos()], 403);
            $upload("observer cannot upload for {$d['code']}", $this->observer, $own, ['files' => $photos()], 403);
            $upload("examiner {$d['code']} uploads a spoofed file", $d['examiner'], $own, ['files' => [UploadedFile::fake()->createWithContent('scan.jpg', '<html><script>alert(1)</script></html>')]]);
            $this->must(session('errors') !== null && session('errors')->any(), "{$d['code']} spoofed upload was not rejected");
            $upload("examiner {$d['code']} uploads photos of {$own->serialNo}'s sheet", $d['examiner'], $own, ['files' => $photos()]);
        }
        $sheetCount = $this->countries * $this->studentsPer * $this->sectionCount;
        $this->must(Submission::count() === $sheetCount, 'submission count '.Submission::count()." != $sheetCount");
        $this->must(Submission::where('pages', 3)->count() === $this->countries, 'photo sets were not stored as three-page sheets');

        foreach ($this->delegations as $d) {
            $mine = $d['students'][1];
            $c->send("examiner {$d['code']} replaces {$mine->serialNo}'s sheet", $d['examiner'], 'POST', '/submissions/store', ['student_id' => $mine->id, 'section_id' => $this->sections[2]->id, 'file' => UploadedFile::fake()->createWithContent('second.pdf', SheetFiles::pdf('second try'))], expect: 302);
            $this->must(Submission::where(['student_id' => $mine->id, 'section_id' => $this->sections[2]->id])->count() === 2, "{$d['code']} replacing a sheet did not keep the old version");
        }

        $c->send('leader cannot upload another country\'s sheet', $this->delegations[0]['leader'], 'POST', '/submissions/store', ['student_id' => $this->delegations[1]['students'][0]->id, 'section_id' => $this->sections[1]->id, 'file' => UploadedFile::fake()->createWithContent('x.pdf', SheetFiles::pdf())], expect: 403);
        $c->send('observer cannot delete a submission', $this->observer, 'DELETE', '/submissions/'.Submission::first()->id, expect: 403);

        foreach ($this->delegations as $di => $d) {
            $own = Submission::whereIn('student_id', collect($d['students'])->pluck('id'))->first();
            $foreign = Submission::whereNotIn('student_id', collect($d['students'])->pluck('id'))->first();
            $r = $c->send("examiner {$d['code']} downloads an own submission", $d['examiner'], 'GET', "/submissions/{$own->id}/download");
            $this->must($r->headers->get('X-Content-Type-Options') === 'nosniff' && str_contains((string) $r->headers->get('Content-Disposition'), 'attachment'), 'a download is not an attachment with nosniff');
            $c->send("{$d['code']} cannot download another country's submission", $d['examiner'], 'GET', "/submissions/{$foreign->id}/download", expect: 403);
        }
        $c->send('host lists submissions', $this->host, 'GET', '/submissions');

        foreach ($this->delegations as $di => $d) {
            $mine = $d['students'][1];
            $old = Submission::where(['student_id' => $mine->id, 'section_id' => $this->sections[2]->id])->orderBy('id')->first();
            $foreignOld = Submission::where(['student_id' => $this->delegations[($di + 1) % $this->countries]['students'][1]->id, 'section_id' => $this->sections[2]->id])->orderBy('id')->first();
            $list = $c->send("examiner {$d['code']} opens the versions of {$mine->serialNo}", $d['examiner'], 'GET', "/submissions/{$old->id}/versions")->getContent();
            $newest = Submission::where(['student_id' => $mine->id, 'section_id' => $this->sections[2]->id])->latest('id')->first();
            $this->must(str_contains($list, "/submissions/{$old->id}/download") && str_contains($list, "/submissions/{$newest->id}/download") && $old->id !== $newest->id, "{$d['code']} versions list does not link both versions");
            $r = $c->send("examiner {$d['code']} downloads the old version", $d['examiner'], 'GET', "/submissions/{$old->id}/download");
            $this->must(str_contains((string) $r->headers->get('Content-Disposition'), 'v1.pdf'), "{$d['code']} old version download is not named as version 1");
            $c->send("{$d['code']} cannot open another country's versions", $d['examiner'], 'GET', "/submissions/{$foreignOld->id}/versions", expect: 403);
            $c->send("{$d['code']} cannot download another country's old version", $d['examiner'], 'GET', "/submissions/{$foreignOld->id}/download", expect: 403);
        }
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
        // A global read-only grant is not membership: marks stay with the delegation and the organisers until release.
        $c->send('observer cannot read a delegation\'s marks (global read-only)', $this->observer, 'GET', "/moderation/{$this->delegations[0]['model']->id}/{$s1->id}", expect: 403);
        $this->must($snapshot() === $before, 'a refused grading request changed marks');
    }

    /**
     * Optional: an examiner has one sheet read by the AI (fake transport; the sheet is the photo set an examiner uploaded, rendered by poppler),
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
        $submission = Submission::where(['student_id' => $student->id, 'section_id' => $section->id])->latest('id')->firstOrFail();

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
        $this->must(count($transport->calls) === 1 && count($transport->calls[0]['images']) === 3, 'the uploaded photo set was not sent as three page images');
        $this->must($snapshot() === $before, 'reading a sheet changed marks before the examiner submitted');

        $reviewUrl = "/moderation/{$d['model']->id}/{$section->id}/readings/{$reading->id}";
        $c->send("examiner {$d['code']} reviews the reading", $d['examiner'], 'GET', $reviewUrl, expect: 200);
        $c->send("{$other['code']} cannot see {$d['code']}'s reading", $other['examiner'], 'GET', "/moderation/{$other['model']->id}/{$section->id}/readings/{$reading->id}", expect: 403);

        $suggested = collect($reading->parsed)->pluck('suggested_mark', 'question_id');
        $this->must((float) $suggested[$first->id] === 5.0, 'the suggestion was not clamped to max marks');
        $marks = $suggested->all();
        $marks[$questions[1]->id] = 1.5;
        $c->send("examiner {$d['code']} adjusts one mark and submits", $d['examiner'], 'POST', "/moderation/{$d['model']->id}/{$section->id}/save", ['students' => [$student->id], 'reading_id' => $reading->id, 'marks' => [$student->id => $marks]], expect: 302);
        $sources = AuditEvent::where('action', 'marks.update')->latest('id')->limit(count($marks))->get()->pluck('after.source');
        $this->must($sources->contains('ai-confirmed') && $sources->contains('ai-edited'), 'the AI-kept and the examiner-changed mark are not told apart');
        foreach ($marks as $qid => $value) {
            $this->expectedMarks[$student->id][$qid] = (float) $value;
        }
        $this->must(AnswerReading::count() === 1, 'answer reading audit rows: '.AnswerReading::count());
    }

    /**
     * The review step on section 2 of every delegation: submit, a reviewer sends it back with a reason, resubmit,
     * the reviewer approves, the host moderates, then unlocks so the later phases see it open again.
     * A reviewer may read but not grade, and only its own delegation's reviewer may act.
     */
    public function review(): void
    {
        $c = $this->c;
        $section = $this->sections[2];
        $question = $this->questions[2][1];

        foreach ($this->delegations as $di => $d) {
            $did = $d['model']->id;
            $other = $this->delegations[($di + 1) % $this->countries];
            $url = fn (string $action) => "/moderation/$did/{$section->id}/$action";
            $state = fn () => MarkModeration::stateOf($did, $section->id);

            $c->send("{$d['code']} examiner submits section 2", $d['examiner'], 'POST', $url('submit'), expect: 302);
            $c->send("{$d['code']} reviewer reads the submitted marks", $d['reviewer'], 'GET', "/moderation/$did/{$section->id}");
            $c->send("{$d['code']} reviewer cannot grade", $d['reviewer'], 'POST', $url('save'), ['students' => [$d['students'][0]->id], 'marks' => [$d['students'][0]->id => [$question->id => 1]]], expect: 403);
            $c->send("{$d['code']} reviewer cannot submit", $d['reviewer'], 'POST', $url('submit'), expect: 403);
            $c->send("{$d['code']} reviewer cannot moderate", $d['reviewer'], 'POST', $url('moderate'), expect: 403);
            $c->send("{$d['code']} examiner cannot approve", $d['examiner'], 'POST', $url('approve'), expect: 403);
            $c->send("{$other['code']} reviewer cannot approve {$d['code']}", $other['reviewer'], 'POST', $url('approve'), expect: 403);
            $c->send("{$other['code']} reviewer cannot read {$d['code']} marks", $other['reviewer'], 'GET', "/moderation/$did/{$section->id}", expect: 403);
            $c->send("host cannot moderate unapproved {$d['code']} marks", $this->host, 'POST', $url('moderate'), expect: 302);
            $this->must(session('error') !== null && $state() === 'submitted', "{$d['code']} unapproved marks were moderated");

            $c->send("{$d['code']} reviewer sends back without a reason", $d['reviewer'], 'POST', $url('send-back'), [], expect: 302, allowErrors: true);
            $this->must($state() === 'submitted', "{$d['code']} marks were sent back without a reason");
            $c->send("{$d['code']} reviewer sends back with a reason", $d['reviewer'], 'POST', $url('send-back'), ['reason' => 'question 1 looks too low'], expect: 302);
            $this->must($state() === 'open', "{$d['code']} marks are not open after sending back");
            $page = $c->send("{$d['code']} examiner sees the reason", $d['examiner'], 'GET', "/moderation/$did/{$section->id}")->getContent();
            $this->must(str_contains($page, 'question 1 looks too low') && str_contains($page, 'Save Marks'), "{$d['code']} the send-back reason or the unlocked form is missing");

            $c->send("{$d['code']} examiner resubmits", $d['examiner'], 'POST', $url('submit'), expect: 302);
            $c->send("{$d['code']} reviewer approves", $d['reviewer'], 'POST', $url('approve'), expect: 302);
            $this->must(MarkModeration::reviewOf($did, $section->id)->review_status === 'approved', "{$d['code']} marks are not approved");
            $c->send("host moderates approved {$d['code']} marks", $this->host, 'POST', $url('moderate'), expect: 302);
            $this->must($state() === 'moderated', "{$d['code']} approved marks were not moderated");
            $c->send("host unlocks {$d['code']} section 2 again", $this->host, 'POST', $url('unlock'), ['reason' => 'review check done'], expect: 302);
            $this->must($state() === 'open', "{$d['code']} section 2 is not open again");
            $actions = AuditEvent::where('delegation_id', $did)->where('subject_id', (string) $section->id)->whereIn('action', ['moderation.review', 'moderation.state'])->orderBy('id')->get()->map(fn ($e) => $e->action.':'.($e->after['review'] ?? $e->after['state']))->all();
            $this->must($actions === ['moderation.state:submitted', 'moderation.review:sent_back', 'moderation.state:submitted', 'moderation.review:approved', 'moderation.state:moderated', 'moderation.state:open'], "{$d['code']} review audit is wrong: ".implode(', ', $actions));
        }
    }

    /**
     * Marks go open -> submitted -> moderated. Examiners are locked out from submission on, the host from moderation on,
     * until the host unlocks with a reason; tampered values and every refusal must leave the marks untouched.
     */
    public function markLocking(): void
    {
        $c = $this->c;
        $section = $this->sections[1];
        $capped = $this->questions[1][2] ?? $this->questions[1][1];
        $snapshot = fn () => Mark::orderBy('id')->get(['student_id', 'question_id', 'marks'])->toArray();

        $c->send('host caps a question at 10 marks', $this->host, 'PUT', "/questions/{$capped->id}/update-title", ['title' => $capped->title, 'max_marks' => 10], expect: 302);

        foreach ($this->delegations as $di => $d) {
            $did = $d['model']->id;
            $other = $this->delegations[($di + 1) % $this->countries];
            $student = $d['students'][0];
            $spare = $d['students'][count($d['students']) - 1];
            $save = fn (string $step, User $user, array $marks, int $expect = 302, ?int $studentId = null) => $c->send($step, $user, 'POST', "/moderation/$did/{$section->id}/save", ['students' => [$studentId ?? $student->id], 'marks' => [$studentId ?? $student->id => $marks]], expect: $expect, allowErrors: true);

            $before = $snapshot();
            foreach ([['above the maximum', 11], ['negative', -1], ['not a half point', 2.25], ['absurdly large', 100000]] as [$label, $value]) {
                $save("{$d['code']} examiner tampers: $label", $d['examiner'], [$capped->id => $value]);
                $this->must(session('errors') !== null && session('errors')->any(), "{$d['code']} tampered mark ($label) was not rejected");
            }
            $this->must($snapshot() === $before, "{$d['code']} tampered marks changed the database");
            $save("{$d['code']} examiner enters the maximum", $d['examiner'], [$capped->id => 10]);
            $this->expectedMarks[$student->id][$capped->id] = 10.0;
            $this->must(abs((float) Mark::where(['student_id' => $student->id, 'question_id' => $capped->id])->value('marks') - 10.0) < 0.001, 'the maximum mark was not stored');

            $c->send("{$other['code']} examiner cannot submit {$d['code']} marks", $other['examiner'], 'POST', "/moderation/$did/{$section->id}/submit", expect: 403);
            $c->send("{$d['code']} observer cannot submit marks", $this->observer, 'POST', "/moderation/$did/{$section->id}/submit", expect: 403);
            $c->send("{$d['code']} examiner cannot finalise before submitting", $d['examiner'], 'POST', "/moderation/$did/{$section->id}/moderate", expect: 403);
            $c->send("host cannot finalise {$d['code']} before submission", $this->host, 'POST', "/moderation/$did/{$section->id}/moderate", expect: 302);
            $this->must(session('error') !== null && MarkModeration::stateOf($did, $section->id) === 'open', 'finalising open marks was not refused');

            $c->send("{$d['code']} examiner submits section 1 for moderation", $d['examiner'], 'POST', "/moderation/$did/{$section->id}/submit", expect: 302);
            $this->must(MarkModeration::stateOf($did, $section->id) === 'submitted', 'marks are not submitted');

            $c->send("{$d['code']} examiner cannot upload a sheet to submitted marks", $d['examiner'], 'POST', '/submissions/store', ['student_id' => $student->id, 'section_id' => $section->id, 'file' => UploadedFile::fake()->createWithContent('late.pdf', SheetFiles::pdf('late'))], expect: 403);

            $before = $snapshot();
            $save("{$d['code']} examiner cannot change submitted marks", $d['examiner'], [$capped->id => 1], 403);
            $save("{$d['code']} leader cannot change submitted marks", $d['leader'], [$capped->id => 1], 403);
            $c->send("{$d['code']} examiner cannot read a sheet of locked marks", $d['examiner'], 'POST', "/moderation/$did/{$section->id}/read/".Submission::where(['student_id' => $student->id, 'section_id' => $section->id])->value('id'), expect: 302);
            $this->must(str_contains((string) session('error'), 'closed'), 'sheet reading of locked marks was not refused');
            $c->send("{$d['code']} examiner cannot unlock", $d['examiner'], 'POST', "/moderation/$did/{$section->id}/unlock", ['reason' => 'let me edit'], expect: 403);
            $this->must($snapshot() === $before, "{$d['code']} locked marks changed");

            $save("host adjusts a submitted mark of {$spare->serialNo}", $this->host, [$this->questions[1][1]->id => 0.5], 302, $spare->id);
            $this->expectedMarks[$spare->id][$this->questions[1][1]->id] = 0.5;

            $c->send("{$d['code']} leader cannot finalise", $d['leader'], 'POST', "/moderation/$did/{$section->id}/moderate", expect: 403);
            $c->send("{$d['code']} reviewer approves section 1", $d['reviewer'], 'POST', "/moderation/$did/{$section->id}/approve", expect: 302);
            $c->send("host finalises {$d['code']} section 1", $this->host, 'POST', "/moderation/$did/{$section->id}/moderate", expect: 302);
            $this->must(MarkModeration::stateOf($did, $section->id) === 'moderated', 'marks are not moderated');

            $before = $snapshot();
            $save("{$d['code']} examiner cannot change moderated marks", $d['examiner'], [$capped->id => 1], 403);
            $save('host cannot change moderated marks either', $this->host, [$capped->id => 1], 403);
            $upload = ['student_id' => $student->id, 'section_id' => $section->id, 'file' => UploadedFile::fake()->createWithContent('late.pdf', SheetFiles::pdf('late'))];
            $c->send("{$d['code']} examiner cannot upload a sheet to moderated marks", $d['examiner'], 'POST', '/submissions/store', $upload, expect: 403);
            $c->send('host cannot upload a sheet to moderated marks either', $this->host, 'POST', '/submissions/store', $upload, expect: 403);
            $c->send("{$d['code']} examiner cannot resubmit", $d['examiner'], 'POST', "/moderation/$did/{$section->id}/submit", expect: 302);
            $this->must(session('error') !== null && $snapshot() === $before, 'resubmitting moderated marks was not refused');
            $page = $c->send("{$d['code']} examiner sees the lock", $d['examiner'], 'GET', "/moderation/$did/{$section->id}")->getContent();
            $this->must(str_contains($page, 'Status: Moderated') && ! str_contains($page, 'Save Marks'), 'the locked page still offers saving');

            $c->send("host unlocks {$d['code']} without a reason", $this->host, 'POST', "/moderation/$did/{$section->id}/unlock", [], expect: 302, allowErrors: true);
            $this->must(MarkModeration::stateOf($did, $section->id) === 'moderated', 'unlocking without a reason worked');
            $c->send("host unlocks {$d['code']} with a reason", $this->host, 'POST', "/moderation/$did/{$section->id}/unlock", ['reason' => 'a mark was misread'], expect: 302);
            $save("{$d['code']} examiner corrects after the unlock", $d['examiner'], [$capped->id => 9.5]);
            $this->expectedMarks[$student->id][$capped->id] = 9.5;
            $c->send("{$d['code']} examiner submits again", $d['examiner'], 'POST', "/moderation/$did/{$section->id}/submit", expect: 302);
            $c->send("{$d['code']} reviewer approves again", $d['reviewer'], 'POST', "/moderation/$did/{$section->id}/approve", expect: 302);
            $c->send("host finalises {$d['code']} again", $this->host, 'POST', "/moderation/$did/{$section->id}/moderate", expect: 302);

            $events = AuditEvent::where('action', 'moderation.state')->where('delegation_id', $did)->where('subject_id', (string) $section->id)->orderBy('id')->get();
            $this->must($events->map(fn ($e) => $e->after['state'])->all() === ['submitted', 'moderated', 'open', 'submitted', 'moderated'] && $events[2]->reason === 'a mark was misread', "{$d['code']} moderation audit is wrong");
        }
    }

    /**
     * Totals read back from the moderation pages, then the results page, CSV and PDF, must equal
     * the independent expectation, before and after publishing.
     */
    public function results(): array
    {
        if ($this->resultRows !== null) {
            return $this->resultRows;
        }
        $this->forceTie();
        $rows = $this->moderationTotals();
        $this->rankings();

        return $this->resultRows = $rows;
    }

    /** Two students of different delegations end on the same total, so the ranking has a tie. */
    private function forceTie(): void
    {
        $x = $this->delegations[0]['students'][0];
        $y = $this->delegations[1]['students'][0];
        $total = fn (Student $s) => array_sum($this->expectedMarks[$s->id]);
        $delta = $total($x) - $total($y);
        [$who, $by, $d] = $delta >= 0 ? [$y, $delta, $this->delegations[1]] : [$x, -$delta, $this->delegations[0]];
        $question = $this->questions[$this->sectionCount][1];
        $new = $this->expectedMarks[$who->id][$question->id] + $by;
        $this->c->send("host adjusts {$who->serialNo} to tie in the ranking", $this->host, 'POST', "/moderation/{$d['model']->id}/{$this->sections[$this->sectionCount]->id}/save", ['students' => [$who->id], 'marks' => [$who->id => [$question->id => $new]]], expect: 302);
        $this->expectedMarks[$who->id][$question->id] = $new;
        $this->must(abs($total($x) - $total($y)) < 0.001, 'the tie could not be set up');
    }

    /** @return array<string,array{rank:?int,total:float}> serial => competition rank and total over $questionsOf sections */
    private function expectedRanking(array $sectionKeys, ?array $onlyStudents = null): array
    {
        $totals = [];
        foreach ($this->delegations as $d) {
            foreach ($d['students'] as $student) {
                if ($onlyStudents !== null && ! in_array($student->id, $onlyStudents, true)) {
                    continue;
                }
                $totals[$student->serialNo] = array_sum(array_map(
                    fn ($k) => array_sum(array_map(fn ($q) => $this->expectedMarks[$student->id][$q->id], $this->questions[$k])),
                    $sectionKeys,
                ));
            }
        }
        $out = [];
        foreach ($totals as $serial => $total) {
            $out[$serial] = ['total' => $total, 'rank' => 1 + count(array_filter($totals, fn ($t) => $t > $total + 0.001))];
        }

        return $out;
    }

    private function rankings(): void
    {
        $c = $this->c;
        $all = range(1, $this->sectionCount);
        $expected = $this->expectedRanking($all);
        $ranks = array_column($expected, 'rank');
        $this->must(count($ranks) !== count(array_unique($ranks)), 'the simulation produced no tie');

        $matches = function (string $what, array $shown, array $want) {
            $this->must(count($shown) === count($want), "$what lists ".count($shown).' students, expected '.count($want));
            foreach ($want as $serial => $e) {
                $this->must(isset($shown[$serial]) && abs($shown[$serial]['total'] - $e['total']) < 0.001 && $shown[$serial]['rank'] === $e['rank'], "$what: $serial shows ".json_encode($shown[$serial] ?? null).' expected '.json_encode($e));
            }
        };

        $hostPage = $this->parseBoard($c->send('host opens the results before publishing', $this->host, 'GET', '/results')->getContent());
        $matches('host results page', $hostPage, $expected);
        $hostCsv = $this->csvBoard($c->send('host exports the results csv', $this->host, 'GET', '/results/export.csv')->getContent());
        $matches('host results csv', $hostCsv, $expected);
        $xlsx = $c->send('host exports the results xlsx', $this->host, 'GET', '/results/export.xlsx')->getContent();
        $zip = new \ZipArchive;
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($tmp, $xlsx);
        $this->must($zip->open($tmp) === true, 'the results xlsx is not a valid zip');
        $sheetXml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($tmp);
        $this->must(substr_count($sheetXml, '<row ') === count($hostCsv) + 1, 'the results xlsx has '.substr_count($sheetXml, '<row ').' rows, expected '.(count($hostCsv) + 1));
        $pdf = $c->send('host exports the results pdf', $this->host, 'GET', '/results/export.pdf');
        $this->must(str_starts_with($pdf->getContent(), '%PDF'), 'the results export is not a pdf');

        foreach ($this->delegations as $di => $d) {
            $own = collect($d['students'])->pluck('id')->all();
            $other = $this->delegations[($di + 1) % $this->countries];
            $provisional = $this->expectedRanking([1], $own);
            $matches("{$d['code']} leader provisional page", $this->parseBoard($c->send("leader {$d['code']} opens the results before publishing", $d['leader'], 'GET', '/results')->getContent()), $provisional);
            $csv = $c->send("leader {$d['code']} exports the csv before publishing", $d['leader'], 'GET', '/results/export.csv')->getContent();
            $matches("{$d['code']} leader provisional csv", $this->csvBoard($csv), $provisional);
            $this->must(! str_contains($csv, $other['students'][0]->serialNo), "{$d['code']} csv leaks {$other['code']} before publishing");
            $c->send("leader {$d['code']} exports the pdf before publishing", $d['leader'], 'GET', '/results/export.pdf');
            $c->send("{$d['code']} leader cannot filter to {$other['code']} before publishing", $d['leader'], 'GET', '/results?delegation='.$other['model']->id, expect: 403);
            $c->send("{$d['code']} leader cannot export {$other['code']} before publishing", $d['leader'], 'GET', '/results/export.csv?delegation='.$other['model']->id, expect: 403);
            $c->send("{$d['code']} leader cannot sort its way to {$other['code']}", $d['leader'], 'GET', '/results?sort=total&dir=desc&section='.$this->sections[1]->id.'&delegation='.$d['model']->id);
            $c->send("{$d['code']} examiner cannot publish", $d['examiner'], 'POST', '/results/publish', expect: 403);
            $c->send("{$d['code']} leader cannot change medals", $d['leader'], 'POST', '/results/medals', ['gold' => 10, 'silver' => 10, 'bronze' => 10], expect: 403);
        }
        $c->send('observer cannot publish', $this->observer, 'POST', '/results/publish', expect: 403);
        $nothing = $this->parseBoard($c->send('observer opens the results before publishing', $this->observer, 'GET', '/results')->getContent());
        $this->must($nothing === [], 'a read-only observer sees students before publishing');

        $this->profileNames(false);
        $c->send('host cannot publish with unmoderated sections and no reason', $this->host, 'POST', '/results/publish', expect: 302);
        $this->must(session('error') !== null && ! ResultsPublication::isPublished(), 'publishing with open sections was not refused');
        $c->send('host publishes with an override reason', $this->host, 'POST', '/results/publish', ['reason' => 'simulation: sections 2 and 3 are provisional'], expect: 302);
        $event = AuditEvent::where('action', ResultsPublication::PUBLISH)->latest('id')->first();
        $this->must(ResultsPublication::isPublished() && $event->after['pending_pairs'] === $this->countries * ($this->sectionCount - 1) && $event->actor_id === $this->host->id, 'the publish audit row is wrong');

        $this->profileNames(true);
        foreach ($this->delegations as $d) {
            $page = $this->parseBoard($c->send("leader {$d['code']} opens the published results", $d['leader'], 'GET', '/results')->getContent());
            $matches("{$d['code']} leader published page", $page, $expected);
            $csv = $c->send("leader {$d['code']} exports the published csv", $d['leader'], 'GET', '/results/export.csv')->getContent();
            $this->must($csv === $c->send("host exports the published csv for {$d['code']}", $this->host, 'GET', '/results/export.csv')->getContent(), "{$d['code']} published csv differs from the host's");
        }
        $matches('observer published page', $this->parseBoard($c->send('observer opens the published results', $this->observer, 'GET', '/results')->getContent()), $expected);
        $c->send('observer cannot unpublish', $this->observer, 'POST', '/results/unpublish', ['reason' => 'nope'], expect: 403);

        $c->send('host saves medal rules', $this->host, 'POST', '/results/medals', ['enabled' => 1, 'gold' => 10, 'silver' => 20, 'bronze' => 30, 'honourable_mention' => 1], expect: 302);
        $count = count($expected);
        $goldUpTo = (int) floor($count * 0.10 + 0.5);
        $csv = $this->csvBoard($c->send('host exports the csv with medals', $this->host, 'GET', '/results/export.csv')->getContent(), 'Medal');
        foreach ($expected as $serial => $e) {
            $this->must(($csv[$serial]['medal'] === 'gold') === ($e['rank'] <= $goldUpTo && $e['total'] > 0), "$serial medal {$csv[$serial]['medal']} does not match rank {$e['rank']} with gold up to $goldUpTo");
        }

        $c->send('host unpublishes without a reason', $this->host, 'POST', '/results/unpublish', expect: 302, allowErrors: true);
        $this->must(ResultsPublication::isPublished(), 'unpublishing without a reason worked');
        $c->send('host unpublishes with a reason', $this->host, 'POST', '/results/unpublish', ['reason' => 'simulation check'], expect: 302);
        $lead = $this->delegations[0];
        $again = $this->parseBoard($c->send('leader sees only its own students again', $lead['leader'], 'GET', '/results')->getContent());
        $this->must(count($again) === count($lead['students']), 'unpublishing did not hide the other delegations');
        $c->send('host publishes again', $this->host, 'POST', '/results/publish', ['reason' => 'simulation: final state'], expect: 302);
        $this->must(AuditEvent::whereIn('action', [ResultsPublication::PUBLISH, ResultsPublication::UNPUBLISH])->count() === 3, 'the publication history is incomplete');
    }

    /** The audit trail holds every key step, never a password, and a leader sees only their own delegation's rows. */
    public function auditTrail(): void
    {
        $c = $this->c;
        $count = fn (string $action) => AuditEvent::where('action', $action)->count();

        $this->must($count('delegation.create') === $this->countries, 'delegation creation is not audited once per delegation');
        $this->must($count('user.create') >= 2 * $this->countries && $count('grant.add') >= 1, 'user creation or the observer grant is not audited');
        $this->must($count('translation.finalise') >= $this->countries && $count('translation.reopen') >= 2, 'translation finalise or reopen is not audited');
        $this->must($count('results.medals') >= 1 && $count('results.publish') === 2 && $count('results.unpublish') === 1, 'results publication or medals are not audited');
        $this->must($count('moderation.state') >= $this->countries * 5, 'moderation moves are not audited');

        $marked = AuditEvent::where('action', 'marks.update')->get()->groupBy('subject_id');
        $this->must($marked->count() === Mark::count(), 'marks without an audit row: '.(Mark::count() - $marked->count()));
        foreach (Mark::all() as $mark) {
            $last = $marked[(string) $mark->id]->sortBy('id')->last();
            $this->must(abs($last->after['marks'] - (float) $mark->marks) < 0.001, "the last audit row of mark {$mark->id} differs from the stored mark");
        }
        if ($this->ocr) {
            $sources = AuditEvent::where('action', 'marks.update')->get()->pluck('after.source')->unique();
            $this->must($sources->contains('hand') && $sources->contains('ai-confirmed'), 'hand-entered and AI-confirmed marks are not told apart');
        }

        $this->must(! str_contains(json_encode(AuditEvent::all()->toArray()), self::PASSWORD), 'a password reached the audit trail');
        $this->must(! str_contains(json_encode(AuditEvent::all()->toArray()), 'password1'), 'a submitted password reached the audit trail');

        $c->send('host opens the audit trail', $this->host, 'GET', '/admin/audit', expect: 200);
        $c->send('admin cannot open the audit trail', $this->admin, 'GET', '/admin/audit', expect: 403);
        $c->send('observer cannot open the audit trail', $this->observer, 'GET', '/admin/audit', expect: 403);
        foreach ($this->delegations as $d) {
            $c->send("{$d['code']} leader cannot open the host audit trail", $d['leader'], 'GET', '/admin/audit', expect: 403);
            $c->send("{$d['code']} examiner cannot open the delegation audit trail", $d['examiner'], 'GET', '/audit/mine', expect: 403);
            $page = $c->send("{$d['code']} leader opens its audit trail", $d['leader'], 'GET', '/audit/mine', expect: 200)->getContent();
            $this->must(str_contains($page, 'marks.update'), "{$d['code']} leader sees no mark events");
            foreach ($this->delegations as $other) {
                if ($other['code'] !== $d['code']) {
                    $this->must(! str_contains($page, '<td class="px-3 py-2">'.$other['code'].'</td>'), "{$d['code']} leader sees {$other['code']} events");
                    $c->send("{$d['code']} leader filters for {$other['code']}", $d['leader'], 'GET', '/audit/mine?delegation='.$other['model']->id, expect: 302, allowErrors: true);
                    $this->must(session('errors') !== null, "{$d['code']} leader could filter for {$other['code']}");
                }
            }
        }
    }

    /** A leader switches to French and sees French nav text; the host overrides one string and it shows; then both are put back. */
    public function localization(): void
    {
        $c = $this->c;
        $lead = $this->delegations[0]['leader'];

        $this->must(! str_contains($c->send('leader opens the dashboard in English', $lead, 'GET', '/dashboard', expect: 200)->getContent(), 'Tableau de bord'), 'French shows before it is chosen');
        $c->send('leader refuses an unknown language', $lead, 'POST', '/locale', ['locale' => 'xx'], expect: 422);
        $c->send('leader switches to French', $lead, 'POST', '/locale', ['locale' => 'fr'], expect: 302);
        $this->must($lead->fresh()->locale === 'fr', 'the chosen language was not saved on the account');

        $page = $c->send('leader opens the dashboard in French', $lead, 'GET', '/dashboard', expect: 200)->getContent();
        $this->must(str_contains($page, '<html lang="fr"') && str_contains($page, 'Tableau de bord') && str_contains($page, 'Résultats'), 'the page does not render the French nav text');
        $c->send('leader cannot open the text editor', $lead, 'GET', '/admin/translations', expect: 403);

        $c->send('host overrides one French string', $this->host, 'POST', '/admin/translations', ['locale' => 'fr', 'key' => 'nav.results', 'value' => 'Palmares simule'], expect: 302);
        $this->must(str_contains($c->send('leader sees the override', $lead, 'GET', '/dashboard', expect: 200)->getContent(), 'Palmares simule'), 'the host override does not show');
        $c->send('host rejects HTML in a text', $this->host, 'POST', '/admin/translations', ['locale' => 'fr', 'key' => 'nav.results', 'value' => '<b>x</b>'], expect: 302, allowErrors: true);
        $this->must(UiTranslation::where('key', 'nav.results')->value('value') === 'Palmares simule', 'an HTML value replaced the stored text');

        $c->send('host clears the override', $this->host, 'POST', '/admin/translations', ['locale' => 'fr', 'key' => 'nav.results', 'value' => ''], expect: 302);
        $c->send('leader goes back to English', $lead, 'POST', '/locale', ['locale' => 'en'], expect: 302);
        $this->must(! str_contains($c->send('leader sees English again', $lead, 'GET', '/dashboard', expect: 200)->getContent(), 'Palmares simule'), 'the override outlived its removal');
    }

    /** @return array<string,array{rank:?int,total:float}> */
    private function parseBoard(string $html): array
    {
        preg_match_all('/<tr data-student="([^"]*)">(.*?)<\/tr>/s', $html, $rows, PREG_SET_ORDER);
        $out = [];
        foreach ($rows as [, $serial, $row]) {
            preg_match('/<td[^>]*data-rank[^>]*>(.*?)<\/td>/s', $row, $rank);
            preg_match('/<td[^>]*data-total[^>]*>(.*?)<\/td>/s', $row, $total);
            $out[html_entity_decode($serial)] = ['rank' => trim($rank[1] ?? '') === '' ? null : (int) $rank[1], 'total' => (float) trim($total[1] ?? '')];
        }

        return $out;
    }

    /** @return array<string,array{rank:?int,total:float,medal:string}> */
    private function csvBoard(string $csv, ?string $medalColumn = null): array
    {
        $lines = array_map('str_getcsv', array_filter(explode("\n", substr($csv, 3))));
        $header = array_shift($lines);
        $totalAt = array_search('Total', $header, true);
        $medalAt = array_search('Medal', $header, true);
        $out = [];
        foreach ($lines as $line) {
            $out[$line[2]] = ['rank' => $line[0] === '' ? null : (int) $line[0], 'total' => (float) $line[$totalAt], 'medal' => $line[$medalAt]];
        }

        return $out;
    }

    private function moderationTotals(): array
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
            'Uploaded PDFs are stored as received (only photos are stripped of metadata); the malware scan is optional and off by default.',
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
            $this->ballots[$option->poll_id][$this->delegationOf($user)] = $option->id;
            $this->tally();
        } else {
            $this->must($error !== null && str_contains(strtolower($error), $expectError), "$step: expected a refusal containing '$expectError', got ".var_export($error, true));
        }
    }

    private function delegationOf(User $user): int
    {
        foreach ($this->delegations as $d) {
            if (in_array($user->id, [$d['leader']?->id, $d['examiner']?->id], true)) {
                return $d['model']->id;
            }
        }
        throw new SimulationFailure("{$user->name} belongs to no delegation");
    }

    private function tally(): void
    {
        $this->expectedVotes = [];
        foreach ($this->ballots as $byDelegation) {
            foreach ($byDelegation as $optionId) {
                $this->expectedVotes[$optionId] = ($this->expectedVotes[$optionId] ?? 0) + 1;
            }
        }
    }

    private function ai(array $replies): void
    {
        $this->c->app->instance(AiClient::class, new FakeAiClient($replies));
        // The scenario clicks through a day's AI requests within seconds; the per-minute caps have their own tests.
        foreach (array_keys((array) config('ai.limits')) as $feature) {
            config(["ai.limits.$feature.per_minute" => 1000]);
        }
    }

    private function must(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new SimulationFailure($message);
        }
    }
}

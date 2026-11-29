<?php

namespace Database\Seeders\Demo;

use App\Enums\Role;
use App\Models\Addition;
use App\Models\Comment;
use App\Models\Delegation;
use App\Models\FrontPageTranslation;
use App\Models\Mark;
use App\Models\MarkModeration;
use App\Models\Option;
use App\Models\Poll;
use App\Models\Question;
use App\Models\QuestionTranslation;
use App\Models\Section;
use App\Models\SectionFrontPage;
use App\Models\Student;
use App\Models\Translation;
use App\Models\User;
use App\Models\Vote;
use App\Support\QuestionPdf;
use App\Support\TranslationPdf;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Hash;

/**
 * The rich sample olympiad: original multi-part problems in seven sections, front pages, translations into
 * French, Malay, Chinese and Spanish, marks, moderation states, comments and a closed poll. Idempotent:
 * every record is found by its natural key, so a second run changes nothing. On a database that already
 * holds the simulated tournament it replaces the generic "Section N" sections and "SN QM" questions in place.
 */
final class DemoContent
{
    private const FILES = ['mechanics', 'electromagnetism', 'thermodynamics', 'optics', 'number-theory', 'combinatorics', 'experimental'];

    /** tag => [country, translation language, content language key (null = none yet), app locale for the PDFs] */
    private const DELEGATIONS = [
        'MYS' => ['Malaysia', 'Malay', 'ms', 'ms'],
        'FRA' => ['France', 'French', 'fr', 'fr'],
        'JPN' => ['Japan', 'Japanese', null, 'en'],
        'CHN' => ['China', 'Chinese (Simplified)', 'zh', 'zh_CN'],
        'ESP' => ['Spain', 'Spanish', 'es', 'es'],
    ];

    /** Translations finalised per delegation tag (section titles); the rest stay open on purpose. */
    private const FINAL = [
        'FRA' => ['Mechanics', 'Electromagnetism', 'Optics'],
        'CHN' => ['Mechanics', 'Optics'],
        'ESP' => ['Optics'],
        'MYS' => ['Mechanics'],
    ];

    /** Question title => [delegation tag, comment]. */
    private const COMMENTS = [
        'Rotating rod' => [['CHN', 'May we assume the rod is thin enough for its thickness to be ignored in part (a)?'], ['FRA', 'Please confirm that the axis is smooth, so that no friction torque acts.']],
        'Block, spring and dry friction' => [['MYS', 'In part (c), should the block that stops exactly at |x| = d be counted as completing that half-cycle?'], ['ESP', 'The statement says static and kinetic coefficients are equal. Is that intended for all three cases?']],
        'Charged ring' => [['FRA', 'Is the particle in part (c) free to move off the axis, or constrained to it?']],
        'Newton’s law of cooling' => [['JPN', 'Is the room temperature of 20 °C exact, or does it carry an uncertainty?']],
        'Digit sums' => [['CHN', 'In (b), does "positive integers n" include numbers with leading zeros in some notation? We assume not.']],
        'Lattice paths' => [['ESP', 'Part (c): are paths allowed to touch the line through (3, 3) elsewhere? We read the question as avoiding only that point.']],
        'The pendulum and g' => [['MYS', 'Should the bob radius be added to the thread length? Please state the length reference.']],
    ];

    /** Section title => moderation plan [tag => [state, review status|null, reason|null]]. */
    private const MODERATION = [
        'Mechanics' => ['*' => ['moderated', 'approved', null]],
        'Electromagnetism' => [
            'MYS' => ['submitted', 'approved', null], 'FRA' => ['submitted', 'approved', null],
            'JPN' => ['submitted', null, null], 'CHN' => ['open', 'sent_back', 'Question 3 part (b) has two marks too many; please check the sum.'],
        ],
        'Thermodynamics' => ['ESP' => ['submitted', null, null]],
        'Number Theory' => ['MYS' => ['submitted', 'approved', null], 'FRA' => ['submitted', null, null]],
    ];

    /** @var array<string, array{delegation: Delegation, translation: Translation, lang: ?string, locale: string}> */
    private array $teams = [];

    private ?User $host = null;

    /** @var array<string, int> */
    private array $stats = ['sections' => 0, 'questions' => 0, 'front_pages' => 0, 'translations' => 0, 'front_page_translations' => 0, 'master_pdfs' => 0, 'translation_pdfs' => 0];

    public function __construct(private readonly bool $pdfs = false) {}

    /** @return array<string, int> */
    public function run(): array
    {
        $this->host = User::where('email', 'host@demo.test')->first() ?? User::where('role_id', (string) Role::Host->value)->first();
        $this->additions();
        $this->delegations();
        $sections = $this->sections();
        $this->translations($sections);
        $this->finalise($sections);
        $this->marks($sections);
        $this->moderation($sections);
        $this->comments();
        $this->poll();
        if ($this->pdfs) {
            $this->pdfs($sections);
        }

        return $this->stats;
    }

    /** The simulated tournament saves placeholder texts ("{{run}}", "Page footer"); those are replaced, a host's own are kept. */
    private function additions(): void
    {
        $texts = [
            'header' => ['<p><strong>Demo International Olympiad 2027</strong></p><p>Theory and practical examinations</p>', '{{run}}'],
            'footer' => ['<p>Demo International Olympiad 2027 &middot; Original problems written for this demonstration</p>', 'Page footer'],
        ];
        foreach ($texts as $type => [$content, $placeholder]) {
            $addition = Addition::firstOrCreate(['type' => $type], ['content' => $content]);
            if (str_contains($addition->content, $placeholder)) {
                $addition->update(['content' => $content]);
            }
        }
    }

    private function delegations(): void
    {
        $password = Hash::make('password');
        foreach (self::DELEGATIONS as $tag => [$name, $language, $key, $locale]) {
            $delegation = Delegation::where('tag', $tag)->orderBy('id')->first();
            if (! $delegation) {
                $delegation = Delegation::create(['name' => $name, 'tag' => $tag]);
                $slug = strtolower($tag);
                foreach ([['Leader', Role::Leader, 'leader'], ['Examiner', Role::Examiner, 'examiner']] as [$label, $role, $prefix]) {
                    User::firstOrCreate(['email' => "$prefix.$slug@demo.test"], ['name' => "$name $label", 'password' => $password, 'role_id' => $role->value, 'team' => $name]);
                }
                foreach (range(1, 3) as $n) {
                    Student::factory()->create(['delegation_id' => $delegation->id, 'serialNo' => "$tag-$n"]);
                }
            }
            $translation = Translation::firstOrCreate(['delegation_id' => $delegation->id, 'language' => $language]);
            $this->teams[$tag] = ['delegation' => $delegation, 'translation' => $translation, 'lang' => $key, 'locale' => $locale];
        }
    }

    /** @return list<array{spec: array<string, mixed>, section: Section, questions: list<Question>}> */
    private function sections(): array
    {
        $specs = array_map(fn ($f) => require __DIR__.'/Data/'.$f.'.php', self::FILES);

        $generic = Section::whereNull('owner_delegation_id')->orderBy('id')->get()
            ->filter(fn (Section $s) => preg_match('/^Section \d+ /', $s->title) === 1)->values();

        $out = [];
        foreach ($specs as $spec) {
            $ownerId = $spec['owner'] ? $this->teams[$spec['owner']]['delegation']->id : null;
            $section = Section::where('title', $spec['title'])->first()
                ?? ($ownerId === null ? $generic->shift() : null)
                ?? new Section;
            $section->fill(['title' => $spec['title'], 'description' => $spec['description'], 'owner_delegation_id' => $ownerId]);
            $section->forceFill(['is_shared' => $spec['shared']])->save();
            $this->stats['sections']++;

            $genericQuestions = Question::where('section_id', $section->id)->orderBy('id')->get()
                ->filter(fn (Question $q) => preg_match('/^S\d+ Q\d+$/', $q->title) === 1)->values();

            $questions = [];
            foreach ($spec['questions'] as $q) {
                $question = Question::where('section_id', $section->id)->where('title', $q['title'])->first()
                    ?? $genericQuestions->shift()
                    ?? new Question(['section_id' => $section->id]);
                $max = array_sum($q['marks']);
                $question->fill(['section_id' => $section->id, 'title' => $q['title'], 'description' => "$max points", 'content' => DemoHtml::question($q, 'en'), 'max_marks' => $max])->save();
                $questions[] = $question;
                $this->stats['questions']++;
            }

            foreach (DemoHtml::frontPages($spec, 'en') as $i => $page) {
                SectionFrontPage::updateOrCreate(['section_id' => $section->id, 'position' => $i + 1], ['title' => $page['title'], 'content' => $page['content']]);
                $this->stats['front_pages']++;
            }

            $out[] = ['spec' => $spec, 'section' => $section, 'questions' => $questions];
        }

        return $out;
    }

    /** @param list<array{spec: array<string, mixed>, section: Section, questions: list<Question>}> $sections */
    private function translations(array $sections): void
    {
        foreach ($this->teams as $tag => $team) {
            $key = $team['lang'];
            foreach ($sections as $entry) {
                $unfinished = $key === null || ($tag === 'ESP' && $entry['spec']['title'] === 'Experimental: measurement and uncertainty');
                foreach ($entry['questions'] as $i => $question) {
                    $q = $entry['spec']['questions'][$i];
                    $partial = $tag === 'MYS' && $entry['spec']['title'] === 'Optics' && $i === 2;
                    $content = $unfinished ? '' : DemoHtml::question($q, $key, $partial);
                    QuestionTranslation::updateOrCreate(['question_id' => $question->id, 'translation_id' => $team['translation']->id], ['content' => $content]);
                    $this->stats['translations']++;
                }
                if (! $unfinished) {
                    foreach (DemoHtml::frontPages($entry['spec'], $key) as $p => $page) {
                        $front = SectionFrontPage::where('section_id', $entry['section']->id)->where('position', $p + 1)->firstOrFail();
                        FrontPageTranslation::updateOrCreate(['translation_id' => $team['translation']->id, 'front_page_id' => $front->id], ['title' => $page['title'], 'content' => $page['content']]);
                        $this->stats['front_page_translations']++;
                    }
                }
            }
        }

        // The simulated tournament's English translations hold placeholder text; give existing rows the master text.
        foreach (Translation::where('language', 'like', 'English%')->get() as $translation) {
            foreach ($sections as $entry) {
                foreach ($entry['questions'] as $question) {
                    QuestionTranslation::where('translation_id', $translation->id)->where('question_id', $question->id)->update(['content' => $question->content]);
                }
            }
        }
    }

    /** @param list<array{spec: array<string, mixed>, section: Section, questions: list<Question>}> $sections */
    private function finalise(array $sections): void
    {
        if (! $this->host) {
            return;
        }
        foreach (self::FINAL as $tag => $titles) {
            $translation = $this->teams[$tag]['translation'];
            if ($translation->finalisations()->exists()) {
                continue;
            }
            foreach ($sections as $entry) {
                if (in_array($entry['spec']['title'], $titles, true)) {
                    $translation->finalise($entry['section']->id, $this->host);
                }
            }
        }
    }

    /** @param list<array{spec: array<string, mixed>, section: Section, questions: list<Question>}> $sections */
    private function marks(array $sections): void
    {
        $students = Student::pluck('id');
        foreach ($sections as $entry) {
            if ($entry['section']->owner_delegation_id !== null) {
                continue;
            }
            foreach ($entry['questions'] as $question) {
                $have = Mark::where('question_id', $question->id)->pluck('student_id')->all();
                foreach ($students->diff($have) as $studentId) {
                    $fraction = 0.25 + 0.7 * ((crc32("$studentId-$question->id") % 100) / 100);
                    Mark::create(['student_id' => $studentId, 'question_id' => $question->id, 'marks' => min((float) $question->max_marks, round($question->max_marks * $fraction * 2) / 2)]);
                }
            }
        }
    }

    /** @param list<array{spec: array<string, mixed>, section: Section, questions: list<Question>}> $sections */
    private function moderation(array $sections): void
    {
        foreach ($sections as $entry) {
            $plan = self::MODERATION[$entry['spec']['title']] ?? null;
            if ($plan === null || MarkModeration::where('section_id', $entry['section']->id)->exists()) {
                continue;
            }
            foreach ($this->teams as $tag => $team) {
                [$state, $review, $reason] = $plan[$tag] ?? $plan['*'] ?? [null, null, null];
                if ($state === null || ! Student::where('delegation_id', $team['delegation']->id)->exists()) {
                    continue;
                }
                MarkModeration::create([
                    'delegation_id' => $team['delegation']->id, 'section_id' => $entry['section']->id, 'state' => $state,
                    'changed_by' => $this->host?->id, 'changed_at' => now(), 'review_status' => $review,
                    'reviewed_by' => $review ? $this->host?->id : null, 'review_reason' => $reason, 'reviewed_at' => $review ? now() : null,
                ]);
            }
        }
    }

    private function comments(): void
    {
        foreach (self::COMMENTS as $title => $items) {
            $question = Question::where('title', $title)->first();
            if (! $question || $question->comments()->exists()) {
                continue;
            }
            foreach ($items as [$tag, $text]) {
                $user = User::where('email', 'leader.'.strtolower($tag).'@demo.test')->first() ?? $this->host;
                if ($user) {
                    Comment::create(['user_id' => $user->id, 'question_id' => $question->id, 'content' => $text]);
                }
            }
        }
    }

    private function poll(): void
    {
        $title = 'Count a block that stops exactly at the turning point as a completed half-cycle?';
        if (! $this->host || Poll::where('title', $title)->exists()) {
            return;
        }
        $poll = Poll::create(['user_id' => $this->host->id, 'title' => $title, 'description' => 'Clarification for "Block, spring and dry friction", part (c). Closed after the leaders meeting.', 'state' => 'closed', 'end_time' => now()->subDay()]);
        $yes = Option::create(['poll_id' => $poll->id, 'name' => 'Yes, count it']);
        $no = Option::create(['poll_id' => $poll->id, 'name' => 'No, do not count it']);
        foreach (['MYS' => $yes, 'FRA' => $yes, 'CHN' => $yes, 'ESP' => $no] as $tag => $option) {
            $leader = User::where('email', 'leader.'.strtolower($tag).'@demo.test')->first();
            if ($leader) {
                Vote::create(['poll_id' => $poll->id, 'option_id' => $option->id, 'delegation_id' => $this->teams[$tag]['delegation']->id, 'user_id' => $leader->id]);
            }
        }
    }

    /** @param list<array{spec: array<string, mixed>, section: Section, questions: list<Question>}> $sections */
    private function pdfs(array $sections): void
    {
        // dompdf keeps every font and page it builds; with the CJK font a hundred renders outgrow the default 128 MB.
        ini_set('memory_limit', '1G');
        $original = App::getLocale();
        try {
            foreach ($sections as $entry) {
                foreach ($entry['questions'] as $question) {
                    QuestionPdf::render($question);
                    $this->stats['master_pdfs']++;
                    foreach ($this->teams as $team) {
                        $row = QuestionTranslation::where('question_id', $question->id)->where('translation_id', $team['translation']->id)->first();
                        if ($row && $row->content !== null && $row->content !== '') {
                            App::setLocale($team['locale']);
                            TranslationPdf::render($row);
                            $this->stats['translation_pdfs']++;
                            gc_collect_cycles();
                        }
                    }
                    App::setLocale($original);
                }
            }
        } finally {
            App::setLocale($original);
        }
    }
}

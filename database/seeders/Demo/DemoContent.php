<?php

namespace Database\Seeders\Demo;

use App\Enums\Role;
use App\Models\Addition;
use App\Models\Comment;
use App\Models\Delegation;
use App\Models\FrontPageTranslation;
use App\Models\GlossaryTerm;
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
use App\Support\Demo\SampleLabel;
use App\Support\QuestionPdf;
use App\Support\TranslationPdf;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Hash;

/**
 * The rich sample olympiad: original multi-part problems in seven sections, front pages, translations into
 * French, Malay, Chinese, Japanese and Spanish, marks, moderation states, comments and a closed poll. Idempotent:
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
        'JPN' => ['Japan', 'Japanese', 'ja', 'en'],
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

    /** $label: olym:demo writes every title it seeds already labelled ([Sample]), so rows it takes over are labelled too. */
    public function __construct(private readonly bool $pdfs = false, private readonly bool $label = false) {}

    private function title(?string $plain, ?string $current): ?string
    {
        return $this->label ? SampleLabel::prefix($plain) : SampleLabel::keep($plain, $current);
    }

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
        $this->glossary();

        return $this->stats;
    }

    /** Site-wide physics terms for each language this seeder actually creates, so a second run changes nothing. */
    private function glossary(): void
    {
        $words = [
            'force' => ['fr' => 'force', 'ms' => 'daya', 'ja' => '力', 'zh' => '力', 'es' => 'fuerza'],
            'velocity' => ['fr' => 'vitesse', 'ms' => 'halaju', 'ja' => '速度', 'zh' => '速度', 'es' => 'velocidad'],
            'acceleration' => ['fr' => 'accélération', 'ms' => 'pecutan', 'ja' => '加速度', 'zh' => '加速度', 'es' => 'aceleración'],
            'energy' => ['fr' => 'énergie', 'ms' => 'tenaga', 'ja' => 'エネルギー', 'zh' => '能量', 'es' => 'energía'],
            'wavelength' => ['fr' => 'longueur d\'onde', 'ms' => 'panjang gelombang', 'ja' => '波長', 'zh' => '波长', 'es' => 'longitud de onda'],
            'momentum' => ['fr' => 'quantité de mouvement', 'ms' => 'momentum', 'ja' => '運動量', 'zh' => '动量', 'es' => 'momento lineal'],
        ];

        foreach ($this->teams as $team) {
            $key = $team['lang'];
            if ($key === null) {
                continue;
            }
            $language = $team['translation']->language;
            foreach ($words as $english => $translated) {
                $term = GlossaryTerm::query()
                    ->where('language', $language)
                    ->where('english_norm', mb_strtolower($english, 'UTF-8'))
                    ->whereNull('delegation_id')
                    ->first() ?? new GlossaryTerm(['language' => $language, 'delegation_id' => null]);
                $term->english_term = $english;
                $term->translated_term = $translated[$key];
                if (! $term->exists) {
                    $term->note = null;
                }
                $term->save();
            }
        }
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
        $ja = require __DIR__.'/Data/ja.php';
        $specs = array_map(function ($f) use ($ja) {
            $spec = require __DIR__.'/Data/'.$f.'.php';
            $spec['name']['ja'] = $ja['names'][$spec['title']];
            foreach ($spec['questions'] as &$q) {
                $q['tr']['ja'] = array_replace($q['tr']['en'], $ja['questions'][$q['title']]);
            }

            unset($q);

            return $spec;
        }, self::FILES);

        $generic = Section::whereNull('owner_delegation_id')->orderBy('id')->get()
            ->filter(fn (Section $s) => preg_match('/^Section \d+ /', $s->title) === 1)->values();

        $out = [];
        foreach ($specs as $spec) {
            $ownerId = $spec['owner'] ? $this->teams[$spec['owner']]['delegation']->id : null;
            $section = Section::whereIn('title', SampleLabel::titles($spec['title']))->first()
                ?? ($ownerId === null ? $generic->shift() : null)
                ?? new Section;
            $section->fill(['title' => $this->title($spec['title'], $section->title), 'description' => $spec['description'], 'owner_delegation_id' => $ownerId]);
            $section->forceFill(['is_shared' => $spec['shared']])->save();
            $this->stats['sections']++;

            $genericQuestions = Question::where('section_id', $section->id)->orderBy('id')->get()
                ->filter(fn (Question $q) => preg_match('/^S\d+ Q\d+$/', $q->title) === 1)->values();

            $questions = [];
            foreach ($spec['questions'] as $q) {
                $question = Question::where('section_id', $section->id)->whereIn('title', SampleLabel::titles($q['title']))->first()
                    ?? $genericQuestions->shift()
                    ?? new Question(['section_id' => $section->id]);
                $max = array_sum($q['marks']);
                $question->fill(['section_id' => $section->id, 'title' => $this->title($q['title'], $question->title), 'description' => "$max points", 'content' => DemoHtml::question($q, 'en'), 'max_marks' => $max])->save();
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
                    $currentTitle = QuestionTranslation::where(['question_id' => $question->id, 'translation_id' => $team['translation']->id])->value('title');
                    $title = $unfinished ? null : $this->title($q['tr'][$key]['t'], is_string($currentTitle) ? $currentTitle : null);
                    QuestionTranslation::updateOrCreate(['question_id' => $question->id, 'translation_id' => $team['translation']->id], [
                        'content' => $content,
                        'title' => $title,
                        'source_log_id' => QuestionTranslation::latestSourceLogId((int) $question->id),
                    ]);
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

        $this->replacePlaceholders($sections);
    }

    /**
     * The simulated tournament saves "<Language> text of 1.2" and the fake AI text as translations. Wherever one
     * survives (any delegation, finalised or not) it becomes the real seeded text of that language; an English
     * translation always holds the master text; another language without seeded text is left empty rather than showing a
     * placeholder. A stored PDF of a rewritten row is rendered again.
     *
     * @param  list<array{spec: array<string, mixed>, section: Section, questions: list<Question>}>  $sections
     */
    private function replacePlaceholders(array $sections): void
    {
        $byLanguage = collect($this->teams)->mapWithKeys(fn ($t) => [$t['translation']->language => $t]);
        $entries = [];
        foreach ($sections as $entry) {
            foreach ($entry['questions'] as $i => $question) {
                $entries[$question->id] = [$question, $entry['spec']['questions'][$i]];
            }
        }

        $rows = QuestionTranslation::whereIn('question_id', array_keys($entries))->with('translation')->get()
            ->filter(fn (QuestionTranslation $row) => preg_match('#^<p>(?:[^<]* text of \d+\.\d+|AI translated text)</p>$#', (string) $row->content) === 1
                || (str_starts_with($row->translation->language, 'English') && $row->content !== $entries[$row->question_id][0]->content));

        foreach ($rows as $row) {
            [$question, $q] = $entries[$row->question_id];
            $language = $row->translation->language;
            $key = $byLanguage[$language]['lang'] ?? null;
            if ($key !== null) {
                $content = DemoHtml::question($q, $key);
                $title = $this->title($q['tr'][$key]['t'], is_string($row->title) ? $row->title : null);
            } elseif (str_starts_with($language, 'English')) {
                $content = $question->content;
                $title = null;
            } else {
                $content = '';
                $title = null;
            }
            $row->update([
                'content' => $content,
                'title' => $title,
                'source_log_id' => QuestionTranslation::latestSourceLogId((int) $row->question_id),
            ]);
            if ($row->file_path && $content !== '') {
                $this->renderTranslation($row, $byLanguage[$language]['locale'] ?? 'en');
            }
        }
    }

    private function renderTranslation(QuestionTranslation $row, string $locale): void
    {
        $original = App::getLocale();
        try {
            App::setLocale($locale);
            TranslationPdf::render($row);
            $this->stats['translation_pdfs']++;
        } finally {
            App::setLocale($original);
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
            $question = Question::whereIn('title', SampleLabel::titles($title))->first();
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
        if (! $this->host || Poll::whereIn('title', SampleLabel::titles($title))->exists()) {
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
        $locales = collect($this->teams)->mapWithKeys(fn ($t) => [$t['translation']->id => $t['locale']]);
        try {
            foreach ($sections as $entry) {
                foreach ($entry['questions'] as $question) {
                    QuestionPdf::render($question);
                    $this->stats['master_pdfs']++;
                    foreach (QuestionTranslation::where('question_id', $question->id)->with('translation')->get() as $row) {
                        if ($row->content !== null && $row->content !== '') {
                            $this->renderTranslation($row, $locales[$row->translation_id] ?? 'en');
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

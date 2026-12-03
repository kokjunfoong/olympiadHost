<?php

namespace App\Support\Showcase;

use App\Models\Comment;
use App\Models\Delegation;
use App\Models\Mark;
use App\Models\MarkModeration;
use App\Models\Option;
use App\Models\Poll;
use App\Models\Question;
use App\Models\QuestionTranslation;
use App\Models\Section;
use App\Models\ShowcaseItem;
use App\Models\Student;
use App\Models\Submission;
use App\Models\Translation;
use App\Models\User;
use App\Models\Vote;
use App\Support\Demo\SampleLabel;
use App\Support\Simulation\SheetFiles;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Writes the example objects the Showcase page links to and marks them in
 * showcase_items. Each key is created only when nothing under it is left, so
 * running it again re-creates only what is missing.
 */
final class ShowcaseSetup
{
    public const POLL_END = '9999-12-31 23:59:59';

    /** Delegations kept free of seeded votes so their logins can vote live. */
    private const NO_SEEDED_VOTE = ['USA-10', 'USA-11'];

    /** @var list<string> */
    private array $created = [];

    public function __construct(private User $host) {}

    /** @return list<string> the keys that were (re)created */
    public static function ensure(User $host): array
    {
        return (new self($host))->run();
    }

    /** @return list<string> */
    public function run(): array
    {
        ShowcaseItem::prune();
        $this->poll();
        $question = $this->question();
        $this->translations($question);
        $this->comments($question);
        $this->readings($question);
        $this->moderation();

        return $this->created;
    }

    private function poll(): void
    {
        if (ShowcaseItem::target('poll')) {
            return;
        }
        $poll = Poll::create([
            'user_id' => $this->host->id,
            'title' => 'Showcase: which day should the excursion be?',
            'description' => 'An example poll that stays open, so a vote can always be shown.',
            'state' => 'live',
            'end_time' => Carbon::parse(self::POLL_END),
        ]);
        $options = collect(['Day 3', 'Day 4', 'Day 5'])->map(fn ($name) => Option::create(['poll_id' => $poll->id, 'name' => $name]));
        $voters = User::where('id', '!=', $this->host->id)->orderBy('id')->get();
        $voted = [];
        foreach (Delegation::orderBy('id')->get() as $i => $delegation) {
            if (count($voted) === 2 || in_array($delegation->code, self::NO_SEEDED_VOTE, true)) {
                continue;
            }
            $voter = $voters->first(fn (User $u) => $u->votingDelegationId() === $delegation->id);
            if ($voter) {
                Vote::create(['poll_id' => $poll->id, 'option_id' => $options[count($voted) % 2]->id, 'delegation_id' => $delegation->id, 'user_id' => $voter->id]);
                $voted[] = $delegation->id;
            }
        }
        $this->mark('poll', $poll);
    }

    private function question(): Question
    {
        if ($question = ShowcaseItem::target('question')) {
            return $question;
        }
        $section = $this->section('section', 'Showcase', 'Example problems opened from the Showcase page.');
        $question = Question::create([
            'section_id' => $section->id,
            'title' => 'Showcase: thin lens',
            'description' => '10 points',
            'content' => '<p>An object stands 30 cm in front of a thin converging lens of focal length 12 cm. Find the position and the magnification of the image.</p>',
            'max_marks' => 10,
        ]);
        $section->frontPages()->createMany([
            ['position' => 1, 'title' => 'Cover', 'content' => '<h2>Showcase Olympiad, Theory paper</h2><p>Time allowed: 3 hours.</p>'],
            ['position' => 2, 'title' => 'Rules', 'content' => '<ol><li>Write your student code on every sheet.</li><li>Calculators without memory are allowed.</li></ol>'],
        ]);
        $this->mark('question', $question);

        return $question;
    }

    private function translations(Question $question): void
    {
        $alive = ShowcaseItem::targets('translation')->filter(fn (QuestionTranslation $qt) => $qt->question_id === $question->id);
        if ($alive->isNotEmpty()) {
            return;
        }
        foreach (Translation::orderBy('id')->get() as $translation) {
            $qt = QuestionTranslation::firstOrCreate(['question_id' => $question->id, 'translation_id' => $translation->id], ['content' => '']);
            if (trim(strip_tags((string) $qt->content)) === '') {
                $qt->update([
                    'content' => "<p>[{$translation->language}] Draft: an object stands 30 cm in front of a thin lens...</p>",
                    'source_log_id' => QuestionTranslation::latestSourceLogId((int) $question->id),
                ]);
            }
            $this->mark('translation', $qt);
        }
    }

    private function comments(Question $question): void
    {
        $texts = [
            'Is the lens in air, or should we assume another medium?',
            'Please state whether the image distance should be signed.',
            'The word "magnification" may need a footnote in our language.',
            'Could the figure show which side the object is on?',
        ];
        $missing = count($texts) - $question->comments()->count();
        if ($missing <= 0) {
            return;
        }
        $authors = User::orderBy('id')->get()->filter(fn (User $u) => $u->id !== $this->host->id && $u->hasPermissionIn('comment'))->values();
        foreach (array_slice($texts, -$missing) as $i => $text) {
            Comment::create(['user_id' => ($authors[$i] ?? $this->host)->id, 'question_id' => $question->id, 'content' => $text]);
        }
        $this->created[] = 'comments';
    }

    private function readings(Question $question): void
    {
        $alive = ShowcaseItem::targets('reading')->filter(fn (Submission $s) => $s->section_id === $question->section_id);
        if ($alive->isNotEmpty()) {
            return;
        }
        $disk = config('submissions.disk');
        foreach (Delegation::orderBy('id')->get() as $delegation) {
            $student = Student::where('delegation_id', $delegation->id)->orderBy('id')->first();
            if (! $student) {
                continue;
            }
            $path = Str::random(40).'.pdf';
            Storage::disk($disk)->put($path, SheetFiles::pdf("Answer sheet {$student->serialNo}: 1/v = 1/12 - 1/30, v = 20 cm, m = -2/3"));
            $submission = Submission::create([
                'student_id' => $student->id, 'section_id' => $question->section_id,
                'file' => $path, 'disk' => $disk, 'pages' => 1, 'uploaded_by' => $this->host->id,
            ]);
            $this->mark('reading', $submission);
        }
    }

    private function moderation(): void
    {
        if (ShowcaseItem::targets('moderation')->isNotEmpty()) {
            return;
        }
        $section = $this->section('moderation_section', 'Showcase: moderation', 'Marks submitted by the delegations and waiting for the host.');
        $plain = 'Showcase: moderated problem';
        $question = Question::where('section_id', $section->id)->whereIn('title', SampleLabel::titles($plain))->first();
        if ($question === null) {
            $question = Question::create([
                'section_id' => $section->id, 'title' => $plain,
                'description' => '10 points', 'content' => '<p>A problem whose marks wait for moderation.</p>', 'max_marks' => 10,
            ]);
        }
        foreach (Delegation::orderBy('id')->get() as $di => $delegation) {
            $students = Student::where('delegation_id', $delegation->id)->orderBy('id')->get();
            if ($students->isEmpty()) {
                continue;
            }
            foreach ($students as $si => $student) {
                Mark::updateOrCreate(['student_id' => $student->id, 'question_id' => $question->id], ['marks' => (($si * 3 + $di * 2) % 10) + 0.5]);
            }
            MarkModeration::move($delegation->id, $section->id, [MarkModeration::OPEN, MarkModeration::SUBMITTED], MarkModeration::SUBMITTED, $this->host, 'Showcase example');
            $this->mark('moderation', MarkModeration::where(['delegation_id' => $delegation->id, 'section_id' => $section->id])->firstOrFail());
        }
    }

    private function section(string $key, string $title, string $description): Section
    {
        if ($section = ShowcaseItem::target($key)) {
            return $section;
        }
        $section = Section::create(['title' => $title, 'description' => $description]);
        $this->mark($key, $section);

        return $section;
    }

    private function mark(string $key, $model): void
    {
        ShowcaseItem::remember($key, $model);
        if (! in_array($key, $this->created, true)) {
            $this->created[] = $key;
        }
    }
}

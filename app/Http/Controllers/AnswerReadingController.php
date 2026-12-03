<?php

namespace App\Http\Controllers;

use App\Ai\AnswerReading\ReadingLimits;
use App\Ai\AnswerReading\ReadingParser;
use App\Ai\AnswerReading\ReadingPrompt;
use App\Ai\AnswerReading\SheetPages;
use App\Ai\AnswerReading\SheetRejected;
use App\Ai\AnswerReading\TempFiles;
use App\Ai\Contracts\AiClient;
use App\Ai\Exceptions\AiException;
use App\Ai\Exceptions\ModelNotApproved;
use App\Ai\FailureMessage;
use App\Ai\Limits\FeatureLimits;
use App\Ai\ModelAllowlist;
use App\Models\AnswerReading;
use App\Models\Delegation;
use App\Models\MarkModeration;
use App\Models\Question;
use App\Models\Section;
use App\Models\Submission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/** AI reading of a scanned answer sheet. It only suggests marks; the examiner submits them through saveMarks. */
class AnswerReadingController extends Controller
{
    public function __construct(private AiClient $ai, private ModelAllowlist $allowlist, private ReadingLimits $limits, private SheetPages $pages, private FeatureLimits $featureLimits) {}

    public function read(Request $request, int $delegationId, int $sectionId, int $submissionId)
    {
        // Poppler plus a retried AI call can outlast PHP's default 30 s; the limit is the sum of their timeouts.
        if (! app()->runningInConsole()) {
            set_time_limit(TempFiles::readTimeLimit());
        }
        $submission = $this->submissionOf($delegationId, $sectionId, $submissionId);
        $back = redirect()->route('moderation.show', [$delegationId, $sectionId]);
        if ($locked = $this->lockedFor($request->user(), $delegationId, $sectionId)) {
            return $back->with('error', $locked);
        }

        try {
            $choice = $this->allowlist->resolve(ReadingLimits::FEATURE, $request->input('choice'));
        } catch (ModelNotApproved $e) {
            return $back->with('error', $e->getMessage());
        }
        if (! $this->ai->available(ReadingLimits::FEATURE)) {
            return $back->with('error', __('moderation.answer_sheet_reading_is_not'));
        }
        $disk = Storage::disk($submission->disk);
        if (! $submission->file || ! $disk->exists($submission->file)) {
            return $back->with('error', __('moderation.the_answer_sheet_file_is'));
        }

        $questions = Question::where('section_id', $sectionId)->orderBy('created_at')->orderBy('id')->get();
        $audit = ['submission_id' => $submission->id, 'user_id' => $request->user()->id];

        // The caps are checked and the sheet rendered and read under the user's lock and a global slot,
        // so parallel requests cannot all pass the caps before the first cost is logged.
        $result = null;
        $error = null;
        $refusal = $this->featureLimits->guarded($request->user(), ReadingLimits::FEATURE, fn () => $this->limits->refusal($request->user()), function () use (&$result, &$error, $disk, $submission, $questions, $choice, $audit) {
            try {
                $images = $this->pages->images($disk->get($submission->file));
            } catch (SheetRejected $e) {
                $error = $e->getMessage();

                return;
            }
            try {
                $result = $this->ai->vision(ReadingLimits::FEATURE, ReadingPrompt::SYSTEM, ReadingPrompt::user($questions), $images, $choice);
            } catch (AiException $e) {
                AnswerReading::create($audit + ['status' => AnswerReading::FAILED, 'error' => FailureMessage::category($e)]);
                $error = FailureMessage::for($e).' '.__('moderation.no_marks_changed');
            }
        }, $this->ai->usesOwnKey(ReadingLimits::FEATURE, $choice));
        if ($refusal ?? $error) {
            return $back->with('error', $refusal ?? $error);
        }

        $audit += ['provider' => $result->provider, 'model' => $result->model, 'raw' => $result->text];
        try {
            $parsed = ReadingParser::parse($result->text, $questions);
        } catch (SheetRejected $e) {
            AnswerReading::create($audit + ['status' => AnswerReading::MALFORMED, 'error' => $e->getMessage()]);
            Log::warning('answer_reading: unusable AI reply', ['submission' => $submission->id, 'model' => $result->model, 'chars' => mb_strlen($result->text)]);

            return $back->with('error', $e->getMessage());
        }

        $reading = AnswerReading::create($audit + ['status' => AnswerReading::OK, 'parsed' => array_values($parsed)]);

        return redirect()->route('moderation.reading', [$delegationId, $sectionId, $reading->id]);
    }

    public function review(Request $request, int $delegationId, int $sectionId, int $readingId)
    {
        if ($locked = $this->lockedFor($request->user(), $delegationId, $sectionId)) {
            return redirect()->route('moderation.show', [$delegationId, $sectionId])->with('error', $locked);
        }

        $reading = AnswerReading::where('status', AnswerReading::OK)->findOrFail($readingId);
        $submission = $this->submissionOf($delegationId, $sectionId, $reading->submission_id);
        $questions = Question::where('section_id', $sectionId)->orderBy('created_at')->orderBy('id')->get();
        $suggestions = collect($reading->parsed)->keyBy('question_id');

        return view('moderation.reading', [
            'delegation' => Delegation::findOrFail($delegationId),
            'section' => Section::findOrFail($sectionId),
            'student' => $submission->student,
            'questions' => $questions,
            'suggestions' => $suggestions,
            'reading' => $reading,
        ]);
    }

    /** Reading only leads to saving marks, so it stops where saving would be refused. */
    private function lockedFor($user, int $delegationId, int $sectionId): ?string
    {
        $state = MarkModeration::stateOf($delegationId, $sectionId);

        return MarkModeration::allowsEdit($state, $user, $delegationId) ? null : __('moderation.sheet_reading_closed', ['state' => __('moderation.state_'.$state)]);
    }

    /** The submission must be of this section and of a student of this delegation (grade was checked on it). */
    private function submissionOf(int $delegationId, int $sectionId, int $submissionId): Submission
    {
        $submission = Submission::with('student')->findOrFail($submissionId);
        abort_unless((int) $submission->section_id === $sectionId && (int) $submission->student?->delegation_id === $delegationId, 403);

        return $submission;
    }
}

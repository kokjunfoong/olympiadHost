<?php

namespace App\Http\Controllers;

use App\Models\AnswerReading;
use App\Models\AuditEvent;
use App\Models\Delegation;
use App\Models\Mark;
use App\Models\MarkModeration;
use App\Models\Question;
use App\Models\Section;
use App\Models\Student;
use App\Models\Submission;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\Rule;

class ModerationController extends Controller
{

    public function index()
    {
        // Fetch all delegations
        $delegations = Delegation::all();

        // Pass delegations to the view
        return view('moderation.index', compact('delegations'));
    }

    public function showSections($delegationId)
    {
        // Fetch the delegation
        $delegation = Delegation::findOrFail($delegationId);

        // The official sections plus the ones this delegation wrote itself
        $sections = Section::forDelegation($delegation->id)->visibleTo(auth()->user())->get();

        // Pass delegation and sections to the view
        return view('moderation.sections', compact('delegation', 'sections'));
    }

    public function show($delegationId, $sectionId)
    {
        // Fetch the delegation
        $delegation = Delegation::findOrFail($delegationId);

        // Fetch the section
        $section = Section::findOrFail($sectionId);

        $questions = Question::where('section_id', $sectionId)
            ->orderBy('created_at', 'asc') // Ascending order for oldest first
            ->get();
        // Fetch all students in the delegation
        $students = Student::where('delegation_id', $delegationId)->get();
        $sheets = Submission::where('section_id', $sectionId)->whereIn('student_id', $students->pluck('id'))
            ->latest('id')->get()->unique('student_id')->keyBy('student_id');

        $marks = Mark::whereIn('student_id', $students->pluck('id'))->whereIn('question_id', $questions->pluck('id'))
            ->get()->mapWithKeys(fn ($m) => [$m->student_id.'.'.$m->question_id => $m->marks]);

        $state = MarkModeration::stateOf($delegationId, $sectionId);
        $canEdit = auth()->user()->can('grade', $delegation) && MarkModeration::allowsEdit($state, auth()->user(), $delegationId);
        $review = MarkModeration::reviewOf($delegationId, $sectionId);
        $events = AuditEvent::whereIn('action', ['moderation.state', 'moderation.review'])->where('delegation_id', $delegationId)->where('subject_id', (string) $sectionId)->latest('id')->limit(10)->get();

        return view('moderation.show', compact('delegation', 'section', 'students', 'questions', 'sheets', 'marks', 'state', 'canEdit', 'events', 'review'));
    }

    /** Marks come in half points: the grading sheets and the form step are 0.5. */
    public const MARK_STEP = 0.5;

    public function saveMarks(Request $request, $delegationId, $sectionId)
    {
        $validatedData = $request->validate([
            'students' => 'array',
            // Only this delegation's students: the grade check is on the URL's delegation.
            'students.*' => Rule::exists('students', 'id')->where('delegation_id', $delegationId),
            'marks' => 'array',
            'marks.*' => 'array',
            'marks.*.*' => 'numeric|nullable',
            'reading_id' => 'nullable|integer',
        ]);

        $students = $validatedData['students'] ?? [];

        if (empty($students)) {
            return redirect()->route('moderation.show', [$delegationId, $sectionId])
                ->with('error', __('moderation.no_students_selected'))->withInput();
        }

        $maxOf = Question::where('section_id', $sectionId)->pluck('max_marks', 'id');
        $errors = [];
        foreach ($students as $studentId) {
            foreach ($validatedData['marks'][$studentId] ?? [] as $questionId => $mark) {
                if (! $maxOf->has((int) $questionId)) {
                    return redirect()->back()->withErrors(['marks' => __('moderation.question_not_in_section', ['id' => $questionId])]);
                }
                if ($mark === null) {
                    continue;
                }
                $max = $maxOf[(int) $questionId];
                if ($max === null) {
                    $errors["marks.$studentId.$questionId"] = __('moderation.set_max_first');

                    continue;
                }
                if ($mark < 0 || $mark > $max || abs($mark / self::MARK_STEP - round($mark / self::MARK_STEP)) > 1e-9) {
                    $errors["marks.$studentId.$questionId"] = __('moderation.mark_out_of_range', ['mark' => $mark, 'max' => $max + 0]);
                }
            }
        }
        if ($errors) {
            return redirect()->back()->withErrors($errors)->withInput();
        }

        $user = $request->user();
        $reading = $this->readingFor($validatedData['reading_id'] ?? null, $sectionId, $students);
        DB::transaction(function () use ($delegationId, $sectionId, $user, $students, $validatedData, $reading) {
            $state = MarkModeration::lock($delegationId, $sectionId)->state;
            abort_unless(MarkModeration::allowsEdit($state, $user, $delegationId), 403, __('moderation.marks_cannot_change', ['state' => __('moderation.state_'.$state)]));
            if ($state === MarkModeration::SUBMITTED) {
                MarkModeration::where('delegation_id', $delegationId)->where('section_id', $sectionId)->update(['review_status' => null, 'review_reason' => null]);
            }

            foreach ($students as $studentId) {
                foreach ($validatedData['marks'][$studentId] ?? [] as $questionId => $marks) {
                    if ($marks !== null) {
                        $mark = Mark::firstOrNew(['student_id' => $studentId, 'question_id' => $questionId]);
                        $old = $mark->exists ? (float) $mark->marks : null;
                        $mark->marks = $marks;
                        $mark->save();
                        if ($old === null || abs($old - (float) $marks) > 1e-9) {
                            $ids = ['student_id' => (int) $studentId, 'question_id' => (int) $questionId];
                            Audit::record('marks.update', 'mark', $mark->id, (int) $delegationId,
                                $old === null ? null : $ids + ['marks' => $old],
                                $ids + ['marks' => (float) $marks, 'source' => $this->sourceOf($reading, (int) $studentId, (int) $questionId, (float) $marks)],
                                null, $user);
                        }
                    }
                }
            }
        });

        return redirect()->route('moderation.show', [$delegationId, $sectionId])
            ->with('success', __('moderation.marks_saved_successfully'));
    }

    /** The AI reading the form came from, only when it is a good one of this section and one of the saved students. */
    private function readingFor($readingId, $sectionId, array $students): ?AnswerReading
    {
        if (! $readingId) {
            return null;
        }
        $reading = AnswerReading::where('status', AnswerReading::OK)->with('submission')->find($readingId);

        return $reading && (int) $reading->submission?->section_id === (int) $sectionId
            && in_array((int) $reading->submission->student_id, array_map('intval', $students), true) ? $reading : null;
    }

    /** hand-entered, or the AI's suggestion kept (ai-confirmed) or changed by the examiner (ai-edited). */
    private function sourceOf(?AnswerReading $reading, int $studentId, int $questionId, float $mark): string
    {
        if (! $reading || (int) $reading->submission->student_id !== $studentId) {
            return 'hand';
        }
        $suggestion = collect($reading->parsed)->firstWhere('question_id', $questionId);
        if (! $suggestion || ! isset($suggestion['suggested_mark'])) {
            return 'hand';
        }

        return abs((float) $suggestion['suggested_mark'] - $mark) < 1e-9 ? 'ai-confirmed' : 'ai-edited';
    }

    public function submit(Request $request, $delegationId, $sectionId)
    {
        if (\App\Models\Question::where('section_id', $sectionId)->whereNull('max_marks')->exists()) {
            return redirect()->route('moderation.show', [$delegationId, $sectionId])->with('error', __('moderation.submit_needs_max'));
        }
        return $this->transition($delegationId, $sectionId, [MarkModeration::OPEN], MarkModeration::SUBMITTED, $request->user(), null, __('moderation.marks_submitted'));
    }

    public function approve(Request $request, $delegationId, $sectionId)
    {
        return $this->review($delegationId, $sectionId, true, $request->user(), null, __('moderation.marks_approved'));
    }

    public function sendBack(Request $request, $delegationId, $sectionId)
    {
        $reason = $request->validate(['reason' => 'required|string|min:3|max:250'])['reason'];

        return $this->review($delegationId, $sectionId, false, $request->user(), $reason, __('moderation.marks_sent_back'));
    }

    private function review($delegationId, $sectionId, bool $approve, $user, ?string $reason, string $success)
    {
        abort_unless(Section::whereKey($sectionId)->exists() && Delegation::whereKey($delegationId)->exists(), 404);
        $error = MarkModeration::review($delegationId, $sectionId, $approve, $user, $reason);

        return redirect()->route('moderation.show', [$delegationId, $sectionId])->with($error ? 'error' : 'success', $error ?? $success);
    }

    public function moderate(Request $request, $delegationId, $sectionId)
    {
        $row = MarkModeration::reviewOf($delegationId, $sectionId);
        if ($row?->state === MarkModeration::SUBMITTED && $row->review_status !== MarkModeration::APPROVED) {
            return redirect()->route('moderation.show', [$delegationId, $sectionId])->with('error', __('moderation.the_marks_must_be_approved'));
        }

        return $this->transition($delegationId, $sectionId, [MarkModeration::SUBMITTED], MarkModeration::MODERATED, $request->user(), null, __('moderation.marks_moderated'));
    }

    public function unlock(Request $request, $delegationId, $sectionId)
    {
        $reason = $request->validate(['reason' => 'required|string|min:3|max:250'])['reason'];

        return $this->transition($delegationId, $sectionId, [MarkModeration::SUBMITTED, MarkModeration::MODERATED], MarkModeration::OPEN, $request->user(), $reason, __('moderation.marks_unlocked'));
    }

    private function transition($delegationId, $sectionId, array $from, string $to, $user, ?string $reason, string $success)
    {
        abort_unless(Section::whereKey($sectionId)->exists() && Delegation::whereKey($delegationId)->exists(), 404);
        $error = MarkModeration::move($delegationId, $sectionId, $from, $to, $user, $reason);

        return redirect()->route('moderation.show', [$delegationId, $sectionId])->with($error ? 'error' : 'success', $error ?? $success);
    }
}

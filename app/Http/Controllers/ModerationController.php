<?php

namespace App\Http\Controllers;

use App\Models\Delegation;
use App\Models\Mark;
use App\Models\MarkModeration;
use App\Models\Question;
use App\Models\Section;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;

class ModerationController extends Controller
{
    private const MAX_UNCAPPED = 999.5;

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

        // Fetch sections related to the delegation
        $sections = Section::all();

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
        $sheets = \App\Models\Submission::where('section_id', $sectionId)->whereIn('student_id', $students->pluck('id'))
            ->latest('id')->get()->unique('student_id')->keyBy('student_id');

        $state = MarkModeration::stateOf($delegationId, $sectionId);
        $canEdit = auth()->user()->can('grade', $delegation) && MarkModeration::allowsEdit($state, auth()->user());
        $events = \App\Models\MarkModerationEvent::with('user')->where('delegation_id', $delegationId)->where('section_id', $sectionId)->latest('id')->limit(10)->get();

        return view('moderation.show', compact('delegation', 'section', 'students', 'questions', 'sheets', 'state', 'canEdit', 'events'));
    }

    /** Marks come in half points: the grading sheets and the form step are 0.5. */
    public const MARK_STEP = 0.5;

    public function saveMarks(Request $request, $delegationId, $sectionId)
    {
        $validatedData = $request->validate([
            'students' => 'array',
            // Only this delegation's students: the grade check is on the URL's delegation.
            'students.*' => \Illuminate\Validation\Rule::exists('students', 'id')->where('delegation_id', $delegationId),
            'marks' => 'array',
            'marks.*' => 'array',
            'marks.*.*' => 'numeric|nullable',
        ]);

        $students = $validatedData['students'] ?? [];

        if (empty($students)) {
            return redirect()->route('moderation.show', [$delegationId, $sectionId])
                ->with('error', 'No students selected.');
        }

        $maxOf = Question::where('section_id', $sectionId)->pluck('max_marks', 'id');
        $errors = [];
        foreach ($students as $studentId) {
            foreach ($validatedData['marks'][$studentId] ?? [] as $questionId => $mark) {
                if (! $maxOf->has((int) $questionId)) {
                    return redirect()->back()->withErrors(['marks' => "Question $questionId is not part of this section."]);
                }
                if ($mark === null) {
                    continue;
                }
                $max = $maxOf[(int) $questionId];
                if ($mark < 0 || $mark > ($max ?? self::MAX_UNCAPPED) || abs($mark / self::MARK_STEP - round($mark / self::MARK_STEP)) > 1e-9) {
                    $errors["marks.$studentId.$questionId"] = "Mark $mark for question $questionId must be a multiple of 0.5 from 0 to ".($max === null ? self::MAX_UNCAPPED : $max + 0).'.';
                }
            }
        }
        if ($errors) {
            return redirect()->back()->withErrors($errors)->withInput();
        }

        $user = $request->user();
        DB::transaction(function () use ($delegationId, $sectionId, $user, $students, $validatedData) {
            $state = MarkModeration::lock($delegationId, $sectionId)->state;
            abort_unless(MarkModeration::allowsEdit($state, $user), 403, "The marks of this section are $state and cannot be changed.");

            foreach ($students as $studentId) {
                foreach ($validatedData['marks'][$studentId] ?? [] as $questionId => $marks) {
                    if ($marks !== null) {
                        Mark::updateOrCreate(
                            ['student_id' => $studentId, 'question_id' => $questionId],
                            ['marks' => $marks],
                        );
                    }
                }
            }
        });

        return redirect()->route('moderation.show', [$delegationId, $sectionId])
            ->with('success', 'Marks saved successfully!');
    }

    public function submit(Request $request, $delegationId, $sectionId)
    {
        return $this->transition($delegationId, $sectionId, [MarkModeration::OPEN], MarkModeration::SUBMITTED, $request->user(), null, 'Marks submitted for moderation.');
    }

    public function moderate(Request $request, $delegationId, $sectionId)
    {
        $this->authorizeHost($request);
        return $this->transition($delegationId, $sectionId, [MarkModeration::SUBMITTED], MarkModeration::MODERATED, $request->user(), null, 'Marks moderated and locked.');
    }

    public function unlock(Request $request, $delegationId, $sectionId)
    {
        $this->authorizeHost($request);
        $reason = $request->validate(['reason' => 'required|string|min:3|max:250'])['reason'];

        return $this->transition($delegationId, $sectionId, [MarkModeration::SUBMITTED, MarkModeration::MODERATED], MarkModeration::OPEN, $request->user(), $reason, 'Marks unlocked.');
    }

    /** Locking and unlocking belong to the host side only: manage-exam granted globally. */
    private function authorizeHost(Request $request): void
    {
        abort_unless($request->user()->isGloballyGranted('manage-exam'), 403);
    }

    private function transition($delegationId, $sectionId, array $from, string $to, $user, ?string $reason, string $success)
    {
        abort_unless(Section::whereKey($sectionId)->exists() && Delegation::whereKey($delegationId)->exists(), 404);
        $error = MarkModeration::move($delegationId, $sectionId, $from, $to, $user, $reason);

        return redirect()->route('moderation.show', [$delegationId, $sectionId])->with($error ? 'error' : 'success', $error ?? $success);
    }
}

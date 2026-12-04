<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Question;
use App\Models\QuestionLog;
use App\Models\QuestionTranslation;
use App\Models\Section;
use App\Support\Audit;
use App\Support\QuestionVersion;
use App\Support\RichText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;

class QuestionsController extends Controller
{
    public const MAX_MARKS_RULES = ['required', 'numeric', 'gt:0', 'max:1000', 'multiple_of:0.5'];

    // Method to create question
    public function create($sectionId)
    {
        // Find the section by ID
        $section = Section::findOrFail($sectionId);

        // Pass the section ID to the view
        return view('questions.create', compact('section'));
    }

    public function store(Request $request)
    {
        // Validate the request data
        $validatedData = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'string',
            'section_id' => 'required|integer|exists:sections,id', // Ensure section_id exists in the sections table
            'max_marks' => self::MAX_MARKS_RULES,
        ]);
        // The section.author middleware checks this too; repeated here so the write never rests on one layer.
        abort_unless(Section::findOrFail($validatedData['section_id'])->canBeAuthoredBy($request->user()), 403, __('common.own_sections_only'));

        // Create the new question
        $question = Question::create([
            'title' => $validatedData['title'],
            'description' => $validatedData['description'], // Use validated description
            'section_id' => $validatedData['section_id'], // Use validated section_id
            'max_marks' => $validatedData['max_marks'],
        ]);

        QuestionLog::create([
            'user_id' => auth()->id(), // Get the current authenticated user's ID
            'question_id' => $question->id, // Set the question_id to the newly created question's ID
            'operation' => 'creation', // Indicate that this is a creation operation
            'original_content' => null, // There's no original content for a new question
            'updated_content' => $question->description ?: null, // The first entry shows the description as added
        ]);
        Audit::record('question.create', 'question', $question->id, Section::whereKey($question->section_id)->value('owner_delegation_id'), null, ['title' => $question->title, 'section_id' => (int) $question->section_id]);

        // Redirect back to the section's questions page with a success message
        return redirect()->route('sections.show', ['section' => $validatedData['section_id']])
            ->with('success', __('questions.question_created_successfully'));
    }

    public function destroy(Question $question)
    {
        // Delete associated comments
        Comment::where('question_id', $question->id)->delete();

        // Delete associated translations
        QuestionTranslation::where('question_id', $question->id)->delete();

        // Delete the question
        $question->delete();
        Audit::record('question.delete', 'question', $question->id, $question->section?->owner_delegation_id, ['title' => $question->title, 'section_id' => (int) $question->section_id]);

        QuestionLog::create([
            'user_id' => auth()->id(), // Get the current authenticated user's ID
            'question_id' => $question->id, // Set the question_id to the ID of the question being deleted
            'operation' => 'deletion', // Indicate that this is a deletion operation
            'original_content' => $question->content, // Store the original content of the question
            'updated_content' => null, // There's no updated content for a deletion
        ]);

        // Redirect back to the section's questions page with a success message
        return redirect()->back()->with('success', __('questions.question_deleted_successfully'));
    }

    public function editor(Question $question)
    {
        // Pass the question to the view
        $canAuthor = (bool) $question->section?->canBeAuthoredBy(auth()->user());

        return View::make('questions.editor', compact('question', 'canAuthor'));
    }

    public function updateTitle(Request $request, Question $question)
    {
        // Validate the request data
        $validatedData = $request->validate([
            'title' => 'required|string|max:255',
            'max_marks' => self::MAX_MARKS_RULES,
        ]);

        $before = ['title' => $question->title, 'max_marks' => $question->max_marks];
        $question->update([
            'title' => $validatedData['title'],
            'max_marks' => $validatedData['max_marks'],
        ]);
        Audit::record('question.update', 'question', $question->id, $question->section?->owner_delegation_id, $before, ['title' => $question->title, 'max_marks' => $question->max_marks]);
        if ($before['title'] !== $question->title) {
            QuestionLog::create([
                'user_id' => auth()->id(),
                'question_id' => $question->id,
                'operation' => 'title_update',
                'original_content' => $before['title'],
                'updated_content' => $question->title,
            ]);
        }

        // Redirect back to the editor page with a success message
        return redirect()->back()->with('success', __('questions.question_title_updated_successfully'));
    }

    public function saveContent(Request $request, $questionId)
    {
        // Retrieve the content from the request
        $content = RichText::clean((string) $request->input('content'));

        // Find the question by ID
        $question = Question::findOrFail($questionId);

        // Store the original content before updating
        $originalContent = $question->content;

        // A save that does not change the English is not a new version, so it must not flag translations.
        // Compared after cleaning, so content stored before cleaning existed does not count as changed.
        if (RichText::clean($originalContent) !== $content) {
            $question->update([
                'content' => $content,
            ]);

            QuestionLog::create([
                'user_id' => auth()->id(), // Get the current authenticated user's ID
                'question_id' => $question->id, // Set the question_id to the ID of the question being updated
                'operation' => 'update', // Indicate that this is an update operation
                'original_content' => $originalContent, // Store the original content of the question
                'updated_content' => $content, // Store the updated content of the question
            ]);
            Audit::record('question.update', 'question', $question->id, $question->section?->owner_delegation_id, null, ['content' => 'changed']);
        }

        return redirect()->back()->with('success', __('questions.content_updated_successfully'));
    }

    // show logs
    public function showLogs(Request $request, Question $question)
    {
        // Fetch logs related to the specified question
        $logs = QuestionLog::where('question_id', $question->id)->with('user')->latest('id')->get();

        return view('questions.log', [
            'logs' => $logs,
            'question' => $question,
            'sinceDiff' => $this->translationSinceDiff($request, $question),
        ]);
    }

    /**
     * One diff from the English at `?since=` to the question now.
     * A log that is not an update or title change of this question is ignored, so another question's id shows nothing of that question.
     *
     * @return array{since: int, then: array{title: string, content: string}, now: array{title: string, content: string}}|null
     */
    private function translationSinceDiff(Request $request, Question $question): ?array
    {
        $raw = $request->query('since');
        if (! is_string($raw) && ! is_int($raw)) {
            return null;
        }
        if (! ctype_digit((string) $raw)) {
            return null;
        }
        $since = (int) $raw;
        if ($since !== 0) {
            $log = QuestionLog::query()->find($since);
            if ($log === null || (int) $log->question_id !== (int) $question->id || ! in_array($log->operation, QuestionTranslation::SOURCE_OPERATIONS, true)) {
                return null;
            }
        }

        return [
            'since' => $since,
            'then' => QuestionVersion::at($question, $since),
            'now' => [
                'title' => (string) $question->title,
                'content' => (string) $question->content,
            ],
        ];
    }
}

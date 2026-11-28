<?php

namespace App\Http\Controllers;

use Exception;
use App\Models\Comment;
use App\Models\Section;
use App\Models\Question;
use Illuminate\Http\Request;
use App\Ai\Contracts\AiClient;
use App\Ai\Exceptions\AiException;
use App\Ai\Exceptions\ModelNotApproved;
use App\Ai\Limits\FeatureLimits;
use App\Ai\ModelAllowlist;
use App\Ai\Prompts;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;

class CommentsController extends Controller
{

    public function __construct(protected AiClient $ai, protected ModelAllowlist $allowlist, protected FeatureLimits $limits)
    {
    }

    public function categorize(Request $request, $questionId)
    {
            try {
                $choice = $this->allowlist->resolve('comment_grouping', $request->input('choice'));
            } catch (ModelNotApproved $e) {
                return redirect()->route('comment.show', ['question' => $questionId])->with('error', $e->getMessage());
            }

            // Fetch all comments related to the specific question
            $comments = Comment::where('question_id', $questionId)->get();

            // Extract the comment texts
            $commentTexts = $comments->pluck('content')->toArray();

            // Check if there are comments to process
            if (empty($commentTexts)) {
                return redirect()->route('comment.show', ['question' => $questionId])
                    ->with('error', 'No comments found for this question.');
            }

            if (! $this->ai->available('comment_grouping')) {
                return redirect()->route('comment.show', ['question' => $questionId])
                    ->with('error', 'AI comment grouping is not enabled.');
            }
            $user = $request->user();
            $summary = '';
            try {
                [$system, $prompt] = Prompts::commentGrouping($commentTexts);
                $refusal = $this->limits->guarded($user, 'comment_grouping', fn () => $this->limits->refusal($user, 'comment_grouping'), function () use (&$summary, $system, $prompt, $choice) {
                    $summary = $this->ai->text('comment_grouping', $system, $prompt, $choice)->text;
                });
            } catch (AiException) {
                return redirect()->route('comment.show', ['question' => $questionId])
                    ->with('error', 'The AI service is unavailable. Please try again later.');
            }
            if ($refusal) {
                return redirect()->route('comment.show', ['question' => $questionId])->with('error', $refusal);
            }

            // Parse the summary into categories
            return view('comments.categorize', [
                'questionId' => $questionId,
                'content' => $summary,  // Pass the full summary directly as content
            ]);
    }

    protected function parseSummary($summary)
    {
        // Your logic to parse the summary into categories
        // Example parsing logic:
        $categories = [];
        $lines = explode("\n\n", $summary);

        foreach ($lines as $line) {
            if (preg_match('/^(Category \d+):\n(.*)\nDescription: (.*)$/s', $line, $matches)) {
                $categories[$matches[1]] = [
                    'comments' => array_filter(array_map('trim', explode("\n", $matches[2]))),
                    'description' => trim($matches[3]),
                ];
            }
        }

        return $categories;
    }


    public function index()
    {
        $sections = Section::visibleTo(auth()->user())->get();
        return view('comments.sections', ['sections' => $sections]);
    }

    public function showQuestion(Section $section)
    {
        // Retrieve the comments for the specified section
        $questions = $section->questions()->orderBy('created_at', 'asc')->get();

        // You can customize the logic here as per your requirements

        return view('comments.questions', compact('section', 'questions'));
    }

    public function show(Question $question)
    {
        // Fetch comments for the specified question
        $comments = $question->comments;

        // Return the view with question and comments data
        return view('comments.show', compact('question', 'comments'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create($question_id)
    {
        // Pass the question_id to the view
        return view('comments.create', ['question_id' => $question_id]);
    }

    /**
     * Store a newly created resource in storage.
     */

    public function store(Request $request, Question $question)
    {
        // Validate the request data
        $validatedData = $request->validate([
            'content' => 'required|string',
        ]);

        // Create the comment
        $comment = new Comment();
        $comment->content = \App\Support\RichText::clean($validatedData['content']);
        $comment->question_id = $question->id;
        $comment->user_id = Auth::id(); // Get the authenticated user's ID

        // Save the comment
        $comment->save();
        $question_id = $question->id;

        // Redirect back to the question's page with a success message
        return view('comments.show', compact('question', 'question_id'));

    }

    /**
     * Display the specified resource.
     */

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }
}

<?php

namespace App\Http\Controllers;

use App\Ai\CommentGrouping\GroupingParser;
use App\Ai\Contracts\AiClient;
use App\Ai\Exceptions\AiException;
use App\Ai\Exceptions\ModelNotApproved;
use App\Ai\FailureMessage;
use App\Ai\Limits\FeatureLimits;
use App\Ai\ModelAllowlist;
use App\Ai\Prompts;
use App\Models\Comment;
use App\Models\CommentGrouping;
use App\Models\Question;
use App\Models\Section;
use App\Support\Audit;
use App\Support\RichText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CommentsController extends Controller
{
    public function __construct(protected AiClient $ai, protected ModelAllowlist $allowlist, protected FeatureLimits $limits) {}

    public function categorize(Request $request, $questionId)
    {
        $question = Question::findOrFail($questionId);
        $back = redirect()->route('comment.show', ['question' => $question->id]);

        try {
            $choice = $this->allowlist->resolve('comment_grouping', $request->input('choice'));
        } catch (ModelNotApproved $e) {
            return $back->with('error', $e->getMessage());
        }

        $comments = Comment::where('question_id', $question->id)->orderBy('id')->get();
        if ($comments->isEmpty()) {
            return $back->with('error', __('comments.no_comments_found_for_this'));
        }

        if (! $this->ai->available('comment_grouping')) {
            return $back->with('error', __('comments.ai_comment_grouping_is_not'));
        }
        $user = $request->user();
        $result = null;
        try {
            [$system, $prompt] = Prompts::commentGrouping($comments->pluck('content', 'id')->all());
            $refusal = $this->limits->guarded($user, 'comment_grouping', fn () => $this->limits->refusal($user, 'comment_grouping'), function () use (&$result, $system, $prompt, $choice) {
                $result = $this->ai->text('comment_grouping', $system, $prompt, $choice);
            }, $this->ai->usesOwnKey('comment_grouping', $choice));
        } catch (AiException $e) {
            return $back->with('error', FailureMessage::for($e));
        }
        if ($refusal) {
            return $back->with('error', $refusal);
        }

        $parsed = GroupingParser::parse($result->text, $comments->pluck('id')->all());
        if ($parsed === null) {
            $text = GroupingParser::text($result->text, GroupingParser::MAX_SUMMARY);
            if ($text === '') {
                return $back->with('error', __('comments.grouping_unreadable'));
            }
            $parsed = ['groups' => [['title' => __('comments.summary_of_comments'), 'summary' => $text, 'comment_ids' => []]], 'suggestion' => null];
        }

        DB::transaction(function () use ($question, $user, $result, $parsed, $comments) {
            $grouping = CommentGrouping::create([
                'question_id' => $question->id,
                'created_by' => $user->id,
                'provider' => mb_substr($result->provider, 0, 64),
                'model' => mb_substr($result->model, 0, 128),
                'groups' => $parsed['groups'],
                'suggestion' => $parsed['suggestion'],
                'comment_count' => $comments->count(),
            ]);
            Audit::record('ai.comment_grouping', 'question', $question->id, null,
                after: ['grouping' => $grouping->id, 'provider' => $grouping->provider, 'model' => $grouping->model, 'comments' => $grouping->comment_count, 'groups' => count($parsed['groups'])]);
        });

        return $back->with('success', __('comments.grouping_saved'));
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

    public function show(Request $request, Question $question)
    {
        $comments = $question->comments;
        $grouping = null;
        $history = collect();
        if ($request->user()->isGloballyGranted('manage-polls')) {
            $history = CommentGrouping::where('question_id', $question->id)->with('author')->latest('id')->limit(20)->get();
            $grouping = $request->filled('run')
                ? $history->firstWhere('id', (int) $request->query('run'))
                : $history->first();
        }

        return view('comments.show', compact('question', 'comments', 'grouping', 'history'));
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
        $comment = new Comment;
        $comment->content = RichText::clean($validatedData['content']);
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

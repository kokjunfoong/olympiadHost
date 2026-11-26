<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use App\Models\Poll;
use App\Models\Option;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class VotingController extends Controller
{
    public function index()
    {
        // Retrieve live, draft, and closed polls from the database
        $livePolls = Poll::where('state', 'live')->get();
        $draftPolls = Poll::where('state', 'draft')->get();
        $closedPolls = Poll::where('state', 'closed')->get();

        // Compare each live poll's end_time with the current time
        foreach ($livePolls as $poll) {
            if (Carbon::parse($poll->end_time)->isPast()) {
                // Update the poll's state to 'closed' if the end_time has passed
                $poll->update(['state' => 'closed']);
            }
        }

        // Pass the polls data to the view
        return view('voting.index', compact('livePolls', 'draftPolls', 'closedPolls'));
    }


    public function store(Request $request)
    {
        // Validate the request data
        $validatedData = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'required|string',
            'end_time' => 'required|integer|min:1',
            'state' => 'required|in:live,draft,closed',
            'options' => 'required|array', // Ensure options is an array
            'options.*' => 'required|string|max:255', // Ensure each option is a string
        ]);

        // Create the new poll
        $poll = Poll::create([
            'title' => $validatedData['title'],
            'description' => $validatedData['description'],
            'user_id' => Auth::id(),
            'end_time' => now()->addMinutes($validatedData['end_time']), // Calculate end time based on current time and provided minutes
            'state' => $validatedData['state'],
        ]);

        // Create and associate options with the new poll
        foreach ($validatedData['options'] as $optionName) {
            Option::create([
                'name' => $optionName,
                'poll_id' => $poll->id,
            ]);
        }

        // Redirect to the desired page after successful creation
        return redirect()->route('voting.index')->with('success', 'Poll created successfully.');
    }

    public function delete(Poll $poll)
    {
        // Perform any necessary authorization checks here

        // Delete options associated with the poll
        $poll->options()->delete();

        // Delete the poll
        $poll->delete();

        return redirect()->route('voting.index')->with('success', 'Poll(' . $poll->title . ') deleted successfully.');
    }

    public function create()
    {
        return view('voting.create');
    }
    public function manage(Poll $poll)
    {
        // Retrieve the poll data along with its associated options
        $poll->load('options');


        // Pass the poll data to the view
        return view('voting.manage', compact('poll'));
    }

    public function show(Poll $poll)
    {
        $poll->load('options'); // Eager load options with their votes

        $poll->load('options.votes'); // Eager load options with their votes
        return view('voting.show', compact('poll'));
    }

    public function vote($optionId)
    {
        return $this->changeVote($optionId, function (Option $option, int $userId, $pollOptions) {
            // One vote per user per poll: switching options means unvoting first.
            $alreadyVoted = $pollOptions->contains(fn (Option $o) => $o->hasVoted($userId));
            if ($alreadyVoted) {
                return 'You have already voted in this poll!';
            }

            $option->voter_id = implode(',', [...$option->voterIds(), $userId]);
            $option->save();

            return null;
        }, 'Your vote has been recorded!');
    }

    public function unvote($optionId)
    {
        return $this->changeVote($optionId, function (Option $option, int $userId) {
            if (!$option->hasVoted($userId)) {
                return 'You have not voted yet!';
            }

            $option->voter_id = implode(',', array_diff($option->voterIds(), [$userId]));
            $option->save();

            return null;
        }, 'Your vote has been removed!');
    }

    /**
     * Runs a vote change inside a transaction with the poll's options locked, so two
     * requests cannot overwrite each other's edit of the comma-separated voter list.
     * The callback returns an error message, or null on success.
     */
    private function changeVote($optionId, callable $change, string $success)
    {
        $error = DB::transaction(function () use ($optionId, $change) {
            $option = Option::find($optionId);
            if (!$option) {
                return 'Option not found!';
            }

            // Note: polls.options is a legacy text column that shadows the options()
            // relation as a property, so the poll's options are queried directly.
            $pollOptions = Option::where('poll_id', $option->poll_id)->lockForUpdate()->get();
            $option = $pollOptions->firstWhere('id', $option->id);

            if (!$option->poll->isOpen()) {
                return 'This poll is not open for voting.';
            }

            return $change($option, Auth::id(), $pollOptions);
        });

        return redirect()->back()->with($error ? 'error' : 'success', $error ?? $success);
    }
}

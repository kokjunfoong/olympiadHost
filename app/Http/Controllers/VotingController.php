<?php

namespace App\Http\Controllers;

use App\Models\Delegation;
use App\Models\Option;
use App\Models\Poll;
use App\Models\Vote;
use App\Support\Audit;
use App\Support\LivePolls;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class VotingController extends Controller
{
    public function index()
    {
        // Retrieve live, draft, and closed polls from the database
        $livePolls = Poll::where('state', 'live')->get();
        // Drafts are the hosts' work in progress: other users never see them.
        $draftPolls = auth()->user()?->isGloballyGranted('manage-polls') ? Poll::where('state', 'draft')->get() : collect();
        $closedPolls = Poll::where('state', 'closed')->get();

        // Compare each live poll's end_time with the current time
        foreach ($livePolls as $poll) {
            if (Carbon::parse($poll->end_time)->isPast()) {
                // Update the poll's state to 'closed' if the end_time has passed
                $poll->update(['state' => 'closed']);
                Audit::record('poll.close', 'poll', $poll->id, before: ['state' => 'live'], after: ['state' => 'closed'], reason: 'end time passed', actor: false);
                LivePolls::state($poll);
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

        Audit::record('poll.create', 'poll', $poll->id, after: ['title' => $poll->title, 'state' => $poll->state, 'options' => $validatedData['options']]);
        LivePolls::state($poll);

        // Redirect to the desired page after successful creation
        return redirect()->route('voting.index')->with('success', __('voting.poll_created_successfully'));
    }

    public function delete(Poll $poll)
    {
        // Perform any necessary authorization checks here

        Audit::record('poll.delete', 'poll', $poll->id, before: ['title' => $poll->title, 'state' => $poll->state]);
        LivePolls::state($poll, deleted: true);

        // Delete options associated with the poll
        $poll->options()->delete();

        // Delete the poll
        $poll->delete();

        return redirect()->route('voting.index')->with('success', __('voting.poll_deleted', ['title' => $poll->title]));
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
        abort_if($poll->state === 'draft' && ! auth()->user()?->isGloballyGranted('manage-polls'), 404);
        $poll->load('options'); // Eager load options with their votes

        $poll->load('options.votes'); // Eager load options with their votes

        return view('voting.show', compact('poll'));
    }

    /** One vote per delegation per poll: any member may cast it or move it to another option. */
    public function vote($optionId)
    {
        return $this->changeVote($optionId, function (Option $option, int $delegationId, int $userId) {
            $current = Vote::where('poll_id', $option->poll_id)->where('delegation_id', $delegationId)->lockForUpdate()->first();
            if ($current?->option_id === $option->id) {
                return __('voting.already_voted_option');
            }
            if ($current) {
                $from = $current->option_id;
                $current->update(['option_id' => $option->id, 'user_id' => $userId]);

                return ['vote.change', ['option_id' => $from], ['option_id' => $option->id]];
            }

            // The unique (poll, delegation) index decides a race between two members.
            $inserted = DB::table('votes')->insertOrIgnore([
                'poll_id' => $option->poll_id, 'option_id' => $option->id, 'delegation_id' => $delegationId,
                'user_id' => $userId, 'created_at' => now(), 'updated_at' => now(),
            ]);

            return $inserted ? ['vote.cast', null, ['option_id' => $option->id]] : __('voting.already_voted_poll');
        }, __('voting.vote_recorded'));
    }

    public function unvote($optionId)
    {
        return $this->changeVote($optionId, function (Option $option, int $delegationId) {
            $deleted = Vote::where('poll_id', $option->poll_id)->where('delegation_id', $delegationId)->where('option_id', $option->id)->delete();

            return $deleted ? ['vote.withdraw', ['option_id' => $option->id], null] : __('voting.not_voted_option');
        }, __('voting.vote_removed'));
    }

    /** $change returns an error string, or [audit action, before, after] when it changed the vote. */
    private function changeVote($optionId, callable $change, string $success)
    {
        $user = Auth::user();
        $delegationId = $user->votingDelegationId();
        $poll = null;

        $result = DB::transaction(function () use ($optionId, $change, $delegationId, $user, &$poll) {
            $option = Option::find($optionId);
            if (! $option) {
                return __('voting.option_not_found');
            }
            $poll = $option->poll;
            if (! $poll->isOpen()) {
                return __('voting.poll_not_open');
            }
            if (! $delegationId || ! Delegation::whereKey($delegationId)->exists()) {
                return __('voting.only_member_votes');
            }

            $outcome = $change($option, $delegationId, $user->id);
            if (is_array($outcome)) {
                [$action, $before, $after] = $outcome;
                Audit::record($action, 'vote', $poll->id, $delegationId, $before, $after);
            }

            return $outcome;
        });

        if (is_array($result)) {
            LivePolls::votes($poll);
        }

        $error = is_string($result) ? $result : null;

        return redirect()->back()->with($error ? 'error' : 'success', $error ?? $success);
    }
}

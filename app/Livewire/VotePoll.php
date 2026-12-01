<?php

namespace App\Livewire;

use App\Models\Poll;
use App\Models\Vote;
use Livewire\Attributes\On;
use Livewire\Component;

// Displays a poll; votes are cast through VotingController@vote/unvote form posts.
class VotePoll extends Component
{
    public $poll;

    public function mount(Poll $poll)
    {
        $this->poll = $poll;
    }

    /** A push for this poll: re-render to read the fresh tallies and state. */
    #[On('echo-private:polls,.VoteChanged')]
    #[On('echo-private:polls,.PollStateChanged')]
    public function liveUpdate($event = []): void
    {
        $this->reload();
    }

    private function reload(): void
    {
        $fresh = Poll::find($this->poll->id);
        if (! $fresh) {
            $this->redirectRoute('voting.index');

            return;
        }
        $this->poll = $fresh;
    }

    public function render()
    {
        $this->reload();
        $options = $this->poll->options()->withCount('votes')->orderBy('id')->get();
        $delegationId = auth()->user()->votingDelegationId();
        $own = $delegationId ? Vote::with('user')->where('poll_id', $this->poll->id)->where('delegation_id', $delegationId)->first() : null;

        return view('livewire.vote-poll', [
            'options' => $options,
            'delegationId' => $delegationId,
            'ownVote' => $own,
            'live' => (bool) config('olym.live.enabled'),
            'pollSeconds' => (int) config('olym.live.poll_seconds'),
        ]);
    }
}

<?php

namespace App\Livewire;

use App\Models\Poll;
use App\Models\Vote;
use Livewire\Component;

// Displays a poll; votes are cast through VotingController@vote/unvote form posts.
class VotePoll extends Component
{
    public $poll;
    public $options;

    public function mount(Poll $poll)
    {
        $this->poll = $poll;
        $this->options = $poll->options()->orderBy('id')->get();
    }

    public function render()
    {
        $delegationId = auth()->user()->votingDelegationId();
        $own = $delegationId ? Vote::with('user')->where('poll_id', $this->poll->id)->where('delegation_id', $delegationId)->first() : null;

        return view('livewire.vote-poll', ['delegationId' => $delegationId, 'ownVote' => $own]);
    }
}

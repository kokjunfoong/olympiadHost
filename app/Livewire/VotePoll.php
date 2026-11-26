<?php

namespace App\Livewire;

use App\Models\Poll;
use Livewire\Component;

// Displays a poll; votes are cast through VotingController@vote/unvote form posts.
class VotePoll extends Component
{
    public $poll;
    public $options;

    public function mount(Poll $poll)
    {
        $this->poll = $poll;
        // Load the options with the poll and sort them by their IDs
        $this->options = $poll->options()->orderBy('id')->get();
    }

    public function render()
    {
        return view('livewire.vote-poll');
    }
}

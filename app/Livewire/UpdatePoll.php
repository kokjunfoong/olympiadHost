<?php
namespace App\Livewire;

use App\Models\Poll;
use App\Support\Audit;
use App\Support\LivePolls;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class UpdatePoll extends Component
{
    public $poll;

    public $title;
    public $description;
    public $end_time;
    public $state;
    public $options;

    public function mount(Poll $poll)
    {
        $this->poll        = $poll;
        $this->title       = $poll->title;
        $this->description = $poll->description;
        // The form edits minutes remaining, not the stored timestamp.
        $this->end_time    = $poll->end_time?->isFuture() ? (int) ceil(now()->diffInSeconds($poll->end_time, true) / 60) : null;
        $this->state       = $poll->state;
        $this->options     = $poll->options()->orderBy('id')->pluck('name')->toArray();
    }

    public function addOption()
    {
        $this->options[] = '';
    }

    public function removeOption($index)
    {
        unset($this->options[$index]);
        $this->options = array_values($this->options); // Reindex the array
    }


    public function submitForm()
    {
        abort_unless(Auth::user()?->isGloballyGranted('manage-polls'), 403, 'Polls are tournament-wide: this needs manage-polls on every delegation.');
        // Validation rules
        $rules = [
            'title'       => 'required|string|max:255',
            'description' => 'required|string',
            'end_time'    => 'required|integer|min:1',
            'state'       => 'required|in:live,draft,closed',
        ];

        // Conditionally apply validation rule for options if options are present
        if (! empty($this->options)) {
            $rules['options.*'] = 'required|string|max:255';
        }

        $this->validate($rules);

        $oldState = $this->poll->state;
        $oldTitle = $this->poll->title;
        $oldOptions = $this->poll->options()->orderBy('id')->pluck('name')->all();

        // Update poll data
        $this->poll->update([
            'title'       => $this->title,
            'description' => $this->description,
            'end_time'    => now()->addMinutes($this->end_time), // Fixed here
            'state'       => $this->state,                       // Make sure you're updating the state as well
        ]);

                                          // Update options
        $this->poll->options()->delete(); // Remove existing options
        foreach ($this->options as $option) {
            $this->poll->options()->create(['name' => $option]);
        }

        $after = ['title' => $this->title, 'state' => $this->state, 'options' => array_values($this->options)];
        Audit::record('poll.update', 'poll', $this->poll->id, before: ['title' => $oldTitle, 'state' => $oldState, 'options' => $oldOptions], after: $after);
        if ($oldState !== $this->state && ($this->state === 'live' || $oldState === 'live')) {
            Audit::record($this->state === 'live' ? 'poll.open' : 'poll.close', 'poll', $this->poll->id, before: ['state' => $oldState], after: ['state' => $this->state]);
        }
        LivePolls::state($this->poll->refresh());
        LivePolls::votes($this->poll);

        // Redirect or show message
        session()->flash('success', 'Poll updated successfully.');
        return redirect()->route('voting.index');
    }

    public function render()
    {
        return view('livewire.update-poll');
    }
}

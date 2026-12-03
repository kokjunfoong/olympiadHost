<?php

// PollForm.php

// PollForm.php

namespace App\Livewire;

use App\Models\Option;
use App\Models\Poll;
use App\Support\Audit;
use App\Support\LivePolls;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class PollForm extends Component
{
    public $title;

    public $description;

    public $end_time;

    public $state;

    public $numOptions = 1;

    public $options = ['']; // Initial empty option

    public function addOption()
    {
        $this->numOptions++;
    }

    public function removeOption()
    {
        $this->numOptions--;
    }

    public function mount()
    {
        $this->options = ['']; // Initialize with an empty option
    }

    public function submitForm()
    {
        abort_unless(Auth::user()?->isGloballyGranted('manage-polls'), 403, __('voting.polls_tournament_wide'));
        $validatedData = $this->validate([
            'title' => 'required|string|max:255',
            'description' => 'required|string',
            'end_time' => 'nullable|integer|min:1|max:'.Poll::MAX_MINUTES,
            'state' => 'required|in:live,draft,closed',
            'options.*' => 'required|string|max:255|distinct:ignore_case',
        ]);

        $poll = Poll::create([
            'title' => $validatedData['title'],
            'description' => $validatedData['description'],
            'user_id' => Auth::id(),
            'end_time' => blank($validatedData['end_time'] ?? null) ? null : now()->addMinutes((int) $validatedData['end_time']),
            'state' => $validatedData['state'],
        ]);

        foreach ($validatedData['options'] as $optionName) {
            Option::create([
                'name' => $optionName,
                'poll_id' => $poll->id,
            ]);
        }

        Audit::record('poll.create', 'poll', $poll->id, after: ['title' => $poll->title, 'state' => $poll->state, 'options' => $validatedData['options']]);
        LivePolls::state($poll);

        session()->flash('success', __('voting.poll_created', ['title' => $validatedData['title']]));

        return redirect()->route('voting.index');
    }

    public function render()
    {
        // Pass the options array to the Blade view
        return view('livewire.poll-form');
    }
}

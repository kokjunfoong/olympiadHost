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

    /** Option ids parallel to $options; null for options added in this form. Kept so votes survive an edit. */
    public $optionIds = [];

    public function mount(Poll $poll)
    {
        $this->poll = $poll;
        $this->title = $poll->title;
        $this->description = $poll->description;
        // The form edits minutes remaining, not the stored timestamp.
        // Empty means no deadline, so the far-future sentinel never shows as billions of minutes.
        $this->end_time = $poll->hasDeadline() && $poll->end_time->isFuture() ? (int) ceil(now()->diffInSeconds($poll->end_time, true) / 60) : null;
        $this->state = $poll->state;
        $rows = $poll->options()->orderBy('id')->get(['id', 'name']);
        $this->options = $rows->pluck('name')->all();
        $this->optionIds = $rows->pluck('id')->all();
    }

    public function addOption()
    {
        $this->options[] = '';
        $this->optionIds[] = null;
    }

    public function removeOption($index)
    {
        unset($this->options[$index], $this->optionIds[$index]);
        $this->options = array_values($this->options);
        $this->optionIds = array_values($this->optionIds);
    }

    public function submitForm()
    {
        abort_unless(Auth::user()?->isGloballyGranted('manage-polls'), 403, __('voting.polls_tournament_wide'));
        // Validation rules
        $rules = [
            'title' => 'required|string|max:255',
            'description' => 'required|string',
            'end_time' => 'nullable|integer|min:1|max:'.Poll::MAX_MINUTES,
            'state' => 'required|in:live,draft,closed',
        ];

        // Conditionally apply validation rule for options if options are present
        if (! empty($this->options)) {
            $rules['options.*'] = 'required|string|max:255|distinct:ignore_case';
        }

        $this->validate($rules);

        $oldState = $this->poll->state;
        $oldTitle = $this->poll->title;
        $oldOptions = $this->poll->options()->orderBy('id')->pluck('name')->all();

        // Update poll data
        $this->poll->update([
            'title' => $this->title,
            'description' => $this->description,
            'end_time' => $this->endTimeToStore(),
            'state' => $this->state,
        ]);

        // Update in place by id: deleting and recreating would cascade away every vote.
        $existing = $this->poll->options()->get()->keyBy('id');
        $kept = [];
        foreach (array_values($this->options) as $i => $name) {
            $id = $this->optionIds[$i] ?? null;
            if ($id !== null && $existing->has($id)) {
                $existing[$id]->update(['name' => $name]);
                $kept[] = $id;
            } else {
                $kept[] = $this->poll->options()->create(['name' => $name])->id;
            }
        }
        $this->poll->options()->whereNotIn('id', $kept)->delete();

        $after = ['title' => $this->title, 'state' => $this->state, 'options' => array_values($this->options)];
        Audit::record('poll.update', 'poll', $this->poll->id, before: ['title' => $oldTitle, 'state' => $oldState, 'options' => $oldOptions], after: $after);
        if ($oldState !== $this->state && ($this->state === 'live' || $oldState === 'live')) {
            Audit::record($this->state === 'live' ? 'poll.open' : 'poll.close', 'poll', $this->poll->id, before: ['state' => $oldState], after: ['state' => $this->state]);
        }
        LivePolls::state($this->poll->refresh());
        LivePolls::votes($this->poll);

        // Redirect or show message
        session()->flash('success', __('voting.poll_updated'));

        return redirect()->route('voting.index');
    }

    public function render()
    {
        return view('livewire.update-poll');
    }

    /**
     * The deadline to save. A blank field means "no deadline" only when the poll had none: the form
     * leaves it blank for an expired poll too, and saving that must keep the past deadline, not reopen it.
     */
    private function endTimeToStore(): mixed
    {
        if (! blank($this->end_time)) {
            return now()->addMinutes((int) $this->end_time);
        }

        return $this->poll->hasDeadline() && $this->poll->end_time->isPast() ? $this->poll->end_time : null;
    }
}

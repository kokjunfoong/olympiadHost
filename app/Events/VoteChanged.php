<?php

namespace App\Events;

use App\Models\Poll;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/** A vote was cast, moved or withdrawn: carries only the poll's per-option tallies. */
class VoteChanged implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public int $pollId, public array $tallies) {}

    public static function for(Poll $poll): self
    {
        return new self($poll->id, $poll->options()->orderBy('id')->get()->map(fn ($o) => ['option_id' => $o->id, 'votes' => $o->votes])->all());
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('polls');
    }

    public function broadcastAs(): string
    {
        return 'VoteChanged';
    }

    public function broadcastWith(): array
    {
        return ['poll_id' => $this->pollId, 'tallies' => $this->tallies];
    }
}

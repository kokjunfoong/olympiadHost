<?php

namespace App\Events;

use App\Models\Poll;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/** A poll was created, edited, opened, closed or deleted. */
class PollStateChanged implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public int $pollId, public string $state, public bool $open, public ?string $endTime, public bool $deleted = false) {}

    public static function for(Poll $poll, bool $deleted = false): self
    {
        return new self($poll->id, $poll->state, $poll->isOpen() && ! $deleted, $poll->end_time?->toIso8601String(), $deleted);
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('polls');
    }

    public function broadcastAs(): string
    {
        return 'PollStateChanged';
    }

    public function broadcastWith(): array
    {
        return ['poll_id' => $this->pollId, 'state' => $this->state, 'open' => $this->open, 'end_time' => $this->endTime, 'deleted' => $this->deleted];
    }
}

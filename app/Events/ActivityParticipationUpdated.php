<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Signals that an activity roster (participants/waitlist/absent flags) changed.
 */
class ActivityParticipationUpdated implements ShouldBroadcast
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(
        public int $activityId,
    ) {}

    /**
     * Public channel: payload is activityId only. Roster details load over HTTP.
     *
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new Channel('activity.'.$this->activityId),
        ];
    }

    public function broadcastAs(): string
    {
        return 'activity.participation.updated';
    }

    /**
     * @return array{activityId: int}
     */
    public function broadcastWith(): array
    {
        return [
            'activityId' => $this->activityId,
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Events;

use App\Enums\DiscussionPostBroadcastAction;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Signals that discussion posts changed for live thread subscribers.
 */
final class DiscussionPostsChanged implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(
        public int $discussionId,
        public DiscussionPostBroadcastAction $action,
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('discussion.'.$this->discussionId),
        ];
    }

    public function broadcastAs(): string
    {
        return 'discussion.posts.changed';
    }

    /**
     * @return array{discussionId: int, action: string}
     */
    public function broadcastWith(): array
    {
        return [
            'discussionId' => $this->discussionId,
            'action' => $this->action->value,
        ];
    }
}

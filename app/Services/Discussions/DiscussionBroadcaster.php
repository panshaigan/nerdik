<?php

declare(strict_types=1);

namespace App\Services\Discussions;

use App\Enums\DiscussionPostBroadcastAction;
use App\Events\DiscussionPostsChanged;

/**
 * Dispatches realtime discussion post change signals for open thread subscribers.
 */
final class DiscussionBroadcaster
{
    public static function changed(int $discussionId, DiscussionPostBroadcastAction $action): void
    {
        broadcast(new DiscussionPostsChanged($discussionId, $action))->toOthers();
    }
}

<?php

use App\Models\Discussion;
use App\Models\User;
use App\Services\Discussions\DiscussionAccessService;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function (User $user, int|string $id): bool {
    return (int) $user->id === (int) $id;
});

/**
 * Live discussion post updates for readers subscribed to a thread.
 */
Broadcast::channel('discussion.{discussionId}', function (User $user, int|string $discussionId): bool {
    $discussion = Discussion::query()->with('discussable')->find((int) $discussionId);

    if ($discussion === null) {
        return false;
    }

    return app(DiscussionAccessService::class)->canReadDiscussion($discussion, $user);
});

<?php

declare(strict_types=1);

namespace App\Support\Discussions;

use App\Models\Discussion;
use App\Models\DiscussionPost;
use Illuminate\Database\Eloquent\Model;

final class DiscussionPostCount
{
    /**
     * Visible posts on the default discussion thread (does not create a discussion row).
     */
    public static function forSubject(Model $subject): int
    {
        if (! DiscussionSubject::supports($subject)) {
            return 0;
        }

        $type = DiscussionSubject::morphType($subject);
        $discussionId = Discussion::query()
            ->where('discussable_type', $type)
            ->where('discussable_id', (int) $subject->getKey())
            ->where('key', Discussion::DEFAULT_KEY)
            ->value('id');

        if ($discussionId === null) {
            return 0;
        }

        return DiscussionPost::query()
            ->where('discussion_id', $discussionId)
            ->whereNull('hidden_at')
            ->count();
    }
}

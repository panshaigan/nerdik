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

    /**
     * @param  list<int>  $discussableIds
     * @return array<int, int>
     */
    public static function countsForDiscussableIds(string $morphType, array $discussableIds): array
    {
        $discussableIds = array_values(array_unique(array_map(intval(...), $discussableIds)));
        if ($discussableIds === []) {
            return [];
        }

        return DiscussionPost::query()
            ->join('discussions', 'discussions.id', '=', 'discussion_posts.discussion_id')
            ->where('discussions.discussable_type', $morphType)
            ->where('discussions.key', Discussion::DEFAULT_KEY)
            ->whereIn('discussions.discussable_id', $discussableIds)
            ->whereNull('discussion_posts.hidden_at')
            ->groupBy('discussions.discussable_id')
            ->selectRaw('discussions.discussable_id as subject_id, count(*) as aggregate')
            ->pluck('aggregate', 'subject_id')
            ->mapWithKeys(fn (mixed $count, mixed $id): array => [(int) $id => (int) $count])
            ->all();
    }
}

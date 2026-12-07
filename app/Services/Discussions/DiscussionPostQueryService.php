<?php

declare(strict_types=1);

namespace App\Services\Discussions;

use App\Models\Discussion;
use App\Models\DiscussionPost;
use App\Models\User;
use Illuminate\Support\Collection;

final class DiscussionPostQueryService
{
    public function __construct(
        private readonly DiscussionAccessService $access,
    ) {}

    /**
     * @return Collection<int, DiscussionPost>
     */
    public function visiblePostsForViewer(Discussion $discussion, ?User $viewer, int $limit): Collection
    {
        $posts = DiscussionPost::query()
            ->where('discussion_id', $discussion->id)
            ->with(['user', 'replyTo.user', 'discussion'])
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->reverse()
            ->values();

        return $posts->filter(fn (DiscussionPost $post): bool => $this->access->canViewPost($post, $viewer))->values();
    }

    public function totalPostCount(Discussion $discussion): int
    {
        return DiscussionPost::query()
            ->where('discussion_id', $discussion->id)
            ->count();
    }
}

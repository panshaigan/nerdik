<?php

declare(strict_types=1);

namespace App\Services\Discussions;

use App\Models\Discussion;
use App\Models\DiscussionPost;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class DiscussionPostQueryService
{
    public function __construct(
        private readonly DiscussionAccessService $access,
    ) {}

    public function perPage(): int
    {
        return max(1, (int) config('discussions.posts_page_size', 25));
    }

    /**
     * @return Builder<DiscussionPost>
     */
    public function baseQuery(Discussion $discussion, ?User $viewer): Builder
    {
        $query = DiscussionPost::query()
            ->where('discussion_id', $discussion->id)
            ->with(['user', 'replyTo.user', 'discussion'])
            ->orderBy('id');

        if (! $this->viewerCanSeeHiddenPosts($discussion, $viewer)) {
            $query->whereNull('hidden_at');
        }

        return $query;
    }

    public function paginatedPosts(Discussion $discussion, ?User $viewer, int $page): LengthAwarePaginator
    {
        $perPage = $this->perPage();
        $paginator = $this->baseQuery($discussion, $viewer)->paginate(
            perPage: $perPage,
            page: max(1, $page),
            pageName: 'discussionPage',
        );

        $paginator->setCollection(
            $paginator->getCollection()->filter(
                fn (DiscussionPost $post): bool => $this->access->canViewPost($post, $viewer),
            )->values(),
        );

        return $paginator;
    }

    public function lastPageNumber(Discussion $discussion, ?User $viewer): int
    {
        $total = $this->baseQuery($discussion, $viewer)->count();
        $perPage = $this->perPage();

        return max(1, (int) ceil($total / $perPage));
    }

    public function pageForPostId(Discussion $discussion, ?User $viewer, int $postId): int
    {
        $post = DiscussionPost::query()
            ->where('discussion_id', $discussion->id)
            ->whereKey($postId)
            ->first();

        if ($post === null) {
            return $this->lastPageNumber($discussion, $viewer);
        }

        $position = $this->baseQuery($discussion, $viewer)
            ->where('id', '<=', $post->id)
            ->count();

        $perPage = $this->perPage();

        return max(1, (int) ceil($position / $perPage));
    }

    public function visiblePostCount(Discussion $discussion, ?User $viewer): int
    {
        return $this->baseQuery($discussion, $viewer)->count();
    }

    private function viewerCanSeeHiddenPosts(Discussion $discussion, ?User $viewer): bool
    {
        if ($viewer?->is_admin) {
            return true;
        }

        $subject = $discussion->discussable;
        if ($subject === null) {
            return false;
        }

        return $viewer !== null && $viewer->canModifyEntity($subject);
    }
}

<?php

declare(strict_types=1);

namespace App\Livewire\Discussions;

use App\Enums\DiscussionPostBroadcastAction;
use App\Models\Discussion;
use App\Models\DiscussionPost;
use App\Services\Discussions\DiscussionPostQueryService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class DiscussionPostStream extends Component
{
    #[Locked]
    public int $discussionId;

    public int $discussionPage = 1;

    public bool $canWrite = false;

    public ?int $focusPostId = null;

    public bool $scrollToLatestOnMount = false;

    public int $pendingNewPosts = 0;

    public function mount(
        int $discussionId,
        int $discussionPage = 1,
        bool $canWrite = false,
        ?int $focusPostId = null,
        bool $scrollToLatestOnMount = false,
    ): void {
        $this->discussionId = $discussionId;
        $this->discussionPage = max(1, $discussionPage);
        $this->canWrite = $canWrite;
        $this->focusPostId = $focusPostId;
        $this->scrollToLatestOnMount = $scrollToLatestOnMount;
    }

    public function setDiscussionPage(int $page): void
    {
        $this->discussionPage = max(1, $page);
        $this->pendingNewPosts = 0;
        $this->dispatch('discussion-page-changed', page: $this->discussionPage);
    }

    public function loadOlder(): void
    {
        if ($this->discussionPage > 1) {
            $this->setDiscussionPage($this->discussionPage - 1);
        }
    }

    public function showLatestPosts(): void
    {
        $postQuery = app(DiscussionPostQueryService::class);
        $discussion = $this->discussion();

        $this->discussionPage = $postQuery->lastPageNumber($discussion, Auth::user());
        $this->pendingNewPosts = 0;
        $this->dispatch('discussion-page-changed', page: $this->discussionPage);
        $this->dispatch('discussion-scroll-to-latest');
    }

    #[On('discussion-scroll-to-latest')]
    public function scrollToLatestInViewport(): void
    {
        $this->js(<<<'JS'
            (function () {
                const scroll = () => {
                    const container = document.querySelector('[data-ui="proposal-discussion-sheet-body"]');
                    const postsHost = container?.querySelector('[data-ui="discussion-posts"]');
                    const lastPost = postsHost?.lastElementChild;

                    if (lastPost instanceof HTMLElement) {
                        lastPost.scrollIntoView({ behavior: 'smooth', block: 'end' });
                    }
                };

                scroll();
                requestAnimationFrame(scroll);
            })();
        JS);
    }

    #[On('discussion-posts-changed')]
    public function refreshFromBroadcast(
        int $discussionId,
        string $action,
        bool $forceLastPage = false,
    ): void {
        if ($discussionId !== $this->discussionId) {
            return;
        }

        $broadcastAction = DiscussionPostBroadcastAction::tryFrom($action);
        if ($broadcastAction === null) {
            return;
        }

        $postQuery = app(DiscussionPostQueryService::class);
        $discussion = $this->discussion();
        $viewer = Auth::user();

        if ($forceLastPage) {
            $this->discussionPage = $postQuery->lastPageNumber($discussion, $viewer);
            $this->pendingNewPosts = 0;
            $this->dispatch('discussion-page-changed', page: $this->discussionPage);
            $this->dispatch('discussion-scroll-to-latest');

            return;
        }

        if ($broadcastAction === DiscussionPostBroadcastAction::Created) {
            $lastPage = $postQuery->lastPageNumber($discussion, $viewer);
            $pageBefore = $this->discussionPage;

            if ($pageBefore < $lastPage) {
                $this->pendingNewPosts++;

                return;
            }

            $this->discussionPage = $lastPage;
            $this->pendingNewPosts = 0;
            $this->dispatch('discussion-page-changed', page: $this->discussionPage);
            $this->dispatch('discussion-scroll-to-latest');

            return;
        }

        $this->pendingNewPosts = 0;
    }

    public function render()
    {
        $discussion = $this->discussion();
        $postQuery = app(DiscussionPostQueryService::class);
        $viewer = Auth::user();

        $page = $this->resolvedPage($discussion, $postQuery);
        $this->discussionPage = $page;

        /** @var LengthAwarePaginator<int, DiscussionPost> $posts */
        $posts = $postQuery->paginatedPosts($discussion, $viewer, $page);

        return view('livewire.discussions.discussion-post-stream', [
            'discussion' => $discussion,
            'posts' => $posts,
        ]);
    }

    private function discussion(): Discussion
    {
        return Discussion::query()->whereKey($this->discussionId)->firstOrFail();
    }

    private function resolvedPage(Discussion $discussion, DiscussionPostQueryService $postQuery): int
    {
        $last = $postQuery->lastPageNumber($discussion, Auth::user());

        return min(max(1, $this->discussionPage), $last);
    }
}

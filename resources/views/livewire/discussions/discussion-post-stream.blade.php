<div class="flex min-h-0 flex-col gap-4 overflow-visible" data-ui="discussion-post-stream" data-discussion-id="{{ $discussion->id }}">
    @if ($pendingNewPosts > 0)
        <div class="flex justify-center">
            <x-button
                size="sm"
                class="btn-primary"
                :label="__('ui.discussions.new_messages')"
                wire:click="showLatestPosts"
                spinner="showLatestPosts"
                data-ui="discussion-new-messages"
            />
        </div>
    @endif

    @if ($posts->currentPage() > 1)
        <div class="flex justify-center">
            <x-button
                size="sm"
                class="btn-ghost"
                :label="__('ui.discussions.load_older')"
                wire:click="loadOlder"
                spinner="loadOlder"
                data-ui="discussion-load-older"
            />
        </div>
    @endif

    <div class="space-y-4 overflow-visible" data-ui="discussion-posts">
        @forelse ($posts as $post)
            @include('livewire.discussions.partials.post', ['post' => $post, 'canWrite' => $canWrite])
        @empty
            <p class="text-sm text-base-content/60">{{ __('ui.discussions.empty') }}</p>
        @endforelse
    </div>

    @if ($posts->lastPage() > 1)
        <div class="flex flex-wrap items-center justify-center gap-2 overflow-visible" data-ui="discussion-pagination">
            @if ($posts->onFirstPage())
                <span class="btn btn-ghost btn-sm btn-disabled">{{ __('ui.discussions.page_prev') }}</span>
            @else
                <x-button
                    size="sm"
                    class="btn-ghost"
                    :label="__('ui.discussions.page_prev')"
                    wire:click="setDiscussionPage({{ $posts->currentPage() - 1 }})"
                />
            @endif
            <span class="text-xs text-base-content/60">
                {{ __('ui.discussions.page_indicator', ['current' => $posts->currentPage(), 'last' => $posts->lastPage()]) }}
            </span>
            @if ($posts->hasMorePages())
                <x-button
                    size="sm"
                    class="btn-ghost"
                    :label="__('ui.discussions.page_next')"
                    wire:click="setDiscussionPage({{ $posts->currentPage() + 1 }})"
                />
            @else
                <span class="btn btn-ghost btn-sm btn-disabled">{{ __('ui.discussions.page_next') }}</span>
            @endif
        </div>
    @endif

    @if ($focusPostId)
        <script>
            document.getElementById('discussion-post-{{ $focusPostId }}')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        </script>
    @elseif ($scrollToLatestOnMount)
        <script>
            (function scrollProposalDiscussionToLatest() {
                const scroll = () => {
                    const container = document.querySelector('[data-ui="proposal-discussion-sheet-body"]');
                    const postsHost = container?.querySelector('[data-ui="discussion-posts"]');
                    const lastPost = postsHost?.lastElementChild;

                    if (lastPost instanceof HTMLElement) {
                        lastPost.scrollIntoView({ behavior: 'instant', block: 'end' });
                    }

                    const scrollParent = container?.closest('.modal-box, [data-ui="overlay-sheet"]');
                    if (scrollParent instanceof HTMLElement) {
                        scrollParent.scrollTop = scrollParent.scrollHeight;
                    }
                };

                scroll();
                requestAnimationFrame(scroll);
                setTimeout(scroll, 200);
            })();
        </script>
    @endif
</div>
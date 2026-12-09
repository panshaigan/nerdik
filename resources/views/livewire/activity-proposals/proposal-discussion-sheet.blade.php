<div data-ui="proposal-discussion-sheet">
    <x-modal
        wire:model.live="modalOpen"
        :title="$sheetTitle"
        box-class="overflow-x-hidden ui-modal-surface ui-overlay-shell ui-overlay-sheet !max-w-xl w-full"
        class="backdrop-blur modal-bottom md:modal-end"
        separator
        data-ui="overlay-sheet proposal-discussion-sheet"
    >
        @if ($modalOpen && $proposal !== null)
            <div
                class="flex min-h-0 flex-1 flex-col overflow-visible"
                data-ui="proposal-discussion-sheet-body"
                data-proposal-discussion-open="{{ $proposal->id }}"
                x-data
                x-init="
                    const scrollLatest = () => {
                        let node = $el.parentElement;
                        while (node instanceof HTMLElement && node !== document.body) {
                            const style = getComputedStyle(node);
                            if ((style.overflowY === 'auto' || style.overflowY === 'scroll') && node.clientHeight > 0) {
                                node.scrollTop = node.scrollHeight;
                                return;
                            }
                            node = node.parentElement;
                        }
                    };
                    @if ($scrollToLatest ?? false)
                    $nextTick(() => {
                        scrollLatest();
                        setTimeout(scrollLatest, 50);
                        setTimeout(scrollLatest, 250);
                        setTimeout(scrollLatest, 600);
                    });
                    @endif
                    const onLatest = () => $nextTick(scrollLatest);
                    window.addEventListener('proposal-discussion-scroll-latest', onLatest);
                    $el._proposalDiscussionScrollLatest = onLatest;
                "
                x-on:livewire:navigating.window="window.removeEventListener('proposal-discussion-scroll-latest', $el._proposalDiscussionScrollLatest)"
            >
                <livewire:discussions.discussion-panel
                    :discussable-type="$discussableType"
                    :discussable-id="$proposal->id"
                    :focus-post-id="$focusPostId"
                    :scroll-to-latest-on-mount="$scrollToLatest ?? false"
                    :compact-composer="true"
                    wire:key="proposal-discussion-panel-{{ $proposal->id }}-{{ $focusPostId }}-{{ $scrollToLatest ? 'latest' : 'focus' }}"
                />
            </div>
        @endif
    </x-modal>
</div>
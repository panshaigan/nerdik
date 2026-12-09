<div data-ui="proposal-discussion-sheet">
    <x-modal
        wire:model="modalOpen"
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
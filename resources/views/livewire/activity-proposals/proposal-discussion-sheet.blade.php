<div
    data-ui="proposal-discussion-sheet"
    data-proposal-discussion-sheet-open="{{ $modalOpen ? '1' : '0' }}"
    x-data="{
        pending: false,
        leavePresence(proposalId) {
            const id = Number(proposalId);
            if (! Number.isFinite(id) || id <= 0) {
                return;
            }

            const token = document.querySelector('meta[name=\'csrf-token\']')?.getAttribute('content') ?? '';
            fetch('/activity-proposals/' + String(id) + '/discussion/leave-presence', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': token,
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                keepalive: true,
                credentials: 'same-origin',
            }).catch(() => {});
        },
        clearViewingPresence() {
            const id = Number($wire.activeProposalId);
            if ($wire.modalOpen && id > 0) {
                $wire.clearPresence();
                this.leavePresence(id);
            }
        },
    }"
    x-on:proposal-discussion-opening.window="
        pending = true;
        clearTimeout($el._proposalDiscussionOpeningTimer);
        $el._proposalDiscussionOpeningTimer = setTimeout(() => pending = false, 8000);
    "
    x-on:proposal-discussion-opened.window="
        pending = false;
        clearTimeout($el._proposalDiscussionOpeningTimer);
    "
    x-on:proposal-discussion-closed.window="
        pending = false;
        clearTimeout($el._proposalDiscussionOpeningTimer);
    "
    x-on:livewire:navigating.window="clearViewingPresence()"
    x-on:pagehide.window="clearViewingPresence()"
>
    <div
        class="modal modal-bottom md:modal-end"
        x-cloak
        x-bind:class="{ 'modal-open': pending && ! $wire.modalOpen }"
        role="status"
        aria-live="polite"
        data-ui="proposal-discussion-opening"
    >
        <div class="modal-box ui-modal-surface ui-overlay-shell ui-overlay-sheet flex min-h-48 items-center justify-center py-16">
            <span class="loading loading-spinner loading-lg text-primary" aria-hidden="true"></span>
            <span class="sr-only">{{ __('ui.common.loading') }}</span>
        </div>
    </div>

    <dialog
        wire:ignore.self
        class="modal backdrop-blur modal-bottom md:modal-end {{ $modalOpen ? 'modal-open !animate-none' : '' }}"
        @if ($modalOpen) open data-open-on-arrival @endif
        x-data
        x-init="
            $wire.$watch('modalOpen', (value) => {
                if (value) {
                    $el.classList.add('modal-open');
                    if (! $el.open) {
                        $el.showModal();
                    }
                    return;
                }

                $el.removeAttribute('data-open-on-arrival');
                $el.classList.remove('modal-open');
                if ($el.open) {
                    $el.close();
                }
            });
        "
        x-on:close="if (! document.documentElement.classList.contains('ui-navigating')) $wire.closeDiscussion()"
        x-trap="$wire.modalOpen"
        x-bind:inert="! $wire.modalOpen"
        data-ui="overlay-sheet proposal-discussion-sheet"
    >
        <div class="modal-box overflow-x-hidden ui-modal-surface ui-overlay-shell ui-overlay-sheet !max-w-xl w-full">
            <x-button
                type="button"
                class="btn-circle btn-sm btn-ghost absolute end-2 top-2 z-[999]"
                icon="o-x-mark"
                wire:click="closeDiscussion"
                :aria-label="__('ui.common.close')"
                tabindex="-1"
            />

            <div>
                <h3 class="text-xl font-semibold pr-10">{{ $sheetTitle }}</h3>
                <hr class="border-t-[length:var(--border)] border-base-content/10 mt-5" />
            </div>

            <div>
                @if ($modalOpen && $proposal !== null)
                    <div wire:poll.10s="touchPresence" class="hidden" aria-hidden="true"></div>
                    <div
                        class="flex min-h-0 flex-1 flex-col overflow-visible"
                        data-ui="proposal-discussion-sheet-body"
                        data-proposal-discussion-open="{{ $proposal->id }}"
                        x-data
                        x-init="
                            const scrollLatest = () => {
                                const dialog = $el.closest('dialog');
                                const root = dialog?.querySelector('.modal-box') ?? $el.parentElement;
                                if (! (root instanceof HTMLElement)) {
                                    return false;
                                }

                                const candidates = [root, ...root.querySelectorAll('*')];
                                for (const node of candidates) {
                                    if (! (node instanceof HTMLElement)) {
                                        continue;
                                    }
                                    const style = getComputedStyle(node);
                                    const canScroll = style.overflowY === 'auto' || style.overflowY === 'scroll';
                                    if (canScroll && node.clientHeight > 0 && node.scrollHeight > node.clientHeight + 4) {
                                        node.scrollTop = node.scrollHeight;
                                        return true;
                                    }
                                }

                                return false;
                            };

                            const tryScroll = (attempt = 0) => {
                                const dialog = $el.closest('dialog');
                                if (dialog && ! dialog.open && attempt < 20) {
                                    requestAnimationFrame(() => tryScroll(attempt + 1));
                                    return;
                                }

                                scrollLatest();
                                if (attempt < 12) {
                                    setTimeout(() => tryScroll(attempt + 1), attempt < 4 ? 50 : 150);
                                }
                            };

                            $nextTick(() => tryScroll());
                            const onLatest = () => $nextTick(() => tryScroll(0));
                            window.addEventListener('proposal-discussion-scroll-latest', onLatest);
                            $el._proposalDiscussionScrollLatest = onLatest;
                        "
                        x-on:livewire:navigating.window="window.removeEventListener('proposal-discussion-scroll-latest', $el._proposalDiscussionScrollLatest)"
                    >
                        <livewire:discussions.discussion-panel
                            :discussable-type="$discussableType"
                            :discussable-id="$proposal->id"
                            :focus-post-id="$focusPostId"
                            :scroll-to-latest-on-mount="true"
                            :compact-composer="true"
                            wire:key="proposal-discussion-panel-{{ $proposal->id }}-{{ $focusPostId }}-latest"
                        />
                    </div>
                @endif
            </div>
        </div>

        <form method="dialog" class="modal-backdrop">
            <button type="submit">{{ __('ui.common.close') }}</button>
        </form>
    </dialog>
</div>

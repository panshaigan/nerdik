@props([
    'eventId',
    'label',
    'hostHref' => null,
    'hostHrefAlpine' => false,
    'guestReturnPath' => null,
    'buttonClass' => 'btn-sm btn-primary',
    'openUpward' => false,
    'panelClass' => 'w-64',
])

@php
    $eventId = (int) $eventId;
    $guestHostHref = $guestReturnPath !== null ? login_url($guestReturnPath) : login_url();
    $guestPlayerHref = $guestHostHref;
    $triggerDataUi = $attributes->get('data-ui');
@endphp

<div
    {{ $attributes->except('data-ui')->class('relative inline-flex') }}
    x-data="{
        isOpen: false,
        openUpward: @js((bool) $openUpward),
        menuStyle: '',
        ignoreScrollClose: false,
        toggle() {
            if (this.isOpen) {
                this.close();
                return;
            }
            this.$dispatch('ui-overflow-menu-open', { el: this.$el });
            this.isOpen = true;
            this.ignoreScrollClose = true;
            this.$nextTick(() => {
                requestAnimationFrame(() => {
                    this.updatePosition();
                    requestAnimationFrame(() => {
                        this.updatePosition();
                        this.ignoreScrollClose = false;
                    });
                });
            });
        },
        close() {
            this.isOpen = false;
        },
        updatePosition() {
            const trigger = this.$refs.trigger;
            const panel = this.$refs.panel;
            if (! trigger || ! panel) {
                return;
            }
            const rect = trigger.getBoundingClientRect();
            const gap = 2;
            const panelWidth = panel.offsetWidth || 256;
            const panelHeight = panel.scrollHeight || panel.offsetHeight || 0;
            const maxLeft = Math.max(gap, window.innerWidth - panelWidth - gap);
            const left = Math.min(Math.max(gap, rect.left), maxLeft);
            const spaceBelow = window.innerHeight - rect.bottom - gap;
            const spaceAbove = rect.top - gap;
            const overflowsBelow = rect.bottom + gap + panelHeight > window.innerHeight;
            const openUpward = this.openUpward
                || (overflowsBelow && spaceAbove >= panelHeight)
                || (overflowsBelow && spaceAbove > spaceBelow);
            if (openUpward) {
                this.menuStyle = `position:fixed;left:${left}px;bottom:${window.innerHeight - rect.top + gap}px;top:auto;max-height:${Math.max(spaceAbove, 120)}px;overflow-y:auto;`;
            } else {
                this.menuStyle = `position:fixed;left:${left}px;top:${rect.bottom + gap}px;bottom:auto;max-height:${Math.max(spaceBelow, 120)}px;overflow-y:auto;`;
            }
        },
        onWindowClick(event) {
            if (! this.isOpen) {
                return;
            }
            if (this.$refs.trigger?.contains(event.target) || this.$refs.panel?.contains(event.target)) {
                return;
            }
            this.close();
        },
        openPlayerProposal() {
            this.close();
            if (typeof Livewire !== 'undefined') {
                Livewire.dispatch('open-player-proposal', { eventId: @js($eventId) });
            }
        },
    }"
    x-on:ui-overflow-menu-open.window="if ($event.detail.el !== $el) close()"
    x-on:keydown.escape.window="close()"
    x-on:click.window="onWindowClick($event)"
    x-on:resize.window="$data.isOpen && updatePosition()"
    x-on:scroll.window.passive="!$data.ignoreScrollClose && $data.isOpen && close()"
    data-ui="propose-activity-menu"
>
    <button
        type="button"
        x-ref="trigger"
        class="btn gap-2 {{ $buttonClass }}"
        x-on:click.stop="toggle()"
        x-bind:aria-expanded="!!$data.isOpen"
        aria-haspopup="menu"
        @if (filled($triggerDataUi)) data-ui="{{ $triggerDataUi }}" @endif
    >
        <span>{{ $label }}</span>
        <x-icon name="o-chevron-down" class="h-4 w-4 shrink-0 opacity-80" />
    </button>

    <template x-teleport="body">
        <ul
            x-ref="panel"
            x-bind:class="$data.isOpen ? 'flex' : 'hidden'"
            x-on:click="close()"
            role="menu"
            class="ui-overflow-menu-panel fixed z-[10000] flex-col gap-0.5 rounded-box border border-base-300 bg-base-100 p-2 light:border-neutral {{ $panelClass }}"
            x-bind:style="$data.menuStyle"
            x-on:scroll.stop
            data-ui="propose-activity-menu-list"
        >
            @auth
                @if ($hostHrefAlpine)
                    <x-ui.overflow-menu-item
                        icon="o-microphone"
                        :href="$hostHref ?: '#'"
                        x-bind:href="$store.eventPlanProposeHref"
                        wire:navigate
                        data-ui="propose-activity-menu-host"
                    >
                        {{ __('ui.proposals.propose_as_host') }}
                    </x-ui.overflow-menu-item>
                @elseif (filled($hostHref))
                    <x-ui.overflow-menu-item
                        icon="o-microphone"
                        :href="$hostHref"
                        wire:navigate
                        data-ui="propose-activity-menu-host"
                    >
                        {{ __('ui.proposals.propose_as_host') }}
                    </x-ui.overflow-menu-item>
                @endif
                <li role="none">
                    <button
                        type="button"
                        role="menuitem"
                        class="flex w-full cursor-pointer items-center gap-2 rounded-lg px-3 py-2 text-left text-sm hover:bg-base-200"
                        x-on:click.stop="openPlayerProposal()"
                        data-ui="propose-activity-menu-player"
                    >
                        <x-icon name="o-puzzle-piece" class="h-4 w-4 shrink-0" />
                        <span>{{ __('ui.proposals.propose_as_player') }}</span>
                    </button>
                </li>
            @else
                <x-ui.overflow-menu-item
                    icon="o-microphone"
                    :href="$guestHostHref"
                    :no-wire-navigate="true"
                    data-ui="propose-activity-menu-host-guest"
                >
                    {{ __('ui.proposals.propose_as_host') }}
                </x-ui.overflow-menu-item>
                <x-ui.overflow-menu-item
                    icon="o-puzzle-piece"
                    :href="$guestPlayerHref"
                    :no-wire-navigate="true"
                    data-ui="propose-activity-menu-player-guest"
                >
                    {{ __('ui.proposals.propose_as_player') }}
                </x-ui.overflow-menu-item>
            @endauth
        </ul>
    </template>
</div>
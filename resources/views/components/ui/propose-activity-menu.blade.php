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
    x-data="uiOverflowMenu({ openUpward: @js((bool) $openUpward), align: 'start', fallbackWidth: 256 })"
    x-on:ui-overflow-menu-open.window="if ($event.detail.el !== $el) forceHide()"
    x-on:keydown.escape.window="forceHide()"
    x-on:pointerdown.window="onPointerDownOutside($event)"
    x-on:resize.window="$data.isOpen && updatePosition()"
    x-on:scroll.window.passive="onWindowScroll()"
    x-on:nerdik-modal-stack.window="onModalStack()"
    x-on:nerdik-modal-close.window="onModalClose()"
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

    <ul
        x-ref="panel"
        popover="manual"
        data-ui-overflow-menu-panel
        x-on:click.capture="onPanelActivate()"
        role="menu"
        class="ui-overflow-menu-panel flex-col gap-0.5 rounded-box border border-base-300 bg-base-100 p-2 light:border-neutral {{ $panelClass }}"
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
                    x-on:click.stop="
                        close();
                        if (typeof Livewire !== 'undefined') {
                            Livewire.dispatch('open-player-proposal', { eventId: @js($eventId) });
                        }
                    "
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
</div>

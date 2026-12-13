@props([
    'currentMinutes' => null,
    'targetUserId' => null,
    'wireMethod' => 'announceLate',
    'openUpward' => false,
])

@php
    $resolvedCurrent = $currentMinutes !== null ? (int) $currentMinutes : null;
    $triggerDataUi = $attributes->get('data-ui');
    $hasLate = $resolvedCurrent !== null && $resolvedCurrent > 0;
    $label = $hasLate
        ? __('ui.activities.late_announce_update')
        : __('ui.activities.late_announce');
    $presets = [5, 10, 15, 20, 30, 45];
    $unitShort = __('ui.activities.late_minutes_unit_short');
    $safeWireMethod = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $wireMethod) ?: 'announceLate';
@endphp

<div
    {{ $attributes->except('data-ui')->class('relative inline-flex') }}
    x-data="uiOverflowMenu({ openUpward: @js((bool) $openUpward), align: 'end', fallbackWidth: 320, minMaxHeight: 160, mobileSheet: true, closeOnScroll: false })"
    x-on:ui-overflow-menu-open.window="if ($event.detail.el !== $el) forceHide()"
    x-on:keydown.escape.window="forceHide()"
    x-on:pointerdown.window="onPointerDownOutside($event)"
    x-on:resize.window="$data.isOpen && updatePosition()"
    x-on:nerdik-modal-stack.window="onModalStack()"
    x-on:nerdik-modal-close.window="onModalClose()"
>
    <button
        type="button"
        x-ref="trigger"
        @class([
            'btn btn-ghost btn-square btn-sm text-base-content/80 hover:text-warning',
            'text-warning' => $hasLate,
        ])
        x-on:click.stop="toggle()"
        x-bind:aria-expanded="!!$data.isOpen"
        aria-haspopup="dialog"
        aria-label="{{ $label }}"
        @if (is_string($triggerDataUi) && $triggerDataUi !== '')
            data-ui="{{ $triggerDataUi }}"
        @endif
    >
        <x-icon name="o-clock" class="h-5 w-5" />
    </button>

    <div
        x-ref="panel"
        popover="manual"
        data-ui-overflow-menu-panel
        role="dialog"
        aria-modal="true"
        aria-label="{{ $label }}"
        class="ui-overflow-menu-panel ui-late-announce-panel fixed max-h-[min(70vh,24rem)] flex-col gap-3 overflow-y-auto border border-base-300 bg-base-100 p-4 light:border-neutral max-sm:pb-[max(1rem,env(safe-area-inset-bottom))] sm:w-80 sm:rounded-box"
        x-bind:style="$data.menuStyle"
        x-on:pointerdown.stop
        @if (is_string($triggerDataUi) && $triggerDataUi !== '')
            data-ui="{{ $triggerDataUi }}-panel"
        @endif
    >
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <p class="text-sm font-semibold text-base-content">{{ $label }}</p>
                <p class="mt-0.5 text-xs text-base-content/60">{{ __('ui.activities.late_minutes_hint') }}</p>
            </div>
            <button
                type="button"
                class="btn btn-ghost btn-square btn-sm shrink-0"
                x-on:click.stop="forceHide()"
                aria-label="{{ __('ui.common.close') }}"
            >
                <x-icon name="o-x-mark" class="h-5 w-5" />
            </button>
        </div>

        <div class="grid grid-cols-3 gap-2" role="group" aria-label="{{ __('ui.activities.late_minutes_presets') }}">
            @foreach ($presets as $preset)
                @if ($targetUserId !== null)
                    <button
                        type="button"
                        class="btn btn-outline btn-md h-12 min-h-12 touch-manipulation {{ $resolvedCurrent === $preset ? 'btn-warning' : '' }}"
                        wire:click="{{ $safeWireMethod }}({{ (int) $targetUserId }}, {{ $preset }})"
                        x-on:click="close()"
                        data-ui="late-announce-preset"
                    >{{ $preset }}{{ $unitShort }}</button>
                @else
                    <button
                        type="button"
                        class="btn btn-outline btn-md h-12 min-h-12 touch-manipulation {{ $resolvedCurrent === $preset ? 'btn-warning' : '' }}"
                        wire:click="{{ $safeWireMethod }}({{ $preset }})"
                        x-on:click="close()"
                        data-ui="late-announce-preset"
                    >{{ $preset }}{{ $unitShort }}</button>
                @endif
            @endforeach
        </div>

        @if ($hasLate)
            @if ($targetUserId !== null)
                <button
                    type="button"
                    class="btn btn-ghost btn-block h-11 touch-manipulation"
                    wire:click="{{ $safeWireMethod }}({{ (int) $targetUserId }}, null)"
                    x-on:click="close()"
                    data-ui="late-announce-clear"
                >
                    {{ __('ui.activities.late_clear') }}
                </button>
            @else
                <button
                    type="button"
                    class="btn btn-ghost btn-block h-11 touch-manipulation"
                    wire:click="{{ $safeWireMethod }}(null)"
                    x-on:click="close()"
                    data-ui="late-announce-clear"
                >
                    {{ __('ui.activities.late_clear') }}
                </button>
            @endif
        @endif
    </div>
</div>

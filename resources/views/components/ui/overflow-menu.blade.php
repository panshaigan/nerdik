@props([
    'icon',
    'label',
    'openUpward' => false,
    'panelClass' => 'w-56',
    'listDataUi' => null,
    'triggerClass' => 'btn btn-ghost btn-square btn-sm text-base-content/80 hover:text-primary',
])

@php
    $triggerDataUi = $attributes->get('data-ui');
    $listDataUi = $listDataUi ?? (is_string($triggerDataUi) && $triggerDataUi !== '' ? $triggerDataUi.'-list' : null);
@endphp

{{--
    Keep the panel in-tree (no body teleport). Body teleports sit outside the open
    <dialog> and lose hit-testing to that dialog's Top Layer entry. popover="manual"
    still escapes overflow:clip on DaisyUI .modal / .modal-box.
--}}
<div
    {{ $attributes->except('data-ui')->class('relative') }}
    x-data="uiOverflowMenu({ openUpward: @js((bool) $openUpward), align: 'end', fallbackWidth: 224 })"
    x-on:ui-overflow-menu-open.window="if ($event.detail.el !== $el) forceHide()"
    x-on:keydown.escape.window="forceHide()"
    x-on:pointerdown.window="onPointerDownOutside($event)"
    x-on:resize.window="$data.isOpen && updatePosition()"
    x-on:scroll.window.passive="onWindowScroll()"
    x-on:nerdik-modal-stack.window="onModalStack()"
    x-on:nerdik-modal-close.window="onModalClose()"
>
    <button
        type="button"
        x-ref="trigger"
        class="{{ $triggerClass }}"
        x-on:click.stop="toggle()"
        x-bind:aria-expanded="!!$data.isOpen"
        aria-haspopup="menu"
        aria-label="{{ $label }}"
        @if (is_string($triggerDataUi) && $triggerDataUi !== '')
            data-ui="{{ $triggerDataUi }}"
        @endif
    >
        <x-icon :name="$icon" class="h-5 w-5" />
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
        @if (is_string($listDataUi) && $listDataUi !== '')
            data-ui="{{ $listDataUi }}"
        @endif
    >
        {{ $slot }}
    </ul>
</div>

<?php

declare(strict_types=1);

namespace App\View\Components;

use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * Mary-compatible modal that avoids binding Alpine state named `open` on {@see HTMLDialogElement},
 * which collides with the native dialog `open` IDL property during Livewire morph.
 */
class Modal extends Component
{
    public function __construct(
        public ?string $id = '',
        public ?string $title = null,
        public ?string $subtitle = null,
        public ?string $boxClass = null,
        public ?bool $separator = false,
        public ?bool $persistent = false,
        public ?bool $withoutTrapFocus = false,
        public ?string $actions = null,
        public mixed $titleAddon = null,
    ) {}

    public function render(): View|Closure|string
    {
        return <<<'HTML'
                @php
                    $hasTitleAddon = filled($titleAddon);
                @endphp
                @if($id)
                <dialog
                    {{ $attributes->except('wire:model')->class(["modal"]) }}
                    id="{{ $id }}"
                >
                    <div class="modal-box {{ $boxClass }}">
                        @if(!$persistent)
                            <form method="dialog" tabindex="-1">
                                <x-mary-button class="btn-circle btn-sm btn-ghost absolute end-2 top-2 z-[999]" icon="o-x-mark" type="submit" tabindex="-1" />
                            </form>
                        @endif

                        @if($title)
                            @if($hasTitleAddon)
                                <div class="mb-5" data-ui="modal-title-with-addon">
                                    <div class="flex min-w-0 flex-wrap items-center gap-2 pe-10">
                                        <div class="min-w-0 -translate-y-1 truncate text-xl font-extrabold leading-none">{{ $title }}</div>
                                        <div class="min-w-0 max-w-full shrink" data-ui="modal-title-addon">{{ $titleAddon }}</div>
                                    </div>
                                    @if($subtitle)
                                        <div class="mt-1 text-sm text-base-content/50">{{ $subtitle }}</div>
                                    @endif
                                    @if($separator)
                                        <hr class="mt-3 border-t-[length:var(--border)] border-base-content/10" />
                                    @endif
                                </div>
                            @else
                                <x-mary-header :title="$title" :subtitle="$subtitle" size="text-xl" :separator="$separator" class="!mb-5" />
                            @endif
                        @endif

                        <div>
                            {{ $slot }}
                        </div>

                        @if($separator && $actions)
                            <hr class="border-t-[length:var(--border)] border-base-content/10 mt-5" />
                        @endif

                        @if($actions)
                            <div class="modal-action">
                                {{ $actions }}
                            </div>
                        @endif
                    </div>

                    @if(!$persistent)
                        <form class="modal-backdrop" method="dialog">
                            <button type="submit">close</button>
                        </form>
                    @endif
                </dialog>
                @else
                <div
                    data-ui="modal-alpine-root"
                    x-data="{ isOpen: $wire.entangle(@js($attributes->wire('model')->value())).live, stackTick: 0, destroy() { $el._nerdikModalStopStack?.(); window.__nerdikOverlayModal?.forgetDialog?.($refs.dialog); } }"
                    x-init="
                        const overlay = () => window.__nerdikOverlayModal;
                        const syncDialog = (value) => overlay()?.syncDialog($refs.dialog, value, $nextTick);
                        const onStack = () => {
                            if (! $el.isConnected) {
                                $el._nerdikModalStopStack?.();
                                return;
                            }
                            try {
                                $data.stackTick++;
                            } catch {
                                $el._nerdikModalStopStack?.();
                            }
                        };
                        $el._nerdikModalStopStack = overlay()?.listenStack?.(onStack, $el);
                        if (typeof $el._nerdikModalStopStack !== 'function') {
                            const stackEvent = overlay()?.stackEvent ?? 'nerdik-modal-stack';
                            window.addEventListener(stackEvent, onStack);
                            $el._nerdikModalStopStack = () => window.removeEventListener(stackEvent, onStack);
                        }
                        $watch('$data.isOpen', (value) => {
                            if (! value) {
                                $dispatch('nerdik-modal-close');
                            } else {
                                $dispatch('nerdik-modal-open');
                            }

                            syncDialog(value);
                        });
                        const dialog = $refs.dialog;
                        dialog?.addEventListener('close', () => {
                            if (! $data.isOpen || overlay()?.isReordering?.(dialog)) {
                                return;
                            }

                            queueMicrotask(() => {
                                if ($data.isOpen && dialog && ! dialog.open) {
                                    if (overlay()?.recoverDialog) {
                                        overlay().recoverDialog(dialog, $nextTick);
                                    } else {
                                        syncDialog(true);
                                    }
                                }
                            });
                        });
                        dialog?.addEventListener('cancel', (event) => {
                            event.preventDefault();
                            @if($persistent)
                                return;
                            @endif
                            if (overlay()?.isTopDialog(dialog)) {
                                $data.isOpen = false;
                            }
                        });
                        syncDialog($data.isOpen);
                    "
                    @if(!$persistent)
                        @keydown.escape.window="if ($data.isOpen && ($data.stackTick >= 0) && window.__nerdikOverlayModal?.isTopDialog($refs.dialog)) { $data.isOpen = false }"
                    @endif
                >
                    <dialog
                        x-ref="dialog"
                        {{ $attributes->except('wire:model')->class(["modal"]) }}
                        x-bind:class="{'modal-open !animate-none': !!$data.isOpen}"
                        @if(!$withoutTrapFocus)
                            x-trap="!!$data.isOpen && $data.stackTick >= 0 && window.__nerdikOverlayModal?.isTopDialog($refs.dialog) !== false"
                            x-bind:inert="!$data.isOpen"
                        @endif
                    >
                        <div class="modal-box {{ $boxClass }}">
                            @if(!$persistent)
                                <form method="dialog" tabindex="-1">
                                    <x-mary-button class="btn-circle btn-sm btn-ghost absolute end-2 top-2 z-[999]" icon="o-x-mark" @click="$wire.{{ $attributes->wire('model')->value() }} = false" tabindex="-1" />
                                </form>
                            @endif

                            @if($title)
                                @if($hasTitleAddon)
                                    <div class="mb-5" data-ui="modal-title-with-addon">
                                        <div class="flex min-w-0 flex-wrap items-center gap-2 pe-10">
                                            <div class="min-w-0 -translate-y-1 truncate text-xl font-extrabold leading-none">{{ $title }}</div>
                                            <div class="min-w-0 max-w-full shrink" data-ui="modal-title-addon">{{ $titleAddon }}</div>
                                        </div>
                                        @if($subtitle)
                                            <div class="mt-1 text-sm text-base-content/50">{{ $subtitle }}</div>
                                        @endif
                                        @if($separator)
                                            <hr class="mt-3 border-t-[length:var(--border)] border-base-content/10" />
                                        @endif
                                    </div>
                                @else
                                    <x-mary-header :title="$title" :subtitle="$subtitle" size="text-xl" :separator="$separator" class="!mb-5" />
                                @endif
                            @endif

                            <div>
                                {{ $slot }}
                            </div>

                            @if($separator && $actions)
                                <hr class="border-t-[length:var(--border)] border-base-content/10 mt-5" />
                            @endif

                            @if($actions)
                                <div class="modal-action">
                                    {{ $actions }}
                                </div>
                            @endif
                        </div>

                        @if(!$persistent)
                            <form class="modal-backdrop" method="dialog">
                                <button @click="$wire.{{ $attributes->wire('model')->value() }} = false" type="button">close</button>
                            </form>
                        @endif
                    </dialog>
                </div>
                @endif
                HTML;
    }
}

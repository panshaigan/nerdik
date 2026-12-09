@props([
    'proposalId',
    'tooltip',
    'dataUi',
    'class' => 'btn-ghost btn-square btn-sm ui-tooltip-elevated',
])

<span
    class="relative z-[2] inline-flex overflow-visible"
    x-data="{ opening: false, proposalId: {{ (int) $proposalId }} }"
    x-on:proposal-discussion-opened.window="if (Number($event.detail?.proposalId) === proposalId) opening = false"
    x-on:proposal-discussion-failed.window="opening = false"
>
    <x-button
        type="button"
        {{ $attributes->class($class) }}
        :tooltip="$tooltip"
        :aria-label="$tooltip"
        wire:click="openProposalDiscussion({{ (int) $proposalId }})"
        x-on:click.stop="
            opening = true;
            window.dispatchEvent(new CustomEvent('proposal-discussion-opening', { detail: { proposalId } }));
        "
        data-ui="{{ $dataUi }}"
    >
        <span class="sr-only">{{ $tooltip }}</span>
        <span class="inline-flex h-5 w-5 items-center justify-center" aria-hidden="true">
            <span class="loading loading-spinner loading-sm" x-cloak x-show="opening"></span>
            <span x-show="! opening">
                <x-icon name="o-chat-bubble-left-right" class="h-5 w-5" />
            </span>
        </span>
    </x-button>
</span>

<div data-ui="my-proposals-index">
    <livewire:activity-proposals.proposal-discussion-sheet
        :initial-proposal-id="$proposalDiscussionId"
        :initial-focus-post-id="$proposalPostId"
        wire:key="my-proposals-discussion-sheet"
    />

    <x-page-header :title="__('ui.proposals.my_proposals')" />

    <div class="ui-content-card relative mb-4 min-w-0 overflow-visible rounded-2xl md:mb-6">
        <table class="table table-zebra w-full overflow-visible">
            <thead>
                <tr class="border-b-2 border-base-content/25 bg-base-300">
                    <th class="text-xs font-semibold uppercase tracking-wider text-base-content">
                        {{ __('ui.proposals.activity') }}
                    </th>
                    <th class="text-xs font-semibold uppercase tracking-wider text-base-content">
                        {{ __('ui.proposals.event') }}
                    </th>
                    <th class="text-xs font-semibold uppercase tracking-wider text-base-content">
                        {{ __('ui.proposals.status') }}
                    </th>
                    <th class="w-0"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($proposals as $proposal)
                    @php
                        $editUrl = $proposal->activity !== null
                            ? url_with_return(
                                route('activities.edit', $proposal->activity),
                                route('activity-proposals.index'),
                            )
                            : null;
                    @endphp
                    <tr
                        wire:key="my-proposal-row-{{ $proposal->id }}"
                        @class([
                            'row-hover relative',
                            'cursor-pointer' => $editUrl !== null,
                        ])
                    >
                        <td class="font-medium opacity-90">
                            @if ($editUrl !== null)
                                <a
                                    href="{{ $editUrl }}"
                                    wire:navigate
                                    class="text-inherit after:absolute after:inset-0 after:z-[1]"
                                    data-ui="my-proposal-open-activity"
                                >
                                    {{ $proposal->displaySubjectName() }}
                                </a>
                            @else
                                {{ $proposal->displaySubjectName() }}
                            @endif
                        </td>
                        <td class="opacity-80">
                            {{ $proposal->event->name }}
                            –
                            {{ format_date_in_user_tz($proposal->event->starts_at) }}
                        </td>
                        <td class="opacity-80">
                            @if ($proposal->acceptedSlot)
                                {{ __('ui.proposals.accepted_in_slot') }}: {{ $proposal->acceptedSlot->name }}
                            @else
                                {{ ucfirst($proposal->status->value) }}
                            @endif
                        </td>
                        <td class="relative z-[2] text-end">
                            <div class="flex justify-end gap-1">
                                @if ($proposal->isHostKind())
                                    @include('livewire.activity-proposals.partials.open-discussion-button', [
                                        'proposalId' => $proposal->id,
                                        'tooltip' => __('ui.proposals.open_discussion'),
                                        'dataUi' => 'my-proposal-open-discussion',
                                        'class' => 'btn-ghost btn-square btn-sm ui-tooltip-elevated my-proposal-discussion-tooltip',
                                    ])
                                @elseif ($proposal->isPlayerKind() && $proposal->status === \App\Enums\ActivityProposalStatus::Pending)
                                    <x-button
                                        type="button"
                                        class="btn-ghost btn-sm ui-tooltip-elevated text-error"
                                        wire:click="withdrawPlayerProposal({{ (int) $proposal->id }})"
                                        wire:confirm="{{ __('ui.player_proposals.withdraw_confirm') }}"
                                        wire:loading.attr="disabled"
                                        wire:target="withdrawPlayerProposal"
                                        :tooltip="__('ui.player_proposals.withdraw')"
                                        :aria-label="__('ui.player_proposals.withdraw')"
                                        data-ui="my-proposal-withdraw-player-game-request"
                                    >
                                        {{ __('ui.player_proposals.withdraw') }}
                                    </x-button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="text-center opacity-70">
                            {{ __('ui.proposals.no_proposals_yet') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

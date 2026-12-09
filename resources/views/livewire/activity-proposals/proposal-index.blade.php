<div class="py-12" data-ui="my-proposals-index">
    <livewire:activity-proposals.proposal-discussion-sheet wire:key="my-proposals-discussion-sheet" />

    <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
        <div class="overflow-hidden rounded-lg border border-base-300 bg-base-100 shadow-sm">
            <div class="overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>{{ __('ui.proposals.activity') }}</th>
                            <th>{{ __('ui.proposals.event') }}</th>
                            <th>{{ __('ui.proposals.status') }}</th>
                            <th class="w-0"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($proposals as $proposal)
                            <tr wire:key="my-proposal-row-{{ $proposal->id }}">
                                <td class="font-medium opacity-90">{{ $proposal->displaySubjectName() }}</td>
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
                                <td class="text-end">
                                    <x-button
                                        type="button"
                                        class="btn-ghost btn-square btn-sm ui-tooltip-elevated"
                                        :tooltip="__('ui.proposals.open_discussion')"
                                        :aria-label="__('ui.proposals.open_discussion')"
                                        wire:click="openProposalDiscussion({{ $proposal->id }})"
                                        data-ui="my-proposal-open-discussion"
                                    >
                                        <span class="sr-only">{{ __('ui.proposals.open_discussion') }}</span>
                                        <x-icon name="o-chat-bubble-left-right" class="h-5 w-5" />
                                    </x-button>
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
    </div>
</div>
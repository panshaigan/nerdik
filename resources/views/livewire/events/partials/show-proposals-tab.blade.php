<div
    id="ui-event-show-pending-proposals"
    wire:key="event-show-pending-proposals-{{ $organizerProposalRefreshTick }}-{{ $pendingProposals->count() }}-{{ $ignoredProposals->count() }}-{{ $showIgnoredProposals ? '1' : '0' }}"
    class="ui-event-show-pending-proposals p-4 sm:p-6"
    data-ui="event-show-pending-proposals"
>
    @if ($pendingProposals->isNotEmpty())
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3" data-ui="event-show-proposals-header">
            <h3 class="text-lg font-semibold text-base-content">{{ __('ui.events.pending_proposals') }}</h3>
            @if ($ignoredProposals->isNotEmpty())
                <x-button
                    type="button"
                    class="btn-ghost btn-sm shrink-0 ui-tooltip-elevated event-show-proposal-tooltip"
                    :tooltip="$showIgnoredProposals ? __('ui.events.hide_ignored_proposals') : __('ui.events.show_ignored_proposals')"
                    :aria-label="$showIgnoredProposals ? __('ui.events.hide_ignored_proposals') : __('ui.events.show_ignored_proposals')"
                    wire:click="toggleIgnoredProposals"
                    data-ui="event-show-proposals-toggle-ignored"
                >
                    @if ($showIgnoredProposals)
                        <x-icon name="o-eye" class="h-5 w-5" />
                        <span>{{ __('ui.events.hide_ignored_proposals') }}</span>
                    @else
                        <x-icon name="o-eye-slash" class="h-5 w-5" />
                        <span>{{ __('ui.events.show_ignored_proposals') }}</span>
                    @endif
                </x-button>
            @endif
        </div>
        <ul class="divide-y divide-primary/15">
            @foreach ($pendingProposals as $proposal)
            @php
                $pa = $proposal->activity;
                $proposalBadgeItems = $proposalBadgeItemsByProposalId[(int) $proposal->id] ?? [];
                $freeSlots = $freeSlotsAllForProposals->filter(fn ($s) => $s->fitsProposalActivity($pa))->values();
                $canAcceptWithExistingSlot = $freeSlotsAllForProposals->isNotEmpty() && $freeSlots->isNotEmpty();
                $canAcceptByCreatingSlot = $freeSlotsAllForProposals->isEmpty();
            @endphp
            <li class="mb-3 space-y-3 rounded-xl border border-primary/25 bg-base-200/40 p-4 sm:p-6">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between sm:gap-4">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                            <span class="relative inline-block min-w-0 max-w-full">
                                <button
                                    type="button"
                                    wire:click.preserve-scroll="openActivityPreview({{ (int) $pa->id }})"
                                    class="link link-primary min-w-0 break-words text-left text-lg font-medium"
                                    data-ui="event-show-proposal-open-activity-preview"
                                >
                                    {{ $pa->name }}
                                </button>
                            </span>
                            @if ($proposal->creator !== null)
                                <span class="text-sm text-base-content/70">{{ __('ui.common.by') }}</span>
                                <x-user-badge
                                    :user="$proposal->creator"
                                    size="sm"
                                    name-class="text-sm font-medium text-base-content/80"
                                    class="min-w-0 max-w-full"
                                    :contact-wire-key="'event-proposal-'.$proposal->id"
                                />
                            @endif
                        </div>
                    </div>
                    <div
                        class="flex w-full min-w-0 flex-col gap-2 sm:w-auto sm:min-w-[12rem] sm:max-w-[min(100%,28rem)] sm:shrink sm:flex-row sm:items-center sm:justify-end sm:gap-2"
                        data-ui="event-show-proposal-actions"
                    >
                        @if ($canAcceptByCreatingSlot)
                            <span class="min-w-0 text-sm text-base-content/55 sm:flex-1">{{ __('ui.events.accept_proposal_create_slot_hint') }}</span>
                        @elseif ($freeSlots->isEmpty())
                            <span class="min-w-0 text-sm text-base-content/55 sm:flex-1">{{ __('ui.events.no_compatible_slots') }}</span>
                        @else
                            <div
                                class="w-full min-w-0 sm:flex-1"
                                wire:key="proposal-accept-{{ $proposal->id }}"
                                data-ui="event-show-proposal-slot-select"
                            >
                                <label class="select select-sm w-full min-w-0">
                                    <select
                                        wire:model="proposalAcceptSlotId.{{ $proposal->id }}"
                                        class="w-full min-w-0"
                                        data-ui="event-show-proposal-slot-native"
                                    >
                                        <option value="">{{ __('ui.events.choose_slot_or_auto') }}</option>
                                        @foreach ($freeSlots as $acceptSlot)
                                            <option value="{{ $acceptSlot->id }}">
                                                {{ $acceptSlot->proposalAcceptOptionLabel() }}
                                            </option>
                                        @endforeach
                                    </select>
                                </label>
                                @error('proposalAcceptSlot.'.$proposal->id)
                                    <div class="text-error">{{ $message }}</div>
                                @enderror
                            </div>
                        @endif
                        <div class="flex shrink-0 items-center gap-2" data-ui="event-show-proposal-action-buttons">
                            @if ($canAcceptWithExistingSlot)
                                <x-button
                                    type="button"
                                    class="btn-success btn-square btn-sm shrink-0 ui-tooltip-elevated event-show-proposal-tooltip"
                                    :tooltip="__('ui.events.accept')"
                                    :aria-label="__('ui.events.accept')"
                                    wire:click="acceptPendingProposal({{ $proposal->id }})"
                                    wire:loading.attr="disabled"
                                    data-ui="event-show-proposal-accept"
                                >
                                    <span class="sr-only">{{ __('ui.events.accept') }}</span>
                                    <x-icon name="o-check" class="h-5 w-5" />
                                </x-button>
                            @elseif ($canAcceptByCreatingSlot)
                                <x-button
                                    type="button"
                                    class="btn-success btn-square btn-sm shrink-0 ui-tooltip-elevated event-show-proposal-tooltip"
                                    :tooltip="__('ui.events.accept')"
                                    :aria-label="__('ui.events.accept')"
                                    wire:click="openAcceptCreateSlotModal({{ $proposal->id }})"
                                    wire:loading.attr="disabled"
                                    data-ui="event-show-proposal-accept-create-slot"
                                >
                                    <span class="sr-only">{{ __('ui.events.accept') }}</span>
                                    <x-icon name="o-check" class="h-5 w-5" />
                                </x-button>
                            @endif
                            <x-button
                                type="button"
                                class="btn-error btn-square btn-sm shrink-0 ui-tooltip-elevated event-show-proposal-tooltip"
                                :tooltip="__('ui.events.reject')"
                                :aria-label="__('ui.events.reject')"
                                wire:click="rejectPendingProposal({{ $proposal->id }})"
                                wire:loading.attr="disabled"
                                data-ui="event-show-proposal-reject"
                            >
                                <span class="sr-only">{{ __('ui.events.reject') }}</span>
                                <x-icon name="o-x-mark" class="h-5 w-5" />
                            </x-button>
                            <x-button
                                type="button"
                                class="btn-ghost btn-square btn-sm shrink-0 ui-tooltip-elevated event-show-proposal-tooltip"
                                :tooltip="__('ui.proposals.open_discussion_with_host')"
                                :aria-label="__('ui.proposals.open_discussion_with_host')"
                                wire:click="openProposalDiscussion({{ $proposal->id }})"
                                data-ui="event-show-proposal-discussion"
                            >
                                <span class="sr-only">{{ __('ui.proposals.open_discussion_with_host') }}</span>
                                <x-icon name="o-chat-bubble-left-right" class="h-5 w-5" />
                            </x-button>
                            <x-button
                                type="button"
                                class="btn-ghost btn-square btn-sm shrink-0 ui-tooltip-elevated event-show-proposal-tooltip"
                                :tooltip="__('ui.events.ignore')"
                                :aria-label="__('ui.events.ignore')"
                                wire:click="ignorePendingProposal({{ $proposal->id }})"
                                wire:loading.attr="disabled"
                                data-ui="event-show-proposal-ignore"
                            >
                                <span class="sr-only">{{ __('ui.events.ignore') }}</span>
                                <x-icon name="o-eye-slash" class="h-5 w-5" />
                            </x-button>
                        </div>
                    </div>
                </div>
                @include('livewire.events.partials.show-proposal-row-details', [
                    'proposal' => $proposal,
                    'proposalBadgeItems' => $proposalBadgeItems,
                    'pa' => $pa,
                ])
            </li>
            @endforeach
        </ul>
    @endif

    @if ($pendingProposals->isEmpty() && $ignoredProposals->isNotEmpty() && ! $showIgnoredProposals)
        <div class="mb-4 flex flex-wrap items-center justify-end gap-3" data-ui="event-show-proposals-header">
            <x-button
                type="button"
                class="btn-ghost btn-sm shrink-0 ui-tooltip-elevated event-show-proposal-tooltip"
                :tooltip="__('ui.events.show_ignored_proposals')"
                :aria-label="__('ui.events.show_ignored_proposals')"
                wire:click="toggleIgnoredProposals"
                data-ui="event-show-proposals-toggle-ignored"
            >
                <x-icon name="o-eye-slash" class="h-5 w-5" />
                <span>{{ __('ui.events.show_ignored_proposals') }}</span>
            </x-button>
        </div>
    @endif

    @if ($showIgnoredProposals && $ignoredProposals->isNotEmpty())
        <div
            @class([
                'mb-4 flex flex-wrap items-center justify-between gap-3',
                'mt-8' => $pendingProposals->isNotEmpty(),
            ])
            data-ui="event-show-proposals-header"
        >
            <h3 class="text-lg font-semibold text-base-content">{{ __('ui.events.ignored_proposals') }}</h3>
            @if ($pendingProposals->isEmpty())
                <x-button
                    type="button"
                    class="btn-ghost btn-sm shrink-0 ui-tooltip-elevated event-show-proposal-tooltip"
                    :tooltip="__('ui.events.hide_ignored_proposals')"
                    :aria-label="__('ui.events.hide_ignored_proposals')"
                    wire:click="toggleIgnoredProposals"
                    data-ui="event-show-proposals-toggle-ignored"
                >
                    <x-icon name="o-eye" class="h-5 w-5" />
                    <span>{{ __('ui.events.hide_ignored_proposals') }}</span>
                </x-button>
            @endif
        </div>
        <ul class="divide-y divide-primary/15" data-ui="event-show-ignored-proposals">
            @foreach ($ignoredProposals as $proposal)
                @php
                    $pa = $proposal->activity;
                    $proposalBadgeItems = $proposalBadgeItemsByProposalId[(int) $proposal->id] ?? [];
                @endphp
                <li
                    class="mb-3 space-y-3 rounded-xl border border-base-300 bg-base-200/25 p-4 sm:p-6"
                    wire:key="ignored-proposal-{{ $proposal->id }}"
                >
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between sm:gap-4">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                <span class="relative inline-block min-w-0 max-w-full">
                                    <button
                                        type="button"
                                        wire:click.preserve-scroll="openActivityPreview({{ (int) $pa->id }})"
                                        class="link link-primary min-w-0 break-words text-left text-lg font-medium"
                                        data-ui="event-show-ignored-proposal-open-activity-preview"
                                    >
                                        {{ $pa->name }}
                                    </button>
                                </span>
                                @if ($proposal->creator !== null)
                                    <span class="text-sm text-base-content/70">{{ __('ui.common.by') }}</span>
                                    <x-user-badge
                                        :user="$proposal->creator"
                                        size="sm"
                                        name-class="text-sm font-medium text-base-content/80"
                                        class="min-w-0 max-w-full"
                                        :contact-wire-key="'event-proposal-ignored-'.$proposal->id"
                                    />
                                @endif
                            </div>
                        </div>
                        <div
                            class="flex shrink-0 items-center justify-end"
                            data-ui="event-show-ignored-proposal-actions"
                        >
                            <x-button
                                type="button"
                                class="btn-ghost btn-square btn-sm shrink-0 ui-tooltip-elevated event-show-proposal-tooltip"
                                :tooltip="__('ui.proposals.open_discussion_with_host')"
                                :aria-label="__('ui.proposals.open_discussion_with_host')"
                                wire:click="openProposalDiscussion({{ $proposal->id }})"
                                data-ui="event-show-ignored-proposal-discussion"
                            >
                                <span class="sr-only">{{ __('ui.proposals.open_discussion_with_host') }}</span>
                                <x-icon name="o-chat-bubble-left-right" class="h-5 w-5" />
                            </x-button>
                            <x-button
                                type="button"
                                class="btn-ghost btn-square btn-sm shrink-0 ui-tooltip-elevated event-show-proposal-tooltip"
                                :tooltip="__('ui.events.unignore')"
                                :aria-label="__('ui.events.unignore')"
                                wire:click="unignoreProposal({{ $proposal->id }})"
                                wire:loading.attr="disabled"
                                data-ui="event-show-proposal-unignore"
                            >
                                <span class="sr-only">{{ __('ui.events.unignore') }}</span>
                                <x-icon name="o-eye" class="h-5 w-5" />
                            </x-button>
                        </div>
                    </div>
                    @include('livewire.events.partials.show-proposal-row-details', [
                        'proposal' => $proposal,
                        'proposalBadgeItems' => $proposalBadgeItems,
                        'pa' => $pa,
                    ])
                </li>
            @endforeach
        </ul>
    @endif
</div>
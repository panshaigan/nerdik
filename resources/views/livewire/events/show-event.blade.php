@php
    $title = $event->name;
    $eventDateSummary = format_date_range_compact($event->starts_at, $event->ends_at);
    $eventPlaceSummary = $event->compactPlaceSummary();
    $quietMetaLinkClass = 'text-base-content/70 hover:text-base-content hover:underline';
    $entityNameLinkClass = 'text-base-content hover:underline';
@endphp
<div
    class="relative"
    data-show-event-id="{{ $event->id }}"
    data-show-event-activity-ids='@json($attachedActivityIds)'
>
    <x-listing-show-page-background
        :picture="$coverPicture"
        data-ui="event-show-page-background"
    />

    {{-- Sticky title parent must wrap summary + hero or stickiness ends when the summary card leaves. --}}
    <div class="ui-show-sticky-scope relative z-0">
    <x-ui.show-sticky-title
        :title="$title"
        class="mt-5 sm:mx-6 lg:mx-8"
        data-ui="event-show-sticky-title"
    >
        @if ($event->isCancelled())
            <x-slot:suffix>
                <x-popover class="inline-flex transition-none" position="bottom" offset="8">
                    <x-slot:trigger>
                        <x-badge
                            :value="__('ui.events.cancelled_short')"
                            icon="o-x-circle"
                            class="badge-warning badge-sm shrink-0 font-semibold normal-case"
                            data-ui="event-show-cancelled-badge"
                            :title="__('ui.events.cancelled_badge')"
                        />
                    </x-slot:trigger>
                    <x-slot:content class="max-w-sm text-sm text-base-content">
                        <div class="space-y-2">
                            @if (filled($event->cancel_reason))
                                <p>
                                    <span class="font-semibold">{{ __('ui.activities.cancel_reason_label') }}:</span>
                                    <span class="mt-0.5 block">{{ $event->cancel_reason }}</span>
                                </p>
                            @endif
                            <p>
                                <span class="font-semibold">{{ __('ui.events.cancellation_popover_who') }}:</span>
                                <span class="mt-0.5 block">{{ $event->canceller?->displayName() ?? __('ui.common.unknown_user') }}</span>
                            </p>
                            <p>
                                <span class="font-semibold">{{ __('ui.events.cancellation_popover_when') }}:</span>
                                <span class="mt-0.5 block">{{ $event->cancelled_at ? format_datetime_in_user_tz($event->cancelled_at) : '—' }}</span>
                            </p>
                        </div>
                    </x-slot:content>
                </x-popover>
            </x-slot:suffix>
        @endif
    </x-ui.show-sticky-title>

    <x-page-header
        :user="$event->creator"
        :organization="$event?->organization"
        class="ui-content-card ui-show-summary-card ui-show-summary-body-only !my-0 sm:mx-6 lg:mx-8"
        data-ui="event-show-summary"
    >
        <x-slot:subtitle>
            <div class="space-y-2" data-ui="event-show-meta">
                <div class="space-y-1" data-ui="event-show-when-where">
                    <div>
                        <x-icon name="o-map-pin" class="inline h-4 w-4 align-text-bottom text-base-content/50" />
                        <x-browse.place-search-links
                            :places="\App\Support\Browse\BrowseSearchUrl::eventPlaceLinks($event)"
                            :fallback="$eventPlaceSummary"
                            :link-class="$quietMetaLinkClass"
                        />
                    </div>
                    <div>
                        <x-icon name="o-calendar" class="inline h-4 w-4 align-text-bottom text-base-content/50" />
                        <span class="text-base-content/70">{{ $eventDateSummary }}</span>
                    </div>
                </div>
                @if ($event->eventSeries)
                    <div class="mt-3 flex flex-wrap items-center justify-center gap-1 md:justify-start" data-ui="event-show-series-link">
                        @if ($previousInSeries)
                            <a
                                href="{{ route('events.show', $previousInSeries) }}"
                                wire:navigate
                                @class([
                                    'btn btn-ghost btn-square h-11 w-11 min-h-11 shrink-0',
                                    'opacity-50' => $previousInSeries->isCancelled(),
                                ])
                                aria-label="{{ __('ui.events.series_previous') }}: {{ $previousInSeries->name }}"
                                data-ui="event-show-series-prev"
                            >
                                <x-icon name="o-chevron-left" class="h-4 w-4" />
                            </a>
                        @endif
                        <span class="min-w-0 truncate text-base-content/70">
                            {{ __('ui.events.series_label') }}:
                            <a
                                href="{{ route('event-series.show', $event->eventSeries) }}"
                                wire:navigate
                                @class([$entityNameLinkClass])
                            >{{ $event->eventSeries->name }}</a>
                        </span>
                        @if ($nextInSeries)
                            <a
                                href="{{ route('events.show', $nextInSeries) }}"
                                wire:navigate
                                @class([
                                    'btn btn-ghost btn-square h-11 w-11 min-h-11 shrink-0',
                                    'opacity-50' => $nextInSeries->isCancelled(),
                                ])
                                aria-label="{{ __('ui.events.series_next') }}: {{ $nextInSeries->name }}"
                                data-ui="event-show-series-next"
                            >
                                <x-icon name="o-chevron-right" class="h-4 w-4" />
                            </a>
                        @endif
                    </div>
                @endif
            </div>
        </x-slot:subtitle>

        @if (($canShowPlanActivityProposalUi ?? false) || auth()->check())
            <x-slot:info>
                <div class="space-y-3" data-ui="event-show-info-middle">
                    @if ($canShowPlanActivityProposalUi ?? false)
                        @php
                            $headerProposeReturnPath = route('events.show', ['event' => $event, 'tab' => 'plan'], false);
                            $headerHostProposeUrl = url_with_return(
                                route('activities.create', ['proposal_event_id' => $event->id]),
                                $headerProposeReturnPath,
                            );
                        @endphp
                        <div class="flex justify-center" data-ui="event-show-header-propose">
                            <x-ui.propose-activity-menu
                                :event-id="$event->id"
                                :label="__('ui.events.want_to_propose_activity', ['types' => $proposalTypesPhrase])"
                                :host-href="$headerHostProposeUrl"
                                :guest-return-path="$headerProposeReturnPath"
                                data-ui="event-show-header-propose-menu"
                            />
                        </div>
                    @endif
                    @auth
                        <livewire:events.event-show-my-player-game-requests
                            :event-id="$eventId"
                            wire:key="event-my-player-game-requests-{{ $eventId }}"
                        />
                    @endauth
                </div>
            </x-slot:info>
        @endif

        <x-slot:act>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2" data-ui="event-show-info">
                <x-ui.show-header-stat
                    :title="__('ui.events.confirmed_participants')"
                    :value="$confirmedParticipantsCount.'/'.$availablePlacesLabel"
                    icon="o-users"
                    data-ui="event-show-participants-stat"
                />
                <x-ui.show-header-stat
                    :title="__('ui.events.confirmed_activities')"
                    :value="(string) $confirmedActivitiesCount"
                    icon="o-puzzle-piece"
                    data-ui="event-show-activities-stat"
                />
                <div class="ml-auto shrink-0" data-ui="event-show-follow">
                    <x-ui.follow-interest-button
                        :has-interest="$hasInterest"
                        :count="$interestedPeopleCount"
                        data-ui-prefix="event-show"
                    />
                </div>
            </div>
        </x-slot:act>
    </x-page-header>

    <div
        id="ui-event-show-hero"
        class="ui-event-show-hero ui-content-card relative mt-4 min-h-[min(32rem,70dvh)] mb-4 sm:mt-6 md:mb-6"
    >
        <x-ui.tabs-with-toolbar
            wire:model.live.preserve-scroll="tab"
            label-div-class="flex gap-5 px-3 pt-1"
            label-class="tab tab-lifted tab-md !px-0 !py-2 pb-2 text-sm font-semibold text-base-content/70 hover:text-base-content"
            active-class="!text-base-content border-b border-primary text-primary"
            tabs-class="w-full"
            toolbar-wrapper-class="flex shrink-0 items-center gap-1 px-2 sm:px-3"
            data-ui="event-show-tabs"
        >
            <x-slot:toolbar>
                <div class="flex shrink-0 items-center gap-1" data-ui="event-show-tabs-toolbar">
                    @if ($sharePayload)
                        <x-ui.share-menu :payload="$sharePayload" />
                    @endif
                    @if ($calendarPayload)
                        <x-ui.calendar-menu :payload="$calendarPayload" />
                    @endif
                    @auth
                        @if ($canManageEvent)
                            <x-ui.overflow-menu
                                icon="o-cog-6-tooth"
                                :label="__('ui.common.manage')"
                                panel-class="w-64"
                                data-ui="event-show-manage"
                            >
                                @if (! $event->isCancelled())
                                    <x-ui.overflow-menu-item
                                        id="ui-event-show-schedule-activity"
                                        icon="o-play"
                                        class="ui-action ui-action-schedule-activity"
                                        wire:click.stop="openScheduleActivityModal"
                                        wire:loading.attr="disabled"
                                        wire:target="openScheduleActivityModal"
                                        data-ui="event-show-schedule-activity"
                                    >
                                        <span wire:loading.remove wire:target="openScheduleActivityModal">
                                            {{ __('ui.events.schedule_activity_action') }}
                                        </span>
                                        <span wire:loading wire:target="openScheduleActivityModal" class="inline-flex items-center gap-2">
                                            <span class="loading loading-spinner loading-xs" aria-hidden="true"></span>
                                            {{ __('ui.common.loading') }}
                                        </span>
                                    </x-ui.overflow-menu-item>
                                @endif
                                <x-ui.overflow-menu-item
                                    id="ui-event-show-create-slots"
                                    icon="o-plus"
                                    class="ui-action ui-action-create-slots"
                                    wire:click.stop="openSlotCreateModal"
                                    wire:loading.attr="disabled"
                                    wire:target="openSlotCreateModal"
                                    data-ui="event-show-create-slots"
                                >
                                    {{ __('ui.slots.create_slots') }}
                                </x-ui.overflow-menu-item>
                                <x-ui.overflow-menu-item
                                    icon="o-link"
                                    wire:click.stop="openAddEntityLink"
                                    data-ui="event-show-add-link"
                                >
                                    {{ __('ui.entity_links.add_action') }}
                                </x-ui.overflow-menu-item>
                                <x-ui.overflow-menu-item
                                    icon="o-printer"
                                    :href="route('events.participants.pdf', $event)"
                                    external
                                    data-ui="event-show-print-participants"
                                >
                                    {{ __('ui.pdf.roster.print_action') }}
                                </x-ui.overflow-menu-item>
                                <x-ui.overflow-menu-item
                                    icon="o-pencil"
                                    :href="url_with_return(route('events.edit', $event))"
                                    data-ui="event-show-edit-open"
                                >
                                    {{ __('ui.common.edit') }}
                                </x-ui.overflow-menu-item>
                                <x-ui.overflow-menu-item
                                    icon="o-square-2-stack"
                                    :href="route('events.create', ['duplicate' => $event->slug])"
                                    data-ui="event-show-duplicate-open"
                                >
                                    {{ __('ui.events.duplicate_action') }}
                                </x-ui.overflow-menu-item>
                                @if (! $event->isCancelled())
                                    @if (($eventSignupPressureBlocksDelete ?? false))
                                        <x-ui.overflow-menu-item
                                            icon="o-x-circle"
                                            class="text-error"
                                            wire:click="confirmCancelEvent"
                                            data-ui="event-show-cancel-event"
                                        >
                                            {{ __('ui.events.cancel_action') }}
                                        </x-ui.overflow-menu-item>
                                    @else
                                        <x-ui.overflow-menu-item
                                            icon="o-trash"
                                            class="text-error"
                                            wire:click="confirmDeleteEvent"
                                            data-ui="event-show-delete"
                                        >
                                            {{ __('ui.common.delete') }}
                                        </x-ui.overflow-menu-item>
                                    @endif
                                @else
                                    <x-ui.overflow-menu-item
                                        icon="o-arrow-uturn-left"
                                        wire:click="confirmReopenEvent"
                                        data-ui="event-show-reopen-event"
                                    >
                                        {{ __('ui.events.reopen_action') }}
                                    </x-ui.overflow-menu-item>
                                    @if (($eventSignupPressureBlocksDelete ?? false))
                                        <x-ui.overflow-menu-item
                                            icon="o-trash"
                                            class="text-error"
                                            wire:click="confirmDeleteEvent"
                                            data-ui="event-show-delete-after-cancel"
                                        >
                                            {{ __('ui.common.delete') }}
                                        </x-ui.overflow-menu-item>
                                    @endif
                                @endif
                            </x-ui.overflow-menu>
                        @endif
                    @endauth
                </div>
            </x-slot:toolbar>

            <x-tab name="plan" :label="__('ui.events.show_plan')" class="!p-0" data-ui="event-show-tab-plan" icon="o-calendar-days">
                @if (in_array('plan', $mountedTabs, true))
                    <livewire:events.event-show-plan-tab
                        :event-id="$eventId"
                        :active-tab="$tab"
                        :attached-activity-ids="$attachedActivityIds"
                        :shell-interested-activity-ids="$interestedActivityIds"
                        wire:key="event-plan-{{ $eventId }}"
                    />
                @else
                    @include('livewire.partials.series-tab-loading-placeholder', [
                        'dataUi' => 'event-show-tab-plan-loading',
                    ])
                @endif
            </x-tab>

            <x-tab name="map" :label="__('ui.events.show_map')" class="!p-0" data-ui="event-show-tab-map" icon="o-map-pin">
                @if (in_array('map', $mountedTabs, true))
                    <livewire:events.event-show-map-tab
                        defer
                        :event-id="$eventId"
                        :active-tab="$tab"
                        wire:key="event-map-{{ $eventId }}"
                    />
                @else
                    @include('livewire.partials.series-tab-loading-placeholder', [
                        'dataUi' => 'event-show-tab-map-loading',
                    ])
                @endif
            </x-tab>

            @if ($canManageEvent && $hasOrganizerPlayerProposalInbox)
                <x-tab
                    name="player-proposals"
                    :label="$playerProposalsTabLabel"
                    class="!p-0"
                    data-ui="event-show-tab-player-proposals"
                    icon="o-puzzle-piece"
                >
                    @if (in_array('player-proposals', $mountedTabs, true))
                        <livewire:events.event-show-player-proposals-tab
                            lazy
                            :event-id="$eventId"
                            :active-tab="$tab"
                            wire:key="event-player-proposals-{{ $eventId }}"
                        />
                    @else
                        @include('livewire.partials.series-tab-loading-placeholder', [
                            'dataUi' => 'event-show-tab-player-proposals-loading',
                        ])
                    @endif
                </x-tab>
            @endif

            @if ($canManageEvent && $hasOrganizerProposalInbox)
                <x-tab
                    name="proposals"
                    :label="__('ui.events.show_proposals')"
                    :badge="$hasPendingProposals ? (string) $pendingProposalsCount : null"
                    badge-class="badge-primary"
                    class="!p-0"
                    data-ui="event-show-tab-proposals"
                    icon="o-clipboard-document-list"
                >
                    @if (in_array('proposals', $mountedTabs, true))
                        <livewire:events.event-show-proposals-tab
                            lazy
                            :event-id="$eventId"
                            :active-tab="$tab"
                            wire:key="event-proposals-{{ $eventId }}"
                        />
                    @else
                        @include('livewire.partials.series-tab-loading-placeholder', [
                            'dataUi' => 'event-show-tab-proposals-loading',
                        ])
                    @endif
                </x-tab>
            @endif

            @if ($showDiscussionTab)
                <x-tab name="discussion" :label="$discussionTabLabel" class="!p-0" data-ui="event-show-tab-discussion" icon="o-chat-bubble-left-right">
                    @if (in_array('discussion', $mountedTabs, true))
                        <livewire:discussions.discussion-panel
                            discussable-type="event"
                            :discussable-id="$eventId"
                            :focus-post-id="$post"
                            wire:key="event-discussion-{{ $eventId }}"
                        />
                    @else
                        @include('livewire.partials.series-tab-loading-placeholder', [
                            'dataUi' => 'event-show-tab-discussion-loading',
                        ])
                    @endif
                </x-tab>
            @endif

        </x-ui.tabs-with-toolbar>
    </div>
    </div>

    @if ($canManageEvent ?? false)
        <livewire:activity-proposals.proposal-discussion-sheet
            :initial-proposal-id="$proposal_discussion"
            :initial-focus-post-id="$proposal_post"
            wire:key="event-proposal-discussion-sheet-{{ $eventId }}"
        />
    @endif

    @if ($canManageEvent ?? false)
        <livewire:entity-links.manage-entity-links
            :linkable="$event"
            :show-list="false"
            :listen-for-open-add="true"
            instance-suffix="shell"
            data-ui="event-show-entity-links-shell"
            :key="'event-entity-links-shell-'.$event->id"
        />
        @include('slots.partials.create-modal-shell', [
            'event' => $event,
            'slotMassVenues' => $slotMassVenues,
            'slotMassRoomsByVenueId' => $slotMassRoomsByVenueId,
            'slotBaseNameSuggestions' => $slotBaseNameSuggestions,
            'slotNameSuggestions' => $slotNameSuggestions ?? [],
        ])
        @if (! $event->isCancelled())
            <livewire:events.create-scheduled-activity-form
                :event-id="$eventId"
                wire:key="schedule-activity-{{ $eventId }}"
            />
        @endif
    @endif
    @include('slots.partials.edit-modal-shell')
    <livewire:events.event-show-activity-preview-modal
        :event-id="$eventId"
        wire:key="event-activity-preview-modal-{{ $eventId }}"
    />

    @if ($canShowPlanActivityProposalUi ?? false)
        <livewire:activity-proposals.create-player-proposal-form
            :event-id="$eventId"
            wire:key="player-proposal-{{ $eventId }}"
        />
    @endif

    <x-ui.confirm-modal
        wire:model="confirmModalOpen"
        :title="$confirmModalTitle"
        :message="$confirmModalMessage"
        confirm-action="runConfirmedAction"
    >
        @if ($pendingAction === 'cancel_event')
            <div class="form-control">
                <label class="label">
                    <span class="label-text">{{ __('ui.activities.cancel_reason_label') }}</span>
                </label>
                <textarea
                    class="textarea textarea-bordered w-full"
                    rows="4"
                    wire:model.defer="eventCancelReason"
                ></textarea>
                @error('eventCancelReason')
                    <div class="mt-2 text-xs text-error">{{ $message }}</div>
                @enderror
            </div>
        @endif
    </x-ui.confirm-modal>
</div>

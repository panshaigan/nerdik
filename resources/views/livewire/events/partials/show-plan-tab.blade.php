<div
    id="ui-event-show-slots"
    class="ui-event-show-slots p-0 sm:p-6"
    data-ui="event-show-slots"
    @if ($canManageEvent ?? false) data-plan-sort-enabled="1" @endif
    x-data="{
        selectedProposalSlotIds: $wire.entangle('proposalSlotIds'),
        proposeActivityBaseUrl: @js(url_with_return(route('activities.create'), route('events.show', ['event' => $event, 'tab' => 'plan'], false))),
        proposeReturnPath: @js(route('events.show', ['event' => $event, 'tab' => 'plan'], false)),
        proposalEventId: {{ (int) $event->id }},
        toggleProposalSlot(slotId) {
            const normalizedIds = this.selectedProposalSlotIds.map((id) => Number(id));

            if (normalizedIds.includes(slotId)) {
                this.selectedProposalSlotIds = normalizedIds.filter((id) => id !== slotId);
            } else {
                this.selectedProposalSlotIds = [...normalizedIds, slotId];
            }
        },
        proposeActivityHref() {
            const params = new URLSearchParams();
            params.set('proposal_event_id', String(this.proposalEventId));
            params.set('return', this.proposeReturnPath);
            for (const id of this.selectedProposalSlotIds.map((id) => Number(id))) {
                params.append('proposal_slot_ids[]', String(id));
            }

            const base = this.proposeActivityBaseUrl.split('?')[0];
            const existing = new URLSearchParams(this.proposeActivityBaseUrl.includes('?') ? this.proposeActivityBaseUrl.split('?')[1] : '');
            for (const [key, value] of params.entries()) {
                existing.set(key, value);
            }

            return base + '?' + existing.toString();
        }
    }"
    x-effect="Alpine.store('eventPlanProposeHref', proposeActivityHref())"
>
    @php
        $hasEventDescription = filled(rich_text_excerpt($event->description));
        $hasEnrollmentWindows = $event->enrollmentWindows->isNotEmpty();
        $hasEntityLinks = $event->links->isNotEmpty() || ($canManageEvent ?? false);
        $proposeReturnPath = route('events.show', ['event' => $event, 'tab' => 'plan'], false);
        $guestProposeLoginUrl = login_url($proposeReturnPath);
    @endphp

    @if ($hasEventDescription || $hasEnrollmentWindows || $hasEntityLinks)
        <div class="py-2" data-ui="event-show-plan-meta">
            <x-collapse
                class="border border-primary/25 bg-base-200/40"
                separator
                :open="! $activeEnrollmentWindow"
                data-ui="event-show-plan-info"
            >
                <x-slot:heading>
                    <span class="inline-flex flex-wrap items-center gap-2">
                        <span class="text-base font-semibold text-base-content">{{ __('ui.events.show_info') }}</span>
                        @if ($activeEnrollmentWindow)
                            <span class="badge badge-success badge-sm shrink-0" data-ui="event-show-plan-info-enrollment-badge">
                                {{ __('ui.events.enrollment_window_active_badge') }}
                            </span>
                        @endif
                    </span>
                </x-slot:heading>
                <x-slot:content>
                    @if ($hasEventDescription)
                        <div class="rich-text-content text-base-content/80 p-1" data-ui="event-show-plan-info-description">
                            {!! rich_text($event->description, prioritizeFirstImage: true) !!}
                        </div>
                    @endif

                    @if ($hasEntityLinks)
                        <div
                            @class(['mt-2' => $hasEventDescription])
                            data-ui="event-show-plan-links"
                        >
                            <livewire:entity-links.manage-entity-links
                                :linkable="$event"
                                :show-list="true"
                                :listen-for-open-add="false"
                                instance-suffix="plan"
                                appearance="default"
                                data-ui="event-show-entity-links"
                                :key="'event-entity-links-plan-'.$event->id"
                            />
                        </div>
                    @endif

                    @if ($hasEnrollmentWindows)
                        <div @class(['mt-2' => $hasEventDescription || $hasEntityLinks]) data-ui="event-show-plan-enrollment">
                            @include('livewire.events.partials.show-plan-enrollment-windows', [
                                'event' => $event,
                                'activeEnrollmentWindow' => $activeEnrollmentWindow,
                            ])
                        </div>
                    @endif
                </x-slot:content>
            </x-collapse>
        </div>
    @endif

    @auth
        @if ($canShowPlanActivityProposalUi ?? false)
            @php
                $proposeActivityUrl = ! empty($proposalSlotIds)
                    ? url_with_return(
                        route('activities.create').'?'.http_build_query([
                            'proposal_event_id' => $event->id,
                            'proposal_slot_ids' => array_map('intval', $proposalSlotIds),
                        ]),
                        $proposeReturnPath,
                    )
                    : url_with_return(route('activities.create', ['proposal_event_id' => $event->id]), $proposeReturnPath);
            @endphp
        @endif
    @endauth

    @php
        $eventPlanSortableConfig = ($canManageEvent ?? false)
            ? json_encode([
                'delay' => 280,
                'delayOnTouchOnly' => false,
                'forceFallback' => true,
                'fallbackOnBody' => true,
                'draggable' => '[wire\\:sort\\:item]',
                'sort' => false,
            ], JSON_THROW_ON_ERROR)
            : null;
    @endphp

    <ul class="space-y-6">
        @forelse ($slotHourGroups as $group)
            @php
                $visibleSlots = $showEmptySlots
                    ? $group['slots']
                    : $group['slots']->filter(fn ($slot) => $slot->activity !== null)->values();
            @endphp
            <li class="list-none">
                @if ($visibleSlots->isNotEmpty())
                    @php
                        $groupStartsAt = $group['starts_at'] ?? null;
                        $shouldAutoOpen = $groupStartsAt !== null
                            && ($planTabAutoOpenDay ?? null) !== null
                            && $groupStartsAt->copy()->setTimezone(display_timezone())->toDateString() === $planTabAutoOpenDay;
                    @endphp
                    <x-collapse
                        class="ui-timeline-collapse"
                        :data-ui="$groupStartsAt ? 'event-slot-group-'.$groupStartsAt->getTimestamp() : null"
                        separator
                        :open="$shouldAutoOpen"
                    >
                        <x-slot:heading>
                            <p class="text-xs font-semibold uppercase tracking-wide text-base-content/55">
                                {{ $group['label'] }}
                            </p>
                        </x-slot:heading>
                        <x-slot:content>
                            <ul class="grid grid-cols-1 items-stretch gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($visibleSlots as $slot)
                            @php
                                $activity = $slot->activity;
                                $participantsCount = $activity
                                    ? (int) ($activity->participants_count ?? 0)
                                    : (filled($slot->max_capacity) ? $slot->max_capacity : null);
                                $slotBadgeItems = $activity
                                    ? ($slotCardBadgeItemsByActivityId[(int) $activity->id] ?? [])
                                    : [];
                                $slotTypeBadgeItems = ! $activity
                                    ? ($slotTypeBadgeItemsBySlotId[(int) $slot->id] ?? [])
                                    : [];
                                $showActivityDetailsLink = $activity?->isPubliclyShowable() ?? false;
                                $planActivitySortable = ($canManageEvent ?? false)
                                    && $activity
                                    && ! $activity->isCancelled();
                                $showDetachActivity = ($canManageEvent ?? false) && $activity;
                                $showSlotEditDelete = auth()->user()?->canModifyEventSlot($slot) ?? false;
                                $listingCardOverrides = null;
                                if ($activity) {
                                    $slotPlaceLabel = $slot->place?->planLabel($eventHasMultipleVenues ?? false);
                                    $locationParts = array_filter([(string) $slot->name, $slotPlaceLabel]);
                                    $slotTimeSummary = '';
                                    if ($slot->starts_at || $slot->ends_at) {
                                        if ($slot->starts_at && $slot->ends_at) {
                                            $slotTimeSummary = format_in_user_tz($slot->starts_at, 'H:i').' – '.format_in_user_tz($slot->ends_at, 'H:i');
                                        } elseif ($slot->starts_at) {
                                            $slotTimeSummary = format_in_user_tz($slot->starts_at, 'H:i');
                                        } else {
                                            $slotTimeSummary = format_in_user_tz($slot->ends_at, 'H:i');
                                        }
                                    }
                                    $listingCardOverrides = new \App\Support\Ui\ListingCardOverrides(
                                        timeSummary: $slotTimeSummary,
                                        timeIcon: 'o-clock',
                                        timeSrLabelKey: 'ui.browse.time_label',
                                        locationSummary: implode(' · ', $locationParts),
                                        locationPlainText: true,
                                        hideParentEvent: true,
                                        addInterestWireMethod: 'addActivityInterest',
                                        removeInterestWireMethod: 'removeActivityInterest',
                                        dataUiPrefix: 'event-show-slot',
                                        previewDataUi: 'event-show-slot-open-activity-preview',
                                        previewLoadingDataUi: 'event-show-slot-activity-preview-loading',
                                        useEventPlanAlpinePreview: true,
                                        planSortable: $planActivitySortable,
                                        mutedWhenCancelled: true,
                                        badgeItems: $slotBadgeItems,
                                        badgeGroupDataUi: 'event-show-slot-badge-group',
                                        hostBadgeDataUi: 'event-show-slot-host',
                                    );
                                }
                            @endphp
                            <li
                                @if ($canManageEvent ?? false)
                                    data-event-plan-sort-slot="{{ $slot->id }}"
                                    wire:sort="moveActivityToSlot"
                                    wire:sort:group="event-plan-slots-{{ $event->id }}"
                                    wire:sort:group-id="{{ $slot->id }}"
                                    @if ($eventPlanSortableConfig)
                                        wire:sort:config='{!! $eventPlanSortableConfig !!}'
                                    @endif
                                @endif
                                @class([
                                    'flex h-full flex-col' => (bool) $activity,
                                    'ui-tile-empty status-dots group relative w-full overflow-visible rounded-xl border border-transparent transition-all duration-200 hover:-translate-y-0.5 hover:border-primary/45 hover:bg-primary/5 hover:shadow-md hover:shadow-primary/10 motion-reduce:hover:translate-y-0' => ! $activity,
                                    'cursor-pointer select-none' => auth()->check() && ! $activity && ($canShowPlanActivityProposalUi ?? false),
                                ])
                                @if (auth()->check() && ! $activity && ($canShowPlanActivityProposalUi ?? false))
                                    x-on:click="toggleProposalSlot({{ $slot->id }})"
                                    :class="selectedProposalSlotIds.includes({{ (int) $slot->id }}) ? 'ui-tile-marked' : ''"
                                @endif
                            >
                                @if ($activity)
                                    <div
                                        @class([
                                            'relative flex min-h-0 flex-1 flex-col',
                                            'cursor-grab active:cursor-grabbing' => $planActivitySortable,
                                        ])
                                        @if ($planActivitySortable)
                                            wire:sort:item="{{ $activity->id }}"
                                            data-event-plan-sort-item="{{ $activity->id }}"
                                            aria-label="{{ __('ui.events.move_activity_handle') }}"
                                            data-plan-sort-preview-host="1"
                                        @endif
                                    >
                                        <x-cards.listing-card
                                            :listing="$activity"
                                            :interested-ids="$interestedActivityIds ?? []"
                                            :publicly-showable="$showActivityDetailsLink"
                                            :discussion-post-count="(int) ($discussionPostCountsByActivityId[(int) $activity->id] ?? 0)"
                                            :overrides="$listingCardOverrides"
                                            class="h-full"
                                        >
                                            @if ($showSlotEditDelete)
                                                <x-slot:editAction>
                                                    <x-ui.overflow-menu
                                                        icon="o-cog-6-tooth"
                                                        :label="__('ui.common.manage')"
                                                        panel-class="w-64"
                                                        trigger-class="ui-listing-card__tool ui-listing-card__tool--details btn btn-square h-11 w-11 min-h-11 rounded-lg"
                                                        data-ui="event-show-slot-manage-{{ $slot->id }}"
                                                    >
                                                        <x-ui.overflow-menu-item
                                                            icon="o-pencil"
                                                            data-ui="event-show-slot-edit"
                                                            x-on:click="window.openSlotEditModal?.({{ $slot->id }})"
                                                        >
                                                            {{ __('ui.events.edit_slot') }}
                                                        </x-ui.overflow-menu-item>
                                                        @if (auth()->user()?->canModifyEntity($activity))
                                                            <x-ui.overflow-menu-item
                                                                icon="o-pencil-square"
                                                                :href="url_with_return(route('activities.edit', $activity))"
                                                                wire:navigate
                                                                data-ui="event-show-slot-edit-activity"
                                                            >
                                                                {{ __('ui.activities.edit_activity') }}
                                                            </x-ui.overflow-menu-item>
                                                        @endif
                                                        @if ($showDetachActivity)
                                                            <x-ui.overflow-menu-item
                                                                icon="o-link-slash"
                                                                class="text-warning"
                                                                wire:click="confirmDetachActivityFromSlot({{ $slot->id }})"
                                                                data-ui="event-show-slot-detach"
                                                            >
                                                                {{ __('ui.events.detach_activity_from_slot') }}
                                                            </x-ui.overflow-menu-item>
                                                        @endif
                                                        @if ($canManageEvent)
                                                            @if ($activity->isCancelled())
                                                                <x-ui.overflow-menu-item
                                                                    icon="o-arrow-uturn-left"
                                                                    wire:click="confirmReopenSlotActivity({{ $slot->id }})"
                                                                    data-ui="event-show-slot-reopen-activity"
                                                                >
                                                                    {{ __('ui.activities.reopen_action') }}
                                                                </x-ui.overflow-menu-item>
                                                            @else
                                                                <x-ui.overflow-menu-item
                                                                    icon="o-x-circle"
                                                                    class="text-error"
                                                                    wire:click="confirmCancelSlotActivity({{ $slot->id }})"
                                                                    data-ui="event-show-slot-cancel-activity"
                                                                >
                                                                    {{ __('ui.activities.cancel_action') }}
                                                                </x-ui.overflow-menu-item>
                                                            @endif
                                                        @endif
                                                        <x-ui.overflow-menu-item
                                                            icon="o-trash"
                                                            class="text-error"
                                                            wire:click="confirmDeleteSlot({{ $slot->id }})"
                                                            data-ui="event-show-slot-delete"
                                                        >
                                                            {{ __('ui.common.delete') }}
                                                        </x-ui.overflow-menu-item>
                                                    </x-ui.overflow-menu>
                                                </x-slot:editAction>
                                            @endif
                                            <x-slot:afterMeta>
                                                @if (isset($activeWindowRemainingByActivityId[(int) $activity->id]))
                                                    <p class="text-xs text-base-content/70">
                                                        {{ __('ui.events.enrollment_window_activity_spots_remaining', [
                                                            'remaining' => $activeWindowRemainingByActivityId[(int) $activity->id],
                                                            'max' => $activeEnrollmentWindow?->maxAllowedParticipantsPerActivityEffective(),
                                                        ]) }}
                                                    </p>
                                                @endif
                                                @if ($activity->isCancelled() && $activity->cancel_reason)
                                                    <p class="text-xs text-error">{{ __('ui.activities.cancel_reason_label') }}: {{ $activity->cancel_reason }}</p>
                                                @endif
                                            </x-slot:afterMeta>
                                        </x-cards.listing-card>
                                    </div>
                                @else
                                    <div class="status-dots-toolbar relative z-[3] flex items-center pointer-events-none">
                                        <div class="flex-1"></div>
                                        @auth
                                            @if ($showSlotEditDelete)
                                                <div
                                                    class="relative z-[3] flex items-center justify-end gap-1 pointer-events-auto"
                                                    onclick="event.stopPropagation()"
                                                >
                                                    <x-ui.overflow-menu
                                                        icon="o-cog-6-tooth"
                                                        :label="__('ui.common.manage')"
                                                        panel-class="w-64"
                                                        data-ui="event-show-slot-manage-{{ $slot->id }}"
                                                    >
                                                        <x-ui.overflow-menu-item
                                                            icon="o-pencil"
                                                            data-ui="event-show-slot-edit"
                                                            x-on:click="window.openSlotEditModal?.({{ $slot->id }})"
                                                        >
                                                            {{ __('ui.events.edit_slot') }}
                                                        </x-ui.overflow-menu-item>
                                                        <x-ui.overflow-menu-item
                                                            icon="o-trash"
                                                            class="text-error"
                                                            wire:click="confirmDeleteSlot({{ $slot->id }})"
                                                            data-ui="event-show-slot-delete"
                                                        >
                                                            {{ __('ui.common.delete') }}
                                                        </x-ui.overflow-menu-item>
                                                    </x-ui.overflow-menu>
                                                </div>
                                            @endif
                                        @endauth
                                    </div>
                                    <div class="px-3 pb-3 sm:px-4">
                                        <div class="relative z-[2] flex items-start justify-between gap-2">
                                            <div class="min-w-0 flex-1 space-y-1.5">
                                                @php
                                                    $slotPlaceLabel = $slot->place?->planLabel($eventHasMultipleVenues ?? false);
                                                @endphp
                                                <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 text-sm">
                                                    <span class="font-medium text-base-content">{{ $slot->name }}</span>
                                                    @if ($slot->starts_at || $slot->ends_at)
                                                        <span class="inline-flex items-center gap-1.5 tabular-nums text-base-content/75">
                                                            <x-icon name="o-clock" class="h-4 w-4 shrink-0 text-base-content/50" />
                                                            <span>
                                                                @if ($slot->starts_at && $slot->ends_at)
                                                                    {{ format_in_user_tz($slot->starts_at, 'H:i') }}<span class="text-base-content/45"> – </span>{{ format_in_user_tz($slot->ends_at, 'H:i') }}
                                                                @elseif ($slot->starts_at)
                                                                    {{ format_in_user_tz($slot->starts_at, 'H:i') }}
                                                                @else
                                                                    {{ format_in_user_tz($slot->ends_at, 'H:i') }}
                                                                @endif
                                                            </span>
                                                        </span>
                                                    @endif
                                                    @if ($slotPlaceLabel)
                                                        <span class="inline-flex min-w-0 items-center gap-1.5 text-base-content/75" data-ui="event-show-slot-place">
                                                            <x-icon name="o-map-pin" class="h-4 w-4 shrink-0 text-base-content/50" />
                                                            <span class="min-w-0 truncate">{{ $slotPlaceLabel }}</span>
                                                        </span>
                                                    @endif
                                                    @if ($participantsCount !== null)
                                                        <span class="inline-flex shrink-0 items-center gap-1.5 tabular-nums text-base-content/60" title="{{ $participantsCount }}" aria-label="{{ $participantsCount }}">
                                                            <x-icon name="o-users" class="h-4 w-4 shrink-0" />
                                                            <span>{{ $participantsCount }}</span>
                                                        </span>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                        @if (! empty($slotTypeBadgeItems))
                                            <div class="relative z-[2] mt-4">
                                                <x-ui.activity-badge-group
                                                    :items="$slotTypeBadgeItems"
                                                    data-ui="event-show-slot-type-badges"
                                                />
                                            </div>
                                        @endif
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                        </x-slot:content>
                    </x-collapse>
                @elseif (! empty($group['boundary']))
                    <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-base-content/55 px-4">
                        {{ $group['label'] }}
                    </p>
                    <ul class="grid grid-cols-1 gap-3">
                        <li class="p-4">
                            <p class="text-xs font-semibold uppercase tracking-wide text-base-content/70">
                                @if ($group['boundary'] === 'event_start')
                                    <x-ui.hr
                                        color="neutral"
                                        text="{{ __('ui.events.event_boundary_starts') }}"
                                        left-edge-icon=""
                                        right-edge-icon=""
                                    />
                                @else
                                    <x-ui.hr
                                        color="neutral"
                                        text="{{ __('ui.events.event_boundary_ends') }}"
                                        left-edge-icon=""
                                        right-edge-icon=""
                                    />
                                @endif
                            </p>
                        </li>
                    </ul>
                @endif
            </li>
        @empty
            <li class="py-2 text-sm text-base-content/70">{{ __('ui.events.no_slots_yet') }}</li>
        @endforelse
    </ul>
    @if ($canShowPlanActivityProposalUi ?? false)
        @php
            $proposeActivityUrl = null;
        @endphp
        @auth
            @php
                $proposeActivityUrl = ! empty($proposalSlotIds)
                    ? url_with_return(
                        route('activities.create').'?'.http_build_query([
                            'proposal_event_id' => $event->id,
                            'proposal_slot_ids' => array_map('intval', $proposalSlotIds),
                        ]),
                        $proposeReturnPath,
                    )
                    : url_with_return(route('activities.create', ['proposal_event_id' => $event->id]), $proposeReturnPath);
            @endphp
        @endauth
        <div class="mt-8 flex w-full justify-center" data-ui="event-show-plan-propose-footer">
            <div id="ui-event-show-plan-propose-hero" class="mb-6 flex w-full justify-center pb-4" data-ui="event-show-plan-propose-hero">
                <div class="hero w-full max-w-2xl rounded-2xl box-glow-neutral">
                    <div class="hero-content flex-col px-5 py-8 text-center sm:px-10">
                        <div class="max-w-xl px-2">
                            <h2 class="text-2xl font-bold leading-tight tracking-tight text-base-content sm:text-3xl">
                                {{ __('ui.events.plan_propose_hero_title', ['types' => $proposalTypesPhrase]) }}
                            </h2>
                            <p class="py-5 text-base leading-relaxed text-base-content/80">
                                {{ __('ui.events.plan_propose_hero_description', ['types' => $proposalTypesPhrase]) }}
                            </p>
                            <x-ui.propose-activity-menu
                                :event-id="$event->id"
                                :label="__('ui.events.propose_activity', ['types' => $proposalTypesPhrase])"
                                :host-href="$proposeActivityUrl ?? null"
                                host-href-alpine
                                :guest-return-path="$proposeReturnPath"
                                button-class="btn-primary ui-action ui-action-propose"
                                data-ui="event-show-propose"
                            />
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>

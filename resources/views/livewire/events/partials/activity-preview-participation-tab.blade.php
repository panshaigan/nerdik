<div class="space-y-6" data-ui="event-activity-preview-participation">
    <div class="mx-auto w-full max-w-xl mt-2">
        @include('livewire.activities.partials.participation-notices', [
            'activity' => $activity,
            'noticesContainerDataUi' => 'event-activity-preview-participation-notices',
            'noticeDataUiPrefix' => 'event-activity-preview',
            'signupBlockedMessage' => $participation?->signupBlockedMessage,
            'stateBlockedMessage' => $participation?->stateBlockedMessage,
            'isParticipant' => $participation?->isParticipant ?? false,
            'onWaitlist' => $participation?->onWaitlist ?? false,
            'canJoin' => $participation?->canJoin ?? false,
            'activeWindowRemainingForActivity' => $participation?->activeWindowRemainingForActivity,
            'activeWindowPerActivityMax' => $participation?->activeWindowPerActivityMax,
            'activeWindowUserRemaining' => $participation?->activeWindowUserRemaining,
            'isLotteryPending' => $participation?->isLotteryPending ?? false,
            'isLotteryResolved' => $participation?->isLotteryResolved ?? false,
            'lotteryDrawNotices' => $participation?->lotteryDrawNotices ?? [],
        ])
    </div>

    <div class="grid gap-8 md:grid-cols-2 md:gap-6" data-ui="event-activity-preview-participation-columns">
        <div class="min-w-0" data-ui="event-activity-preview-participants">
            <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-base-content/60">{{ __('ui.activities.show_participants') }}</h3>
            @forelse ($activity->participants as $participant)
                <x-list-item
                    :item="$participant"
                    :avatar="false"
                    @class([
                        'ui-participant-list-item px-3 py-3',
                        'bg-base-200/40' => $loop->even,
                    ])
                >
                    <x-slot:value class="min-w-0 text-sm text-base-content">
                        <div class="flex min-w-0 items-center gap-2">
                            <x-user-badge
                                :user="$participant->user"
                                size="sm"
                                :subline="((int) $participant->user_id === (int) ($activity->created_by ?? 0) ? __('ui.activities.host') : null)"
                                :late-minutes="$participant->late_minutes"
                                name-class="truncate text-sm font-medium text-base-content"
                                class="min-w-0 flex-1"
                            />
                            @if ($participant->is_absent)
                                <span class="badge badge-warning badge-sm shrink-0">{{ __('ui.activities.absent') }}</span>
                            @endif
                        </div>
                        @if (auth()->user()?->canModifyEntity($activity))
                            <x-activity.familiarity-summary :familiarity="$participant->familiarity" />
                            @if (filled($activity->external_form_url))
                                <x-activity.external-form-roster-status :acknowledged-at="$participant->external_form_acknowledged_at" class="mt-1" />
                            @endif
                        @endif
                    </x-slot:value>
                </x-list-item>
            @empty
                <p class="text-sm text-base-content/60">{{ __('ui.activities.no_participants') }}</p>
            @endforelse
        </div>

        <div class="min-w-0 border-t border-base-300 pt-6 md:border-l md:border-t-0 md:pl-6 md:pt-0" data-ui="event-activity-preview-waitlist">
            <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-base-content/60">{{ __('ui.activities.show_waitlist') }}</h3>
            @if ($activity->waitlist->isEmpty())
                <p class="text-sm text-base-content/60">{{ __('ui.activities.waitlist_empty_hint') }}</p>
            @else
                <div>
                    @foreach ($activity->waitlist as $entry)
                        <x-list-item
                            :item="$entry"
                            :avatar="false"
                            value="position"
                            @class([
                                'ui-participant-list-item px-3 py-3',
                                'bg-base-200/40' => $loop->even,
                            ])
                        >
                            <x-slot:value class="min-w-0 text-sm text-base-content">
                                <x-user-badge
                                    :user="$entry->user"
                                    size="sm"
                                    name-class="truncate text-sm font-medium text-base-content"
                                    class="min-w-0 flex-1"
                                />
                                @if (auth()->user()?->canModifyEntity($activity))
                                    <x-activity.familiarity-summary :familiarity="$entry->familiarity" />
                                    @if (filled($activity->external_form_url))
                                        <x-activity.external-form-roster-status :acknowledged-at="$entry->external_form_acknowledged_at" class="mt-1" />
                                    @endif
                                @endif
                            </x-slot:value>
                        </x-list-item>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>

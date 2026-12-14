@php
    $activityTypeSlug = $activity->activityType?->slug;
    $activityTypeLabel = $activityTypeSlug ? __('ui.activities.types.'.$activityTypeSlug) : __('ui.common.none');
    $slot = $activity->slot;
    $event = $slot?->event;
    $isCancelled = $activity->isCancelled();
    $hostRoleLabel = $activityTypeSlug && \Illuminate\Support\Facades\Lang::has('ui.activities.host_title.'.$activityTypeSlug)
        ? __('ui.activities.host_title.'.$activityTypeSlug)
        : __('ui.activities.host');
    $hasOpenRunBlurb = $slot && ! $event;
    $hostUser = $activity->creator;
    $participantsFilled = (int) $activity->participants->count();
    $participantsMax = $activity->max_participants !== null ? (int) $activity->max_participants : null;
    $waitlistCount = (int) $activity->waitlist->count();
    $participantsCounter = app(\App\Support\Ui\ActivityParticipantsCounter::class);
    $showParticipantsCounter = $participantsCounter->shouldShow($participantsMax, $participantsFilled);
    $showWaitlistCounter = $waitlistCount > 0;
    $participantsCounterValue = $showParticipantsCounter
        ? $participantsCounter->label($participantsMax, $participantsFilled)
        : '';
    $participationSlotsLabel = $showParticipantsCounter
        ? __('ui.activities.show_participation_section').' <span class="badge badge-primary badge-sm ml-2">'.$participantsCounterValue.'</span>'
        : __('ui.activities.show_participation_section');
    $showHeroHost = ! $activity->is_host_passive && $hostUser;
    $schedulePlaceLabel = null;
    if ($schedule->scheduleVenue !== null) {
        $schedulePlaceLabel = $schedule->scheduleVenue->compactVenueSummary();
        if (filled($schedule->scheduleRoom)) {
            $schedulePlaceLabel .= ' ('.$schedule->scheduleRoom.')';
        }
    }
    $schedulePlaceLinks = \App\Support\Browse\BrowseSearchUrl::placeLinks($schedule->scheduleVenue, $schedulePlaceLabel);
    $schedulePlaceFallback = $schedule->schedulePlaceSummary ?? '';
    $hasSchedulePlace = $schedulePlaceLinks !== [] || $schedulePlaceFallback !== '';
    $hasScheduleDateTime = filled($schedule->scheduleDateSummary);
    $showScheduleHeader = $hasSchedulePlace || $hasScheduleDateTime || $hasOpenRunBlurb;
    $showHeroMeta = $showScheduleHeader || $showHeroHost || $activity->activitySeries;
@endphp

<div class="relative" data-show-activity-id="{{ $activity->id }}" data-ui-activity-invite-context="{{ $activity->id }}">
    <x-listing-show-page-background
        :picture="$coverPicture"
        data-ui="activity-show-page-background"
    />
    <div class="relative z-0 space-y-4 sm:space-y-6">
    <x-page-header :title="$activity->name" :user="$activity->creator" :organization="$activity->organization" :late-minutes="$hostLateMinutes ?? null">
        @if ($showHeroMeta)
            <x-slot:subtitle>
                @if ($hasSchedulePlace)
                    <div class="mb-1">
                        <x-icon name="o-map-pin" class="inline h-4 w-4 align-text-bottom" />
                        <x-browse.place-search-links
                            :places="$schedulePlaceLinks"
                            :fallback="$schedulePlaceFallback"
                            link-class="link link-primary text-glow-base-100"
                        />
                    </div>
                @endif
                @if ($showScheduleHeader && ($hasScheduleDateTime || $hasOpenRunBlurb || $hasSchedulePlace))
                    <div @class(['mb-1' => $showHeroHost || $activity->activitySeries])>
                        <x-icon name="o-calendar" class="inline h-4 w-4 align-text-bottom" />
                        {{ $schedule->scheduleDateSummary ?: __('ui.activities.show_open_run') }}
                    </div>
                @endif
                @if ($showHeroHost)
                    <div class="space-x-1">
                        <span class="text-glow-base-100">
                            <x-icon name="o-squares-2x2" class="inline h-4 w-4 align-text-bottom" />
                            {{ $activityTypeLabel }}
                        </span>
                        @if ($event)
                            <span class="text-glow-base-100">@</span>
                            <a
                                href="{{ route('events.show', $event) }}"
                                wire:navigate
                                class="link link-primary break-words text-glow-base-100"
                                data-ui="activity-show-hero-event-link"
                            >{{ $event->name }}</a>
                        @endif
                        @if ($activity->duration_in_minutes && ! $hasScheduleDateTime)
                            <span class="text-glow-base-100"><x-icon name="o-clock" class="inline h-4 w-4 align-text-bottom" />{{ $activity->duration_for_humans }}</span>
                        @endif
                    </div>
                @endif
                @if ($activity->activitySeries)
                    <span @class(['ml-0' => ! $showHeroHost]) data-ui="activity-show-series-link">
                        <x-icon name="o-rectangle-stack" class="inline h-4 w-4 align-text-bottom" />
                        @if ($previousInSeries)
                            <a
                                href="{{ route('activities.show', $previousInSeries) }}"
                                wire:navigate
                                @class([
                                    'link link-primary text-glow-base-100',
                                    'opacity-50' => $previousInSeries->isCancelled(),
                                ])
                                aria-label="{{ __('ui.activities.series_previous') }}: {{ $previousInSeries->name }}"
                                data-ui="activity-show-series-prev"
                            >&lt;&lt;</a>
                        @endif
                        <a
                            href="{{ route('activity-series.show', $activity->activitySeries) }}"
                            wire:navigate
                            class="link link-primary text-glow-base-100"
                        >{{ __('ui.activities.series_link', ['name' => $activity->activitySeries->name]) }}</a>
                        @if ($nextInSeries)
                            <a
                                href="{{ route('activities.show', $nextInSeries) }}"
                                wire:navigate
                                @class([
                                    'link link-primary text-glow-base-100',
                                    'opacity-50' => $nextInSeries->isCancelled(),
                                ])
                                aria-label="{{ __('ui.activities.series_next') }}: {{ $nextInSeries->name }}"
                                data-ui="activity-show-series-next"
                            >&gt;&gt;</a>
                        @endif
                    </span>
                @endif
            </x-slot:subtitle>
        @endif

        <x-slot:titleSuffix>
            @if ($activity->isCancelled())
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
                            @if (filled($activity->cancel_reason))
                                <p>
                                    <span class="font-semibold">{{ __('ui.activities.cancel_reason_label') }}:</span>
                                    <span class="mt-0.5 block">{{ $activity->cancel_reason }}</span>
                                </p>
                            @endif
                            <p>
                                <span class="font-semibold">{{ __('ui.events.cancellation_popover_who') }}:</span>
                                <span class="mt-0.5 block">{{ $activity->canceller?->displayName() ?? __('ui.common.unknown_user') }}</span>
                            </p>
                            <p>
                                <span class="font-semibold">{{ __('ui.events.cancellation_popover_when') }}:</span>
                                <span class="mt-0.5 block">{{ $activity->cancelled_at ? format_datetime_in_user_tz($activity->cancelled_at) : '—' }}</span>
                            </p>
                        </div>
                    </x-slot:content>
                </x-popover>
            @endif
        </x-slot:titleSuffix>

        <x-slot:info>
            <div data-ui="activity-show-info-section">
                <x-ui.activity-badge-group
                    :items="$badgeItems"
                    class="!my-0 min-h-[4.5rem] flex-1 items-center gap-2 rounded-2xl"
                    data-ui="activity-show-badge-group"
                />
                <div class="mt-2 flex items-end gap-3">
                    @if ($showParticipantsCounter || $showWaitlistCounter)
                        <div
                            @class([
                                'grid min-w-0 flex-1 gap-3',
                                'grid-cols-2' => $showParticipantsCounter && $showWaitlistCounter,
                                'grid-cols-1' => ! ($showParticipantsCounter && $showWaitlistCounter),
                            ])
                        >
                            @if ($showParticipantsCounter)
                                <div class="min-w-0" data-ui="activity-show-participants-stat">
                                    <x-stat
                                        title="{{ __('ui.activities.show_participation_section') }}"
                                        value="{{ $participantsCounterValue }}"
                                        icon="o-users"
                                        color="text-base-content"
                                        class="ui-stat-embed ui-activity-show-stat"
                                    />
                                </div>
                            @endif
                            @if ($showWaitlistCounter)
                                <div class="min-w-0" data-ui="activity-show-waitlist-stat">
                                    <x-stat
                                        title="{{ __('ui.activities.show_waitlist') }}"
                                        value="{{ $waitlistCount }}"
                                        icon="o-queue-list"
                                        color="text-base-content"
                                        class="ui-stat-embed ui-activity-show-stat"
                                    />
                                </div>
                            @endif
                        </div>
                    @endif
                    <div class="ml-auto shrink-0 self-end" data-ui="activity-show-follow">
                        <x-ui.follow-interest-button
                            :has-interest="$hasInterest"
                            :count="$interestedPeopleCount"
                            data-ui-prefix="activity-show"
                        />
                    </div>
                </div>
            </div>
        </x-slot:info>
    </x-page-header>

    <div
            id="ui-activity-show-hero"
            class="ui-activity-show-hero ui-content-card relative min-h-[min(32rem,70dvh)] rounded-2xl mb-4 md:mb-6"
            data-ui="activity-show-hero"
        >
            <x-ui.tabs-with-toolbar
                wire:model.live.preserve-scroll="tab"
                label-div-class="flex gap-5 px-3 pt-1"
                label-class="tab tab-lifted tab-md !px-0 !py-2 pb-2 text-sm font-semibold text-base-content/70 hover:text-base-content"
                active-class="!text-base-content border-b border-primary text-primary"
                tabs-class="w-full"
                toolbar-wrapper-class="flex shrink-0 items-center gap-1 px-2 sm:px-3"
                data-ui="activity-show-tabs"
            >
                <x-slot:toolbar>
                    <div class="flex shrink-0 items-center gap-1" data-ui="activity-show-tabs-toolbar">
                        @if ($sharePayload)
                            <x-ui.share-menu :payload="$sharePayload" />
                        @endif
                        @if ($calendarPayload)
                            <x-ui.calendar-menu :payload="$calendarPayload" />
                        @endif
                        @auth
                            @if ($canAnnounceLate ?? false)
                                <x-ui.late-announce-menu
                                    :current-minutes="$viewerLateMinutes ?? null"
                                    wire-method="announceLate"
                                    data-ui="activity-show-late-announce"
                                />
                            @endif
                            @if ($canManageActivity || ($canManageEntityLinks ?? false) || ($canRequestActivityStartChange ?? false))
                                <x-ui.overflow-menu
                                    icon="o-cog-6-tooth"
                                    :label="__('ui.common.manage')"
                                    panel-class="w-64"
                                    data-ui="activity-show-manage"
                                >
                                    @if ($canManageEntityLinks ?? false)
                                        <x-ui.overflow-menu-item
                                            icon="o-link"
                                            wire:click="openAddEntityLink"
                                            data-ui="activity-show-add-link"
                                        >
                                            {{ __('ui.entity_links.add_action') }}
                                        </x-ui.overflow-menu-item>
                                    @endif
                                    @if ($canRequestActivityStartChange ?? false)
                                        <x-ui.overflow-menu-item
                                            icon="o-clock"
                                            wire:click="openStartChangeModal"
                                            data-ui="activity-show-request-start-change"
                                        >
                                            {{ __('ui.user_requests.request_activity_start_change_action') }}
                                        </x-ui.overflow-menu-item>
                                    @endif
                                    @if ($canManageActivity)
                                        <x-ui.overflow-menu-item
                                            icon="o-printer"
                                            :href="route('activities.participants.pdf', $activity)"
                                            external
                                            data-ui="activity-show-print-participants"
                                        >
                                            {{ __('ui.pdf.roster.print_action') }}
                                        </x-ui.overflow-menu-item>
                                        <x-ui.overflow-menu-item
                                            icon="o-pencil"
                                            :href="url_with_return(route('activities.edit', $activity))"
                                            data-ui="activity-show-edit"
                                        >
                                            {{ __('ui.common.edit') }}
                                        </x-ui.overflow-menu-item>
                                        <x-ui.overflow-menu-item
                                            icon="o-square-2-stack"
                                            :href="url_with_return(route('activities.create', ['duplicate' => $activity->slug]))"
                                            data-ui="activity-show-duplicate"
                                        >
                                            {{ __('ui.activities.duplicate_action') }}
                                        </x-ui.overflow-menu-item>
                                        @if ($canHardDeleteActivity ?? false)
                                            <x-ui.overflow-menu-item
                                                icon="o-trash"
                                                class="text-error"
                                                wire:click="confirmDeleteActivity"
                                                data-ui="activity-show-delete"
                                            >
                                                {{ __('ui.common.delete') }}
                                            </x-ui.overflow-menu-item>
                                        @endif
                                        @if ($isCancelled)
                                            <x-ui.overflow-menu-item
                                                icon="o-arrow-uturn-left"
                                                wire:click="confirmReopenActivity"
                                            >
                                                {{ __('ui.activities.reopen_action') }}
                                            </x-ui.overflow-menu-item>
                                        @else
                                            <x-ui.overflow-menu-item
                                                icon="o-x-circle"
                                                class="text-warning"
                                                wire:click="confirmCancelActivity"
                                            >
                                                {{ __('ui.activities.cancel_action') }}
                                            </x-ui.overflow-menu-item>
                                        @endif
                                    @endif
                                </x-ui.overflow-menu>
                            @endif
                        @endauth
                    </div>
                </x-slot:toolbar>
                <x-tab name="info" :label="__('ui.activities.show_about')" class="!p-0" data-ui="activity-show-tab-info" icon="o-light-bulb">
                    @include('livewire.activities.partials.show-about-tab', [
                        'activity' => $activity,
                        'suggestedBringRows' => $suggestedBringRows,
                        'scheduleMapConfig' => $schedule->scheduleMapConfig,
                        'scheduleVenue' => $schedule->scheduleVenue,
                        'scheduleRoom' => $schedule->scheduleRoom,
                        'schedulePlaceSummary' => $schedule->schedulePlaceSummary,
                        'scheduleDateSummary' => $schedule->scheduleDateSummary,
                    ])
                </x-tab>

                <x-tab name="participation" :label="$participationSlotsLabel" class="p-6 pt-4 sm:p-8 sm:pt-5" data-ui="activity-show-tab-participation" icon="o-users">
                    <div wire:key="activity-show-participation-{{ $activity->id }}-{{ $participationBroadcastRefreshTick }}">
                        @include('livewire.activities.partials.show-participation-tab', [
                            'activity' => $activity,
                            'isParticipant' => $isParticipant,
                            'onWaitlist' => $onWaitlist,
                            'canJoin' => $canJoin,
                            'canPromptGuestJoin' => $canPromptGuestJoin,
                            'isFull' => $isFull,
                            'canManageActivity' => $canManageActivity,
                            'canMarkParticipantsAbsent' => $canMarkParticipantsAbsent,
                            'canSetOthersLate' => $canSetOthersLate ?? false,
                            'hostLateMinutes' => $hostLateMinutes ?? null,
                            'stateBlockedMessage' => $stateBlockedMessage,
                            'signupBlockedMessage' => $signupBlockedMessage,
                            'activeWindowRemainingForActivity' => $activeWindowRemainingForActivity,
                            'activeWindowPerActivityMax' => $activeWindowPerActivityMax,
                            'activeWindowUserRemaining' => $activeWindowUserRemaining,
                            'isLotteryPending' => $isLotteryPending,
                            'isLotteryResolved' => $isLotteryResolved,
                            'lotteryDrawNotices' => $lotteryDrawNotices ?? [],
                        ])
                    </div>
                </x-tab>

                <x-tab name="discussion" :label="$discussionTabLabel" class="!p-0" data-ui="activity-show-tab-discussion" icon="o-chat-bubble-left-right">
                    @if (in_array('discussion', $mountedTabs, true))
                        <livewire:discussions.discussion-panel
                            discussable-type="activity"
                            :discussable-id="$activity->id"
                            :focus-post-id="$post"
                            wire:key="activity-discussion-{{ $activity->id }}"
                        />
                    @endif
                </x-tab>
            </x-ui.tabs-with-toolbar>
        </div>
    </div>

    <x-ui.confirm-modal
        wire:model="confirmModalOpen"
        :title="$confirmModalTitle"
        :message="$confirmModalMessage"
        confirm-action="runConfirmedAction"
    />

    @if ($canRequestActivityStartChange ?? false)
        <x-modal
            wire:model="startChangeModalOpen"
            :title="__('ui.user_requests.request_activity_start_change_modal_title')"
            box-class="max-w-lg overflow-x-hidden ui-modal-surface ui-overlay-shell"
            class="backdrop-blur"
            separator
        >
            <div class="space-y-4">
                <p class="text-sm text-base-content/70">
                    {{ __('ui.user_requests.request_activity_start_change_hint') }}
                </p>

                @if ($startChangeSlotEndsAtLabel)
                    <p class="text-sm text-base-content/70">
                        {{ __('ui.user_requests.activity_start_change_current_end', ['time' => $startChangeSlotEndsAtLabel]) }}
                    </p>
                @endif

                <x-input
                    wire:model.live="startChangeStartsAt"
                    :label="__('ui.user_requests.activity_start_change_new_start')"
                    type="text"
                    :step="$datetimeMinuteStepSeconds"
                    error-field="startChangeStartsAt"
                    required
                    data-ui-datetime
                    icon="o-calendar-days"
                    autocomplete="off"
                    inputmode="none"
                />

                @if ($startChangeProjectedDuration)
                    @php
                        $hours = intdiv($startChangeProjectedDuration, 60);
                        $mins = $startChangeProjectedDuration % 60;
                        $durationLabel = match (true) {
                            $hours > 0 && $mins > 0 => "{$hours}h {$mins}min",
                            $hours > 0 => "{$hours}h",
                            default => "{$mins}min",
                        };
                    @endphp
                    <p class="text-sm text-base-content/70">
                        {{ __('ui.user_requests.activity_start_change_resulting_duration', ['duration' => $durationLabel]) }}
                    </p>
                @endif

                <x-textarea
                    wire:model="startChangeMessage"
                    :label="__('ui.user_requests.optional_message')"
                    :placeholder="__('ui.user_requests.optional_message_placeholder')"
                    rows="2"
                />
            </div>

            <x-slot:actions>
                <x-button type="button" class="btn-ghost" wire:click="closeStartChangeModal">
                    {{ __('ui.common.cancel') }}
                </x-button>
                <x-button type="button" class="btn-primary" wire:click="sendStartChangeRequest" wire:loading.attr="disabled">
                    {{ __('ui.user_requests.send_request') }}
                </x-button>
            </x-slot:actions>
        </x-modal>
    @endif

    @if (filled(rich_text_excerpt($activity->participants_only_description)))
        @include('livewire.activities.partials.participants-info-modal', ['activity' => $activity])
    @endif

    @if ($canManageEntityLinks ?? false)
        <livewire:entity-links.manage-entity-links
            :linkable="$activity"
            :show-list="false"
            :listen-for-open-add="true"
            instance-suffix="shell"
            data-ui="activity-show-entity-links-shell"
            :key="'activity-entity-links-shell-'.$activity->id"
        />
    @endif

    @include('livewire.partials.familiarity-prompt-modal')
    @include('livewire.partials.external-form-prompt-modal')
</div>

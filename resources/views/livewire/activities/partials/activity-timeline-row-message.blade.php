@php
    use App\Enums\ActivityTimelineEventType;
    use App\Enums\ActivityTimelineSource;
@endphp

<span class="inline-flex flex-wrap items-center gap-x-1 gap-y-1 text-sm text-base-content">
    @switch($event->type)
        @case(ActivityTimelineEventType::Joined)
            @if ($event->source === ActivityTimelineSource::GroupPrefill && $event->actor)
                @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->actor, 'activityId' => $activityId])
                <span>{{ __('ui.activities.timeline.enrolled') }}</span>
                @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->subject, 'activityId' => $activityId])
                <span>{{ __('ui.activities.timeline.from_group_calendar') }}</span>
            @elseif ($event->source === ActivityTimelineSource::Proposal && $event->actor)
                @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->actor, 'activityId' => $activityId])
                <span>{{ __('ui.activities.timeline.enrolled') }}</span>
                @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->subject, 'activityId' => $activityId])
                <span>{{ __('ui.activities.timeline.from_player_requests') }}</span>
            @else
                @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->subject, 'activityId' => $activityId])
                <span>{{ __('ui.activities.timeline.joined') }}</span>
            @endif
            @break

        @case(ActivityTimelineEventType::Left)
            @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->subject, 'activityId' => $activityId])
            <span>{{ __('ui.activities.timeline.left') }}</span>
            @break

        @case(ActivityTimelineEventType::WaitlistJoined)
            @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->subject, 'activityId' => $activityId])
            <span>{{ __('ui.activities.timeline.waitlist_joined') }}</span>
            @break

        @case(ActivityTimelineEventType::WaitlistLeft)
            @if ($event->source === ActivityTimelineSource::HostBan && $event->actor)
                @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->actor, 'activityId' => $activityId])
                <span>{{ __('ui.activities.timeline.removed') }}</span>
                @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->subject, 'activityId' => $activityId])
                <span>{{ __('ui.activities.timeline.from_waitlist_host_ban') }}</span>
            @else
                @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->subject, 'activityId' => $activityId])
                <span>{{ __('ui.activities.timeline.waitlist_left') }}</span>
            @endif
            @break

        @case(ActivityTimelineEventType::WaitlistApproved)
            @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->actor, 'activityId' => $activityId])
            <span>{{ __('ui.activities.timeline.approved') }}</span>
            @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->subject, 'activityId' => $activityId])
            <span>{{ __('ui.activities.timeline.from_waitlist') }}</span>
            @break

        @case(ActivityTimelineEventType::WaitlistPromoted)
            @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->subject, 'activityId' => $activityId])
            @if ($event->source === ActivityTimelineSource::Lottery)
                <span>{{ __('ui.activities.timeline.waitlist_promoted_lottery') }}</span>
            @else
                <span>{{ __('ui.activities.timeline.waitlist_promoted') }}</span>
            @endif
            @break

        @case(ActivityTimelineEventType::HostRemoved)
            @if ($event->source === ActivityTimelineSource::HostBan)
                @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->subject, 'activityId' => $activityId])
                <span>{{ __('ui.activities.timeline.host_removed_ban') }}</span>
            @else
                @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->actor, 'activityId' => $activityId])
                <span>{{ __('ui.activities.timeline.removed') }}</span>
                @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->subject, 'activityId' => $activityId])
                <span>{{ __('ui.activities.timeline.from_roster') }}</span>
            @endif
            @break

        @case(ActivityTimelineEventType::MovedToWaitlist)
            @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->actor, 'activityId' => $activityId])
            <span>{{ __('ui.activities.timeline.moved') }}</span>
            @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->subject, 'activityId' => $activityId])
            <span>{{ __('ui.activities.timeline.to_waitlist') }}</span>
            @break

        @case(ActivityTimelineEventType::MarkedAbsent)
            @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->actor, 'activityId' => $activityId])
            <span>{{ __('ui.activities.timeline.marked_absent') }}</span>
            @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->subject, 'activityId' => $activityId])
            @break

        @case(ActivityTimelineEventType::UnmarkedAbsent)
            @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->actor, 'activityId' => $activityId])
            <span>{{ __('ui.activities.timeline.unmarked_absent') }}</span>
            @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->subject, 'activityId' => $activityId])
            @break

        @case(ActivityTimelineEventType::LateSet)
            @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->actor, 'activityId' => $activityId])
            <span>{{ __('ui.activities.timeline.late_set', ['minutes' => $row->lateMinutes ?? 0]) }}</span>
            @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->subject, 'activityId' => $activityId])
            @break

        @case(ActivityTimelineEventType::LateCleared)
            @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->actor, 'activityId' => $activityId])
            <span>{{ __('ui.activities.timeline.late_cleared') }}</span>
            @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->subject, 'activityId' => $activityId])
            @break

        @case(ActivityTimelineEventType::Cancelled)
            @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->actor, 'activityId' => $activityId])
            <span>{{ __('ui.activities.timeline.cancelled') }}</span>
            @break

        @case(ActivityTimelineEventType::Reopened)
            @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->actor, 'activityId' => $activityId])
            <span>{{ __('ui.activities.timeline.reopened') }}</span>
            @break

        @case(ActivityTimelineEventType::LotteryDrawn)
            <span>{{ __('ui.activities.timeline.lottery_drawn', ['trigger' => $row->lotteryTrigger ?? '']) }}</span>
            @break

        @case(ActivityTimelineEventType::ParticipationModeChanged)
            @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->actor, 'activityId' => $activityId])
            <span>{{ __('ui.activities.timeline.participation_mode_changed', ['mode' => $row->participationModeTo ?? '']) }}</span>
            @break

        @case(ActivityTimelineEventType::CapacityChanged)
            @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->actor, 'activityId' => $activityId])
            <span>{{ __('ui.activities.timeline.capacity_changed', ['summary' => $row->capacitySummary ?? '']) }}</span>
            @break

        @case(ActivityTimelineEventType::DurationChanged)
            @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->actor, 'activityId' => $activityId])
            <span>{{ __('ui.activities.timeline.duration_changed', ['duration' => $row->durationLabel ?? __('ui.activities.timeline.duration_unknown')]) }}</span>
            @break

        @case(ActivityTimelineEventType::ScheduleChanged)
            @include('livewire.activities.partials.activity-timeline-user-badge', ['user' => $event->actor, 'activityId' => $activityId])
            <span>{{ __('ui.activities.timeline.schedule_changed', ['when' => $row->scheduleSummary ?? __('ui.activities.timeline.schedule_unknown')]) }}</span>
            @break
    @endswitch
</span>
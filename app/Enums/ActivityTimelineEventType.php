<?php

namespace App\Enums;

enum ActivityTimelineEventType: string
{
    case Joined = 'joined';
    case Left = 'left';
    case WaitlistJoined = 'waitlist_joined';
    case WaitlistLeft = 'waitlist_left';
    case WaitlistApproved = 'waitlist_approved';
    case WaitlistPromoted = 'waitlist_promoted';
    case HostRemoved = 'host_removed';
    case MovedToWaitlist = 'moved_to_waitlist';
    case MarkedAbsent = 'marked_absent';
    case UnmarkedAbsent = 'unmarked_absent';
    case LateSet = 'late_set';
    case LateCleared = 'late_cleared';
    case Cancelled = 'cancelled';
    case Reopened = 'reopened';
    case LotteryDrawn = 'lottery_drawn';
    case ParticipationModeChanged = 'participation_mode_changed';
    case CapacityChanged = 'capacity_changed';
    case DurationChanged = 'duration_changed';
    case ScheduleChanged = 'schedule_changed';
}

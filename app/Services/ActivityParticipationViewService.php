<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

class ActivityParticipationViewService
{
    public function __construct(
        protected EventActivitySignupService $signupService,
        protected ActivityLotteryService $lotteryService,
    ) {}

    /**
     * Lightweight flags for the activity show shell (header, About tab, interest control).
     * Skips signup-gate validation and enrollment-window quota queries.
     */
    public function forShowShell(Activity $activity, ?User $user): ActivityParticipationViewData
    {
        $isParticipant = $user !== null && $this->viewerIsOnRoster($activity, $user, 'participants');
        $onWaitlist = $user !== null && $this->viewerIsOnRoster($activity, $user, 'waitlist');

        $canManageActivity = $user?->canModifyEntity($activity) ?? false;
        $canMarkParticipantsAbsent = $user?->canManageActivityParticipation($activity) ?? false;
        $isHost = $user !== null
            && (int) ($activity->created_by ?? 0) === (int) $user->id;

        $hasInterest = $user !== null
            && $user->interestedActivities()->where('activities.id', $activity->id)->exists();

        $lateWindowOpen = $activity->isLateAnnounceWindowOpen();
        $canAnnounceLate = $user !== null
            && $lateWindowOpen
            && ($isParticipant || $isHost);
        $canSetOthersLate = $canMarkParticipantsAbsent && $lateWindowOpen;

        [$viewerLateMinutes, $hostLateMinutes] = $this->resolveLateMinutes($activity, $user, $isHost);

        return new ActivityParticipationViewData(
            isParticipant: $isParticipant,
            onWaitlist: $onWaitlist,
            canJoin: false,
            isFull: false,
            hasInterest: $hasInterest,
            canManageActivity: $canManageActivity,
            canMarkParticipantsAbsent: $canMarkParticipantsAbsent,
            signupBlockedMessage: null,
            stateBlockedMessage: null,
            activeWindowPerActivityMax: null,
            activeWindowRemainingForActivity: null,
            activeWindowUserRemaining: null,
            isLotteryPending: $activity->isLotteryPending(),
            isLotteryResolved: $activity->isLotteryResolved(),
            lotteryDrawNotices: [],
            canPromptGuestJoin: false,
            canAnnounceLate: $canAnnounceLate,
            canSetOthersLate: $canSetOthersLate,
            viewerLateMinutes: $viewerLateMinutes,
            hostLateMinutes: $hostLateMinutes,
        );
    }

    /**
     * Derived enrollment/join state for the activity show page (Livewire/API).
     */
    public function forShow(Activity $activity, ?User $user): ActivityParticipationViewData
    {
        $isParticipant = $user !== null && $this->viewerIsOnRoster($activity, $user, 'participants');
        $onWaitlist = $user !== null && $this->viewerIsOnRoster($activity, $user, 'waitlist');

        $signupGateOk = true;
        $signupBlockedMessage = null;
        $activeWindowPerActivityMax = null;
        $activeWindowRemainingForActivity = null;
        $activeWindowUserRemaining = null;

        $activity->loadMissing('slot.event');
        $event = $activity->slot?->event;
        $activeEnrollmentWindow = $event !== null
            ? $this->signupService->firstPeriodContaining($event, Carbon::now())
            : null;

        if ($activeEnrollmentWindow !== null) {
            $perActivityMax = $activeEnrollmentWindow->maxAllowedParticipantsPerActivityEffective();
            if ($perActivityMax !== null) {
                $activeWindowPerActivityMax = $perActivityMax;
                $taken = $this->signupService->activitySignupCountDuringPeriod($activity, $activeEnrollmentWindow);
                $activeWindowRemainingForActivity = max(0, $perActivityMax - $taken);
            }
            if ($user !== null) {
                $effectiveLimit = $this->signupService->effectiveUserSignupLimitForPeriod($event, $user, $activeEnrollmentWindow);
                if ($effectiveLimit !== null) {
                    $used = $this->signupService->userSignupCountDuringPeriod($event, $user, $activeEnrollmentWindow);
                    $activeWindowUserRemaining = max(0, $effectiveLimit - $used);
                }
            }
        }

        $stateBlockedMessage = null;
        if ($activity->isCancelled()) {
            $stateBlockedMessage = __('ui.activities.signup_blocked_cancelled');
        } elseif ($activity->slot?->event !== null && $activity->slot->event->isCancelled()) {
            $stateBlockedMessage = __('ui.events.signup_blocked_event_cancelled');
        } elseif (! $activity->isJoinableMode()) {
            $stateBlockedMessage = __('ui.activities.signup_blocked_not_joinable_mode');
        }

        if (
            $stateBlockedMessage === null
            && $user !== null
            && ! $isParticipant
            && ! $onWaitlist
        ) {
            try {
                $this->signupService->assertCanSignup($activity, $user);
            } catch (ValidationException $e) {
                $signupGateOk = false;
                $signupBlockedMessage = collect($e->errors())->flatten()->first();
            }
        }

        $canManageActivity = $user?->canModifyEntity($activity) ?? false;
        $canMarkParticipantsAbsent = $user?->canManageActivityParticipation($activity) ?? false;
        $isHost = $user !== null
            && (int) ($activity->created_by ?? 0) === (int) $user->id;
        $canJoin = $user !== null
            && ! $isHost
            && ! $isParticipant
            && ! $onWaitlist
            && $signupGateOk
            && $stateBlockedMessage === null;
        $canPromptGuestJoin = $user === null && $stateBlockedMessage === null;
        $isFull = $activity->max_participants !== null
            && $this->participantCount($activity) >= $activity->max_participants;
        $hasInterest = $user !== null
            && $user->interestedActivities()->where('activities.id', $activity->id)->exists();

        $lateWindowOpen = $activity->isLateAnnounceWindowOpen();
        $canAnnounceLate = $user !== null
            && $lateWindowOpen
            && ($isParticipant || $isHost);
        $canSetOthersLate = $canMarkParticipantsAbsent && $lateWindowOpen;

        [$viewerLateMinutes, $hostLateMinutes] = $this->resolveLateMinutes($activity, $user, $isHost);

        return new ActivityParticipationViewData(
            isParticipant: $isParticipant,
            onWaitlist: $onWaitlist,
            canJoin: $canJoin,
            isFull: $isFull,
            hasInterest: $hasInterest,
            canManageActivity: $canManageActivity,
            canMarkParticipantsAbsent: $canMarkParticipantsAbsent,
            signupBlockedMessage: $signupBlockedMessage,
            stateBlockedMessage: $stateBlockedMessage,
            activeWindowPerActivityMax: $activeWindowPerActivityMax,
            activeWindowRemainingForActivity: $activeWindowRemainingForActivity,
            activeWindowUserRemaining: $activeWindowUserRemaining,
            isLotteryPending: $activity->isLotteryPending(),
            isLotteryResolved: $activity->isLotteryResolved(),
            lotteryDrawNotices: $this->lotteryService->upcomingDrawNotices($activity),
            canPromptGuestJoin: $canPromptGuestJoin,
            canAnnounceLate: $canAnnounceLate,
            canSetOthersLate: $canSetOthersLate,
            viewerLateMinutes: $viewerLateMinutes !== null ? (int) $viewerLateMinutes : null,
            hostLateMinutes: $hostLateMinutes !== null ? (int) $hostLateMinutes : null,
        );
    }

    /**
     * @return array{0: ?int, 1: ?int}
     */
    private function resolveLateMinutes(Activity $activity, ?User $user, bool $isHost): array
    {
        $viewerLateMinutes = null;
        $hostLateMinutes = null;
        if ($user === null && $activity->created_by === null) {
            return [null, null];
        }

        $lateUserIds = array_values(array_filter([
            $user?->id,
            $activity->created_by,
        ]));
        $lateRows = $activity->relationLoaded('participants')
            ? $activity->participants->whereIn('user_id', $lateUserIds)
            : $activity->participants()
                ->whereIn('user_id', $lateUserIds)
                ->get(['user_id', 'late_minutes']);

        if ($user !== null) {
            $viewerLateMinutes = $lateRows->firstWhere('user_id', $user->id)?->late_minutes;
            if ($viewerLateMinutes === null && $isHost) {
                $viewerLateMinutes = $activity->host_late_minutes;
            }
        }
        if ($activity->created_by !== null) {
            $hostLateMinutes = $lateRows->firstWhere('user_id', (int) $activity->created_by)?->late_minutes
                ?? $activity->host_late_minutes;
        }

        return [
            $viewerLateMinutes !== null ? (int) $viewerLateMinutes : null,
            $hostLateMinutes !== null ? (int) $hostLateMinutes : null,
        ];
    }

    /**
     * @param  'participants'|'waitlist'  $relation
     */
    private function viewerIsOnRoster(Activity $activity, User $user, string $relation): bool
    {
        if ($activity->relationLoaded($relation)) {
            return $activity->{$relation}->contains(
                static fn ($row): bool => (int) $row->user_id === (int) $user->id
            );
        }

        return $activity->{$relation}()->where('user_id', $user->id)->exists();
    }

    private function participantCount(Activity $activity): int
    {
        if ($activity->relationLoaded('participants')) {
            return $activity->participants->count();
        }

        if (isset($activity->participants_count)) {
            return (int) $activity->participants_count;
        }

        return $activity->participants()->count();
    }
}

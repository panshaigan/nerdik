<?php

namespace App\Livewire\Activities;

use App\Livewire\Concerns\WithExternalFormPrompt;
use App\Livewire\Concerns\WithFamiliarityPrompt;
use App\Livewire\Concerns\WithParticipantsInfoJoinModal;
use App\Livewire\Concerns\WithUiConfirmModal;
use App\Models\Activity;
use App\Models\ActivityUser;
use App\Models\ActivityWaitlistEntry;
use App\Services\ActivityParticipationService;
use App\Services\ActivityParticipationViewService;
use App\Support\Users\UserReputationStats;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Reactive;
use Livewire\Component;
use Mary\Traits\Toast;

/**
 * Sign-ups panel for {@see ShowActivity}. Mounted only when the shell includes `participation` in {@see ShowActivity::$mountedTabs}.
 */
class ShowActivityParticipationTab extends Component
{
    use Toast;
    use WithExternalFormPrompt;
    use WithFamiliarityPrompt;
    use WithParticipantsInfoJoinModal;
    use WithUiConfirmModal;

    #[Locked]
    public int $activityId;

    /**
     * Mirrors {@see ShowActivity::$tab} from the shell; not bound to the query string.
     */
    public string $activeTab = 'participation';

    #[Reactive]
    public int $participationBroadcastRefreshTick = 0;

    public function hydrate(): void
    {
        Activity::findVisibleOrFail($this->activityId, auth()->user());
    }

    public function mount(int $activityId, string $activeTab = 'participation'): void
    {
        $this->activityId = $activityId;
        $this->activeTab = $activeTab;
    }

    public function confirmMoveParticipantToWaitlist(int $participantId): void
    {
        $this->openConfirm(
            'move_participant_to_waitlist',
            __('ui.activities.move_to_waitlist'),
            __('ui.activities.move_to_waitlist_confirm'),
            $participantId,
        );
    }

    public function confirmRemoveParticipant(int $participantId): void
    {
        $this->openConfirm(
            'remove_participant',
            __('ui.activities.remove_participant'),
            __('ui.activities.remove_participant_confirm'),
            $participantId,
        );
    }

    public function runConfirmedAction(ActivityParticipationService $participation): void
    {
        $action = $this->pendingAction;
        $participantId = $this->pendingParticipantId;
        $this->closeConfirm();

        if ($action === null) {
            return;
        }

        match ($action) {
            'move_participant_to_waitlist' => $participantId !== null ? $this->moveParticipantToWaitlist($participantId, $participation) : null,
            'remove_participant' => $participantId !== null ? $this->removeParticipant($participantId, $participation) : null,
            default => null,
        };
    }

    public function join(ActivityParticipationService $participation): void
    {
        $activity = $this->visibleActivity();
        $user = auth()->user();
        abort_unless($user !== null, 403);

        $this->beginFamiliarityOrRun($activity, 'join', function (?array $snapshot) use ($participation, $activity, $user): void {
            $participation->join($activity, $user, $snapshot);
            $this->toastFromSessionStatus();
            $activity->refresh();
            $this->afterEnrollmentOpenExternalFormIfNeeded($activity, wasDirectJoin: true);
        });
    }

    public function leave(ActivityParticipationService $participation): void
    {
        $activity = $this->visibleActivity();
        $user = auth()->user();
        abort_unless($user !== null, 403);
        $participation->leave($activity, $user);
        $this->toastFromSessionStatus();
    }

    public function joinWaitlist(ActivityParticipationService $participation): void
    {
        $activity = $this->visibleActivity();
        $user = auth()->user();
        abort_unless($user !== null, 403);

        $this->beginFamiliarityOrRun($activity, 'join_waitlist', function (?array $snapshot) use ($participation, $activity, $user): void {
            $participation->joinWaitlist($activity, $user, $snapshot);
            $this->toastFromSessionStatus();
            $activity->refresh();
            $this->afterEnrollmentOpenExternalFormIfNeeded($activity, wasDirectJoin: false);
        });
    }

    /**
     * @param  array<string, mixed>|null  $familiaritySnapshot
     */
    protected function afterFamiliarityCollected(
        string $pendingAction,
        Activity $activity,
        ?array $familiaritySnapshot,
        ActivityParticipationService $participation,
        ?int $inviteRequestId = null,
    ): void {
        $user = auth()->user();
        abort_unless($user !== null, 403);

        match ($pendingAction) {
            'join' => $participation->join($activity, $user, $familiaritySnapshot),
            'join_waitlist' => $participation->joinWaitlist($activity, $user, $familiaritySnapshot),
            default => null,
        };

        $this->toastFromSessionStatus();
        $activity->refresh();

        if ($pendingAction === 'join') {
            $this->afterEnrollmentOpenExternalFormIfNeeded($activity, wasDirectJoin: true);
        }

        if ($pendingAction === 'join_waitlist') {
            $this->afterEnrollmentOpenExternalFormIfNeeded($activity, wasDirectJoin: false);
        }
    }

    public function leaveWaitlist(ActivityParticipationService $participation): void
    {
        $activity = $this->visibleActivity();
        $user = auth()->user();
        abort_unless($user !== null, 403);
        $participation->leaveWaitlist($activity, $user);
        $this->toastFromSessionStatus();
    }

    public function approveWaitlist(int $entryId, ActivityParticipationService $participation): void
    {
        $activity = $this->visibleActivity();
        $entry = ActivityWaitlistEntry::query()->whereKey($entryId)->firstOrFail();
        $user = auth()->user();
        abort_unless($user !== null, 403);
        $participation->approveWaitlistEntry($activity, $entry, $user);
        $this->toastFromSessionStatus();
    }

    public function markParticipantAbsent(int $participantId, ActivityParticipationService $participation): void
    {
        $participant = ActivityUser::query()->whereKey($participantId)->firstOrFail();
        $this->assertParticipantBelongsToActivity($participant);
        $user = auth()->user();
        abort_unless($user !== null, 403);
        $participation->markParticipantAbsent($participant, $user);
        $this->toastFromSessionStatus();
    }

    public function unmarkParticipantAbsent(int $participantId, ActivityParticipationService $participation): void
    {
        $participant = ActivityUser::query()->whereKey($participantId)->firstOrFail();
        $this->assertParticipantBelongsToActivity($participant);
        $user = auth()->user();
        abort_unless($user !== null, 403);
        $participation->unmarkAbsent($participant, $user);
        $this->toastFromSessionStatus();
    }

    public function removeParticipant(int $participantId, ActivityParticipationService $participation): void
    {
        $participant = ActivityUser::query()->whereKey($participantId)->firstOrFail();
        $this->assertParticipantBelongsToActivity($participant);
        $user = auth()->user();
        abort_unless($user !== null, 403);
        $participation->removeParticipant($participant, $user);
        $this->toastFromSessionStatus();
    }

    public function moveParticipantToWaitlist(int $participantId, ActivityParticipationService $participation): void
    {
        $participant = ActivityUser::query()->whereKey($participantId)->firstOrFail();
        $this->assertParticipantBelongsToActivity($participant);
        $user = auth()->user();
        abort_unless($user !== null, 403);
        $participation->moveParticipantToWaitlist($participant, $user);
        $this->toastFromSessionStatus();
    }

    public function setParticipantLate(int $userId, ?int $minutes, ActivityParticipationService $participation): void
    {
        $activity = $this->visibleActivity();
        $user = auth()->user();
        abort_unless($user !== null, 403);
        $participation->setParticipantLateMinutes($activity, $user, $userId, $minutes);
        $this->toastFromSessionStatus();
    }

    public function render(ActivityParticipationViewService $participationView)
    {
        $activity = $this->visibleActivity();
        $activity->loadMissing([
            'creator',
            'organization',
            'slot.event.enrollmentWindows',
        ]);
        $this->loadParticipationRoster($activity);

        $vm = $participationView->forShow($activity, auth()->user());

        return view('livewire.activities.show-activity-participation-tab', [
            'activity' => $activity,
            'isParticipant' => $vm->isParticipant,
            'onWaitlist' => $vm->onWaitlist,
            'canJoin' => $vm->canJoin,
            'canPromptGuestJoin' => $vm->canPromptGuestJoin,
            'isFull' => $vm->isFull,
            'canManageActivity' => $vm->canManageActivity,
            'canMarkParticipantsAbsent' => $vm->canMarkParticipantsAbsent,
            'canSetOthersLate' => $vm->canSetOthersLate,
            'hostLateMinutes' => $vm->hostLateMinutes,
            'stateBlockedMessage' => $vm->stateBlockedMessage,
            'signupBlockedMessage' => $vm->signupBlockedMessage,
            'activeWindowRemainingForActivity' => $vm->activeWindowRemainingForActivity,
            'activeWindowPerActivityMax' => $vm->activeWindowPerActivityMax,
            'activeWindowUserRemaining' => $vm->activeWindowUserRemaining,
            'isLotteryPending' => $vm->isLotteryPending,
            'isLotteryResolved' => $vm->isLotteryResolved,
            'lotteryDrawNotices' => $vm->lotteryDrawNotices,
        ]);
    }

    private function visibleActivity(): Activity
    {
        return Activity::findVisibleOrFail($this->activityId, auth()->user());
    }

    private function loadParticipationRoster(Activity $activity): void
    {
        $activity->load([
            'participants.user.organization',
            'participants.user.profile',
            'participants.user.media',
            'waitlist.user.organization',
            'waitlist.user.profile',
            'waitlist.user.media',
        ]);

        $userIds = $activity->participants
            ->pluck('user_id')
            ->merge($activity->waitlist->pluck('user_id'))
            ->push($activity->created_by)
            ->map(static fn (mixed $id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        app(UserReputationStats::class)->primeForUserIds($userIds);
    }

    private function assertParticipantBelongsToActivity(ActivityUser $participant): void
    {
        abort_unless((int) $participant->activity_id === $this->activityId, 404);
    }

    private function toastFromSessionStatus(): void
    {
        $status = session()->pull('status');
        if (is_string($status) && $status !== '') {
            $this->info($status);
        }
    }
}

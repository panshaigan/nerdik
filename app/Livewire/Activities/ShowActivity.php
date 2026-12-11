<?php

namespace App\Livewire\Activities;

use App\Domain\ActivityBadges\ActivityBadgeGroupBuilder;
use App\Domain\ActivityBadges\ActivityBadgeGroupConfig;
use App\Livewire\Concerns\WithExternalFormPrompt;
use App\Livewire\Concerns\WithFamiliarityPrompt;
use App\Livewire\Concerns\WithParticipantsInfoJoinModal;
use App\Livewire\Concerns\WithUiConfirmModal;
use App\Livewire\EntityLinks\ManageEntityLinks;
use App\Models\Activity;
use App\Models\ActivityUser;
use App\Models\ActivityWaitlistEntry;
use App\Models\User;
use App\Services\ActivityHostingModeService;
use App\Services\ActivityParticipationService;
use App\Services\ActivityParticipationViewService;
use App\Services\ActivitySuggestedBringService;
use App\Services\UserInterestService;
use App\Services\UserRequests\ActivityStartChangeRequestService;
use App\Support\Calendar\CalendarLinks;
use App\Support\Discussions\DiscussionPostCount;
use App\Support\Discussions\DiscussionTabLabel;
use App\Support\Sharing\ShareLinks;
use App\Support\Ui\ActivityListingImageResolver;
use App\Support\Ui\ActivityShowSchedulePresenter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Mary\Traits\Toast;

class ShowActivity extends Component
{
    use Toast;
    use WithExternalFormPrompt;
    use WithFamiliarityPrompt;
    use WithParticipantsInfoJoinModal;
    use WithUiConfirmModal;

    #[Locked]
    public int $activityId;

    public ?string $cancelReason = null;

    public string $tab = 'info';

    /** Bumped when another client changes roster while this viewer has the Participation tab open. */
    public int $participationBroadcastRefreshTick = 0;

    public bool $startChangeModalOpen = false;

    public string $startChangeStartsAt = '';

    public string $startChangeMessage = '';

    public ?int $post = null;

    /**
     * Tab keys whose Livewire children stay mounted after first visit.
     *
     * @var list<string>
     */
    public array $mountedTabs = [];

    protected array $queryString = [
        'tab' => ['except' => 'info'],
        'post' => ['except' => null],
    ];

    public function hydrate(): void
    {
        Activity::query()->visibleTo(auth()->user())->whereKey($this->activityId)->firstOrFail();
    }

    public function mount(Activity $activity): void
    {
        abort_unless($activity->isVisibleTo(auth()->user()), 404);

        $this->activityId = $activity->id;
        $this->tab = $this->normalizeTab($this->tab);
        $this->mountedTabs = [$this->tab];
    }

    public function updatedTab(string $value): void
    {
        $normalized = $this->normalizeTab($value);

        if ($normalized !== $value) {
            $this->tab = $normalized;

            return;
        }

        $isNewTab = ! in_array($normalized, $this->mountedTabs, true);
        if ($isNewTab) {
            $this->mountedTabs[] = $normalized;

            return;
        }

        // Both panels stay in the DOM (Alpine x-show). Remorphing the shell on every
        // tab change causes a visible scroll jump; sync query string without re-render.
        $this->skipRender();
    }

    #[On('activity-participation-updated')]
    public function refreshParticipationFromBroadcast(int|string|null $activityId = null): void
    {
        if ($activityId === null || (int) $activityId !== $this->activityId) {
            return;
        }

        if ($this->tab !== 'participation') {
            return;
        }

        $this->participationBroadcastRefreshTick++;
    }

    public function confirmDeleteActivity(): void
    {
        $this->openConfirm('delete_activity', __('ui.common.delete'), __('ui.activities.delete_confirm'));
    }

    public function confirmCancelActivity(): void
    {
        $this->openConfirm('cancel_activity', __('ui.activities.cancel_action'), __('ui.activities.cancel_confirm'));
    }

    public function confirmReopenActivity(): void
    {
        $this->openConfirm('reopen_activity', __('ui.activities.reopen_action'), __('ui.activities.reopen_confirm'));
    }

    public function openStartChangeModal(): void
    {
        $activity = Activity::query()->visibleTo(auth()->user())->whereKey($this->activityId)->firstOrFail();
        $user = auth()->user();
        abort_unless($user instanceof User && $this->canRequestActivityStartChange($activity, $user), 403);

        $this->startChangeStartsAt = format_datetime_local_input($activity->slot?->starts_at);
        $this->startChangeMessage = '';
        $this->startChangeModalOpen = true;
    }

    public function closeStartChangeModal(): void
    {
        $this->startChangeModalOpen = false;
        $this->startChangeStartsAt = '';
        $this->startChangeMessage = '';
    }

    public function sendStartChangeRequest(ActivityStartChangeRequestService $startChanges): void
    {
        $activity = Activity::query()->visibleTo(auth()->user())->whereKey($this->activityId)->firstOrFail();
        $user = auth()->user();
        abort_unless($user instanceof User && $this->canRequestActivityStartChange($activity, $user), 403);

        try {
            $startChanges->send(
                $user,
                $activity,
                $this->startChangeStartsAt,
                $this->startChangeMessage !== '' ? $this->startChangeMessage : null,
            );
        } catch (ValidationException $exception) {
            $this->error((string) collect($exception->errors())->flatten()->first());

            return;
        }

        $this->success(__('ui.user_requests.sent'));
        $this->closeStartChangeModal();
        $this->dispatch('user-request-sent');
        $this->dispatch('user-requests-updated');
    }

    public function openAddEntityLink(): void
    {
        $activity = Activity::query()->visibleTo(auth()->user())->whereKey($this->activityId)->firstOrFail();
        $user = auth()->user();
        abort_unless($user instanceof User && $user->canManageEntityLinks($activity), 403);

        $this->dispatch(
            'open-add-entity-link',
            key: $activity->getMorphClass().'-'.$activity->id,
        )->to(ManageEntityLinks::class);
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

    public function runConfirmedAction(ActivityHostingModeService $hostingModes, ActivityParticipationService $participation): void
    {
        $action = $this->pendingAction;
        $participantId = $this->pendingParticipantId;
        $this->closeConfirm();

        if ($action === null) {
            return;
        }

        match ($action) {
            'delete_activity' => $this->deleteActivity(),
            'cancel_activity' => $this->cancel($hostingModes),
            'reopen_activity' => $this->reopen($hostingModes),
            'move_participant_to_waitlist' => $participantId !== null ? $this->moveParticipantToWaitlist($participantId, $participation) : null,
            'remove_participant' => $participantId !== null ? $this->removeParticipant($participantId, $participation) : null,
            default => null,
        };
    }

    public function cancel(ActivityHostingModeService $hostingModes): void
    {
        $activity = Activity::query()->visibleTo(auth()->user())->whereKey($this->activityId)->firstOrFail();
        abort_unless(auth()->user()?->canModifyEntity($activity), 403);

        $reason = $this->cancelReason !== null ? trim($this->cancelReason) : null;
        if ($reason === '') {
            $reason = null;
        }
        if ($reason !== null && mb_strlen($reason) > 1000) {
            $this->addError('cancelReason', __('validation.max.string', [
                'attribute' => 'cancel_reason',
                'max' => 1000,
            ]));

            return;
        }

        $result = $hostingModes->cancel($activity, auth()->user(), $reason);
        $this->cancelReason = null;
        if ($result->rateLimited) {
            $this->warning(__('ui.common.lifecycle_rate_limited'));

            return;
        }
        if ($result->performed) {
            $this->success(__('ui.activities.cancelled_status'));
        }
    }

    public function reopen(ActivityHostingModeService $hostingModes): void
    {
        $activity = Activity::query()->visibleTo(auth()->user())->whereKey($this->activityId)->firstOrFail();
        $user = auth()->user();
        abort_unless($user instanceof User && $user->canModifyEntity($activity), 403);

        $result = $hostingModes->reopen($activity, $user);
        if ($result->rateLimited) {
            $this->warning(__('ui.common.lifecycle_rate_limited'));

            return;
        }
        if ($result->performed) {
            $this->success(__('ui.activities.reopened_status'));
        }
    }

    public function deleteActivity(): void
    {
        $activity = Activity::query()->visibleTo(auth()->user())->whereKey($this->activityId)->firstOrFail();
        abort_unless(auth()->user()?->canModifyEntity($activity), 403);

        if (! $activity->allowsHardDeletion()) {
            $this->warning(__('ui.activities.delete_forbidden_requires_cancel'));

            return;
        }

        $activity->delete();
        $this->success(__('ui.activities.deleted_status'));
        $this->redirect(route('search.index'), navigate: true);
    }

    public function addInterest(UserInterestService $interests): void
    {
        $activity = Activity::query()->visibleTo(auth()->user())->whereKey($this->activityId)->firstOrFail();
        $user = auth()->user();
        abort_unless($user !== null, 403);
        $interests->addActivityInterest($user, $activity);
        $this->success(__('ui.interests.added_activity'));
    }

    public function removeInterest(UserInterestService $interests): void
    {
        $activity = Activity::query()->visibleTo(auth()->user())->whereKey($this->activityId)->firstOrFail();
        $user = auth()->user();
        abort_unless($user !== null, 403);
        $interests->removeActivityInterest($user, $activity);
        $this->warning(__('ui.interests.removed_activity'));
    }

    public function join(ActivityParticipationService $participation): void
    {
        $activity = Activity::query()->visibleTo(auth()->user())->whereKey($this->activityId)->firstOrFail();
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
        $activity = Activity::query()->visibleTo(auth()->user())->whereKey($this->activityId)->firstOrFail();
        $user = auth()->user();
        abort_unless($user !== null, 403);
        $participation->leave($activity, $user);
        $this->toastFromSessionStatus();
    }

    public function joinWaitlist(ActivityParticipationService $participation): void
    {
        $activity = Activity::query()->visibleTo(auth()->user())->whereKey($this->activityId)->firstOrFail();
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
        $activity = Activity::query()->visibleTo(auth()->user())->whereKey($this->activityId)->firstOrFail();
        $user = auth()->user();
        abort_unless($user !== null, 403);
        $participation->leaveWaitlist($activity, $user);
        $this->toastFromSessionStatus();
    }

    public function approveWaitlist(int $entryId, ActivityParticipationService $participation): void
    {
        $activity = Activity::query()->visibleTo(auth()->user())->whereKey($this->activityId)->firstOrFail();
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

    public function announceLate(?int $minutes, ActivityParticipationService $participation): void
    {
        $activity = Activity::query()->visibleTo(auth()->user())->whereKey($this->activityId)->firstOrFail();
        $user = auth()->user();
        abort_unless($user !== null, 403);
        $participation->setParticipantLateMinutes($activity, $user, (int) $user->id, $minutes);
        $this->toastFromSessionStatus();
    }

    public function setParticipantLate(int $userId, ?int $minutes, ActivityParticipationService $participation): void
    {
        $activity = Activity::query()->visibleTo(auth()->user())->whereKey($this->activityId)->firstOrFail();
        $user = auth()->user();
        abort_unless($user !== null, 403);
        $participation->setParticipantLateMinutes($activity, $user, $userId, $minutes);
        $this->toastFromSessionStatus();
    }

    public function render(
        ActivityParticipationViewService $participationView,
        ActivityBadgeGroupBuilder $badgeGroupBuilder,
        ActivityListingImageResolver $activityListingImageResolver,
        ActivityShowSchedulePresenter $schedulePresenter,
        ActivitySuggestedBringService $suggestedBring,
        ShareLinks $shareLinks,
        CalendarLinks $calendarLinks,
        ActivityStartChangeRequestService $startChanges,
    ) {
        $activity = Activity::query()->visibleTo(auth()->user())->whereKey($this->activityId)->firstOrFail();

        $activity->load([
            'creator',
            'organization',
            'canceller',
            'activityType',
            'activitySeries',
            'tagMedia',
            'tags.translations',
            'tags.tagCategory',
            'participants.user.organization',
            'waitlist.user.organization',
            'links',
            'slot.event.enrollmentWindows',
            'slot.event.places.city',
            'slot.place.parent.city',
            'slot.place.parent.links',
            'slot.place.city',
            'slot.place.links',
            'place.parent.city',
            'place.parent.links',
            'place.city',
            'place.links',
        ]);

        $previousInSeries = $activity->previousInSeries();
        $nextInSeries = $activity->nextInSeries();

        $vm = $participationView->forShow($activity, auth()->user());
        $interestedPeopleCount = (int) $activity->interestedUsers()->count();

        $badgeItems = $badgeGroupBuilder->build($activity, ActivityBadgeGroupConfig::activityHero());
        $schedule = $schedulePresenter->build($activity);
        $suggestedBringRows = $suggestedBring->listForActivity($activity);
        $viewer = auth()->user();
        $canRequestActivityStartChange = $viewer instanceof User
            && $this->canRequestActivityStartChange($activity, $viewer);
        $startChangeProjectedDuration = $canRequestActivityStartChange
            ? $this->projectedStartChangeDurationMinutes($activity, $startChanges)
            : null;

        return view('livewire.activities.show-activity', [
            'activity' => $activity,
            'previousInSeries' => $previousInSeries,
            'nextInSeries' => $nextInSeries,
            'schedule' => $schedule,
            'coverPicture' => $activityListingImageResolver->resolve($activity, 'listing_hero'),
            'sharePayload' => $shareLinks->forActivity($activity),
            'calendarPayload' => $calendarLinks->forActivity($activity),
            'canHardDeleteActivity' => $activity->allowsHardDeletion(),
            'badgeItems' => $badgeItems,
            'isParticipant' => $vm->isParticipant,
            'onWaitlist' => $vm->onWaitlist,
            'canJoin' => $vm->canJoin,
            'canPromptGuestJoin' => $vm->canPromptGuestJoin,
            'isFull' => $vm->isFull,
            'hasInterest' => $vm->hasInterest,
            'interestedPeopleCount' => $interestedPeopleCount,
            'canManageActivity' => $vm->canManageActivity,
            'canManageEntityLinks' => $vm->canMarkParticipantsAbsent,
            'canMarkParticipantsAbsent' => $vm->canMarkParticipantsAbsent,
            'canAnnounceLate' => $vm->canAnnounceLate,
            'canSetOthersLate' => $vm->canSetOthersLate,
            'viewerLateMinutes' => $vm->viewerLateMinutes,
            'hostLateMinutes' => $vm->hostLateMinutes,
            'signupBlockedMessage' => $vm->signupBlockedMessage,
            'stateBlockedMessage' => $vm->stateBlockedMessage,
            'activeWindowPerActivityMax' => $vm->activeWindowPerActivityMax,
            'activeWindowRemainingForActivity' => $vm->activeWindowRemainingForActivity,
            'activeWindowUserRemaining' => $vm->activeWindowUserRemaining,
            'isLotteryPending' => $vm->isLotteryPending,
            'isLotteryResolved' => $vm->isLotteryResolved,
            'lotteryDrawNotices' => $vm->lotteryDrawNotices,
            'suggestedBringRows' => $suggestedBringRows,
            'canRequestActivityStartChange' => $canRequestActivityStartChange,
            'startChangeProjectedDuration' => $startChangeProjectedDuration,
            'startChangeSlotEndsAtLabel' => $canRequestActivityStartChange && $activity->slot?->ends_at
                ? format_in_user_tz($activity->slot->ends_at, datetime_local_input_format())
                : null,
            'datetimeMinuteStepSeconds' => max(1, (int) config('ui-datetime.minute_step', 5)) * 60,
            'discussionTabLabel' => DiscussionTabLabel::forCount(DiscussionPostCount::forSubject($activity)),
        ]);
    }

    private function canRequestActivityStartChange(Activity $activity, User $user): bool
    {
        if ((int) ($activity->created_by ?? 0) !== (int) $user->id) {
            return false;
        }

        if ((int) $activity->hosting_mode !== Activity::HOSTING_MODE_SCHEDULED_ON_EVENT) {
            return false;
        }

        if ($activity->isCancelled()) {
            return false;
        }

        $activity->loadMissing('slot.event');
        $slot = $activity->slot;
        $event = $slot?->event;
        if ($slot === null || $slot->starts_at === null || $slot->ends_at === null || $event === null) {
            return false;
        }

        return ! $user->canManageEvent($event);
    }

    private function projectedStartChangeDurationMinutes(
        Activity $activity,
        ActivityStartChangeRequestService $startChanges,
    ): ?int {
        if ($this->startChangeStartsAt === '') {
            return null;
        }

        $parsed = parse_datetime_to_utc($this->startChangeStartsAt);
        if ($parsed === null) {
            return null;
        }

        $minutes = $startChanges->resultingDurationMinutes($activity, $parsed);

        return $minutes > 0 ? $minutes : null;
    }

    private function normalizeTab(?string $value): string
    {
        return in_array($value, ['info', 'participation', 'discussion'], true) ? $value : 'info';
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

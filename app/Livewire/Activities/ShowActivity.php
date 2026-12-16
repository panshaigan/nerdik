<?php

namespace App\Livewire\Activities;

use App\Domain\ActivityBadges\ActivityBadgeGroupBuilder;
use App\Domain\ActivityBadges\ActivityBadgeGroupConfig;
use App\Livewire\Concerns\WithUiConfirmModal;
use App\Livewire\EntityLinks\ManageEntityLinks;
use App\Models\Activity;
use App\Models\User;
use App\Services\ActivityHostingModeService;
use App\Services\ActivityParticipationService;
use App\Services\ActivityParticipationViewService;
use App\Services\ActivitySuggestedBringService;
use App\Services\UserInterestService;
use App\Services\UserRequests\ActivityStartChangeRequestService;
use App\Support\Calendar\CalendarLinks;
use App\Support\Discussions\DiscussionPostCount;
use App\Support\Discussions\DiscussionShowTab;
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
        $this->visibleActivity();
    }

    public function mount(Activity $activity): void
    {
        $user = auth()->user();
        abort_unless($activity->isVisibleTo($user), 404);
        Activity::rememberVisible($activity, $user);

        $this->activityId = $activity->id;
        $this->tab = $this->normalizeTab($this->tab);
        $this->mountedTabs = [$this->tab];

        if ($this->tab === 'discussion' && ! DiscussionShowTab::forSubject($activity, $user)) {
            $this->tab = 'info';
            $this->mountedTabs = [$this->tab];
        }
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

    #[On('activity-show-focus-info-tab')]
    public function focusInfoTabForParticipantsModal(): void
    {
        $this->tab = 'info';
        if (! in_array('info', $this->mountedTabs, true)) {
            $this->mountedTabs[] = 'info';
        }
    }

    #[On('activity-participation-updated')]
    public function refreshParticipationFromBroadcast(int|string|null $activityId = null): void
    {
        if ($activityId === null || (int) $activityId !== $this->activityId) {
            return;
        }

        if ($this->tab !== 'participation' && $this->tab !== 'log') {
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
        $activity = $this->visibleActivity();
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
        $activity = $this->visibleActivity();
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
        $activity = $this->visibleActivity();
        $user = auth()->user();
        abort_unless($user instanceof User && $user->canManageEntityLinks($activity), 403);

        $this->dispatch(
            'open-add-entity-link',
            key: $activity->getMorphClass().'-'.$activity->id,
        )->to(ManageEntityLinks::class);
    }

    public function runConfirmedAction(ActivityHostingModeService $hostingModes): void
    {
        $action = $this->pendingAction;
        $this->closeConfirm();

        if ($action === null) {
            return;
        }

        match ($action) {
            'delete_activity' => $this->deleteActivity(),
            'cancel_activity' => $this->cancel($hostingModes),
            'reopen_activity' => $this->reopen($hostingModes),
            default => null,
        };
    }

    public function cancel(ActivityHostingModeService $hostingModes): void
    {
        $activity = $this->visibleActivity();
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
        $activity = $this->visibleActivity();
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
        $activity = $this->visibleActivity();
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
        $activity = $this->visibleActivity();
        $user = auth()->user();
        abort_unless($user !== null, 403);
        $interests->addActivityInterest($user, $activity);
        $this->success(__('ui.interests.added_activity'));
    }

    public function removeInterest(UserInterestService $interests): void
    {
        $activity = $this->visibleActivity();
        $user = auth()->user();
        abort_unless($user !== null, 403);
        $interests->removeActivityInterest($user, $activity);
        $this->warning(__('ui.interests.removed_activity'));
    }

    public function announceLate(?int $minutes, ActivityParticipationService $participation): void
    {
        $activity = $this->visibleActivity();
        $user = auth()->user();
        abort_unless($user !== null, 403);
        $participation->setParticipantLateMinutes($activity, $user, (int) $user->id, $minutes);
        $this->toastFromSessionStatus();

        if ($this->tabIsMounted('participation')) {
            $this->participationBroadcastRefreshTick++;
        }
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
        $activity = $this->visibleActivity();
        $infoMounted = $this->tabIsMounted('info');
        $participationMounted = $this->tabIsMounted('participation');
        $logMounted = $this->tabIsMounted('log');

        $activity->load([
            'creator',
            'organization',
            'canceller',
            'activityType',
            'activitySeries',
            'tagMedia',
            'tags.translations',
            'tags.tagCategory',
            'links',
            'slot.event.enrollmentWindows',
        ]);

        $activity->loadCount(['participants', 'waitlist', 'interestedUsers']);

        $previousInSeries = $activity->previousInSeries();
        $nextInSeries = $activity->nextInSeries();

        $viewer = auth()->user();
        $vm = $participationView->forShowShell($activity, $viewer);
        $canViewActivityLog = $vm->canMarkParticipantsAbsent;

        if ($this->tab === 'log' && ! $canViewActivityLog) {
            $this->tab = 'info';
            if (! in_array('info', $this->mountedTabs, true)) {
                $this->mountedTabs[] = 'info';
            }
        }

        $showDiscussionTab = DiscussionShowTab::forSubject($activity, $viewer);

        if ($this->tab === 'discussion' && ! $showDiscussionTab) {
            $this->tab = 'info';
            if (! in_array('info', $this->mountedTabs, true)) {
                $this->mountedTabs[] = 'info';
            }
        }

        $interestedPeopleCount = (int) $activity->interested_users_count;

        $badgeItems = $badgeGroupBuilder->build($activity, ActivityBadgeGroupConfig::activityHero());
        $schedule = $schedulePresenter->build($activity);
        $suggestedBringRows = $infoMounted
            ? $suggestedBring->listForActivity($activity)
            : [];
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
            'hasInterest' => $vm->hasInterest,
            'interestedPeopleCount' => $interestedPeopleCount,
            'canManageActivity' => $vm->canManageActivity,
            'canManageEntityLinks' => $vm->canMarkParticipantsAbsent,
            'canAnnounceLate' => $vm->canAnnounceLate,
            'viewerLateMinutes' => $vm->viewerLateMinutes,
            'hostLateMinutes' => $vm->hostLateMinutes,
            'suggestedBringRows' => $suggestedBringRows,
            'canRequestActivityStartChange' => $canRequestActivityStartChange,
            'startChangeProjectedDuration' => $startChangeProjectedDuration,
            'startChangeSlotEndsAtLabel' => $canRequestActivityStartChange && $activity->slot?->ends_at
                ? format_in_user_tz($activity->slot->ends_at, datetime_local_input_format())
                : null,
            'datetimeMinuteStepSeconds' => max(1, (int) config('ui-datetime.minute_step', 5)) * 60,
            'discussionTabLabel' => DiscussionTabLabel::forCount(DiscussionPostCount::forSubject($activity)),
            'showDiscussionTab' => $showDiscussionTab,
            'infoMounted' => $infoMounted,
            'participationMounted' => $participationMounted,
            'logMounted' => $logMounted,
            'canViewActivityLog' => $canViewActivityLog,
            'participantsFilled' => (int) $activity->participants_count,
            'waitlistCount' => (int) $activity->waitlist_count,
            'participationBroadcastRefreshTick' => $this->participationBroadcastRefreshTick,
        ]);
    }

    private function visibleActivity(): Activity
    {
        return Activity::findVisibleOrFail($this->activityId, auth()->user());
    }

    private function tabIsMounted(string $tab): bool
    {
        return in_array($tab, $this->mountedTabs, true);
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
        return in_array($value, ['info', 'participation', 'discussion', 'log'], true) ? $value : 'info';
    }

    private function toastFromSessionStatus(): void
    {
        $status = session()->pull('status');
        if (is_string($status) && $status !== '') {
            $this->info($status);
        }
    }
}

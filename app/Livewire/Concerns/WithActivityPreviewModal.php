<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Domain\ActivityBadges\ActivityBadgeGroupBuilder;
use App\Domain\ActivityBadges\ActivityBadgeGroupConfig;
use App\Models\Activity;
use App\Services\ActivityParticipationService;
use App\Services\ActivityParticipationViewService;
use App\Services\EventActivitySignupService;
use App\Support\Ui\ActivityPreviewAboutPresenter;
use App\Support\Ui\ActivityPreviewAboutViewData;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

trait WithActivityPreviewModal
{
    use WithExternalFormPrompt;
    use WithFamiliarityPrompt;
    use WithParticipantsInfoJoinModal;

    public bool $activityPreviewModalOpen = false;

    #[Locked]
    public ?int $previewActivityId = null;

    public string $activityPreviewTab = 'info';

    public int $activityPreviewRefreshTick = 0;

    public function openListingActivityPreview(int $activityId): void
    {
        $this->openActivityPreview($activityId);
    }

    public function openActivityPreview(int $activityId): void
    {
        $activity = $this->previewActivityQuery($activityId)->visibleTo(auth()->user())->first();

        if ($activity === null) {
            $this->closeActivityPreview();
            $this->warning(__('This activity is no longer available.'));

            return;
        }

        $this->previewActivityId = (int) $activity->id;
        $this->activityPreviewTab = 'info';
        $this->activityPreviewModalOpen = true;
    }

    public function closeActivityPreview(): void
    {
        $this->activityPreviewModalOpen = false;
        $this->previewActivityId = null;
        $this->activityPreviewTab = 'info';
    }

    public function updatedActivityPreviewTab(string $value): void
    {
        $this->activityPreviewTab = $this->normalizeActivityPreviewTab($value);
        if ($this->activityPreviewTab !== 'participation' || $this->previewActivityId === null) {
            return;
        }

        $activity = Activity::query()->visibleTo(auth()->user())
            ->with('slot.event.enrollmentWindows')
            ->whereKey($this->previewActivityId)
            ->first();
        $signupService = app(EventActivitySignupService::class);
        if ($activity === null
            || ! $this->showPreviewParticipationActions($activity)
            || ! $this->previewParticipationSignupIsOpen($activity, $signupService)) {
            $this->activityPreviewTab = 'info';
        }
    }

    public function updatedActivityPreviewModalOpen(bool $value): void
    {
        if (! $value) {
            $this->closeActivityPreview();
        }
    }

    #[On('event-plan-activity-participation-updated')]
    public function refreshPreviewFromParticipationBroadcast(int|string|null $activityId = null): void
    {
        if ($activityId === null) {
            return;
        }

        $activityId = (int) $activityId;

        if (! $this->previewActivityBelongsToParticipationBroadcast($activityId)) {
            return;
        }

        if ($this->activityPreviewModalOpen && (int) $this->previewActivityId === $activityId) {
            $this->activityPreviewRefreshTick++;
        }
    }

    public function joinPreviewActivity(ActivityParticipationService $participation): void
    {
        $activity = $this->selectedPreviewActivityOrFail();
        $user = auth()->user();
        abort_unless($user !== null, 403);

        $this->beginFamiliarityOrRun($activity, 'join_preview', function (?array $snapshot) use ($participation, $activity, $user): void {
            $participation->join($activity, $user, $snapshot);
            $this->afterPreviewJoinSucceeded($activity);
            $this->toastPreviewParticipationStatus();
        });
    }

    public function leavePreviewActivity(ActivityParticipationService $participation): void
    {
        $activity = $this->selectedPreviewActivityOrFail();
        $user = auth()->user();
        abort_unless($user !== null, 403);

        $participation->leave($activity, $user);
        $this->showPreviewParticipationTab();
        $this->toastPreviewParticipationStatus();
    }

    public function joinPreviewWaitlist(ActivityParticipationService $participation): void
    {
        $activity = $this->selectedPreviewActivityOrFail();
        $user = auth()->user();
        abort_unless($user !== null, 403);

        $this->beginFamiliarityOrRun($activity, 'join_preview_waitlist', function (?array $snapshot) use ($participation, $activity, $user): void {
            $participation->joinWaitlist($activity, $user, $snapshot);
            $activity->refresh();
            $this->afterEnrollmentOpenExternalFormIfNeeded($activity, wasDirectJoin: false);
            if (! $this->externalFormModalOpen) {
                $this->showPreviewParticipationTab();
            } else {
                $this->activityPreviewRefreshTick++;
            }
            $this->toastPreviewParticipationStatus();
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
            'join_preview' => $participation->join($activity, $user, $familiaritySnapshot),
            'join_preview_waitlist' => $participation->joinWaitlist($activity, $user, $familiaritySnapshot),
            default => null,
        };

        $activity->refresh();

        if ($pendingAction === 'join_preview') {
            $this->afterPreviewJoinSucceeded($activity);
        } elseif ($pendingAction === 'join_preview_waitlist') {
            $this->afterEnrollmentOpenExternalFormIfNeeded($activity, wasDirectJoin: false);
            if (! $this->externalFormModalOpen) {
                $this->showPreviewParticipationTab();
            } else {
                $this->activityPreviewRefreshTick++;
            }
        }

        $this->toastPreviewParticipationStatus();
    }

    public function leavePreviewWaitlist(ActivityParticipationService $participation): void
    {
        $activity = $this->selectedPreviewActivityOrFail();
        $user = auth()->user();
        abort_unless($user !== null, 403);

        $participation->leaveWaitlist($activity, $user);
        $this->showPreviewParticipationTab();
        $this->toastPreviewParticipationStatus();
    }

    public function announcePreviewLate(?int $minutes, ActivityParticipationService $participation): void
    {
        $activity = $this->selectedPreviewActivityOrFail();
        $user = auth()->user();
        abort_unless($user !== null, 403);

        $participation->setParticipantLateMinutes($activity, $user, (int) $user->id, $minutes);
        $this->activityPreviewRefreshTick++;
        $this->toastPreviewParticipationStatus();
    }

    /**
     * @return array{
     *     previewActivity: ?Activity,
     *     previewActivityBadgeItems: array<int, mixed>,
     *     previewActivityParticipation: mixed,
     *     previewActivityHasActiveEnrollmentWindow: bool,
     *     showPreviewParticipationActions: bool,
     *     showPreviewParticipationTab: bool,
     *     previewAbout: ?ActivityPreviewAboutViewData,
     *     previewActivityShowDetailsLink: bool,
     *     previewActivityIsOwner: bool,
     *     previewActivityEditUrl: ?string,
     * }
     */
    protected function resolveActivityPreviewViewData(
        ActivityParticipationViewService $participationView,
        ActivityBadgeGroupBuilder $badgeGroupBuilder,
        EventActivitySignupService $signupService,
    ): array {
        $aboutPresenter = app(ActivityPreviewAboutPresenter::class);
        $previewActivity = $this->activityPreviewModalOpen && $this->previewActivityId !== null
            ? $this->previewActivityQuery($this->previewActivityId)->visibleTo(auth()->user())
                ->withCount(['participants', 'waitlist'])
                ->first()
            : null;
        $previewActivityBadgeItems = [];
        $previewActivityParticipation = null;
        $previewActivityHasActiveEnrollmentWindow = false;
        $showPreviewParticipationActions = false;
        $showPreviewParticipationTab = false;
        $previewAbout = null;
        $previewActivityShowDetailsLink = false;
        $previewActivityIsOwner = false;
        $previewActivityEditUrl = null;

        if ($previewActivity !== null) {
            $previewActivity->loadMissing([
                'slot.event.enrollmentWindows',
                'slot.place.parent.city',
                'slot.place.city',
                'place.parent.city',
                'place.city',
                'creator',
                'organization',
                'canceller',
                'activityType',
                'tags.translations',
                'tags.tagCategory',
            ]);
            $previewActivityHasActiveEnrollmentWindow = $this->activityHasActiveEnrollmentWindow($previewActivity, $signupService);
            $showPreviewParticipationActions = $this->showPreviewParticipationActions($previewActivity);
            $showPreviewParticipationTab = $showPreviewParticipationActions
                && $this->previewParticipationSignupIsOpen($previewActivity, $signupService);
            if ($this->normalizeActivityPreviewTab($this->activityPreviewTab) === 'participation'
                && $showPreviewParticipationTab) {
                $previewActivity->loadMissing([
                    'participants.user.organization',
                    'waitlist.user.organization',
                ]);
            }
            $previewActivityBadgeItems = $badgeGroupBuilder->build(
                $previewActivity,
                ActivityBadgeGroupConfig::activityHero(),
            );
            $user = auth()->user();
            $previewActivityParticipation = $participationView->forShow($previewActivity, $user);
            $previewAbout = $aboutPresenter->build(
                $previewActivity,
                $this->useListingCardLocationInActivityPreview(),
            );
            $previewActivityShowDetailsLink = $previewActivity->isPubliclyShowable();
            $previewActivityIsOwner = $user !== null && (int) ($previewActivity->created_by ?? 0) === (int) $user->id;
            $previewActivityEditUrl = $previewActivityIsOwner
                ? url_with_return(route('activities.edit', $previewActivity), browsing_return_url())
                : null;
        } elseif ($this->activityPreviewModalOpen) {
            $this->closeActivityPreview();
        }

        return [
            'previewActivity' => $previewActivity,
            'previewActivityBadgeItems' => $previewActivityBadgeItems,
            'previewActivityParticipation' => $previewActivityParticipation,
            'previewActivityHasActiveEnrollmentWindow' => $previewActivityHasActiveEnrollmentWindow,
            'showPreviewParticipationActions' => $showPreviewParticipationActions,
            'showPreviewParticipationTab' => $showPreviewParticipationTab,
            'previewAbout' => $previewAbout,
            'previewActivityShowDetailsLink' => $previewActivityShowDetailsLink,
            'previewActivityIsOwner' => $previewActivityIsOwner,
            'previewActivityEditUrl' => $previewActivityEditUrl,
        ];
    }

    protected function previewActivityQuery(int $activityId): Builder
    {
        return Activity::query()
            ->whereKey($activityId)
            ->with(['slot.place.parent', 'place.parent', 'links']);
    }

    protected function showPreviewParticipationActions(?Activity $activity): bool
    {
        return $activity !== null && $activity->isJoinableMode();
    }

    protected function useListingCardLocationInActivityPreview(): bool
    {
        return false;
    }

    protected function previewActivityBelongsToParticipationBroadcast(int $activityId): bool
    {
        return Activity::query()->whereKey($activityId)->exists();
    }

    protected function afterPreviewParticipationChanged(): void
    {
        //
    }

    private function previewParticipationSignupIsOpen(Activity $activity, EventActivitySignupService $signupService): bool
    {
        if ((int) $activity->hosting_mode === Activity::HOSTING_MODE_SELF_HOSTED) {
            return true;
        }

        return $this->activityHasActiveEnrollmentWindow($activity, $signupService);
    }

    private function activityHasActiveEnrollmentWindow(Activity $activity, EventActivitySignupService $signupService): bool
    {
        if (! $activity->relationLoaded('slot')) {
            $activity->loadMissing('slot.event.enrollmentWindows');
        } elseif ($activity->slot !== null && ! $activity->slot->relationLoaded('event')) {
            $activity->slot->loadMissing('event.enrollmentWindows');
        }

        $previewActivityEvent = $activity->slot?->event;

        return $previewActivityEvent !== null
            && $signupService->firstPeriodContaining($previewActivityEvent, now()) !== null;
    }

    private function normalizeActivityPreviewTab(?string $value): string
    {
        return in_array($value, ['info', 'participation'], true) ? $value : 'info';
    }

    private function selectedPreviewActivityOrFail(): Activity
    {
        abort_unless($this->previewActivityId !== null, 404);

        return $this->previewActivityQuery($this->previewActivityId)->visibleTo(auth()->user())->firstOrFail();
    }

    private function showPreviewParticipationTab(): void
    {
        $this->activityPreviewTab = 'participation';
        $this->activityPreviewRefreshTick++;
        $this->afterPreviewParticipationChanged();
    }

    private function toastPreviewParticipationStatus(): void
    {
        $status = session()->pull('status');
        if (is_string($status) && $status !== '') {
            $this->info($status);
        }
    }

    private function afterPreviewJoinSucceeded(Activity $activity): void
    {
        $activity->refresh();
        $this->afterEnrollmentOpenExternalFormIfNeeded($activity, wasDirectJoin: true);

        if ($this->externalFormModalOpen || $this->participantsInfoModalOpen) {
            $this->activityPreviewRefreshTick++;
            $this->afterPreviewParticipationChanged();

            return;
        }

        $this->showPreviewParticipationTab();
    }
}

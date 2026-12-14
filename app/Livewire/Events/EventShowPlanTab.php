<?php

namespace App\Livewire\Events;

use App\Domain\ActivityBadges\ActivityBadgeGroupBuilder;
use App\Domain\ActivityBadges\ActivityBadgeGroupConfig;
use App\Livewire\Concerns\WithUiConfirmModal;
use App\Models\Activity;
use App\Models\Event;
use App\Models\Slot;
use App\Models\User;
use App\Services\ActivityHostingModeService;
use App\Services\ActivityProposalDecisionService;
use App\Services\ActivitySlotAssignmentService;
use App\Services\EventSlotPresentationService;
use App\Services\SlotScheduleSyncService;
use App\Services\UserInterestService;
use App\Support\Discussions\DiscussionPostCount;
use App\Support\Events\EventProposalTypeCopy;
use App\Traits\AuthorizesOwnership;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Renderless;
use Livewire\Component;
use Mary\Traits\Toast;

/**
 * Programme / slots panel for {@see ShowEvent}. Mounted only when the shell `tab` is `plan`.
 * Tab selection and `?tab=` live on the parent; do not bind `tab` to the query string here.
 */
class EventShowPlanTab extends Component
{
    use AuthorizesOwnership;
    use Toast;
    use WithUiConfirmModal;

    #[Locked]
    public int $eventId;

    /**
     * Mirrors {@see ShowEvent::$tab} from the shell; for debugging/contracts — not read from the request URL.
     */
    public string $activeTab = 'plan';

    /** Free slots marked for “Propose an activity” preferred slots (slot ids). */
    public array $proposalSlotIds = [];

    /** Controls whether slots without attached activity are visible on the plan tab. */
    public ?bool $showEmptySlots = null;

    /** Tracks whether empty-slot auto-hide rule is currently active for this viewer. */
    public bool $emptySlotsRestricted = false;

    /** Bumped when slots change via async JS so the component re-renders. */
    public int $slotListVersion = 0;

    /** Bumped when activity roster changes should refresh plan tab counters. */
    public int $planCounterRefreshTick = 0;

    /** @var array<int|string, string> */
    public array $slotCancelReason = [];

    /**
     * When set by the parent shell, skips a duplicate Slot attachment query.
     *
     * @var list<int>|null
     */
    public ?array $attachedActivityIds = null;

    /**
     * When set by the parent shell, skips a duplicate interestedActivities query on mount.
     *
     * @var list<int>|null
     */
    public ?array $shellInterestedActivityIds = null;

    /** Activity ids the current user has marked interested (updated live on toggle). */
    public array $interestedActivityIds = [];

    /**
     * When true, the plan slots island renders eagerly (Livewire component tests).
     * Production HTTP SSR keeps this false so slots defer after first paint.
     */
    public bool $eagerPlanSlots = false;

    public function hydrate(): void
    {
        Event::findVisibleOrFail($this->eventId, auth()->user());
    }

    public function mount(int $eventId): void
    {
        $this->eventId = $eventId;
        $user = auth()->user();
        $event = Event::findVisibleOrFail($this->eventId, $user);
        $event->loadMissing(['enrollmentWindows']);
        $this->applyShowEmptySlotsPolicy($event, $user);
        $this->interestedActivityIds = $this->resolveInitialInterestedActivityIds();
    }

    /**
     * Opens the activity preview modal on the parent {@see ShowEvent} shell.
     */
    #[Renderless]
    public function openActivityPreview(int $activityId): void
    {
        $this->dispatch('open-event-activity-preview', activityId: $activityId);
    }

    #[On('event-show-plan-counter-bump')]
    public function bumpPlanCounterFromParentPreview(): void
    {
        $this->planCounterRefreshTick++;
    }

    public function toggleProposalSlot(int $slotId): void
    {
        $slot = Slot::query()
            ->whereKey($slotId)
            ->where('event_id', $this->eventId)
            ->whereNull('activity_id')
            ->first();
        if ($slot === null) {
            return;
        }

        $ids = array_map('intval', $this->proposalSlotIds);
        $key = array_search($slotId, $ids, true);
        if ($key !== false) {
            unset($ids[$key]);
            $this->proposalSlotIds = array_values($ids);
        } else {
            $this->proposalSlotIds = [...$ids, $slotId];
        }
    }

    public function toggleShowEmptySlots(): void
    {
        $this->showEmptySlots = ! ((bool) $this->showEmptySlots);
    }

    public function addActivityInterest(int $activityId, UserInterestService $interests): void
    {
        $event = Event::findVisibleOrFail($this->eventId, auth()->user());
        if ($event->isCancelled()) {
            $this->warning(__('ui.events.signup_blocked_cancelled'));

            return;
        }
        $activity = Activity::query()
            ->whereKey($activityId)
            ->whereHas('slot', fn ($q) => $q->where('event_id', $event->id))
            ->firstOrFail();

        $user = auth()->user();
        abort_unless($user !== null, 403);
        $interests->addActivityInterest($user, $activity);
        $id = (int) $activity->id;
        if (! in_array($id, $this->interestedActivityIds, true)) {
            $this->interestedActivityIds[] = $id;
        }
        $this->dispatch('event-show-shell-refresh');
        $this->success(__('ui.interests.added_activity'));
    }

    public function removeActivityInterest(int $activityId, UserInterestService $interests): void
    {
        $event = Event::findVisibleOrFail($this->eventId, auth()->user());
        $activity = Activity::query()
            ->whereKey($activityId)
            ->whereHas('slot', fn ($q) => $q->where('event_id', $event->id))
            ->firstOrFail();

        $user = auth()->user();
        abort_unless($user !== null, 403);
        $interests->removeActivityInterest($user, $activity);
        $id = (int) $activity->id;
        $this->interestedActivityIds = array_values(array_filter(
            $this->interestedActivityIds,
            static fn (int $interestedId): bool => $interestedId !== $id,
        ));
        $this->warning(__('ui.interests.removed_activity'));
    }

    #[On('slot-mutations-refresh')]
    public function refreshAfterSlotMutation(): void
    {
        $this->slotListVersion++;
        $event = Event::query()->visibleTo(auth()->user())->whereKey($this->eventId)->first();
        if ($event !== null) {
            $event->loadMissing(['slots.activity']);
            app(SlotScheduleSyncService::class)->syncSlotEndsForEvent($event);
            $event->loadMissing('slots');
            $freeIds = $event->slots->whereNull('activity_id')->pluck('id')->map(fn ($id) => (int) $id)->all();
            $this->proposalSlotIds = array_values(array_intersect(
                array_map('intval', $this->proposalSlotIds),
                $freeIds
            ));
        }
    }

    #[On('event-plan-activity-participation-updated')]
    public function refreshPlanCountersFromBroadcast(int|string|null $activityId = null): void
    {
        if ($activityId === null) {
            return;
        }

        $activityId = (int) $activityId;
        $belongsToThisEvent = Activity::query()
            ->whereKey($activityId)
            ->whereHas('slot', fn ($query) => $query->where('event_id', $this->eventId))
            ->exists();

        if (! $belongsToThisEvent) {
            return;
        }

        $this->planCounterRefreshTick++;
    }

    public function confirmDeleteSlot(int $slotId): void
    {
        $this->openConfirm(
            'delete_slot',
            __('Delete'),
            __('Are you sure?'),
            null,
            $slotId,
        );
    }

    public function confirmDetachActivityFromSlot(int $slotId): void
    {
        $this->openConfirm(
            'detach_activity_from_slot',
            __('ui.events.detach_activity_from_slot'),
            __('ui.events.detach_activity_from_slot_confirm'),
            null,
            $slotId,
        );
    }

    public function confirmCancelSlotActivity(int $slotId): void
    {
        $this->openConfirm(
            'cancel_slot_activity',
            __('ui.activities.cancel_action'),
            __('ui.activities.cancel_confirm'),
            null,
            $slotId,
        );
    }

    public function confirmReopenSlotActivity(int $slotId): void
    {
        $this->openConfirm(
            'reopen_slot_activity',
            __('ui.activities.reopen_action'),
            __('ui.activities.reopen_confirm'),
            null,
            $slotId,
        );
    }

    public function runConfirmedAction(
        ActivityProposalDecisionService $decisions,
        ActivityHostingModeService $hostingModes
    ): void {
        $action = $this->pendingAction;
        $slotId = $this->pendingContextId;
        $this->closeConfirm();

        if ($action === null) {
            return;
        }

        match ($action) {
            'delete_slot' => $slotId !== null ? $this->deleteSlot($slotId) : null,
            'detach_activity_from_slot' => $slotId !== null ? $this->detachActivityFromSlot($slotId, $decisions) : null,
            'cancel_slot_activity' => $slotId !== null ? $this->cancelSlotActivity($slotId, $hostingModes) : null,
            'reopen_slot_activity' => $slotId !== null ? $this->reopenSlotActivity($slotId, $hostingModes) : null,
            default => null,
        };
    }

    public function deleteSlot(int $slotId): void
    {
        $event = Event::findVisibleOrFail($this->eventId, auth()->user());
        $slot = Slot::query()->whereKey($slotId)->firstOrFail();

        if ((int) $slot->event_id !== (int) $event->id) {
            abort(404);
        }

        $this->authorizeEventSlot($slot);
        $slot->delete();
        $this->proposalSlotIds = array_values(array_filter(
            $this->proposalSlotIds,
            fn ($id) => (int) $id !== (int) $slotId
        ));
        $this->syncSlotEndsForThisEvent();
        $this->success(__('Slot deleted.'));
    }

    public function detachActivityFromSlot(int $slotId, ActivityProposalDecisionService $decisions): void
    {
        $event = Event::findVisibleOrFail($this->eventId, auth()->user());
        $this->authorizeCreatedBy($event);

        $slot = Slot::query()
            ->whereKey($slotId)
            ->where('event_id', $event->id)
            ->firstOrFail();

        if ($slot->activity_id === null) {
            return;
        }

        try {
            $decisions->detachActivityFromSlot($event, $slot);
        } catch (ValidationException $e) {
            $messages = collect($e->errors())->flatten()->filter()->values();
            if ($messages->isNotEmpty()) {
                $this->warning((string) $messages->first());
            } else {
                $this->warning(__('ui.status.oops'));
            }

            foreach ($e->errors() as $messages) {
                foreach ($messages as $message) {
                    $this->addError('detachActivityFromSlot', $message);
                }
            }

            return;
        }

        $this->dispatch('slot-mutations-refresh');
        $this->dispatch('event-show-shell-refresh');
        $this->success(__('ui.status.activity_detached_from_slot'));
    }

    public function moveActivityToSlot(
        int $activityId,
        int $position,
        int $targetSlotId,
        ActivitySlotAssignmentService $assignments,
    ): void {
        unset($position);

        $event = Event::findVisibleOrFail($this->eventId, auth()->user());
        $this->authorizeCreatedBy($event);

        $sourceSlot = Slot::query()
            ->where('event_id', $event->id)
            ->where('activity_id', $activityId)
            ->with(['activity', 'activityTypes'])
            ->first();

        if ($sourceSlot === null) {
            throw ValidationException::withMessages([
                'activity_id' => [__('validation.exists', ['attribute' => 'activity_id'])],
            ]);
        }

        $targetSlot = Slot::query()
            ->whereKey($targetSlotId)
            ->where('event_id', $event->id)
            ->with(['activity', 'activityTypes'])
            ->firstOrFail();

        try {
            $result = $assignments->moveOrSwap($event, $sourceSlot, $targetSlot);
        } catch (ValidationException $e) {
            $messages = collect($e->errors())->flatten()->filter()->values();
            if ($messages->isNotEmpty()) {
                $this->warning((string) $messages->first());
            } else {
                $this->warning(__('ui.status.oops'));
            }

            foreach ($e->errors() as $fieldMessages) {
                foreach ($fieldMessages as $message) {
                    $this->addError('moveActivityToSlot', $message);
                }
            }

            return;
        }

        if ($result === ActivitySlotAssignmentService::RESULT_NOOP) {
            return;
        }

        $this->refreshAfterSlotMutation();

        $this->success(match ($result) {
            ActivitySlotAssignmentService::RESULT_SWAP => __('ui.status.activities_swapped_slots'),
            default => __('ui.status.activity_moved_to_slot'),
        });
    }

    public function cancelSlotActivity(int $slotId, ActivityHostingModeService $hostingModes): void
    {
        $event = Event::findVisibleOrFail($this->eventId, auth()->user());
        $slot = Slot::query()
            ->with('activity')
            ->whereKey($slotId)
            ->where('event_id', $event->id)
            ->firstOrFail();

        $activity = $slot->activity;
        if ($activity === null) {
            return;
        }

        $user = auth()->user();
        abort_unless($user?->canModifyEntity($event) || $user?->canModifyEntity($activity), 403);

        $rawReason = $this->slotCancelReason[$slotId]
            ?? $this->slotCancelReason[(string) $slotId]
            ?? null;
        $reason = is_string($rawReason) ? trim($rawReason) : null;
        if ($reason === '') {
            $reason = null;
        }
        $reasonValidation = Validator::make(
            ['reason' => $reason],
            ['reason' => ['nullable', 'string', 'max:1000']]
        );
        if ($reasonValidation->fails()) {
            foreach ($reasonValidation->errors()->all() as $message) {
                $this->addError('slotCancelReason.'.$slotId, $message);
            }

            return;
        }
        $reason = $reasonValidation->validated()['reason'] ?? null;

        $result = $hostingModes->cancel($activity, $user, $reason);
        if ($result->rateLimited) {
            $this->warning(__('ui.common.lifecycle_rate_limited'));

            return;
        }
        if (! $result->performed) {
            return;
        }

        unset($this->slotCancelReason[$slotId], $this->slotCancelReason[(string) $slotId]);
        $this->slotListVersion++;
        $this->syncSlotEndsForThisEvent();
        $this->success(__('ui.activities.cancelled_status'));
    }

    public function reopenSlotActivity(int $slotId, ActivityHostingModeService $hostingModes): void
    {
        $event = Event::findVisibleOrFail($this->eventId, auth()->user());
        $slot = Slot::query()
            ->with('activity')
            ->whereKey($slotId)
            ->where('event_id', $event->id)
            ->firstOrFail();

        $activity = $slot->activity;
        if ($activity === null) {
            return;
        }

        $user = auth()->user();
        abort_unless($user?->canModifyEntity($event) || $user?->canModifyEntity($activity), 403);

        $result = $hostingModes->reopen($activity, $user);
        if ($result->rateLimited) {
            $this->warning(__('ui.common.lifecycle_rate_limited'));

            return;
        }
        if (! $result->performed) {
            return;
        }

        $this->slotListVersion++;
        $this->syncSlotEndsForThisEvent();
        $this->success(__('ui.activities.reopened_status'));
    }

    protected function syncSlotEndsForThisEvent(): void
    {
        $event = Event::query()->visibleTo(auth()->user())->whereKey($this->eventId)->first();
        if ($event === null) {
            return;
        }
        $event->load(['slots.activity']);
        app(SlotScheduleSyncService::class)->syncSlotEndsForEvent($event);
    }

    public function render(EventSlotPresentationService $slotPresentation): View
    {
        $event = Event::findVisibleOrFail($this->eventId, auth()->user());

        $event->loadMissing([
            'places.city.translations',
            'enrollmentWindows',
            'links',
        ]);

        $enrollment = $slotPresentation->enrollmentPresentation($event, now());
        $user = auth()->user();
        $canManageEvent = $user !== null && $user->canModifyEntity($event);
        $this->applyShowEmptySlotsPolicy($event, $user);

        return view('livewire.events.event-show-plan-tab', [
            'event' => $event,
            'canManageEvent' => $canManageEvent,
            'activeEnrollmentWindow' => $enrollment->activeWindow,
            'canShowPlanActivityProposalUi' => $event->allowsActivityProposalUi(now()),
            'proposalTypesPhrase' => app(EventProposalTypeCopy::class)->typesPhraseForEvent($event),
            'eagerPlanSlots' => $this->eagerPlanSlots,
            // Light existence check for view contracts / empty-slot chrome (full graph stays deferred).
            'hasEmptySlots' => Slot::query()
                ->where('event_id', $event->id)
                ->whereNull('activity_id')
                ->exists(),
        ]);
    }

    /**
     * Heavy plan-slot graph for the deferred `event-plan-slots` island.
     * Called only when the island renders (after first paint, or eagerly in tests).
     *
     * @return array<string, mixed>
     */
    public function planSlotsViewData(): array
    {
        $slotPresentation = app(EventSlotPresentationService::class);
        $badgeGroupBuilder = app(ActivityBadgeGroupBuilder::class);

        $event = Event::findVisibleOrFail($this->eventId, auth()->user());
        $user = auth()->user();
        $canManageEvent = $user !== null && $user->canModifyEntity($event);
        $this->applyShowEmptySlotsPolicy($event, $user);

        // Write-side repair: organizers only, when slots actually load.
        if ($canManageEvent) {
            $event->loadMissing(['slots.activity']);
            app(SlotScheduleSyncService::class)->syncSlotEndsForEvent($event);
        }

        /** @var list<string>|null $slotSurfaceTagKeys */
        $slotSurfaceTagKeys = config('activity-badges.surfaces.event_slot.tag_category_keys');

        $event->load([
            'slots' => fn ($q) => $q->with([
                'place.city.translations',
                'place.parent.city.translations',
                'activity' => fn ($aq) => $aq->with([
                    'creator',
                    'organization',
                    'media',
                    'tagMedia',
                    'galleryMedia',
                    'tags' => function ($query) use ($slotSurfaceTagKeys) {
                        $query->with(['translations', 'tagCategory', 'media']);
                        if (is_array($slotSurfaceTagKeys) && $slotSurfaceTagKeys !== []) {
                            $query->whereHas('tagCategory', fn ($qc) => $qc->whereIn('key', $slotSurfaceTagKeys));
                        }
                    },
                    'activityType.media',
                    'canceller',
                ])->withCount([
                    'participants',
                    'waitlist',
                    'interestedUsers',
                ]),
                'activityTypes',
            ])->orderBy('starts_at'),
            'enrollmentWindows',
        ]);

        foreach ($event->slots as $slot) {
            if ($slot->activity !== null) {
                $slot->activity->setRelation('slot', $slot);
            }
        }

        $enrollment = $slotPresentation->enrollmentPresentation($event, now());
        $slotHourGroups = $slotPresentation->slotHourGroupsForEvent($event);
        $planTabAutoOpenDay = $slotPresentation->closestSlotDayForAutoOpen(
            $slotHourGroups,
            (bool) $this->showEmptySlots,
        );

        $slotCardBadgeItemsByActivityId = [];
        $slotTypeBadgeItemsBySlotId = [];
        $occupiedActivityIds = [];
        foreach ($event->slots as $slot) {
            $activity = $slot->activity;
            if ($activity !== null) {
                $activityId = (int) $activity->id;
                $occupiedActivityIds[] = $activityId;
                $slotCardBadgeItemsByActivityId[$activityId] = $badgeGroupBuilder->build(
                    $activity,
                    ActivityBadgeGroupConfig::eventSlotCard(),
                );
            } else {
                $slotActivityTypes = collect($slot->activityTypes)
                    ->map(fn ($row) => $row->slug ? __('ui.activities.types.'.$row->slug) : null)
                    ->filter()
                    ->unique()
                    ->values();
                if ($slotActivityTypes->isNotEmpty()) {
                    $slotTypeBadgeItemsBySlotId[(int) $slot->id] = $badgeGroupBuilder->buildActivityTypeChips(
                        $slotActivityTypes,
                    );
                }
            }
        }

        return [
            'event' => $event,
            'canManageEvent' => $canManageEvent,
            'activeEnrollmentWindow' => $enrollment->activeWindow,
            'activeWindowRemainingByActivityId' => $enrollment->remainingByActivityId,
            'canShowPlanActivityProposalUi' => $event->allowsActivityProposalUi(now()),
            'proposalTypesPhrase' => app(EventProposalTypeCopy::class)->typesPhraseForEvent($event),
            'showEmptySlots' => (bool) $this->showEmptySlots,
            'hasEmptySlots' => $event->slots->contains(
                fn (Slot $slot): bool => $slot->activity === null,
            ),
            'emptySlotsRestricted' => $this->shouldRestrictEmptySlots($event, $user),
            'interestedActivityIds' => $this->interestedActivityIds,
            'slotHourGroups' => $slotHourGroups,
            'planTabAutoOpenDay' => $planTabAutoOpenDay,
            'slotCardBadgeItemsByActivityId' => $slotCardBadgeItemsByActivityId,
            'slotTypeBadgeItemsBySlotId' => $slotTypeBadgeItemsBySlotId,
            'discussionPostCountsByActivityId' => DiscussionPostCount::countsForDiscussableIds(
                'activity',
                $occupiedActivityIds,
            ),
            'eventHasMultipleVenues' => $event->uniqueVenues()->count() > 1,
        ];
    }

    /**
     * @return list<int>
     */
    private function resolveInitialInterestedActivityIds(): array
    {
        if ($this->shellInterestedActivityIds !== null) {
            return array_values(array_map(
                static fn ($id) => (int) $id,
                $this->shellInterestedActivityIds,
            ));
        }

        $user = auth()->user();
        if ($user === null) {
            return [];
        }

        $eventActivityIds = $this->attachedActivityIds ?? Slot::query()
            ->where('event_id', $this->eventId)
            ->whereNotNull('activity_id')
            ->pluck('activity_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($eventActivityIds === []) {
            return [];
        }

        return $user->interestedActivities()
            ->whereIn('activities.id', $eventActivityIds)
            ->pluck('activities.id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function shouldRestrictEmptySlots(Event $event, ?User $user): bool
    {
        $canManageEvent = $user !== null && $user->canModifyEntity($event);

        return ! $canManageEvent
            && $event->starts_at !== null
            && now()->gte($event->starts_at);
    }

    private function applyShowEmptySlotsPolicy(Event $event, ?User $user): void
    {
        $shouldRestrict = $this->shouldRestrictEmptySlots($event, $user);
        if ($this->showEmptySlots === null || $this->emptySlotsRestricted !== $shouldRestrict) {
            $this->showEmptySlots = ! $shouldRestrict;
            $this->emptySlotsRestricted = $shouldRestrict;
        }
    }
}

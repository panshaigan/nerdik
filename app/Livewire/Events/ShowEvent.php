<?php

namespace App\Livewire\Events;

use App\Livewire\ActivityProposals\ProposalDiscussionSheet;
use App\Livewire\Concerns\WithUiConfirmModal;
use App\Livewire\EntityLinks\ManageEntityLinks;
use App\Models\Event;
use App\Models\Place;
use App\Models\Slot;
use App\Services\CancellationNotificationDispatcher;
use App\Services\EventProgrammeCancellationSyncService;
use App\Services\EventShowReadCache;
use App\Services\LifecycleMutationRateLimiter;
use App\Services\UserInterestService;
use App\Support\Calendar\CalendarLinks;
use App\Support\Discussions\DiscussionPostCount;
use App\Support\Discussions\DiscussionTabLabel;
use App\Support\Events\EventProposalTypeCopy;
use App\Support\Events\PlayerProposalTabLabel;
use App\Support\Sharing\ShareLinks;
use App\Support\Ui\EventListingImageResolver;
use App\Traits\AuthorizesOwnership;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Mary\Traits\Toast;

/**
 * Event show shell: owns `tab` and the `?tab=` query string ({@see self::$tab}, {@see self::normalizeTab()}).
 * Nested tab components receive {@see ShowEvent::$tab} via the `active-tab` Blade prop only; they must not use
 * {@see Url} or read `tab` from the request for routing UI state.
 *
 * Default tab when `?tab=` is absent (see {@see self::resolveDefaultTab()}): pending proposals for organizers,
 * otherwise plan (canonical bare `/events/{slug}` URL).
 */
class ShowEvent extends Component
{
    use AuthorizesOwnership;
    use Toast;
    use WithUiConfirmModal;

    #[Locked]
    public int $eventId;

    /**
     * Active main panel tab; synchronized with `?tab=` on this component only (see {@see ShowEvent::$queryString}).
     */
    public string $tab = 'plan';

    /**
     * Tab keys whose panel Livewire children stay mounted so switching tabs does not wipe rendered content during requests.
     *
     * @var list<string>
     */
    public array $mountedTabs = [];

    /** Query string binding for {@see ShowEvent::$tab}. Nested tab Livewire children do not declare their own `tab` URL binding. */
    public ?int $post = null;

    public ?int $proposal_discussion = null;

    public ?int $proposal_post = null;

    protected array $queryString = [
        'tab' => ['except' => 'plan'],
        'post' => ['except' => null],
        'proposal_discussion' => ['except' => null],
        'proposal_post' => ['except' => null],
    ];

    /** Bumped when nested tabs mutate programme shell meta (e.g. proposals cleared). */
    public int $shellRefreshTick = 0;

    public ?string $eventCancelReason = null;

    /** True after the organizer hydrates the mass-create slots modal (data loaded once). */
    public bool $slotCreateModalReady = false;

    /** @var list<string> */
    public array $slotModalNameSuggestions = [];

    /** @var list<string> */
    public array $slotModalBaseNameSuggestions = [];

    /**
     * Room rows grouped by venue place id for the mass-create modal.
     *
     * @var array<int, list<array{id: int, name: string}>>
     */
    public array $slotModalRoomsByVenueId = [];

    public function hydrate(): void
    {
        Event::query()->visibleTo(auth()->user())->whereKey($this->eventId)->firstOrFail();
    }

    public function mount(Event $event): void
    {
        abort_unless($event->isVisibleTo(auth()->user()), 404);

        $event->loadMissing('enrollmentWindows');
        $this->eventId = $event->id;

        if (! request()->has('tab')) {
            $this->tab = $this->resolveDefaultTab($event);
        } else {
            $this->tab = $this->normalizeTab($this->tab);
        }

        $this->mountedTabs = [$this->tab];
        $user = auth()->user();
        if (in_array($this->tab, ['proposals', 'player-proposals'], true) && ($user === null || ! $user->canModifyEntity($event))) {
            $this->tab = 'plan';
            $this->mountedTabs = [$this->tab];
        }

        if ($this->proposal_discussion === null && request()->filled('proposal_discussion')) {
            $this->proposal_discussion = (int) request()->query('proposal_discussion');
        }

        if ($this->proposal_post === null && request()->filled('proposal_post')) {
            $this->proposal_post = (int) request()->query('proposal_post');
        }

        if ($this->proposal_discussion !== null && $user !== null && $user->canModifyEntity($event)) {
            $this->tab = 'proposals';
            if (! in_array('proposals', $this->mountedTabs, true)) {
                $this->mountedTabs[] = 'proposals';
            }

            $this->dispatch(
                'open-proposal-discussion',
                proposalId: (int) $this->proposal_discussion,
                focusPostId: $this->proposal_post,
            )->to(ProposalDiscussionSheet::class);
        }
    }

    #[On('proposal-discussion-opened')]
    public function syncOpenedProposalDiscussion(int $proposalId): void
    {
        $this->proposal_discussion = $proposalId;
        $this->tab = 'proposals';
        if (! in_array('proposals', $this->mountedTabs, true)) {
            $this->mountedTabs[] = 'proposals';
        }
    }

    #[On('proposal-discussion-closed')]
    public function clearProposalDiscussionQuery(): void
    {
        $this->proposal_discussion = null;
        $this->proposal_post = null;
    }

    public function updatedTab(string $value): void
    {
        $this->tab = $this->normalizeTab($value);
        if (! in_array($this->tab, $this->mountedTabs, true)) {
            $this->mountedTabs[] = $this->tab;

            return;
        }

        $this->skipRender();
    }

    #[On('event-show-shell-refresh')]
    public function refreshShellFromNestedTabs(): void
    {
        $this->shellRefreshTick++;
    }

    #[On('event-proposal-submitted-broadcast')]
    public function refreshShellForIncomingProposalBroadcast(int|string $eventId): void
    {
        if ((int) $eventId !== (int) $this->eventId) {
            return;
        }

        $event = Event::query()->visibleTo(auth()->user())->whereKey($this->eventId)->first();
        if ($event === null) {
            return;
        }

        $user = auth()->user();
        if ($user === null || ! $user->canModifyEntity($event)) {
            return;
        }

        $this->shellRefreshTick++;
    }

    public function addInterest(UserInterestService $interests): void
    {
        $event = Event::query()->visibleTo(auth()->user())->whereKey($this->eventId)->firstOrFail();
        if ($event->isCancelled()) {
            $this->warning(__('ui.events.signup_blocked_cancelled'));

            return;
        }
        $user = auth()->user();
        abort_unless($user !== null, 403);
        $interests->addEventInterest($user, $event);
        $this->success(__('ui.interests.added_event'));
    }

    public function removeInterest(UserInterestService $interests): void
    {
        $event = Event::query()->visibleTo(auth()->user())->whereKey($this->eventId)->firstOrFail();
        $user = auth()->user();
        abort_unless($user !== null, 403);
        $interests->removeEventInterest($user, $event);
        $this->warning(__('ui.interests.removed_event'));
    }

    /**
     * Opens the entity-links modal (organizers / admins).
     */
    public function openAddEntityLink(): void
    {
        $event = Event::query()->visibleTo(auth()->user())->whereKey($this->eventId)->firstOrFail();
        $user = auth()->user();
        abort_unless($user !== null && $user->canManageEntityLinks($event), 403);

        $this->dispatch(
            'open-add-entity-link',
            key: $event->getMorphClass().'-'.$event->id,
        )->to(ManageEntityLinks::class);
    }

    /**
     * Loads mass-create modal data once and opens the dialog (organizers only).
     */
    public function openScheduleActivityModal(): void
    {
        $event = Event::query()->visibleTo(auth()->user())->whereKey($this->eventId)->firstOrFail();
        $user = auth()->user();
        abort_unless($user !== null && $user->canModifyEntity($event), 403);
        abort_if($event->isCancelled(), 403);

        $this->dispatch('open-schedule-activity', eventId: $this->eventId)
            ->to(CreateScheduledActivityForm::class);
    }

    public function openSlotCreateModal(): void
    {
        $event = Event::query()->visibleTo(auth()->user())->whereKey($this->eventId)->with('places')->firstOrFail();
        $user = auth()->user();
        abort_unless($user !== null && $user->canModifyEntity($event), 403);

        if (! $this->slotCreateModalReady) {
            $this->slotModalNameSuggestions = Slot::distinctNameSuggestionsForUser($user->id);
            $this->slotModalBaseNameSuggestions = Slot::baseNameSuggestionsForUser($user->id);

            $slotMassVenues = $event->places->filter(fn ($p) => $p->type === 'venue')->values();
            $venueIds = $slotMassVenues->pluck('id');
            $this->slotModalRoomsByVenueId = [];
            if ($venueIds->isNotEmpty()) {
                $children = Place::query()
                    ->whereIn('parent_id', $venueIds)
                    ->where('type', 'room')
                    ->orderBy('name')
                    ->get()
                    ->groupBy('parent_id');
                foreach ($slotMassVenues as $v) {
                    $this->slotModalRoomsByVenueId[$v->id] = ($children[$v->id] ?? collect())
                        ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name])
                        ->values()
                        ->all();
                }
            }

            $this->slotCreateModalReady = true;
        }

        $this->js(<<<'JS'
            queueMicrotask(() => {
                document.getElementById('event-slots-create-modal')?.showModal();
                requestAnimationFrame(() => {
                    document.getElementById('event-slots-create-modal')?.showModal();
                });
            });
        JS);
    }

    public function deleteEvent(): void
    {
        $event = Event::query()->visibleTo(auth()->user())->whereKey($this->eventId)->firstOrFail();
        $this->authorizeCreatedBy($event);
        if ($event->organiserHardDeleteBlockedWhileActive()) {
            $this->warning(__('ui.events.delete_forbidden_use_cancel'));

            return;
        }

        $cancelledBy = auth()->user();
        if ($cancelledBy !== null && ! $event->isCancelled()) {
            app(CancellationNotificationDispatcher::class)->notifyEventCancelled($event, $cancelledBy);
        }
        $event->delete();
        $this->success(__('Event deleted.'));
        $this->redirect(route('search.index'), navigate: true);
    }

    public function cancelEvent(LifecycleMutationRateLimiter $lifecycleRateLimiter): void
    {
        $event = Event::query()->visibleTo(auth()->user())->whereKey($this->eventId)->firstOrFail();
        $this->authorizeCreatedBy($event);
        if ($event->isCancelled()) {
            return;
        }
        if (! $event->qualifiesForExplicitOrganiserCancellation()) {
            $this->warning(__('ui.events.cancel_only_when_programme_nonempty'));

            return;
        }

        $user = auth()->user();
        abort_unless($user !== null, 403);

        if ($lifecycleRateLimiter->isRateLimitedForEvent($user, $event)) {
            $this->warning(__('ui.common.lifecycle_rate_limited'));

            return;
        }

        $reason = $this->eventCancelReason !== null ? trim($this->eventCancelReason) : null;
        if ($reason === '') {
            $reason = null;
        }
        if ($reason !== null && mb_strlen($reason) > 1000) {
            $this->addError('eventCancelReason', __('validation.max.string', [
                'attribute' => 'cancel_reason',
                'max' => 1000,
            ]));

            return;
        }

        DB::transaction(function () use ($event, $reason, $user): void {
            $event->update([
                'cancelled_at' => now(),
                'cancelled_by' => $user->id,
                'cancel_reason' => $reason,
            ]);

            app(EventProgrammeCancellationSyncService::class)->cancelScheduledActivitiesForEvent(
                $event,
                $user,
                $reason
            );
        });
        $this->eventCancelReason = null;

        $lifecycleRateLimiter->recordEventMutation($user, $event);
        app(CancellationNotificationDispatcher::class)->notifyEventCancelled($event->fresh(), $user);
        $this->success(__('ui.events.cancelled_status'));

        $this->dispatch('slot-mutations-refresh');
    }

    public function reopenEvent(LifecycleMutationRateLimiter $lifecycleRateLimiter): void
    {
        $event = Event::query()->visibleTo(auth()->user())->whereKey($this->eventId)->firstOrFail();
        $this->authorizeCreatedBy($event);

        if (! $event->isCancelled()) {
            return;
        }

        $user = auth()->user();
        abort_unless($user !== null, 403);

        if ($lifecycleRateLimiter->isRateLimitedForEvent($user, $event)) {
            $this->warning(__('ui.common.lifecycle_rate_limited'));

            return;
        }

        DB::transaction(function () use ($event): void {
            app(EventProgrammeCancellationSyncService::class)->reopenActivitiesCancelledWithEvent($event);

            $event->update([
                'cancelled_at' => null,
                'cancelled_by' => null,
                'cancel_reason' => null,
            ]);
        });

        $lifecycleRateLimiter->recordEventMutation($user, $event);
        app(CancellationNotificationDispatcher::class)->notifyEventReopened($event->fresh(), $user);
        $this->success(__('ui.events.reopened_status'));

        $this->dispatch('slot-mutations-refresh');
    }

    public function confirmDeleteEvent(): void
    {
        $this->openConfirm(
            'delete_event',
            __('Delete'),
            __('Are you sure you want to delete this event?'),
        );
    }

    public function confirmCancelEvent(): void
    {
        $this->openConfirm(
            'cancel_event',
            __('ui.events.cancel_action'),
            __('ui.events.cancel_confirm'),
        );
    }

    public function confirmReopenEvent(): void
    {
        $this->openConfirm(
            'reopen_event',
            __('ui.events.reopen_action'),
            __('ui.events.reopen_confirm'),
        );
    }

    public function runConfirmedAction(LifecycleMutationRateLimiter $lifecycleRateLimiter): void
    {
        $action = $this->pendingAction;
        $this->closeConfirm();

        if ($action === null) {
            return;
        }

        match ($action) {
            'delete_event' => $this->deleteEvent(),
            'cancel_event' => $this->cancelEvent($lifecycleRateLimiter),
            'reopen_event' => $this->reopenEvent($lifecycleRateLimiter),
            default => null,
        };
    }

    public function render(
        EventShowReadCache $eventShowReadCache,
        EventListingImageResolver $eventListingImageResolver,
        ShareLinks $shareLinks,
        CalendarLinks $calendarLinks,
    ): View {
        $this->toastFromSessionStatus();

        $event = Event::query()->visibleTo(auth()->user())->whereKey($this->eventId)->firstOrFail();

        $event->load([
            'creator',
            'canceller',
            'organization',
            'eventSeries',
            'listingMedia',
            'places',
            'enrollmentWindows',
            'slots.activityTypes',
            'slots.activity.activityType',
        ]);

        $user = auth()->user();
        $canManageEvent = $user !== null && $user->canManageEvent($event);

        $previousInSeries = $event->previousInSeries();
        $nextInSeries = $event->nextInSeries();

        $eventActivityIds = $this->slotAttachmentActivityIdsForEvent($event->id);
        [$confirmedActivitiesCount, $confirmedParticipantsCount, $availablePlaces] = $eventShowReadCache->programmeStats($event->id);
        $availablePlacesLabel = $availablePlaces === null ? '∞' : (string) $availablePlaces;

        $pendingProposalsCount = $canManageEvent
            ? $eventShowReadCache->pendingProposalsCount((int) $event->id)
            : 0;
        $ignoredProposalsCount = $canManageEvent
            ? $eventShowReadCache->ignoredProposalsCount((int) $event->id)
            : 0;
        $hasPendingProposals = $canManageEvent && $pendingProposalsCount > 0;
        $hasOrganizerProposalInbox = $canManageEvent
            && $eventShowReadCache->hasOrganizerProposalInbox((int) $event->id);

        $hasOrganizerPlayerProposalInbox = $canManageEvent
            && $eventShowReadCache->hasOrganizerPlayerProposalInbox((int) $event->id);
        $pendingPlayerProposalGroupsCount = $canManageEvent
            ? $eventShowReadCache->pendingPlayerProposalGroupsCount((int) $event->id)
            : 0;
        $hasPendingPlayerProposals = $canManageEvent && $pendingPlayerProposalGroupsCount > 0;

        if ($this->tab === 'proposals' && (! $canManageEvent || ! $hasOrganizerProposalInbox)) {
            $this->tab = 'plan';
            if (! in_array('plan', $this->mountedTabs, true)) {
                $this->mountedTabs[] = 'plan';
            }
        }

        if ($this->tab === 'player-proposals' && (! $canManageEvent || ! $hasOrganizerPlayerProposalInbox)) {
            $this->tab = 'plan';
            if (! in_array('plan', $this->mountedTabs, true)) {
                $this->mountedTabs[] = 'plan';
            }
        }

        $hasInterest = $user !== null
            ? $user->interestedEvents()->whereKey($event->id)->exists()
            : false;
        $interestedActivityIds = $user !== null && $eventActivityIds !== []
            ? $user->interestedActivities()
                ->whereIn('activities.id', $eventActivityIds)
                ->pluck('activities.id')
                ->map(fn ($id) => (int) $id)
                ->all()
            : [];

        $interestedPeopleCount = $eventShowReadCache->eventInterestedCount((int) $event->id);

        $canShowPlanActivityProposalUi = $event->allowsActivityProposalUi(now());
        $proposalTypesPhrase = app(EventProposalTypeCopy::class)->typesPhraseForEvent($event);

        $slotNameSuggestions = [];
        $slotMassVenues = collect();
        $slotMassRoomsByVenueId = [];
        $slotBaseNameSuggestions = [];
        if ($canManageEvent && $this->slotCreateModalReady) {
            $slotNameSuggestions = $this->slotModalNameSuggestions;
            $slotBaseNameSuggestions = $this->slotModalBaseNameSuggestions;
            $slotMassVenues = $event->places->filter(fn ($p) => $p->type === 'venue')->values();
            $slotMassRoomsByVenueId = $this->slotModalRoomsByVenueId;
        }

        return view('livewire.events.show-event', [
            'event' => $event,
            'coverPicture' => $eventListingImageResolver->resolve($event, 'page_backdrop'),
            'sharePayload' => $shareLinks->forEvent($event),
            'calendarPayload' => $calendarLinks->forEvent($event),
            'attachedActivityIds' => $eventActivityIds,
            'eventSignupPressureBlocksDelete' => $event->organiserHardDeleteBlockedWhileActive(),
            'hasPendingProposals' => $hasPendingProposals,
            'hasOrganizerProposalInbox' => $hasOrganizerProposalInbox,
            'pendingProposalsCount' => $pendingProposalsCount,
            'ignoredProposalsCount' => $ignoredProposalsCount,
            'canManageEvent' => $canManageEvent,
            'hasInterest' => $hasInterest,
            'interestedActivityIds' => $interestedActivityIds,
            'confirmedActivitiesCount' => $confirmedActivitiesCount,
            'confirmedParticipantsCount' => $confirmedParticipantsCount,
            'availablePlacesLabel' => $availablePlacesLabel,
            'interestedPeopleCount' => $interestedPeopleCount,
            'canShowPlanActivityProposalUi' => $canShowPlanActivityProposalUi,
            'proposalTypesPhrase' => $proposalTypesPhrase,
            'hasOrganizerPlayerProposalInbox' => $hasOrganizerPlayerProposalInbox,
            'hasPendingPlayerProposals' => $hasPendingPlayerProposals,
            'pendingPlayerProposalGroupsCount' => $pendingPlayerProposalGroupsCount,
            'previousInSeries' => $previousInSeries,
            'nextInSeries' => $nextInSeries,
            'slotNameSuggestions' => $slotNameSuggestions,
            'slotMassVenues' => $slotMassVenues,
            'slotMassRoomsByVenueId' => $slotMassRoomsByVenueId,
            'slotBaseNameSuggestions' => $slotBaseNameSuggestions,
            'slotCreateModalReady' => $this->slotCreateModalReady,
            'discussionTabLabel' => DiscussionTabLabel::forCount(DiscussionPostCount::forSubject($event)),
            'playerProposalsTabLabel' => $canManageEvent && $hasOrganizerPlayerProposalInbox
                ? PlayerProposalTabLabel::forCount($pendingPlayerProposalGroupsCount)
                : e((string) __('ui.player_proposals.tab_label')),
        ]);
    }

    private function toastFromSessionStatus(): void
    {
        $status = session()->pull('status');
        if (! is_string($status) || $status === '') {
            return;
        }

        // Prefer ui.toast over Mary $this->success(): on full-page loads the Livewire
        // component hydrates before <x-toast /> defines window.toast, so $this->js() is a no-op.
        // toast-from-session sits after the toaster in the layout and fires reliably.
        session()->now('ui.toast', [
            'type' => 'success',
            'title' => $status,
        ]);
    }

    /**
     * @return list<int>
     */
    private function slotAttachmentActivityIdsForEvent(int $eventId): array
    {
        return Slot::query()
            ->where('event_id', $eventId)
            ->whereNotNull('activity_id')
            ->pluck('activity_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    private function normalizeTab(?string $value): string
    {
        return in_array($value, ['plan', 'map', 'proposals', 'player-proposals', 'discussion'], true) ? $value : 'plan';
    }

    private function resolveDefaultTab(Event $event): string
    {
        $user = auth()->user();
        $eventShowReadCache = app(EventShowReadCache::class);

        if ($user !== null && $user->canModifyEntity($event)) {
            if ($eventShowReadCache->hasPendingProposals((int) $event->id)) {
                return 'proposals';
            }

            if ($eventShowReadCache->hasPendingPlayerProposals((int) $event->id)) {
                return 'player-proposals';
            }
        }

        return 'plan';
    }
}

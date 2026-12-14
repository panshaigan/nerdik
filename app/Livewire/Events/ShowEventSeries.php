<?php

namespace App\Livewire\Events;

use App\Domain\ActivityBadges\ActivityBadgeGroupBuilder;
use App\Livewire\Concerns\WithActivityPreviewModal;
use App\Livewire\Concerns\WithEventPreviewModal;
use App\Livewire\Concerns\WithSeriesActivitiesSort;
use App\Livewire\Concerns\WithSeriesListingPagination;
use App\Livewire\Concerns\WithSeriesShowPast;
use App\Livewire\Concerns\WithUiConfirmModal;
use App\Livewire\EntityLinks\ManageEntityLinks;
use App\Models\Activity;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\User;
use App\Services\ActivityParticipationViewService;
use App\Services\ActivityPeopleStats;
use App\Services\EventActivitySignupService;
use App\Services\EventShowReadCache;
use App\Services\Tags\TagCategoryStatsService;
use App\Services\UserInterestService;
use App\Support\Browse\BrowseSearchUrl;
use App\Support\Calendar\CalendarLinks;
use App\Support\Discussions\DiscussionPostCount;
use App\Support\Discussions\DiscussionTabLabel;
use App\Support\Sharing\ShareLinks;
use App\Support\Ui\BrowseListingCardPresenter;
use App\Support\Ui\EventListingImageResolver;
use App\Traits\AuthorizesOwnership;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Mary\Traits\Toast;

class ShowEventSeries extends Component
{
    use AuthorizesOwnership;
    use Toast;
    use WithActivityPreviewModal;
    use WithEventPreviewModal;
    use WithSeriesActivitiesSort;
    use WithSeriesListingPagination;
    use WithSeriesShowPast;
    use WithUiConfirmModal;

    #[Locked]
    public int $eventSeriesId;

    public string $tab = 'events';

    public bool $editSeriesModalOpen = false;

    public string $editSeriesName = '';

    public ?string $editSeriesDescription = null;

    public ?int $post = null;

    /** @var list<string> */
    public array $mountedTabs = [];

    protected array $queryString = [
        'tab' => ['except' => 'events'],
        'post' => ['except' => null],
    ];

    public function hydrate(): void
    {
        $series = EventSeries::query()->whereKey($this->eventSeriesId)->firstOrFail();
        abort_unless($series->isVisibleTo(auth()->user()), 404);
    }

    public function mount(EventSeries $eventSeries): void
    {
        abort_unless($eventSeries->isVisibleTo(auth()->user()), 404);

        $this->eventSeriesId = $eventSeries->id;
        $this->tab = $this->normalizeTab($this->tab);
        $this->mountedTabs = [$this->tab];
    }

    public function updatedTab(string $value): void
    {
        $normalized = $this->normalizeTab($value);
        if ($normalized !== $this->tab) {
            $this->tab = $normalized;
        }

        if (! in_array($this->tab, $this->mountedTabs, true)) {
            $this->mountedTabs[] = $this->tab;

            return;
        }

        $this->skipRender();
    }

    protected function resetSeriesListingPages(): void
    {
        $this->resetSeriesEventsPage();
        $this->resetSeriesActivitiesPage();
    }

    public function toggleEventInterest(int $eventId, UserInterestService $interests): void
    {
        $event = $this->seriesEventsQuery()->whereKey($eventId)->firstOrFail();
        $user = Auth::user();
        abort_unless($user !== null, 403);

        $added = $interests->toggleEventInterest($user, $event);
        if ($added) {
            $this->success(__('ui.interests.added_event'));
        } else {
            $this->warning(__('ui.interests.removed_event'));
        }
    }

    public function toggleActivityInterest(int $activityId, UserInterestService $interests): void
    {
        $activity = $this->previewActivityQuery($activityId)->firstOrFail();
        $user = Auth::user();
        abort_unless($user !== null, 403);

        $added = $interests->toggleActivityInterest($user, $activity);
        if ($added) {
            $this->success(__('ui.interests.added_activity'));
        } else {
            $this->warning(__('ui.interests.removed_activity'));
        }
    }

    public function toggleUpcomingInterest(UserInterestService $interests): void
    {
        $user = Auth::user();
        abort_unless($user !== null, 403);

        $upcoming = $this->upcomingEventsForFollow();
        abort_if($upcoming->isEmpty(), 403);

        $added = $interests->toggleUpcomingEventInterests($user, $upcoming);
        if ($added) {
            $this->success(__('ui.event_series.followed_upcoming'));
        } else {
            $this->warning(__('ui.event_series.unfollowed_upcoming'));
        }
    }

    public function confirmDeleteSeries(): void
    {
        $this->openConfirm(
            'delete_series',
            __('ui.common.delete'),
            __('ui.event_series.delete_confirm'),
        );
    }

    public function openAddEntityLink(): void
    {
        $series = EventSeries::query()->whereKey($this->eventSeriesId)->firstOrFail();
        $user = Auth::user();
        abort_unless($user !== null && $user->canManageEntityLinks($series), 403);

        $this->dispatch(
            'open-add-entity-link',
            key: $series->getMorphClass().'-'.$series->id,
        )->to(ManageEntityLinks::class);
    }

    #[On('entity-links-changed')]
    public function refreshEntityLinks(string $key = ''): void
    {
        $series = EventSeries::query()->whereKey($this->eventSeriesId)->firstOrFail();

        if ($key !== $series->getMorphClass().'-'.$series->id) {
            $this->skipRender();
        }
    }

    public function openEditSeries(): void
    {
        $series = EventSeries::query()->whereKey($this->eventSeriesId)->firstOrFail();
        $this->authorizeCreatedBy($series);

        $this->editSeriesName = (string) $series->name;
        $this->editSeriesDescription = $series->description;
        $this->resetValidation();
        $this->editSeriesModalOpen = true;
    }

    public function saveSeries(): void
    {
        $series = EventSeries::query()->whereKey($this->eventSeriesId)->firstOrFail();
        $this->authorizeCreatedBy($series);

        $validated = $this->validate([
            'editSeriesName' => ['required', 'string', 'max:255'],
            'editSeriesDescription' => ['nullable', 'string'],
        ], [], [
            'editSeriesName' => __('ui.event_series.name'),
            'editSeriesDescription' => __('ui.event_series.description'),
        ]);

        $previousSlug = $series->slug;

        $series->update([
            'name' => $validated['editSeriesName'],
            'description' => $validated['editSeriesDescription'] !== null && trim($validated['editSeriesDescription']) !== ''
                ? $validated['editSeriesDescription']
                : null,
        ]);

        $series->refresh();
        $this->editSeriesModalOpen = false;
        $this->success(__('ui.event_series.updated_status'));

        if ($series->slug !== $previousSlug) {
            $this->redirect(route('event-series.show', $series), navigate: true);
        }
    }

    public function runConfirmedAction(): void
    {
        $action = $this->pendingAction;
        $this->closeConfirm();

        if ($action === null) {
            return;
        }

        match ($action) {
            'delete_series' => $this->deleteSeries(),
            default => null,
        };
    }

    public function deleteSeries(): void
    {
        $series = EventSeries::query()->whereKey($this->eventSeriesId)->firstOrFail();
        $this->authorizeCreatedBy($series);

        Event::query()
            ->where('event_series_id', $series->id)
            ->update(['event_series_id' => null]);

        $series->delete();
        $this->success(__('ui.event_series.deleted_status'));
        $this->redirect(route('search.index'), navigate: true);
    }

    public function render(
        ActivityParticipationViewService $participationView,
        ActivityBadgeGroupBuilder $badgeGroupBuilder,
        EventActivitySignupService $signupService,
        BrowseListingCardPresenter $listingCardPresenter,
        EventShowReadCache $eventShowReadCache,
        ActivityPeopleStats $activityPeopleStats,
        TagCategoryStatsService $tagCategoryStats,
        ShareLinks $shareLinks,
        CalendarLinks $calendarLinks,
        EventListingImageResolver $eventListingImageResolver,
    ): View {
        $series = EventSeries::query()->whereKey($this->eventSeriesId)->firstOrFail();
        abort_unless($series->isVisibleTo(auth()->user()), 404);
        $series->load('links');

        /** @var Collection<int, Event> $allEvents */
        $allEvents = $this->seriesEventsQuery()
            ->with(Event::listingCardEagerLoad())
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();

        $eventsListQuery = $this->seriesEventsQuery()
            ->with(Event::listingCardEagerLoad())
            ->orderBy('starts_at')
            ->orderBy('id');
        if (! $this->showPast) {
            $eventsListQuery->notEnded();
        }
        $events = $eventsListQuery->paginate(
            $this->seriesListingsPerPage(),
            pageName: $this->seriesEventsPageName(),
        );

        $allActivities = $this->seriesEditionActivities($allEvents);

        $activitiesListQuery = $this->seriesEditionActivitiesQuery($allEvents)
            ->with(Activity::listingCardEagerLoad())
            ->withCount([
                'participants as participants_count' => fn ($q) => $q->where('is_absent', false),
                'waitlist',
                'interestedUsers',
            ]);
        $this->applySeriesActivitySort($activitiesListQuery);
        if (! $this->showPast) {
            $activitiesListQuery->notEnded();
        }
        $activities = $activitiesListQuery->paginate(
            $this->seriesListingsPerPage(),
            pageName: $this->seriesActivitiesPageName(),
        );
        $hosts = $this->uniqueActivityHosts($allActivities);
        $stats = $this->seriesStats($allEvents, $allActivities, $activityPeopleStats);
        $tagStats = $tagCategoryStats->forEventSeries(
            $series,
            (int) config('tag-stats.per_category.series', 5),
        );

        $seriesEventIds = $allEvents->pluck('id')->all();
        $hasPastActivitiesOnEditions = $seriesEventIds !== []
            && Activity::query()
                ->whereHas('slot', fn (Builder $q) => $q->whereIn('event_id', $seriesEventIds))
                ->ended()
                ->exists();
        $hasPast = $this->seriesEventsQuery()->ended()->exists() || $hasPastActivitiesOnEditions;

        $eventStatsById = [];
        $eventCoverPicturesById = [];
        $eventTileMetaById = [];
        foreach ($events as $event) {
            $eventId = (int) $event->id;
            [$confirmedActivities, $confirmedParticipants, $availablePlaces] = $eventShowReadCache->programmeStats($eventId);
            $eventStatsById[$eventId] = [
                'confirmed_activities' => $confirmedActivities,
                'confirmed_participants' => $confirmedParticipants,
                'available_places_label' => $availablePlaces === null ? '∞' : (string) $availablePlaces,
                'interested_people_count' => $eventShowReadCache->eventInterestedCount($eventId),
            ];
            $coverPicture = $eventListingImageResolver->resolve($event);
            if ($coverPicture->hasDisplayableImage()) {
                $eventCoverPicturesById[$eventId] = $coverPicture;
            }
            $eventTileMetaById[$eventId] = [
                'time_summary' => format_date_range_compact($event->starts_at, $event->ends_at),
                'location_summary' => $event->compactPlaceSummary(),
                'location_places' => BrowseSearchUrl::eventPlaceLinks($event),
                'details_url' => route('events.show', $event),
                'edit_url' => url_with_return(route('events.edit', $event), route('event-series.show', $series)),
                'can_edit' => auth()->user()?->canModifyEntity($event) ?? false,
            ];
        }

        $user = Auth::user();
        $interestedEventIds = $user !== null
            ? $user->interestedEvents()
                ->whereIn('events.id', $allEvents->pluck('id'))
                ->pluck('events.id')
                ->map(fn ($id) => (int) $id)
                ->all()
            : [];
        $interestedActivityIds = $user !== null
            ? $user->interestedActivities()
                ->whereIn('activities.id', $allActivities->pluck('id'))
                ->pluck('activities.id')
                ->map(fn ($id) => (int) $id)
                ->all()
            : [];

        $upcomingEvents = $series->visibleUpcomingEvents($user);
        $upcomingEventIds = $upcomingEvents->pluck('id')->map(fn ($id) => (int) $id)->all();
        $hasUpcomingFollow = $upcomingEventIds !== [];
        $hasUpcomingInterest = $hasUpcomingFollow
            && array_diff($upcomingEventIds, $interestedEventIds) === [];
        $upcomingInterestedPeopleCount = collect($upcomingEventIds)
            ->sum(fn (int $eventId): int => (int) ($eventStatsById[$eventId]['interested_people_count'] ?? 0));

        return view('livewire.events.show-event-series', [
            'series' => $series,
            'events' => $events,
            'hosts' => $hosts,
            'activities' => $activities,
            'stats' => $stats,
            'tagStats' => $tagStats,
            'eventStatsById' => $eventStatsById,
            'eventCoverPicturesById' => $eventCoverPicturesById,
            'eventTileMetaById' => $eventTileMetaById,
            'interestedEventIds' => $interestedEventIds,
            'interestedActivityIds' => $interestedActivityIds,
            'browsingReturnUrl' => route('event-series.show', $series),
            'sharePayload' => $shareLinks->forEventSeries($series),
            'calendarPayload' => $calendarLinks->forEventSeries($series, $upcomingEvents),
            'canManageSeries' => $user !== null && $user->canModifyEntity($series),
            'latestEvent' => $allEvents
                ->sortBy([
                    ['starts_at', 'desc'],
                    ['id', 'desc'],
                ])
                ->first(),
            'hasPast' => $hasPast,
            'hasUpcomingFollow' => $hasUpcomingFollow,
            'hasUpcomingInterest' => $hasUpcomingInterest,
            'upcomingInterestedPeopleCount' => $upcomingInterestedPeopleCount,
            ...$this->resolveActivityPreviewViewData($participationView, $badgeGroupBuilder, $signupService),
            ...$this->resolveEventPreviewViewData($listingCardPresenter),
            'includeEventPreviewModal' => true,
            'discussionTabLabel' => DiscussionTabLabel::forCount(DiscussionPostCount::forSubject($series)),
        ]);
    }

    /**
     * @return Builder<Event>
     */
    private function seriesEventsQuery(): Builder
    {
        return Event::query()
            ->where('event_series_id', $this->eventSeriesId)
            ->visibleTo(auth()->user());
    }

    /**
     * @param  Collection<int, Activity>  $activities
     * @return list<array{user: User, label: string}>
     */
    private function uniqueActivityHosts(Collection $activities): array
    {
        $hosts = [];

        foreach ($activities as $activity) {
            $creator = $activity->creator;
            if ($creator === null) {
                continue;
            }

            $hosts[(int) $creator->id] = [
                'user' => $creator,
                'label' => $creator->displayName(),
            ];
        }

        return array_values($hosts);
    }

    /**
     * @param  Collection<int, Event>  $events
     * @return Builder<Activity>
     */
    private function seriesEditionActivitiesQuery(Collection $events): Builder
    {
        $eventIds = $events->pluck('id')->all();
        if ($eventIds === []) {
            return Activity::query()->whereRaw('0 = 1');
        }

        return Activity::query()
            ->whereHas('slot', fn (Builder $q) => $q->whereIn('event_id', $eventIds));
    }

    /**
     * @param  Collection<int, Event>  $events
     * @return Collection<int, Activity>
     */
    private function seriesEditionActivities(Collection $events): Collection
    {
        $query = $this->seriesEditionActivitiesQuery($events)
            ->with(['slot', 'creator']);
        $this->applySeriesActivitySort($query);

        return $query->get();
    }

    /**
     * @param  Collection<int, Event>  $events
     * @param  Collection<int, Activity>  $activities
     * @return array{
     *   editions_count: int,
     *   upcoming_count: int,
     *   past_count: int,
     *   cancelled_count: int,
     *   activities_count: int,
     *   participants_total: int,
     *   participants_unique: int
     * }
     */
    private function seriesStats(Collection $events, Collection $activities, ActivityPeopleStats $activityPeopleStats): array
    {
        $now = now();
        $upcoming = $events->filter(fn (Event $e) => ! $e->isCancelled() && $e->starts_at !== null && $e->starts_at->gte($now))->count();
        $past = $events->filter(fn (Event $e) => ! $e->isCancelled() && $e->ends_at !== null && $e->ends_at->lt($now))->count();
        $cancelled = $events->filter(fn (Event $e) => $e->isCancelled())->count();

        $activityIds = $activities->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $participantsTotal = $activityPeopleStats->totalIncludingHosts($activityIds, excludeAbsent: true);
        $participantsUnique = $activityPeopleStats->uniqueIncludingHosts($activityIds, excludeAbsent: true);

        return [
            'editions_count' => $events->count(),
            'upcoming_count' => $upcoming,
            'past_count' => $past,
            'cancelled_count' => $cancelled,
            'activities_count' => $activities->count(),
            'participants_total' => $participantsTotal,
            'participants_unique' => $participantsUnique,
        ];
    }

    protected function previewEventQuery(int $eventId): Builder
    {
        return $this->seriesEventsQuery()
            ->whereKey($eventId)
            ->with(Event::listingCardEagerLoad())
            ->withCount('interestedUsers');
    }

    protected function previewActivityQuery(int $activityId): Builder
    {
        $eventIds = $this->seriesEventsQuery()->pluck('id')->all();

        return Activity::query()
            ->whereKey($activityId)
            ->whereHas('slot', fn ($q) => $q->whereIn('event_id', $eventIds))
            ->with(Activity::listingCardEagerLoad())
            ->withCount([
                'participants as participants_count' => fn ($q) => $q->where('is_absent', false),
                'waitlist',
                'interestedUsers',
            ]);
    }

    protected function useListingCardLocationInActivityPreview(): bool
    {
        return true;
    }

    private function normalizeTab(?string $value): string
    {
        return in_array($value, ['events', 'hosts', 'activities', 'stats', 'discussion'], true)
            ? $value
            : 'events';
    }

    /**
     * @return Collection<int, Event>
     */
    private function upcomingEventsForFollow(): Collection
    {
        $series = EventSeries::query()->whereKey($this->eventSeriesId)->firstOrFail();
        abort_unless($series->isVisibleTo(auth()->user()), 404);

        return $series->visibleUpcomingEvents(auth()->user());
    }
}

<?php

namespace App\Livewire\Events;

use App\Livewire\Concerns\WithSeriesActivitiesSort;
use App\Livewire\Concerns\WithSeriesListingPagination;
use App\Livewire\Concerns\WithSeriesShowPast;
use App\Livewire\Concerns\WithUiConfirmModal;
use App\Livewire\EntityLinks\ManageEntityLinks;
use App\Models\Activity;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\User;
use App\Services\ActivityPeopleStats;
use App\Services\EventShowReadCache;
use App\Services\Tags\TagCategoryStats;
use App\Services\Tags\TagCategoryStatsService;
use App\Services\UserInterestService;
use App\Support\Browse\BrowseSearchUrl;
use App\Support\Calendar\CalendarLinks;
use App\Support\Discussions\DiscussionPostCount;
use App\Support\Discussions\DiscussionShowTab;
use App\Support\Discussions\DiscussionTabLabel;
use App\Support\Sharing\ShareLinks;
use App\Support\Ui\EventListingImageResolver;
use App\Traits\AuthorizesOwnership;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator as ConcreteLengthAwarePaginator;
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

        $user = auth()->user();
        if ($this->tab === 'discussion' && ! DiscussionShowTab::forSubject($eventSeries, $user)) {
            $this->tab = 'events';
            $this->mountedTabs = [$this->tab];
        }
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
        $activity = $this->seriesEditionActivityQuery($activityId)->firstOrFail();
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

        $user = Auth::user();
        $needsEvents = $this->seriesTabMounted('events');
        $needsActivities = $this->seriesTabMounted('activities');
        $needsHosts = $this->seriesTabMounted('hosts');
        $needsStats = $this->seriesTabMounted('stats');

        $events = $this->emptySeriesPaginator($this->seriesEventsPageName());
        $eventStatsById = [];
        $eventCoverPicturesById = [];
        $eventTileMetaById = [];
        $interestedEventIds = [];

        if ($needsEvents) {
            $events = $this->seriesEventsQuery()
                ->with($this->seriesEditionEagerLoad())
                ->withCount('interestedUsers')
                ->orderBy('starts_at')
                ->orderBy('id');
            if (! $this->showPast) {
                $events->notEnded();
            }
            $events = $events->paginate(
                $this->seriesListingsPerPage(),
                pageName: $this->seriesEventsPageName(),
            );

            $pageEventIds = collect($events->items())
                ->map(static fn (Event $event): int => (int) $event->id)
                ->all();
            $programmeStatsById = $eventShowReadCache->programmeStatsForEventIds($pageEventIds);

            foreach ($events as $event) {
                $eventId = (int) $event->id;
                [$confirmedActivities, $confirmedParticipants, $availablePlaces] = $programmeStatsById[$eventId]
                    ?? [0, 0, null];
                $eventStatsById[$eventId] = [
                    'confirmed_activities' => $confirmedActivities,
                    'confirmed_participants' => $confirmedParticipants,
                    'available_places_label' => $availablePlaces === null ? '∞' : (string) $availablePlaces,
                    'interested_people_count' => (int) ($event->interested_users_count ?? 0),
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
                    'can_edit' => $user?->canModifyEntity($event) ?? false,
                ];
            }

            if ($user !== null && $pageEventIds !== []) {
                $interestedEventIds = $user->interestedEvents()
                    ->whereIn('events.id', $pageEventIds)
                    ->pluck('events.id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all();
            }
        }

        $activities = $this->emptySeriesPaginator($this->seriesActivitiesPageName());
        $interestedActivityIds = [];

        if ($needsActivities) {
            $activitiesListQuery = $this->seriesEditionActivitiesQuery()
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

            $pageActivityIds = collect($activities->items())
                ->map(static fn (Activity $activity): int => (int) $activity->id)
                ->all();
            if ($user !== null && $pageActivityIds !== []) {
                $interestedActivityIds = $user->interestedActivities()
                    ->whereIn('activities.id', $pageActivityIds)
                    ->pluck('activities.id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all();
            }
        }

        $hosts = $needsHosts ? $this->seriesEditionHosts() : [];

        $stats = null;
        $tagStats = TagCategoryStats::empty();
        if ($needsStats) {
            $stats = $this->seriesStats($activityPeopleStats);
            $tagStats = $tagCategoryStats->forEventSeries(
                $series,
                (int) config('tag-stats.per_category.series', 5),
            );
        }

        $hasPast = $this->seriesEventsQuery()->ended()->exists()
            || $this->seriesEditionActivitiesQuery()->ended()->exists();

        $upcomingEvents = $series->visibleUpcomingEvents($user);
        $upcomingEventIds = $upcomingEvents->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $hasUpcomingFollow = $upcomingEventIds !== [];

        $upcomingInterestedByUser = [];
        if ($user !== null && $upcomingEventIds !== []) {
            $upcomingInterestedByUser = $user->interestedEvents()
                ->whereIn('events.id', $upcomingEventIds)
                ->pluck('events.id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
            $interestedEventIds = array_values(array_unique([
                ...$interestedEventIds,
                ...$upcomingInterestedByUser,
            ]));
        }

        $hasUpcomingInterest = $hasUpcomingFollow
            && array_diff($upcomingEventIds, $upcomingInterestedByUser) === [];
        $upcomingInterestedPeopleCount = $upcomingEventIds === []
            ? 0
            : array_sum($eventShowReadCache->eventInterestedCounts($upcomingEventIds));

        $canManageSeries = $user !== null && $user->canModifyEntity($series);
        $latestEvent = $canManageSeries
            ? $this->seriesEventsQuery()
                ->orderByDesc('starts_at')
                ->orderByDesc('id')
                ->first()
            : null;

        $showDiscussionTab = DiscussionShowTab::forSubject($series, $user);

        if ($this->tab === 'discussion' && ! $showDiscussionTab) {
            $this->tab = 'events';
            if (! in_array('events', $this->mountedTabs, true)) {
                $this->mountedTabs[] = 'events';
            }
        }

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
            'canManageSeries' => $canManageSeries,
            'latestEvent' => $latestEvent,
            'hasPast' => $hasPast,
            'hasUpcomingFollow' => $hasUpcomingFollow,
            'hasUpcomingInterest' => $hasUpcomingInterest,
            'upcomingInterestedPeopleCount' => $upcomingInterestedPeopleCount,
            'includeEventPreviewModal' => true,
            'discussionTabLabel' => DiscussionTabLabel::forCount(DiscussionPostCount::forSubject($series)),
            'showDiscussionTab' => $showDiscussionTab,
        ]);
    }

    private function seriesTabMounted(string $tab): bool
    {
        return in_array($tab, $this->mountedTabs, true);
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
     * Relations needed by series edition tiles (cover + place links), not full browse cards.
     *
     * @return list<string|array<string, callable>>
     */
    private function seriesEditionEagerLoad(): array
    {
        return [
            'listingMedia',
            'galleryMedia',
            'media' => fn ($query) => $query->where('collection_name', 'logo'),
            'places.country.translations',
            'places.city.translations',
        ];
    }

    /**
     * @return Builder<Activity>
     */
    private function seriesEditionActivitiesQuery(): Builder
    {
        return Activity::query()
            ->whereHas(
                'slot',
                fn (Builder $q) => $q->whereIn('event_id', $this->seriesEventsQuery()->select('events.id')),
            );
    }

    /**
     * @return Builder<Activity>
     */
    private function seriesEditionActivityQuery(int $activityId): Builder
    {
        return $this->seriesEditionActivitiesQuery()->whereKey($activityId);
    }

    /**
     * @return list<array{user: User, label: string}>
     */
    private function seriesEditionHosts(): array
    {
        $hostIds = $this->seriesEditionActivitiesQuery()
            ->whereNotNull('created_by')
            ->distinct()
            ->orderBy('created_by')
            ->pluck('created_by')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($hostIds === []) {
            return [];
        }

        return User::query()
            ->whereIn('id', $hostIds)
            ->with(['profile', 'organization'])
            ->orderBy('nickname')
            ->get()
            ->map(static fn (User $user): array => [
                'user' => $user,
                'label' => $user->displayName(),
            ])
            ->all();
    }

    /**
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
    private function seriesStats(ActivityPeopleStats $activityPeopleStats): array
    {
        $eventsBase = $this->seriesEventsQuery();
        $now = now();

        $editionsCount = (clone $eventsBase)->count();
        $upcomingCount = (clone $eventsBase)
            ->whereNull('cancelled_at')
            ->whereNotNull('starts_at')
            ->where('starts_at', '>=', $now)
            ->count();
        $pastCount = (clone $eventsBase)
            ->whereNull('cancelled_at')
            ->ended()
            ->count();
        $cancelledCount = (clone $eventsBase)
            ->whereNotNull('cancelled_at')
            ->count();

        $activitiesBase = $this->seriesEditionActivitiesQuery();
        $activitiesCount = (clone $activitiesBase)->count();
        $activityIds = (clone $activitiesBase)->select('activities.id');

        return [
            'editions_count' => $editionsCount,
            'upcoming_count' => $upcomingCount,
            'past_count' => $pastCount,
            'cancelled_count' => $cancelledCount,
            'activities_count' => $activitiesCount,
            'participants_total' => $activityPeopleStats->totalIncludingHosts($activityIds, excludeAbsent: true),
            'participants_unique' => $activityPeopleStats->uniqueIncludingHosts($activityIds, excludeAbsent: true),
        ];
    }

    /**
     * @return LengthAwarePaginator<int, mixed>
     */
    private function emptySeriesPaginator(string $pageName): LengthAwarePaginator
    {
        return new ConcreteLengthAwarePaginator(
            [],
            0,
            $this->seriesListingsPerPage(),
            1,
            ['pageName' => $pageName],
        );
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

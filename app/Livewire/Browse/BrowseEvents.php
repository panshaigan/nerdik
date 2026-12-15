<?php

namespace App\Livewire\Browse;

use App\Livewire\Concerns\WithBrowseListingSort;
use App\Livewire\Concerns\WithBrowseTagFilter;
use App\Models\Activity;
use App\Models\ActivityUser;
use App\Models\Event;
use App\Models\Place;
use App\Models\Tag;
use App\Services\EventShowReadCache;
use App\Services\UserInterestService;
use App\Support\Browse\BrowseFilterOptions;
use App\Support\Browse\BrowseListingFilterBag;
use App\Support\Browse\BrowseListingQuery;
use App\Support\Browse\BrowseSearchState;
use App\Support\Browse\BrowseSearchUrl;
use App\Support\Browse\EventListingActivityTypeSlugs;
use App\Support\Discussions\DiscussionPostCount;
use App\Support\Users\UserReputationStats;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator as ConcreteLengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Mary\Traits\Toast;

class BrowseEvents extends Component
{
    use Toast;
    use WithBrowseListingSort;
    use WithBrowseTagFilter;
    use WithPagination;

    #[Url]
    public string $q = '';

    #[Url]
    public ?string $min_lat = null;

    #[Url]
    public ?string $max_lat = null;

    #[Url]
    public ?string $min_lng = null;

    #[Url]
    public ?string $max_lng = null;

    /** When false (default), only events that have not ended yet (see COALESCE(ends_at, starts_at)). */
    #[Url]
    public bool $include_past_events = false;

    /** Mutually exclusive with {@see $only_activities}; both false = search events and activities. */
    #[Url]
    public bool $only_events = false;

    /** Mutually exclusive with {@see $only_events}. */
    #[Url]
    public bool $only_activities = false;

    #[Url]
    public bool $only_mine = false;

    #[Url]
    public bool $only_free_places = false;

    #[Url]
    public bool $map_view = false;

    #[Url]
    public ?string $from_date = null;

    #[Url]
    public ?string $to_date = null;

    #[Url]
    public ?int $place_id = null;

    #[Url]
    public ?int $organization_id = null;

    #[Url]
    public ?int $activity_type_id = null;

    /**
     * When true, the listings island renders on the first paint.
     * Null defaults to eager in PHPUnit and deferred in HTTP (fast /search shell).
     */
    public ?bool $eagerBrowseListings = null;

    /**
     * Place/org/activity-type select options are heavy; load when the filters sheet opens
     * (or immediately when a filter id is already selected from the URL).
     */
    public bool $browseFilterOptionsLoaded = false;

    public function mount(): void
    {
        if ($this->eagerBrowseListings === null) {
            $this->eagerBrowseListings = app()->runningUnitTests();
        }

        $this->place_id = Place::venueIdForFilter($this->place_id);

        if ($this->place_id !== null || $this->organization_id !== null || $this->activity_type_id !== null) {
            $this->browseFilterOptionsLoaded = true;
        }

        if (BrowseSearchUrl::isEphemeralPreset(request())) {
            BrowseSearchState::forget();
            $this->js('window.__nerdikClearBrowseSearchState?.()');

            return;
        }

        if (BrowseSearchState::requestHasSearchParams(request())) {
            return;
        }

        $cached = BrowseSearchState::cached();
        if ($cached !== null) {
            $this->redirect($cached, navigate: true);
        }
    }

    public function loadBrowseFilterOptions(): void
    {
        $this->browseFilterOptionsLoaded = true;
    }

    public function updatedOnlyEvents(bool $value): void
    {
        if ($value) {
            $this->only_activities = false;
        }
        $this->resetPage();
    }

    public function updatedOnlyActivities(bool $value): void
    {
        if ($value) {
            $this->only_events = false;
        }
        $this->resetPage();
    }

    public function updatedQ(): void
    {
        $this->resetPage();
    }

    public function clearTextSearch(): void
    {
        $this->q = '';
    }

    public function updatedMinLat(): void
    {
        $this->resetPage();
    }

    public function updatedMaxLat(): void
    {
        $this->resetPage();
    }

    public function updatedMinLng(): void
    {
        $this->resetPage();
    }

    public function updatedMaxLng(): void
    {
        $this->resetPage();
    }

    public function updatedIncludePastEvents(): void
    {
        $this->resetPage();
    }

    public function updatedOnlyMine(): void
    {
        $this->resetPage();
    }

    public function updatedOnlyFreePlaces(): void
    {
        $this->resetPage();
    }

    public function updatedFromDate(): void
    {
        $this->resetPage();
    }

    public function updatedToDate(): void
    {
        $this->resetPage();
    }

    public function updatedPlaceId(): void
    {
        $this->place_id = Place::venueIdForFilter($this->place_id);
        $this->resetPage();
        $this->dispatchMapFocusForSelectedPlace();
    }

    public function updatedOrganizationId(): void
    {
        if ($this->organization_id !== null && $this->organization_id < 1) {
            $this->organization_id = null;
        }
        $this->resetPage();
    }

    public function updatedActivityTypeId(): void
    {
        if ($this->activity_type_id !== null && $this->activity_type_id < 1) {
            $this->activity_type_id = null;
        }
        $this->resetPage();
    }

    public function clearDateRange(): void
    {
        $this->from_date = null;
        $this->to_date = null;
        $this->resetPage();
    }

    public function updatedMapView(): void
    {
        $this->resetPage();
        if ($this->map_view) {
            $this->js('window.dispatchEvent(new CustomEvent("browse-events-map:visible"))');
            $this->dispatchMapFocusForSelectedPlace();
        }
    }

    /**
     * Zoom the browse map to the selected venue when coordinates are available.
     */
    private function dispatchMapFocusForSelectedPlace(): void
    {
        if ($this->place_id === null) {
            return;
        }

        $place = Place::query()->find($this->place_id);
        $coords = $place?->venueCoordinates();
        if ($coords === null) {
            return;
        }

        [$lat, $lng] = $coords;
        $this->js(
            'window.dispatchEvent(new CustomEvent("browse-events-map:focus-place", { detail: '
            .json_encode(['lat' => $lat, 'lng' => $lng, 'zoom' => 14], JSON_THROW_ON_ERROR)
            .'}))'
        );
    }

    public function toggleMapView(): void
    {
        $this->map_view = ! $this->map_view;
    }

    public function clearFilters()
    {
        BrowseSearchState::forget();
        $this->js('window.__nerdikClearBrowseSearchState?.()');

        $this->resetPage();
        $this->reset(['q', 'min_lat', 'max_lat', 'min_lng', 'max_lng', 'include_past_events', 'only_events', 'only_activities', 'only_mine', 'only_free_places', 'map_view', 'from_date', 'to_date', 'place_id', 'organization_id', 'activity_type_id']);
        $this->resetTagFilter();

        return $this->redirectRoute('search.index');
    }

    public function applyMyPreferences(): void
    {
        $user = auth()->user();
        abort_unless($user !== null, 403);

        $state = BrowseSearchUrl::playPreferencesFilterState($user);
        if ($state === null) {
            $this->warning(__('ui.browse.apply_preferences_empty'));

            return;
        }

        BrowseSearchState::forget();
        $this->js('window.__nerdikClearBrowseSearchState?.()');

        $this->resetPage();
        $this->reset([
            'q',
            'min_lat',
            'max_lat',
            'min_lng',
            'max_lng',
            'include_past_events',
            'only_events',
            'only_activities',
            'only_mine',
            'only_free_places',
            'map_view',
            'from_date',
            'to_date',
            'place_id',
            'organization_id',
            'activity_type_id',
        ]);
        $this->resetTagFilter();

        $bag = $state['bag'];
        $this->tag_ids = array_map('intval', $bag->tagIds);
        $this->tags_match_all = $bag->tagsMatchAll;
        $this->min_lat = $bag->minLat;
        $this->max_lat = $bag->maxLat;
        $this->min_lng = $bag->minLng;
        $this->max_lng = $bag->maxLng;
        $this->map_view = $state['mapView'];
    }

    public function saveSearchParams(): void
    {
        if (BrowseSearchUrl::isEphemeralPreset(request())) {
            return;
        }

        $url = BrowseSearchUrl::returnUrlFromFilterBag(
            $this->browseFilterBag(),
            $this->map_view,
            $this->browseSortKey(),
            $this->browseSortDirection(),
        );

        BrowseSearchState::syncFromFilterBag(
            $this->browseFilterBag(),
            $this->map_view,
            $this->browseSortKey(),
            $this->browseSortDirection(),
        );

        $query = parse_url($url, PHP_URL_QUERY);
        $this->js('window.__nerdikPersistBrowseSearchState?.('.json_encode($query ?: '').')');

        $this->success(__('ui.browse.save_search_success'));
    }

    public function hasActiveFilters(): bool
    {
        return $this->q !== ''
            || $this->hasTagFilterActive()
            || filled($this->min_lat)
            || filled($this->max_lat)
            || filled($this->min_lng)
            || filled($this->max_lng)
            || $this->only_events
            || $this->only_activities
            || $this->only_mine
            || $this->only_free_places
            || filled($this->from_date)
            || filled($this->to_date)
            || $this->place_id !== null
            || $this->organization_id !== null
            || $this->activity_type_id !== null;
    }

    public function hasBBox(): bool
    {
        return $this->browseFilterBag()->hasBBox();
    }

    public function toggleEventInterest(int $eventId, UserInterestService $interests): void
    {
        $event = Event::query()->whereKey($eventId)->firstOrFail();
        $user = auth()->user();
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
        $activity = Activity::query()->whereKey($activityId)->firstOrFail();
        $user = auth()->user();
        abort_unless($user !== null, 403);

        $added = $interests->toggleActivityInterest($user, $activity);
        if ($added) {
            $this->success(__('ui.interests.added_activity'));
        } else {
            $this->warning(__('ui.interests.removed_activity'));
        }
    }

    /**
     * @return Builder<Event>
     */
    protected function baseEventQuery(): Builder
    {
        return BrowseListingQuery::baseEventQuery($this->browseFilterBag(), auth()->id());
    }

    /**
     * Activities scheduled on a public event (slot with event_id); optional “not ended yet” on that slot.
     *
     * @return Builder<Activity>
     */
    protected function baseActivityQuery(): Builder
    {
        return BrowseListingQuery::baseActivityQuery($this->browseFilterBag(), auth()->id());
    }

    /**
     * @return array{0: float, 1: float, 2: float, 3: float}
     */
    protected function normalizedBBox(): array
    {
        return $this->browseFilterBag()->normalizedBBox();
    }

    public function browseFilterBag(): BrowseListingFilterBag
    {
        return new BrowseListingFilterBag(
            q: $this->q,
            tagIds: array_values(array_unique(array_filter(
                array_map(static fn ($id) => (int) $id, $this->tag_ids),
                static fn (int $id) => $id > 0
            ))),
            tagsMatchAll: $this->tags_match_all,
            includePastEvents: $this->include_past_events,
            onlyEvents: $this->only_events,
            onlyActivities: $this->only_activities,
            onlyMine: $this->only_mine,
            onlyFreePlaces: $this->only_free_places,
            minLat: $this->min_lat !== null && $this->min_lat !== '' ? (string) $this->min_lat : null,
            maxLat: $this->max_lat !== null && $this->max_lat !== '' ? (string) $this->max_lat : null,
            minLng: $this->min_lng !== null && $this->min_lng !== '' ? (string) $this->min_lng : null,
            maxLng: $this->max_lng !== null && $this->max_lng !== '' ? (string) $this->max_lng : null,
            fromDate: filled($this->from_date) ? (string) $this->from_date : null,
            toDate: filled($this->to_date) ? (string) $this->to_date : null,
            placeId: Place::venueIdForFilter($this->place_id),
            organizationId: $this->organization_id !== null && $this->organization_id > 0 ? $this->organization_id : null,
            activityTypeId: $this->activity_type_id !== null && $this->activity_type_id > 0 ? $this->activity_type_id : null,
        );
    }

    protected function browseListingsPerPage(): int
    {
        return (int) config('browse.listings_per_page', 20);
    }

    /**
     * @return ConcreteLengthAwarePaginator<int, array{kind: string, event?: Event, activity?: Activity}>
     */
    protected function emptyBrowsePaginator(): ConcreteLengthAwarePaginator
    {
        return new ConcreteLengthAwarePaginator(
            collect(),
            0,
            $this->browseListingsPerPage(),
            1,
            ['path' => request()->url(), 'pageName' => 'page']
        );
    }

    /**
     * @return LengthAwarePaginator<int, array{kind: string, event?: Event, activity?: Activity}>
     */
    protected function paginateBrowseListings()
    {
        if ($this->only_events && ! $this->only_activities) {
            return $this->paginateEventsOnly();
        }

        if ($this->only_activities && ! $this->only_events) {
            return $this->paginateActivitiesOnly();
        }

        return $this->paginateEventsAndActivitiesUnion();
    }

    /**
     * @return LengthAwarePaginator<int, array{kind: string, event?: Event, activity?: Activity}>
     */
    protected function paginateEventsOnly()
    {
        $query = $this->baseEventQuery()
            ->with(Event::listingCardEagerLoad())
            ->withCount('interestedUsers');
        $this->applyBrowseEventSort($query);
        $paginator = $query->paginate($this->browseListingsPerPage());
        $paginator->setCollection(
            $paginator->getCollection()->map(fn (Event $event) => ['kind' => 'event', 'event' => $event])->values()
        );

        return $paginator;
    }

    /**
     * @return LengthAwarePaginator<int, array{kind: string, event?: Event, activity?: Activity}>
     */
    protected function paginateActivitiesOnly()
    {
        $query = $this->baseActivityQuery()->with(Activity::listingCardEagerLoad())
            ->withCount([
                'participants as participants_count' => fn (Builder $q) => $q->where('is_absent', false),
                'waitlist',
                'interestedUsers',
            ]);
        $this->applyBrowseActivitySort($query);
        $paginator = $query->paginate($this->browseListingsPerPage());
        $paginator->setCollection(
            $paginator->getCollection()->map(fn (Activity $activity) => ['kind' => 'activity', 'activity' => $activity])->values()
        );

        return $paginator;
    }

    /**
     * @return LengthAwarePaginator<int, array{kind: string, event?: Event, activity?: Activity}>
     */
    protected function paginateEventsAndActivitiesUnion()
    {
        // Union outer order owns sort; skip expensive inner FTS relevance ORDER BY.
        $eventPart = BrowseListingQuery::baseEventQuery($this->browseFilterBag(), auth()->id(), orderBySearchRelevance: false)
            ->select([
                DB::raw("'event' as listing_kind"),
                'events.id as listing_id',
                'events.name as sort_name',
                DB::raw('COALESCE(events.ends_at, events.starts_at) as sort_at'),
            ]);

        $activityPart = BrowseListingQuery::baseActivityQuery($this->browseFilterBag(), auth()->id(), orderBySearchRelevance: false)
            ->select([
                DB::raw("'activity' as listing_kind"),
                'activities.id as listing_id',
                'activities.name as sort_name',
                DB::raw(Activity::scheduleEndsAtSql().' as sort_at'),
            ]);

        $union = $eventPart->toBase()->unionAll($activityPart->toBase());

        $outer = DB::query()->fromSub($union, 'merged');
        $dir = $this->browseSortDirection();
        if ($this->browseSortKey() === 'name') {
            $outer->orderBy('sort_name', $dir);
        } else {
            $outer->orderBy('sort_at', $dir);
        }
        $outer->orderBy('listing_kind')->orderBy('listing_id');

        $paginator = $outer->paginate($this->browseListingsPerPage());

        $eventIds = [];
        $activityIds = [];
        foreach ($paginator->items() as $row) {
            if ($row->listing_kind === 'event') {
                $eventIds[] = (int) $row->listing_id;
            } else {
                $activityIds[] = (int) $row->listing_id;
            }
        }

        $events = $eventIds === []
            ? collect()
            : Event::query()
                ->with(Event::listingCardEagerLoad())
                ->withCount('interestedUsers')
                ->whereIn('id', $eventIds)
                ->get()
                ->keyBy('id');

        $activities = $activityIds === []
            ? collect()
            : Activity::query()
                ->with(Activity::listingCardEagerLoad())
                ->withCount([
                    'participants as participants_count' => fn (Builder $q) => $q->where('is_absent', false),
                    'waitlist',
                    'interestedUsers',
                ])
                ->whereIn('id', $activityIds)
                ->get()
                ->keyBy('id');

        $ordered = collect($paginator->items())->map(function ($row) use ($events, $activities) {
            if ($row->listing_kind === 'event') {
                $event = $events->get((int) $row->listing_id);

                return $event ? ['kind' => 'event', 'event' => $event] : null;
            }

            $activity = $activities->get((int) $row->listing_id);

            return $activity ? ['kind' => 'activity', 'activity' => $activity] : null;
        })->filter()->values();

        $paginator->setCollection($ordered);

        return $paginator;
    }

    /**
     * Heavy listing grid payload. Called from the deferred browse-listings island
     * (or eagerly when {@see $eagerBrowseListings} is true).
     *
     * @return array{
     *     browsingReturnUrl: string,
     *     browseListings: LengthAwarePaginator,
     *     eventProgrammeActivityCounts: array<int, int>,
     *     activityDiscussionPostCounts: array<int, int>,
     *     eventDiscussionPostCounts: array<int, int>,
     *     interestedEventIds: list<int>,
     *     interestedActivityIds: list<int>,
     *     participatingActivityIds: list<int>,
     *     participatingEventIds: list<int>,
     * }
     */
    public function listingsViewData(): array
    {
        $eventShowReadCache = app(EventShowReadCache::class);
        $eventListingActivityTypeSlugs = app(EventListingActivityTypeSlugs::class);
        $userReputationStats = app(UserReputationStats::class);

        $paginator = $this->map_view
            ? $this->emptyBrowsePaginator()
            : $this->paginateBrowseListings();

        [$visibleEventIds, $visibleActivityIds] = $this->visibleListingIds($paginator);
        $user = auth()->user();

        $interestedEventIds = $user !== null && $visibleEventIds !== []
            ? $user->interestedEvents()
                ->whereIn('events.id', $visibleEventIds)
                ->pluck('events.id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all()
            : [];
        $interestedActivityIds = $user !== null && $visibleActivityIds !== []
            ? $user->interestedActivities()
                ->whereIn('activities.id', $visibleActivityIds)
                ->pluck('activities.id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all()
            : [];
        $participatingActivityIds = $user !== null && $visibleActivityIds !== []
            ? ActivityUser::query()
                ->where('user_id', $user->id)
                ->whereIn('activity_id', $visibleActivityIds)
                ->where('is_absent', false)
                ->distinct('activity_id')
                ->pluck('activity_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all()
            : [];
        $participatingEventIds = $user !== null && $visibleEventIds !== []
            ? DB::table('activity_user')
                ->join('slots', 'slots.activity_id', '=', 'activity_user.activity_id')
                ->whereIn('slots.event_id', $visibleEventIds)
                ->where('activity_user.user_id', $user->id)
                ->where('activity_user.is_absent', false)
                ->distinct()
                ->pluck('slots.event_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all()
            : [];
        $eventProgrammeActivityCounts = $eventShowReadCache->programmeActivityCounts($visibleEventIds);
        $activityDiscussionPostCounts = DiscussionPostCount::countsForDiscussableIds('activity', $visibleActivityIds);
        $eventDiscussionPostCounts = DiscussionPostCount::countsForDiscussableIds('event', $visibleEventIds);

        $eventListingActivityTypeSlugs->prime($visibleEventIds);
        $userReputationStats->primeForUserIds($this->visibleActivityHostUserIds($paginator));
        if ($user !== null && $visibleEventIds !== []) {
            Event::primeMaintainedBy($user, $visibleEventIds);
        }

        $browsingReturnUrl = BrowseSearchUrl::returnUrlFromFilterBag(
            $this->browseFilterBag(),
            $this->map_view,
            $this->browseSortKey(),
            $this->browseSortDirection(),
        );
        remember_browsing_return_url($browsingReturnUrl);

        return [
            'browsingReturnUrl' => $browsingReturnUrl,
            'browseListings' => $paginator,
            'eventProgrammeActivityCounts' => $eventProgrammeActivityCounts,
            'activityDiscussionPostCounts' => $activityDiscussionPostCounts,
            'eventDiscussionPostCounts' => $eventDiscussionPostCounts,
            'interestedEventIds' => $interestedEventIds,
            'interestedActivityIds' => $interestedActivityIds,
            'participatingActivityIds' => $participatingActivityIds,
            'participatingEventIds' => $participatingEventIds,
        ];
    }

    public function render()
    {
        $browsingReturnUrl = BrowseSearchUrl::returnUrlFromFilterBag(
            $this->browseFilterBag(),
            $this->map_view,
            $this->browseSortKey(),
            $this->browseSortDirection(),
        );
        remember_browsing_return_url($browsingReturnUrl);

        $filterOptionsLoaded = $this->browseFilterOptionsLoaded;

        return view('livewire.browse.browse-events', [
            'browsingReturnUrl' => $browsingReturnUrl,
            'mapFeaturesUrl' => route('search.map-features'),
            'mapFocusCoords' => $this->mapFocusCoordinates(),
            'tags' => Tag::query()->forBrowseSelector($this->tag_ids, $this->include_past_events),
            'browsePlaceOptions' => $filterOptionsLoaded ? BrowseFilterOptions::placeOptions() : [],
            'browseOrganizationOptions' => $filterOptionsLoaded ? BrowseFilterOptions::organizationOptions() : [],
            'browseActivityTypeOptions' => $filterOptionsLoaded ? BrowseFilterOptions::activityTypeOptions() : [],
            'includeEventPreviewModal' => true,
        ]);
    }

    /**
     * @return array{0: list<int>, 1: list<int>}
     */
    private function visibleListingIds(LengthAwarePaginator $paginator): array
    {
        $eventIds = [];
        $activityIds = [];

        foreach ($paginator->items() as $row) {
            if (($row['kind'] ?? null) === 'event' && isset($row['event'])) {
                $eventIds[] = (int) $row['event']->id;
            }

            if (($row['kind'] ?? null) === 'activity' && isset($row['activity'])) {
                $activityIds[] = (int) $row['activity']->id;
            }
        }

        return [array_values(array_unique($eventIds)), array_values(array_unique($activityIds))];
    }

    /**
     * @return list<int>
     */
    private function visibleActivityHostUserIds(LengthAwarePaginator $paginator): array
    {
        $hostIds = [];

        foreach ($paginator->items() as $row) {
            if (($row['kind'] ?? null) !== 'activity' || ! isset($row['activity'])) {
                continue;
            }

            $createdBy = (int) ($row['activity']->created_by ?? 0);
            if ($createdBy > 0) {
                $hostIds[] = $createdBy;
            }
        }

        return array_values(array_unique($hostIds));
    }

    /**
     * @return array{0: float, 1: float}|null
     */
    private function mapFocusCoordinates(): ?array
    {
        if (! $this->map_view || $this->place_id === null) {
            return null;
        }

        return Place::query()->find($this->place_id)?->venueCoordinates();
    }

    protected function useListingCardLocationInActivityPreview(): bool
    {
        return true;
    }
}

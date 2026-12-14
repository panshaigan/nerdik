<?php

namespace App\Livewire\Dashboard;

use App\Filament\Admin\Resources\Activities\ActivityResource;
use App\Filament\Admin\Resources\Events\EventResource;
use App\Filament\Admin\Resources\Users\UserResource;
use App\Models\Activity;
use App\Models\ActivityUser;
use App\Models\Event;
use App\Services\Dashboard\DashboardActionQueueService;
use App\Services\Dashboard\DashboardFeedPresentationService;
use App\Services\Dashboard\DashboardGroupsStripService;
use App\Services\Dashboard\DashboardThisWeekService;
use App\Services\Dashboard\UpcomingFeedQueryService;
use App\Services\EventShowReadCache;
use App\Services\Platform\PlatformStatsService;
use App\Services\Tags\TagCategoryStatsService;
use App\Services\UserInterestService;
use App\Support\Browse\EventListingActivityTypeSlugs;
use App\Support\Users\UserReputationStats;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Renderless;
use Livewire\Component;
use Livewire\WithPagination;
use Mary\Traits\Toast;

class Dashboard extends Component
{
    use Toast;
    use WithPagination;

    private const GROUPS_PER_PAGE = 8;

    public bool $groupsPanelOpen = false;

    public bool $adminTagStatsOpen = false;

    /**
     * Month bucket keys (Y-m / __no_time__) whose listing cards have been hydrated.
     *
     * @var list<string>
     */
    public array $loadedMonthKeys = [];

    /**
     * Month keys the user has explicitly opened (in addition to the auto-opened month).
     *
     * @var list<string>
     */
    public array $openMonthKeys = [];

    /**
     * Month keys the user has explicitly closed (including the auto-opened month).
     *
     * @var list<string>
     */
    public array $closedMonthKeys = [];

    /**
     * Month key auto-opened (and hydrated) on the current page.
     */
    public ?string $autoOpenedMonthKey = null;

    public function toggleGroupsPanel(): void
    {
        $this->groupsPanelOpen = ! $this->groupsPanelOpen;
    }

    public function openMonthGroup(string $monthKey): void
    {
        $monthKey = trim($monthKey);
        if ($monthKey === '') {
            return;
        }

        $this->closedMonthKeys = array_values(array_diff($this->closedMonthKeys, [$monthKey]));
        if (! in_array($monthKey, $this->openMonthKeys, true)) {
            $this->openMonthKeys[] = $monthKey;
        }
        if (! in_array($monthKey, $this->loadedMonthKeys, true)) {
            $this->loadedMonthKeys[] = $monthKey;
        }
    }

    /**
     * Sync open state when cards are already hydrated — no re-render (Alpine opens instantly).
     */
    #[Renderless]
    public function markMonthGroupOpen(string $monthKey): void
    {
        $monthKey = trim($monthKey);
        if ($monthKey === '') {
            return;
        }

        $this->closedMonthKeys = array_values(array_diff($this->closedMonthKeys, [$monthKey]));
        if (! in_array($monthKey, $this->openMonthKeys, true)) {
            $this->openMonthKeys[] = $monthKey;
        }
    }

    /**
     * Sync closed state without re-render — Alpine collapses instantly.
     */
    #[Renderless]
    public function closeMonthGroup(string $monthKey): void
    {
        $monthKey = trim($monthKey);
        if ($monthKey === '') {
            return;
        }

        $this->closedMonthKeys = array_values(array_unique([...$this->closedMonthKeys, $monthKey]));
        $this->openMonthKeys = array_values(array_diff($this->openMonthKeys, [$monthKey]));
    }

    public function updatingPage(): void
    {
        $this->loadedMonthKeys = [];
        $this->openMonthKeys = [];
        $this->closedMonthKeys = [];
        $this->autoOpenedMonthKey = null;
    }

    public function toggleAdminTagStats(): void
    {
        abort_unless(Auth::user()?->is_admin === true, 403);

        $this->adminTagStatsOpen = ! $this->adminTagStatsOpen;
    }

    public function toggleEventInterest(int $eventId, UserInterestService $interests): void
    {
        $event = Event::query()->whereKey($eventId)->firstOrFail();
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
        $activity = Activity::query()->whereKey($activityId)->firstOrFail();
        $user = Auth::user();
        abort_unless($user !== null, 403);

        $added = $interests->toggleActivityInterest($user, $activity);
        if ($added) {
            $this->success(__('ui.interests.added_activity'));
        } else {
            $this->warning(__('ui.interests.removed_activity'));
        }
    }

    public function render(
        DashboardFeedPresentationService $feedPresentation,
        UpcomingFeedQueryService $upcomingFeedQuery,
        PlatformStatsService $platformStatsService,
        TagCategoryStatsService $tagCategoryStatsService,
        DashboardThisWeekService $thisWeekService,
        DashboardGroupsStripService $groupsStripService,
        DashboardActionQueueService $actionQueueService,
    ) {
        $user = Auth::user();
        $this->toastFromSessionStatus();

        $platformStats = $user->is_admin
            ? $platformStatsService->stats(withOnlineMembers: true)
            : null;

        $platformTagStats = $user->is_admin && $this->adminTagStatsOpen
            ? $tagCategoryStatsService->forPlatform((int) config('tag-stats.per_category.dashboard', 5))
            : null;

        $upcomingActivityStats = $upcomingFeedQuery->upcomingActivityStatsForUser($user->id);

        $sortedRows = $this->buildSortedUpcomingRows($user->id);
        $scheduleByKey = $this->lightweightScheduleByKey($sortedRows);

        $lightweightFeedItems = $sortedRows
            ->map(function (array $row) use ($scheduleByKey): ?array {
                $key = $row['kind'].':'.(int) $row['id'];
                if (! isset($scheduleByKey[$key])) {
                    return null;
                }

                return [
                    'kind' => $row['kind'],
                    'id' => (int) $row['id'],
                    'starts_at' => $scheduleByKey[$key],
                ];
            })
            ->filter()
            ->values();

        $thisWeekLight = $thisWeekService->itemsForThisWeek($lightweightFeedItems);
        $timelineLight = $thisWeekService->excludeFromFeed($lightweightFeedItems, $thisWeekLight);
        $monthGroupsLight = $feedPresentation->monthGroupsForFeedItems($timelineLight);
        $feedMonthGroupsPage = $this->paginateMonthGroups($monthGroupsLight);

        $pageGroups = collect($feedMonthGroupsPage->items());
        $autoOpenMonthKey = $this->autoOpenMonthKey($pageGroups);
        $this->autoOpenedMonthKey = $autoOpenMonthKey;
        $hydrateMonthKeys = $this->monthKeysToHydrate($autoOpenMonthKey);

        $rowsToHydrate = $thisWeekLight
            ->concat(
                $pageGroups
                    ->filter(fn (array $group): bool => in_array((string) ($group['key'] ?? ''), $hydrateMonthKeys, true))
                    ->flatMap(fn (array $group): Collection => collect($group['items'] ?? []))
            )
            ->values();

        $visibleEventIds = $rowsToHydrate
            ->where('kind', 'event')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $visibleActivityIds = $rowsToHydrate
            ->where('kind', 'activity')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $eventsById = $this->hydrateListingEvents($visibleEventIds);
        $activitiesById = $this->hydrateListingActivities($visibleActivityIds);

        $thisWeekItems = $this->hydrateFeedItems($thisWeekLight, $eventsById, $activitiesById);
        $feedMonthGroups = new LengthAwarePaginator(
            $pageGroups
                ->map(function (array $group) use ($eventsById, $activitiesById, $hydrateMonthKeys): array {
                    $monthKey = (string) ($group['key'] ?? '');
                    $loaded = in_array($monthKey, $hydrateMonthKeys, true);
                    $lightItems = collect($group['items'] ?? []);

                    $group['loaded'] = $loaded;
                    $group['open'] = $this->monthGroupIsOpen($monthKey);
                    $group['item_count'] = $lightItems->count();
                    $group['items'] = $loaded
                        ? $this->hydrateFeedItems($lightItems, $eventsById, $activitiesById)
                        : collect();

                    return $group;
                })
                ->values(),
            $feedMonthGroupsPage->total(),
            $feedMonthGroupsPage->perPage(),
            $feedMonthGroupsPage->currentPage(),
            ['path' => $feedMonthGroupsPage->path(), 'query' => request()->query()],
        );

        $interestedEventIds = $visibleEventIds === []
            ? []
            : $user->interestedEvents()
                ->whereIn('events.id', $visibleEventIds)
                ->pluck('events.id')
                ->map(fn ($id) => (int) $id)
                ->all();
        $interestedActivityIds = $visibleActivityIds === []
            ? []
            : $user->interestedActivities()
                ->whereIn('activities.id', $visibleActivityIds)
                ->pluck('activities.id')
                ->map(fn ($id) => (int) $id)
                ->all();
        $participatingActivityIds = $visibleActivityIds === []
            ? []
            : ActivityUser::query()
                ->where('user_id', $user->id)
                ->where('is_absent', false)
                ->whereIn('activity_id', $visibleActivityIds)
                ->distinct()
                ->pluck('activity_id')
                ->map(fn ($id) => (int) $id)
                ->all();
        $participatingEventIds = $visibleEventIds === []
            ? []
            : DB::table('activity_user')
                ->join('slots', 'slots.activity_id', '=', 'activity_user.activity_id')
                ->whereNotNull('slots.event_id')
                ->whereIn('slots.event_id', $visibleEventIds)
                ->where('activity_user.user_id', $user->id)
                ->where('activity_user.is_absent', false)
                ->distinct()
                ->pluck('slots.event_id')
                ->map(fn ($id) => (int) $id)
                ->all();

        $browsingReturnUrl = browsing_return_url();
        remember_browsing_return_url($browsingReturnUrl);

        $eventProgrammeActivityCounts = $visibleEventIds === []
            ? []
            : app(EventShowReadCache::class)->programmeActivityCounts($visibleEventIds);

        app(EventListingActivityTypeSlugs::class)->prime($visibleEventIds);
        app(UserReputationStats::class)->primeForUserIds(
            $activitiesById->pluck('created_by')->map(static fn (mixed $id): int => (int) $id)->all()
        );

        $feedIsEmpty = $feedMonthGroups->total() === 0;
        $userGroupsCount = $groupsStripService->countForUser($user);
        $groupsPanel = $this->groupsPanelOpen
            ? $groupsStripService->panelForUser($user)
            : ['groups' => [], 'suggested_group' => null];
        $dashboardActionItems = $actionQueueService->itemsFor($user);

        return view('livewire.dashboard.dashboard', [
            'platformStats' => $platformStats,
            'platformTagStats' => $platformTagStats,
            'adminTagStatsOpen' => $this->adminTagStatsOpen,
            'platformStatsUrls' => $platformStats !== null ? [
                'online_members' => UserResource::getUrl('index'),
                'members' => UserResource::getUrl('index'),
                'engaged_members' => UserResource::getIndexUrlSortedByParticipatedDesc(),
                'upcoming_events' => EventResource::getUrl('index'),
                'upcoming_activities' => ActivityResource::getUrl('index'),
            ] : null,
            'browsingReturnUrl' => $browsingReturnUrl,
            'upcomingInterestedActivitiesCount' => $upcomingActivityStats['interested'],
            'upcomingParticipatingActivitiesCount' => $upcomingActivityStats['participating'],
            'upcomingCreatedActivitiesCount' => $upcomingActivityStats['created'],
            'thisWeekItems' => $thisWeekItems,
            'feedIsEmpty' => $feedIsEmpty,
            'dashboardActionItems' => $dashboardActionItems,
            'userGroupsCount' => $userGroupsCount,
            'groupsPanelOpen' => $this->groupsPanelOpen,
            'dashboardGroupsStrip' => [
                'groupCards' => $groupsPanel['groups'],
                'suggestedGroup' => $groupsPanel['suggested_group'],
            ],
            'feedMonthGroups' => $feedMonthGroups,
            'interestedEventIds' => $interestedEventIds,
            'eventProgrammeActivityCounts' => $eventProgrammeActivityCounts,
            'interestedActivityIds' => $interestedActivityIds,
            'participatingActivityIds' => $participatingActivityIds,
            'participatingEventIds' => $participatingEventIds,
            'includeEventPreviewModal' => true,
        ]);
    }

    /**
     * @return Collection<int, array{kind: string, id: int, sort_at: mixed}>
     */
    private function buildSortedUpcomingRows(int $userId): Collection
    {
        $service = app(UpcomingFeedQueryService::class);

        return $service->dedupeAndSort($service->buildUnifiedUpcomingRows($userId));
    }

    /**
     * Cheap date-only lookup so month / this-week bucketing can run before listing-card hydrate.
     *
     * @param  Collection<int, array{kind: string, id: int, sort_at: mixed}>  $sortedRows
     * @return array<string, ?Carbon>
     */
    private function lightweightScheduleByKey(Collection $sortedRows): array
    {
        $eventIds = $sortedRows
            ->where('kind', 'event')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $activityIds = $sortedRows
            ->where('kind', 'activity')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $schedule = [];

        if ($eventIds !== []) {
            Event::query()
                ->whereIn('id', $eventIds)
                ->get(['id', 'starts_at', 'ends_at'])
                ->each(function (Event $event) use (&$schedule): void {
                    $schedule['event:'.$event->id] = $this->startsAtForEvent($event);
                });
        }

        if ($activityIds !== []) {
            Activity::query()
                ->whereIn('id', $activityIds)
                ->with(['slot' => fn ($query) => $query->select(['id', 'activity_id', 'starts_at', 'ends_at'])])
                ->get(['id', 'starts_at', 'ends_at'])
                ->each(function (Activity $activity) use (&$schedule): void {
                    $schedule['activity:'.$activity->id] = $this->startsAtForActivity($activity);
                });
        }

        return $schedule;
    }

    /**
     * @param  list<int>  $eventIds
     * @return Collection<int, Event>
     */
    private function hydrateListingEvents(array $eventIds): Collection
    {
        if ($eventIds === []) {
            return collect();
        }

        return Event::query()
            ->with(Event::listingCardEagerLoad())
            ->withCount('interestedUsers')
            ->whereIn('id', $eventIds)
            ->get()
            ->keyBy('id');
    }

    /**
     * @param  list<int>  $activityIds
     * @return Collection<int, Activity>
     */
    private function hydrateListingActivities(array $activityIds): Collection
    {
        if ($activityIds === []) {
            return collect();
        }

        return Activity::query()
            ->with(Activity::listingCardEagerLoad())
            ->withCount([
                'participants as participants_count' => fn ($q) => $q->where('is_absent', false),
                'waitlist',
                'interestedUsers',
            ])
            ->whereIn('id', $activityIds)
            ->get()
            ->keyBy('id');
    }

    /**
     * @param  Collection<int, array{kind: string, id?: int, event?: mixed, activity?: mixed, starts_at: ?Carbon}>  $rows
     * @param  Collection<int, Event>  $eventsById
     * @param  Collection<int, Activity>  $activitiesById
     * @return Collection<int, array{kind: string, event?: Event, activity?: Activity, starts_at: ?Carbon}>
     */
    private function hydrateFeedItems(Collection $rows, Collection $eventsById, Collection $activitiesById): Collection
    {
        return $rows
            ->map(function (array $row) use ($eventsById, $activitiesById): ?array {
                $id = (int) ($row['id'] ?? 0);

                if (($row['kind'] ?? '') === 'event') {
                    $event = $eventsById->get($id);

                    return $event ? [
                        'kind' => 'event',
                        'event' => $event,
                        'starts_at' => $this->startsAtForEvent($event),
                    ] : null;
                }

                $activity = $activitiesById->get($id);

                return $activity ? [
                    'kind' => 'activity',
                    'activity' => $activity,
                    'starts_at' => $this->startsAtForActivity($activity),
                ] : null;
            })
            ->filter()
            ->values();
    }

    /**
     * @param  list<array{key?: string, label: string, items: Collection, starts_at: ?Carbon}>  $monthGroups
     */
    private function paginateMonthGroups(array $monthGroups): LengthAwarePaginator
    {
        $page = $this->getPage();
        $total = count($monthGroups);
        $slice = collect($monthGroups)->forPage($page, self::GROUPS_PER_PAGE)->values();

        return new LengthAwarePaginator(
            $slice,
            $total,
            self::GROUPS_PER_PAGE,
            $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );
    }

    /**
     * @param  Collection<int, array{key?: string, starts_at?: ?Carbon, items?: mixed}>  $pageGroups
     */
    private function autoOpenMonthKey(Collection $pageGroups): ?string
    {
        $now = now();

        foreach ($pageGroups as $group) {
            $startsAt = $group['starts_at'] ?? null;
            $items = collect($group['items'] ?? []);
            if ($startsAt === null || $items->isEmpty() || $startsAt->lt($now)) {
                continue;
            }

            $key = (string) ($group['key'] ?? '');

            return $key !== '' ? $key : null;
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function monthKeysToHydrate(?string $autoOpenMonthKey): array
    {
        $keys = $this->loadedMonthKeys;
        foreach ($this->openMonthKeys as $openKey) {
            $keys[] = $openKey;
        }
        if (
            $autoOpenMonthKey !== null
            && $autoOpenMonthKey !== ''
            && ! in_array($autoOpenMonthKey, $this->closedMonthKeys, true)
        ) {
            $keys[] = $autoOpenMonthKey;
        }

        return array_values(array_unique($keys));
    }

    private function monthGroupIsOpen(string $monthKey): bool
    {
        if ($monthKey === '' || in_array($monthKey, $this->closedMonthKeys, true)) {
            return false;
        }

        if ($monthKey === $this->autoOpenedMonthKey) {
            return true;
        }

        return in_array($monthKey, $this->openMonthKeys, true);
    }

    private function startsAtForEvent(Event $event): ?Carbon
    {
        return $event->starts_at ?? $event->ends_at;
    }

    private function startsAtForActivity(Activity $activity): ?Carbon
    {
        return $activity->slot?->starts_at ?? $activity->starts_at ?? $activity->ends_at;
    }

    private function toastFromSessionStatus(): void
    {
        $status = session()->pull('status');
        if (is_string($status) && $status !== '') {
            $this->info($status);
        }
    }

    protected function useListingCardLocationInActivityPreview(): bool
    {
        return true;
    }
}

<?php

namespace App\Livewire\Dashboard;

use App\Domain\ActivityBadges\ActivityBadgeGroupBuilder;
use App\Filament\Admin\Resources\Activities\ActivityResource;
use App\Filament\Admin\Resources\Events\EventResource;
use App\Filament\Admin\Resources\Users\UserResource;
use App\Livewire\Concerns\WithActivityPreviewModal;
use App\Livewire\Concerns\WithEventPreviewModal;
use App\Models\Activity;
use App\Models\ActivityUser;
use App\Models\Event;
use App\Services\ActivityParticipationViewService;
use App\Services\Dashboard\DashboardActionQueueService;
use App\Services\Dashboard\DashboardFeedPresentationService;
use App\Services\Dashboard\DashboardGroupsStripService;
use App\Services\Dashboard\DashboardThisWeekService;
use App\Services\Dashboard\UpcomingFeedQueryService;
use App\Services\EventActivitySignupService;
use App\Services\EventShowReadCache;
use App\Services\Platform\PlatformStatsService;
use App\Services\Tags\TagCategoryStatsService;
use App\Services\UserInterestService;
use App\Support\Ui\BrowseListingCardPresenter;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;
use Mary\Traits\Toast;

class Dashboard extends Component
{
    use Toast;
    use WithActivityPreviewModal;
    use WithEventPreviewModal;
    use WithPagination;

    private const GROUPS_PER_PAGE = 8;

    public bool $groupsPanelOpen = false;

    public bool $adminTagStatsOpen = false;

    public function toggleGroupsPanel(): void
    {
        $this->groupsPanelOpen = ! $this->groupsPanelOpen;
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
        ActivityParticipationViewService $participationView,
        ActivityBadgeGroupBuilder $badgeGroupBuilder,
        EventActivitySignupService $signupService,
        BrowseListingCardPresenter $listingCardPresenter,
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

        $eventIds = $sortedRows
            ->where('kind', 'event')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        $activityIds = $sortedRows
            ->where('kind', 'activity')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        $eventsById = $eventIds === []
            ? collect()
            : Event::query()
                ->with(Event::listingCardEagerLoad())
                ->withCount('interestedUsers')
                ->whereIn('id', $eventIds)
                ->get()
                ->keyBy('id');

        $activitiesById = $activityIds === []
            ? collect()
            : Activity::query()
                ->with(Activity::listingCardEagerLoad())
                ->withCount([
                    'participants as participants_count' => fn ($q) => $q->where('is_absent', false),
                    'waitlist',
                    'interestedUsers',
                ])
                ->whereIn('id', $activityIds)
                ->get()
                ->keyBy('id');

        $feedItems = $sortedRows
            ->map(function (array $row) use ($eventsById, $activitiesById) {
                if ($row['kind'] === 'event') {
                    $event = $eventsById->get($row['id']);

                    return $event ? [
                        'kind' => 'event',
                        'event' => $event,
                        'starts_at' => $this->startsAtForEvent($event),
                    ] : null;
                }

                $activity = $activitiesById->get($row['id']);

                return $activity ? [
                    'kind' => 'activity',
                    'activity' => $activity,
                    'starts_at' => $this->startsAtForActivity($activity),
                ] : null;
            })
            ->filter()
            ->values();

        $thisWeekItems = $thisWeekService->itemsForThisWeek($feedItems);
        $feedItemsForTimeline = $thisWeekService->excludeFromFeed($feedItems, $thisWeekItems);

        $feedMonthGroups = $this->paginateMonthGroups(
            $feedPresentation->monthGroupsForFeedItems($feedItemsForTimeline),
        );

        $interestedEventIds = $user->interestedEvents()->pluck('events.id')->map(fn ($id) => (int) $id)->all();
        $interestedActivityIds = $user->interestedActivities()->pluck('activities.id')->map(fn ($id) => (int) $id)->all();
        $participatingActivityIds = ActivityUser::query()
            ->where('user_id', $user->id)
            ->where('is_absent', false)
            ->distinct('activity_id')
            ->pluck('activity_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $participatingEventIds = DB::table('activity_user')
            ->join('slots', 'slots.activity_id', '=', 'activity_user.activity_id')
            ->whereNotNull('slots.event_id')
            ->where('activity_user.user_id', $user->id)
            ->where('activity_user.is_absent', false)
            ->distinct()
            ->pluck('slots.event_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $browsingReturnUrl = browsing_return_url();
        remember_browsing_return_url($browsingReturnUrl);

        $eventProgrammeActivityCounts = $eventIds === []
            ? []
            : app(EventShowReadCache::class)->programmeActivityCounts($eventIds);

        $feedIsEmpty = $feedMonthGroups->total() === 0;
        $groupsStrip = $groupsStripService->forUser($user);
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
            'userGroupsCount' => $groupsStrip['total_count'],
            'groupsPanelOpen' => $this->groupsPanelOpen,
            'dashboardGroupsStrip' => [
                'groupCards' => $groupsStrip['groups'],
                'suggestedGroup' => $groupsStrip['suggested_group'],
            ],
            'feedMonthGroups' => $feedMonthGroups,
            'interestedEventIds' => $interestedEventIds,
            'eventProgrammeActivityCounts' => $eventProgrammeActivityCounts,
            'interestedActivityIds' => $interestedActivityIds,
            'participatingActivityIds' => $participatingActivityIds,
            'participatingEventIds' => $participatingEventIds,
            ...$this->resolveActivityPreviewViewData($participationView, $badgeGroupBuilder, $signupService),
            ...$this->resolveEventPreviewViewData($listingCardPresenter),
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
     * @param  list<array{label: string, items: Collection, starts_at: ?Carbon}>  $monthGroups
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

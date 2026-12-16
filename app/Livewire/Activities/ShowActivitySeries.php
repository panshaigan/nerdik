<?php

namespace App\Livewire\Activities;

use App\Livewire\Concerns\WithSeriesActivitiesSort;
use App\Livewire\Concerns\WithSeriesListingPagination;
use App\Livewire\Concerns\WithSeriesShowPast;
use App\Livewire\Concerns\WithUiConfirmModal;
use App\Livewire\EntityLinks\ManageEntityLinks;
use App\Models\Activity;
use App\Models\ActivitySeries;
use App\Models\User;
use App\Services\ActivityPeopleStats;
use App\Services\Tags\TagCategoryStats;
use App\Services\Tags\TagCategoryStatsService;
use App\Services\UserInterestService;
use App\Support\Calendar\CalendarLinks;
use App\Support\Discussions\DiscussionPostCount;
use App\Support\Discussions\DiscussionShowTab;
use App\Support\Discussions\DiscussionTabLabel;
use App\Support\Sharing\ShareLinks;
use App\Traits\AuthorizesOwnership;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Pagination\LengthAwarePaginator as ConcreteLengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Mary\Traits\Toast;

class ShowActivitySeries extends Component
{
    use AuthorizesOwnership;
    use Toast;
    use WithSeriesActivitiesSort;
    use WithSeriesListingPagination;
    use WithSeriesShowPast;
    use WithUiConfirmModal;

    #[Locked]
    public int $activitySeriesId;

    public string $tab = 'activities';

    public bool $editSeriesModalOpen = false;

    public string $editSeriesName = '';

    public ?string $editSeriesDescription = null;

    public ?int $post = null;

    /** @var list<string> */
    public array $mountedTabs = [];

    protected array $queryString = [
        'tab' => ['except' => 'activities'],
        'post' => ['except' => null],
    ];

    public function hydrate(): void
    {
        $series = ActivitySeries::query()->whereKey($this->activitySeriesId)->firstOrFail();
        abort_unless($series->isVisibleTo(auth()->user()), 404);
    }

    public function mount(ActivitySeries $activitySeries): void
    {
        abort_unless($activitySeries->isVisibleTo(auth()->user()), 404);

        $this->activitySeriesId = $activitySeries->id;
        $this->tab = $this->normalizeTab($this->tab);
        $this->mountedTabs = [$this->tab];

        $user = auth()->user();
        if ($this->tab === 'discussion' && ! DiscussionShowTab::forSubject($activitySeries, $user)) {
            $this->tab = 'activities';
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
        $this->resetSeriesActivitiesPage();
    }

    public function toggleActivityInterest(int $activityId, UserInterestService $interests): void
    {
        $activity = $this->seriesActivitiesQuery()->whereKey($activityId)->firstOrFail();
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

        $upcoming = $this->upcomingActivitiesForFollow();
        abort_if($upcoming->isEmpty(), 403);

        $added = $interests->toggleUpcomingActivityInterests($user, $upcoming);
        if ($added) {
            $this->success(__('ui.activity_series.followed_upcoming'));
        } else {
            $this->warning(__('ui.activity_series.unfollowed_upcoming'));
        }
    }

    public function confirmDeleteSeries(): void
    {
        $this->openConfirm(
            'delete_series',
            __('ui.common.delete'),
            __('ui.activity_series.delete_confirm'),
        );
    }

    public function openAddEntityLink(): void
    {
        $series = ActivitySeries::query()->whereKey($this->activitySeriesId)->firstOrFail();
        $user = Auth::user();
        abort_unless($user !== null && $user->canManageEntityLinks($series), 403);

        $this->dispatch(
            'open-add-entity-link',
            key: $series->getMorphClass().'-'.$series->id,
        )->to(ManageEntityLinks::class);
    }

    public function openEditSeries(): void
    {
        $series = ActivitySeries::query()->whereKey($this->activitySeriesId)->firstOrFail();
        $this->authorizeCreatedBy($series);

        $this->editSeriesName = (string) $series->name;
        $this->editSeriesDescription = $series->description;
        $this->resetValidation();
        $this->editSeriesModalOpen = true;
    }

    public function saveSeries(): void
    {
        $series = ActivitySeries::query()->whereKey($this->activitySeriesId)->firstOrFail();
        $this->authorizeCreatedBy($series);

        $validated = $this->validate([
            'editSeriesName' => ['required', 'string', 'max:255'],
            'editSeriesDescription' => ['nullable', 'string'],
        ], [], [
            'editSeriesName' => __('ui.activity_series.name'),
            'editSeriesDescription' => __('ui.activity_series.description'),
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
        $this->success(__('ui.activity_series.updated_status'));

        if ($series->slug !== $previousSlug) {
            $this->redirect(route('activity-series.show', $series), navigate: true);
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
        $series = ActivitySeries::query()->whereKey($this->activitySeriesId)->firstOrFail();
        $this->authorizeCreatedBy($series);

        Activity::query()
            ->where('activity_series_id', $series->id)
            ->update(['activity_series_id' => null]);

        $series->delete();
        $this->success(__('ui.activity_series.deleted_status'));
        $this->redirect(route('search.index'), navigate: true);
    }

    public function render(
        ActivityPeopleStats $activityPeopleStats,
        TagCategoryStatsService $tagCategoryStats,
        ShareLinks $shareLinks,
        CalendarLinks $calendarLinks,
    ): View {
        $series = ActivitySeries::query()->whereKey($this->activitySeriesId)->firstOrFail();
        abort_unless($series->isVisibleTo(auth()->user()), 404);
        $series->load('links');

        $user = Auth::user();
        $needsActivities = $this->seriesTabMounted('activities');
        $needsHosts = $this->seriesTabMounted('hosts');
        $needsStats = $this->seriesTabMounted('stats');

        $activities = $this->emptySeriesPaginator($this->seriesActivitiesPageName());
        $interestedActivityIds = [];

        if ($needsActivities) {
            $activitiesListQuery = $this->seriesActivitiesQuery()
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

        $hosts = $needsHosts ? $this->seriesHosts() : [];

        $stats = null;
        $tagStats = TagCategoryStats::empty();
        if ($needsStats) {
            $stats = $this->seriesStats($activityPeopleStats);
            $tagStats = $tagCategoryStats->forActivitySeries(
                $series,
                (int) config('tag-stats.per_category.series', 5),
            );
        }

        $hasPast = $this->seriesActivitiesQuery()->ended()->exists();

        $upcomingActivities = $series->visibleUpcomingActivities($user);
        $upcomingActivityIds = $upcomingActivities->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $hasUpcomingFollow = $upcomingActivityIds !== [];

        $upcomingInterestedByUser = [];
        if ($user !== null && $upcomingActivityIds !== []) {
            $upcomingInterestedByUser = $user->interestedActivities()
                ->whereIn('activities.id', $upcomingActivityIds)
                ->pluck('activities.id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
            $interestedActivityIds = array_values(array_unique([
                ...$interestedActivityIds,
                ...$upcomingInterestedByUser,
            ]));
        }

        $hasUpcomingInterest = $hasUpcomingFollow
            && array_diff($upcomingActivityIds, $upcomingInterestedByUser) === [];
        $upcomingInterestedPeopleCount = 0;
        if ($upcomingActivityIds !== []) {
            $interestType = Relation::getMorphAlias(Activity::class) ?? Activity::class;
            $upcomingInterestedPeopleCount = (int) DB::table('user_interests')
                ->where('interest_type', $interestType)
                ->whereIn('interest_id', $upcomingActivityIds)
                ->count();
        }

        $canManageSeries = $user !== null && $user->canModifyEntity($series);
        $latestActivity = null;
        if ($canManageSeries) {
            $startsAtSql = Activity::scheduleStartsAtSql();
            $latestActivity = $this->seriesActivitiesQuery()
                ->orderByRaw("{$startsAtSql} DESC")
                ->orderByDesc('activities.id')
                ->first();
        }

        $showDiscussionTab = DiscussionShowTab::forSubject($series, $user);

        if ($this->tab === 'discussion' && ! $showDiscussionTab) {
            $this->tab = 'activities';
            if (! in_array('activities', $this->mountedTabs, true)) {
                $this->mountedTabs[] = 'activities';
            }
        }

        return view('livewire.activities.show-activity-series', [
            'series' => $series,
            'hosts' => $hosts,
            'activities' => $activities,
            'stats' => $stats,
            'tagStats' => $tagStats,
            'interestedActivityIds' => $interestedActivityIds,
            'browsingReturnUrl' => route('activity-series.show', $series),
            'sharePayload' => $shareLinks->forActivitySeries($series),
            'calendarPayload' => $calendarLinks->forActivitySeries($series, $upcomingActivities),
            'canManageSeries' => $canManageSeries,
            'latestActivity' => $latestActivity,
            'hasUpcomingFollow' => $hasUpcomingFollow,
            'hasUpcomingInterest' => $hasUpcomingInterest,
            'upcomingInterestedPeopleCount' => $upcomingInterestedPeopleCount,
            'hasPast' => $hasPast,
            'includeEventPreviewModal' => false,
            'discussionTabLabel' => DiscussionTabLabel::forCount(DiscussionPostCount::forSubject($series)),
            'showDiscussionTab' => $showDiscussionTab,
        ]);
    }

    private function seriesTabMounted(string $tab): bool
    {
        return in_array($tab, $this->mountedTabs, true);
    }

    /**
     * @return Builder<Activity>
     */
    private function seriesActivitiesQuery(): Builder
    {
        return Activity::query()
            ->where('activity_series_id', $this->activitySeriesId)
            ->visibleTo(auth()->user());
    }

    /**
     * @return list<array{user: User, label: string}>
     */
    private function seriesHosts(): array
    {
        $hostIds = $this->seriesActivitiesQuery()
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
     *   sessions_count: int,
     *   upcoming_count: int,
     *   past_count: int,
     *   cancelled_count: int,
     *   participants_total: int,
     *   participants_unique: int
     * }
     */
    private function seriesStats(ActivityPeopleStats $activityPeopleStats): array
    {
        $base = $this->seriesActivitiesQuery();
        $startsAtSql = Activity::scheduleStartsAtSql();
        $now = now();

        $sessionsCount = (clone $base)->count();
        $upcomingCount = (clone $base)
            ->whereNull('cancelled_at')
            ->whereRaw("{$startsAtSql} IS NOT NULL")
            ->whereRaw("{$startsAtSql} >= ?", [$now])
            ->count();
        $pastCount = (clone $base)
            ->whereNull('cancelled_at')
            ->ended()
            ->count();
        $cancelledCount = (clone $base)
            ->whereNotNull('cancelled_at')
            ->count();

        $activityIds = (clone $base)->select('activities.id');

        return [
            'sessions_count' => $sessionsCount,
            'upcoming_count' => $upcomingCount,
            'past_count' => $pastCount,
            'cancelled_count' => $cancelledCount,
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
        return in_array($value, ['activities', 'hosts', 'stats', 'discussion'], true)
            ? $value
            : 'activities';
    }

    /**
     * @return Collection<int, Activity>
     */
    private function upcomingActivitiesForFollow(): Collection
    {
        $series = ActivitySeries::query()->whereKey($this->activitySeriesId)->firstOrFail();
        abort_unless($series->isVisibleTo(auth()->user()), 404);

        return $series->visibleUpcomingActivities(auth()->user());
    }
}

<?php

declare(strict_types=1);

namespace App\Support\Discussions;

use App\Models\Activity;
use App\Models\ActivityProposal;
use App\Models\ActivitySeries;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\Group;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class DiscussionDigestAudience
{
    /** @var array<string, Collection<int, int>> */
    private array $standingUserIdsCache = [];

    /**
     * Standing digest recipients for a discussion subject (excludes reply/mention-only outsiders).
     *
     * @return Collection<int, int>
     */
    public function standingUserIds(Model $subject): Collection
    {
        $cacheKey = $subject::class.':'.(string) $subject->getKey();
        if (isset($this->standingUserIdsCache[$cacheKey])) {
            return $this->standingUserIdsCache[$cacheKey];
        }

        $ids = $this->computeStandingUserIds($subject);
        $this->standingUserIdsCache[$cacheKey] = $ids;

        return $ids;
    }

    /**
     * @return Collection<int, int>
     */
    private function computeStandingUserIds(Model $subject): Collection
    {
        if ($subject instanceof Activity) {
            return $this->activityStandingUserIds($subject);
        }

        if ($subject instanceof Event) {
            return $this->eventStandingUserIds($subject);
        }

        if ($subject instanceof EventSeries) {
            return $this->eventSeriesStandingUserIds($subject);
        }

        if ($subject instanceof ActivitySeries) {
            return $this->activitySeriesStandingUserIds($subject);
        }

        if ($subject instanceof Group) {
            return $subject->users()
                ->pluck('users.id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values();
        }

        if ($subject instanceof ActivityProposal) {
            return app(DiscussionContextRegistry::class)->contextUserIds($subject);
        }

        return collect();
    }

    /**
     * @return Collection<int, int>
     */
    private function activityStandingUserIds(Activity $activity): Collection
    {
        $hostId = (int) ($activity->created_by ?? 0);
        $participantIds = $activity->participants()
            ->pluck('user_id')
            ->map(static fn ($id): int => (int) $id);

        return collect($hostId > 0 ? [$hostId] : [])
            ->merge($participantIds)
            ->unique()
            ->values();
    }

    /**
     * @return Collection<int, int>
     */
    private function eventStandingUserIds(Event $event): Collection
    {
        $ownerId = (int) ($event->created_by ?? 0);
        $maintainerIds = $event->maintainers()
            ->pluck('users.id')
            ->map(static fn ($id): int => (int) $id);
        $followerIds = $event->interestedUsers()
            ->pluck('users.id')
            ->map(static fn ($id): int => (int) $id);

        $activityIds = $event->slots()
            ->whereNotNull('activity_id')
            ->pluck('activity_id')
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $participantIds = $activityIds === []
            ? collect()
            : Activity::query()
                ->whereIn('id', $activityIds)
                ->with('participants:id,activity_id,user_id')
                ->get()
                ->flatMap(static fn (Activity $activity) => $activity->participants->pluck('user_id'))
                ->map(static fn ($id): int => (int) $id);

        return collect($ownerId > 0 ? [$ownerId] : [])
            ->merge($maintainerIds)
            ->merge($followerIds)
            ->merge($participantIds)
            ->unique()
            ->values();
    }

    /**
     * @return Collection<int, int>
     */
    private function eventSeriesStandingUserIds(EventSeries $series): Collection
    {
        $ownerId = (int) ($series->created_by ?? 0);
        $eventIds = $series->events()->pluck('id')->map(static fn ($id): int => (int) $id);

        $followerIds = $eventIds->isEmpty()
            ? collect()
            : DB::table('user_interests')
                ->where('interest_type', 'event')
                ->whereIn('interest_id', $eventIds->all())
                ->pluck('user_id')
                ->map(static fn ($id): int => (int) $id);

        return collect($ownerId > 0 ? [$ownerId] : [])
            ->merge($followerIds)
            ->unique()
            ->values();
    }

    /**
     * @return Collection<int, int>
     */
    private function activitySeriesStandingUserIds(ActivitySeries $series): Collection
    {
        $ownerId = (int) ($series->created_by ?? 0);
        $activityIds = $series->activities()->pluck('id')->map(static fn ($id): int => (int) $id);

        $followerIds = $activityIds->isEmpty()
            ? collect()
            : DB::table('user_interests')
                ->where('interest_type', 'activity')
                ->whereIn('interest_id', $activityIds->all())
                ->pluck('user_id')
                ->map(static fn ($id): int => (int) $id);

        return collect($ownerId > 0 ? [$ownerId] : [])
            ->merge($followerIds)
            ->unique()
            ->values();
    }
}

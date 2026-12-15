<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\ActivityProposal;
use App\Models\Event;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * PostgreSQL-backed read-through cache for expensive aggregates on the event show page.
 *
 * Uses Laravel's default cache store ({@see config/cache.php}, typically `database` → `cache` table).
 *
 * Performance: {@see self::programmeStats()}, {@see self::eventInterestedCount()}, and {@see self::hasPendingProposals()}
 * avoid repeat queries on shell renders when entries exist (invalidated via observers + TTL).
 * The plan tab still performs a full slot eager-load on first mount when the user switches to “plan”; this cache does not replace that cost.
 */
class EventShowReadCache
{
    private const STATS_VERSION = 'v6';

    private const INTERESTED_COUNT_VERSION = 'v1';

    private const PENDING_PROPOSALS_VERSION = 'v4';

    private const TTL_SECONDS = 300;

    private const LOCK_SECONDS = 10;

    private const LOCK_WAIT_SECONDS = 5;

    public function __construct(private ActivityPeopleStats $activityPeopleStats) {}

    /**
     * Confirmed programme activity counts for a set of event cards.
     *
     * This deliberately uses one grouped query instead of reading the per-event
     * detail cache, which would still require one cache-store query per card.
     *
     * @param  list<int>  $eventIds
     * @return array<int, int>
     */
    public function programmeActivityCounts(array $eventIds): array
    {
        $normalizedEventIds = $this->normalizedEventIds($eventIds);

        if ($normalizedEventIds === []) {
            return [];
        }

        $counts = Activity::query()
            ->join('slots', 'slots.activity_id', '=', 'activities.id')
            ->whereIn('slots.event_id', $normalizedEventIds)
            ->whereNull('activities.cancelled_at')
            ->groupBy('slots.event_id')
            ->selectRaw('slots.event_id, COUNT(DISTINCT activities.id) AS confirmed_activities')
            ->pluck('confirmed_activities', 'slots.event_id')
            ->mapWithKeys(static fn (mixed $count, mixed $eventId): array => [(int) $eventId => (int) $count])
            ->all();

        return collect($normalizedEventIds)
            ->mapWithKeys(static fn (int $eventId): array => [$eventId => $counts[$eventId] ?? 0])
            ->all();
    }

    /**
     * Full programme stats for many event cards: prefer bulk cache reads, compute only misses.
     *
     * @param  list<int>  $eventIds
     * @return array<int, array{0: int, 1: int, 2: int|null}>
     */
    public function programmeStatsForEventIds(array $eventIds): array
    {
        $normalizedEventIds = $this->normalizedEventIds($eventIds);
        if ($normalizedEventIds === []) {
            return [];
        }

        $keysByEventId = [];
        foreach ($normalizedEventIds as $eventId) {
            $keysByEventId[$eventId] = $this->statsKey($eventId);
        }

        /** @var array<string, mixed> $cachedByKey */
        $cachedByKey = Cache::many(array_values($keysByEventId));

        $result = [];
        $missingEventIds = [];

        foreach ($normalizedEventIds as $eventId) {
            $payload = $this->cachedProgrammeStatsPayload($cachedByKey[$keysByEventId[$eventId]] ?? null);
            if ($payload === null) {
                $missingEventIds[] = $eventId;

                continue;
            }

            $result[$eventId] = [
                $payload['confirmedActivities'],
                $payload['confirmedParticipants'],
                $payload['availablePlaces'],
            ];
        }

        foreach ($missingEventIds as $eventId) {
            $result[$eventId] = $this->programmeStats($eventId);
        }

        return $result;
    }

    /**
     * Interest counts for many events in one query (listing cards; skips per-event cache).
     *
     * @param  list<int>  $eventIds
     * @return array<int, int>
     */
    public function eventInterestedCounts(array $eventIds): array
    {
        $normalizedEventIds = $this->normalizedEventIds($eventIds);
        if ($normalizedEventIds === []) {
            return [];
        }

        $interestType = Relation::getMorphAlias(Event::class) ?? Event::class;

        $counts = DB::table('user_interests')
            ->where('interest_type', $interestType)
            ->whereIn('interest_id', $normalizedEventIds)
            ->groupBy('interest_id')
            ->selectRaw('interest_id, COUNT(*) AS aggregate')
            ->pluck('aggregate', 'interest_id')
            ->mapWithKeys(static fn (mixed $count, mixed $eventId): array => [(int) $eventId => (int) $count])
            ->all();

        return collect($normalizedEventIds)
            ->mapWithKeys(static fn (int $eventId): array => [$eventId => $counts[$eventId] ?? 0])
            ->all();
    }

    /**
     * @param  list<int|string>  $eventIds
     * @return list<int>
     */
    private function normalizedEventIds(array $eventIds): array
    {
        return array_values(array_unique(array_filter(
            array_map(static fn (mixed $eventId): int => (int) $eventId, $eventIds),
            static fn (int $eventId): bool => $eventId > 0,
        )));
    }

    /**
     * Cached confirmed programme counts for the shell stats row (invalidated via observers + TTL).
     *
     * @return array{0: int, 1: int, 2: int|null} [confirmedActivitiesCount, confirmedParticipantsCount, availablePlaces]
     *                                            confirmedParticipantsCount includes each distinct host not already signed up.
     *                                            availablePlaces includes one seat per distinct non-passive host.
     *                                            availablePlaces is null when any programme activity is uncapped (display as ∞).
     */
    public function programmeStats(int $eventId): array
    {
        $payload = $this->resolvedProgrammeStats($eventId);
        $availablePlaces = $payload['availablePlaces'];

        return [
            $payload['confirmedActivities'],
            $payload['confirmedParticipants'],
            $availablePlaces,
        ];
    }

    /**
     * Signup seats only (hosts excluded). Used for remaining-places notifications.
     */
    public function programmeSignupCount(int $eventId): int
    {
        return $this->resolvedProgrammeStats($eventId)['confirmedSignups'];
    }

    /**
     * Participant caps only (host seats excluded). Used for remaining-places notifications.
     */
    public function programmeSignupCapacity(int $eventId): ?int
    {
        return $this->resolvedProgrammeStats($eventId)['availableSignupPlaces'];
    }

    public function forgetProgrammeStats(int $eventId): void
    {
        Cache::forget($this->statsKey($eventId));
    }

    /**
     * Cached count of users interested in the event (invalidated when interests change + TTL).
     */
    public function eventInterestedCount(int $eventId): int
    {
        $key = $this->interestedCountKey($eventId);

        /** @var array{count: int}|null $cached */
        $cached = Cache::get($key);
        if (is_array($cached) && isset($cached['count'])) {
            return (int) $cached['count'];
        }

        return Cache::lock($this->lockKey('interested_count', $eventId), self::LOCK_SECONDS)
            ->block(self::LOCK_WAIT_SECONDS, function () use ($eventId, $key): int {
                /** @var array{count: int}|null $cached */
                $cached = Cache::get($key);
                if (is_array($cached) && isset($cached['count'])) {
                    return (int) $cached['count'];
                }

                $interestType = Relation::getMorphAlias(Event::class) ?? Event::class;

                $count = (int) DB::table('user_interests')
                    ->where('interest_type', $interestType)
                    ->where('interest_id', $eventId)
                    ->count();

                Cache::put($key, ['count' => $count], now()->addSeconds(self::TTL_SECONDS));

                return $count;
            });
    }

    /**
     * Prefer calling this when event interested-users pivot changes.
     */
    public function forgetEventInterestedCount(int $eventId): void
    {
        Cache::forget($this->interestedCountKey($eventId));
    }

    /**
     * Organizer inbox counts: pending review (excludes ignored) and ignored-but-still-pending.
     * Invalidated when proposals change + TTL.
     *
     * @return array{pending: int, ignored: int}
     */
    public function proposalInboxCounts(int $eventId): array
    {
        $key = $this->pendingProposalsKey($eventId);

        /** @var array{pending: int, ignored: int}|array{count: int}|null $cached */
        $cached = Cache::get($key);
        if (is_array($cached) && array_key_exists('pending', $cached) && array_key_exists('ignored', $cached)) {
            return [
                'pending' => max(0, (int) $cached['pending']),
                'ignored' => max(0, (int) $cached['ignored']),
            ];
        }

        return Cache::lock($this->lockKey('pending_proposals', $eventId), self::LOCK_SECONDS)
            ->block(self::LOCK_WAIT_SECONDS, function () use ($eventId, $key): array {
                /** @var array{pending: int, ignored: int}|array{count: int}|null $cached */
                $cached = Cache::get($key);
                if (is_array($cached) && array_key_exists('pending', $cached) && array_key_exists('ignored', $cached)) {
                    return [
                        'pending' => max(0, (int) $cached['pending']),
                        'ignored' => max(0, (int) $cached['ignored']),
                    ];
                }

                $baseQuery = ActivityProposal::query()
                    ->where('event_id', $eventId)
                    ->host();

                $counts = [
                    'pending' => (clone $baseQuery)->pendingReview()->count(),
                    'ignored' => (clone $baseQuery)->ignoredByOrganizer()->count(),
                ];

                Cache::put($key, $counts, now()->addSeconds(self::TTL_SECONDS));

                return $counts;
            });
    }

    /**
     * Pending review count for organizer shell tab badge (excludes ignored).
     */
    public function pendingProposalsCount(int $eventId): int
    {
        return $this->proposalInboxCounts($eventId)['pending'];
    }

    public function ignoredProposalsCount(int $eventId): int
    {
        return $this->proposalInboxCounts($eventId)['ignored'];
    }

    /**
     * Whether the event has at least one proposal awaiting organizer review.
     */
    public function hasPendingProposals(int $eventId): bool
    {
        return $this->pendingProposalsCount($eventId) > 0;
    }

    /**
     * Whether the organizer proposals tab should be available (pending or ignored rows).
     */
    public function hasOrganizerProposalInbox(int $eventId): bool
    {
        $counts = $this->proposalInboxCounts($eventId);

        return $counts['pending'] > 0 || $counts['ignored'] > 0;
    }

    public function forgetPendingProposalsFlag(int $eventId): void
    {
        Cache::forget($this->pendingProposalsKey($eventId));
        Cache::forget($this->playerProposalsKey($eventId));
    }

    /**
     * Organizer player-request inbox: pending game groups and ignored game groups.
     *
     * @return array{pending_groups: int, ignored_groups: int}
     */
    public function playerProposalInboxCounts(int $eventId): array
    {
        $key = $this->playerProposalsKey($eventId);

        /** @var array{pending_groups: int, ignored_groups: int}|null $cached */
        $cached = Cache::get($key);
        if (is_array($cached) && array_key_exists('pending_groups', $cached) && array_key_exists('ignored_groups', $cached)) {
            return [
                'pending_groups' => max(0, (int) $cached['pending_groups']),
                'ignored_groups' => max(0, (int) $cached['ignored_groups']),
            ];
        }

        return Cache::lock($this->lockKey('player_proposals', $eventId), self::LOCK_SECONDS)
            ->block(self::LOCK_WAIT_SECONDS, function () use ($eventId, $key): array {
                /** @var array{pending_groups: int, ignored_groups: int}|null $cached */
                $cached = Cache::get($key);
                if (is_array($cached) && array_key_exists('pending_groups', $cached) && array_key_exists('ignored_groups', $cached)) {
                    return [
                        'pending_groups' => max(0, (int) $cached['pending_groups']),
                        'ignored_groups' => max(0, (int) $cached['ignored_groups']),
                    ];
                }

                $baseQuery = ActivityProposal::query()
                    ->where('event_id', $eventId)
                    ->player();

                $pendingGroups = (clone $baseQuery)
                    ->pendingReview()
                    ->whereNotNull('tag_id')
                    ->distinct()
                    ->count('tag_id');

                $ignoredGroups = (clone $baseQuery)
                    ->ignoredByOrganizer()
                    ->whereNotNull('tag_id')
                    ->distinct()
                    ->count('tag_id');

                $counts = [
                    'pending_groups' => $pendingGroups,
                    'ignored_groups' => $ignoredGroups,
                ];

                Cache::put($key, $counts, now()->addSeconds(self::TTL_SECONDS));

                return $counts;
            });
    }

    public function pendingPlayerProposalGroupsCount(int $eventId): int
    {
        return $this->playerProposalInboxCounts($eventId)['pending_groups'];
    }

    public function ignoredPlayerProposalGroupsCount(int $eventId): int
    {
        return $this->playerProposalInboxCounts($eventId)['ignored_groups'];
    }

    public function hasPendingPlayerProposals(int $eventId): bool
    {
        return $this->pendingPlayerProposalGroupsCount($eventId) > 0;
    }

    public function hasOrganizerPlayerProposalInbox(int $eventId): bool
    {
        $counts = $this->playerProposalInboxCounts($eventId);

        return $counts['pending_groups'] > 0 || $counts['ignored_groups'] > 0;
    }

    private function statsKey(int $eventId): string
    {
        return 'event_show.programme_stats.'.self::STATS_VERSION.'.'.$eventId;
    }

    private function interestedCountKey(int $eventId): string
    {
        return 'event_show.interested_count.'.self::INTERESTED_COUNT_VERSION.'.'.$eventId;
    }

    private function pendingProposalsKey(int $eventId): string
    {
        return 'event_show.pending_proposals.'.self::PENDING_PROPOSALS_VERSION.'.'.$eventId;
    }

    private function playerProposalsKey(int $eventId): string
    {
        return 'event_show.player_proposals.'.self::PENDING_PROPOSALS_VERSION.'.'.$eventId;
    }

    private function lockKey(string $segment, int $eventId): string
    {
        return 'event_show.lock.'.$segment.'.'.$eventId;
    }

    /**
     * @return array{confirmedActivities: int, confirmedParticipants: int, confirmedSignups: int, availablePlaces: int|null, availableSignupPlaces: int|null}
     */
    private function resolvedProgrammeStats(int $eventId): array
    {
        $key = $this->statsKey($eventId);

        $cached = $this->cachedProgrammeStatsPayload(Cache::get($key));
        if ($cached !== null) {
            return $cached;
        }

        return Cache::lock($this->lockKey('programme_stats', $eventId), self::LOCK_SECONDS)
            ->block(self::LOCK_WAIT_SECONDS, function () use ($eventId, $key): array {
                $cached = $this->cachedProgrammeStatsPayload(Cache::get($key));
                if ($cached !== null) {
                    return $cached;
                }

                $computed = $this->computeProgrammeStats($eventId);

                Cache::put($key, $computed, now()->addSeconds(self::TTL_SECONDS));

                return $computed;
            });
    }

    /**
     * @return array{confirmedActivities: int, confirmedParticipants: int, confirmedSignups: int, availablePlaces: int|null, availableSignupPlaces: int|null}|null
     */
    private function cachedProgrammeStatsPayload(mixed $cached): ?array
    {
        if (
            ! is_array($cached)
            || ! isset($cached['confirmedActivities'], $cached['confirmedParticipants'], $cached['confirmedSignups'])
            || ! array_key_exists('availablePlaces', $cached)
            || ! array_key_exists('availableSignupPlaces', $cached)
        ) {
            return null;
        }

        $availablePlaces = $cached['availablePlaces'];
        $availableSignupPlaces = $cached['availableSignupPlaces'];

        return [
            'confirmedActivities' => (int) $cached['confirmedActivities'],
            'confirmedParticipants' => (int) $cached['confirmedParticipants'],
            'confirmedSignups' => (int) $cached['confirmedSignups'],
            'availablePlaces' => $availablePlaces === null ? null : (int) $availablePlaces,
            'availableSignupPlaces' => $availableSignupPlaces === null ? null : (int) $availableSignupPlaces,
        ];
    }

    /**
     * @return array{confirmedActivities: int, confirmedParticipants: int, confirmedSignups: int, availablePlaces: int|null, availableSignupPlaces: int|null}
     */
    private function computeProgrammeStats(int $eventId): array
    {
        $activitiesBase = Activity::query()
            ->whereHas('slot', fn ($q) => $q->where('event_id', $eventId))
            ->whereNull('cancelled_at');

        $activityIds = $activitiesBase->clone()->select('activities.id');

        $availableSignupPlaces = $this->computeSignupCapacity($activitiesBase->clone());
        $availablePlaces = $this->computeAvailablePlaces($activitiesBase->clone(), $availableSignupPlaces);

        return [
            'confirmedActivities' => (clone $activitiesBase)->count(),
            'confirmedParticipants' => $this->activityPeopleStats->totalIncludingHosts($activityIds),
            'confirmedSignups' => $this->activityPeopleStats->signupCount($activityIds),
            'availablePlaces' => $availablePlaces,
            'availableSignupPlaces' => $availableSignupPlaces,
        ];
    }

    /**
     * Sum of max_participants on programme activities; null if any activity is uncapped.
     *
     * @param  Builder<Activity>  $activitiesBase
     */
    private function computeSignupCapacity(Builder $activitiesBase): ?int
    {
        if ((clone $activitiesBase)->whereNull('max_participants')->exists()) {
            return null;
        }

        return (int) (clone $activitiesBase)->sum('max_participants');
    }

    /**
     * Participant caps plus one seat per distinct non-passive host.
     * A host who runs several activities is counted once. Null if any activity is uncapped.
     *
     * @param  Builder<Activity>  $activitiesBase
     */
    private function computeAvailablePlaces(Builder $activitiesBase, ?int $signupCapacity): ?int
    {
        if ($signupCapacity === null) {
            return null;
        }

        $hostSeats = (int) (clone $activitiesBase)
            ->where('is_host_passive', false)
            ->whereNotNull('created_by')
            ->distinct()
            ->count('created_by');

        return $signupCapacity + $hostSeats;
    }
}

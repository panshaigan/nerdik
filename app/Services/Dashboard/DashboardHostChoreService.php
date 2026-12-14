<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Models\Activity;
use App\Models\ActivityProposal;
use App\Models\Event;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class DashboardHostChoreService
{
    private const int SOURCE_LIMIT = 2;

    private const int MARK_ABSENCES_LOOKBACK_DAYS = 7;

    private const int SERIES_LOOKBACK_DAYS = 14;

    public function __construct(
        private readonly UpcomingFeedQueryService $upcomingFeedQuery,
    ) {}

    /**
     * @return Collection<int, DashboardActionItem>
     */
    public function choresFor(User $user): Collection
    {
        return collect()
            ->concat($this->lowParticipationWarnings($user))
            ->concat($this->markAbsencesReminders($user))
            ->concat($this->nextEditionReminders($user));
    }

    /**
     * @return Collection<int, DashboardActionItem>
     */
    private function lowParticipationWarnings(User $user): Collection
    {
        $runwayDays = max(0, (int) config('scheduled_notifications.organizer_low_participation_runway_days', 7));
        $referenceNow = now();
        $runwayEnd = $referenceNow->copy()->addDays($runwayDays + 1);

        $organizerItems = Activity::query()
            ->whereNotNull('min_participants')
            ->whereNull('cancelled_at')
            ->whereHas('slot.event', function ($query) use ($user, $referenceNow, $runwayEnd): void {
                $query
                    ->where('created_by', $user->id)
                    ->whereNull('cancelled_at')
                    ->whereNotNull('starts_at')
                    ->where('starts_at', '>', $referenceNow)
                    ->where('starts_at', '<=', $runwayEnd);
            })
            ->with(['slot.event'])
            ->withCount(['participants as active_participants_count' => fn ($query) => $query->where('is_absent', false)])
            ->limit(self::SOURCE_LIMIT * 4)
            ->get()
            ->map(function (Activity $activity) use ($user, $referenceNow, $runwayDays): ?DashboardActionItem {
                return $this->mapLowParticipationItem($activity, $user, $referenceNow, $runwayDays, true);
            })
            ->filter();

        $hostItems = Activity::query()
            ->where('created_by', $user->id)
            ->whereNotNull('min_participants')
            ->whereNull('cancelled_at')
            ->tap(fn ($query) => $this->upcomingFeedQuery->constrainToUpcomingActivities($query))
            ->whereRaw($this->activityScheduleExpression().' <= ?', [$runwayEnd])
            ->with('slot')
            ->withCount(['participants as active_participants_count' => fn ($query) => $query->where('is_absent', false)])
            ->limit(self::SOURCE_LIMIT * 4)
            ->get()
            ->map(function (Activity $activity) use ($user, $referenceNow, $runwayDays): ?DashboardActionItem {
                return $this->mapLowParticipationItem($activity, $user, $referenceNow, $runwayDays, false);
            })
            ->filter();

        return $organizerItems->concat($hostItems)->take(self::SOURCE_LIMIT)->values();
    }

    private function mapLowParticipationItem(
        Activity $activity,
        User $user,
        CarbonInterface $referenceNow,
        int $runwayDays,
        bool $useEventStart,
    ): ?DashboardActionItem {
        $minimum = (int) ($activity->min_participants ?? 0);
        $current = (int) ($activity->active_participants_count ?? 0);
        if ($minimum <= 0 || $current >= $minimum) {
            return null;
        }

        $target = $useEventStart
            ? ($activity->slot?->event?->starts_at ?? null)
            : ($activity->slot?->starts_at ?? $activity->starts_at);

        if ($target === null || ! $this->isWithinLocalDaysAhead($referenceNow, $target, $user, $runwayDays)) {
            return null;
        }

        return new DashboardActionItem(
            kind: 'low_participation',
            title: __('ui.dashboard.actions.low_participation'),
            url: route('activities.show', ['activity' => $activity]),
            meta: __('ui.dashboard.actions.low_participation_meta', [
                'activity' => (string) $activity->name,
                'current' => $current,
                'minimum' => $minimum,
            ]),
            icon: 'o-exclamation-triangle',
        );
    }

    /**
     * @return Collection<int, DashboardActionItem>
     */
    private function markAbsencesReminders(User $user): Collection
    {
        $timezone = $this->timezoneForUser($user);
        $localNow = now()->setTimezone($timezone);
        $earliest = $localNow->copy()->subDays(self::MARK_ABSENCES_LOOKBACK_DAYS)->startOfDay();
        $endExpr = $this->activityScheduleExpression();

        return Activity::query()
            ->where('created_by', $user->id)
            ->whereNull('cancelled_at')
            ->whereHas('participants', fn ($query) => $query->where('is_absent', false))
            ->whereRaw($endExpr.' <= ?', [$localNow->copy()->utc()])
            ->whereRaw($endExpr.' >= ?', [$earliest->copy()->utc()])
            ->with('slot')
            ->withCount(['participants as unmarked_participants_count' => fn ($query) => $query->where('is_absent', false)])
            ->limit(self::SOURCE_LIMIT * 4)
            ->get()
            ->map(function (Activity $activity) use ($user, $earliest, $localNow): ?DashboardActionItem {
                $endedAt = $this->activityEndedAt($activity);
                if ($endedAt === null) {
                    return null;
                }

                $localEnd = $endedAt->copy()->setTimezone($this->timezoneForUser($user));
                if ($localEnd->greaterThan($localNow) || $localEnd->lessThan($earliest)) {
                    return null;
                }

                $unmarked = (int) ($activity->unmarked_participants_count ?? 0);
                if ($unmarked < 1) {
                    return null;
                }

                return new DashboardActionItem(
                    kind: 'mark_absences',
                    title: __('ui.dashboard.actions.mark_absences'),
                    url: route('activities.show', ['activity' => $activity]),
                    meta: __('ui.dashboard.actions.mark_absences_meta', [
                        'activity' => (string) $activity->name,
                        'count' => $unmarked,
                    ]),
                    icon: 'o-clipboard-document-check',
                );
            })
            ->filter()
            ->take(self::SOURCE_LIMIT)
            ->values();
    }

    /**
     * @return Collection<int, DashboardActionItem>
     */
    private function nextEditionReminders(User $user): Collection
    {
        $referenceNow = now();
        $lookbackStart = $referenceNow->copy()->subDays(self::SERIES_LOOKBACK_DAYS + 1);

        $proposedNextEventIds = ActivityProposal::query()
            ->where('created_by', $user->id)
            ->pluck('event_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        $hostPastEvents = Activity::query()
            ->where('created_by', $user->id)
            ->whereNull('cancelled_at')
            ->whereHas('slot.event', function ($query) use ($lookbackStart, $referenceNow): void {
                $query
                    ->whereNotNull('event_series_id')
                    ->whereNull('cancelled_at')
                    ->where(function ($ended) use ($lookbackStart, $referenceNow): void {
                        $ended
                            ->whereBetween('ends_at', [$lookbackStart, $referenceNow])
                            ->orWhere(function ($fallback) use ($lookbackStart, $referenceNow): void {
                                $fallback
                                    ->whereNull('ends_at')
                                    ->whereBetween('starts_at', [$lookbackStart, $referenceNow]);
                            });
                    });
            })
            ->with(['slot.event'])
            ->limit(20)
            ->get()
            ->map(fn (Activity $activity): ?Event => $activity->slot?->event)
            ->filter()
            ->unique(fn (Event $event): int => (int) $event->id)
            ->values();

        $participantPastEvents = Activity::query()
            ->whereNull('cancelled_at')
            ->whereHas('participants', fn ($query) => $query->where('user_id', $user->id)->where('is_absent', false))
            ->whereHas('slot.event', function ($query) use ($lookbackStart, $referenceNow): void {
                $query
                    ->whereNotNull('event_series_id')
                    ->whereNull('cancelled_at')
                    ->where(function ($ended) use ($lookbackStart, $referenceNow): void {
                        $ended
                            ->whereBetween('ends_at', [$lookbackStart, $referenceNow])
                            ->orWhere(function ($fallback) use ($lookbackStart, $referenceNow): void {
                                $fallback
                                    ->whereNull('ends_at')
                                    ->whereBetween('starts_at', [$lookbackStart, $referenceNow]);
                            });
                    });
            })
            ->with(['slot.event'])
            ->limit(20)
            ->get()
            ->map(fn (Activity $activity): ?Event => $activity->slot?->event)
            ->filter()
            ->unique(fn (Event $event): int => (int) $event->id)
            ->values();

        $nextByPastId = $this->nextEventsByPastEventId(
            $hostPastEvents->concat($participantPastEvents)->unique(fn (Event $event): int => (int) $event->id)->values()
        );

        $followedCandidateIds = $nextByPastId
            ->values()
            ->map(fn (Event $event): int => (int) $event->id)
            ->unique()
            ->values()
            ->all();

        $followedEventIds = $followedCandidateIds === []
            ? []
            : $user->interestedEvents()
                ->whereIn('events.id', $followedCandidateIds)
                ->pluck('events.id')
                ->map(fn (mixed $id): int => (int) $id)
                ->all();

        $hostItems = $hostPastEvents
            ->map(function (Event $pastEvent) use ($user, $referenceNow, $proposedNextEventIds, $nextByPastId): ?DashboardActionItem {
                return $this->mapProposeNextEdition(
                    $pastEvent,
                    $user,
                    $referenceNow,
                    $proposedNextEventIds,
                    $nextByPastId->get((int) $pastEvent->id),
                );
            })
            ->filter()
            ->unique(fn (DashboardActionItem $item) => $item->url)
            ->take(1);

        $participantItems = $participantPastEvents
            ->map(function (Event $pastEvent) use ($user, $referenceNow, $followedEventIds, $nextByPastId): ?DashboardActionItem {
                return $this->mapFollowNextEdition(
                    $pastEvent,
                    $user,
                    $referenceNow,
                    $followedEventIds,
                    $nextByPastId->get((int) $pastEvent->id),
                );
            })
            ->filter()
            ->unique(fn (DashboardActionItem $item) => $item->url)
            ->take(1);

        return $hostItems->concat($participantItems)->values();
    }

    /**
     * @param  Collection<int, Event>  $pastEvents
     * @return Collection<int, Event> keyed by past event id
     */
    private function nextEventsByPastEventId(Collection $pastEvents): Collection
    {
        $seriesIds = $pastEvents
            ->pluck('event_series_id')
            ->filter()
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($seriesIds === []) {
            return collect();
        }

        $bySeries = Event::query()
            ->whereIn('event_series_id', $seriesIds)
            ->whereNull('cancelled_at')
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get(['id', 'name', 'slug', 'event_series_id', 'starts_at', 'ends_at', 'cancelled_at'])
            ->groupBy(fn (Event $event): int => (int) $event->event_series_id);

        $nextByPastId = collect();

        foreach ($pastEvents as $pastEvent) {
            $seriesId = $pastEvent->event_series_id;
            if ($seriesId === null) {
                continue;
            }

            $next = ($bySeries->get((int) $seriesId) ?? collect())->first(function (Event $candidate) use ($pastEvent): bool {
                if ($candidate->starts_at === null || $pastEvent->starts_at === null) {
                    return (int) $candidate->id > (int) $pastEvent->id;
                }

                if ($candidate->starts_at->greaterThan($pastEvent->starts_at)) {
                    return true;
                }

                return $candidate->starts_at->equalTo($pastEvent->starts_at)
                    && (int) $candidate->id > (int) $pastEvent->id;
            });

            if ($next instanceof Event) {
                $nextByPastId->put((int) $pastEvent->id, $next);
            }
        }

        return $nextByPastId;
    }

    /**
     * @param  list<int>  $proposedNextEventIds
     */
    private function mapProposeNextEdition(
        Event $pastEvent,
        User $user,
        CarbonInterface $referenceNow,
        array $proposedNextEventIds,
        ?Event $nextEvent = null,
    ): ?DashboardActionItem {
        $eventEnd = $this->eventEndedAt($pastEvent);
        if ($eventEnd === null || ! $this->endedWithinLookback($referenceNow, $eventEnd, $user, self::SERIES_LOOKBACK_DAYS)) {
            return null;
        }

        $nextEvent ??= $pastEvent->nextInSeries();
        if ($nextEvent === null || $nextEvent->cancelled_at !== null || in_array((int) $nextEvent->id, $proposedNextEventIds, true)) {
            return null;
        }

        return new DashboardActionItem(
            kind: 'propose_next_edition',
            title: __('ui.dashboard.actions.propose_next_edition'),
            url: route('events.propose', ['event' => $nextEvent]),
            meta: __('ui.dashboard.actions.propose_next_edition_meta', [
                'next_event' => (string) $nextEvent->name,
            ]),
            icon: 'o-arrow-path',
        );
    }

    /**
     * @param  list<int>  $followedEventIds
     */
    private function mapFollowNextEdition(
        Event $pastEvent,
        User $user,
        CarbonInterface $referenceNow,
        array $followedEventIds,
        ?Event $nextEvent = null,
    ): ?DashboardActionItem {
        $eventEnd = $this->eventEndedAt($pastEvent);
        if ($eventEnd === null || ! $this->endedWithinLookback($referenceNow, $eventEnd, $user, self::SERIES_LOOKBACK_DAYS)) {
            return null;
        }

        $nextEvent ??= $pastEvent->nextInSeries();
        if ($nextEvent === null || $nextEvent->cancelled_at !== null || in_array((int) $nextEvent->id, $followedEventIds, true)) {
            return null;
        }

        return new DashboardActionItem(
            kind: 'follow_next_edition',
            title: __('ui.dashboard.actions.follow_next_edition'),
            url: route('events.show', ['event' => $nextEvent]),
            meta: __('ui.dashboard.actions.follow_next_edition_meta', [
                'next_event' => (string) $nextEvent->name,
            ]),
            icon: 'o-heart',
        );
    }

    private function activityScheduleExpression(): string
    {
        return 'COALESCE((SELECT COALESCE(slots.ends_at, slots.starts_at) FROM slots WHERE slots.activity_id = activities.id ORDER BY slots.id ASC LIMIT 1), COALESCE(activities.ends_at, activities.starts_at))';
    }

    private function activityEndedAt(Activity $activity): ?Carbon
    {
        $end = $activity->slot?->ends_at
            ?? $activity->ends_at
            ?? $activity->slot?->starts_at
            ?? $activity->starts_at;

        return $end !== null ? Carbon::parse($end) : null;
    }

    private function eventEndedAt(Event $event): ?Carbon
    {
        $end = $event->ends_at ?? $event->starts_at;

        return $end !== null ? Carbon::parse($end) : null;
    }

    private function isWithinLocalDaysAhead(CarbonInterface $referenceNow, CarbonInterface $target, User $user, int $daysAhead): bool
    {
        if ($daysAhead < 0 || $target->lessThanOrEqualTo($referenceNow)) {
            return false;
        }

        $timezone = $this->timezoneForUser($user);
        $localToday = $referenceNow->copy()->setTimezone($timezone)->startOfDay();
        $localTarget = $target->copy()->setTimezone($timezone)->startOfDay();
        $latest = $localToday->copy()->addDays($daysAhead);

        return $localTarget->greaterThanOrEqualTo($localToday)
            && $localTarget->lessThanOrEqualTo($latest);
    }

    private function endedWithinLookback(CarbonInterface $referenceNow, CarbonInterface $endedAt, User $user, int $days): bool
    {
        $timezone = $this->timezoneForUser($user);
        $localNow = $referenceNow->copy()->setTimezone($timezone);
        $localEnd = $endedAt->copy()->setTimezone($timezone);
        $earliest = $localNow->copy()->subDays($days)->startOfDay();

        return $localEnd->lessThanOrEqualTo($localNow) && $localEnd->greaterThanOrEqualTo($earliest);
    }

    private function timezoneForUser(User $user): string
    {
        $name = $user->timezone ?: (string) config('scheduled_notifications.timezone_fallback', 'UTC');

        try {
            new \DateTimeZone($name);

            return $name;
        } catch (\Throwable) {
            return (string) config('app.timezone', 'UTC');
        }
    }
}

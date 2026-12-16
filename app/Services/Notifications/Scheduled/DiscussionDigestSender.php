<?php

declare(strict_types=1);

namespace App\Services\Notifications\Scheduled;

use App\Enums\NotificationPreferenceKey;
use App\Models\User;
use App\Models\UserProfile;
use App\Notifications\Scheduled\DiscussionDigestNotification;
use App\Support\Discussions\DiscussionDigestWindow;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Traits\Localizable;

final class DiscussionDigestSender
{
    use Localizable;

    public function __construct(
        private readonly DiscussionDigestCollector $collector,
        private readonly DiscussionDigestWindow $window,
    ) {}

    public function sendDueDigests(): int
    {
        $startedAt = microtime(true);
        $digestHours = $this->digestHours();
        if ($digestHours === []) {
            return 0;
        }

        $now = CarbonImmutable::now('UTC');
        $matchingTimezones = $this->timezonesMatchingDigestHour($now, $digestHours);

        if ($matchingTimezones === []) {
            $this->logCompleted(0, $startedAt);

            return 0;
        }

        $sent = 0;
        $fallback = $this->fallbackTimezoneName();
        $includesFallback = in_array($fallback, $matchingTimezones, true);
        $namedMatches = array_values(array_filter(
            $matchingTimezones,
            fn (string $timezone): bool => $timezone !== $fallback
        ));

        $users = User::query()
            ->select(['users.id', 'users.email', 'users.locale'])
            ->with('profile:id,user_id,timezone,notification_preferences')
            ->where(function (Builder $query) use ($namedMatches, $includesFallback, $fallback): void {
                if ($namedMatches !== []) {
                    $query->whereHas(
                        'profile',
                        fn (Builder $profileQuery) => $profileQuery->whereIn('timezone', $namedMatches)
                    );
                }

                if ($includesFallback) {
                    $method = $namedMatches !== [] ? 'orWhere' : 'where';
                    $query->{$method}(function (Builder $fallbackQuery) use ($fallback): void {
                        $fallbackQuery
                            ->whereDoesntHave('profile')
                            ->orWhereHas('profile', function (Builder $profileQuery) use ($fallback): void {
                                $profileQuery
                                    ->whereNull('timezone')
                                    ->orWhere('timezone', '')
                                    ->orWhere('timezone', $fallback);
                            });
                    });
                }
            })
            ->orderBy('users.id')
            ->get();

        /** @var array<string, array{bounds: array{start: CarbonImmutable, end: CarbonImmutable, slotHour: int}, localDate: string, users: list<User>}> $buckets */
        $buckets = [];

        foreach ($users as $user) {
            if (! $user->wantsNotificationChannel(NotificationPreferenceKey::Discussions, 'email')) {
                continue;
            }

            $timezone = $this->timezoneForUser((string) ($user->profile?->timezone ?? ''));
            if (! $this->userLocalHourMatchesDigest($now, $timezone, $digestHours)) {
                continue;
            }

            try {
                $bounds = $this->window->forLocalNow($now, $timezone, $digestHours);
            } catch (\InvalidArgumentException) {
                continue;
            }

            $bucketKey = $bounds['start']->utc()->toIso8601String()
                .'|'.$bounds['end']->utc()->toIso8601String()
                .'|'.$bounds['slotHour'];

            if (! isset($buckets[$bucketKey])) {
                $buckets[$bucketKey] = [
                    'bounds' => $bounds,
                    'localDate' => $now->setTimezone($timezone)->toDateString(),
                    'users' => [],
                ];
            }

            $buckets[$bucketKey]['users'][] = $user;
        }

        foreach ($buckets as $bucket) {
            $sent += $this->sendBucket($bucket['users'], $bucket['bounds'], $bucket['localDate'], $now);
        }

        $this->logCompleted($sent, $startedAt);

        return $sent;
    }

    /**
     * @param  list<User>  $users
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, slotHour: int}  $bounds
     */
    private function sendBucket(array $users, array $bounds, string $localDate, CarbonImmutable $now): int
    {
        $dedupeKey = 'discussion_digest:'.$bounds['slotHour'];
        $candidateIds = array_flip($this->collector->candidateUserIds($bounds['start'], $bounds['end']));

        $eligible = array_values(array_filter(
            $users,
            fn (User $user): bool => isset($candidateIds[(int) $user->id])
        ));

        if ($eligible === []) {
            return 0;
        }

        $alreadyDispatched = $this->alreadyDispatchedUserIds(
            array_map(fn (User $user): int => (int) $user->id, $eligible),
            $localDate,
            $dedupeKey,
        );

        $remaining = array_values(array_filter(
            $eligible,
            fn (User $user): bool => ! isset($alreadyDispatched[(int) $user->id])
        ));

        if ($remaining === []) {
            return 0;
        }

        $linesByUserId = $this->collector->collectForUsers($remaining, $bounds['start'], $bounds['end']);

        $sent = 0;

        foreach ($remaining as $user) {
            $lines = $linesByUserId[(int) $user->id] ?? [];
            if ($lines === []) {
                continue;
            }

            $this->withLocale($user->preferredLocale(), function () use ($user, $lines, $localDate): void {
                $user->notify(new DiscussionDigestNotification($lines, $localDate));
            });

            DB::table('scheduled_notification_dispatches')->insert([
                'user_id' => $user->id,
                'dispatch_date' => $localDate,
                'dedupe_key' => $dedupeKey,
                'sent_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $sent++;
        }

        return $sent;
    }

    /**
     * @param  list<int>  $userIds
     * @return array<int, true>
     */
    private function alreadyDispatchedUserIds(array $userIds, string $localDate, string $dedupeKey): array
    {
        if ($userIds === []) {
            return [];
        }

        $ids = [];
        foreach (array_chunk($userIds, 500) as $chunk) {
            $found = DB::table('scheduled_notification_dispatches')
                ->whereIn('user_id', $chunk)
                ->whereDate('dispatch_date', $localDate)
                ->where('dedupe_key', $dedupeKey)
                ->pluck('user_id');

            foreach ($found as $userId) {
                $ids[(int) $userId] = true;
            }
        }

        return $ids;
    }

    /**
     * @return list<int>
     */
    private function digestHours(): array
    {
        /** @var mixed $configured */
        $configured = config('scheduled_notifications.discussion_digest_hours', [8, 14, 20]);

        if (! is_array($configured)) {
            return [8, 14, 20];
        }

        return array_values(array_unique(array_map(intval(...), $configured)));
    }

    /**
     * @param  list<int>  $digestHours
     * @return list<string>
     */
    private function timezonesMatchingDigestHour(CarbonImmutable $nowUtc, array $digestHours): array
    {
        $fallback = $this->fallbackTimezoneName();
        $candidates = UserProfile::query()
            ->select('timezone')
            ->distinct()
            ->pluck('timezone')
            ->map(function (mixed $timezone) use ($fallback): string {
                $name = is_string($timezone) ? trim($timezone) : '';

                return $name !== '' ? $name : $fallback;
            })
            ->push($fallback)
            ->unique()
            ->values()
            ->all();

        return array_values(array_filter(
            $candidates,
            fn (string $timezoneName) => $this->localHourMatchesDigest($nowUtc, $this->timezoneForName($timezoneName), $digestHours)
        ));
    }

    /**
     * @param  list<int>  $digestHours
     */
    private function userLocalHourMatchesDigest(CarbonImmutable $nowUtc, DateTimeZone $timezone, array $digestHours): bool
    {
        return $this->localHourMatchesDigest($nowUtc, $timezone, $digestHours);
    }

    /**
     * @param  list<int>  $digestHours
     */
    private function localHourMatchesDigest(CarbonImmutable $nowUtc, DateTimeZone $timezone, array $digestHours): bool
    {
        $hour = (int) $nowUtc->setTimezone($timezone)->format('G');

        return in_array($hour, $digestHours, true);
    }

    private function timezoneForUser(string $timezoneName): DateTimeZone
    {
        return $this->timezoneForName($timezoneName !== '' ? $timezoneName : $this->fallbackTimezoneName());
    }

    private function timezoneForName(string $timezoneName): DateTimeZone
    {
        try {
            return new DateTimeZone($timezoneName);
        } catch (\Throwable) {
            return new DateTimeZone($this->fallbackTimezoneName());
        }
    }

    private function fallbackTimezoneName(): string
    {
        return (string) config('scheduled_notifications.timezone_fallback', config('app.timezone', 'UTC'));
    }

    private function logCompleted(int $sent, float $startedAt): void
    {
        Log::info('Discussion digest send completed', [
            'sent' => $sent,
            'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
        ]);
    }
}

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
        $digestHours = $this->digestHours();
        if ($digestHours === []) {
            return 0;
        }

        $now = CarbonImmutable::now('UTC');
        $matchingTimezones = $this->timezonesMatchingDigestHour($now, $digestHours);

        if ($matchingTimezones === []) {
            return 0;
        }

        $sent = 0;
        $fallback = $this->fallbackTimezoneName();
        $includesFallback = in_array($fallback, $matchingTimezones, true);
        $namedMatches = array_values(array_filter(
            $matchingTimezones,
            fn (string $timezone): bool => $timezone !== $fallback
        ));

        User::query()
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
            ->cursor()
            ->each(function (User $user) use ($now, $digestHours, &$sent): void {
                if (! $user->wantsNotificationChannel(NotificationPreferenceKey::Discussions, 'email')) {
                    return;
                }

                $timezone = $this->timezoneForUser((string) ($user->profile?->timezone ?? ''));
                if (! $this->userLocalHourMatchesDigest($now, $timezone, $digestHours)) {
                    return;
                }

                try {
                    $bounds = $this->window->forLocalNow($now, $timezone, $digestHours);
                } catch (\InvalidArgumentException) {
                    return;
                }

                $localDate = $now->setTimezone($timezone)->toDateString();
                $dedupeKey = 'discussion_digest:'.$bounds['slotHour'];

                if ($this->alreadyDispatched($user, $localDate, $dedupeKey)) {
                    return;
                }

                $lines = $this->withLocale($user->preferredLocale(), function () use ($user, $bounds): array {
                    return $this->collector->collectForUser($user, $bounds['start'], $bounds['end']);
                });

                if ($lines === []) {
                    return;
                }

                $user->notify(new DiscussionDigestNotification($lines, $localDate));

                DB::table('scheduled_notification_dispatches')->insert([
                    'user_id' => $user->id,
                    'dispatch_date' => $localDate,
                    'dedupe_key' => $dedupeKey,
                    'sent_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $sent++;
            });

        return $sent;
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

    private function alreadyDispatched(User $user, string $localDate, string $dedupeKey): bool
    {
        return DB::table('scheduled_notification_dispatches')
            ->where('user_id', $user->id)
            ->whereDate('dispatch_date', $localDate)
            ->where('dedupe_key', $dedupeKey)
            ->exists();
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
}

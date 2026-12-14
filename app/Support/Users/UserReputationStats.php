<?php

declare(strict_types=1);

namespace App\Support\Users;

use App\Models\ActivityUser;
use App\Models\User;
use App\Models\UserHostBan;

final class UserReputationStats
{
    public const int MIN_HOSTS_FOR_WARNING = 2;

    public const int MIN_ABSENCES_FOR_WARNING = 3;

    private const string REQUEST_MEMO_KEY = 'nerdik.user_reputation_stats';

    public function distinctHostBanCount(User $user): int
    {
        return $this->forUser($user)['ban_count'];
    }

    public function absenceCount(User $user): int
    {
        return $this->forUser($user)['absence_count'];
    }

    public function shouldShowWarning(User $user): bool
    {
        return $this->forUser($user)['show_warning'];
    }

    /**
     * Drop request-memoized stats so the next read re-queries (after ban/absence writes).
     *
     * @param  list<int|string>  $userIds
     */
    public function forgetForUserIds(array $userIds): void
    {
        $normalized = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => (int) $id, $userIds),
            static fn (int $id): bool => $id > 0,
        )));
        if ($normalized === []) {
            return;
        }

        /** @var array<int, array{ban_count: int, absence_count: int, show_warning: bool}> $memo */
        $memo = request()->attributes->get(self::REQUEST_MEMO_KEY, []);
        foreach ($normalized as $userId) {
            unset($memo[$userId]);
        }
        request()->attributes->set(self::REQUEST_MEMO_KEY, $memo);
    }

    /**
     * Prefetch reputation stats for many users in two queries (listing cards, feeds).
     *
     * @param  list<int|string>  $userIds
     */
    public function primeForUserIds(array $userIds): void
    {
        $normalized = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => (int) $id, $userIds),
            static fn (int $id): bool => $id > 0,
        )));
        if ($normalized === []) {
            return;
        }

        /** @var array<int, array{ban_count: int, absence_count: int, show_warning: bool}> $memo */
        $memo = request()->attributes->get(self::REQUEST_MEMO_KEY, []);
        $missing = array_values(array_filter(
            $normalized,
            static fn (int $id): bool => ! array_key_exists($id, $memo),
        ));
        if ($missing === []) {
            return;
        }

        $banCounts = UserHostBan::query()
            ->whereIn('banned_user_id', $missing)
            ->selectRaw('banned_user_id, count(distinct host_user_id) as aggregate')
            ->groupBy('banned_user_id')
            ->pluck('aggregate', 'banned_user_id');

        $absenceCounts = ActivityUser::query()
            ->whereIn('user_id', $missing)
            ->where('is_absent', true)
            ->whereNull('deleted_at')
            ->selectRaw('user_id, count(*) as aggregate')
            ->groupBy('user_id')
            ->pluck('aggregate', 'user_id');

        foreach ($missing as $userId) {
            $banCount = (int) ($banCounts[$userId] ?? 0);
            $absenceCount = (int) ($absenceCounts[$userId] ?? 0);
            $memo[$userId] = [
                'ban_count' => $banCount,
                'absence_count' => $absenceCount,
                'show_warning' => $banCount >= self::MIN_HOSTS_FOR_WARNING
                    || $absenceCount >= self::MIN_ABSENCES_FOR_WARNING,
            ];
        }

        request()->attributes->set(self::REQUEST_MEMO_KEY, $memo);
    }

    /**
     * @return array{ban_count: int, absence_count: int, show_warning: bool}
     */
    public function forUser(User $user): array
    {
        $userId = (int) $user->id;
        /** @var array<int, array{ban_count: int, absence_count: int, show_warning: bool}> $memo */
        $memo = request()->attributes->get(self::REQUEST_MEMO_KEY, []);
        if (isset($memo[$userId])) {
            return $memo[$userId];
        }

        $this->primeForUserIds([$userId]);

        /** @var array<int, array{ban_count: int, absence_count: int, show_warning: bool}> $memo */
        $memo = request()->attributes->get(self::REQUEST_MEMO_KEY, []);

        return $memo[$userId] ?? [
            'ban_count' => 0,
            'absence_count' => 0,
            'show_warning' => false,
        ];
    }
}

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
        return (int) UserHostBan::query()
            ->where('banned_user_id', $user->id)
            ->distinct()
            ->count('host_user_id');
    }

    public function absenceCount(User $user): int
    {
        return (int) ActivityUser::query()
            ->where('user_id', $user->id)
            ->where('is_absent', true)
            ->whereNull('deleted_at')
            ->count();
    }

    public function shouldShowWarning(User $user): bool
    {
        return $this->forUser($user)['show_warning'];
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

        $banCount = $this->distinctHostBanCount($user);
        $absenceCount = $this->absenceCount($user);

        $memo[$userId] = [
            'ban_count' => $banCount,
            'absence_count' => $absenceCount,
            'show_warning' => $banCount >= self::MIN_HOSTS_FOR_WARNING
                || $absenceCount >= self::MIN_ABSENCES_FOR_WARNING,
        ];
        request()->attributes->set(self::REQUEST_MEMO_KEY, $memo);

        return $memo[$userId];
    }
}

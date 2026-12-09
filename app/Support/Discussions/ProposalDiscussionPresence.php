<?php

declare(strict_types=1);

namespace App\Support\Discussions;

use App\Models\User;
use Illuminate\Support\Facades\Cache;

final class ProposalDiscussionPresence
{
    /**
     * Short TTL refreshed by the open sheet. Clears on close/navigation; this is a crash fallback.
     */
    private const int TTL_SECONDS = 25;

    public static function markViewing(User $user, int $proposalId): void
    {
        if ($proposalId <= 0) {
            return;
        }

        Cache::put(self::cacheKey((int) $user->id, $proposalId), true, self::TTL_SECONDS);
    }

    public static function clearViewing(User $user, int $proposalId): void
    {
        if ($proposalId <= 0) {
            return;
        }

        Cache::forget(self::cacheKey((int) $user->id, $proposalId));
    }

    public static function isViewing(User $user, int $proposalId): bool
    {
        if ($proposalId <= 0) {
            return false;
        }

        return Cache::has(self::cacheKey((int) $user->id, $proposalId));
    }

    private static function cacheKey(int $userId, int $proposalId): string
    {
        return "proposal_discussion_viewing:{$userId}:{$proposalId}";
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Discussions;

use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

final class DiscussionPostRateLimiter
{
    public function hit(User $user): void
    {
        $lock = Cache::lock('discussion-post:lock:'.$user->id, 5);

        try {
            $lock->block(3, function () use ($user): void {
                $this->assertWithinLimits($user);

                RateLimiter::hit($this->minuteKey($user), 60);

                $burstSeconds = max(1, (int) config('discussions.posts_burst_seconds', 45));
                RateLimiter::hit($this->burstKey($user), $burstSeconds);
            });
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages([
                'body' => [__('ui.discussions.rate_limited')],
            ]);
        }
    }

    private function assertWithinLimits(User $user): void
    {
        $burstMax = max(1, (int) config('discussions.posts_burst', 1));
        if (RateLimiter::tooManyAttempts($this->burstKey($user), $burstMax)) {
            throw ValidationException::withMessages([
                'body' => [__('ui.discussions.rate_limited')],
            ]);
        }

        $minuteMax = max(1, (int) config('discussions.posts_per_minute', 3));
        if (RateLimiter::tooManyAttempts($this->minuteKey($user), $minuteMax)) {
            throw ValidationException::withMessages([
                'body' => [__('ui.discussions.rate_limited')],
            ]);
        }
    }

    private function minuteKey(User $user): string
    {
        return 'discussion-post:minute:'.$user->id;
    }

    private function burstKey(User $user): string
    {
        return 'discussion-post:burst:'.$user->id;
    }
}

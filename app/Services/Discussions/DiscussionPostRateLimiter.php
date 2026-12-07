<?php

declare(strict_types=1);

namespace App\Services\Discussions;

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

final class DiscussionPostRateLimiter
{
    public function hit(User $user): void
    {
        $max = (int) config('discussions.posts_per_minute', 10);
        $key = $this->key($user);

        if (RateLimiter::tooManyAttempts($key, $max)) {
            throw ValidationException::withMessages([
                'body' => [__('ui.discussions.rate_limited')],
            ]);
        }

        RateLimiter::hit($key, 60);
    }

    private function key(User $user): string
    {
        return 'discussion-post:'.$user->id;
    }
}

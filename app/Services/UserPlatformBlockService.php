<?php

declare(strict_types=1);

namespace App\Services;

use App\Events\SessionInvalidated;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class UserPlatformBlockService
{
    public function isBlocked(User $user): bool
    {
        return $user->isBlocked();
    }

    /**
     * @throws ValidationException
     */
    public function assertCanAuthenticate(User $user): void
    {
        if (! $this->isBlocked($user)) {
            return;
        }

        throw ValidationException::withMessages([
            'email' => [__('ui.auth.account_blocked')],
        ]);
    }

    /**
     * @throws ValidationException
     */
    public function block(User $admin, User $target, ?string $reason = null): void
    {
        $this->assertAdminMayBlock($admin, $target);

        if ($target->isBlocked()) {
            return;
        }

        DB::transaction(function () use ($admin, $target, $reason): void {
            $target->forceFill([
                'blocked_at' => now(),
                'blocked_by' => $admin->id,
                'blocked_reason' => $reason !== '' ? $reason : null,
                'remember_token' => Str::random(60),
            ])->save();

            $this->invalidateSessionsForUser($target);
        });
    }

    /**
     * @throws ValidationException
     */
    public function unblock(User $admin, User $target): void
    {
        if (! $admin->is_admin) {
            abort(403);
        }

        if (! $target->isBlocked()) {
            return;
        }

        $target->forceFill([
            'blocked_at' => null,
            'blocked_by' => null,
            'blocked_reason' => null,
        ])->save();
    }

    /**
     * Flush database sessions and notify open tabs for the given user.
     */
    public function invalidateSessionsForUser(User $user): void
    {
        DB::table('sessions')->where('user_id', $user->id)->delete();

        SessionInvalidated::dispatch($user->id);
    }

    /**
     * @throws ValidationException
     */
    private function assertAdminMayBlock(User $admin, User $target): void
    {
        if (! $admin->is_admin) {
            abort(403);
        }

        if ((int) $admin->id === (int) $target->id) {
            throw ValidationException::withMessages([
                '_' => [__('ui.auth.cannot_block_self')],
            ]);
        }

        if ($target->is_admin) {
            throw ValidationException::withMessages([
                '_' => [__('ui.auth.cannot_block_admin')],
            ]);
        }

        if ($target->isDeleted()) {
            throw ValidationException::withMessages([
                '_' => [__('ui.auth.cannot_block_deleted')],
            ]);
        }
    }
}

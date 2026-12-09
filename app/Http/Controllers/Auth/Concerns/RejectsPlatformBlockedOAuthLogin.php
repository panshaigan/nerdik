<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth\Concerns;

use App\Models\User;
use App\Services\UserPlatformBlockService;
use Illuminate\Http\RedirectResponse;

trait RejectsPlatformBlockedOAuthLogin
{
    protected function oauthBlockedLoginRedirect(User $user): ?RedirectResponse
    {
        if (! app(UserPlatformBlockService::class)->isBlocked($user)) {
            return null;
        }

        return redirect()->route('login')->with('status', __('ui.auth.account_blocked'));
    }
}

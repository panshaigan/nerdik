<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Livewire\Actions\Logout;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureUserIsNotBlocked
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->isBlocked()) {
            return $next($request);
        }

        app(Logout::class)();

        return redirect()
            ->route('login')
            ->with('status', __('ui.auth.account_blocked'));
    }
}

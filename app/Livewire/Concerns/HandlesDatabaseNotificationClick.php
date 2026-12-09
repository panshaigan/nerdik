<?php

namespace App\Livewire\Concerns;

use App\Actions\Notifications\OpenDatabaseNotification;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

trait HandlesDatabaseNotificationClick
{
    public function handleNotificationClick(string $id, OpenDatabaseNotification $opener): void
    {
        // Do not dispatch database-notifications-updated before redirect: that
        // races a second Livewire update against navigation and aborts mid-flight
        // (Sentry UnhandledRejection with Livewire's {status,body,json,errors}).
        // Full-page redirect (not wire:navigate) so the destination and nav badge
        // are not served from Livewire's navigate cache with stale unread state.
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        $this->redirectToNotificationUrl(
            $opener->destinationAfterMarkingRead($user, $id),
        );
    }

    private function redirectToNotificationUrl(string $url): void
    {
        $this->redirect($url, navigate: false);
    }
}

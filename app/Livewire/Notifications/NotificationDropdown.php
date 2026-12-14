<?php

namespace App\Livewire\Notifications;

use App\Services\Notifications\NotificationsClearedBroadcaster;
use App\Support\Notifications\NotificationListItemPresenter;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;
use Mary\Traits\Toast;

class NotificationDropdown extends Component
{
    use Toast;

    public const PREVIEW_LIMIT = 8;

    #[On('database-notifications-updated')]
    public function refreshNotificationDropdown(): void
    {
        //
    }

    public function markAllRead(): void
    {
        $user = Auth::user();
        $updated = $user->unreadNotifications()->update(['read_at' => now()]);

        if ($updated > 0) {
            $this->success(__('All notifications marked as read.'));
            NotificationsClearedBroadcaster::cleared((int) $user->id);
        }

        $this->dispatch('database-notifications-updated', resetPagination: false);
    }

    public function render(NotificationListItemPresenter $presenter)
    {
        $user = Auth::user();
        $notifications = $user->notifications()->latest()->limit(self::PREVIEW_LIMIT)->get();
        $unreadCount = $user->unreadNotifications()->count();

        $displays = [];
        foreach ($notifications as $notification) {
            $displays[$notification->id] = $presenter->from($notification);
        }

        return view('livewire.notifications.notification-dropdown', [
            'notifications' => $notifications,
            'displays' => $displays,
            'unreadCount' => $unreadCount,
            'unreadBadge' => $unreadCount > 9 ? '9+' : (string) $unreadCount,
        ]);
    }
}

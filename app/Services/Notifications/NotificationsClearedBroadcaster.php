<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Events\NotificationsCleared;

/**
 * Dispatches realtime notification-cleared signals for other open tabs.
 */
final class NotificationsClearedBroadcaster
{
    public static function cleared(int $userId): void
    {
        broadcast(new NotificationsCleared($userId))->toOthers();
    }
}

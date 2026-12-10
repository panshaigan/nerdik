<?php

declare(strict_types=1);

namespace App\Support\Notifications;

final class DatabaseNotificationOpenUrl
{
    public static function path(string $id): string
    {
        return route('notifications.open', ['notification' => $id], false);
    }

    public static function absolute(string $id): string
    {
        return route('notifications.open', ['notification' => $id]);
    }
}

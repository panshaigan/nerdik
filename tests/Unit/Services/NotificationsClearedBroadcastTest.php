<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Events\NotificationsCleared;
use App\Services\Notifications\NotificationsClearedBroadcaster;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class NotificationsClearedBroadcastTest extends TestCase
{
    public function test_broadcaster_dispatches_notifications_cleared(): void
    {
        Event::fake([NotificationsCleared::class]);

        NotificationsClearedBroadcaster::cleared(42);

        Event::assertDispatched(NotificationsCleared::class, function (NotificationsCleared $event): bool {
            $channels = $event->broadcastOn();

            return $event->userId === 42
                && $event->broadcastAs() === 'NotificationsCleared'
                && $event->broadcastWith() === ['userId' => 42]
                && count($channels) === 1
                && $channels[0] instanceof PrivateChannel
                && $channels[0]->name === 'private-App.Models.User.42';
        });
    }
}

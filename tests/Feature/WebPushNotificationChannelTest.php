<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\NotificationPreferenceKey;
use App\Models\Activity;
use App\Models\User;
use App\Notifications\WaitlistPromotedNotification;
use App\Support\Notifications\DatabaseNotificationOpenUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;
use Tests\TestCase;

class WebPushNotificationChannelTest extends TestCase
{
    use RefreshDatabase;

    public function test_preference_aware_notification_includes_web_push_when_enabled(): void
    {
        $host = User::factory()->create();
        $host->profile()->update([
            'notification_preferences' => [
                NotificationPreferenceKey::WaitlistPromoted->value => [
                    'in_app' => false,
                    'email' => false,
                    'push' => true,
                ],
            ],
        ]);

        $activity = Activity::factory()->create(['created_by' => $host->id]);
        $notification = new WaitlistPromotedNotification($activity);

        $this->assertSame([WebPushChannel::class], $notification->via($host));
    }

    public function test_preference_aware_notification_omits_web_push_when_disabled(): void
    {
        $host = User::factory()->create();
        $host->profile()->update([
            'notification_preferences' => [
                NotificationPreferenceKey::WaitlistPromoted->value => [
                    'in_app' => true,
                    'email' => false,
                    'push' => false,
                ],
            ],
        ]);

        $activity = Activity::factory()->create(['created_by' => $host->id]);
        $notification = new WaitlistPromotedNotification($activity);

        $channels = $notification->via($host);

        $this->assertContains('database', $channels);
        $this->assertContains('broadcast', $channels);
        $this->assertNotContains(WebPushChannel::class, $channels);
    }

    public function test_to_web_push_builds_message_from_database_payload(): void
    {
        $host = User::factory()->create();
        $activity = Activity::factory()->create(['created_by' => $host->id, 'name' => 'Dungeons Night']);
        $notification = new WaitlistPromotedNotification($activity);
        $notification->id = (string) Str::uuid();

        $message = $notification->toWebPush($host, $notification);

        $this->assertInstanceOf(WebPushMessage::class, $message);
        $payload = $message->toArray();
        $this->assertArrayHasKey('title', $payload);
        $this->assertArrayHasKey('body', $payload);
        $this->assertSame(
            DatabaseNotificationOpenUrl::path($notification->id),
            $payload['data']['url'] ?? null,
        );
    }
}

<?php

namespace Tests\Feature\Notifications;

use App\Livewire\Notifications\NotificationList;
use App\Models\User;
use App\Notifications\Scheduled\ScheduledPeriodicDigestNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use NotificationChannels\WebPush\WebPushChannel;
use Tests\TestCase;

class ScheduledDigestPreferenceTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{category: string, title: string, lines: list<string>, url: string, dedupe_key: string}
     */
    private function sampleInterestedEnrollmentItem(): array
    {
        return [
            'category' => 'interested_enrollment_window',
            'title' => 'Enrollment window',
            'lines' => ['line'],
            'url' => 'https://example.test/e',
            'dedupe_key' => 'interested_enrollment_window:1:0:2026-06-01',
        ];
    }

    public function test_digest_via_is_mail_only_when_in_app_disabled_for_items(): void
    {
        $user = User::factory()->create();
        $user->profile()->update([
            'notification_preferences' => [
                'scheduled_interested_enrollment_window' => [
                    'in_app' => false,
                    'email' => true,
                ],
            ],
        ]);

        $notification = new ScheduledPeriodicDigestNotification([$this->sampleInterestedEnrollmentItem()], '2026-06-01');

        $this->assertSame(['mail'], $notification->via($user));
        $this->assertSame([], $notification->toArray($user)['items']);
    }

    public function test_digest_via_is_database_only_when_email_disabled_for_items(): void
    {
        $user = User::factory()->create();
        $user->profile()->update([
            'notification_preferences' => [
                'scheduled_interested_enrollment_window' => [
                    'in_app' => true,
                    'email' => false,
                ],
            ],
        ]);

        $item = $this->sampleInterestedEnrollmentItem();
        $notification = new ScheduledPeriodicDigestNotification([$item], '2026-06-01');

        $this->assertSame(['database'], $notification->via($user));
        $payload = $notification->toArray($user);
        $this->assertCount(1, $payload['items']);
        $this->assertSame(
            __('ui.notifications.scheduled.digest_toast_description', ['count' => 1]),
            $payload['toast_description']
        );
    }

    public function test_digest_via_includes_web_push_when_push_enabled_for_items(): void
    {
        $user = User::factory()->create();
        $user->profile()->update([
            'notification_preferences' => [
                'scheduled_interested_enrollment_window' => [
                    'in_app' => false,
                    'email' => false,
                    'push' => true,
                ],
            ],
        ]);

        $notification = new ScheduledPeriodicDigestNotification([$this->sampleInterestedEnrollmentItem()], '2026-06-01');

        $this->assertSame([WebPushChannel::class], $notification->via($user));
    }

    public function test_digest_returns_empty_via_when_user_disables_all_channels_for_all_items(): void
    {
        $user = User::factory()->create();
        $user->profile()->update([
            'notification_preferences' => [
                'scheduled_interested_enrollment_window' => [
                    'in_app' => false,
                    'email' => false,
                    'push' => false,
                ],
            ],
        ]);

        $notification = new ScheduledPeriodicDigestNotification([$this->sampleInterestedEnrollmentItem()], '2026-06-01');

        $this->assertSame([], $notification->via($user));
    }

    public function test_single_item_digest_click_redirects_to_item_url(): void
    {
        $user = User::factory()->create();
        $itemUrl = '/events/one-more-game';
        $payload = (new ScheduledPeriodicDigestNotification([
            [
                'category' => 'interested_enrollment_window',
                'title' => 'Enrollment window',
                'lines' => ['line'],
                'url' => $itemUrl,
                'dedupe_key' => 'test:1',
            ],
        ], '2026-06-01'))->toArray($user);

        $notification = $user->notifications()->create([
            'id' => Str::uuid()->toString(),
            'type' => ScheduledPeriodicDigestNotification::class,
            'data' => $payload,
        ]);

        Livewire::actingAs($user)
            ->test(NotificationList::class)
            ->call('handleNotificationClick', $notification->id)
            ->assertNotDispatched('database-notifications-updated')
            ->assertRedirect($itemUrl);

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_single_dashboard_feed_digest_click_redirects_to_dashboard(): void
    {
        $user = User::factory()->create();
        $dashboardUrl = route('dashboard', [], false);
        $payload = (new ScheduledPeriodicDigestNotification([
            [
                'category' => 'dashboard_feed',
                'title' => "Tomorrow's participations:",
                'lines' => ['Board Games at 14:00.'],
                'url' => $dashboardUrl,
                'dedupe_key' => 'dashboard_feed:1:2026-06-02',
            ],
        ], '2026-06-01'))->toArray($user);

        $notification = $user->notifications()->create([
            'id' => Str::uuid()->toString(),
            'type' => ScheduledPeriodicDigestNotification::class,
            'data' => $payload,
        ]);

        Livewire::actingAs($user)
            ->test(NotificationList::class)
            ->call('handleNotificationClick', $notification->id)
            ->assertRedirect($dashboardUrl);
    }

    public function test_single_dashboard_feed_digest_click_accepts_legacy_absolute_dashboard_url(): void
    {
        $user = User::factory()->create();
        $payload = (new ScheduledPeriodicDigestNotification([
            [
                'category' => 'dashboard_feed',
                'title' => "Tomorrow's participations:",
                'lines' => ['Board Games at 14:00.'],
                'url' => route('dashboard'),
                'dedupe_key' => 'dashboard_feed:1:2026-06-02',
            ],
        ], '2026-06-01'))->toArray($user);

        $notification = $user->notifications()->create([
            'id' => Str::uuid()->toString(),
            'type' => ScheduledPeriodicDigestNotification::class,
            'data' => $payload,
        ]);

        Livewire::actingAs($user)
            ->test(NotificationList::class)
            ->call('handleNotificationClick', $notification->id)
            ->assertRedirect(route('dashboard', [], false));
    }

    public function test_multi_item_digest_click_redirects_to_notifications_index(): void
    {
        $user = User::factory()->create();
        $payload = (new ScheduledPeriodicDigestNotification([
            [
                'category' => 'interested_enrollment_window',
                'title' => 'Enrollment window',
                'lines' => ['line'],
                'url' => '/events/one',
                'dedupe_key' => 'test:1',
            ],
            [
                'category' => 'participant_cancellation_deadline',
                'title' => 'Deadline',
                'lines' => ['line'],
                'url' => '/activities/two',
                'dedupe_key' => 'test:2',
            ],
        ], '2026-06-01'))->toArray($user);

        $notification = $user->notifications()->create([
            'id' => Str::uuid()->toString(),
            'type' => ScheduledPeriodicDigestNotification::class,
            'data' => $payload,
        ]);

        Livewire::actingAs($user)
            ->test(NotificationList::class)
            ->call('handleNotificationClick', $notification->id)
            ->assertRedirect(route('notifications.index'));
    }
}

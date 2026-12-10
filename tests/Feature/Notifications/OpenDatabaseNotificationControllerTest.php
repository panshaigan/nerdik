<?php

namespace Tests\Feature\Notifications;

use App\Models\Activity;
use App\Models\ActivityProposal;
use App\Models\User;
use App\Notifications\ProposalSubmittedNotification;
use Database\Factories\DatabaseNotificationFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OpenDatabaseNotificationControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_app_shell_links_bell_items_through_the_open_endpoint(): void
    {
        $user = User::factory()->create();
        $proposal = ActivityProposal::factory()->create()->load(['activity', 'event']);

        $notification = DatabaseNotificationFactory::new()
            ->for($user, 'notifiable')
            ->fromNotification(new ProposalSubmittedNotification($proposal), $user)
            ->unread()
            ->create();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('notifications.open', $notification->id), false);
    }

    public function test_unauthenticated_request_redirects_to_login(): void
    {
        $user = User::factory()->create();
        $proposal = ActivityProposal::factory()->create()->load(['activity', 'event']);

        $notification = DatabaseNotificationFactory::new()
            ->for($user, 'notifiable')
            ->fromNotification(new ProposalSubmittedNotification($proposal), $user)
            ->unread()
            ->create();

        $this->get(route('notifications.open', $notification->id))
            ->assertRedirect(route('login'));

        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_owner_is_redirected_to_the_notification_url_and_the_row_is_marked_read(): void
    {
        $user = User::factory()->create();
        $activity = Activity::factory()->create(['name' => 'Tabletop night']);
        $proposal = ActivityProposal::factory()
            ->for($activity)
            ->create()
            ->load(['activity', 'event']);

        $notification = DatabaseNotificationFactory::new()
            ->for($user, 'notifiable')
            ->fromNotification(new ProposalSubmittedNotification($proposal), $user)
            ->unread()
            ->create();

        $this->actingAs($user)
            ->get(route('notifications.open', $notification->id))
            ->assertRedirect($notification->data['url']);

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_another_users_notification_returns_404(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $proposal = ActivityProposal::factory()->create()->load(['activity', 'event']);

        $notification = DatabaseNotificationFactory::new()
            ->for($owner, 'notifiable')
            ->fromNotification(new ProposalSubmittedNotification($proposal), $owner)
            ->unread()
            ->create();

        $this->actingAs($stranger)
            ->get(route('notifications.open', $notification->id))
            ->assertNotFound();

        $this->assertNull($notification->fresh()->read_at);
    }
}

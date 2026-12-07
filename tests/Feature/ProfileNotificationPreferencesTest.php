<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ProfileNotificationPreferencesTest extends TestCase
{
    use RefreshDatabase;

    public function test_notification_settings_hides_every_join_column(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('profile.notification-settings-form')
            ->assertDontSeeHtml('wire:model="preferences.activity_participant_joined.every_join"')
            ->assertSee(__('ui.profile.notifications.in_app_short'))
            ->assertSee(__('ui.profile.notifications.email_short'))
            ->assertSee(__('ui.profile.notifications.push_short'));
    }

    public function test_join_notification_defaults_to_milestones_only(): void
    {
        $user = User::factory()->create();

        $prefs = $user->resolvedNotificationPreferences()['activity_participant_joined'];

        $this->assertFalse($prefs['every_join']);
        $this->assertTrue($prefs['in_app']);
        $this->assertFalse($prefs['email']);
    }

    public function test_every_join_preference_can_be_saved(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $preferences = $user->resolvedNotificationPreferences();
        $preferences['activity_participant_joined']['every_join'] = true;
        $preferences['activity_participant_joined']['email'] = true;

        Volt::test('profile.notification-settings-form')
            ->set('preferences', $preferences)
            ->call('updateNotificationSettings')
            ->assertHasNoErrors();

        $user->refresh();
        $joinPrefs = $user->resolvedNotificationPreferences()['activity_participant_joined'];

        $this->assertTrue($joinPrefs['every_join']);
        $this->assertTrue($joinPrefs['email']);
    }

    public function test_notification_preferences_can_be_saved(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $preferences = $user->resolvedNotificationPreferences();
        $preferences['waitlist_promoted']['email'] = false;

        Volt::test('profile.notification-settings-form')
            ->set('preferences', $preferences)
            ->call('updateNotificationSettings')
            ->assertHasNoErrors();

        $user->refresh();

        $this->assertFalse($user->resolvedNotificationPreferences()['waitlist_promoted']['email']);
        $this->assertTrue($user->resolvedNotificationPreferences()['waitlist_promoted']['in_app']);
    }

    public function test_scheduled_digest_items_respect_opt_out_on_either_channel(): void
    {
        $item = [
            'category' => 'interested_enrollment_window',
            'title' => 't',
            'lines' => [],
            'url' => '/x',
            'dedupe_key' => 'k',
        ];

        $userKeeps = User::factory()->create([
            'name' => 'Keeps',
        ]);
        $userKeeps->profile()->update([
            'notification_preferences' => [
                'scheduled_interested_enrollment_window' => [
                    'in_app' => false,
                    'email' => true,
                ],
            ],
        ]);

        $this->assertTrue($userKeeps->retainsScheduledDigestItem($item));

        $userDrops = User::factory()->create([
            'name' => 'Drops',
        ]);
        $userDrops->profile()->update([
            'notification_preferences' => [
                'scheduled_interested_enrollment_window' => [
                    'in_app' => false,
                    'email' => false,
                ],
            ],
        ]);

        $this->assertFalse($userDrops->retainsScheduledDigestItem($item));

        $userPushOnly = User::factory()->create([
            'name' => 'PushOnly',
        ]);
        $userPushOnly->profile()->update([
            'notification_preferences' => [
                'scheduled_interested_enrollment_window' => [
                    'in_app' => false,
                    'email' => false,
                    'push' => true,
                ],
            ],
        ]);

        $this->assertTrue($userPushOnly->retainsScheduledDigestItem($item));
    }

    public function test_push_preference_can_be_saved(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $preferences = $user->resolvedNotificationPreferences();
        $preferences['waitlist_promoted']['push'] = true;

        Volt::test('profile.notification-settings-form')
            ->set('preferences', $preferences)
            ->call('updateNotificationSettings')
            ->assertHasNoErrors();

        $user->refresh();

        $this->assertTrue($user->resolvedNotificationPreferences()['waitlist_promoted']['push']);
    }

    public function test_enable_all_push_preferences_checks_every_phone_checkbox(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $preferences = $user->resolvedNotificationPreferences();
        $preferences['waitlist_promoted']['email'] = false;
        $preferences['proposals']['email'] = true;

        Volt::test('profile.notification-settings-form')
            ->set('preferences', $preferences)
            ->call('enableAllPushPreferences')
            ->assertHasNoErrors()
            ->assertSet('preferences.waitlist_promoted.push', true)
            ->assertSet('preferences.proposals.push', true);

        $user->refresh();
        $resolved = $user->resolvedNotificationPreferences();

        foreach ($resolved as $prefs) {
            $this->assertTrue($prefs['push']);
        }

        $this->assertFalse($resolved['waitlist_promoted']['email']);
        $this->assertTrue($resolved['proposals']['email']);
    }

    public function test_replace_email_with_push_requires_registered_device(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('profile.notification-settings-form')
            ->call('replaceEmailWithPush')
            ->assertHasErrors(['push_device']);
    }

    public function test_replace_email_with_push_updates_preferences(): void
    {
        $user = User::factory()->create();
        $user->updatePushSubscription('https://push.example.test/subscription-1', 'pub', 'auth', 'aes128gcm');
        $this->actingAs($user);

        Volt::test('profile.notification-settings-form')
            ->call('replaceEmailWithPush')
            ->assertHasNoErrors();

        $user->refresh();
        $resolved = $user->resolvedNotificationPreferences();

        foreach ($resolved as $prefs) {
            $this->assertFalse($prefs['email']);
            $this->assertTrue($prefs['push']);
        }
    }
}

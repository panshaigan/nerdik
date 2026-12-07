<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Profile\ProfileTabs;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ProfileFormUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_identity_validation_shows_errors_and_reports_failed_tab(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Volt::test('profile.update-identity-information-form')
            ->set('nickname', '')
            ->call('updateIdentityInformation')
            ->assertHasErrors(['nickname'])
            ->assertSeeHtml('data-ui="form-errors"')
            ->assertDispatched('profile-tab-validation-failed', tab: 'identity');
    }

    public function test_profile_tabs_shows_error_badge_when_tab_validation_fails(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(ProfileTabs::class)
            ->dispatch('profile-tab-validation-failed', tab: 'identity')
            ->assertSet('tabsWithErrors.identity', true);
    }

    public function test_password_validation_reports_advanced_tab(): void
    {
        $user = User::factory()->create([
            'password' => bcrypt('correct-password'),
        ]);

        $this->actingAs($user);

        Volt::test('profile.update-password-form')
            ->set('password', 'new-secure-password')
            ->set('password_confirmation', 'new-secure-password')
            ->call('updatePassword')
            ->set('passwordConfirmationPassword', 'wrong-password')
            ->call('runPasswordConfirmation')
            ->assertHasErrors(['passwordConfirmationPassword'])
            ->assertDispatched('profile-tab-validation-failed', tab: 'advanced');
    }

    public function test_email_change_validation_reports_advanced_tab(): void
    {
        $user = User::factory()->create([
            'email' => 'current@example.com',
            'password' => bcrypt('correct-password'),
        ]);

        $this->actingAs($user);

        Volt::test('profile.update-email-form')
            ->set('new_email', 'new@example.com')
            ->call('requestEmailChange')
            ->set('passwordConfirmationPassword', 'wrong-password')
            ->call('runPasswordConfirmation')
            ->assertHasErrors(['passwordConfirmationPassword'])
            ->assertDispatched('profile-tab-validation-failed', tab: 'advanced');
    }

    public function test_organization_select_is_disabled_when_user_has_no_organizations(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Volt::test('profile.update-identity-information-form')
            ->assertSeeHtml('disabled')
            ->assertSee(__('ui.organizations.empty'));
    }

    public function test_organization_select_is_enabled_when_user_has_organizations(): void
    {
        $user = User::factory()->create();
        Organization::factory()->create([
            'created_by' => $user->id,
        ]);

        $this->actingAs($user);

        $html = Volt::test('profile.update-identity-information-form')
            ->html();

        $this->assertStringNotContainsString(__('ui.organizations.empty'), $html);
        $this->assertMatchesRegularExpression('/<select[^>]*wire:model(?:\.[a-z]+)*="organization_id"[^>]*>/', $html);
        $this->assertDoesNotMatchRegularExpression('/<select[^>]*wire:model(?:\.[a-z]+)*="organization_id"[^>]*disabled[^>]*>/', $html);
    }

    public function test_successful_identity_update_clears_tab_validation_state(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Volt::test('profile.update-identity-information-form')
            ->set('name', 'Test User')
            ->set('nickname', 'test-user')
            ->set('timezone', 'Europe/Warsaw')
            ->call('updateIdentityInformation')
            ->assertHasNoErrors()
            ->assertDispatched('profile-tab-validation-cleared', tab: 'identity');
    }

    public function test_profile_initially_mounts_only_the_identity_tab(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(ProfileTabs::class)
            ->assertSet('loadedTabs', ['identity' => true])
            ->assertSeeHtml('data-ui="profile-identity-form"')
            ->assertDontSeeHtml('data-ui="profile-contact-form"')
            ->assertDontSeeHtml('data-ui="profile-avatar-form"')
            ->assertDontSeeHtml('data-ui="profile-gallery-upload-form"')
            ->assertDontSeeHtml('data-ui="profile-notifications-form"')
            ->assertDontSeeHtml('data-ui="profile-email-form"');
    }

    public function test_profile_mounts_tabs_on_demand_and_preserves_visited_tabs(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(ProfileTabs::class)
            ->set('tab', 'avatar')
            ->assertSet('loadedTabs.avatar', true)
            ->assertSeeHtml('data-ui="profile-avatar-form"')
            ->assertSeeHtml('id="ui-image-crop-modal"')
            ->set('tab', 'contact')
            ->assertSet('loadedTabs.identity', true)
            ->assertSet('loadedTabs.avatar', true)
            ->assertSet('loadedTabs.contact', true)
            ->assertSeeHtml('data-ui="profile-contact-form"');
    }

    public function test_profile_deep_link_mounts_only_the_requested_tab(): void
    {
        $user = User::factory()->create();

        Livewire::withQueryParams(['tab' => 'images'])
            ->actingAs($user)
            ->test(ProfileTabs::class)
            ->assertSet('tab', 'images')
            ->assertSet('loadedTabs', ['images' => true])
            ->assertSeeHtml('data-ui="profile-gallery-upload-form"')
            ->assertDontSeeHtml('data-ui="profile-identity-form"')
            ->assertDontSeeHtml('data-ui="profile-avatar-form"');
    }

    public function test_availability_tab_exposes_flatpickr_date_range_hooks(): void
    {
        $user = User::factory()->create();

        Livewire::withQueryParams(['tab' => 'availability'])
            ->actingAs($user)
            ->test(ProfileTabs::class)
            ->assertSet('tab', 'availability')
            ->assertSeeHtml('data-ui="profile-availability-date-range"')
            ->assertSeeHtml('data-browse-date-range')
            ->assertSeeHtml('data-from-prop="exceptionFrom"')
            ->assertSeeHtml('data-to-prop="exceptionTo"')
            ->assertSeeHtml('data-browse-date-range-input');
    }

    public function test_availability_exception_range_can_be_added_from_livewire_state(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Volt::test('profile.update-availability-form')
            ->set('exceptionFrom', now()->addDay()->toDateString())
            ->set('exceptionTo', now()->addDays(2)->toDateString())
            ->set('exceptionStatus', 'unavailable')
            ->call('addException')
            ->assertHasNoErrors()
            ->assertSet('exceptionFrom', '')
            ->assertSet('exceptionTo', '')
            ->assertCount('exceptionRanges', 1);
    }
}

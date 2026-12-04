<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\OrganizationLogoSource;
use App\Livewire\Organizations\ManageOrganizationForm;
use App\Livewire\Organizations\OrganizationIndex;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class OrganizationOwnerAccessTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function non_organizer_without_owned_organizations_cannot_open_organizations_index(): void
    {
        $user = User::factory()->create([
            'is_admin' => false,
            'is_event_organizer' => false,
        ]);

        $this->actingAs($user)
            ->get(route('organizations.index'))
            ->assertForbidden();
    }

    #[Test]
    public function non_organizer_who_owns_an_organization_can_open_index_and_edit(): void
    {
        $user = User::factory()->create([
            'is_admin' => false,
            'is_event_organizer' => false,
        ]);
        $organization = Organization::factory()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'name' => 'Profile Created Org',
        ]);

        $this->actingAs($user)
            ->get(route('organizations.index'))
            ->assertOk();

        $this->actingAs($user)
            ->get(route('organizations.edit', $organization))
            ->assertOk();

        Livewire::actingAs($user)
            ->test(OrganizationIndex::class)
            ->assertSeeHtml('data-ui="organization-index-edit"')
            ->assertDontSeeHtml('data-ui="organization-index-create"');
    }

    #[Test]
    public function non_organizer_owner_can_update_organization_from_edit_form(): void
    {
        $user = User::factory()->create([
            'is_admin' => false,
            'is_event_organizer' => false,
        ]);
        $organization = Organization::factory()->create([
            'created_by' => $user->id,
            'name' => 'Before Owner Edit',
            'logo_source' => OrganizationLogoSource::Generated,
        ]);

        Livewire::actingAs($user)
            ->test(ManageOrganizationForm::class, ['organization' => $organization])
            ->set('name', 'After Owner Edit')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('organizations.index'));

        $this->assertSame('After Owner Edit', $organization->fresh()->name);
    }

    #[Test]
    public function non_organizer_cannot_open_create_organization_page(): void
    {
        $user = User::factory()->create([
            'is_admin' => false,
            'is_event_organizer' => false,
        ]);

        $this->actingAs($user)
            ->get(route('organizations.create'))
            ->assertForbidden();
    }

    #[Test]
    public function organization_owner_sees_my_organizations_in_account_menu(): void
    {
        $user = User::factory()->create([
            'is_admin' => false,
            'is_event_organizer' => false,
        ]);
        Organization::factory()->create([
            'created_by' => $user->id,
            'name' => 'Nav Visible Org',
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(__('ui.nav.my_organizations'), false)
            ->assertSee(route('organizations.index'), false);
    }

    #[Test]
    public function profile_identity_form_shows_edit_link_when_user_owns_selected_organization(): void
    {
        $user = User::factory()->create([
            'is_admin' => false,
            'is_event_organizer' => false,
        ]);
        $organization = Organization::factory()->create([
            'created_by' => $user->id,
            'name' => 'Owned Profile Org',
        ]);
        $user->update(['organization_id' => $organization->id]);

        $this->actingAs($user);

        Volt::test('profile.update-identity-information-form')
            ->assertSeeHtml('data-ui="profile-organization-edit"')
            ->assertSee(route('organizations.edit', $organization), false);
    }
}

<?php

namespace Tests\Feature\Layout;

use App\Livewire\Layout\ContactBadgeSheet;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ContactBadgeSheetTest extends TestCase
{
    use RefreshDatabase;

    public function test_open_user_contact_sheet_loads_popover_content(): void
    {
        $viewer = User::factory()->create();
        $target = User::factory()->create([
            'nickname' => 'Listing Host',
        ]);
        $activity = Activity::factory()->create(['created_by' => $target->id]);

        Livewire::actingAs($viewer)
            ->test(ContactBadgeSheet::class)
            ->assertSet('userModalOpen', false)
            ->dispatch('open-user-contact-sheet', userId: $target->id, contextActivityId: $activity->id)
            ->assertSet('userModalOpen', true)
            ->assertSet('userId', $target->id)
            ->assertSet('contextActivityId', $activity->id)
            ->assertSee('Listing Host')
            ->assertSeeHtml('data-ui="user-contact-popover"');
    }

    public function test_open_organization_contact_sheet_loads_popover_content(): void
    {
        $viewer = User::factory()->create();
        $organization = Organization::factory()->create([
            'name' => 'Listing Guild',
            'description' => '<p>We host games.</p>',
        ]);

        Livewire::actingAs($viewer)
            ->test(ContactBadgeSheet::class)
            ->assertSet('organizationModalOpen', false)
            ->dispatch('open-organization-contact-sheet', organizationId: $organization->id)
            ->assertSet('organizationModalOpen', true)
            ->assertSet('organizationId', $organization->id)
            ->assertSeeHtml('data-ui="organization-contact-popover"')
            ->assertSee('We host games.');
    }

    public function test_closing_user_modal_clears_locked_ids(): void
    {
        $viewer = User::factory()->create();
        $target = User::factory()->create();

        Livewire::actingAs($viewer)
            ->test(ContactBadgeSheet::class)
            ->dispatch('open-user-contact-sheet', userId: $target->id)
            ->assertSet('userModalOpen', true)
            ->set('userModalOpen', false)
            ->assertSet('userModalOpen', false)
            ->assertSet('userId', null)
            ->assertSet('contextActivityId', null);
    }
}

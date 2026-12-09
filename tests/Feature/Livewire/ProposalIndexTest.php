<?php

namespace Tests\Feature\Livewire;

use App\Enums\ActivityProposalStatus;
use App\Models\Activity;
use App\Models\ActivityProposal;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProposalIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_page_lists_owned_proposals_and_links_to_the_activity_manage_form(): void
    {
        $host = User::factory()->create();
        $organizer = User::factory()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $activity = Activity::factory()->proposed()->create(['created_by' => $host->id]);
        ActivityProposal::factory()->create([
            'activity_id' => $activity->id,
            'event_id' => $event->id,
            'created_by' => $host->id,
            'status' => ActivityProposalStatus::Pending,
        ]);

        $editUrl = route('activities.edit', $activity);

        $this->actingAs($host)
            ->get(route('activity-proposals.index'))
            ->assertOk()
            ->assertSee(__('ui.proposals.my_proposals'), false)
            ->assertSee($activity->name, false)
            ->assertSee($editUrl, false);
    }
}

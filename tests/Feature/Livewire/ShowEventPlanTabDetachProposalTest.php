<?php

namespace Tests\Feature\Livewire;

use App\Enums\ActivityProposalStatus;
use App\Livewire\Events\EventShowPlanTab;
use App\Livewire\Events\EventShowProposalsTab;
use App\Models\Activity;
use App\Models\ActivityProposal;
use App\Models\Event;
use App\Models\Slot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ShowEventPlanTabDetachProposalTest extends TestCase
{
    use RefreshDatabase;

    public function test_detaching_activity_reopens_proposal_in_organizer_inbox(): void
    {
        $owner = User::factory()->create();
        $event = Event::factory()->public()->create(['created_by' => $owner->id]);
        $activity = Activity::factory()->create([
            'created_by' => $owner->id,
            'name' => 'Detachable Board Game',
            'hosting_mode' => Activity::HOSTING_MODE_SCHEDULED_ON_EVENT,
        ]);
        $slot = Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $activity->id,
        ]);
        ActivityProposal::factory()->create([
            'activity_id' => $activity->id,
            'event_id' => $event->id,
            'created_by' => $owner->id,
            'status' => ActivityProposalStatus::Accepted,
            'accepted_slot_id' => $slot->id,
        ]);

        $proposalsTab = Livewire::withoutLazyLoading()
            ->actingAs($owner)
            ->test(EventShowProposalsTab::class, ['eventId' => $event->id])
            ->assertViewHas('pendingProposals', fn ($pending) => $pending->isEmpty());

        Livewire::actingAs($owner)
            ->test(EventShowPlanTab::class, ['eagerPlanSlots' => true, 'eventId' => $event->id])
            ->call('detachActivityFromSlot', $slot->id)
            ->assertHasNoErrors()
            ->assertDispatched('slot-mutations-refresh')
            ->assertDispatched('event-show-shell-refresh');

        $proposalsTab
            ->dispatch('slot-mutations-refresh')
            ->assertViewHas('pendingProposals', fn ($pending) => $pending->count() === 1)
            ->assertSee('Detachable Board Game');
    }
}

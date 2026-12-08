<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire;

use App\Enums\ActivityProposalStatus;
use App\Enums\ParticipationMode;
use App\Livewire\Events\EventShowProposalsTab;
use App\Models\Activity;
use App\Models\ActivityProposal;
use App\Models\ActivityType;
use App\Models\Event;
use App\Models\Slot;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ShowEventProposalsTabAcceptCreateSlotTest extends TestCase
{
    use RefreshDatabase;

    #[\Override]
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_organizer_accepts_by_creating_slot_when_event_has_no_empty_slots(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-05-05 12:00:00', 'UTC'));
        $owner = User::factory()->create();
        $proposer = User::factory()->create();
        $eventStart = Carbon::parse('2026-05-10 12:00:00', 'UTC');
        $event = Event::factory()->public()->create([
            'created_by' => $owner->id,
            'starts_at' => $eventStart,
            'ends_at' => $eventStart->copy()->addHours(8),
        ]);
        $rpgTypeId = ActivityType::query()->where('slug', ActivityType::SLUG_RPG)->value('id')
            ?? ActivityType::factory()->create(['slug' => ActivityType::SLUG_RPG])->id;
        $filledActivity = Activity::factory()->create([
            'created_by' => $owner->id,
            'activity_type_id' => $rpgTypeId,
        ]);
        Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $filledActivity->id,
            'name' => 'Taken slot',
        ]);
        $proposedActivity = Activity::factory()->proposed()->create([
            'created_by' => $proposer->id,
            'activity_type_id' => $rpgTypeId,
            'duration_in_minutes' => 120,
            'max_participants' => null,
            'name' => 'Proposed RPG',
        ]);
        $proposal = ActivityProposal::factory()->create([
            'activity_id' => $proposedActivity->id,
            'event_id' => $event->id,
            'created_by' => $proposer->id,
            'status' => ActivityProposalStatus::Pending,
        ]);

        $slotStartLocal = format_datetime_local_input($eventStart->copy()->addHour());

        Livewire::withoutLazyLoading()
            ->actingAs($owner)
            ->test(EventShowProposalsTab::class, ['eventId' => $event->id])
            ->assertSeeHtml('data-ui="event-show-proposal-accept-create-slot"')
            ->call('openAcceptCreateSlotModal', $proposal->id)
            ->assertSet('acceptCreateSlotModalOpen', true)
            ->assertSet('acceptCreateSlotName', 'Proposed RPG')
            ->set('acceptCreateSlotName', 'New table')
            ->set('acceptCreateSlotStartsAt', $slotStartLocal)
            ->call('saveAcceptCreateSlot')
            ->assertHasNoErrors()
            ->assertSet('acceptCreateSlotModalOpen', false)
            ->assertDispatched('slot-mutations-refresh');

        $proposal->refresh();
        $proposedActivity->refresh();
        $newSlot = Slot::query()->where('event_id', $event->id)->where('name', 'New table')->first();

        $this->assertNotNull($newSlot);
        $this->assertSame(ActivityProposalStatus::Accepted, $proposal->status);
        $this->assertSame($newSlot->id, (int) $proposal->accepted_slot_id);
        $this->assertSame($proposedActivity->id, (int) $newSlot->activity_id);
    }

    public function test_accept_with_existing_empty_slot_does_not_open_create_sheet(): void
    {
        $owner = User::factory()->create();
        $proposer = User::factory()->create();
        $event = Event::factory()->public()->create(['created_by' => $owner->id]);
        $rpgTypeId = ActivityType::query()->where('slug', ActivityType::SLUG_RPG)->value('id')
            ?? ActivityType::factory()->create(['slug' => ActivityType::SLUG_RPG])->id;
        $proposedActivity = Activity::factory()->proposed()->create([
            'created_by' => $proposer->id,
            'activity_type_id' => $rpgTypeId,
            'duration_in_minutes' => 60,
            'max_participants' => null,
            'participation_mode' => ParticipationMode::Open,
        ]);
        $emptySlot = Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => null,
            'name' => 'Empty slot',
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addHours(4),
            'max_capacity' => null,
            'requires_approval' => false,
            'forces_participation_settings' => false,
        ]);
        $emptySlot->setActivityTypes([$rpgTypeId]);
        $proposal = ActivityProposal::factory()->create([
            'activity_id' => $proposedActivity->id,
            'event_id' => $event->id,
            'created_by' => $proposer->id,
            'status' => ActivityProposalStatus::Pending,
        ]);

        Livewire::withoutLazyLoading()
            ->actingAs($owner)
            ->test(EventShowProposalsTab::class, ['eventId' => $event->id])
            ->call('openAcceptCreateSlotModal', $proposal->id)
            ->assertSet('acceptCreateSlotModalOpen', false)
            ->set("proposalAcceptSlotId.{$proposal->id}", $emptySlot->id)
            ->call('acceptPendingProposal', $proposal->id)
            ->assertHasNoErrors();

        $proposal->refresh();
        $this->assertSame(ActivityProposalStatus::Accepted, $proposal->status);
    }
}

<?php

namespace Tests\Unit\Services;

use App\Enums\ActivityProposalStatus;
use App\Models\Activity;
use App\Models\ActivityProposal;
use App\Models\ActivityType;
use App\Models\Event;
use App\Models\Place;
use App\Models\Slot;
use App\Models\User;
use App\Notifications\ProposalRejectedNotification;
use App\Services\ActivityProposalDecisionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ActivityProposalDecisionServiceTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function fittingSlotAttributes(Event $event): array
    {
        return [
            'event_id' => $event->id,
            'activity_id' => null,
            'requires_approval' => true,
            'starts_at' => null,
            'ends_at' => null,
            'max_capacity' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function fittingActivityAttributes(User $owner): array
    {
        $rpgTypeId = ActivityType::query()->where('slug', ActivityType::SLUG_RPG)->value('id')
            ?? ActivityType::factory()->create(['slug' => ActivityType::SLUG_RPG])->id;

        return [
            'created_by' => $owner->id,
            'activity_type_id' => $rpgTypeId,
            'duration_in_minutes' => null,
            'max_participants' => null,
            'min_participants' => null,
            'is_host_passive' => false,
            'hosting_mode' => Activity::HOSTING_MODE_PROPOSED_TO_EVENT,
        ];
    }

    #[Test]
    public function accept_assigns_activity_to_chosen_free_slot(): void
    {
        $owner = User::factory()->create();
        $event = Event::factory()->create(['created_by' => $owner->id]);
        $activity = Activity::factory()->create($this->fittingActivityAttributes($owner));
        $slot = Slot::factory()->create($this->fittingSlotAttributes($event));

        $proposal = ActivityProposal::factory()->create([
            'activity_id' => $activity->id,
            'event_id' => $event->id,
            'created_by' => $owner->id,
            'status' => ActivityProposalStatus::Pending,
        ]);

        app(ActivityProposalDecisionService::class)->accept($proposal, $slot->id);

        $proposal->refresh();
        $slot->refresh();
        $activity->refresh();

        $this->assertSame(ActivityProposalStatus::Accepted, $proposal->status);
        $this->assertSame($slot->id, (int) $proposal->accepted_slot_id);
        $this->assertSame($activity->id, (int) $slot->activity_id);
        $this->assertSame(Activity::HOSTING_MODE_SCHEDULED_ON_EVENT, (int) $activity->hosting_mode);
    }

    #[Test]
    public function reject_marks_proposal_rejected_and_returns_activity_to_draft(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $proposer = User::factory()->create();
        $event = Event::factory()->create(['created_by' => $owner->id]);
        $activity = Activity::factory()->create($this->fittingActivityAttributes($proposer));
        $proposal = ActivityProposal::factory()->create([
            'activity_id' => $activity->id,
            'event_id' => $event->id,
            'created_by' => $proposer->id,
            'status' => ActivityProposalStatus::Pending,
        ]);

        app(ActivityProposalDecisionService::class)->reject($proposal);

        $proposal->refresh();
        $activity->refresh();

        $this->assertSame(ActivityProposalStatus::Rejected, $proposal->status);
        $this->assertNull($proposal->accepted_slot_id);
        $this->assertSame(Activity::HOSTING_MODE_DRAFT, (int) $activity->hosting_mode);
        Notification::assertSentTo($proposer, ProposalRejectedNotification::class);
    }

    #[Test]
    public function ignore_keeps_proposal_pending_without_notification_or_drafting_activity(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $proposer = User::factory()->create();
        $event = Event::factory()->create(['created_by' => $owner->id]);
        $activity = Activity::factory()->create($this->fittingActivityAttributes($proposer));
        $proposal = ActivityProposal::factory()->create([
            'activity_id' => $activity->id,
            'event_id' => $event->id,
            'created_by' => $proposer->id,
            'status' => ActivityProposalStatus::Pending,
        ]);

        app(ActivityProposalDecisionService::class)->ignore($proposal);

        $proposal->refresh();
        $activity->refresh();

        $this->assertSame(ActivityProposalStatus::Pending, $proposal->status);
        $this->assertNotNull($proposal->ignored_at);
        $this->assertSame(Activity::HOSTING_MODE_PROPOSED_TO_EVENT, (int) $activity->hosting_mode);
        Notification::assertNothingSent();
    }

    #[Test]
    public function unignore_clears_ignored_at_while_proposal_stays_pending(): void
    {
        $owner = User::factory()->create();
        $proposer = User::factory()->create();
        $event = Event::factory()->create(['created_by' => $owner->id]);
        $activity = Activity::factory()->create($this->fittingActivityAttributes($proposer));
        $proposal = ActivityProposal::factory()->create([
            'activity_id' => $activity->id,
            'event_id' => $event->id,
            'created_by' => $proposer->id,
            'status' => ActivityProposalStatus::Pending,
            'ignored_at' => now(),
        ]);

        app(ActivityProposalDecisionService::class)->unignore($proposal);

        $proposal->refresh();

        $this->assertSame(ActivityProposalStatus::Pending, $proposal->status);
        $this->assertNull($proposal->ignored_at);
    }

    #[Test]
    public function accept_with_null_slot_id_auto_selects_fitting_free_slot(): void
    {
        $owner = User::factory()->create();
        $event = Event::factory()->create(['created_by' => $owner->id]);
        $activity = Activity::factory()->create($this->fittingActivityAttributes($owner));
        $slot = Slot::factory()->create($this->fittingSlotAttributes($event));

        $proposal = ActivityProposal::factory()->create([
            'activity_id' => $activity->id,
            'event_id' => $event->id,
            'created_by' => $owner->id,
            'status' => ActivityProposalStatus::Pending,
        ]);

        app(ActivityProposalDecisionService::class)->accept($proposal, null);

        $proposal->refresh();
        $slot->refresh();
        $activity->refresh();

        $this->assertSame(ActivityProposalStatus::Accepted, $proposal->status);
        $this->assertSame($slot->id, (int) $proposal->accepted_slot_id);
        $this->assertSame($activity->id, (int) $slot->activity_id);
        $this->assertSame(Activity::HOSTING_MODE_SCHEDULED_ON_EVENT, (int) $activity->hosting_mode);
    }

    #[Test]
    public function accept_with_null_slot_id_fails_when_no_fitting_slot(): void
    {
        $owner = User::factory()->create();
        $event = Event::factory()->create(['created_by' => $owner->id]);
        $activity = Activity::factory()->create(array_merge(
            $this->fittingActivityAttributes($owner),
            ['duration_in_minutes' => 180],
        ));
        Slot::factory()->create(array_merge(
            $this->fittingSlotAttributes($event),
            [
                'starts_at' => now()->addDay(),
                'ends_at' => now()->addDay()->addHour(),
            ],
        ));

        $proposal = ActivityProposal::factory()->create([
            'activity_id' => $activity->id,
            'event_id' => $event->id,
            'created_by' => $owner->id,
            'status' => ActivityProposalStatus::Pending,
        ]);

        try {
            app(ActivityProposalDecisionService::class)->accept($proposal, null);
            $this->fail('Expected ValidationException when no fitting slot exists.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('slot_id', $e->errors());
            $this->assertSame(
                __('ui.status.no_fitting_slot_for_proposal'),
                $e->errors()['slot_id'][0],
            );
        }

        $this->assertSame(ActivityProposalStatus::Pending, $proposal->fresh()->status);
    }

    #[Test]
    public function accept_with_explicit_slot_rejects_duration_mismatch(): void
    {
        $owner = User::factory()->create();
        $event = Event::factory()->create(['created_by' => $owner->id]);
        $activity = Activity::factory()->create(array_merge(
            $this->fittingActivityAttributes($owner),
            ['duration_in_minutes' => 180],
        ));
        $slot = Slot::factory()->create(array_merge(
            $this->fittingSlotAttributes($event),
            [
                'starts_at' => now()->addDay(),
                'ends_at' => now()->addDay()->addHour(),
            ],
        ));

        $proposal = ActivityProposal::factory()->create([
            'activity_id' => $activity->id,
            'event_id' => $event->id,
            'created_by' => $owner->id,
            'status' => ActivityProposalStatus::Pending,
        ]);

        try {
            app(ActivityProposalDecisionService::class)->accept($proposal, $slot->id);
            $this->fail('Expected ValidationException for duration mismatch.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('slot_id', $e->errors());
            $this->assertSame(
                __('ui.status.slot_activity_type_or_duration_mismatch'),
                $e->errors()['slot_id'][0],
            );
        }

        $this->assertSame(ActivityProposalStatus::Pending, $proposal->fresh()->status);
        $this->assertNull($slot->fresh()->activity_id);
    }

    #[Test]
    public function accept_by_creating_slot_creates_fitted_slot_and_accepts_proposal(): void
    {
        $owner = User::factory()->create();
        $proposer = User::factory()->create();
        $eventStart = now()->addDays(3)->startOfHour();
        $event = Event::factory()->create([
            'created_by' => $owner->id,
            'starts_at' => $eventStart,
            'ends_at' => $eventStart->copy()->addHours(8),
        ]);
        $filledActivity = Activity::factory()->create($this->fittingActivityAttributes($owner));
        Slot::factory()->create(array_merge(
            $this->fittingSlotAttributes($event),
            ['activity_id' => $filledActivity->id, 'name' => 'Taken'],
        ));
        $activity = Activity::factory()->create(array_merge(
            $this->fittingActivityAttributes($proposer),
            ['duration_in_minutes' => 120, 'name' => 'New session'],
        ));
        $proposal = ActivityProposal::factory()->create([
            'activity_id' => $activity->id,
            'event_id' => $event->id,
            'created_by' => $proposer->id,
            'status' => ActivityProposalStatus::Pending,
        ]);

        $slotStartLocal = format_datetime_local_input($eventStart->copy()->addHour());

        app(ActivityProposalDecisionService::class)->acceptByCreatingSlot(
            $proposal,
            $owner,
            'Library table',
            $slotStartLocal,
        );

        $proposal->refresh();
        $activity->refresh();
        $newSlot = Slot::query()->where('event_id', $event->id)->whereNull('deleted_at')->where('name', 'Library table')->first();

        $this->assertNotNull($newSlot);
        $this->assertSame(ActivityProposalStatus::Accepted, $proposal->status);
        $this->assertSame($newSlot->id, (int) $proposal->accepted_slot_id);
        $this->assertSame($activity->id, (int) $newSlot->activity_id);
        $this->assertSame(Activity::HOSTING_MODE_SCHEDULED_ON_EVENT, (int) $activity->hosting_mode);
    }

    #[Test]
    public function accept_by_creating_slot_fails_when_an_empty_slot_already_exists(): void
    {
        $owner = User::factory()->create();
        $event = Event::factory()->create(['created_by' => $owner->id]);
        $activity = Activity::factory()->create($this->fittingActivityAttributes($owner));
        Slot::factory()->create($this->fittingSlotAttributes($event));
        $proposal = ActivityProposal::factory()->create([
            'activity_id' => $activity->id,
            'event_id' => $event->id,
            'created_by' => $owner->id,
            'status' => ActivityProposalStatus::Pending,
        ]);

        try {
            app(ActivityProposalDecisionService::class)->acceptByCreatingSlot(
                $proposal,
                $owner,
                'Extra',
                format_datetime_local_input(now()->addDay()),
            );
            $this->fail('Expected ValidationException when an empty slot exists.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('slot_id', $e->errors());
        }

        $this->assertSame(ActivityProposalStatus::Pending, $proposal->fresh()->status);
        $this->assertSame(1, Slot::query()->where('event_id', $event->id)->count());
    }

    #[Test]
    public function accept_by_creating_slot_uses_selected_venue_and_room(): void
    {
        $owner = User::factory()->create();
        $proposer = User::factory()->create();
        $eventStart = now()->addDays(3)->startOfHour();
        $event = Event::factory()->create([
            'created_by' => $owner->id,
            'starts_at' => $eventStart,
            'ends_at' => $eventStart->copy()->addHours(8),
        ]);
        $venue = Place::factory()->create(['type' => 'venue', 'name' => 'Main Hall']);
        $event->places()->attach($venue->id);
        $activity = Activity::factory()->create(array_merge(
            $this->fittingActivityAttributes($proposer),
            ['duration_in_minutes' => 60, 'max_participants' => null],
        ));
        $proposal = ActivityProposal::factory()->create([
            'activity_id' => $activity->id,
            'event_id' => $event->id,
            'created_by' => $proposer->id,
            'status' => ActivityProposalStatus::Pending,
        ]);

        app(ActivityProposalDecisionService::class)->acceptByCreatingSlot(
            $proposal,
            $owner,
            'Room slot',
            format_datetime_local_input($eventStart->copy()->addHours(2)),
            (int) $venue->id,
            'Table 3',
        );

        $slot = Slot::query()->where('event_id', $event->id)->where('name', 'Room slot')->first();
        $this->assertNotNull($slot);
        $slot->load('place.parent');
        $this->assertSame('Table 3', $slot->place?->name);
        $this->assertSame((int) $venue->id, (int) $slot->place?->parent_id);
    }
}

<?php

namespace App\Services;

use App\Enums\ActivityProposalStatus;
use App\Models\Activity;
use App\Models\ActivityProposal;
use App\Models\Event;
use App\Models\Slot;
use App\Models\User;
use App\Notifications\ProposalAcceptedNotification;
use App\Notifications\ProposalRejectedNotification;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ActivityProposalDecisionService
{
    public function __construct(
        private readonly ActivityHostingModeService $hostingModes,
        private readonly SlotParticipationConstraintService $participationConstraints,
        private readonly SlotFormService $slotForms,
    ) {}

    /**
     * Accept a proposal: assign to chosen slot or auto-pick a fitting free slot.
     * Caller must ensure the proposal is still pending (otherwise redirect with status).
     *
     * @param  mixed  $rawSlotId  Empty / null means auto.
     *
     * @throws ValidationException
     */
    public function accept(ActivityProposal $proposal, mixed $rawSlotId): void
    {
        if ($proposal->isPlayerKind()) {
            throw ValidationException::withMessages([
                'proposal' => [__('ui.player_proposals.use_player_inbox')],
            ]);
        }

        $proposal->loadMissing('activity');
        $event = $proposal->event;

        $wantsAuto = $rawSlotId === null || $rawSlotId === '';

        if ($wantsAuto) {
            $slot = $this->resolveSlotForAutoAccept($proposal, $event);
            if ($slot === null) {
                throw ValidationException::withMessages([
                    'slot_id' => [__('ui.status.no_fitting_slot_for_proposal')],
                ]);
            }
        } else {
            $slot = Slot::query()
                ->whereKey((int) $rawSlotId)
                ->where('event_id', $event->id)
                ->whereNull('activity_id')
                ->with('activityTypes')
                ->first();

            if ($slot === null) {
                throw ValidationException::withMessages([
                    'slot_id' => [__('validation.exists', ['attribute' => 'slot_id'])],
                ]);
            }

            if (! $slot->fitsProposalActivity($proposal->activity)) {
                throw ValidationException::withMessages([
                    'slot_id' => [__('ui.status.slot_activity_type_or_duration_mismatch')],
                ]);
            }

            if (! $this->participationConstraints->activityMatchesSlot($proposal->activity, $slot)) {
                throw ValidationException::withMessages([
                    'slot_id' => [__('ui.slots.activity_participation_mismatch')],
                ]);
            }
        }

        $proposal->update([
            'status' => ActivityProposalStatus::Accepted,
            'accepted_slot_id' => $slot->id,
        ]);
        $slot->update(['activity_id' => $proposal->activity_id]);
        $this->hostingModes->markScheduledOnEvent($proposal->activity);
        $this->participationConstraints->applyForcedSettingsToActivity($slot, $proposal->activity);

        $proposal->loadMissing(['creator', 'event']);
        $eventForNotify = $proposal->event;
        $creator = $proposal->creator;
        $creatorManagesEvent = $eventForNotify !== null
            && $creator !== null
            && $creator->canModifyEntity($eventForNotify);

        if (! $creatorManagesEvent) {
            $creator?->notify(new ProposalAcceptedNotification($proposal->fresh(['activity', 'event'])));
        }
    }

    /**
     * Accept by creating a new empty slot fitted to the activity, then assigning the proposal.
     * Used when the event has no empty slots. Caller must ensure the proposal is still pending.
     *
     * @throws ValidationException
     */
    public function acceptByCreatingSlot(
        ActivityProposal $proposal,
        User $actor,
        string $slotName,
        string $startsAtLocal,
        ?int $venuePlaceId = null,
        ?string $newRoomName = null,
    ): void {
        $proposal->loadMissing('activity');
        $event = $proposal->event;
        $activity = $proposal->activity;

        if ($event->slots()->whereNull('activity_id')->exists()) {
            throw ValidationException::withMessages([
                'slot_id' => [__('ui.events.accept_proposal_use_existing_empty_slot')],
            ]);
        }

        $name = trim($slotName);
        if ($name === '') {
            throw ValidationException::withMessages([
                'slot_name' => [__('validation.required', ['attribute' => 'slot_name'])],
            ]);
        }

        $startUtc = parse_datetime_to_utc($startsAtLocal);
        if ($startUtc === null) {
            throw ValidationException::withMessages([
                'starts_at' => [__('validation.date', ['attribute' => 'starts_at'])],
            ]);
        }

        $durationMinutes = max(0, (int) ($activity->duration_in_minutes ?? 0));
        $endUtc = $durationMinutes > 0
            ? $startUtc->copy()->addMinutes($durationMinutes)
            : $startUtc->copy();

        $this->assertNewSlotTimesWithinEvent($event, $startUtc, $endUtc);

        $placeId = $this->resolvePlaceIdForNewProposalSlot($event, $activity, $venuePlaceId, $newRoomName);

        DB::transaction(function () use (
            $proposal,
            $event,
            $activity,
            $actor,
            $name,
            $startUtc,
            $endUtc,
            $placeId,
        ): void {
            if ($event->slots()->whereNull('activity_id')->lockForUpdate()->exists()) {
                throw ValidationException::withMessages([
                    'slot_id' => [__('ui.events.accept_proposal_use_existing_empty_slot')],
                ]);
            }

            $maxCapacity = $activity->physicalHeadcountForSlotCapacity();

            $slot = Slot::create([
                'event_id' => $event->id,
                'created_by' => $actor->id,
                'name' => $name,
                'starts_at' => $startUtc->toDateTimeString(),
                'ends_at' => $endUtc->toDateTimeString(),
                'place_id' => $placeId,
                'activity_id' => null,
                'max_capacity' => $maxCapacity,
                'requires_approval' => false,
                'forces_participation_settings' => false,
            ]);

            if ($activity->activity_type_id !== null) {
                $slot->setActivityTypes([(int) $activity->activity_type_id]);
            }

            $slot->refresh();
            $slot->load('activityTypes');

            if (! $slot->fitsProposalActivity($activity)) {
                throw ValidationException::withMessages([
                    'starts_at' => [__('ui.status.slot_activity_type_or_duration_mismatch')],
                ]);
            }

            $this->accept($proposal, $slot->id);
        });
    }

    /**
     * Reject a proposal and notify the creator.
     * Caller must ensure the proposal is still pending and not ignored-only.
     */
    public function reject(ActivityProposal $proposal): void
    {
        $proposal->update([
            'status' => ActivityProposalStatus::Rejected,
            'accepted_slot_id' => null,
            'ignored_at' => null,
        ]);
        if ($proposal->isHostKind() && $proposal->activity !== null) {
            $this->hostingModes->markRejectedProposal($proposal->activity);
        }

        $proposal->creator?->notify(new ProposalRejectedNotification($proposal->fresh(['activity', 'event', 'tag.translations'])));
    }

    /**
     * Hide a pending proposal from the organizer inbox without notifying the creator.
     */
    public function ignore(ActivityProposal $proposal): void
    {
        $proposal->update([
            'ignored_at' => now(),
        ]);
    }

    /**
     * Return an organizer-ignored proposal to the pending inbox.
     */
    public function unignore(ActivityProposal $proposal): void
    {
        $proposal->update([
            'ignored_at' => null,
        ]);
    }

    public function detachActivityFromSlot(Event $event, Slot $slot): bool
    {
        return $this->hostingModes->detachAcceptedSlot($event, $slot);
    }

    public function activityMatchesSlotForAccept(Activity $activity, Slot $slot): bool
    {
        return $this->participationConstraints->activityMatchesSlot($activity, $slot);
    }

    /**
     * Random preferred fitting slot, else random fitting free slot.
     */
    private function resolveSlotForAutoAccept(ActivityProposal $proposal, Event $event): ?Slot
    {
        $activity = $proposal->activity;

        $preferred = $proposal->proposedSlots()
            ->where('event_id', $event->id)
            ->whereNull('activity_id')
            ->with('activityTypes')
            ->get()
            ->filter(fn (Slot $s) => $s->fitsProposalActivity($activity))
            ->filter(fn (Slot $s) => $this->participationConstraints->activityMatchesSlot($activity, $s));

        if ($preferred->isNotEmpty()) {
            return $preferred->random();
        }

        $candidates = Slot::query()
            ->where('event_id', $event->id)
            ->whereNull('activity_id')
            ->with('activityTypes')
            ->get()
            ->filter(fn (Slot $s) => $s->fitsProposalActivity($activity))
            ->filter(fn (Slot $s) => $this->participationConstraints->activityMatchesSlot($activity, $s));

        if ($candidates->isEmpty()) {
            return null;
        }

        return $candidates->random();
    }

    private function resolvePlaceIdForNewProposalSlot(
        Event $event,
        Activity $activity,
        ?int $venuePlaceId,
        ?string $newRoomName,
    ): ?int {
        $venues = $this->slotForms->venuesForEventMassForm($event);
        if ($venues->isNotEmpty()) {
            $resolvedVenueId = ($venuePlaceId !== null && $venuePlaceId > 0) ? $venuePlaceId : null;
            $this->slotForms->assertVenuePresentWhenEventHasPlaces($event, $resolvedVenueId);

            return $this->slotForms->resolveSlotPlaceId($event, $resolvedVenueId, $newRoomName);
        }

        $event->loadMissing('places');
        $activityPlaceId = $activity->place_id;
        if ($activityPlaceId !== null) {
            $linked = $event->places->contains(fn ($place) => (int) $place->id === (int) $activityPlaceId);
            if ($linked) {
                return (int) $activityPlaceId;
            }
        }

        return null;
    }

    private function assertNewSlotTimesWithinEvent(Event $event, CarbonInterface $startUtc, CarbonInterface $endUtc): void
    {
        if ($endUtc->lt($startUtc)) {
            throw ValidationException::withMessages([
                'starts_at' => [__('ui.slots.ends_after_start')],
            ]);
        }

        $eventStart = $event->starts_at !== null ? $event->starts_at->copy()->utc() : null;
        $eventEnd = $event->ends_at ?? $event->starts_at;
        $eventEndUtc = $eventEnd !== null ? $eventEnd->copy()->utc() : null;

        if ($eventStart !== null && $startUtc->lt($eventStart)) {
            throw ValidationException::withMessages([
                'starts_at' => [__('ui.events.accept_proposal_slot_outside_event')],
            ]);
        }

        if ($eventEndUtc !== null && $endUtc->gt($eventEndUtc)) {
            throw ValidationException::withMessages([
                'starts_at' => [__('ui.events.accept_proposal_slot_outside_event')],
            ]);
        }
    }
}

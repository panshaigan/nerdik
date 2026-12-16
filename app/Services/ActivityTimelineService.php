<?php

namespace App\Services;

use App\Enums\ActivityTimelineEventType;
use App\Enums\ActivityTimelineSource;
use App\Enums\ParticipationMode;
use App\Models\Activity;
use App\Models\ActivityTimelineEvent;
use App\Models\Slot;
use App\Models\User;

final class ActivityTimelineService
{
    /**
     * @param  array<string, mixed>|null  $payload
     */
    public function record(
        Activity $activity,
        ActivityTimelineEventType $type,
        ActivityTimelineSource $source,
        ?User $actor = null,
        ?User $subject = null,
        ?array $payload = null,
    ): ActivityTimelineEvent {
        return ActivityTimelineEvent::query()->create([
            'activity_id' => $activity->id,
            'type' => $type,
            'source' => $source,
            'actor_user_id' => $actor?->id,
            'subject_user_id' => $subject?->id,
            'payload' => $payload,
            'created_at' => now(),
        ]);
    }

    public function sourceForActor(Activity $activity, ?User $actor, ?User $subject = null): ActivityTimelineSource
    {
        if ($actor === null) {
            return ActivityTimelineSource::System;
        }

        if ($actor->is_admin === true) {
            return ActivityTimelineSource::Admin;
        }

        if ($subject !== null && (int) $actor->id === (int) $subject->id) {
            return ActivityTimelineSource::Self;
        }

        if ((int) ($activity->created_by ?? 0) === (int) $actor->id) {
            return ActivityTimelineSource::Host;
        }

        $activity->loadMissing('slot.event');
        $event = $activity->slot?->event;
        if ($event !== null && $actor->canManageEvent($event)) {
            return ActivityTimelineSource::Organizer;
        }

        return ActivityTimelineSource::Host;
    }

    /**
     * @return array{
     *   participation_mode: string,
     *   min_participants: int|null,
     *   max_participants: int|null,
     *   duration_in_minutes: int|null,
     *   starts_at: string|null,
     *   ends_at: string|null
     * }
     */
    public function snapshotActivity(Activity $activity): array
    {
        $mode = $activity->participation_mode;
        $modeValue = $mode instanceof ParticipationMode ? $mode->value : (string) $mode;

        return [
            'participation_mode' => $modeValue,
            'min_participants' => $activity->min_participants !== null ? (int) $activity->min_participants : null,
            'max_participants' => $activity->max_participants !== null ? (int) $activity->max_participants : null,
            'duration_in_minutes' => $activity->duration_in_minutes !== null ? (int) $activity->duration_in_minutes : null,
            'starts_at' => $activity->starts_at?->toIso8601String(),
            'ends_at' => $activity->ends_at?->toIso8601String(),
        ];
    }

    /**
     * @return array{starts_at: string|null, ends_at: string|null}|null
     */
    public function snapshotSlot(?Slot $slot): ?array
    {
        if ($slot === null) {
            return null;
        }

        return [
            'starts_at' => $slot->starts_at?->toIso8601String(),
            'ends_at' => $slot->ends_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array{
     *   participation_mode: string,
     *   min_participants: int|null,
     *   max_participants: int|null,
     *   duration_in_minutes: int|null,
     *   starts_at: string|null,
     *   ends_at: string|null
     * }  $before
     * @param  array{starts_at: string|null, ends_at: string|null}|null  $slotBefore
     */
    public function recordEditDiffs(Activity $activity, array $before, ?array $slotBefore, User $actor): void
    {
        $source = $this->sourceForActor($activity, $actor);
        $activity->loadMissing('slot');
        $mode = $activity->participation_mode;
        $modeValue = $mode instanceof ParticipationMode ? $mode->value : (string) $mode;

        if ($before['participation_mode'] !== $modeValue) {
            $this->record(
                $activity,
                ActivityTimelineEventType::ParticipationModeChanged,
                $source,
                $actor,
                null,
                ['from' => $before['participation_mode'], 'to' => $modeValue],
            );
        }

        if ($before['min_participants'] !== ($activity->min_participants !== null ? (int) $activity->min_participants : null)
            || $before['max_participants'] !== ($activity->max_participants !== null ? (int) $activity->max_participants : null)) {
            $this->record(
                $activity,
                ActivityTimelineEventType::CapacityChanged,
                $source,
                $actor,
                null,
                [
                    'min_from' => $before['min_participants'],
                    'min_to' => $activity->min_participants !== null ? (int) $activity->min_participants : null,
                    'max_from' => $before['max_participants'],
                    'max_to' => $activity->max_participants !== null ? (int) $activity->max_participants : null,
                ],
            );
        }

        $durationTo = $activity->duration_in_minutes !== null ? (int) $activity->duration_in_minutes : null;
        if ($before['duration_in_minutes'] !== $durationTo) {
            $this->record(
                $activity,
                ActivityTimelineEventType::DurationChanged,
                $source,
                $actor,
                null,
                [
                    'from' => $before['duration_in_minutes'],
                    'to' => $durationTo,
                ],
            );
        }

        $afterActivitySchedule = [
            'starts_at' => $activity->starts_at?->toIso8601String(),
            'ends_at' => $activity->ends_at?->toIso8601String(),
        ];
        $slotAfter = $this->snapshotSlot($activity->slot);
        $activityScheduleChanged = $before['starts_at'] !== $afterActivitySchedule['starts_at']
            || $before['ends_at'] !== $afterActivitySchedule['ends_at'];
        $slotScheduleChanged = $slotBefore !== null
            && $slotAfter !== null
            && ($slotBefore['starts_at'] !== $slotAfter['starts_at']
                || $slotBefore['ends_at'] !== $slotAfter['ends_at']);

        if ($activityScheduleChanged || $slotScheduleChanged) {
            $this->record(
                $activity,
                ActivityTimelineEventType::ScheduleChanged,
                $source,
                $actor,
                null,
                [
                    'activity_from' => ['starts_at' => $before['starts_at'], 'ends_at' => $before['ends_at']],
                    'activity_to' => $afterActivitySchedule,
                    'slot_from' => $slotBefore,
                    'slot_to' => $slotAfter,
                ],
            );
        }
    }
}

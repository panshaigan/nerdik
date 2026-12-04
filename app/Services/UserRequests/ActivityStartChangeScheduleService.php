<?php

declare(strict_types=1);

namespace App\Services\UserRequests;

use App\Models\Activity;
use App\Models\Event;
use App\Models\User;
use App\Models\UserRequest;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

class ActivityStartChangeScheduleService
{
    /**
     * @return int Minutes from the requested start to the slot end (unchanged on accept).
     */
    public function resultingDurationMinutes(Activity $activity, CarbonInterface $requestedStartUtc): int
    {
        $activity->loadMissing('slot');
        $slotEndsAt = $activity->slot?->ends_at;
        if ($slotEndsAt === null) {
            return 0;
        }

        $start = Carbon::parse($requestedStartUtc)->utc();
        $end = $slotEndsAt->copy()->utc();

        if ($end->lte($start)) {
            return 0;
        }

        return (int) $start->diffInMinutes($end);
    }

    public function assertEligible(User $requester, Activity $activity, CarbonInterface $requestedStartUtc): void
    {
        if ((int) ($activity->created_by ?? 0) !== (int) $requester->id && $requester->is_admin !== true) {
            throw ValidationException::withMessages([
                'requester' => [__('ui.user_requests.activity_start_change_host_only')],
            ]);
        }

        if ((int) $activity->hosting_mode !== Activity::HOSTING_MODE_SCHEDULED_ON_EVENT) {
            throw ValidationException::withMessages([
                'subject' => [__('ui.user_requests.activity_start_change_not_scheduled')],
            ]);
        }

        if ($activity->isCancelled()) {
            throw ValidationException::withMessages([
                'subject' => [__('ui.activities.signup_blocked_not_joinable_mode')],
            ]);
        }

        $activity->loadMissing('slot.event');
        $slot = $activity->slot;
        $event = $slot?->event;

        if ($slot === null || $slot->starts_at === null || $slot->ends_at === null) {
            throw ValidationException::withMessages([
                'subject' => [__('ui.user_requests.activity_start_change_slot_incomplete')],
            ]);
        }

        if ($event instanceof Event && $requester->canManageEvent($event)) {
            throw ValidationException::withMessages([
                'requester' => [__('ui.user_requests.activity_start_change_already_organizer')],
            ]);
        }

        $requested = Carbon::parse($requestedStartUtc)->utc();
        $currentStart = $slot->starts_at->copy()->utc();
        $slotEnd = $slot->ends_at->copy()->utc();

        if ($requested->lte(now('UTC'))) {
            throw ValidationException::withMessages([
                'starts_at' => [__('ui.user_requests.activity_start_change_must_be_future')],
            ]);
        }

        if ($requested->equalTo($currentStart)) {
            throw ValidationException::withMessages([
                'starts_at' => [__('ui.user_requests.activity_start_change_must_differ')],
            ]);
        }

        if ($requested->gte($slotEnd)) {
            throw ValidationException::withMessages([
                'starts_at' => [__('ui.user_requests.activity_start_change_before_slot_end')],
            ]);
        }

        $requestedLocal = $requested->copy()->timezone(display_timezone());
        $currentStartLocal = $currentStart->copy()->timezone(display_timezone());
        if (! $requestedLocal->isSameDay($currentStartLocal)) {
            throw ValidationException::withMessages([
                'starts_at' => [__('ui.user_requests.activity_start_change_same_day')],
            ]);
        }

        if ($event instanceof Event && $event->starts_at !== null) {
            $eventStart = $event->starts_at->copy()->utc();
            if ($requested->lt($eventStart)) {
                throw ValidationException::withMessages([
                    'starts_at' => [__('ui.user_requests.activity_start_change_before_event_start')],
                ]);
            }
        }

        $minutes = $this->resultingDurationMinutes($activity, $requested);
        if ($minutes <= 0) {
            throw ValidationException::withMessages([
                'starts_at' => [__('ui.user_requests.activity_start_change_before_slot_end')],
            ]);
        }
    }

    public function apply(Activity $activity, CarbonInterface $requestedStartUtc): void
    {
        $durationMinutes = $this->resultingDurationMinutes($activity, $requestedStartUtc);
        $slot = $activity->slot;
        if ($slot === null) {
            throw ValidationException::withMessages([
                'request' => [__('ui.user_requests.activity_start_change_slot_incomplete')],
            ]);
        }

        $slot->starts_at = Carbon::parse($requestedStartUtc)->toDateTimeString();
        $slot->save();

        $activity->update([
            'duration_in_minutes' => $durationMinutes,
        ]);
    }

    public function requestedStartFromPayload(UserRequest $request): ?Carbon
    {
        /** @var array<string, mixed>|null $payload */
        $payload = $request->payload;
        $raw = is_array($payload) ? ($payload['starts_at'] ?? null) : null;
        if (! is_string($raw) || $raw === '') {
            return null;
        }

        try {
            return Carbon::parse($raw)->utc();
        } catch (\Throwable) {
            return null;
        }
    }
}

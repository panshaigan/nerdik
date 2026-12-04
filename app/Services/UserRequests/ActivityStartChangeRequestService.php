<?php

declare(strict_types=1);

namespace App\Services\UserRequests;

use App\Enums\UserRequestType;
use App\Models\Activity;
use App\Models\Event;
use App\Models\User;
use App\Models\UserRequest;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

class ActivityStartChangeRequestService
{
    public function __construct(
        private readonly UserRequestService $requests,
        private readonly ActivityStartChangeScheduleService $schedule,
    ) {}

    public function send(
        User $requester,
        Activity $activity,
        string $requestedStartsAtLocal,
        ?string $message = null,
    ): UserRequest {
        $requestedUtc = $this->parseAndAssertEligible($requester, $activity, $requestedStartsAtLocal);
        $activity->loadMissing('slot.event');
        $event = $activity->slot?->event;
        if (! $event instanceof Event) {
            throw ValidationException::withMessages([
                'subject' => [__('ui.user_requests.invalid_subject')],
            ]);
        }

        $owner = $event->creator ?? User::query()->find($event->created_by);
        if (! $owner instanceof User) {
            throw ValidationException::withMessages([
                'recipient' => [__('ui.user_requests.recipient_required')],
            ]);
        }

        return $this->requests->send(
            UserRequestType::ActivityStartChange,
            $requester,
            $owner,
            $activity,
            $message,
            [
                'starts_at' => $requestedUtc->toIso8601String(),
            ],
        );
    }

    public function parseAndAssertEligible(User $requester, Activity $activity, string $requestedStartsAtLocal): Carbon
    {
        $requestedUtc = parse_datetime_to_utc($requestedStartsAtLocal);
        if ($requestedUtc === null) {
            throw ValidationException::withMessages([
                'starts_at' => [__('validation.date', ['attribute' => 'starts_at'])],
            ]);
        }

        $this->schedule->assertEligible($requester, $activity, $requestedUtc);

        return $requestedUtc;
    }

    /**
     * @return int Minutes from the requested start to the slot end (unchanged on accept).
     */
    public function resultingDurationMinutes(Activity $activity, CarbonInterface $requestedStartUtc): int
    {
        return $this->schedule->resultingDurationMinutes($activity, $requestedStartUtc);
    }

    public function requestedStartFromPayload(UserRequest $request): ?Carbon
    {
        return $this->schedule->requestedStartFromPayload($request);
    }
}

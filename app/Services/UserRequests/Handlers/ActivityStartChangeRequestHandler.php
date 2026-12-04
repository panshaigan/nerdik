<?php

declare(strict_types=1);

namespace App\Services\UserRequests\Handlers;

use App\Contracts\UserRequests\UserRequestHandler;
use App\Enums\UserRequestResolutionOutcome;
use App\Enums\UserRequestType;
use App\Models\Activity;
use App\Models\Event;
use App\Models\User;
use App\Models\UserRequest;
use App\Services\UserRequests\ActivityStartChangeScheduleService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class ActivityStartChangeRequestHandler implements UserRequestHandler
{
    public function __construct(
        private readonly ActivityStartChangeScheduleService $schedule,
    ) {}

    public function type(): UserRequestType
    {
        return UserRequestType::ActivityStartChange;
    }

    public function assertCanSend(User $requester, ?User $recipient, ?Model $subject): void
    {
        if (! $subject instanceof Activity) {
            throw ValidationException::withMessages([
                'subject' => [__('ui.user_requests.invalid_subject')],
            ]);
        }

        if ($recipient === null) {
            throw ValidationException::withMessages([
                'recipient' => [__('ui.user_requests.recipient_required')],
            ]);
        }

        $subject->loadMissing('slot.event');
        $event = $subject->slot?->event;
        if (! $event instanceof Event) {
            throw ValidationException::withMessages([
                'subject' => [__('ui.user_requests.invalid_subject')],
            ]);
        }

        if ((int) $recipient->id !== (int) $event->created_by) {
            throw ValidationException::withMessages([
                'recipient' => [__('ui.user_requests.activity_start_change_invalid_recipient')],
            ]);
        }

        if ($subject->slot?->starts_at === null || $subject->slot?->ends_at === null) {
            throw ValidationException::withMessages([
                'subject' => [__('ui.user_requests.activity_start_change_slot_incomplete')],
            ]);
        }

        if ((int) ($subject->created_by ?? 0) !== (int) $requester->id && $requester->is_admin !== true) {
            throw ValidationException::withMessages([
                'requester' => [__('ui.user_requests.activity_start_change_host_only')],
            ]);
        }

        if ((int) $subject->hosting_mode !== Activity::HOSTING_MODE_SCHEDULED_ON_EVENT) {
            throw ValidationException::withMessages([
                'subject' => [__('ui.user_requests.activity_start_change_not_scheduled')],
            ]);
        }

        if ($subject->isCancelled()) {
            throw ValidationException::withMessages([
                'subject' => [__('ui.activities.signup_blocked_not_joinable_mode')],
            ]);
        }

        if ($requester->canManageEvent($event)) {
            throw ValidationException::withMessages([
                'requester' => [__('ui.user_requests.activity_start_change_already_organizer')],
            ]);
        }
    }

    public function assertCanRespond(UserRequest $request, User $actor): void
    {
        $activity = $request->subject;
        if (! $activity instanceof Activity) {
            throw ValidationException::withMessages([
                'request' => [__('ui.user_requests.invalid_request')],
            ]);
        }

        $activity->loadMissing('slot.event');
        $event = $activity->slot?->event;
        if (! $event instanceof Event || ! $event->isMaintainedBy($actor)) {
            throw ValidationException::withMessages([
                'request' => [__('ui.user_requests.respond_unauthorized')],
            ]);
        }
    }

    public function apply(UserRequest $request): ?UserRequestResolutionOutcome
    {
        $activity = $request->subject;
        if (! $activity instanceof Activity) {
            throw ValidationException::withMessages([
                'request' => [__('ui.user_requests.invalid_request')],
            ]);
        }

        $requestedStart = $this->schedule->requestedStartFromPayload($request);
        if ($requestedStart === null) {
            throw ValidationException::withMessages([
                'request' => [__('ui.user_requests.activity_start_change_invalid_payload')],
            ]);
        }

        $activity = $activity->fresh(['slot.event']);
        $requester = $request->requester;
        if ($requester === null) {
            throw ValidationException::withMessages([
                'request' => [__('ui.user_requests.invalid_request')],
            ]);
        }

        $this->schedule->assertEligible($requester, $activity, $requestedStart);
        $this->schedule->apply($activity, $requestedStart);

        return null;
    }
}

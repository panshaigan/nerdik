<?php

declare(strict_types=1);

namespace App\Services\UserRequests;

use App\Enums\UserRequestType;
use App\Models\Activity;
use App\Models\Group;
use App\Models\Organization;
use App\Models\UserRequest;

class UserRequestSubjectLabelResolver
{
    public function __construct(
        private readonly ActivityStartChangeScheduleService $startChangeSchedule,
    ) {}

    public function resolve(UserRequest $request): string
    {
        $subject = $request->subject;

        return match ($request->type) {
            UserRequestType::OrganizationInvite,
            UserRequestType::OrganizationJoinRequest => $subject instanceof Organization
                ? $subject->name
                : __('ui.common.unknown_user'),
            UserRequestType::ActivityInvite => $subject instanceof Activity
                ? $subject->name
                : __('ui.common.unknown_user'),
            UserRequestType::ActivityStartChange => $this->activityStartChangeSubjectLabel($request, $subject),
            UserRequestType::GroupInvite => $subject instanceof Group
                ? $subject->name
                : __('ui.common.unknown_user'),
            UserRequestType::EventOrganizerFlag => __('ui.user_requests.organizer_flag_subject'),
            UserRequestType::PageAlias => $this->pageAliasSubjectLabel($request),
        };
    }

    private function activityStartChangeSubjectLabel(UserRequest $request, mixed $subject): string
    {
        if (! $subject instanceof Activity) {
            return __('ui.common.unknown_user');
        }

        $requestedStart = $this->startChangeSchedule->requestedStartFromPayload($request);
        if ($requestedStart === null) {
            return $subject->name;
        }

        $subject->loadMissing('slot');
        $minutes = $this->startChangeSchedule->resultingDurationMinutes($subject, $requestedStart);

        return __('ui.user_requests.activity_start_change_subject', [
            'activity' => $subject->name,
            'time' => format_in_user_tz($requestedStart, datetime_local_input_format()),
            'duration' => $this->formatDurationMinutes($minutes),
        ]);
    }

    private function formatDurationMinutes(int $minutes): string
    {
        if ($minutes <= 0) {
            return '0min';
        }

        $hours = intdiv($minutes, 60);
        $remainder = $minutes % 60;

        return match (true) {
            $hours > 0 && $remainder > 0 => "{$hours}h {$remainder}min",
            $hours > 0 => "{$hours}h",
            default => "{$remainder}min",
        };
    }

    private function pageAliasSubjectLabel(UserRequest $request): string
    {
        /** @var array<string, mixed>|null $payload */
        $payload = $request->payload;
        $alias = is_array($payload) ? ($payload['alias'] ?? null) : null;
        $targetPath = is_array($payload) ? ($payload['target_path'] ?? null) : null;

        if (! is_string($alias) || $alias === '' || ! is_string($targetPath) || $targetPath === '') {
            return __('ui.page_aliases.unknown_subject');
        }

        return __('ui.page_aliases.request_subject', [
            'alias' => $alias,
            'target' => $targetPath,
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Support\Activities;

use App\Enums\ActivityTimelineEventType;
use App\Enums\ActivityTimelineSource;
use App\Enums\LotteryDrawTrigger;
use App\Enums\ParticipationMode;
use App\Models\ActivityTimelineEvent;
use Carbon\Carbon;
use Carbon\CarbonInterface;

final class ActivityTimelineEntryPresenter
{
    public function present(ActivityTimelineEvent $event): ActivityTimelineRowData
    {
        $createdAt = $event->created_at;
        $payload = $event->payload ?? [];

        return new ActivityTimelineRowData(
            icon: $this->iconFor($event),
            timeAgo: $createdAt instanceof CarbonInterface
                ? $createdAt->diffForHumans()
                : '',
            participationModeTo: $event->type === ActivityTimelineEventType::ParticipationModeChanged
                ? $this->participationModeLabel((string) ($payload['to'] ?? ''))
                : null,
            capacitySummary: $event->type === ActivityTimelineEventType::CapacityChanged
                ? $this->capacitySummary($payload)
                : null,
            durationLabel: $event->type === ActivityTimelineEventType::DurationChanged
                ? format_activity_duration_compact(
                    isset($payload['to']) ? (int) $payload['to'] : null
                )
                : null,
            scheduleSummary: $event->type === ActivityTimelineEventType::ScheduleChanged
                ? $this->scheduleSummary($payload)
                : null,
            lotteryTrigger: $event->type === ActivityTimelineEventType::LotteryDrawn
                ? $this->lotteryTriggerLabel((string) ($payload['trigger'] ?? ''))
                : null,
            lateMinutes: $event->type === ActivityTimelineEventType::LateSet
                ? (int) ($payload['minutes'] ?? 0)
                : null,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function capacitySummary(array $payload): string
    {
        $minTo = array_key_exists('min_to', $payload) ? $payload['min_to'] : null;
        $maxTo = array_key_exists('max_to', $payload) ? $payload['max_to'] : null;

        if ($minTo === null && $maxTo === null) {
            return __('ui.activities.timeline.capacity_unlimited');
        }

        if ($minTo !== null && $maxTo !== null) {
            return __('ui.activities.timeline.capacity_min_max', [
                'min' => (int) $minTo,
                'max' => (int) $maxTo,
            ]);
        }

        if ($maxTo !== null) {
            return __('ui.activities.timeline.capacity_max', ['max' => (int) $maxTo]);
        }

        return __('ui.activities.timeline.capacity_min', ['min' => (int) $minTo]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function scheduleSummary(array $payload): ?string
    {
        $slotTo = is_array($payload['slot_to'] ?? null) ? $payload['slot_to'] : null;
        $activityTo = is_array($payload['activity_to'] ?? null) ? $payload['activity_to'] : null;

        $startsAt = $slotTo['starts_at'] ?? $activityTo['starts_at'] ?? null;
        if (! is_string($startsAt) || $startsAt === '') {
            return null;
        }

        $parsed = Carbon::parse($startsAt);

        return format_in_user_tz($parsed);
    }

    private function participationModeLabel(string $value): string
    {
        $mode = ParticipationMode::tryFrom($value);

        return $mode?->label() ?? $value;
    }

    private function lotteryTriggerLabel(string $value): string
    {
        $trigger = LotteryDrawTrigger::tryFrom($value);

        return match ($trigger) {
            LotteryDrawTrigger::Final => __('ui.activities.timeline.lottery_trigger_final'),
            LotteryDrawTrigger::EnrollmentWindowEnd => __('ui.activities.timeline.lottery_trigger_window'),
            default => __('ui.activities.timeline.lottery_trigger_unknown'),
        };
    }

    private function iconFor(ActivityTimelineEvent $event): string
    {
        return match ($event->type) {
            ActivityTimelineEventType::Joined => 'o-user-plus',
            ActivityTimelineEventType::Left => 'o-user-minus',
            ActivityTimelineEventType::WaitlistJoined,
            ActivityTimelineEventType::WaitlistLeft,
            ActivityTimelineEventType::WaitlistApproved,
            ActivityTimelineEventType::MovedToWaitlist => 'o-queue-list',
            ActivityTimelineEventType::WaitlistPromoted => $event->source === ActivityTimelineSource::Lottery
                ? 'o-sparkles'
                : 'o-arrow-trending-up',
            ActivityTimelineEventType::HostRemoved => 'o-user-minus',
            ActivityTimelineEventType::MarkedAbsent,
            ActivityTimelineEventType::UnmarkedAbsent => 'o-eye-slash',
            ActivityTimelineEventType::LateSet,
            ActivityTimelineEventType::LateCleared => 'o-clock',
            ActivityTimelineEventType::Cancelled => 'o-no-symbol',
            ActivityTimelineEventType::Reopened => 'o-arrow-path',
            ActivityTimelineEventType::LotteryDrawn => 'o-sparkles',
            ActivityTimelineEventType::ParticipationModeChanged,
            ActivityTimelineEventType::CapacityChanged,
            ActivityTimelineEventType::DurationChanged,
            ActivityTimelineEventType::ScheduleChanged => 'o-cog-6-tooth',
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Support\Activities;

final class ActivityTimelineRowData
{
    public function __construct(
        public readonly string $icon,
        public readonly string $timeAgo,
        public readonly ?string $participationModeTo = null,
        public readonly ?string $capacitySummary = null,
        public readonly ?string $durationLabel = null,
        public readonly ?string $scheduleSummary = null,
        public readonly ?string $lotteryTrigger = null,
        public readonly ?int $lateMinutes = null,
    ) {}
}

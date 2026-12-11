<?php

declare(strict_types=1);

namespace App\Support\Ui;

use App\Domain\ActivityBadges\ActivityBadgeItem;
use App\View\Components\Cards\ListingCard;

/**
 * Optional presentation overrides for {@see ListingCard}.
 */
final readonly class ListingCardOverrides
{
    /**
     * @param  array<int, ActivityBadgeItem>|null  $badgeItems
     */
    public function __construct(
        public ?string $timeSummary = null,
        public string $timeIcon = 'o-calendar',
        public string $timeSrLabelKey = 'ui.browse.date_label',
        public ?string $locationSummary = null,
        public bool $locationPlainText = false,
        public bool $hideParentEvent = false,
        public ?string $addInterestWireMethod = null,
        public ?string $removeInterestWireMethod = null,
        public ?string $dataUiPrefix = null,
        public ?string $previewDataUi = null,
        public ?string $previewLoadingDataUi = null,
        public bool $useEventPlanAlpinePreview = false,
        public bool $planSortable = false,
        public bool $mutedWhenCancelled = false,
        public ?array $badgeItems = null,
        public ?string $badgeGroupDataUi = null,
        public ?string $hostBadgeDataUi = null,
        public ?string $hostContactWireKey = null,
    ) {}
}

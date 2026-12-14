<?php

declare(strict_types=1);

namespace App\Support\Ui;

use App\Domain\ActivityBadges\ActivityBadgeItem;
use App\Models\Organization;
use App\Models\User;

final readonly class BrowseListingCardViewData
{
    /**
     * @param  array<int, ActivityBadgeItem>  $badgeItems
     */
    public function __construct(
        public string $kind,
        public int $id,
        public string $name,
        public ListingCardPicture $coverPicture,
        public string $detailsUrl,
        public string $editUrl,
        public bool $canEdit,
        public bool $isInterested,
        public int $interestedPeopleCount,
        public string $interestWireMethod,
        public string $timeSummary,
        public string $locationSummary,
        public string $kindCornerLabel,
        public ?User $hostUser,
        public ?Organization $hostOrganization,
        public ?string $parentEventName,
        public ?string $parentEventUrl,
        public bool $showParticipants,
        public int $participantsFilled,
        public ?int $participantsMax,
        public int $waitlistCount,
        public int $discussionPostCount,
        public array $badgeItems,
        public string $cardModifierClass,
        public string $dataUiPrefix,
        public string $badgeGroupDataUi,
        public string $editTitle,
        public string $openAriaLabel,
        public string $openDetailsAriaLabel,
        public string $previewWireMethod,
        public bool $showDetailsLink,
        public ?int $confirmedActivitiesCount = null,
        public bool $hasActiveEnrollmentWindow = false,
        public ?string $seriesName = null,
        public ?string $seriesUrl = null,
        /** @var list<array{url: string, label: string}> */
        public array $locationPlaces = [],
    ) {}
}

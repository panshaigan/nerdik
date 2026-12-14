<?php

declare(strict_types=1);

namespace App\View\Components\Cards;

use App\Models\Activity;
use App\Models\Event;
use App\Support\Ui\BrowseListingCardPresenter;
use App\Support\Ui\BrowseListingCardViewData;
use App\Support\Ui\ListingCardOverrides;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class ListingCard extends Component
{
    public BrowseListingCardViewData $viewData;

    /**
     * @param  list<int>  $interestedIds
     */
    public function __construct(
        public Activity|Event $listing,
        public array $interestedIds = [],
        public ?string $returnUrl = null,
        public ?bool $publiclyShowable = null,
        public ?int $confirmedActivitiesCount = null,
        public string $imageLoading = 'lazy',
        public ?string $imageFetchPriority = null,
        public bool $isPast = false,
        public int $discussionPostCount = 0,
        public ?ListingCardOverrides $overrides = null,
    ) {
        $presenter = app(BrowseListingCardPresenter::class);
        $viewData = $listing instanceof Event
            ? $presenter->fromEvent($listing, $interestedIds, $returnUrl, $confirmedActivitiesCount, $this->discussionPostCount)
            : $presenter->fromActivity($listing, $interestedIds, $returnUrl, $publiclyShowable, $this->discussionPostCount);

        $this->viewData = $this->overrides !== null
            ? $this->applyOverrides($viewData, $this->overrides)
            : $viewData;
    }

    private function applyOverrides(BrowseListingCardViewData $data, ListingCardOverrides $overrides): BrowseListingCardViewData
    {
        return new BrowseListingCardViewData(
            kind: $data->kind,
            id: $data->id,
            name: $data->name,
            coverPicture: $data->coverPicture,
            detailsUrl: $data->detailsUrl,
            editUrl: $data->editUrl,
            canEdit: $data->canEdit,
            isInterested: $data->isInterested,
            interestedPeopleCount: $data->interestedPeopleCount,
            interestWireMethod: $data->interestWireMethod,
            timeSummary: $overrides->timeSummary ?? $data->timeSummary,
            locationSummary: $overrides->locationSummary ?? $data->locationSummary,
            kindCornerLabel: $data->kindCornerLabel,
            hostUser: $data->hostUser,
            hostOrganization: $data->hostOrganization,
            parentEventName: $overrides->hideParentEvent ? null : $data->parentEventName,
            parentEventUrl: $overrides->hideParentEvent ? null : $data->parentEventUrl,
            showParticipants: $data->showParticipants,
            participantsFilled: $data->participantsFilled,
            participantsMax: $data->participantsMax,
            waitlistCount: $data->waitlistCount,
            discussionPostCount: $data->discussionPostCount,
            badgeItems: $overrides->badgeItems ?? $data->badgeItems,
            cardModifierClass: $data->cardModifierClass,
            dataUiPrefix: $overrides->dataUiPrefix ?? $data->dataUiPrefix,
            badgeGroupDataUi: $overrides->badgeGroupDataUi ?? $data->badgeGroupDataUi,
            editTitle: $data->editTitle,
            openAriaLabel: $data->openAriaLabel,
            openDetailsAriaLabel: $data->openDetailsAriaLabel,
            previewWireMethod: $data->previewWireMethod,
            showDetailsLink: $data->showDetailsLink,
            confirmedActivitiesCount: $data->confirmedActivitiesCount,
            hasActiveEnrollmentWindow: $data->hasActiveEnrollmentWindow,
            seriesName: $data->seriesName,
            seriesUrl: $data->seriesUrl,
            locationPlaces: $overrides->locationPlainText ? [] : $data->locationPlaces,
        );
    }

    #[\Override]
    public function render(): View|Closure|string
    {
        return view('components.cards.listing-card');
    }
}

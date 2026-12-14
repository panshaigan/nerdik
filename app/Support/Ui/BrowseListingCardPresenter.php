<?php

declare(strict_types=1);

namespace App\Support\Ui;

use App\Domain\ActivityBadges\ActivityBadgeGroupBuilder;
use App\Domain\ActivityBadges\ActivityBadgeGroupConfig;
use App\Domain\ActivityBadges\ActivityBadgeItem;
use App\Models\Activity;
use App\Models\Event;
use App\Services\EventShowReadCache;
use App\Support\Browse\BrowseSearchUrl;

final class BrowseListingCardPresenter
{
    public function __construct(
        private ActivityBadgeGroupBuilder $badgeGroupBuilder,
        private ActivityListingImageResolver $activityListingImageResolver,
        private EventListingImageResolver $eventListingImageResolver,
        private EventShowReadCache $eventShowReadCache,
        private ActivityParticipantsCounter $participantsCounter,
    ) {}

    /**
     * @param  list<int>  $interestedIds
     */
    public function fromActivity(
        Activity $activity,
        array $interestedIds,
        ?string $returnUrl = null,
        ?bool $showDetailsLink = null,
        int $discussionPostCount = 0,
    ): BrowseListingCardViewData {
        $return = safe_return_url($returnUrl) ?? browsing_return_url();
        $currentUser = auth()->user();
        $canEdit = $currentUser !== null && $currentUser->canModifyEntity($activity);
        $parentEvent = (int) ($activity->hosting_mode ?? 0) === Activity::HOSTING_MODE_SCHEDULED_ON_EVENT
            ? $activity->slot?->event
            : null;
        $participantsFilled = isset($activity->participants_count)
            ? (int) $activity->participants_count
            : (int) $activity->participants()->where('is_absent', false)->count();
        $participantsMax = $activity->max_participants !== null ? (int) $activity->max_participants : null;
        $showParticipants = $this->participantsCounter->shouldShow($participantsMax, $participantsFilled);
        $waitlistCount = isset($activity->waitlist_count)
            ? (int) $activity->waitlist_count
            : (int) $activity->waitlist()->count();
        $timeSourceStartsAt = $activity->slot?->starts_at ?? $activity->starts_at;
        $timeSourceEndsAt = $activity->slot?->ends_at ?? $activity->ends_at;
        $place = $activity->slot?->place ?? $activity->place;
        $place?->loadMissing(['city.translations', 'parent']);
        $activity->loadMissing('activitySeries');
        $series = $activity->activitySeries;
        $interestedPeopleCount = isset($activity->interested_users_count)
            ? (int) $activity->interested_users_count
            : (int) $activity->interestedUsers()->count();

        return new BrowseListingCardViewData(
            kind: 'activity',
            id: (int) $activity->id,
            name: (string) $activity->name,
            coverPicture: $this->activityListingImageResolver->resolve($activity),
            detailsUrl: route('activities.show', $activity),
            editUrl: url_with_return(route('activities.edit', $activity), $return),
            canEdit: $canEdit,
            isInterested: in_array((int) $activity->id, $interestedIds, true),
            interestedPeopleCount: $interestedPeopleCount,
            interestWireMethod: 'toggleActivityInterest',
            timeSummary: format_date_range_compact($timeSourceStartsAt, $timeSourceEndsAt),
            locationSummary: $place?->compactVenueSummary() ?? '',
            kindCornerLabel: '',
            hostUser: $activity->creator,
            hostOrganization: $activity->organization,
            parentEventName: $parentEvent !== null ? (string) $parentEvent->name : null,
            parentEventUrl: $parentEvent !== null ? route('events.show', $parentEvent) : null,
            showParticipants: $showParticipants,
            participantsFilled: $participantsFilled,
            participantsMax: $participantsMax,
            waitlistCount: $waitlistCount,
            discussionPostCount: $discussionPostCount,
            badgeItems: $this->badgeGroupBuilder->build(
                $activity,
                ActivityBadgeGroupConfig::browseCard(),
            ),
            cardModifierClass: 'ui-card-activity',
            dataUiPrefix: 'activity-card',
            badgeGroupDataUi: 'activity-card-badge-group',
            editTitle: __('ui.activities.edit_activity'),
            openAriaLabel: __('Open activity').': '.$activity->name,
            openDetailsAriaLabel: __('ui.activities.show_details').': '.$activity->name,
            previewWireMethod: 'openListingActivityPreview',
            showDetailsLink: $showDetailsLink ?? $activity->isPubliclyShowable(),
            confirmedActivitiesCount: null,
            seriesName: $series !== null ? (string) $series->name : null,
            seriesUrl: $series !== null ? route('activity-series.show', $series) : null,
            locationPlaces: BrowseSearchUrl::placeLinks($place),
        );
    }

    /**
     * @param  list<int>  $interestedIds
     */
    public function fromEvent(
        Event $event,
        array $interestedIds,
        ?string $returnUrl = null,
        ?int $confirmedActivitiesCount = null,
        int $discussionPostCount = 0,
    ): BrowseListingCardViewData {
        $return = safe_return_url($returnUrl) ?? browsing_return_url();
        $currentUser = auth()->user();
        $canEdit = $currentUser !== null && $currentUser->canModifyEntity($event);
        if ($confirmedActivitiesCount === null) {
            [$confirmedActivitiesCount] = $this->eventShowReadCache->programmeStats((int) $event->id);
        }
        $event->loadMissing(['enrollmentWindows', 'eventSeries']);
        $now = now();
        $hasActiveEnrollmentWindow = $event->enrollmentWindows->contains(function ($window) use ($now): bool {
            return $window->starts_at !== null
                && $window->ends_at !== null
                && $now->between($window->starts_at, $window->ends_at);
        });
        $series = $event->eventSeries;
        $interestedPeopleCount = isset($event->interested_users_count)
            ? (int) $event->interested_users_count
            : (int) $event->interestedUsers()->count();

        return new BrowseListingCardViewData(
            kind: 'event',
            id: (int) $event->id,
            name: (string) $event->name,
            coverPicture: $this->eventListingImageResolver->resolve($event),
            detailsUrl: route('events.show', $event),
            editUrl: url_with_return(route('events.edit', $event), $return),
            canEdit: $canEdit,
            isInterested: in_array((int) $event->id, $interestedIds, true),
            interestedPeopleCount: $interestedPeopleCount,
            interestWireMethod: 'toggleEventInterest',
            timeSummary: format_date_range_compact($event->starts_at, $event->ends_at),
            locationSummary: $this->eventLocationSummary($event),
            kindCornerLabel: __('ui.browse.listing_kind_event'),
            hostUser: $event->creator,
            hostOrganization: $event->organization,
            parentEventName: null,
            parentEventUrl: null,
            showParticipants: false,
            participantsFilled: 0,
            participantsMax: null,
            waitlistCount: 0,
            discussionPostCount: $discussionPostCount,
            badgeItems: $this->eventSlotTypeBadgeItems($event),
            cardModifierClass: 'ui-card-event',
            dataUiPrefix: 'event-card',
            badgeGroupDataUi: 'event-card-slot-type-badges',
            editTitle: __('ui.events.edit_event'),
            openAriaLabel: __('Open event').': '.$event->name,
            openDetailsAriaLabel: __('ui.events.show_details').': '.$event->name,
            previewWireMethod: 'openListingEventPreview',
            showDetailsLink: true,
            confirmedActivitiesCount: $confirmedActivitiesCount,
            hasActiveEnrollmentWindow: $hasActiveEnrollmentWindow,
            seriesName: $series !== null ? (string) $series->name : null,
            seriesUrl: $series !== null ? route('event-series.show', $series) : null,
            locationPlaces: BrowseSearchUrl::eventPlaceLinks($event),
        );
    }

    private function eventLocationSummary(Event $event): string
    {
        $venueSummary = $event->compactPlaceSummary();
        if ($venueSummary !== '') {
            return $venueSummary;
        }

        $locale = app()->getLocale();
        $locationLabels = [];
        foreach ($event->places as $place) {
            $city = $place->city?->name($locale);
            $country = $place->country?->name($locale);
            $c = $city ? trim($city) : null;
            $co = $country ? trim($country) : null;
            if ($c !== null && $co !== null && mb_strtolower($c) === mb_strtolower($co)) {
                $label = $c;
            } else {
                $label = implode(', ', array_filter([$c, $co]));
            }
            if ($label !== '') {
                $locationLabels[mb_strtolower($label)] = $label;
            }
        }

        return implode(' · ', array_values($locationLabels));
    }

    /**
     * @return array<int, ActivityBadgeItem>
     */
    private function eventSlotTypeBadgeItems(Event $event): array
    {
        $slotTypeLabels = collect($event->slots ?? [])
            ->flatMap(function ($slot) {
                $activityTypeFromActivity = $slot->activity?->activityType?->slug
                    ? [__('ui.activities.types.'.$slot->activity->activityType->slug)]
                    : [];

                $allowedTypesFromSlot = collect($slot->activityTypes ?? [])
                    ->map(fn ($row) => $row->slug ? __('ui.activities.types.'.$row->slug) : null)
                    ->filter()
                    ->values()
                    ->all();

                return array_merge($activityTypeFromActivity, $allowedTypesFromSlot);
            })
            ->filter()
            ->unique()
            ->values();

        if ($slotTypeLabels->isEmpty()) {
            return [];
        }

        return $this->badgeGroupBuilder->buildActivityTypeChips($slotTypeLabels);
    }
}

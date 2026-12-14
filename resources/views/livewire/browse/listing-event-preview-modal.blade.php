<div data-ui="listing-event-preview-modal">
    @include('livewire.partials.listing-event-preview-modal', [
        'previewEvent' => $previewEvent ?? null,
        'previewEventBadgeItems' => $previewEventBadgeItems ?? [],
        'previewEventTimeSummary' => $previewEventTimeSummary ?? '',
        'previewEventLocationSummary' => $previewEventLocationSummary ?? '',
        'previewEventLocationPlaces' => $previewEventLocationPlaces ?? [],
        'previewEventCoverPicture' => $previewEventCoverPicture ?? \App\Support\Ui\ListingCardPicture::empty(),
        'previewEventCanProposeActivity' => $previewEventCanProposeActivity ?? false,
        'previewEventProposalTypesPhrase' => $previewEventProposalTypesPhrase ?? (string) __('ui.activities.propose_noun_fallback'),
    ])

    <livewire:activity-proposals.create-player-proposal-form wire:key="listing-player-proposal-form" />
</div>

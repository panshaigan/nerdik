@if ($includeActivityPreviewModal ?? true)
    <livewire:browse.listing-activity-preview-modal wire:key="listing-activity-preview-modal" />
@endif

@if ($includeEventPreviewModal ?? false)
    <livewire:browse.listing-event-preview-modal wire:key="listing-event-preview-modal" />
@endif

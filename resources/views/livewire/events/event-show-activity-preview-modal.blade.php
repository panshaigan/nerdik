<div data-ui="event-show-activity-preview-modal">
    @include('livewire.events.partials.activity-preview-modal', [
        'previewActivity' => $previewActivity ?? null,
        'previewAbout' => $previewAbout ?? null,
        'previewActivityBadgeItems' => $previewActivityBadgeItems ?? [],
        'previewActivityParticipation' => $previewActivityParticipation ?? null,
        'previewActivityHasActiveEnrollmentWindow' => $previewActivityHasActiveEnrollmentWindow ?? false,
        'showPreviewParticipationActions' => $showPreviewParticipationActions ?? false,
        'showPreviewParticipationTab' => $showPreviewParticipationTab ?? false,
        'activityPreviewRefreshTick' => $activityPreviewRefreshTick ?? 0,
    ])

    @include('livewire.partials.familiarity-prompt-modal')
    @include('livewire.partials.external-form-prompt-modal')

    @if ($previewActivity && filled(rich_text_excerpt($previewActivity->participants_only_description)))
        @include('livewire.activities.partials.participants-info-modal', ['activity' => $previewActivity])
    @endif
</div>

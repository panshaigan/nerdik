<div>
    @include('livewire.events.partials.show-player-proposals-tab', [
        'pendingGroups' => $pendingGroups,
        'ignoredOnlyGroups' => $ignoredOnlyGroups,
        'organizerProposalRefreshTick' => $organizerProposalRefreshTick,
        'showIgnoredGroups' => $showIgnoredGroups,
    ])
</div>
<div wire:key="activity-show-participation-{{ $activity->id }}-{{ $participationBroadcastRefreshTick }}">
    @include('livewire.activities.partials.show-participation-tab', [
        'activity' => $activity,
        'isParticipant' => $isParticipant,
        'onWaitlist' => $onWaitlist,
        'canJoin' => $canJoin,
        'canPromptGuestJoin' => $canPromptGuestJoin,
        'isFull' => $isFull,
        'canManageActivity' => $canManageActivity,
        'canMarkParticipantsAbsent' => $canMarkParticipantsAbsent,
        'canSetOthersLate' => $canSetOthersLate ?? false,
        'hostLateMinutes' => $hostLateMinutes ?? null,
        'stateBlockedMessage' => $stateBlockedMessage,
        'signupBlockedMessage' => $signupBlockedMessage,
        'activeWindowRemainingForActivity' => $activeWindowRemainingForActivity,
        'activeWindowPerActivityMax' => $activeWindowPerActivityMax,
        'activeWindowUserRemaining' => $activeWindowUserRemaining,
        'isLotteryPending' => $isLotteryPending,
        'isLotteryResolved' => $isLotteryResolved,
        'lotteryDrawNotices' => $lotteryDrawNotices ?? [],
    ])

    <x-ui.confirm-modal
        wire:model="confirmModalOpen"
        :title="$confirmModalTitle"
        :message="$confirmModalMessage"
        confirm-action="runConfirmedAction"
    />

    @if (filled(rich_text_excerpt($activity->participants_only_description)))
        @include('livewire.activities.partials.participants-info-modal', ['activity' => $activity])
    @endif

    @include('livewire.partials.familiarity-prompt-modal')
    @include('livewire.partials.external-form-prompt-modal')
</div>
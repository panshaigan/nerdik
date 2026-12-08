<?php

declare(strict_types=1);

namespace App\Livewire\Events;

use App\Models\Event;
use App\Services\PlayerProposalService;
use App\Traits\AuthorizesOwnership;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Mary\Traits\Toast;

#[Lazy]
class EventShowPlayerProposalsTab extends Component
{
    use AuthorizesOwnership;
    use Toast;

    #[Locked]
    public int $eventId;

    public string $activeTab = 'player-proposals';

    public int $organizerProposalRefreshTick = 0;

    public bool $showIgnoredGroups = false;

    public function placeholder(): string
    {
        return <<<'HTML'
        <div class="flex min-h-[16rem] items-center justify-center p-8" data-ui="event-show-player-proposals-tab-placeholder">
            <span class="loading loading-spinner loading-lg text-primary" aria-hidden="true"></span>
        </div>
        HTML;
    }

    public function hydrate(): void
    {
        Event::query()->visibleTo(auth()->user())->whereKey($this->eventId)->firstOrFail();
    }

    public function mount(int $eventId): void
    {
        $this->eventId = $eventId;
        $this->syncShowIgnoredWhenOnlyIgnoredRemain();
    }

    #[On('event-proposal-submitted-broadcast')]
    public function refreshOrganizerForIncomingProposal(int|string $eventId): void
    {
        if ((int) $eventId !== (int) $this->eventId) {
            return;
        }

        $event = Event::query()->visibleTo(auth()->user())->whereKey($this->eventId)->first();
        if ($event === null) {
            return;
        }

        $user = auth()->user();
        if ($user === null || ! $user->canModifyEntity($event)) {
            return;
        }

        $this->organizerProposalRefreshTick++;
    }

    public function scheduleForGameGroup(int $tagId): void
    {
        $event = Event::query()->visibleTo(auth()->user())->whereKey($this->eventId)->firstOrFail();
        abort_unless(auth()->user()?->canModifyEntity($event), 403);

        $this->dispatch('open-schedule-activity', eventId: $this->eventId, playerProposalTagId: $tagId)
            ->to(CreateScheduledActivityForm::class);
    }

    public function rejectGameGroup(int $tagId, PlayerProposalService $playerProposals): void
    {
        $event = Event::query()->visibleTo(auth()->user())->whereKey($this->eventId)->firstOrFail();
        abort_unless(auth()->user()?->canModifyEntity($event), 403);

        $playerProposals->rejectGroup($event, $tagId);
        $this->dispatch('event-show-shell-refresh');
        $this->success(__('ui.status.proposal_rejected'));
    }

    public function ignoreGameGroup(int $tagId, PlayerProposalService $playerProposals): void
    {
        $event = Event::query()->visibleTo(auth()->user())->whereKey($this->eventId)->firstOrFail();
        abort_unless(auth()->user()?->canModifyEntity($event), 403);

        $playerProposals->ignoreGroup($event, $tagId);
        $this->dispatch('event-show-shell-refresh');
        $this->success(__('ui.status.proposal_ignored'));
    }

    public function unignoreGameGroup(int $tagId, PlayerProposalService $playerProposals): void
    {
        $event = Event::query()->visibleTo(auth()->user())->whereKey($this->eventId)->firstOrFail();
        abort_unless(auth()->user()?->canModifyEntity($event), 403);

        $playerProposals->unignoreGroup($event, $tagId);
        $this->dispatch('event-show-shell-refresh');
        $this->success(__('ui.status.proposal_unignored'));
    }

    public function toggleIgnoredGroups(): void
    {
        $this->showIgnoredGroups = ! $this->showIgnoredGroups;
    }

    public function render(PlayerProposalService $playerProposals): View
    {
        $event = Event::query()->visibleTo(auth()->user())->whereKey($this->eventId)->firstOrFail();
        $groups = $playerProposals->groupedInbox($event);

        $pendingGroups = $groups->filter(fn ($group) => $group->pending->isNotEmpty())->values();
        $ignoredOnlyGroups = $groups->filter(fn ($group) => $group->pending->isEmpty() && $group->ignored->isNotEmpty())->values();

        return view('livewire.events.event-show-player-proposals-tab', [
            'pendingGroups' => $pendingGroups,
            'ignoredOnlyGroups' => $ignoredOnlyGroups,
        ]);
    }

    private function syncShowIgnoredWhenOnlyIgnoredRemain(): void
    {
        $event = Event::query()->whereKey($this->eventId)->first();
        if ($event === null) {
            return;
        }

        $groups = app(PlayerProposalService::class)->groupedInbox($event);
        $hasPending = $groups->contains(fn ($group) => $group->pending->isNotEmpty());
        $hasIgnored = $groups->contains(fn ($group) => $group->ignored->isNotEmpty());

        if (! $hasPending && $hasIgnored) {
            $this->showIgnoredGroups = true;
        }
    }
}

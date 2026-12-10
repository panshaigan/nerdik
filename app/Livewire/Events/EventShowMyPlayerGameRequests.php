<?php

declare(strict_types=1);

namespace App\Livewire\Events;

use App\Models\ActivityProposal;
use App\Models\Event;
use App\Services\PlayerProposalService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Mary\Traits\Toast;

class EventShowMyPlayerGameRequests extends Component
{
    use Toast;

    #[Locked]
    public int $eventId = 0;

    public function mount(int $eventId): void
    {
        $this->eventId = $eventId;
    }

    #[On('event-show-shell-refresh')]
    public function refreshList(): void {}

    public function withdraw(int $proposalId, PlayerProposalService $playerProposals): void
    {
        $user = auth()->user();
        abort_unless($user !== null, 403);

        $event = Event::query()->visibleTo($user)->whereKey($this->eventId)->firstOrFail();

        $proposal = ActivityProposal::query()
            ->visibleTo($user)
            ->whereKey($proposalId)
            ->where('event_id', $event->id)
            ->firstOrFail();

        try {
            $playerProposals->withdraw($proposal, $user);
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first();
            $this->error(is_string($message) ? $message : __('ui.player_proposals.withdraw_forbidden'));

            return;
        }

        $this->success(__('ui.player_proposals.withdrawn'));
        $this->dispatch('event-show-shell-refresh');
    }

    public function render(PlayerProposalService $playerProposals): View
    {
        $user = auth()->user();
        $requests = collect();

        if ($user !== null) {
            $event = Event::query()->visibleTo($user)->whereKey($this->eventId)->first();
            if ($event !== null) {
                $requests = $playerProposals->pendingForUser($event, $user);
            }
        }

        return view('livewire.events.event-show-my-player-game-requests', [
            'requests' => $requests,
        ]);
    }
}

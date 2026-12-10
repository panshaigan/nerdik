<?php

namespace App\Livewire\ActivityProposals;

use App\Models\ActivityProposal;
use App\Services\PlayerProposalService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Url;
use Livewire\Component;
use Mary\Traits\Toast;

class ProposalIndex extends Component
{
    use Toast;

    #[Url(as: 'proposal_discussion', except: null, history: true)]
    public ?int $proposalDiscussionId = null;

    #[Url(as: 'proposal_post', except: null, history: true)]
    public ?int $proposalPostId = null;

    public function mount(): void
    {
        if ($this->proposalDiscussionId === null && request()->filled('proposal_discussion')) {
            $this->proposalDiscussionId = (int) request()->query('proposal_discussion');
        }

        if ($this->proposalPostId === null && request()->filled('proposal_post')) {
            $this->proposalPostId = (int) request()->query('proposal_post');
        }
    }

    #[Renderless]
    public function openProposalDiscussion(int $proposalId): void
    {
        $this->dispatch('open-proposal-discussion', proposalId: $proposalId)
            ->to(ProposalDiscussionSheet::class);
    }

    #[On('proposal-discussion-closed')]
    public function clearProposalDiscussionQuery(): void
    {
        $this->proposalDiscussionId = null;
        $this->proposalPostId = null;
    }

    public function withdrawPlayerProposal(int $proposalId, PlayerProposalService $playerProposals): void
    {
        $userId = Auth::id();
        abort_unless($userId !== null, 403);

        $proposal = ActivityProposal::query()
            ->visibleTo(auth()->user())
            ->whereKey($proposalId)
            ->where('created_by', $userId)
            ->firstOrFail();

        try {
            $playerProposals->withdraw($proposal, auth()->user());
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first();
            $this->error(is_string($message) ? $message : __('ui.player_proposals.withdraw_forbidden'));

            return;
        }

        $this->success(__('ui.player_proposals.withdrawn'));
    }

    public function render()
    {
        $userId = Auth::id();
        abort_unless($userId !== null, 403);

        $proposals = ActivityProposal::query()
            ->where('created_by', $userId)
            ->with(['activity', 'event', 'creator', 'acceptedSlot', 'tag.translations'])
            ->orderBy('created_at', 'desc')
            ->get();

        return view('livewire.activity-proposals.proposal-index', [
            'proposals' => $proposals,
        ]);
    }
}

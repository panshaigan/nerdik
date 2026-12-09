<?php

namespace App\Livewire\ActivityProposals;

use App\Models\ActivityProposal;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Url;
use Livewire\Component;

class ProposalIndex extends Component
{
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

    #[On('proposal-discussion-opened')]
    public function syncOpenedDiscussion(int $proposalId): void
    {
        $this->proposalDiscussionId = $proposalId;
    }

    #[On('proposal-discussion-closed')]
    public function clearProposalDiscussionQuery(): void
    {
        $this->proposalDiscussionId = null;
        $this->proposalPostId = null;
    }

    public function render()
    {
        $userId = Auth::id();
        abort_unless($userId !== null, 403);

        $proposals = ActivityProposal::query()
            ->host()
            ->where('created_by', $userId)
            ->with(['activity', 'event', 'creator', 'acceptedSlot'])
            ->orderBy('created_at', 'desc')
            ->get();

        return view('livewire.activity-proposals.proposal-index', [
            'proposals' => $proposals,
        ]);
    }
}

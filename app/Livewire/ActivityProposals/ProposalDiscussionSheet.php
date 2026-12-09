<?php

declare(strict_types=1);

namespace App\Livewire\ActivityProposals;

use App\Models\ActivityProposal;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

class ProposalDiscussionSheet extends Component
{
    public bool $modalOpen = false;

    #[Url(as: 'proposal_discussion', except: null, history: true)]
    public ?int $activeProposalId = null;

    #[Url(as: 'proposal_post', except: null, history: true)]
    public ?int $focusPostId = null;

    #[Locked]
    public string $discussableType = 'activity_proposal';

    public function mount(): void
    {
        if ($this->activeProposalId !== null) {
            $this->openForProposal($this->activeProposalId, $this->focusPostId);
        }
    }

    #[On('open-proposal-discussion')]
    public function openFromEvent(int $proposalId, ?int $focusPostId = null): void
    {
        $this->openForProposal($proposalId, $focusPostId);
    }

    public function openDiscussion(int $proposalId): void
    {
        $this->openForProposal($proposalId, null);
    }

    public function closeDiscussion(): void
    {
        $this->modalOpen = false;
        $this->activeProposalId = null;
        $this->focusPostId = null;
    }

    public function updatedModalOpen(bool $value): void
    {
        if (! $value) {
            $this->activeProposalId = null;
            $this->focusPostId = null;
        }
    }

    public function render(): View
    {
        $proposal = null;
        $title = (string) __('ui.discussions.open_discussion');

        if ($this->activeProposalId !== null && $this->modalOpen) {
            $proposal = ActivityProposal::query()
                ->host()
                ->visibleTo(Auth::user())
                ->with(['activity', 'event'])
                ->whereKey($this->activeProposalId)
                ->first();

            if ($proposal === null) {
                $this->closeDiscussion();
            } else {
                $title = $proposal->displaySubjectName();
                $eventName = (string) ($proposal->event?->name ?? '');
                if ($eventName !== '') {
                    $title = $title.' · '.$eventName;
                }
            }
        }

        return view('livewire.activity-proposals.proposal-discussion-sheet', [
            'sheetTitle' => $title,
            'proposal' => $proposal,
        ]);
    }

    private function openForProposal(int $proposalId, ?int $focusPostId): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        $proposal = ActivityProposal::query()
            ->host()
            ->visibleTo($user)
            ->whereKey($proposalId)
            ->firstOrFail();

        $this->activeProposalId = (int) $proposal->id;
        $this->focusPostId = $focusPostId;
        $this->modalOpen = true;
    }
}

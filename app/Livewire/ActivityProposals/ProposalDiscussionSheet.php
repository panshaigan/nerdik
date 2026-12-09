<?php

declare(strict_types=1);

namespace App\Livewire\ActivityProposals;

use App\Models\ActivityProposal;
use App\Models\User;
use App\Support\Discussions\ProposalDiscussionPresence;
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

    #[Locked]
    public ?int $presenceTrackedProposalId = null;

    public function mount(): void
    {
        $proposalId = $this->activeProposalId;
        if ($proposalId === null && request()->filled('proposal_discussion')) {
            $proposalId = (int) request()->query('proposal_discussion');
        }

        $focusPostId = $this->focusPostId;
        if ($focusPostId === null && request()->filled('proposal_post')) {
            $focusPostId = (int) request()->query('proposal_post');
        }

        if ($proposalId !== null) {
            $this->openForProposal($proposalId, $focusPostId);
        }
    }

    public function hydrate(): void
    {
        if (! $this->modalOpen) {
            $this->clearViewingPresence();

            return;
        }

        $user = Auth::user();
        if ($user instanceof User && $this->activeProposalId !== null) {
            $this->markViewingPresence($user, (int) $this->activeProposalId);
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
        $this->clearViewingPresence();
        $this->modalOpen = false;
        $this->activeProposalId = null;
        $this->focusPostId = null;
    }

    public function updatedModalOpen(bool $value): void
    {
        if (! $value) {
            $this->clearViewingPresence();
            $this->activeProposalId = null;
            $this->focusPostId = null;
        }
    }

    public function render(): View
    {
        $proposal = null;
        $title = (string) __('ui.discussions.open_discussion');
        $scrollToLatest = false;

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

                $scrollToLatest = $this->focusPostId === null;
            }
        }

        return view('livewire.activity-proposals.proposal-discussion-sheet', [
            'sheetTitle' => $title,
            'proposal' => $proposal,
            'scrollToLatest' => $scrollToLatest,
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

        $this->markViewingPresence($user, (int) $proposal->id);
    }

    private function markViewingPresence(User $user, int $proposalId): void
    {
        ProposalDiscussionPresence::markViewing($user, $proposalId);
        $this->presenceTrackedProposalId = $proposalId;
    }

    private function clearViewingPresence(): void
    {
        $user = Auth::user();
        $proposalId = $this->presenceTrackedProposalId ?? $this->activeProposalId;

        if ($user instanceof User && $proposalId !== null) {
            ProposalDiscussionPresence::clearViewing($user, (int) $proposalId);
        }

        $this->presenceTrackedProposalId = null;
    }
}

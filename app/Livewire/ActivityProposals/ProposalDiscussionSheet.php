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
use Livewire\Attributes\Renderless;
use Livewire\Component;

class ProposalDiscussionSheet extends Component
{
    public bool $modalOpen = false;

    public ?int $activeProposalId = null;

    public ?int $focusPostId = null;

    #[Locked]
    public string $discussableType = 'activity_proposal';

    public function mount(
        ?int $initialProposalId = null,
        ?int $initialFocusPostId = null,
        bool $openOnLoad = true,
    ): void {
        if (! $openOnLoad) {
            return;
        }

        $proposalId = $initialProposalId;
        if ($proposalId === null && request()->filled('proposal_discussion')) {
            $proposalId = (int) request()->query('proposal_discussion');
        }

        $focusPostId = $initialFocusPostId;
        if ($focusPostId === null && request()->filled('proposal_post')) {
            $focusPostId = (int) request()->query('proposal_post');
        }

        if ($proposalId !== null) {
            $this->openForProposal($proposalId, $focusPostId, announce: false);
        }
    }

    #[On('open-proposal-discussion')]
    public function openFromEvent(int $proposalId, ?int $focusPostId = null): void
    {
        $this->openForProposal($proposalId, $focusPostId, announce: true);
    }

    public function openDiscussion(int $proposalId): void
    {
        $this->openForProposal($proposalId, null, announce: true);
    }

    public function closeDiscussion(): void
    {
        if (! $this->modalOpen && $this->activeProposalId === null) {
            return;
        }

        $this->clearPresence();
        $this->modalOpen = false;
        $this->activeProposalId = null;
        $this->focusPostId = null;
        $this->dispatch('proposal-discussion-closed');
    }

    public function touchPresence(): void
    {
        if (! $this->modalOpen || $this->activeProposalId === null) {
            return;
        }

        $user = Auth::user();
        if ($user instanceof User) {
            ProposalDiscussionPresence::markViewing($user, $this->activeProposalId);
        }
    }

    #[Renderless]
    public function clearPresence(): void
    {
        $user = Auth::user();
        $proposalId = $this->activeProposalId;

        if ($user instanceof User && $proposalId !== null) {
            ProposalDiscussionPresence::clearViewing($user, $proposalId);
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

    private function openForProposal(int $proposalId, ?int $focusPostId, bool $announce): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        $proposal = ActivityProposal::query()
            ->host()
            ->visibleTo($user)
            ->whereKey($proposalId)
            ->first();

        if ($proposal === null) {
            $this->dispatch('proposal-discussion-failed');

            return;
        }

        $alreadyOpen = $this->modalOpen && $this->activeProposalId === (int) $proposal->id;

        $this->activeProposalId = (int) $proposal->id;
        $this->focusPostId = $focusPostId;
        $this->modalOpen = true;
        ProposalDiscussionPresence::markViewing($user, (int) $proposal->id);

        if ($announce && ! $alreadyOpen) {
            $this->dispatch('proposal-discussion-opened', proposalId: (int) $proposal->id);
        }
    }
}

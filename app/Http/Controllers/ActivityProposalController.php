<?php

namespace App\Http\Controllers;

use App\Enums\ActivityProposalStatus;
use App\Models\ActivityProposal;
use App\Models\User;
use App\Services\ActivityProposalDecisionService;
use App\Support\Discussions\ProposalDiscussionPresence;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class ActivityProposalController extends Controller
{
    /**
     * Accept a proposal: assign the activity to the chosen slot, or auto-pick a fitting free slot
     * (preferred slots first, then any random fitting free slot).
     */
    public function accept(Request $request, ActivityProposal $proposal, ActivityProposalDecisionService $decisions)
    {
        $event = $proposal->event;
        abort_unless(Auth::user()?->canModifyEntity($event), 403, __('ui.status.forbidden_accept'));
        if ($proposal->status !== ActivityProposalStatus::Pending) {
            return redirect()->back()->with('status', __('ui.status.proposal_not_pending'));
        }

        $rawSlotId = $request->input('slot_id');

        try {
            $decisions->accept($proposal, $rawSlotId);
        } catch (ValidationException $e) {
            return redirect()->back()->withErrors($e->errors())->withInput();
        }

        return redirect()->route('events.show', $event)
            ->with('status', __('ui.status.proposal_accepted'));
    }

    /**
     * Reject a proposal.
     */
    public function reject(ActivityProposal $proposal, ActivityProposalDecisionService $decisions)
    {
        $event = $proposal->event;
        abort_unless(Auth::user()?->canModifyEntity($event), 403, __('ui.status.forbidden_reject'));
        if ($proposal->status !== ActivityProposalStatus::Pending) {
            return redirect()->back()->with('status', __('ui.status.proposal_not_pending'));
        }

        $decisions->reject($proposal);

        return redirect()->route('events.show', $event)
            ->with('status', __('ui.status.proposal_rejected'));
    }

    public function discussion(Request $request, ActivityProposal $proposal): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user !== null, 403);
        abort_unless($proposal->isHostKind(), 404);
        abort_unless($proposal->isVisibleTo($user), 403);

        $proposal->loadMissing('event');

        $params = ['proposal_discussion' => $proposal->id];
        if ($request->filled('proposal_post')) {
            $params['proposal_post'] = (int) $request->query('proposal_post');
        }

        $event = $proposal->event;
        if ($event !== null && $user->canModifyEntity($event)) {
            return redirect()->route('events.show', [
                'event' => $event,
                'tab' => 'proposals',
                ...$params,
            ]);
        }

        return redirect()->route('activity-proposals.index', $params);
    }

    public function leaveDiscussionPresence(ActivityProposal $proposal): Response
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);
        abort_unless($proposal->isHostKind(), 404);
        abort_unless($proposal->isVisibleTo($user), 403);

        ProposalDiscussionPresence::clearViewing($user, (int) $proposal->id);

        return response()->noContent();
    }
}

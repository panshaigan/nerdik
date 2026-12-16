<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ActivityProposalKind;
use App\Enums\ActivityProposalStatus;
use App\Enums\ActivityTimelineEventType;
use App\Enums\ActivityTimelineSource;
use App\Models\Activity;
use App\Models\ActivityProposal;
use App\Models\Event;
use App\Models\Slot;
use App\Models\Tag;
use App\Models\TagCategory;
use App\Models\User;
use App\Notifications\ProposalAcceptedNotification;
use App\Notifications\ProposalRejectedNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PlayerProposalService
{
    public function __construct(
        private readonly ActivityProposalFlowService $proposalFlow,
        private readonly TagSelectionService $tagSelection,
        private readonly ActivityFamiliarityService $familiarity,
        private readonly UserHostBanService $hostBans,
        private readonly EventActivitySignupService $signupService,
        private readonly ActivityTimelineService $timeline,
    ) {}

    /**
     * @throws ValidationException
     */
    public function submit(Event $event, User $user, ?int $tagId = null, ?string $newGameLabel = null): ActivityProposal
    {
        if (! $event->allowsActivityProposalUi()) {
            throw ValidationException::withMessages([
                'tag_id' => [__('ui.player_proposals.not_available')],
            ]);
        }

        $resolvedTagId = $this->resolveGameTagId($tagId, $newGameLabel);

        $existing = ActivityProposal::query()
            ->where('event_id', $event->id)
            ->where('created_by', $user->id)
            ->where('tag_id', $resolvedTagId)
            ->player()
            ->where('status', ActivityProposalStatus::Pending)
            ->first();

        if ($existing !== null) {
            throw ValidationException::withMessages([
                'tag_id' => [__('ui.player_proposals.already_requested')],
            ]);
        }

        $proposal = ActivityProposal::create([
            'event_id' => $event->id,
            'kind' => ActivityProposalKind::Player,
            'tag_id' => $resolvedTagId,
            'activity_id' => null,
            'created_by' => $user->id,
            'status' => ActivityProposalStatus::Pending,
        ]);

        $proposal->load(['event', 'tag.translations', 'creator']);

        $this->proposalFlow->notifyHostOfNewProposal($proposal);

        return $proposal;
    }

    /**
     * Pending and ignored player proposals grouped by game tag.
     *
     * @return Collection<int, object{tag_id: int, tag: Tag, pending: Collection<int, ActivityProposal>, ignored: Collection<int, ActivityProposal>}>
     */
    /**
     * @return Collection<int, ActivityProposal>
     */
    public function pendingForUser(Event $event, User $user): Collection
    {
        return ActivityProposal::query()
            ->where('event_id', $event->id)
            ->where('created_by', $user->id)
            ->player()
            ->where('status', ActivityProposalStatus::Pending)
            ->with(['tag.translations', 'event'])
            ->orderBy('id')
            ->get();
    }

    /**
     * @throws ValidationException
     */
    public function withdraw(ActivityProposal $proposal, User $actor): void
    {
        if (! $proposal->isPlayerKind()) {
            throw ValidationException::withMessages([
                'proposal' => [__('ui.player_proposals.withdraw_forbidden')],
            ]);
        }

        if ((int) $proposal->created_by !== (int) $actor->id) {
            throw ValidationException::withMessages([
                'proposal' => [__('ui.player_proposals.withdraw_forbidden')],
            ]);
        }

        if ($proposal->status !== ActivityProposalStatus::Pending) {
            throw ValidationException::withMessages([
                'proposal' => [__('ui.player_proposals.withdraw_not_pending')],
            ]);
        }

        $proposal->delete();
    }

    public function groupedInbox(Event $event): Collection
    {
        $rows = ActivityProposal::query()
            ->where('event_id', $event->id)
            ->player()
            ->where('status', ActivityProposalStatus::Pending)
            ->with(['tag.translations', 'tag.tagCategory', 'creator'])
            ->orderBy('id')
            ->get();

        return $rows
            ->groupBy('tag_id')
            ->map(function (Collection $group) {
                $first = $group->first();
                $tag = $first?->tag;

                return (object) [
                    'tag_id' => (int) $first?->tag_id,
                    'tag' => $tag,
                    'pending' => $group->filter(fn (ActivityProposal $p) => $p->ignored_at === null)->values(),
                    'ignored' => $group->filter(fn (ActivityProposal $p) => $p->ignored_at !== null)->values(),
                ];
            })
            ->filter(fn ($group) => $group->tag_id > 0 && $group->tag !== null)
            ->values();
    }

    public function fulfill(Event $event, User $actor, int $tagId, Activity $activity, Slot $slot): void
    {
        DB::transaction(function () use ($event, $tagId, $activity, $slot, $actor): void {
            $tagIds = $this->tagSelection->expandTagIdsViaRelations([$tagId]);
            $activity->tags()->sync($tagIds);

            $proposals = ActivityProposal::query()
                ->where('event_id', $event->id)
                ->where('tag_id', $tagId)
                ->player()
                ->where('status', ActivityProposalStatus::Pending)
                ->with('creator')
                ->lockForUpdate()
                ->get();

            foreach ($proposals as $proposal) {
                $proposal->update([
                    'status' => ActivityProposalStatus::Accepted,
                    'activity_id' => $activity->id,
                    'accepted_slot_id' => $slot->id,
                    'ignored_at' => null,
                ]);
            }

            $activity->loadMissing('slot');

            /** @var array<int, bool> $autoEnrolledByUserId */
            $autoEnrolledByUserId = [];

            $enrolled = 0;
            foreach ($proposals as $proposal) {
                $player = $proposal->creator;
                if ($player === null) {
                    continue;
                }

                if ($this->hostBans->isBannedFromActivity($player, $activity)) {
                    continue;
                }

                if ($activity->participants()->where('user_id', $player->id)->exists()) {
                    continue;
                }

                if ($this->signupService->overlappingParticipatingActivities($activity, $player)->isNotEmpty()) {
                    $autoEnrolledByUserId[(int) $player->id] = false;

                    continue;
                }

                $max = $activity->max_participants;
                if ($max !== null && $activity->participants()->count() >= $max) {
                    break;
                }

                $activity->participants()->create(
                    $this->familiarity->participantCreatePayload((int) $player->id, null)
                );
                $this->timeline->record(
                    $activity,
                    ActivityTimelineEventType::Joined,
                    ActivityTimelineSource::Proposal,
                    $actor,
                    $player,
                );
                $autoEnrolledByUserId[(int) $player->id] = true;
                $enrolled++;
            }

            if ($enrolled > 0) {
                ActivityParticipationBroadcaster::rosterChanged((int) $activity->id);
            }

            foreach ($proposals as $proposal) {
                $fresh = $proposal->fresh(['activity', 'event', 'tag.translations', 'creator']);
                if ($fresh === null || $fresh->creator === null) {
                    continue;
                }

                if ($event->isMaintainedBy($fresh->creator)) {
                    continue;
                }

                $playerId = (int) $fresh->creator->id;
                $autoEnrolled = $autoEnrolledByUserId[$playerId] ?? true;

                $fresh->creator->notify(new ProposalAcceptedNotification($fresh, $autoEnrolled));
            }
        });
    }

    public function rejectGroup(Event $event, int $tagId): void
    {
        $proposals = $this->pendingGroupProposals($event, $tagId);

        foreach ($proposals as $proposal) {
            $proposal->update([
                'status' => ActivityProposalStatus::Rejected,
                'ignored_at' => null,
                'accepted_slot_id' => null,
            ]);

            $proposal->creator?->notify(new ProposalRejectedNotification($proposal->fresh(['activity', 'event', 'tag.translations'])));
        }
    }

    public function ignoreGroup(Event $event, int $tagId): void
    {
        foreach ($this->pendingGroupProposals($event, $tagId) as $proposal) {
            $proposal->update([
                'ignored_at' => now(),
            ]);
        }
    }

    public function unignoreGroup(Event $event, int $tagId): void
    {
        ActivityProposal::query()
            ->where('event_id', $event->id)
            ->where('tag_id', $tagId)
            ->player()
            ->where('status', ActivityProposalStatus::Pending)
            ->whereNotNull('ignored_at')
            ->update(['ignored_at' => null]);
    }

    /**
     * @return Collection<int, ActivityProposal>
     */
    private function pendingGroupProposals(Event $event, int $tagId): Collection
    {
        return ActivityProposal::query()
            ->where('event_id', $event->id)
            ->where('tag_id', $tagId)
            ->player()
            ->where('status', ActivityProposalStatus::Pending)
            ->with('creator')
            ->get();
    }

    /**
     * @throws ValidationException
     */
    private function resolveGameTagId(?int $tagId, ?string $newGameLabel): int
    {
        $gameCategoryId = TagCategory::idByKey(TagCategory::KEY_GAME);
        if ($gameCategoryId === null) {
            throw ValidationException::withMessages([
                'tag_id' => [__('ui.player_proposals.game_category_missing')],
            ]);
        }

        if ($tagId !== null && $tagId > 0) {
            $tag = Tag::query()->games()->whereKey($tagId)->first();
            if ($tag === null) {
                throw ValidationException::withMessages([
                    'tag_id' => [__('ui.player_proposals.game_required')],
                ]);
            }

            return (int) $tag->id;
        }

        $label = $newGameLabel !== null ? trim($newGameLabel) : '';
        if ($label === '') {
            throw ValidationException::withMessages([
                'tag_id' => [__('ui.player_proposals.game_required')],
            ]);
        }

        return $this->tagSelection->findOrCreateTagByLabel($label, $gameCategoryId);
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Discussions;

use App\Enums\DiscussionMentionKind;
use App\Enums\DiscussionNotificationReason;
use App\Models\Activity;
use App\Models\ActivityProposal;
use App\Models\DiscussionPost;
use App\Models\Group;
use App\Models\User;
use App\Notifications\DiscussionNotification;
use App\Notifications\ProposalDiscussionNotification;
use App\Support\Discussions\DiscussionContextRegistry;
use App\Support\Discussions\ProposalDiscussionPresence;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

final class DiscussionNotificationDispatcher
{
    public function __construct(
        private readonly DiscussionAccessService $access,
        private readonly DiscussionContextRegistry $contextRegistry,
    ) {}

    public function dispatchForNewPost(DiscussionPost $post, User $actor): void
    {
        $recipients = $this->resolveRecipients($post, $actor, includeReply: true);

        $this->send($post, $actor, $recipients);
    }

    /**
     * @param  list<string>  $addedMentionTargetKeys
     */
    public function dispatchForEditedPost(DiscussionPost $post, User $actor, array $addedMentionTargetKeys): void
    {
        $post->loadMissing(['mentions', 'discussion.discussable']);

        $mentionUsers = $this->usersFromAddedMentions($post, $addedMentionTargetKeys);

        $recipients = collect();
        foreach ($mentionUsers as $userId => $reason) {
            $recipients->put($userId, $reason);
        }

        $this->send($post, $actor, $recipients);
    }

    /**
     * @return Collection<int, DiscussionNotificationReason>
     */
    private function resolveRecipients(DiscussionPost $post, User $actor, bool $includeReply): Collection
    {
        $post->loadMissing(['mentions', 'discussion.discussable', 'replyTo']);

        $subject = $post->discussion->discussable;
        if (! $subject instanceof Model) {
            return collect();
        }

        /** @var Collection<int, DiscussionNotificationReason> $recipients */
        $recipients = collect();

        $ownerId = $this->subjectOwnerUserId($subject);
        if ($ownerId > 0 && $ownerId !== (int) $actor->id) {
            $recipients->put($ownerId, DiscussionNotificationReason::NewPost);
        }

        if ($includeReply && $post->replyTo !== null) {
            $parentAuthorId = (int) $post->replyTo->user_id;
            if ($parentAuthorId > 0 && $parentAuthorId !== (int) $actor->id) {
                $recipients->put($parentAuthorId, DiscussionNotificationReason::Reply);
            }
        }

        foreach ($post->mentions as $mention) {
            if ($mention->kind === DiscussionMentionKind::User && $mention->user_id !== null) {
                $userId = (int) $mention->user_id;
                if ($userId !== (int) $actor->id) {
                    $recipients->put($userId, DiscussionNotificationReason::Mention);
                }

                continue;
            }

            if ($mention->kind === DiscussionMentionKind::Audience && is_string($mention->audience_key)) {
                foreach ($this->contextRegistry->audienceMentionUserIds($subject, $mention->audience_key) as $userId) {
                    if ((int) $userId !== (int) $actor->id) {
                        $recipients->put((int) $userId, DiscussionNotificationReason::Mention);
                    }
                }
            }
        }

        if ($subject instanceof ActivityProposal && $subject->isHostKind()) {
            foreach ($this->contextRegistry->contextUserIds($subject) as $userId) {
                $userId = (int) $userId;
                if ($userId !== (int) $actor->id) {
                    $recipients->put($userId, DiscussionNotificationReason::Reply);
                }
            }
        }

        return $recipients->filter(function (DiscussionNotificationReason $reason, int $userId) use ($post): bool {
            $user = User::query()->find($userId);

            return $user instanceof User && $this->access->canViewPost($post, $user);
        });
    }

    private function subjectOwnerUserId(Model $subject): int
    {
        if ($subject instanceof Activity || $subject instanceof Group) {
            return (int) ($subject->created_by ?? 0);
        }

        return 0;
    }

    /**
     * @param  list<string>  $addedMentionTargetKeys
     * @return Collection<int, DiscussionNotificationReason>
     */
    private function usersFromAddedMentions(DiscussionPost $post, array $addedMentionTargetKeys): Collection
    {
        $subject = $post->discussion->discussable;
        if (! $subject instanceof Model) {
            return collect();
        }

        $keys = collect($addedMentionTargetKeys);
        $recipients = collect();

        foreach ($post->mentions as $mention) {
            if (! $keys->contains($mention->target_key)) {
                continue;
            }

            if ($mention->kind === DiscussionMentionKind::User && $mention->user_id !== null) {
                $recipients->put((int) $mention->user_id, DiscussionNotificationReason::Mention);

                continue;
            }

            if ($mention->kind === DiscussionMentionKind::Audience && is_string($mention->audience_key)) {
                foreach ($this->contextRegistry->audienceMentionUserIds($subject, $mention->audience_key) as $userId) {
                    $recipients->put((int) $userId, DiscussionNotificationReason::Mention);
                }
            }
        }

        return $recipients;
    }

    /**
     * @param  Collection<int, DiscussionNotificationReason>  $recipients
     */
    private function send(DiscussionPost $post, User $actor, Collection $recipients): void
    {
        $post->loadMissing('discussion.discussable');
        $proposalSubject = $post->discussion->discussable;
        $isHostProposalDiscussion = $proposalSubject instanceof ActivityProposal
            && $proposalSubject->isHostKind();
        $proposalId = $isHostProposalDiscussion
            ? (int) $proposalSubject->getKey()
            : 0;

        foreach ($recipients as $userId => $reason) {
            $user = User::query()->find($userId);
            if (! $user instanceof User) {
                continue;
            }

            if (
                $isHostProposalDiscussion
                && ProposalDiscussionPresence::isViewing($user, $proposalId)
            ) {
                continue;
            }

            if ($isHostProposalDiscussion) {
                $user->notifyNow(new ProposalDiscussionNotification($post, $actor, $reason));

                continue;
            }

            Notification::send($user, new DiscussionNotification($post, $actor, $reason));
        }
    }
}

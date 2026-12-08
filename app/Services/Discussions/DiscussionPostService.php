<?php

declare(strict_types=1);

namespace App\Services\Discussions;

use App\Enums\DiscussionMentionKind;
use App\Enums\DiscussionPostBroadcastAction;
use App\Models\Discussion;
use App\Models\DiscussionMention;
use App\Models\DiscussionPost;
use App\Models\DiscussionReport;
use App\Models\User;
use App\Support\RichText;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DiscussionPostService
{
    public function __construct(
        private readonly DiscussionAccessService $access,
        private readonly DiscussionProfanityValidator $profanity,
        private readonly DiscussionPostRateLimiter $rateLimiter,
        private readonly DiscussionMentionParser $mentionParser,
        private readonly DiscussionNotificationDispatcher $notifications,
        private readonly DiscussionMentionSuggestionService $mentionSuggestions,
    ) {}

    public function create(
        Discussion $discussion,
        Model $subject,
        User $actor,
        string $rawBody,
        ?int $replyToId = null,
    ): DiscussionPost {
        abort_unless($this->access->canWriteDiscussion($discussion, $actor), 403);

        $body = RichText::sanitize($rawBody, 'discussion');
        if ($body === null) {
            throw ValidationException::withMessages([
                'body' => [__('ui.discussions.body_required')],
            ]);
        }

        $this->profanity->assertCleanPlainText(strip_tags($body));

        if ($replyToId !== null) {
            $reply = DiscussionPost::query()
                ->where('discussion_id', $discussion->id)
                ->whereKey($replyToId)
                ->firstOrFail();
            abort_unless($this->access->canViewPost($reply, $actor), 403);
        }

        $this->rateLimiter->hit($actor);

        $post = DB::transaction(function () use ($discussion, $subject, $actor, $body, $replyToId): DiscussionPost {
            $post = DiscussionPost::query()->create([
                'discussion_id' => $discussion->id,
                'user_id' => $actor->id,
                'body' => $body,
                'reply_to_id' => $replyToId,
            ]);

            $mentionRows = $this->resolveMentions($discussion, $subject, $body);
            $this->syncMentions($post, $mentionRows);

            $this->notifications->dispatchForNewPost($post->fresh(['mentions', 'discussion.discussable', 'replyTo']), $actor);

            return $post->fresh(['user', 'replyTo', 'mentions']);
        });

        DiscussionBroadcaster::changed($discussion->id, DiscussionPostBroadcastAction::Created);

        return $post;
    }

    public function update(DiscussionPost $post, Model $subject, User $actor, string $rawBody): DiscussionPost
    {
        abort_unless($this->access->canEditPost($post, $actor), 403);

        $body = RichText::sanitize($rawBody, 'discussion');
        if ($body === null) {
            throw ValidationException::withMessages([
                'body' => [__('ui.discussions.body_required')],
            ]);
        }

        $this->profanity->assertCleanPlainText(strip_tags($body));

        $this->rateLimiter->hit($actor);

        $fresh = DB::transaction(function () use ($post, $subject, $actor, $body): DiscussionPost {
            $previousMentionKeys = $post->mentions()->pluck('target_key');

            $post->update([
                'body' => $body,
                'edited_at' => now(),
            ]);

            $mentionRows = $this->resolveMentions($post->discussion, $subject, $body);
            $this->syncMentions($post, $mentionRows);

            $newKeys = collect($mentionRows)->pluck('target_key');
            $addedKeys = $newKeys->diff($previousMentionKeys);

            if ($addedKeys->isNotEmpty()) {
                $updated = $post->fresh(['mentions', 'discussion.discussable', 'replyTo']);
                $this->notifications->dispatchForEditedPost($updated, $actor, $addedKeys->all());
            }

            return $post->fresh(['user', 'replyTo', 'mentions']);
        });

        DiscussionBroadcaster::changed($post->discussion_id, DiscussionPostBroadcastAction::Updated);

        return $fresh;
    }

    public function delete(DiscussionPost $post, User $actor): void
    {
        abort_unless($this->access->canDeletePost($post, $actor), 403);

        $discussionId = $post->discussion_id;

        $post->delete();

        DiscussionBroadcaster::changed($discussionId, DiscussionPostBroadcastAction::Deleted);
    }

    public function hide(DiscussionPost $post, User $actor): void
    {
        abort_unless($this->access->canModeratePost($post, $actor), 403);

        $post->update([
            'hidden_at' => now(),
            'hidden_by_id' => $actor->id,
        ]);

        DiscussionBroadcaster::changed($post->discussion_id, DiscussionPostBroadcastAction::Hidden);
    }

    public function restore(DiscussionPost $post, User $actor): void
    {
        abort_unless($this->access->canModeratePost($post, $actor), 403);

        $post->update([
            'hidden_at' => null,
            'hidden_by_id' => null,
        ]);

        DiscussionBroadcaster::changed($post->discussion_id, DiscussionPostBroadcastAction::Restored);
    }

    public function report(DiscussionPost $post, User $actor, ?string $note): DiscussionReport
    {
        abort_unless($this->access->canReportPost($post, $actor), 403);

        return DiscussionReport::query()->updateOrCreate(
            [
                'post_id' => $post->id,
                'reporter_id' => $actor->id,
            ],
            [
                'note' => $note,
            ],
        );
    }

    /**
     * @param  Collection<int, array{kind: DiscussionMentionKind, user_id: ?int, audience_key: ?string, target_key: string}>  $rows
     */
    private function syncMentions(DiscussionPost $post, Collection $rows): void
    {
        $post->mentions()->delete();

        foreach ($rows as $row) {
            DiscussionMention::query()->create([
                'post_id' => $post->id,
                'kind' => $row['kind'],
                'user_id' => $row['user_id'],
                'audience_key' => $row['audience_key'],
                'target_key' => $row['target_key'],
            ]);
        }
    }

    /**
     * @return Collection<int, array{kind: DiscussionMentionKind, user_id: ?int, audience_key: ?string, target_key: string}>
     */
    private function resolveMentions(Discussion $discussion, Model $subject, string $body): Collection
    {
        $fromHtml = $this->mentionParser->parse($subject, $body);
        if ($fromHtml->isNotEmpty()) {
            return $fromHtml;
        }

        $allowedIds = $this->mentionSuggestions->mentionableUserIds($subject, $discussion);

        return $this->mentionParser->parsePlainTextTokens($subject, strip_tags($body), $allowedIds);
    }
}

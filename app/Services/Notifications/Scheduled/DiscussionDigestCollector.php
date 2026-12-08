<?php

declare(strict_types=1);

namespace App\Services\Notifications\Scheduled;

use App\Enums\DiscussionMentionKind;
use App\Models\DiscussionMention;
use App\Models\DiscussionPost;
use App\Models\User;
use App\Services\Discussions\DiscussionAccessService;
use App\Support\Discussions\DiscussionDigestAudience;
use App\Support\Discussions\DiscussionSubjectUrl;
use App\Support\RichText;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

final class DiscussionDigestCollector
{
    private const EMPHASIS_ORDER = [
        'mention' => 0,
        'reply' => 1,
        'none' => 2,
    ];

    public function __construct(
        private readonly DiscussionDigestAudience $audience,
        private readonly DiscussionAccessService $access,
    ) {}

    /**
     * @return list<array{
     *     post_id: int,
     *     discussion_id: int,
     *     subject_label: string,
     *     actor_display: string,
     *     excerpt: string,
     *     url: string,
     *     emphasis: 'mention'|'reply'|'none',
     *     posted_at: string,
     * }>
     */
    public function collectForUser(User $user, CarbonImmutable $windowStartLocal, CarbonImmutable $windowEndLocal): array
    {
        $windowStartUtc = $windowStartLocal->utc();
        $windowEndUtc = $windowEndLocal->utc();

        /** @var Collection<int, array<string, mixed>> $byPostId */
        $byPostId = collect();

        $newPosts = DiscussionPost::query()
            ->where('created_at', '>', $windowStartUtc)
            ->where('created_at', '<=', $windowEndUtc)
            ->with([
                'user',
                'mentions',
                'replyTo',
                'discussion.discussable',
            ])
            ->orderBy('id')
            ->get();

        foreach ($newPosts as $post) {
            $this->considerPostForUser($byPostId, $post, $user, $windowStartUtc, isNewInWindow: true);
        }

        $newMentions = DiscussionMention::query()
            ->where('kind', DiscussionMentionKind::User)
            ->where('user_id', $user->id)
            ->where('created_at', '>', $windowStartUtc)
            ->where('created_at', '<=', $windowEndUtc)
            ->with([
                'post.user',
                'post.mentions',
                'post.replyTo',
                'post.discussion.discussable',
            ])
            ->get();

        foreach ($newMentions as $mention) {
            $post = $mention->post;
            if (! $post instanceof DiscussionPost) {
                continue;
            }

            if ($post->created_at !== null && $post->created_at->lte($windowStartUtc)) {
                $this->considerPostForUser($byPostId, $post, $user, $windowStartUtc, isNewInWindow: false, forceMention: true);
            }
        }

        return $this->sortLines($byPostId->values()->all());
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $byPostId
     */
    private function considerPostForUser(
        Collection $byPostId,
        DiscussionPost $post,
        User $user,
        CarbonImmutable $windowStartUtc,
        bool $isNewInWindow,
        bool $forceMention = false,
    ): void {
        if ((int) $post->user_id === (int) $user->id) {
            return;
        }

        if (! $this->access->canViewPost($post, $user)) {
            return;
        }

        $subject = $post->discussion->discussable;
        if (! $subject instanceof Model) {
            return;
        }

        $emphasis = $this->resolveEmphasis($post, $user, $isNewInWindow, $forceMention);
        if ($emphasis === null) {
            return;
        }

        $line = $this->lineForPost($post, $emphasis);
        $existing = $byPostId->get($post->id);
        if ($existing !== null && self::EMPHASIS_ORDER[$existing['emphasis']] <= self::EMPHASIS_ORDER[$emphasis]) {
            return;
        }

        $byPostId->put($post->id, $line);
    }

    private function resolveEmphasis(
        DiscussionPost $post,
        User $user,
        bool $isNewInWindow,
        bool $forceMention,
    ): ?string {
        if ($forceMention || $this->postDirectlyMentionsUser($post, $user)) {
            return 'mention';
        }

        if ($post->replyTo !== null && (int) $post->replyTo->user_id === (int) $user->id) {
            return 'reply';
        }

        if (! $isNewInWindow) {
            return null;
        }

        $standing = $this->audience->standingUserIds($post->discussion->discussable);
        if ($standing->contains((int) $user->id)) {
            return 'none';
        }

        return null;
    }

    private function postDirectlyMentionsUser(DiscussionPost $post, User $user): bool
    {
        $targetKey = DiscussionMention::targetKeyForUser((int) $user->id);

        return $post->mentions->contains(
            static fn (DiscussionMention $mention): bool => $mention->kind === DiscussionMentionKind::User
                && $mention->target_key === $targetKey
        );
    }

    /**
     * @return array{
     *     post_id: int,
     *     discussion_id: int,
     *     subject_label: string,
     *     actor_display: string,
     *     excerpt: string,
     *     url: string,
     *     emphasis: 'mention'|'reply'|'none',
     *     posted_at: string,
     * }
     */
    private function lineForPost(DiscussionPost $post, string $emphasis): array
    {
        $subject = $post->discussion->discussable;
        $subjectLabel = $subject !== null && isset($subject->name)
            ? (string) $subject->name
            : (string) __('ui.discussions.unknown_subject');

        return [
            'post_id' => (int) $post->id,
            'discussion_id' => (int) $post->discussion_id,
            'subject_label' => $subjectLabel,
            'actor_display' => $post->user?->displayName() ?? '',
            'excerpt' => RichText::excerpt($post->body, 200, 'discussion'),
            'url' => url(DiscussionSubjectUrl::forPost($post)),
            'emphasis' => $emphasis,
            'posted_at' => $post->created_at?->toIso8601String() ?? '',
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array{
     *     post_id: int,
     *     discussion_id: int,
     *     subject_label: string,
     *     actor_display: string,
     *     excerpt: string,
     *     url: string,
     *     emphasis: 'mention'|'reply'|'none',
     *     posted_at: string,
     * }>
     */
    private function sortLines(array $lines): array
    {
        usort($lines, function (array $a, array $b): int {
            $orderA = self::EMPHASIS_ORDER[$a['emphasis']] ?? 99;
            $orderB = self::EMPHASIS_ORDER[$b['emphasis']] ?? 99;
            if ($orderA !== $orderB) {
                return $orderA <=> $orderB;
            }

            return strcmp((string) $a['posted_at'], (string) $b['posted_at']);
        });

        return array_values($lines);
    }
}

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

    /** @var array<string, array{posts: Collection<int, DiscussionPost>, late: Collection<int, Collection<int, DiscussionMention>>}> */
    private array $windowCache = [];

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
        $linesByUserId = $this->collectForUsers([$user], $windowStartLocal, $windowEndLocal);

        return $linesByUserId[(int) $user->id] ?? [];
    }

    /**
     * Load window posts once, then build digest lines for each user in memory.
     *
     * @param  iterable<int, User>  $users
     * @return array<int, list<array{
     *     post_id: int,
     *     discussion_id: int,
     *     subject_label: string,
     *     actor_display: string,
     *     excerpt: string,
     *     url: string,
     *     emphasis: 'mention'|'reply'|'none',
     *     posted_at: string,
     * }>>
     */
    public function collectForUsers(iterable $users, CarbonImmutable $windowStartLocal, CarbonImmutable $windowEndLocal): array
    {
        $usersById = collect($users)->keyBy(fn (User $user): int => (int) $user->id);
        if ($usersById->isEmpty()) {
            return [];
        }

        $windowStartUtc = $windowStartLocal->utc();
        $windowEndUtc = $windowEndLocal->utc();
        $payload = $this->windowPayload($windowStartUtc, $windowEndUtc);
        $newPosts = $payload['posts'];
        $lateMentionsByUserId = $payload['late'];

        $linesByUserId = [];
        foreach ($usersById as $userId => $user) {
            $byPostId = collect();

            foreach ($newPosts as $post) {
                $this->considerPostForUser($byPostId, $post, $user, $windowStartUtc, isNewInWindow: true);
            }

            foreach ($lateMentionsByUserId->get($userId, collect()) as $mention) {
                $post = $mention->post;
                if (! $post instanceof DiscussionPost) {
                    continue;
                }

                $this->considerPostForUser($byPostId, $post, $user, $windowStartUtc, isNewInWindow: false, forceMention: true);
            }

            $linesByUserId[$userId] = $this->sortLines($byPostId->values()->all());
        }

        return $linesByUserId;
    }

    /**
     * User ids who might receive a line from this window (standing, mentions, replies).
     *
     * @return list<int>
     */
    public function candidateUserIds(CarbonImmutable $windowStartLocal, CarbonImmutable $windowEndLocal): array
    {
        $windowStartUtc = $windowStartLocal->utc();
        $windowEndUtc = $windowEndLocal->utc();
        $payload = $this->windowPayload($windowStartUtc, $windowEndUtc);
        $newPosts = $payload['posts'];
        $lateMentionsByUserId = $payload['late'];

        $ids = [];
        foreach ($lateMentionsByUserId->keys() as $userId) {
            $ids[(int) $userId] = true;
        }

        foreach ($newPosts as $post) {
            $subject = $post->discussion?->discussable;
            if ($subject instanceof Model) {
                foreach ($this->audience->standingUserIds($subject) as $standingId) {
                    $ids[(int) $standingId] = true;
                }
            }

            if ($post->replyTo !== null) {
                $ids[(int) $post->replyTo->user_id] = true;
            }

            foreach ($post->mentions as $mention) {
                if ($mention->kind === DiscussionMentionKind::User && $mention->user_id !== null) {
                    $ids[(int) $mention->user_id] = true;
                }
            }
        }

        return array_keys($ids);
    }

    /**
     * @return array{posts: Collection<int, DiscussionPost>, late: Collection<int, Collection<int, DiscussionMention>>}
     */
    private function windowPayload(CarbonImmutable $windowStartUtc, CarbonImmutable $windowEndUtc): array
    {
        $key = $windowStartUtc->toIso8601String().'|'.$windowEndUtc->toIso8601String();
        if (isset($this->windowCache[$key])) {
            return $this->windowCache[$key];
        }

        $posts = $this->postsInWindow($windowStartUtc, $windowEndUtc);
        $this->warmStandingAudience($posts);

        $payload = [
            'posts' => $posts,
            'late' => $this->lateMentionsByUserId($windowStartUtc, $windowEndUtc),
        ];
        $this->windowCache[$key] = $payload;

        return $payload;
    }

    /**
     * @return Collection<int, DiscussionPost>
     */
    private function postsInWindow(CarbonImmutable $windowStartUtc, CarbonImmutable $windowEndUtc): Collection
    {
        return DiscussionPost::query()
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
    }

    /**
     * Mentions created in-window on posts that themselves predate the window.
     *
     * @return Collection<int, Collection<int, DiscussionMention>>
     */
    private function lateMentionsByUserId(CarbonImmutable $windowStartUtc, CarbonImmutable $windowEndUtc): Collection
    {
        return DiscussionMention::query()
            ->where('kind', DiscussionMentionKind::User)
            ->where('created_at', '>', $windowStartUtc)
            ->where('created_at', '<=', $windowEndUtc)
            ->with([
                'post.user',
                'post.mentions',
                'post.replyTo',
                'post.discussion.discussable',
            ])
            ->get()
            ->filter(function (DiscussionMention $mention) use ($windowStartUtc): bool {
                $post = $mention->post;
                if (! $post instanceof DiscussionPost) {
                    return false;
                }

                return $post->created_at !== null && $post->created_at->lte($windowStartUtc);
            })
            ->groupBy(fn (DiscussionMention $mention): int => (int) $mention->user_id);
    }

    /**
     * @param  Collection<int, DiscussionPost>  $posts
     */
    private function warmStandingAudience(Collection $posts): void
    {
        $seen = [];
        foreach ($posts as $post) {
            $subject = $post->discussion?->discussable;
            if (! $subject instanceof Model) {
                continue;
            }

            $key = $subject::class.':'.(string) $subject->getKey();
            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $this->audience->standingUserIds($subject);
        }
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

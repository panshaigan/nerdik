<?php

declare(strict_types=1);

namespace App\Services\Discussions;

use App\Enums\DiscussionAudience;
use App\Models\ActivityProposal;
use App\Models\Discussion;
use App\Models\DiscussionPost;
use App\Models\User;
use App\Support\Discussions\DiscussionContextRegistry;
use App\Support\Discussions\DiscussionSubject;
use Illuminate\Database\Eloquent\Model;

final class DiscussionAccessService
{
    /** @var array<string, bool> */
    private array $canReadDiscussionCache = [];

    public function __construct(
        private readonly DiscussionContextRegistry $contextRegistry,
    ) {}

    public function canManageSettings(Model $subject, ?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        if ($subject instanceof ActivityProposal) {
            return false;
        }

        return $user->canModifyEntity($subject);
    }

    public function canReadDiscussion(Discussion $discussion, ?User $user): bool
    {
        $cacheKey = (string) $discussion->getKey().':'.(string) ($user?->getKey() ?? 'guest');
        if (array_key_exists($cacheKey, $this->canReadDiscussionCache)) {
            return $this->canReadDiscussionCache[$cacheKey];
        }

        $allowed = $this->computeCanReadDiscussion($discussion, $user);
        $this->canReadDiscussionCache[$cacheKey] = $allowed;

        return $allowed;
    }

    private function computeCanReadDiscussion(Discussion $discussion, ?User $user): bool
    {
        $subject = $discussion->discussable;
        if (! $subject instanceof Model) {
            return false;
        }

        if (! DiscussionSubject::isVisibleTo($subject, $user)) {
            return false;
        }

        if ($user?->is_admin) {
            return true;
        }

        return $this->audienceAllows($discussion->read_audience, $subject, $user);
    }

    public function canWriteDiscussion(Discussion $discussion, ?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        if ($discussion->isLocked() && ! $this->canManageSettings($discussion->discussable, $user)) {
            return false;
        }

        if (! $this->canReadDiscussion($discussion, $user)) {
            return false;
        }

        if ($user->is_admin) {
            return true;
        }

        $subject = $discussion->discussable;
        if (! $subject instanceof Model) {
            return false;
        }

        return $this->audienceAllows($discussion->write_audience, $subject, $user);
    }

    public function canViewPost(DiscussionPost $post, ?User $user): bool
    {
        $post->loadMissing('discussion.discussable');

        if (! $this->canReadDiscussion($post->discussion, $user)) {
            return false;
        }

        if ($post->isHidden() && ! $this->canModeratePost($post, $user) && (int) $post->user_id !== (int) $user?->id) {
            return false;
        }

        if ($post->trashed() && (int) $post->user_id !== (int) $user?->id && ! $user?->is_admin) {
            return false;
        }

        return true;
    }

    public function canEditPost(DiscussionPost $post, ?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        return (int) $post->user_id === (int) $user->id
            && $this->canWriteDiscussion($post->discussion, $user)
            && ! $post->isHidden();
    }

    public function canDeletePost(DiscussionPost $post, ?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        if ((int) $post->user_id === (int) $user->id) {
            return $this->canWriteDiscussion($post->discussion, $user);
        }

        return $this->canModeratePost($post, $user);
    }

    public function canModeratePost(DiscussionPost $post, ?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        if ($user->is_admin) {
            return true;
        }

        $subject = $post->discussion->discussable;
        if ($subject instanceof Model) {
            return $user->canModifyEntity($subject);
        }

        return false;
    }

    public function canReportPost(DiscussionPost $post, ?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        return $this->canViewPost($post, $user)
            && (int) $post->user_id !== (int) $user->id
            && ! $post->trashed();
    }

    private function audienceAllows(DiscussionAudience $audience, Model $subject, ?User $user): bool
    {
        if ($audience === DiscussionAudience::Everyone) {
            return true;
        }

        if ($user === null) {
            return false;
        }

        return $this->contextRegistry->userInContext($subject, $user);
    }
}

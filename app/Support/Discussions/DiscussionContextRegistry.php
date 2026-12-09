<?php

declare(strict_types=1);

namespace App\Support\Discussions;

use App\Models\Activity;
use App\Models\ActivityProposal;
use App\Models\Group;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

final class DiscussionContextRegistry
{
    public function supportsContext(Model $subject): bool
    {
        return $subject instanceof Activity
            || $subject instanceof Group
            || ($subject instanceof ActivityProposal && $subject->isHostKind());
    }

    /**
     * @return list<array{key: string, label: string}>
     */
    public function audienceTokens(Model $subject): array
    {
        if ($subject instanceof Activity) {
            return [
                [
                    'key' => 'participants',
                    'label' => (string) __('ui.discussions.mention_participants'),
                ],
            ];
        }

        if ($subject instanceof Group) {
            return [
                [
                    'key' => 'members',
                    'label' => (string) __('ui.discussions.mention_members'),
                ],
            ];
        }

        return [];
    }

    /**
     * Users who belong to the restricted context (read/write when audience is context).
     *
     * @return Collection<int, int>
     */
    public function contextUserIds(Model $subject): Collection
    {
        if ($subject instanceof Activity) {
            $hostId = (int) ($subject->created_by ?? 0);
            $participantIds = $subject->participants()
                ->pluck('user_id')
                ->map(static fn ($id): int => (int) $id);

            return collect($hostId > 0 ? [$hostId] : [])
                ->merge($participantIds)
                ->unique()
                ->values();
        }

        if ($subject instanceof Group) {
            return $subject->users()
                ->pluck('users.id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values();
        }

        if ($subject instanceof ActivityProposal) {
            $hostId = (int) ($subject->created_by ?? 0);
            $subject->loadMissing('event');
            $event = $subject->event;
            $maintainerIds = $event !== null
                ? $event->maintainers()->pluck('users.id')->map(static fn ($id): int => (int) $id)
                : collect();
            $ownerId = $event !== null ? (int) ($event->created_by ?? 0) : 0;

            return collect($hostId > 0 ? [$hostId] : [])
                ->merge($ownerId > 0 ? [$ownerId] : [])
                ->merge($maintainerIds)
                ->unique()
                ->values();
        }

        return collect();
    }

    /**
     * User ids for an audience token mention at send time.
     *
     * @return Collection<int, int>
     */
    public function audienceMentionUserIds(Model $subject, string $audienceKey): Collection
    {
        if ($subject instanceof Activity && $audienceKey === 'participants') {
            return $subject->participants()
                ->pluck('user_id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values();
        }

        if ($subject instanceof Group && $audienceKey === 'members') {
            return $subject->users()
                ->pluck('users.id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values();
        }

        return collect();
    }

    public function userInContext(Model $subject, User $user): bool
    {
        if ($user->is_admin) {
            return true;
        }

        return $this->contextUserIds($subject)->contains((int) $user->id);
    }
}

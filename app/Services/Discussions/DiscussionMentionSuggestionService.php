<?php

declare(strict_types=1);

namespace App\Services\Discussions;

use App\Models\Activity;
use App\Models\ActivityProposal;
use App\Models\ActivitySeries;
use App\Models\Discussion;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\Group;
use App\Models\User;
use App\Support\Discussions\DiscussionContextRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

final class DiscussionMentionSuggestionService
{
    public function __construct(
        private readonly DiscussionContextRegistry $contextRegistry,
    ) {}

    /**
     * @return list<array{id: string, name: string, type: string}>
     */
    public function suggestions(Model $subject, Discussion $discussion, ?User $viewer, string $query = ''): array
    {
        if ($viewer === null) {
            return [];
        }

        $needle = mb_strtolower(trim($query));
        $items = [];

        foreach ($this->contextRegistry->audienceTokens($subject) as $token) {
            $label = $token['label'];
            if ($needle === '' || str_contains(mb_strtolower($label), $needle) || str_contains($token['key'], $needle)) {
                $items[] = [
                    'id' => 'audience:'.$token['key'],
                    'name' => '@'.$token['key'],
                    'type' => 'audience',
                ];
            }
        }

        $contextUserIds = $this->mentionableUserIds($subject, $discussion)
            ->map(static fn (int $id): int => $id)
            ->values();

        $userQuery = User::query();

        if ($subject instanceof ActivityProposal) {
            if ($contextUserIds->isEmpty()) {
                return $items;
            }

            $userQuery->whereIn('id', $contextUserIds->all());
        }

        if ($needle !== '') {
            $userQuery->whereRaw('LOWER(nickname) LIKE ?', ['%'.addcslashes($needle, '%_\\').'%']);
        }

        if ($contextUserIds->isNotEmpty() && ! $subject instanceof ActivityProposal) {
            $placeholders = implode(', ', array_fill(0, $contextUserIds->count(), '?'));
            $userQuery->orderByRaw(
                'CASE WHEN id IN ('.$placeholders.') THEN 0 ELSE 1 END',
                $contextUserIds->all(),
            );
        }

        $userQuery->orderBy('nickname');

        foreach ($userQuery->limit(15)->get(['id', 'nickname']) as $user) {
            $items[] = [
                'id' => 'user:'.$user->id,
                'name' => '@'.$user->nickname,
                'type' => 'user',
            ];
        }

        return $items;
    }

    /**
     * @return Collection<int, int>
     */
    public function mentionableUserIds(Model $subject, Discussion $discussion): Collection
    {
        if ($this->contextRegistry->supportsContext($subject)) {
            return $this->contextRegistry->contextUserIds($subject);
        }

        return $this->broadSubjectUserIds($subject);
    }

    /**
     * @return Collection<int, int>
     */
    private function broadSubjectUserIds(Model $subject): Collection
    {
        if ($subject instanceof Event) {
            return collect([(int) ($subject->created_by ?? 0)])
                ->merge($subject->maintainers()->pluck('users.id'))
                ->filter(static fn (int $id): bool => $id > 0)
                ->unique()
                ->values();
        }

        if ($subject instanceof EventSeries) {
            $ids = collect([(int) ($subject->created_by ?? 0)]);

            $subject->events()
                ->with(['maintainers'])
                ->get()
                ->each(function (Event $event) use ($ids): void {
                    $ids->push((int) ($event->created_by ?? 0));
                    $ids = $ids->merge($event->maintainers()->pluck('users.id'));
                });

            return $ids->filter(static fn (int $id): bool => $id > 0)->unique()->values();
        }

        if ($subject instanceof ActivitySeries) {
            $ids = collect([(int) ($subject->created_by ?? 0)]);

            $subject->activities()
                ->get(['id', 'created_by'])
                ->each(function (Activity $activity) use ($ids): void {
                    $ids->push((int) ($activity->created_by ?? 0));
                    $ids = $ids->merge($activity->participants()->pluck('user_id'));
                });

            return $ids->filter(static fn (int $id): bool => $id > 0)->unique()->values();
        }

        if ($subject instanceof Group) {
            return $this->contextRegistry->contextUserIds($subject);
        }

        if ($subject instanceof Activity) {
            return $this->contextRegistry->contextUserIds($subject);
        }

        return collect();
    }
}

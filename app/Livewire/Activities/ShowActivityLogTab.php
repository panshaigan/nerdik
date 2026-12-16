<?php

namespace App\Livewire\Activities;

use App\Models\Activity;
use App\Models\User;
use App\Support\Activities\ActivityTimelineEntryPresenter;
use App\Support\Users\UserReputationStats;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Reactive;
use Livewire\Component;
use Livewire\WithPagination;

class ShowActivityLogTab extends Component
{
    use WithPagination;

    #[Locked]
    public int $activityId;

    public string $activeTab = 'log';

    #[Reactive]
    public int $participationBroadcastRefreshTick = 0;

    public function hydrate(): void
    {
        $activity = Activity::findVisibleOrFail($this->activityId, auth()->user());
        $user = auth()->user();
        abort_unless($user instanceof User && $user->canManageActivityParticipation($activity), 403);
    }

    public function mount(int $activityId, string $activeTab = 'log'): void
    {
        $activity = Activity::findVisibleOrFail($activityId, auth()->user());
        $user = auth()->user();
        abort_unless($user instanceof User && $user->canManageActivityParticipation($activity), 403);

        $this->activityId = $activityId;
        $this->activeTab = $activeTab;
    }

    public function updatedParticipationBroadcastRefreshTick(): void
    {
        if ($this->activeTab === 'log') {
            $this->resetPage();
        }
    }

    public function render(ActivityTimelineEntryPresenter $presenter)
    {
        $events = Activity::query()
            ->whereKey($this->activityId)
            ->firstOrFail()
            ->timelineEvents()
            ->with([
                'actor.organization',
                'actor.profile',
                'actor.media',
                'subject.organization',
                'subject.profile',
                'subject.media',
            ])
            ->paginate(20);

        $userIds = collect($events->items())
            ->flatMap(static fn ($event): array => [
                $event->actor_user_id,
                $event->subject_user_id,
            ])
            ->map(static fn (mixed $id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($userIds !== []) {
            app(UserReputationStats::class)->primeForUserIds($userIds);
        }

        $rows = [];
        foreach ($events as $event) {
            $rows[$event->id] = $presenter->present($event);
        }

        return view('livewire.activities.show-activity-log-tab', [
            'events' => $events,
            'rows' => $rows,
            'activityId' => $this->activityId,
        ]);
    }
}

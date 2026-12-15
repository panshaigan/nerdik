<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Dashboard;

use App\Models\Activity;
use App\Models\Event;
use App\Models\Slot;
use App\Models\User;
use App\Services\Dashboard\UpcomingFeedQueryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UpcomingFeedQueryServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_sorted_rows_omit_organized_event_when_user_hosts_slotted_activity(): void
    {
        $user = User::factory()->create();
        [$event, $activity] = $this->createUpcomingEventWithSlottedActivity($user, $user);

        $rows = $this->sortedRows($user);

        $this->assertTrue($this->rowsContain($rows, 'activity', (int) $activity->id));
        $this->assertFalse($this->rowsContain($rows, 'event', (int) $event->id));
    }

    public function test_sorted_rows_omit_organized_event_when_user_participates_in_slotted_activity(): void
    {
        $organizer = User::factory()->create();
        $host = User::factory()->create();
        [$event, $activity] = $this->createUpcomingEventWithSlottedActivity($organizer, $host);

        DB::table('activity_user')->insert([
            'activity_id' => $activity->id,
            'user_id' => $organizer->id,
            'is_absent' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $rows = $this->sortedRows($organizer);

        $this->assertTrue($this->rowsContain($rows, 'activity', (int) $activity->id));
        $this->assertFalse($this->rowsContain($rows, 'event', (int) $event->id));
    }

    public function test_sorted_rows_omit_followed_event_when_user_hosts_or_participates_in_slotted_activity(): void
    {
        $viewer = User::factory()->create();
        $organizer = User::factory()->create();
        [$event, $hostedActivity] = $this->createUpcomingEventWithSlottedActivity($organizer, $viewer);

        $viewer->interestedEvents()->attach($event->id);

        $otherHost = User::factory()->create();
        $participatingActivity = Activity::factory()->create([
            'created_by' => $otherHost->id,
            'starts_at' => now()->addDays(2)->setTime(15, 0),
            'ends_at' => now()->addDays(2)->setTime(17, 0),
        ]);
        Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $participatingActivity->id,
            'starts_at' => now()->addDays(2)->setTime(15, 0),
            'ends_at' => now()->addDays(2)->setTime(17, 0),
            'created_by' => $organizer->id,
        ]);
        DB::table('activity_user')->insert([
            'activity_id' => $participatingActivity->id,
            'user_id' => $viewer->id,
            'is_absent' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $rows = $this->sortedRows($viewer);

        $this->assertTrue($this->rowsContain($rows, 'activity', (int) $hostedActivity->id));
        $this->assertTrue($this->rowsContain($rows, 'activity', (int) $participatingActivity->id));
        $this->assertFalse($this->rowsContain($rows, 'event', (int) $event->id));
    }

    public function test_sorted_rows_keep_event_when_user_only_organizes_or_follows(): void
    {
        $organizer = User::factory()->create();
        $follower = User::factory()->create();
        $otherHost = User::factory()->create();

        $organizedEvent = Event::factory()->create([
            'created_by' => $organizer->id,
            'starts_at' => now()->addDays(3)->setTime(10, 0),
            'ends_at' => now()->addDays(3)->setTime(22, 0),
        ]);

        $followedEvent = Event::factory()->create([
            'created_by' => $otherHost->id,
            'starts_at' => now()->addDays(4)->setTime(10, 0),
            'ends_at' => now()->addDays(4)->setTime(22, 0),
        ]);
        $follower->interestedEvents()->attach($followedEvent->id);

        $this->assertTrue($this->rowsContain($this->sortedRows($organizer), 'event', (int) $organizedEvent->id));
        $this->assertTrue($this->rowsContain($this->sortedRows($follower), 'event', (int) $followedEvent->id));
    }

    public function test_sorted_rows_keep_unrelated_event_when_coverage_is_on_another_event(): void
    {
        $user = User::factory()->create();
        $otherOrganizer = User::factory()->create();

        [$coveredEvent] = $this->createUpcomingEventWithSlottedActivity($user, $user);

        $unrelatedEvent = Event::factory()->create([
            'created_by' => $user->id,
            'starts_at' => now()->addDays(5)->setTime(10, 0),
            'ends_at' => now()->addDays(5)->setTime(18, 0),
        ]);

        $otherEvent = Event::factory()->create([
            'created_by' => $otherOrganizer->id,
            'starts_at' => now()->addDays(6)->setTime(10, 0),
            'ends_at' => now()->addDays(6)->setTime(18, 0),
        ]);
        $user->interestedEvents()->attach($otherEvent->id);

        $rows = $this->sortedRows($user);

        $this->assertFalse($this->rowsContain($rows, 'event', (int) $coveredEvent->id));
        $this->assertTrue($this->rowsContain($rows, 'event', (int) $unrelatedEvent->id));
        $this->assertTrue($this->rowsContain($rows, 'event', (int) $otherEvent->id));
    }

    /**
     * @return array{0: Event, 1: Activity}
     */
    private function createUpcomingEventWithSlottedActivity(User $eventOwner, User $activityHost): array
    {
        $event = Event::factory()->create([
            'created_by' => $eventOwner->id,
            'name' => 'Covered Con',
            'starts_at' => now()->addDay()->setTime(10, 0),
            'ends_at' => now()->addDay()->setTime(22, 0),
        ]);
        $activity = Activity::factory()->create([
            'created_by' => $activityHost->id,
            'name' => 'Slotted Table',
            'starts_at' => now()->addDay()->setTime(14, 0),
            'ends_at' => now()->addDay()->setTime(16, 0),
        ]);
        Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $activity->id,
            'starts_at' => now()->addDay()->setTime(14, 0),
            'ends_at' => now()->addDay()->setTime(16, 0),
            'created_by' => $eventOwner->id,
        ]);

        return [$event, $activity];
    }

    /**
     * @return Collection<int, array{kind: string, id: int, sort_at: mixed}>
     */
    private function sortedRows(User $user)
    {
        return app(UpcomingFeedQueryService::class)->sortedUpcomingRowsForUser((int) $user->id);
    }

    /**
     * @param  Collection<int, array{kind: string, id: int, sort_at: mixed}>  $rows
     */
    private function rowsContain($rows, string $kind, int $id): bool
    {
        return $rows->contains(
            fn (array $row): bool => ($row['kind'] ?? '') === $kind && (int) ($row['id'] ?? 0) === $id
        );
    }
}

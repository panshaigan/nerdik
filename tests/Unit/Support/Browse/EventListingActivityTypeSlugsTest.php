<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Browse;

use App\Models\Activity;
use App\Models\ActivityType;
use App\Models\Event;
use App\Models\Slot;
use App\Models\User;
use App\Support\Browse\EventListingActivityTypeSlugs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EventListingActivityTypeSlugsTest extends TestCase
{
    use RefreshDatabase;

    public function test_prime_batches_slugs_from_scheduled_activities_and_slot_allowed_types(): void
    {
        $owner = User::factory()->create();
        $rpg = ActivityType::query()->where('slug', ActivityType::SLUG_RPG)->first()
            ?? ActivityType::factory()->create(['slug' => ActivityType::SLUG_RPG]);
        $board = ActivityType::query()->where('slug', ActivityType::SLUG_BOARD)->first()
            ?? ActivityType::factory()->create(['slug' => ActivityType::SLUG_BOARD]);

        $eventA = Event::factory()->public()->create(['created_by' => $owner->id]);
        $eventB = Event::factory()->public()->create(['created_by' => $owner->id]);

        $activity = Activity::factory()->scheduled()->create([
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
            'activity_type_id' => $rpg->id,
        ]);
        Slot::factory()->create([
            'event_id' => $eventA->id,
            'activity_id' => $activity->id,
            'created_by' => $owner->id,
        ]);

        $emptySlot = Slot::factory()->create([
            'event_id' => $eventB->id,
            'activity_id' => null,
            'created_by' => $owner->id,
        ]);
        $emptySlot->activityTypes()->sync([$board->id]);

        $service = app(EventListingActivityTypeSlugs::class);
        $queryCount = 0;
        DB::listen(function () use (&$queryCount): void {
            $queryCount++;
        });

        $service->prime([(int) $eventA->id, (int) $eventB->id]);
        $queriesAfterPrime = $queryCount;

        $this->assertContains(ActivityType::SLUG_RPG, $service->forEvent((int) $eventA->id));
        $this->assertContains(ActivityType::SLUG_BOARD, $service->forEvent((int) $eventB->id));
        $this->assertSame($queriesAfterPrime, $queryCount);
        $this->assertLessThanOrEqual(2, $queriesAfterPrime);
    }
}

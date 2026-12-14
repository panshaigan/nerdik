<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class EventVisibilityMemoTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function find_visible_or_fail_memoizes_the_row_within_the_same_request(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $event = Event::factory()->public()->create([
            'created_by' => $owner->id,
        ]);

        $queryCount = 0;
        DB::listen(function () use (&$queryCount): void {
            $queryCount++;
        });

        $first = Event::findVisibleOrFail((int) $event->id, $viewer);
        $queriesAfterFirst = $queryCount;
        $second = Event::findVisibleOrFail((int) $event->id, $viewer);
        $queriesAfterSecond = $queryCount;

        $this->assertTrue($first->is($second));
        $this->assertSame($queriesAfterFirst, $queriesAfterSecond);
    }

    #[Test]
    public function find_visible_shares_the_memo_with_find_visible_or_fail(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $event = Event::factory()->public()->create([
            'created_by' => $owner->id,
        ]);

        $first = Event::findVisibleOrFail((int) $event->id, $viewer);

        $queryCount = 0;
        DB::listen(function () use (&$queryCount): void {
            $queryCount++;
        });

        $second = Event::findVisible((int) $event->id, $viewer);

        $this->assertTrue($first->is($second));
        $this->assertSame(0, $queryCount);
    }

    #[Test]
    public function remember_visible_seeds_the_request_memo_without_a_lookup(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $event = Event::factory()->public()->create([
            'created_by' => $owner->id,
        ]);
        $event->loadMissing('enrollmentWindows');

        Event::rememberVisible($event, $viewer);

        $queryCount = 0;
        DB::listen(function () use (&$queryCount): void {
            $queryCount++;
        });

        $memoized = Event::findVisibleOrFail((int) $event->id, $viewer);

        $this->assertTrue($event->is($memoized));
        $this->assertTrue($memoized->relationLoaded('enrollmentWindows'));
        $this->assertSame(0, $queryCount);
    }

    #[Test]
    public function load_missing_places_with_city_translations_does_not_requery_on_shared_event(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $event = Event::factory()->public()->create([
            'created_by' => $owner->id,
        ]);

        $shared = Event::findVisibleOrFail((int) $event->id, $viewer);
        $shared->loadMissing(['places.city.translations', 'enrollmentWindows']);

        $placeQueries = 0;
        $enrollmentQueries = 0;
        DB::listen(function ($query) use (&$placeQueries, &$enrollmentQueries): void {
            $sql = (string) $query->sql;
            if (str_contains($sql, 'event_place') || (str_contains($sql, 'from "places"') && str_contains($sql, 'event_place'))) {
                $placeQueries++;
            }
            if (str_contains($sql, 'event_enrollment_windows')) {
                $enrollmentQueries++;
            }
        });

        $again = Event::findVisibleOrFail((int) $event->id, $viewer);
        $again->loadMissing(['places.city.translations', 'enrollmentWindows']);

        $this->assertTrue($shared->is($again));
        $this->assertSame(0, $placeQueries);
        $this->assertSame(0, $enrollmentQueries);
    }

    #[Test]
    public function is_maintained_by_memoizes_exists_checks_within_the_same_request(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $event = Event::factory()->public()->create([
            'created_by' => $owner->id,
        ]);

        $queryCount = 0;
        DB::listen(function () use (&$queryCount): void {
            $queryCount++;
        });

        $this->assertFalse($event->isMaintainedBy($stranger));
        $queriesAfterFirst = $queryCount;
        $this->assertFalse($event->isMaintainedBy($stranger));
        $queriesAfterSecond = $queryCount;

        $this->assertSame($queriesAfterFirst, $queriesAfterSecond);
    }

    #[Test]
    public function is_maintained_by_uses_loaded_maintainers_without_a_query(): void
    {
        $owner = User::factory()->create();
        $maintainer = User::factory()->create();
        $event = Event::factory()->public()->withMaintainer($maintainer)->create([
            'created_by' => $owner->id,
        ]);
        $event->load('maintainers');

        $queryCount = 0;
        DB::listen(function () use (&$queryCount): void {
            $queryCount++;
        });

        $this->assertTrue($event->isMaintainedBy($maintainer));
        $this->assertSame(0, $queryCount);
    }

    #[Test]
    public function prime_maintained_by_batches_membership_for_many_events(): void
    {
        $owner = User::factory()->create();
        $maintainer = User::factory()->create();
        $stranger = User::factory()->create();

        $maintained = Event::factory()->public()->withMaintainer($maintainer)->create([
            'created_by' => $owner->id,
        ]);
        $other = Event::factory()->public()->create([
            'created_by' => $owner->id,
        ]);

        $queryCount = 0;
        DB::listen(function () use (&$queryCount): void {
            $queryCount++;
        });

        Event::primeMaintainedBy($maintainer, [(int) $maintained->id, (int) $other->id]);
        $afterPrime = $queryCount;

        $this->assertTrue($maintained->isMaintainedBy($maintainer));
        $this->assertFalse($other->isMaintainedBy($maintainer));
        $this->assertFalse($maintained->isMaintainedBy($stranger));
        $this->assertSame(1, $afterPrime);
        $this->assertSame($afterPrime + 1, $queryCount);
    }
}

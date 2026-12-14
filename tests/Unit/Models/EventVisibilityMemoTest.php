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
}

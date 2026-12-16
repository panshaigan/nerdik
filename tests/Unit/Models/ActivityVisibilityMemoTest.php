<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ActivityVisibilityMemoTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function find_visible_or_fail_memoizes_the_row_within_the_same_request(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create([
            'created_by' => $owner->id,
        ]);

        $queryCount = 0;
        DB::listen(function () use (&$queryCount): void {
            $queryCount++;
        });

        $first = Activity::findVisibleOrFail((int) $activity->id, $viewer);
        $queriesAfterFirst = $queryCount;
        $second = Activity::findVisibleOrFail((int) $activity->id, $viewer);
        $queriesAfterSecond = $queryCount;

        $this->assertTrue($first->is($second));
        $this->assertSame($queriesAfterFirst, $queriesAfterSecond);
    }

    #[Test]
    public function find_visible_shares_the_memo_with_find_visible_or_fail(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create([
            'created_by' => $owner->id,
        ]);

        $first = Activity::findVisibleOrFail((int) $activity->id, $viewer);

        $queryCount = 0;
        DB::listen(function () use (&$queryCount): void {
            $queryCount++;
        });

        $second = Activity::findVisible((int) $activity->id, $viewer);

        $this->assertTrue($first->is($second));
        $this->assertSame(0, $queryCount);
    }

    #[Test]
    public function remember_visible_seeds_the_request_memo_without_a_lookup(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create([
            'created_by' => $owner->id,
        ]);
        $activity->loadMissing('slot');

        Activity::rememberVisible($activity, $viewer);

        $queryCount = 0;
        DB::listen(function () use (&$queryCount): void {
            $queryCount++;
        });

        $memoized = Activity::findVisibleOrFail((int) $activity->id, $viewer);

        $this->assertTrue($activity->is($memoized));
        $this->assertTrue($memoized->relationLoaded('slot'));
        $this->assertSame(0, $queryCount);
    }

    #[Test]
    public function is_visible_to_uses_the_request_memo(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create([
            'created_by' => $owner->id,
        ]);

        Activity::findVisibleOrFail((int) $activity->id, $viewer);

        $queryCount = 0;
        DB::listen(function () use (&$queryCount): void {
            $queryCount++;
        });

        $this->assertTrue($activity->isVisibleTo($viewer));
        $this->assertSame(0, $queryCount);
    }
}

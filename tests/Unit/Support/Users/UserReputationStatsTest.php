<?php

namespace Tests\Unit\Support\Users;

use App\Models\Activity;
use App\Models\ActivityUser;
use App\Models\User;
use App\Models\UserHostBan;
use App\Support\Users\UserReputationStats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserReputationStatsTest extends TestCase
{
    use RefreshDatabase;

    public function test_for_user_memoizes_counts_within_the_same_request(): void
    {
        $user = User::factory()->create();
        $hostA = User::factory()->create();
        $hostB = User::factory()->create();
        UserHostBan::query()->create([
            'host_user_id' => $hostA->id,
            'banned_user_id' => $user->id,
        ]);
        UserHostBan::query()->create([
            'host_user_id' => $hostB->id,
            'banned_user_id' => $user->id,
        ]);
        $activity = Activity::factory()->create(['created_by' => $hostA->id]);
        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $user->id,
            'is_absent' => true,
            'deleted_at' => null,
        ]);

        $stats = app(UserReputationStats::class);
        $queryCountBefore = 0;
        DB::listen(function () use (&$queryCountBefore): void {
            $queryCountBefore++;
        });

        $first = $stats->forUser($user);
        $queriesAfterFirst = $queryCountBefore;
        $second = $stats->forUser($user);
        $queriesAfterSecond = $queryCountBefore;

        $this->assertSame($first, $second);
        $this->assertTrue($first['show_warning']);
        $this->assertSame(2, $first['ban_count']);
        $this->assertSame(1, $first['absence_count']);
        $this->assertSame($queriesAfterFirst, $queriesAfterSecond);
    }
}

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

    public function test_forget_for_user_ids_allows_requery_after_mutation(): void
    {
        $user = User::factory()->create();
        $stats = app(UserReputationStats::class);

        $this->assertFalse($stats->shouldShowWarning($user));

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

        $this->assertFalse($stats->shouldShowWarning($user));

        $stats->forgetForUserIds([(int) $user->id]);

        $this->assertTrue($stats->shouldShowWarning($user));
        $this->assertSame(2, $stats->distinctHostBanCount($user));
    }

    public function test_prime_for_user_ids_batches_ban_and_absence_counts(): void
    {
        $users = User::factory()->count(3)->create();
        $host = User::factory()->create();
        foreach ($users as $user) {
            UserHostBan::query()->create([
                'host_user_id' => $host->id,
                'banned_user_id' => $user->id,
            ]);
        }

        $stats = app(UserReputationStats::class);
        $queryCount = 0;
        DB::listen(function () use (&$queryCount): void {
            $queryCount++;
        });

        $stats->primeForUserIds($users->pluck('id')->all());
        $queriesAfterPrime = $queryCount;

        foreach ($users as $user) {
            $stats->forUser($user);
        }

        $this->assertSame(2, $queriesAfterPrime);
        $this->assertSame($queriesAfterPrime, $queryCount);
        $this->assertSame(1, $stats->forUser($users[0])['ban_count']);
    }
}

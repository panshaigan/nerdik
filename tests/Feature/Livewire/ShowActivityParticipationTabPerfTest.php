<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire;

use App\Livewire\Activities\ShowActivityParticipationTab;
use App\Models\Activity;
use App\Models\ActivityUser;
use App\Models\ActivityWaitlistEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class ShowActivityParticipationTabPerfTest extends TestCase
{
    use RefreshDatabase;

    public function test_roster_reputation_stats_use_batched_queries_not_per_user(): void
    {
        $host = User::factory()->create();
        $activity = Activity::factory()->create([
            'created_by' => $host->id,
            'updated_by' => $host->id,
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'max_participants' => 40,
        ]);

        $rosterUsers = User::factory()->count(8)->create();
        foreach ($rosterUsers as $user) {
            ActivityUser::query()->create([
                'activity_id' => $activity->id,
                'user_id' => $user->id,
            ]);
        }

        ActivityWaitlistEntry::query()->create([
            'activity_id' => $activity->id,
            'user_id' => User::factory()->create()->id,
        ]);

        $banAggregateQueries = 0;
        $perUserBanSelectQueries = 0;

        DB::listen(function ($query) use (&$banAggregateQueries, &$perUserBanSelectQueries): void {
            $sql = mb_strtolower($query->sql);
            if (! str_contains($sql, 'user_host_bans')) {
                return;
            }

            if (str_contains($sql, 'group by') || str_contains($sql, 'aggregate')) {
                $banAggregateQueries++;

                return;
            }

            if (str_contains($sql, 'banned_user_id')) {
                $perUserBanSelectQueries++;
            }
        });

        Livewire::actingAs($host)
            ->test(ShowActivityParticipationTab::class, ['activityId' => $activity->id])
            ->assertSuccessful()
            ->assertSeeHtml('data-ui="activity-show-participation"');

        $this->assertSame(1, $banAggregateQueries);
        $this->assertLessThanOrEqual(1, $perUserBanSelectQueries);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire;

use App\Livewire\Activities\ShowActivity;
use App\Models\Activity;
use App\Models\ActivityUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class ShowActivityShellAfterParticipationTest extends TestCase
{
    use RefreshDatabase;

    public function test_shell_does_not_eager_load_roster_after_participation_tab_was_mounted(): void
    {
        $host = User::factory()->create();
        $member = User::factory()->create();
        $activity = Activity::factory()->create([
            'created_by' => $host->id,
            'updated_by' => $host->id,
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
        ]);

        foreach (User::factory()->count(4)->create() as $user) {
            ActivityUser::query()->create([
                'activity_id' => $activity->id,
                'user_id' => $user->id,
            ]);
        }

        $component = Livewire::actingAs($member)
            ->test(ShowActivity::class, ['activity' => $activity])
            ->set('tab', 'participation')
            ->set('tab', 'info');

        $mediaQueries = 0;
        DB::listen(function ($query) use (&$mediaQueries): void {
            $sql = mb_strtolower($query->sql);
            if (str_contains($sql, 'from "media"')) {
                $mediaQueries++;
            }
        });

        $component->call('addInterest');

        // Shell may load the host avatar once; roster badges stay on the participation tab child.
        $this->assertLessThanOrEqual(1, $mediaQueries);
    }
}

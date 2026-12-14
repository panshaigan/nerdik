<?php

declare(strict_types=1);

namespace Tests\Feature\Browse;

use App\Livewire\Browse\BrowseEvents;
use App\Models\Activity;
use App\Models\ActivityType;
use App\Models\ActivityUser;
use App\Models\Event;
use App\Models\Slot;
use App\Models\User;
use App\Models\UserHostBan;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class BrowseEventsListingPerfTest extends TestCase
{
    use RefreshDatabase;

    public function test_deferred_search_shell_skips_listing_cards_on_first_paint(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-05-01 12:00:00', 'UTC'));

        $owner = User::factory()->create();
        Event::factory()->public()->create([
            'created_by' => $owner->id,
            'name' => 'Deferred Shell Hidden Event',
            'starts_at' => Carbon::parse('2026-05-10 12:00:00', 'UTC'),
            'ends_at' => Carbon::parse('2026-05-10 18:00:00', 'UTC'),
        ]);

        Livewire::actingAs($owner)
            ->test(BrowseEvents::class, ['eagerBrowseListings' => false])
            ->assertSeeHtml('data-ui="browse-events-listings-placeholder"')
            ->assertDontSee('Deferred Shell Hidden Event');

        Carbon::setTestNow();
    }

    public function test_render_does_not_issue_per_host_reputation_queries(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-05-01 12:00:00', 'UTC'));

        $viewer = User::factory()->create();
        $hosts = User::factory()->count(4)->create();
        $banIssuer = User::factory()->create();
        $rpg = ActivityType::query()->where('slug', ActivityType::SLUG_RPG)->first()
            ?? ActivityType::factory()->create(['slug' => ActivityType::SLUG_RPG]);

        $activityNames = [];
        foreach ($hosts as $index => $host) {
            UserHostBan::query()->create([
                'host_user_id' => $banIssuer->id,
                'banned_user_id' => $host->id,
            ]);
            ActivityUser::query()->create([
                'activity_id' => Activity::factory()->create(['created_by' => $host->id])->id,
                'user_id' => $host->id,
                'is_absent' => true,
                'deleted_at' => null,
            ]);

            $event = Event::factory()->public()->create([
                'created_by' => $host->id,
                'starts_at' => Carbon::parse('2026-05-10 12:00:00', 'UTC'),
                'ends_at' => Carbon::parse('2026-05-10 18:00:00', 'UTC'),
            ]);
            $name = 'Browse Perf Activity '.$index;
            $activityNames[] = $name;
            $activity = Activity::factory()->scheduled()->create([
                'created_by' => $host->id,
                'updated_by' => $host->id,
                'activity_type_id' => $rpg->id,
                'name' => $name,
                'starts_at' => Carbon::parse('2026-05-10 12:00:00', 'UTC'),
                'ends_at' => Carbon::parse('2026-05-10 16:00:00', 'UTC'),
            ]);
            Slot::factory()->create([
                'event_id' => $event->id,
                'activity_id' => $activity->id,
                'created_by' => $host->id,
                'starts_at' => Carbon::parse('2026-05-10 12:00:00', 'UTC'),
                'ends_at' => Carbon::parse('2026-05-10 16:00:00', 'UTC'),
            ]);
        }

        $banAggregateQueries = 0;
        $absenceAggregateQueries = 0;
        DB::listen(function ($query) use (&$banAggregateQueries, &$absenceAggregateQueries): void {
            $sql = mb_strtolower($query->sql);
            if (str_contains($sql, 'user_host_bans')) {
                $banAggregateQueries++;
            }
            if (
                str_contains($sql, 'activity_user')
                && str_contains($sql, 'aggregate')
                && str_contains($sql, 'group by')
            ) {
                $absenceAggregateQueries++;
            }
        });

        $component = Livewire::withoutLazyLoading()
            ->actingAs($viewer)
            ->test(BrowseEvents::class, ['only_activities' => true])
            ->assertSuccessful();

        foreach ($activityNames as $name) {
            $component->assertSee($name);
        }

        // Batched prime: one ban aggregate + one absence aggregate (not 2 × host count).
        $this->assertSame(1, $banAggregateQueries);
        $this->assertSame(1, $absenceAggregateQueries);

        Carbon::setTestNow();
    }
}

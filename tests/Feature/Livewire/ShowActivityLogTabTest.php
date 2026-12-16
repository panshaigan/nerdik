<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire;

use App\Enums\ParticipationMode;
use App\Livewire\Activities\ShowActivity;
use App\Livewire\Activities\ShowActivityLogTab;
use App\Models\Activity;
use App\Models\Event;
use App\Models\Slot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ShowActivityLogTabTest extends TestCase
{
    use RefreshDatabase;

    public function test_host_sees_log_tab_and_can_open_it(): void
    {
        $host = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create([
            'created_by' => $host->id,
            'participation_mode' => ParticipationMode::Open,
            'starts_at' => now()->addWeek(),
            'ends_at' => now()->addWeek()->addHours(3),
        ]);

        Livewire::actingAs($host)
            ->test(ShowActivity::class, ['activity' => $activity])
            ->assertViewHas('canViewActivityLog', true)
            ->assertSee(__('ui.activities.timeline.tab'))
            ->set('tab', 'log')
            ->assertSet('tab', 'log')
            ->assertSeeHtml('data-ui="activity-show-log"');
    }

    public function test_participant_does_not_see_log_tab(): void
    {
        $host = User::factory()->create();
        $member = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create([
            'created_by' => $host->id,
            'starts_at' => now()->addWeek(),
            'ends_at' => now()->addWeek()->addHours(3),
        ]);

        Livewire::actingAs($member)
            ->test(ShowActivity::class, ['activity' => $activity])
            ->assertViewHas('canViewActivityLog', false)
            ->assertDontSee(__('ui.activities.timeline.tab'));
    }

    public function test_unauthorized_tab_query_snaps_back_to_info(): void
    {
        $host = User::factory()->create();
        $member = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create([
            'created_by' => $host->id,
            'starts_at' => now()->addWeek(),
            'ends_at' => now()->addWeek()->addHours(3),
        ]);

        Livewire::actingAs($member)
            ->withQueryParams(['tab' => 'log'])
            ->test(ShowActivity::class, ['activity' => $activity])
            ->assertSet('tab', 'info');
    }

    public function test_event_organizer_sees_log_tab_for_scheduled_activity(): void
    {
        $organizer = User::factory()->organizer()->create();
        $host = User::factory()->create();
        $event = Event::factory()->create([
            'created_by' => $organizer->id,
            'updated_by' => $organizer->id,
        ]);
        $activity = Activity::factory()->scheduled()->create([
            'created_by' => $host->id,
            'updated_by' => $host->id,
        ]);
        Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $activity->id,
            'created_by' => $organizer->id,
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addHours(3),
        ]);

        Livewire::actingAs($organizer)
            ->test(ShowActivity::class, ['activity' => $activity])
            ->assertViewHas('canViewActivityLog', true);
    }

    public function test_log_tab_component_rejects_non_managers(): void
    {
        $host = User::factory()->create();
        $member = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create([
            'created_by' => $host->id,
            'starts_at' => now()->addWeek(),
            'ends_at' => now()->addWeek()->addHours(3),
        ]);

        Livewire::actingAs($member)
            ->test(ShowActivityLogTab::class, ['activityId' => $activity->id])
            ->assertForbidden();
    }
}

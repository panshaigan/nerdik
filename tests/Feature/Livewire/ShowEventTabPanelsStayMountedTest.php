<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire;

use App\Livewire\Events\ShowEvent;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ShowEventTabPanelsStayMountedTest extends TestCase
{
    use RefreshDatabase;

    public function test_mounted_tabs_track_visited_panels_without_unmounting_prior_tabs(): void
    {
        $event = Event::factory()->public()->create();

        Livewire::test(ShowEvent::class, ['event' => $event])
            ->assertSet('mountedTabs', ['plan'])
            ->set('tab', 'map')
            ->assertSet('mountedTabs', ['plan', 'map']);
    }

    public function test_unmounted_tabs_include_centered_loading_placeholders(): void
    {
        $user = User::factory()->create();
        $event = Event::factory()->public()->create(['created_by' => $user->id]);

        $html = Livewire::actingAs($user)
            ->test(ShowEvent::class, ['event' => $event])
            ->html();

        $this->assertStringContainsString('data-ui="event-show-tab-map-loading"', $html);
        $this->assertStringContainsString('data-ui="event-show-tab-discussion-loading"', $html);
        $this->assertStringNotContainsString('data-ui="event-show-tab-plan-loading"', $html);
        $this->assertStringContainsString('data-preserve-scroll', $html);
    }

    public function test_plan_tab_panel_remains_in_dom_after_switching_away_and_back(): void
    {
        $user = User::factory()->create();
        $event = Event::factory()->create(['created_by' => $user->id]);

        $component = Livewire::actingAs($user)
            ->test(ShowEvent::class, ['event' => $event]);

        $this->assertStringContainsString('event-plan-', $component->html());

        $component->set('tab', 'map');

        $htmlAfterReturn = $component->html();

        $this->assertStringContainsString('event-plan-', $htmlAfterReturn);
        $this->assertStringContainsString('event-map-', $htmlAfterReturn);
    }
}

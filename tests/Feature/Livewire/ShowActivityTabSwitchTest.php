<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire;

use App\Livewire\Activities\ShowActivity;
use App\Models\Activity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ShowActivityTabSwitchTest extends TestCase
{
    use RefreshDatabase;

    public function test_tab_panels_stay_in_dom_when_switching_tabs(): void
    {
        $activity = Activity::factory()->selfHosted()->create();

        $component = Livewire::test(ShowActivity::class, ['activity' => $activity])
            ->assertSet('tab', 'info')
            ->assertSet('mountedTabs', ['info']);

        $infoHtml = $component->html();
        $this->assertStringContainsString('data-ui="activity-show-tab-info"', $infoHtml);
        $this->assertStringContainsString('data-ui="activity-show-tab-participation"', $infoHtml);
        $this->assertStringNotContainsString('data-ui="activity-show-participation"', $infoHtml);

        $component->set('tab', 'participation')
            ->assertSet('tab', 'participation')
            ->assertSet('mountedTabs', ['info', 'participation']);

        $html = $component->html();

        $this->assertStringContainsString('data-ui="activity-show-tab-info"', $html);
        $this->assertStringContainsString('data-ui="activity-show-tab-participation"', $html);
        $this->assertStringContainsString('data-ui="activity-show-participation"', $html);
        $this->assertStringContainsString('data-preserve-scroll', $html);
    }

    public function test_participation_tab_query_is_applied_on_mount(): void
    {
        $activity = Activity::factory()->selfHosted()->create();

        Livewire::withQueryParams(['tab' => 'participation'])
            ->test(ShowActivity::class, ['activity' => $activity])
            ->assertSet('tab', 'participation')
            ->assertSet('mountedTabs', ['participation'])
            ->assertSeeHtml('data-ui="activity-show-participation"')
            ->assertDontSeeHtml('data-ui="activity-show-info"');
    }

    public function test_invalid_tab_normalizes_to_info(): void
    {
        $activity = Activity::factory()->selfHosted()->create();

        Livewire::test(ShowActivity::class, ['activity' => $activity])
            ->set('tab', 'not-a-real-tab')
            ->assertSet('tab', 'info');
    }

    public function test_unmounted_tabs_include_centered_loading_placeholders(): void
    {
        $host = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create(['created_by' => $host->id]);

        $html = Livewire::actingAs($host)
            ->test(ShowActivity::class, ['activity' => $activity])
            ->html();

        $this->assertStringContainsString('data-ui="activity-show-tab-participation-loading"', $html);
        $this->assertStringContainsString('data-ui="activity-show-tab-discussion-loading"', $html);
        $this->assertStringNotContainsString('data-ui="activity-show-tab-info-loading"', $html);
        $this->assertStringContainsString('data-preserve-scroll', $html);
    }
}

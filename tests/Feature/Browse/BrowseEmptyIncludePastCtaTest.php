<?php

declare(strict_types=1);

namespace Tests\Feature\Browse;

use App\Livewire\Browse\BrowseEvents;
use App\Models\Event;
use App\Models\Place;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

final class BrowseEmptyIncludePastCtaTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_results_offer_include_past_when_past_is_excluded(): void
    {
        $owner = User::factory()->create();
        $place = Place::factory()->venue()->create([
            'latitude' => 51.11,
            'longitude' => 17.03,
        ]);

        $startsAt = now()->subDays(10)->setSecond(0);
        $endsAt = (clone $startsAt)->addHours(5);

        $pastEvent = Event::factory()->public()->create([
            'created_by' => $owner->id,
            'name' => 'Past Only Empty State Con',
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
        ]);
        $pastEvent->places()->attach($place->id);

        Livewire::withoutLazyLoading()
            ->test(BrowseEvents::class, ['eagerBrowseListings' => true])
            ->assertDontSee('Past Only Empty State Con')
            ->assertSee(__('ui.browse.no_events_or_activities'))
            ->assertSee(__('ui.browse.search_past_events'))
            ->assertSeeHtml('data-ui="browse-empty-include-past"')
            ->set('include_past_events', true)
            ->assertSet('include_past_events', true)
            ->assertSee('Past Only Empty State Con')
            ->assertDontSeeHtml('data-ui="browse-empty-include-past"');
    }

    public function test_include_past_cta_hidden_when_past_already_included(): void
    {
        Livewire::withoutLazyLoading()
            ->test(BrowseEvents::class, [
                'eagerBrowseListings' => true,
                'include_past_events' => true,
            ])
            ->assertSee(__('ui.browse.no_events_or_activities'))
            ->assertDontSeeHtml('data-ui="browse-empty-include-past"')
            ->assertDontSee(__('ui.browse.search_past_events'));
    }
}

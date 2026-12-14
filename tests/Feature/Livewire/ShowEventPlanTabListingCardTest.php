<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire;

use App\Livewire\Events\EventShowPlanTab;
use App\Models\Activity;
use App\Models\Event;
use App\Models\Place;
use App\Models\Slot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ShowEventPlanTabListingCardTest extends TestCase
{
    use RefreshDatabase;

    public function test_occupied_slot_uses_listing_card_with_slot_time_and_location_meta(): void
    {
        $user = User::factory()->create();
        $venue = Place::factory()->venue()->create(['name' => 'Convention Hall']);
        $event = Event::factory()->public()->create(['created_by' => $user->id]);
        $event->places()->attach($venue->id);

        $activity = Activity::factory()->scheduled()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'name' => 'Listing Card Plan Activity',
        ]);

        $startsAt = now()->addDay()->setTime(14, 30);
        $endsAt = now()->addDay()->setTime(16, 0);

        Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $activity->id,
            'created_by' => $user->id,
            'name' => 'Main Stage',
            'place_id' => $venue->id,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
        ]);

        Livewire::withoutLazyLoading()
            ->actingAs($user)
            ->test(EventShowPlanTab::class, ['eagerPlanSlots' => true, 'eventId' => $event->id,
                'shellInterestedActivityIds' => [],
            ])
            ->assertSee('Listing Card Plan Activity')
            ->assertSeeHtml('ui-listing-card__media')
            ->assertSee('Main Stage')
            ->assertSee(format_in_user_tz($startsAt, 'H:i'))
            ->assertDontSeeHtml('data-ui="activity-card-parent-event"')
            ->assertDontSeeHtml('ui-listing-card__tool--accent')
            ->assertSeeHtml('data-ui="event-show-slot-edit"')
            ->assertSeeHtml('data-ui="event-show-slot-manage-');
    }
}

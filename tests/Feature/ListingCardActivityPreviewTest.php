<?php

namespace Tests\Feature;

use App\Enums\ParticipationMode;
use App\Livewire\Browse\BrowseActivities;
use App\Livewire\Browse\ListingActivityPreviewModal;
use App\Livewire\Dashboard\Dashboard;
use App\Models\Activity;
use App\Models\ActivityUser;
use App\Models\City;
use App\Models\CityTranslation;
use App\Models\Country;
use App\Models\Event;
use App\Models\EventEnrollmentWindow;
use App\Models\Place;
use App\Models\Slot;
use App\Models\Tag;
use App\Models\TagCategory;
use App\Models\TagTranslation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ListingCardActivityPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_listing_card_badge_area_allows_pointer_events_above_preview_overlay(): void
    {
        $owner = User::factory()->create(['nickname' => 'Overlay Host']);
        $event = Event::factory()->public()->create(['created_by' => $owner->id]);
        $activity = Activity::factory()->scheduled()->create([
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
        ]);

        $game = TagCategory::factory()->create(['key' => 'game']);
        $tag = Tag::factory()->create(['tag_category_id' => $game->id]);
        TagTranslation::factory()->create([
            'tag_id' => $tag->id,
            'locale' => 'en',
            'label' => 'Sword & Sorcery',
        ]);
        $activity->tags()->attach([$tag->id]);

        Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $activity->id,
        ]);

        Livewire::withoutLazyLoading()
            ->actingAs($owner)
            ->test(BrowseActivities::class)
            ->assertSee('Overlay Host')
            ->assertSeeHtml('pointer-events-none absolute left-2 top-2 z-20')
            ->assertSeeHtml('pointer-events-auto w-fit max-w-full')
            ->assertSeeHtml('data-ui="listing-host-contact-trigger"')
            ->assertDontSeeHtml('data-ui="user-badge-contact"')
            ->assertDontSeeHtml('data-ui="organization-badge-contact"')
            ->assertSee('Sword & Sorcery')
            ->assertDontSee('Sword &amp; Sorcery');
    }

    public function test_listing_card_shows_kind_label_host_badge_and_parent_event_link(): void
    {
        $owner = User::factory()->create(['nickname' => 'Card Host Nick']);
        $event = Event::factory()->public()->create([
            'created_by' => $owner->id,
            'name' => 'Parent Event For Card',
        ]);
        $activity = Activity::factory()->scheduled()->create([
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
            'name' => 'Scheduled Card Activity',
        ]);

        Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $activity->id,
        ]);

        Livewire::withoutLazyLoading()
            ->actingAs($owner)
            ->test(BrowseActivities::class)
            ->assertSee('Card Host Nick')
            ->assertSee('Parent Event For Card')
            ->assertSeeHtml(route('events.show', $event));
    }

    public function test_listing_card_shows_edit_for_admin_who_is_not_owner(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $event = Event::factory()->public()->create(['created_by' => $owner->id]);
        $activity = Activity::factory()->scheduled()->create([
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
            'name' => 'Admin Edit Activity',
        ]);

        Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $activity->id,
        ]);

        Livewire::withoutLazyLoading()
            ->actingAs($admin)
            ->test(BrowseActivities::class)
            ->assertSeeHtml('data-ui="activity-card-edit"');
    }

    public function test_listing_card_uses_preview_button_instead_of_navigate_link(): void
    {
        $owner = User::factory()->create();
        $event = Event::factory()->public()->create(['created_by' => $owner->id]);
        $activity = Activity::factory()->scheduled()->create([
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
            'description' => 'Listing card preview description marker',
        ]);

        Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $activity->id,
        ]);

        $activityId = (int) $activity->id;

        Livewire::withoutLazyLoading()
            ->actingAs($owner)
            ->test(BrowseActivities::class)
            ->assertSeeHtml('$dispatch(\'open-listing-activity-preview\', { activityId: '.$activityId.' })')
            ->assertSeeHtml('href="'.route('activities.show', $activity).'"')
            ->assertDontSeeHtml('data-ui="activity-card-link"');
    }

    public function test_open_listing_activity_preview_shows_description_and_details_link(): void
    {
        $host = User::factory()->create(['nickname' => 'Preview Host Nick']);
        $viewer = User::factory()->create();
        $host->profile()->update(['timezone' => 'UTC']);
        $viewer->profile()->update(['timezone' => 'UTC']);
        $event = Event::factory()->public()->create(['created_by' => $host->id]);
        $city = $this->createCity('Wroclaw');
        $venue = Place::factory()->venue()->create([
            'name' => 'Preview Venue',
            'city_id' => $city->id,
        ]);
        $room = Place::factory()->room($venue)->create(['name' => 'Room B']);
        $startsAt = now()->addDay()->setTime(10, 0);
        $endsAt = (clone $startsAt)->setTime(12, 0);
        $activity = Activity::factory()->scheduled()->create([
            'created_by' => $host->id,
            'updated_by' => $host->id,
            'description' => 'Unique preview body for listing modal',
        ]);

        Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $activity->id,
            'place_id' => $room->id,
            'name' => 'Slot Alpha',
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
        ]);

        Livewire::withoutLazyLoading()
            ->actingAs($viewer)
            ->test(ListingActivityPreviewModal::class)
            ->call('handleOpenListingActivityPreview', $activity->id)
            ->assertSet('activityPreviewModalOpen', true)
            ->assertSet('previewActivityId', $activity->id)
            ->assertSee('Unique preview body for listing modal')
            ->assertSee('Preview Host Nick')
            ->assertSeeHtml('data-ui="event-activity-preview-host"')
            ->assertSeeHtml('wire:key="user-badge-contact-'.$host->id.'-'.$activity->id.'-0-late-0"')
            ->assertSee('Slot Alpha')
            ->assertSee('Preview Venue (Wroclaw)')
            ->assertDontSee('Preview Venue · Room B')
            ->assertSee('10:00')
            ->assertSeeHtml('href="'.route('activities.show', $activity).'"')
            ->assertSee(__('ui.activities.show_details'))
            ->assertSeeHtml('data-ui="overlay-sheet"')
            ->assertSeeHtml('data-ui="overlay-sticky-tabs"')
            ->assertSeeHtml('data-ui="event-activity-preview-actions"');
    }

    public function test_listing_activity_preview_shows_participation_tab_when_enrollment_window_is_open(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $event = Event::factory()->public()->create([
            'created_by' => $owner->id,
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDays(2),
        ]);
        $activity = Activity::factory()->scheduled()->create([
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
            'participation_mode' => ParticipationMode::Open,
            'max_participants' => 4,
        ]);

        Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $activity->id,
            'starts_at' => now()->addDay()->setTime(10, 0),
            'ends_at' => now()->addDay()->setTime(12, 0),
        ]);

        EventEnrollmentWindow::factory()->create([
            'event_id' => $event->id,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHour(),
            'max_activities_per_user' => 2,
            'max_allowed_participants_per_activity' => 4,
            'accumulative_activities' => false,
            'created_by' => $owner->id,
        ]);

        Livewire::withoutLazyLoading()
            ->actingAs($viewer)
            ->test(ListingActivityPreviewModal::class)
            ->call('handleOpenListingActivityPreview', $activity->id)
            ->assertSeeHtml('data-ui="event-activity-preview-tab-participation"')
            ->assertSeeHtml('wire:target="joinPreviewActivity"');
    }

    public function test_listing_activity_preview_hides_participation_tab_when_enrollment_window_is_closed(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $event = Event::factory()->public()->create([
            'created_by' => $owner->id,
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDays(2),
        ]);
        $activity = Activity::factory()->scheduled()->create([
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
            'participation_mode' => ParticipationMode::Open,
            'max_participants' => 4,
        ]);

        Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $activity->id,
            'starts_at' => now()->addDay()->setTime(10, 0),
            'ends_at' => now()->addDay()->setTime(12, 0),
        ]);

        EventEnrollmentWindow::factory()->create([
            'event_id' => $event->id,
            'starts_at' => now()->subDays(2),
            'ends_at' => now()->subDay(),
            'max_activities_per_user' => 2,
            'max_allowed_participants_per_activity' => 4,
            'accumulative_activities' => false,
            'created_by' => $owner->id,
        ]);

        Livewire::withoutLazyLoading()
            ->actingAs($viewer)
            ->test(ListingActivityPreviewModal::class)
            ->call('handleOpenListingActivityPreview', $activity->id)
            ->assertDontSeeHtml('data-ui="event-activity-preview-tab-participation"')
            ->assertDontSeeHtml('wire:target="joinPreviewActivity"');
    }

    public function test_listing_self_hosted_preview_shows_participation_tab_without_enrollment_window(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $startsAt = now()->addDay()->setTime(10, 0);
        $activity = Activity::factory()->create([
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'participation_mode' => ParticipationMode::Open,
            'max_participants' => 4,
            'starts_at' => $startsAt,
            'ends_at' => (clone $startsAt)->addHours(2),
        ]);

        Livewire::withoutLazyLoading()
            ->actingAs($viewer)
            ->test(ListingActivityPreviewModal::class)
            ->call('handleOpenListingActivityPreview', $activity->id)
            ->assertSeeHtml('data-ui="event-activity-preview-tab-participation"')
            ->assertSeeHtml('wire:target="joinPreviewActivity"');

        Livewire::withoutLazyLoading()
            ->actingAs($viewer)
            ->test(ListingActivityPreviewModal::class)
            ->call('handleOpenListingActivityPreview', $activity->id)
            ->assertSeeHtml('data-ui="event-activity-preview-tab-participation"')
            ->assertSeeHtml('wire:target="joinPreviewActivity"');
    }

    public function test_guest_sees_join_login_link_on_self_hosted_preview(): void
    {
        $owner = User::factory()->create();
        $startsAt = now()->addDay()->setTime(10, 0);
        $activity = Activity::factory()->create([
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'participation_mode' => ParticipationMode::Open,
            'max_participants' => 4,
            'starts_at' => $startsAt,
            'ends_at' => (clone $startsAt)->addHours(2),
        ]);

        Livewire::withoutLazyLoading()
            ->test(ListingActivityPreviewModal::class)
            ->call('handleOpenListingActivityPreview', $activity->id)
            ->assertSeeHtml('data-ui="event-activity-preview-tab-participation"')
            ->assertSeeHtml('data-ui="event-activity-preview-guest-join"')
            ->assertSee(route('login'), false)
            ->assertDontSeeHtml('wire:target="joinPreviewActivity"');
    }

    public function test_listing_self_hosted_preview_join_updates_roster_count(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create(['nickname' => 'Preview Joiner Nick']);
        $startsAt = now()->addDay()->setTime(10, 0);
        $activity = Activity::factory()->create([
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'participation_mode' => ParticipationMode::Open,
            'max_participants' => 4,
            'starts_at' => $startsAt,
            'ends_at' => (clone $startsAt)->addHours(2),
        ]);

        Livewire::withoutLazyLoading()
            ->actingAs($viewer)
            ->test(ListingActivityPreviewModal::class)
            ->call('handleOpenListingActivityPreview', $activity->id)
            ->call('joinPreviewActivity')
            ->assertSet('activityPreviewTab', 'participation')
            ->assertSeeHtml('data-ui="event-activity-preview-tab-participation"')
            ->assertSeeHtml('data-ui="event-activity-preview-participants"')
            ->assertSee('Preview Joiner Nick')
            ->assertSeeHtml('wire:target="leavePreviewActivity"');

        $this->assertTrue(ActivityUser::query()
            ->where('activity_id', $activity->id)
            ->where('user_id', $viewer->id)
            ->exists());
    }

    public function test_dashboard_feed_opens_activity_preview_modal(): void
    {
        $owner = User::factory()->create();
        $event = Event::factory()->public()->create([
            'created_by' => $owner->id,
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDays(2),
        ]);
        $activity = Activity::factory()->scheduled()->create([
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
            'description' => 'Dashboard feed preview description',
        ]);

        Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $activity->id,
            'starts_at' => now()->addDay()->setTime(10, 0),
            'ends_at' => now()->addDay()->setTime(12, 0),
        ]);

        Livewire::withoutLazyLoading()
            ->actingAs($owner)
            ->test(ListingActivityPreviewModal::class)
            ->call('handleOpenListingActivityPreview', $activity->id)
            ->assertSet('activityPreviewModalOpen', true)
            ->assertSee('Dashboard feed preview description');
    }

    public function test_draft_owner_listing_card_hides_details_link_and_modal_shows_edit(): void
    {
        $owner = User::factory()->create();
        $startsAt = now()->addDay()->setTime(10, 0);
        $endsAt = (clone $startsAt)->addHours(2);
        $activity = Activity::factory()->create([
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
            'hosting_mode' => Activity::HOSTING_MODE_DRAFT,
            'name' => 'Draft Dashboard Activity',
            'description' => 'Draft preview body for owner modal',
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
        ]);

        Livewire::withoutLazyLoading()
            ->actingAs($owner)
            ->test(Dashboard::class)
            ->assertSee('Draft Dashboard Activity')
            ->assertDontSeeHtml('data-ui="activity-card-open-details"');

        Livewire::withoutLazyLoading()
            ->actingAs($owner)
            ->test(ListingActivityPreviewModal::class)
            ->call('handleOpenListingActivityPreview', $activity->id)
            ->assertSet('activityPreviewModalOpen', true)
            ->assertSee('Draft preview body for owner modal')
            ->assertSee(__('ui.activities.edit_activity'))
            ->assertDontSee(__('ui.activities.show_details'))
            ->assertDontSeeHtml('data-ui="event-activity-preview-tab-participation"')
            ->assertSeeHtml('activities/'.$activity->slug.'/edit');
    }

    private function createCity(string $name): City
    {
        $country = Country::query()->create(['iso_alpha2' => 'PL']);
        $city = City::factory()->create([
            'country_id' => $country->id,
        ]);
        CityTranslation::query()->create([
            'city_id' => $city->id,
            'locale' => app()->getLocale(),
            'name' => $name,
        ]);

        return $city;
    }
}

<?php

namespace Tests\Feature;

use App\Livewire\Activities\ManageActivityForm;
use App\Models\Activity;
use App\Models\ActivityType;
use App\Models\Event;
use App\Models\Slot;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ActivityPastActivityPrefillTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_lists_own_ended_activity_with_date_and_event_name(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $event = Event::factory()->create(['name' => 'Con Weekend']);
        $pastScheduled = Activity::factory()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'name' => 'Board Game Night',
            'hosting_mode' => Activity::HOSTING_MODE_SCHEDULED_ON_EVENT,
        ]);
        Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $pastScheduled->id,
            'starts_at' => now()->subDays(2),
            'ends_at' => now()->subDays(2)->addHours(2),
        ]);

        Activity::factory()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'name' => 'Future Session',
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addHours(2),
        ]);

        Activity::factory()->create([
            'created_by' => $other->id,
            'updated_by' => $other->id,
            'name' => 'Stranger Past',
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->subDay()->addHours(2),
        ]);

        $component = Livewire::actingAs($user)->test(ManageActivityForm::class);

        $component
            ->assertViewHas('showPastActivityPrefillPicker', true)
            ->assertSeeHtml('data-ui="activity-past-prefill"')
            ->assertDontSeeHtml('data-past-activity-prefill-locked');

        $results = $component->instance()->searchPastActivitiesForPrefill('');
        $this->assertCount(1, $results);
        $this->assertSame($pastScheduled->id, $results[0]['id']);
        $this->assertStringContainsString('Board Game Night (Con Weekend,', $results[0]['label']);
    }

    public function test_past_activity_prefill_label_uses_date_only_when_no_event(): void
    {
        $user = User::factory()->create();
        $startsAt = now()->subDays(3)->setTime(14, 30);
        Activity::factory()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'name' => 'Solo Session',
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addHours(2),
        ]);

        $results = Livewire::actingAs($user)
            ->test(ManageActivityForm::class)
            ->instance()
            ->searchPastActivitiesForPrefill('');

        $this->assertCount(1, $results);
        $this->assertSame(
            'Solo Session ('.format_in_user_tz($startsAt, 'Y-m-d H:i').')',
            $results[0]['label'],
        );
    }

    public function test_picker_hidden_when_user_has_no_ended_activities(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(ManageActivityForm::class)
            ->assertViewHas('showPastActivityPrefillPicker', false)
            ->assertDontSeeHtml('data-ui="activity-past-prefill"');
    }

    public function test_load_from_past_activity_prefills_without_copy_suffix(): void
    {
        $user = User::factory()->create();
        $tag = Tag::factory()->create();
        $source = Activity::factory()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'name' => 'RPG Archive',
            'description' => '<p>Notes</p>',
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'starts_at' => now()->subDays(3),
            'ends_at' => now()->subDays(3)->addHours(3),
        ]);
        $source->tags()->attach($tag->id);

        Livewire::actingAs($user)
            ->test(ManageActivityForm::class)
            ->call('loadFromPastActivity', $source->id)
            ->assertSet('name', 'RPG Archive')
            ->assertSet('description', '<p>Notes</p>')
            ->assertSet('tag_ids', [(int) $tag->id])
            ->assertSet('duplicateSourceActivityId', $source->id)
            ->assertSet('past_activity_prefill_activity_id', $source->id)
            ->assertSet('past_activity_prefill_label', fn (string $label): bool => str_contains($label, 'RPG Archive'))
            ->assertSeeHtml('data-past-activity-prefill-locked');
    }

    public function test_clear_past_activity_prefill_resets_form_but_keeps_proposal_event(): void
    {
        $user = User::factory()->create();
        $event = Event::factory()->create([
            'name' => 'Festival',
            'starts_at' => now()->addDays(5),
            'ends_at' => now()->addDays(6),
        ]);

        $source = Activity::factory()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'name' => 'Old Session',
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'starts_at' => now()->subDays(2),
            'ends_at' => now()->subDays(2)->addHours(2),
        ]);

        Livewire::actingAs($user)
            ->withQueryParams(['proposal_event_id' => $event->id])
            ->test(ManageActivityForm::class)
            ->call('loadFromPastActivity', $source->id)
            ->assertSet('name', 'Old Session')
            ->call('clearPastActivityPrefill')
            ->assertSet('name', '')
            ->assertSet('past_activity_prefill_activity_id', null)
            ->assertSet('past_activity_prefill_label', '')
            ->assertDontSeeHtml('data-past-activity-prefill-locked')
            ->assertSet('proposal_event_id', $event->id)
            ->assertSet('hosting_mode', Activity::HOSTING_MODE_PROPOSED_TO_EVENT)
            ->assertSet('proposal_event_search', fn (string $search): bool => str_contains($search, 'Festival'));
    }

    public function test_proposal_event_search_is_set_when_opening_create_with_proposal_event_id(): void
    {
        $user = User::factory()->create();
        $event = Event::factory()->create([
            'name' => 'Board Con',
            'starts_at' => now()->addDays(4),
            'ends_at' => now()->addDays(5),
        ]);

        Livewire::actingAs($user)
            ->withQueryParams(['proposal_event_id' => $event->id])
            ->test(ManageActivityForm::class)
            ->assertSet('proposal_event_id', $event->id)
            ->assertSet('proposal_event_search', fn (string $search): bool => str_contains($search, 'Board Con'));
    }

    public function test_edit_form_does_not_show_past_activity_picker(): void
    {
        $user = User::factory()->create();
        $activity = Activity::factory()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->subDay()->addHour(),
        ]);

        Livewire::actingAs($user)
            ->test(ManageActivityForm::class, ['activity' => $activity])
            ->assertViewHas('showPastActivityPrefillPicker', false)
            ->assertDontSeeHtml('data-ui="activity-past-prefill"');
    }

    public function test_load_from_past_keeps_proposal_event_and_hosting_mode(): void
    {
        $user = User::factory()->create();
        $event = Event::factory()->create([
            'starts_at' => now()->addDays(7),
            'ends_at' => now()->addDays(8),
        ]);

        $type = ActivityType::factory()->create();
        Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => null,
            'starts_at' => now()->addDays(7)->setTime(10, 0),
            'ends_at' => now()->addDays(7)->setTime(12, 0),
        ])->activityTypes()->sync([$type->id]);

        $source = Activity::factory()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'name' => 'Reuse Me',
            'activity_type_id' => $type->id,
            'max_participants' => 4,
            'duration_in_minutes' => 90,
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'starts_at' => now()->subWeek(),
            'ends_at' => now()->subWeek()->addHours(2),
        ]);

        Livewire::actingAs($user)
            ->withQueryParams(['proposal_event_id' => $event->id])
            ->test(ManageActivityForm::class)
            ->assertSet('proposal_event_id', $event->id)
            ->assertSet('hosting_mode', Activity::HOSTING_MODE_PROPOSED_TO_EVENT)
            ->call('loadFromPastActivity', $source->id)
            ->assertSet('proposal_event_id', $event->id)
            ->assertSet('hosting_mode', Activity::HOSTING_MODE_PROPOSED_TO_EVENT)
            ->assertSet('name', 'Reuse Me')
            ->assertSet('max_participants', 4)
            ->assertSet('duration_in_minutes', 90)
            ->assertSet('activity_type_id', $type->id);
    }

    public function test_load_from_past_clears_incompatible_type_for_proposal_slots(): void
    {
        $user = User::factory()->create();
        $event = Event::factory()->create([
            'starts_at' => now()->addDays(7),
            'ends_at' => now()->addDays(8),
        ]);

        $allowed = ActivityType::factory()->create();
        $disallowed = ActivityType::factory()->create();
        $slot = Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => null,
            'starts_at' => now()->addDays(7)->setTime(10, 0),
            'ends_at' => now()->addDays(7)->setTime(12, 0),
        ]);
        $slot->activityTypes()->sync([$allowed->id]);

        $source = Activity::factory()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'name' => 'Wrong Type Source',
            'activity_type_id' => $disallowed->id,
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'starts_at' => now()->subDays(2),
            'ends_at' => now()->subDays(2)->addHours(2),
        ]);

        Livewire::actingAs($user)
            ->withQueryParams([
                'proposal_event_id' => $event->id,
                'proposal_slot_ids' => [$slot->id],
            ])
            ->test(ManageActivityForm::class)
            ->call('loadFromPastActivity', $source->id)
            ->assertSet('name', 'Wrong Type Source')
            ->assertSet('activity_type_id', null)
            ->assertSet('proposal_event_id', $event->id);
    }
}

<?php

namespace Tests\Feature\Livewire;

use App\Enums\ActivityLogoSource;
use App\Livewire\Activities\ManageActivityForm;
use App\Models\Activity;
use App\Models\ActivityType;
use App\Models\Place;
use App\Models\Tag;
use App\Models\TagCategory;
use App\Models\User;
use App\Support\Tags\ActivityTypeSuggestedTagCategories;
use Database\Seeders\ActivityTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('slow')]
class ManageActivityFormUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_edit_form_does_not_render_name_suggestions_popup(): void
    {
        $user = User::factory()->create();
        $activity = Activity::factory()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        Livewire::actingAs($user)
            ->test(ManageActivityForm::class, ['activity' => $activity])
            ->assertDontSeeHtml('data-activity-name-popup')
            ->assertDontSeeHtml('activity-name-suggestions-popup');
    }

    public function test_live_field_update_keeps_description_editor_host_markup(): void
    {
        $this->seed(ActivityTypeSeeder::class);
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(ManageActivityForm::class)
            ->assertSeeHtml('id="activity-description-editor"')
            ->set('name', 'Updated activity name')
            ->assertSeeHtml('id="activity-description-editor"');
    }

    public function test_edit_form_loads_assigned_tags_into_picker_config(): void
    {
        $user = User::factory()->create();
        $tag = Tag::factory()->create();
        $activity = Activity::factory()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
        $activity->tags()->attach($tag->id);

        Livewire::actingAs($user)
            ->test(ManageActivityForm::class, ['activity' => $activity])
            ->assertSet('tag_ids', [(int) $tag->id])
            ->assertSee('"initialSelectedIds":['.(int) $tag->id.']', false)
            ->assertSeeHtml('data-activity-tag-picker wire:ignore')
            ->set('tab', 'tags')
            ->assertSet('tag_ids', [(int) $tag->id]);
    }

    public function test_tags_tab_marks_suggested_categories_for_activity_type(): void
    {
        $this->seed(ActivityTypeSeeder::class);

        foreach (ActivityTypeSuggestedTagCategories::keysForSlug(ActivityType::SLUG_RPG) as $key) {
            TagCategory::query()->firstOrCreate(['key' => $key]);
        }
        TagCategory::query()->firstOrCreate(['key' => TagCategory::KEY_OTHER]);

        $rpgTypeId = (int) ActivityType::findBySlug(ActivityType::SLUG_RPG)?->id;
        $this->assertGreaterThan(0, $rpgTypeId);

        $suggestedIds = TagCategory::query()
            ->whereIn('key', ActivityTypeSuggestedTagCategories::keysForSlug(ActivityType::SLUG_RPG))
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
        $this->assertNotEmpty($suggestedIds);

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(ManageActivityForm::class)
            ->set('activity_type_id', $rpgTypeId)
            ->assertViewHas(
                'suggestedTagCategoryKeys',
                ActivityTypeSuggestedTagCategories::keysForSlug(ActivityType::SLUG_RPG)
            )
            ->set('tab', 'tags')
            ->assertSeeHtml('data-atp-suggested-hint')
            ->assertSee('"suggestedCategoryKeys":["game","genre","mechanic","trigger"]', false)
            ->assertSeeHtml('data-atp-suggested="1"')
            ->assertSeeHtml('data-category-id="'.$suggestedIds[0].'"');
    }

    public function test_save_prompts_when_suggested_tag_categories_are_missing(): void
    {
        $this->seed(ActivityTypeSeeder::class);

        foreach (ActivityTypeSuggestedTagCategories::keysForSlug(ActivityType::SLUG_RPG) as $key) {
            TagCategory::query()->firstOrCreate(['key' => $key]);
        }

        $rpgTypeId = (int) ActivityType::findBySlug(ActivityType::SLUG_RPG)?->id;
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(ManageActivityForm::class)
            ->set('enforceSuggestedTagCategoriesConfirmInTests', true)
            ->set('name', 'Missing Suggested Tags Activity')
            ->set('activity_type_id', $rpgTypeId)
            ->set('hosting_mode', Activity::HOSTING_MODE_DRAFT)
            ->call('save')
            ->assertSet('confirmModalOpen', true)
            ->assertSet('pendingAction', 'confirm_save_without_suggested_tags')
            ->assertSet('tab', 'tags')
            ->assertSet('confirmedSkipSuggestedTagCategories', false);

        $this->assertDatabaseMissing('activities', [
            'name' => 'Missing Suggested Tags Activity',
            'created_by' => $user->id,
        ]);
    }

    public function test_confirm_save_without_suggested_tags_persists_activity(): void
    {
        $this->seed(ActivityTypeSeeder::class);

        foreach (ActivityTypeSuggestedTagCategories::keysForSlug(ActivityType::SLUG_RPG) as $key) {
            TagCategory::query()->firstOrCreate(['key' => $key]);
        }

        $rpgTypeId = (int) ActivityType::findBySlug(ActivityType::SLUG_RPG)?->id;
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(ManageActivityForm::class)
            ->set('enforceSuggestedTagCategoriesConfirmInTests', true)
            ->set('name', 'Confirmed Skip Suggested Tags')
            ->set('activity_type_id', $rpgTypeId)
            ->set('hosting_mode', Activity::HOSTING_MODE_DRAFT)
            ->call('save')
            ->assertSet('confirmModalOpen', true)
            ->call('runConfirmedAction')
            ->assertRedirect();

        $this->assertDatabaseHas('activities', [
            'name' => 'Confirmed Skip Suggested Tags',
            'created_by' => $user->id,
        ]);
    }

    public function test_save_skips_prompt_when_suggested_tag_categories_are_filled(): void
    {
        $this->seed(ActivityTypeSeeder::class);

        $tagIds = [];
        foreach (ActivityTypeSuggestedTagCategories::keysForSlug(ActivityType::SLUG_RPG) as $key) {
            $category = TagCategory::query()->firstOrCreate(['key' => $key]);
            $tagIds[] = (int) Tag::factory()->create(['tag_category_id' => $category->id])->id;
        }

        $rpgTypeId = (int) ActivityType::findBySlug(ActivityType::SLUG_RPG)?->id;
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(ManageActivityForm::class)
            ->set('enforceSuggestedTagCategoriesConfirmInTests', true)
            ->set('name', 'Filled Suggested Tags Activity')
            ->set('activity_type_id', $rpgTypeId)
            ->set('hosting_mode', Activity::HOSTING_MODE_DRAFT)
            ->set('tag_ids', $tagIds)
            ->call('save')
            ->assertSet('confirmModalOpen', false)
            ->assertRedirect();

        $this->assertDatabaseHas('activities', [
            'name' => 'Filled Suggested Tags Activity',
            'created_by' => $user->id,
        ]);
    }

    public function test_edit_form_clamps_legacy_min_participants_below_one(): void
    {
        $user = User::factory()->create();
        $activity = Activity::factory()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'min_participants' => 0,
            'max_participants' => 6,
        ]);

        Livewire::actingAs($user)
            ->test(ManageActivityForm::class, ['activity' => $activity])
            ->assertSet('min_participants', 1)
            ->assertSet('max_participants', 6);
    }

    public function test_save_switches_to_main_details_tab_when_name_missing_from_another_tab(): void
    {
        $this->seed(ActivityTypeSeeder::class);
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(ManageActivityForm::class)
            ->set('tab', 'image')
            ->call('save')
            ->assertSet('tab', 'main-details')
            ->assertHasErrors(['name'])
            ->assertSeeHtml('data-ui="form-errors"');
    }

    public function test_save_switches_to_image_tab_when_tag_logo_selection_missing(): void
    {
        $this->seed(ActivityTypeSeeder::class);
        $user = User::factory()->create();
        $tag = Tag::factory()->create();
        $activityTypeId = (int) ActivityType::findBySlug(ActivityType::SLUG_RPG)?->id;

        Livewire::actingAs($user)
            ->test(ManageActivityForm::class)
            ->set('tab', 'main-details')
            ->set('name', 'Tagged Logo Activity')
            ->set('activity_type_id', $activityTypeId)
            ->set('hosting_mode', Activity::HOSTING_MODE_DRAFT)
            ->set('logo_source', ActivityLogoSource::Tag->value)
            ->set('tag_ids', [(int) $tag->id])
            ->call('save')
            ->assertSet('tab', 'image')
            ->assertHasErrors(['selected_tag_media_id']);
    }

    public function test_save_switches_to_first_tab_with_errors_when_multiple_tabs_fail(): void
    {
        $this->seed(ActivityTypeSeeder::class);
        $user = User::factory()->create();
        $tag = Tag::factory()->create();

        Livewire::actingAs($user)
            ->test(ManageActivityForm::class)
            ->set('tab', 'image')
            ->set('logo_source', ActivityLogoSource::Tag->value)
            ->set('tag_ids', [(int) $tag->id])
            ->call('save')
            ->assertSet('tab', 'main-details')
            ->assertHasErrors(['name', 'selected_tag_media_id']);
    }

    public function test_create_form_renders_participation_rules_tab(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(ManageActivityForm::class)
            ->assertSeeHtml('data-ui="activity-manage-tab-participation-rules"');
    }

    public function test_create_form_renders_crop_modal_before_upload_dropzone(): void
    {
        $user = User::factory()->create();

        $html = Livewire::actingAs($user)
            ->test(ManageActivityForm::class)
            ->html();

        $this->assertStringContainsString('id="ui-image-crop-modal"', $html);
        $this->assertStringContainsString('data-activity-form', $html);
        $this->assertStringNotContainsString('data-image-crop-dropzone', $html);
    }

    public function test_save_switches_to_participation_rules_tab_when_mode_invalid(): void
    {
        $this->seed(ActivityTypeSeeder::class);
        $user = User::factory()->create();
        $activityTypeId = (int) ActivityType::findBySlug(ActivityType::SLUG_RPG)?->id;

        Livewire::actingAs($user)
            ->test(ManageActivityForm::class)
            ->set('tab', 'image')
            ->set('name', 'Participation Tab Activity')
            ->set('activity_type_id', $activityTypeId)
            ->set('hosting_mode', Activity::HOSTING_MODE_DRAFT)
            ->set('participation_mode', 'not-a-mode')
            ->call('save')
            ->assertSet('tab', 'participation-rules')
            ->assertHasErrors(['participation_mode']);
    }

    public function test_save_switches_to_hosting_mode_tab_when_self_hosted_place_missing(): void
    {
        $this->seed(ActivityTypeSeeder::class);
        $user = User::factory()->create();
        $activityTypeId = (int) ActivityType::findBySlug(ActivityType::SLUG_RPG)?->id;

        Livewire::actingAs($user)
            ->test(ManageActivityForm::class)
            ->set('tab', 'main-details')
            ->set('name', 'Self Hosted Activity')
            ->set('activity_type_id', $activityTypeId)
            ->set('hosting_mode', Activity::HOSTING_MODE_SELF_HOSTED)
            ->call('save')
            ->assertSet('tab', 'hosting-mode')
            ->assertHasErrors(['hosting_mode']);
    }

    public function test_self_hosted_start_datetime_field_uses_floating_label_and_flatpickr_hook(): void
    {
        $this->seed(ActivityTypeSeeder::class);
        $user = User::factory()->create();

        $html = Livewire::actingAs($user)
            ->test(ManageActivityForm::class)
            ->set('hosting_mode', Activity::HOSTING_MODE_SELF_HOSTED)
            ->set('tab', 'hosting-mode')
            ->assertSeeHtml('data-ui-datetime')
            ->assertSeeHtml('data-selfhost-start-input')
            ->html();

        $this->assertMatchesRegularExpression(
            '/floating-label[^>]*>[\s\S]*?'.preg_quote(__('ui.activities.self_hosted_starts_at'), '/').'[\s\S]*?data-ui-datetime/u',
            $html,
        );
    }

    public function test_age_range_saves_minimum_and_maximum(): void
    {
        $this->seed(ActivityTypeSeeder::class);
        app()->setLocale('en');

        $user = User::factory()->create();
        $activityTypeId = (int) ActivityType::findBySlug(ActivityType::SLUG_RPG)?->id;

        Livewire::actingAs($user)
            ->test(ManageActivityForm::class)
            ->set('name', 'Age Range Activity')
            ->set('activity_type_id', $activityTypeId)
            ->set('hosting_mode', Activity::HOSTING_MODE_DRAFT)
            ->set('minimum_age', 12)
            ->set('maximum_age', 16)
            ->call('save')
            ->assertHasNoErrors();

        $activity = Activity::query()->where('name', 'Age Range Activity')->first();
        $this->assertNotNull($activity);
        $this->assertSame(12, $activity->minimum_age);
        $this->assertSame(16, $activity->maximum_age);
    }

    public function test_age_range_defaults_stay_null(): void
    {
        $this->seed(ActivityTypeSeeder::class);
        app()->setLocale('en');

        $user = User::factory()->create();
        $activityTypeId = (int) ActivityType::findBySlug(ActivityType::SLUG_RPG)?->id;

        Livewire::actingAs($user)
            ->test(ManageActivityForm::class)
            ->set('name', 'Open Age Activity')
            ->set('activity_type_id', $activityTypeId)
            ->set('hosting_mode', Activity::HOSTING_MODE_DRAFT)
            ->call('save')
            ->assertHasNoErrors();

        $activity = Activity::query()->where('name', 'Open Age Activity')->first();
        $this->assertNotNull($activity);
        $this->assertNull($activity->minimum_age);
        $this->assertNull($activity->maximum_age);
        $this->assertNull($activity->min_participants);
        $this->assertNull($activity->max_participants);
    }

    public function test_age_range_saves_minimum_only(): void
    {
        $this->seed(ActivityTypeSeeder::class);
        app()->setLocale('en');

        $user = User::factory()->create();
        $activityTypeId = (int) ActivityType::findBySlug(ActivityType::SLUG_RPG)?->id;

        Livewire::actingAs($user)
            ->test(ManageActivityForm::class)
            ->set('name', 'Min Age Only Activity')
            ->set('activity_type_id', $activityTypeId)
            ->set('hosting_mode', Activity::HOSTING_MODE_DRAFT)
            ->set('minimum_age', 12)
            ->set('maximum_age', null)
            ->call('save')
            ->assertHasNoErrors();

        $activity = Activity::query()->where('name', 'Min Age Only Activity')->first();
        $this->assertNotNull($activity);
        $this->assertSame(12, $activity->minimum_age);
        $this->assertNull($activity->maximum_age);
    }

    public function test_age_range_saves_maximum_only(): void
    {
        $this->seed(ActivityTypeSeeder::class);
        app()->setLocale('en');

        $user = User::factory()->create();
        $activityTypeId = (int) ActivityType::findBySlug(ActivityType::SLUG_RPG)?->id;

        Livewire::actingAs($user)
            ->test(ManageActivityForm::class)
            ->set('name', 'Max Age Only Activity')
            ->set('activity_type_id', $activityTypeId)
            ->set('hosting_mode', Activity::HOSTING_MODE_DRAFT)
            ->set('minimum_age', null)
            ->set('maximum_age', 16)
            ->call('save')
            ->assertHasNoErrors();

        $activity = Activity::query()->where('name', 'Max Age Only Activity')->first();
        $this->assertNotNull($activity);
        $this->assertNull($activity->minimum_age);
        $this->assertSame(16, $activity->maximum_age);
    }

    public function test_participant_range_saves_minimum_only(): void
    {
        $this->seed(ActivityTypeSeeder::class);
        app()->setLocale('en');

        $user = User::factory()->create();
        $activityTypeId = (int) ActivityType::findBySlug(ActivityType::SLUG_RPG)?->id;

        Livewire::actingAs($user)
            ->test(ManageActivityForm::class)
            ->set('name', 'Min Participants Only Activity')
            ->set('activity_type_id', $activityTypeId)
            ->set('hosting_mode', Activity::HOSTING_MODE_DRAFT)
            ->set('min_participants', 3)
            ->set('max_participants', null)
            ->call('save')
            ->assertHasNoErrors();

        $activity = Activity::query()->where('name', 'Min Participants Only Activity')->first();
        $this->assertNotNull($activity);
        $this->assertSame(3, $activity->min_participants);
        $this->assertNull($activity->max_participants);
        $this->assertNull($activity->cancellation_deadline_in_hours);
    }

    public function test_uncapped_activity_clears_cancellation_deadline_on_edit_save(): void
    {
        $this->seed(ActivityTypeSeeder::class);

        $user = User::factory()->create();
        $activityTypeId = (int) ActivityType::findBySlug(ActivityType::SLUG_RPG)?->id;
        $activity = Activity::factory()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'activity_type_id' => $activityTypeId,
            'hosting_mode' => Activity::HOSTING_MODE_DRAFT,
            'max_participants' => 8,
            'cancellation_deadline_in_hours' => 24,
        ]);

        Livewire::actingAs($user)
            ->test(ManageActivityForm::class, ['activity' => $activity])
            ->set('max_participants', null)
            ->call('save')
            ->assertHasNoErrors();

        $activity->refresh();
        $this->assertNull($activity->max_participants);
        $this->assertNull($activity->cancellation_deadline_in_hours);
    }

    public function test_participant_range_saves_maximum_only(): void
    {
        $this->seed(ActivityTypeSeeder::class);
        app()->setLocale('en');

        $user = User::factory()->create();
        $activityTypeId = (int) ActivityType::findBySlug(ActivityType::SLUG_RPG)?->id;

        Livewire::actingAs($user)
            ->test(ManageActivityForm::class)
            ->set('name', 'Max Participants Only Activity')
            ->set('activity_type_id', $activityTypeId)
            ->set('hosting_mode', Activity::HOSTING_MODE_DRAFT)
            ->set('min_participants', null)
            ->set('max_participants', 8)
            ->call('save')
            ->assertHasNoErrors();

        $activity = Activity::query()->where('name', 'Max Participants Only Activity')->first();
        $this->assertNotNull($activity);
        $this->assertNull($activity->min_participants);
        $this->assertSame(8, $activity->max_participants);
    }

    public function test_age_range_rejects_minimum_greater_than_maximum(): void
    {
        $this->seed(ActivityTypeSeeder::class);
        app()->setLocale('en');

        $user = User::factory()->create();
        $activityTypeId = (int) ActivityType::findBySlug(ActivityType::SLUG_RPG)?->id;

        Livewire::actingAs($user)
            ->test(ManageActivityForm::class)
            ->set('name', 'Invalid Age Range Activity')
            ->set('activity_type_id', $activityTypeId)
            ->set('hosting_mode', Activity::HOSTING_MODE_DRAFT)
            ->set('minimum_age', 16)
            ->set('maximum_age', 12)
            ->call('save')
            ->assertHasErrors(['minimum_age', 'maximum_age']);
    }

    public function test_edit_form_clamps_legacy_age_below_one(): void
    {
        $user = User::factory()->create();
        $activity = Activity::factory()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'minimum_age' => 0,
            'maximum_age' => 20,
        ]);

        Livewire::actingAs($user)
            ->test(ManageActivityForm::class, ['activity' => $activity])
            ->assertSet('minimum_age', 1)
            ->assertSet('maximum_age', 18);
    }

    public function test_edit_form_loads_duration_and_cancellation_deadline(): void
    {
        $user = User::factory()->create();
        $activity = Activity::factory()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'duration_in_minutes' => 180,
            'cancellation_deadline_in_hours' => 24,
        ]);

        Livewire::actingAs($user)
            ->test(ManageActivityForm::class, ['activity' => $activity])
            ->assertSet('duration_in_minutes', 180)
            ->assertSet('cancellation_deadline_in_hours', 24);
    }

    public function test_edit_form_keeps_null_cancellation_deadline(): void
    {
        $user = User::factory()->create();
        $activity = Activity::factory()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'cancellation_deadline_in_hours' => null,
        ]);

        Livewire::actingAs($user)
            ->test(ManageActivityForm::class, ['activity' => $activity])
            ->assertSet('cancellation_deadline_in_hours', null);
    }

    public function test_edit_form_keeps_saved_room_when_map_re_syncs_same_venue(): void
    {
        $user = User::factory()->create();
        $venue = Place::factory()->venue()->create([
            'created_by' => $user->id,
            'name' => 'Self Host Venue',
        ]);
        $room = Place::factory()->room($venue)->create([
            'created_by' => $user->id,
            'name' => 'Saved Room Name',
        ]);
        $activity = Activity::factory()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'place_id' => $room->id,
            'starts_at' => now()->addWeek(),
        ]);

        Livewire::actingAs($user)
            ->test(ManageActivityForm::class, ['activity' => $activity])
            ->assertSet('self_hosted_room_name', 'Saved Room Name')
            ->assertSet('self_hosted_venue_place_id', $venue->id)
            ->assertSet('place_ids', [$venue->id])
            // Map init debounces the same venue selection again — must not wipe the room.
            ->set('place_ids', [$venue->id])
            ->assertSet('self_hosted_room_name', 'Saved Room Name')
            ->assertSeeHtml('value="Saved Room Name"');
    }

    public function test_changing_place_ids_clears_room_without_requiring_html_morph(): void
    {
        $user = User::factory()->create();
        $venue = Place::factory()->venue()->create([
            'created_by' => $user->id,
            'name' => 'Original Venue',
        ]);
        $otherVenue = Place::factory()->venue()->create([
            'created_by' => $user->id,
            'name' => 'Other Venue',
        ]);
        $room = Place::factory()->room($venue)->create([
            'created_by' => $user->id,
            'name' => 'Saved Room Name',
        ]);
        $activity = Activity::factory()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'place_id' => $room->id,
            'starts_at' => now()->addWeek(),
        ]);

        Livewire::actingAs($user)
            ->test(ManageActivityForm::class, ['activity' => $activity])
            ->assertSet('self_hosted_room_name', 'Saved Room Name')
            // Map dblclick / venue change syncs place_ids with skipRender — room still clears.
            ->set('place_ids', [$otherVenue->id])
            ->assertSet('self_hosted_room_name', null);
    }

    public function test_changing_new_places_clears_room_without_requiring_html_morph(): void
    {
        $user = User::factory()->create();
        $venue = Place::factory()->venue()->create([
            'created_by' => $user->id,
            'name' => 'Original Venue',
        ]);
        $room = Place::factory()->room($venue)->create([
            'created_by' => $user->id,
            'name' => 'Saved Room Name',
        ]);
        $activity = Activity::factory()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'place_id' => $room->id,
            'starts_at' => now()->addWeek(),
        ]);

        Livewire::actingAs($user)
            ->test(ManageActivityForm::class, ['activity' => $activity])
            ->assertSet('self_hosted_room_name', 'Saved Room Name')
            // Map dblclick syncs draft venues with skipRender — room still clears.
            ->set('new_places', [[
                'name' => 'Draft venue',
                'address' => '',
                'city' => '',
                'country' => '',
                'city_id' => null,
                'country_id' => null,
                'latitude' => 52.2297,
                'longitude' => 21.0122,
            ]])
            ->assertSet('self_hosted_room_name', null);
    }
}

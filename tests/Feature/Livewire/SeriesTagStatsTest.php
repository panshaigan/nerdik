<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire;

use App\Livewire\Activities\ShowActivitySeries;
use App\Livewire\Events\ShowEventSeries;
use App\Models\Activity;
use App\Models\ActivitySeries;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\Slot;
use App\Models\Tag;
use App\Models\TagCategory;
use App\Models\TagTranslation;
use App\Models\User;
use App\Services\Tags\TagCategoryStats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class SeriesTagStatsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    #[Test]
    public function event_series_stats_include_historic_tag_counts(): void
    {
        $owner = User::factory()->create();
        $this->seedTagCategories();
        $tag = $this->makeGameTag('Event Series Game');

        $series = EventSeries::factory()->create(['created_by' => $owner->id]);
        $event = Event::factory()->public()->create([
            'created_by' => $owner->id,
            'event_series_id' => $series->id,
            'starts_at' => now()->subWeek(),
            'ends_at' => now()->subWeek()->addHours(4),
        ]);
        $activity = Activity::factory()->scheduled()->create([
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
        ]);
        Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $activity->id,
            'created_by' => $owner->id,
        ]);
        $activity->tags()->attach([$tag->id]);

        Livewire::actingAs($owner)
            ->test(ShowEventSeries::class, ['eventSeries' => $series])
            ->set('tab', 'stats')
            ->assertViewHas('tagStats', function (TagCategoryStats $stats): bool {
                return ($stats->forCategory(TagCategory::KEY_GAME)[0]['label'] ?? null) === 'Event Series Game'
                    && ($stats->forCategory(TagCategory::KEY_GAME)[0]['count'] ?? null) === 1;
            });
    }

    #[Test]
    public function activity_series_stats_include_historic_tag_counts(): void
    {
        $owner = User::factory()->create();
        $this->seedTagCategories();
        $tag = $this->makeGameTag('Activity Series Game');

        $series = ActivitySeries::factory()->create(['created_by' => $owner->id]);
        $activity = Activity::factory()->create([
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'activity_series_id' => $series->id,
            'starts_at' => now()->subDays(4),
            'ends_at' => now()->subDays(4)->addHours(3),
        ]);
        $activity->tags()->attach([$tag->id]);

        Livewire::actingAs($owner)
            ->test(ShowActivitySeries::class, ['activitySeries' => $series])
            ->set('tab', 'stats')
            ->assertViewHas('tagStats', function (TagCategoryStats $stats): bool {
                return ($stats->forCategory(TagCategory::KEY_GAME)[0]['label'] ?? null) === 'Activity Series Game';
            });
    }

    private function seedTagCategories(): void
    {
        TagCategory::factory()->create(['key' => TagCategory::KEY_GAME]);
        TagCategory::factory()->create(['key' => TagCategory::KEY_GENRE]);
        TagCategory::factory()->create(['key' => TagCategory::KEY_SETTING]);
        TagCategory::factory()->create(['key' => TagCategory::KEY_MECHANIC]);
    }

    private function makeGameTag(string $label): Tag
    {
        $categoryId = TagCategory::idByKey(TagCategory::KEY_GAME);
        $tag = Tag::factory()->create(['tag_category_id' => $categoryId]);
        TagTranslation::factory()->create([
            'tag_id' => $tag->id,
            'locale' => 'en',
            'label' => $label,
        ]);

        return $tag;
    }
}

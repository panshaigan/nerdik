<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Tags;

use App\Models\Activity;
use App\Models\ActivitySeries;
use App\Models\ActivityUser;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\Slot;
use App\Models\Tag;
use App\Models\TagCategory;
use App\Models\TagRelation;
use App\Models\TagTranslation;
use App\Models\User;
use App\Services\Tags\TagCategoryStatsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class TagCategoryStatsServiceTest extends TestCase
{
    use RefreshDatabase;

    private TagCategory $gameCategory;

    private TagCategory $genreCategory;

    private TagCategory $topicCategory;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $this->gameCategory = TagCategory::factory()->create(['key' => TagCategory::KEY_GAME]);
        $this->genreCategory = TagCategory::factory()->create(['key' => TagCategory::KEY_GENRE]);
        TagCategory::factory()->create(['key' => TagCategory::KEY_SETTING]);
        TagCategory::factory()->create(['key' => TagCategory::KEY_MECHANIC]);
        $this->topicCategory = TagCategory::factory()->create(['key' => TagCategory::KEY_TOPIC]);
    }

    #[Test]
    public function it_counts_historic_past_activities_and_respects_per_category_limit(): void
    {
        $host = User::factory()->create();
        $popularGame = $this->makeTag($this->gameCategory, 'Popular Game');
        $rareGame = $this->makeTag($this->gameCategory, 'Rare Game');
        $thirdGame = $this->makeTag($this->gameCategory, 'Third Game');
        $genre = $this->makeTag($this->genreCategory, 'Horror');
        $topic = $this->makeTag($this->topicCategory, 'Mystery Plot');

        foreach (range(1, 3) as $_) {
            $this->attachToPastSelfHosted($host, [$popularGame, $genre, $topic]);
        }
        $this->attachToPastSelfHosted($host, [$rareGame]);
        $this->attachToPastSelfHosted($host, [$thirdGame]);

        $limit = 2;
        $stats = app(TagCategoryStatsService::class)->forPlatform($limit, 'en');

        $games = $stats->forCategory(TagCategory::KEY_GAME);
        $this->assertCount($limit, $games);
        $this->assertSame('Popular Game', $games[0]['label']);
        $this->assertSame(3, $games[0]['count']);
        $this->assertContains($games[1]['label'], ['Rare Game', 'Third Game']);
        $this->assertSame(1, $games[1]['count']);

        $genres = $stats->forCategory(TagCategory::KEY_GENRE);
        $this->assertCount(1, $genres);
        $this->assertSame('Horror', $genres[0]['label']);
        $this->assertSame(3, $genres[0]['count']);

        $topics = $stats->forCategory(TagCategory::KEY_TOPIC);
        $this->assertCount(1, $topics);
        $this->assertSame('Mystery Plot', $topics[0]['label']);
        $this->assertSame(3, $topics[0]['count']);

        $this->assertSame([], $stats->forCategory(TagCategoryStatsService::STATS_KEY_SUBGENRE));
        $this->assertSame([], $stats->forCategory(TagCategory::KEY_SETTING));
    }

    #[Test]
    public function it_splits_top_level_genres_from_subgenres_with_independent_limits(): void
    {
        $host = User::factory()->create();
        $fantasy = $this->makeTag($this->genreCategory, 'Fantasy');
        $horror = $this->makeTag($this->genreCategory, 'Horror');
        $darkFantasy = $this->makeTag($this->genreCategory, 'Dark Fantasy');
        $highFantasy = $this->makeTag($this->genreCategory, 'High Fantasy');
        $urbanFantasy = $this->makeTag($this->genreCategory, 'Urban Fantasy');

        TagRelation::query()->create([
            'tag_id' => $darkFantasy->id,
            'related_tag_id' => $fantasy->id,
        ]);
        TagRelation::query()->create([
            'tag_id' => $highFantasy->id,
            'related_tag_id' => $fantasy->id,
        ]);
        TagRelation::query()->create([
            'tag_id' => $urbanFantasy->id,
            'related_tag_id' => $fantasy->id,
        ]);

        foreach (range(1, 3) as $_) {
            $this->attachToPastSelfHosted($host, [$fantasy, $darkFantasy]);
        }
        $this->attachToPastSelfHosted($host, [$horror, $highFantasy]);
        $this->attachToPastSelfHosted($host, [$urbanFantasy]);

        $limit = 1;
        $stats = app(TagCategoryStatsService::class)->forPlatform($limit, 'en');

        $genres = $stats->forCategory(TagCategory::KEY_GENRE);
        $this->assertCount($limit, $genres);
        $this->assertSame('Fantasy', $genres[0]['label']);
        $this->assertSame(3, $genres[0]['count']);

        $subgenres = $stats->forCategory(TagCategoryStatsService::STATS_KEY_SUBGENRE);
        $this->assertCount($limit, $subgenres);
        $this->assertSame('Dark Fantasy', $subgenres[0]['label']);
        $this->assertSame(3, $subgenres[0]['count']);
    }

    #[Test]
    public function it_scopes_hosted_and_participated_separately(): void
    {
        $host = User::factory()->create();
        $player = User::factory()->create();
        $hostedTag = $this->makeTag($this->gameCategory, 'Hosted Only');
        $playedTag = $this->makeTag($this->gameCategory, 'Played Only');

        $hosted = $this->attachToPastSelfHosted($host, [$hostedTag]);
        $played = $this->attachToPastSelfHosted($host, [$playedTag]);

        ActivityUser::query()->create([
            'activity_id' => $played->id,
            'user_id' => $player->id,
            'is_absent' => false,
            'deleted_at' => null,
        ]);

        $service = app(TagCategoryStatsService::class);
        $limit = 5;

        $hostedLabels = array_column(
            $service->forUserHosted($host->id, $limit, 'en')->forCategory(TagCategory::KEY_GAME),
            'label',
        );
        sort($hostedLabels);
        $this->assertSame(['Hosted Only', 'Played Only'], $hostedLabels);

        $playerStats = $service->forUserParticipated($player->id, $limit, 'en');
        $this->assertSame(
            ['Played Only'],
            array_column($playerStats->forCategory(TagCategory::KEY_GAME), 'label'),
        );
        $this->assertTrue($service->forUserParticipated($host->id, $limit, 'en')->isEmpty());
    }

    #[Test]
    public function it_aggregates_event_and_activity_series(): void
    {
        $owner = User::factory()->create();
        $game = $this->makeTag($this->gameCategory, 'Series Game');

        $eventSeries = EventSeries::factory()->create(['created_by' => $owner->id]);
        $event = Event::factory()->public()->create([
            'created_by' => $owner->id,
            'event_series_id' => $eventSeries->id,
            'starts_at' => now()->subWeek(),
            'ends_at' => now()->subWeek()->addHours(4),
        ]);
        $eventActivity = Activity::factory()->scheduled()->create([
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
        ]);
        Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $eventActivity->id,
            'created_by' => $owner->id,
        ]);
        $eventActivity->tags()->attach([$game->id]);

        $activitySeries = ActivitySeries::factory()->create(['created_by' => $owner->id]);
        $seriesActivity = Activity::factory()->create([
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'activity_series_id' => $activitySeries->id,
            'starts_at' => now()->subDays(3),
            'ends_at' => now()->subDays(3)->addHours(3),
        ]);
        $seriesActivity->tags()->attach([$game->id]);

        $service = app(TagCategoryStatsService::class);
        $limit = 3;

        $eventSeriesStats = $service->forEventSeries($eventSeries, $limit, 'en');
        $this->assertSame(
            ['Series Game'],
            array_column($eventSeriesStats->forCategory(TagCategory::KEY_GAME), 'label'),
        );
        $this->assertSame(1, $eventSeriesStats->forCategory(TagCategory::KEY_GAME)[0]['count']);

        $activitySeriesStats = $service->forActivitySeries($activitySeries, $limit, 'en');
        $this->assertSame(
            ['Series Game'],
            array_column($activitySeriesStats->forCategory(TagCategory::KEY_GAME), 'label'),
        );
    }

    #[Test]
    public function it_caches_platform_results(): void
    {
        $host = User::factory()->create();
        $tag = $this->makeTag($this->gameCategory, 'Cached Game');
        $this->attachToPastSelfHosted($host, [$tag]);

        $service = app(TagCategoryStatsService::class);
        $first = $service->forPlatform(5, 'en');
        $this->assertFalse($first->isEmpty());

        Tag::query()->whereKey($tag->id)->delete();

        $second = $service->forPlatform(5, 'en');
        $this->assertSame($first->forCategory(TagCategory::KEY_GAME), $second->forCategory(TagCategory::KEY_GAME));
    }

    /**
     * @param  list<Tag>  $tags
     */
    private function attachToPastSelfHosted(User $host, array $tags): Activity
    {
        $activity = Activity::factory()->create([
            'created_by' => $host->id,
            'updated_by' => $host->id,
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'starts_at' => now()->subWeeks(2),
            'ends_at' => now()->subWeek(),
        ]);
        $activity->tags()->attach(array_map(static fn (Tag $tag): int => (int) $tag->id, $tags));

        return $activity;
    }

    private function makeTag(TagCategory $category, string $label): Tag
    {
        $tag = Tag::factory()->create(['tag_category_id' => $category->id]);
        TagTranslation::factory()->create([
            'tag_id' => $tag->id,
            'locale' => 'en',
            'label' => $label,
        ]);

        return $tag;
    }
}

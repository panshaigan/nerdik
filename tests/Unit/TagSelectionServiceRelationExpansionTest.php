<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Tag;
use App\Models\TagCategory;
use App\Models\TagRelation;
use App\Services\TagSelectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class TagSelectionServiceRelationExpansionTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function expand_skips_game_bound_mechanic_when_user_mechanic_is_already_selected(): void
    {
        $gameCategory = TagCategory::factory()->create(['key' => TagCategory::KEY_GAME]);
        $mechanicCategory = TagCategory::factory()->create(['key' => TagCategory::KEY_MECHANIC]);
        $genreCategory = TagCategory::factory()->create(['key' => TagCategory::KEY_GENRE]);

        $game = Tag::factory()->for($gameCategory, 'tagCategory')->create();
        $boundMechanic = Tag::factory()->for($mechanicCategory, 'tagCategory')->create();
        $userMechanic = Tag::factory()->for($mechanicCategory, 'tagCategory')->create();
        $genre = Tag::factory()->for($genreCategory, 'tagCategory')->create();

        TagRelation::query()->create(['tag_id' => $game->id, 'related_tag_id' => $boundMechanic->id]);
        TagRelation::query()->create(['tag_id' => $game->id, 'related_tag_id' => $genre->id]);

        $service = new TagSelectionService;

        $expanded = $service->expandTagIdsViaRelations([(int) $game->id, (int) $userMechanic->id]);

        $this->assertEqualsCanonicalizing(
            [(int) $game->id, (int) $userMechanic->id, (int) $genre->id],
            $expanded
        );
        $this->assertNotContains((int) $boundMechanic->id, $expanded);
    }

    #[Test]
    public function expand_still_attaches_game_bound_mechanic_when_no_mechanic_is_selected(): void
    {
        $gameCategory = TagCategory::factory()->create(['key' => TagCategory::KEY_GAME]);
        $mechanicCategory = TagCategory::factory()->create(['key' => TagCategory::KEY_MECHANIC]);
        $genreCategory = TagCategory::factory()->create(['key' => TagCategory::KEY_GENRE]);

        $game = Tag::factory()->for($gameCategory, 'tagCategory')->create();
        $boundMechanic = Tag::factory()->for($mechanicCategory, 'tagCategory')->create();
        $genre = Tag::factory()->for($genreCategory, 'tagCategory')->create();

        TagRelation::query()->create(['tag_id' => $game->id, 'related_tag_id' => $boundMechanic->id]);
        TagRelation::query()->create(['tag_id' => $game->id, 'related_tag_id' => $genre->id]);

        $service = new TagSelectionService;

        $expanded = $service->expandTagIdsViaRelations([(int) $game->id]);

        $this->assertEqualsCanonicalizing(
            [(int) $game->id, (int) $boundMechanic->id, (int) $genre->id],
            $expanded
        );
    }

    #[Test]
    public function expand_reaches_genre_through_skipped_mechanic_chain(): void
    {
        $gameCategory = TagCategory::factory()->create(['key' => TagCategory::KEY_GAME]);
        $mechanicCategory = TagCategory::factory()->create(['key' => TagCategory::KEY_MECHANIC]);
        $genreCategory = TagCategory::factory()->create(['key' => TagCategory::KEY_GENRE]);

        $game = Tag::factory()->for($gameCategory, 'tagCategory')->create();
        $boundMechanic = Tag::factory()->for($mechanicCategory, 'tagCategory')->create();
        $userMechanic = Tag::factory()->for($mechanicCategory, 'tagCategory')->create();
        $genre = Tag::factory()->for($genreCategory, 'tagCategory')->create();

        TagRelation::query()->create(['tag_id' => $game->id, 'related_tag_id' => $boundMechanic->id]);
        TagRelation::query()->create(['tag_id' => $boundMechanic->id, 'related_tag_id' => $genre->id]);

        $service = new TagSelectionService;

        $expanded = $service->expandTagIdsViaRelations([(int) $game->id, (int) $userMechanic->id]);

        $this->assertEqualsCanonicalizing(
            [(int) $game->id, (int) $userMechanic->id, (int) $genre->id],
            $expanded
        );
        $this->assertNotContains((int) $boundMechanic->id, $expanded);
    }
}

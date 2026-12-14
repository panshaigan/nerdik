<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Tags;

use App\Models\ActivityType;
use App\Models\TagCategory;
use App\Support\Tags\ActivityTypeSuggestedTagCategories;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ActivityTypeSuggestedTagCategoriesTest extends TestCase
{
    #[Test]
    public function test_null_and_empty_slug_return_no_suggestions(): void
    {
        $this->assertSame([], ActivityTypeSuggestedTagCategories::keysForSlug(null));
        $this->assertSame([], ActivityTypeSuggestedTagCategories::keysForSlug(''));
    }

    #[Test]
    public function test_unmapped_slugs_return_no_suggestions(): void
    {
        $this->assertSame([], ActivityTypeSuggestedTagCategories::keysForSlug(ActivityType::SLUG_WORKSHOP));
        $this->assertSame([], ActivityTypeSuggestedTagCategories::keysForSlug(ActivityType::SLUG_COMPETITION));
        $this->assertSame([], ActivityTypeSuggestedTagCategories::keysForSlug(ActivityType::SLUG_SHOW));
        $this->assertSame([], ActivityTypeSuggestedTagCategories::keysForSlug('unknown-type'));
    }

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function mappedSlugProvider(): array
    {
        return [
            'rpg' => [
                ActivityType::SLUG_RPG,
                [
                    TagCategory::KEY_GAME,
                    TagCategory::KEY_GENRE,
                    TagCategory::KEY_MECHANIC,
                    TagCategory::KEY_TRIGGER,
                ],
            ],
            'wargame' => [
                ActivityType::SLUG_WARGAME,
                [TagCategory::KEY_GAME],
            ],
            'board' => [
                ActivityType::SLUG_BOARD,
                [TagCategory::KEY_GAME],
            ],
            'card' => [
                ActivityType::SLUG_CARD,
                [TagCategory::KEY_GAME],
            ],
            'larp' => [
                ActivityType::SLUG_LARP,
                [
                    TagCategory::KEY_SETTING,
                    TagCategory::KEY_GENRE,
                    TagCategory::KEY_TRIGGER,
                    TagCategory::KEY_TOPIC,
                ],
            ],
            'discussion' => [
                ActivityType::SLUG_DISCUSSION,
                [TagCategory::KEY_TOPIC],
            ],
            'lecture' => [
                ActivityType::SLUG_LECTURE,
                [TagCategory::KEY_TOPIC],
            ],
        ];
    }

    /**
     * @param  list<string>  $expected
     */
    #[Test]
    #[DataProvider('mappedSlugProvider')]
    public function test_mapped_slugs_return_expected_category_keys(string $slug, array $expected): void
    {
        $this->assertSame($expected, ActivityTypeSuggestedTagCategories::keysForSlug($slug));
    }

    #[Test]
    public function test_missing_keys_for_slug_excludes_filled_categories(): void
    {
        $this->assertSame(
            [
                TagCategory::KEY_GENRE,
                TagCategory::KEY_MECHANIC,
                TagCategory::KEY_TRIGGER,
            ],
            ActivityTypeSuggestedTagCategories::missingKeysForSlug(
                ActivityType::SLUG_RPG,
                [TagCategory::KEY_GAME, TagCategory::KEY_OTHER],
            ),
        );
    }

    #[Test]
    public function test_missing_keys_for_slug_empty_when_all_filled_or_unmapped(): void
    {
        $this->assertSame(
            [],
            ActivityTypeSuggestedTagCategories::missingKeysForSlug(
                ActivityType::SLUG_BOARD,
                [TagCategory::KEY_GAME],
            ),
        );
        $this->assertSame(
            [],
            ActivityTypeSuggestedTagCategories::missingKeysForSlug(
                ActivityType::SLUG_WORKSHOP,
                [],
            ),
        );
    }
}

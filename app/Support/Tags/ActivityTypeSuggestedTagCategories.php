<?php

declare(strict_types=1);

namespace App\Support\Tags;

use App\Models\ActivityType;
use App\Models\TagCategory;

/**
 * Suggested tag category keys to emphasize when tagging an activity of a given type.
 */
final class ActivityTypeSuggestedTagCategories
{
    /**
     * @return list<string>
     */
    public static function keysForSlug(?string $slug): array
    {
        if ($slug === null || $slug === '') {
            return [];
        }

        return match ($slug) {
            ActivityType::SLUG_RPG => [
                TagCategory::KEY_GAME,
                TagCategory::KEY_GENRE,
                TagCategory::KEY_MECHANIC,
                TagCategory::KEY_TRIGGER,
            ],
            ActivityType::SLUG_WARGAME,
            ActivityType::SLUG_BOARD,
            ActivityType::SLUG_CARD => [
                TagCategory::KEY_GAME,
            ],
            ActivityType::SLUG_LARP => [
                TagCategory::KEY_SETTING,
                TagCategory::KEY_GENRE,
                TagCategory::KEY_TRIGGER,
                TagCategory::KEY_TOPIC,
            ],
            ActivityType::SLUG_DISCUSSION,
            ActivityType::SLUG_LECTURE => [
                TagCategory::KEY_TOPIC,
            ],
            default => [],
        };
    }
}

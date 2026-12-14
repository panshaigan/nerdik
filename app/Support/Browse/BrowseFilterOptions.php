<?php

declare(strict_types=1);

namespace App\Support\Browse;

use App\Models\ActivityType;
use App\Models\Organization;
use App\Models\Place;
use Illuminate\Support\Facades\Cache;

/**
 * Cached option lists for the browse filters sheet (venues, orgs, activity types).
 */
final class BrowseFilterOptions
{
    private const int TTL_SECONDS = 600;

    /**
     * @return list<array{id: int, name: string}>
     */
    public static function placeOptions(): array
    {
        return Cache::remember('browse.filter.place_options', self::TTL_SECONDS, static function (): array {
            return Place::query()->venues()->orderBy('name')->get(['id', 'name'])
                ->map(static fn (Place $place): array => [
                    'id' => (int) $place->id,
                    'name' => (string) $place->name,
                ])
                ->values()
                ->all();
        });
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public static function organizationOptions(): array
    {
        return Cache::remember('browse.filter.organization_options', self::TTL_SECONDS, static function (): array {
            return Organization::query()->orderBy('name')->get(['id', 'name'])
                ->map(static fn (Organization $organization): array => [
                    'id' => (int) $organization->id,
                    'name' => (string) $organization->name,
                ])
                ->values()
                ->all();
        });
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public static function activityTypeOptions(): array
    {
        $locale = app()->getLocale();

        return Cache::remember(
            'browse.filter.activity_type_options.'.$locale,
            self::TTL_SECONDS,
            static function (): array {
                $order = array_flip(ActivityType::slugs());

                return ActivityType::query()
                    ->get(['id', 'slug'])
                    ->sortBy(static fn (ActivityType $type): int => $order[$type->slug] ?? PHP_INT_MAX)
                    ->map(static fn (ActivityType $type): array => [
                        'id' => (int) $type->id,
                        'name' => (string) __('ui.activities.types.'.$type->slug),
                    ])
                    ->values()
                    ->all();
            },
        );
    }

    public static function forget(): void
    {
        Cache::forget('browse.filter.place_options');
        Cache::forget('browse.filter.organization_options');
        foreach (['en', 'pl'] as $locale) {
            Cache::forget('browse.filter.activity_type_options.'.$locale);
        }
    }
}

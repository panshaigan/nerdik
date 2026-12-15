<?php

declare(strict_types=1);

namespace App\Services\Tags;

use App\Models\Activity;
use App\Models\ActivitySeries;
use App\Models\ActivityUser;
use App\Models\EventSeries;
use App\Models\Tag;
use App\Models\TagCategory;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class TagCategoryStatsService
{
    public const CACHE_VERSION = 'v2';

    /** Synthetic stats bucket for genre tags that relate to a parent genre. */
    public const STATS_KEY_SUBGENRE = 'subgenre';

    /** @var list<string> */
    public const CATEGORY_KEYS = [
        TagCategory::KEY_GAME,
        TagCategory::KEY_GENRE,
        self::STATS_KEY_SUBGENRE,
        TagCategory::KEY_SETTING,
        TagCategory::KEY_MECHANIC,
        TagCategory::KEY_TOPIC,
    ];

    /**
     * Real `tag_categories` keys included in the aggregate query.
     *
     * @var list<string>
     */
    private const QUERY_CATEGORY_KEYS = [
        TagCategory::KEY_GAME,
        TagCategory::KEY_GENRE,
        TagCategory::KEY_SETTING,
        TagCategory::KEY_MECHANIC,
        TagCategory::KEY_TOPIC,
    ];

    public function forActivityIds(array $activityIds, int $perCategory, ?string $locale = null): TagCategoryStats
    {
        $normalized = $this->normalizeActivityIds($activityIds);
        if ($normalized === [] || $perCategory < 1) {
            return TagCategoryStats::empty();
        }

        return $this->aggregate(
            fn (Builder $query): Builder => $query->whereIn('taggables.taggable_id', $normalized),
            $perCategory,
            $locale ?? app()->getLocale(),
        );
    }

    public function forUserHosted(int $userId, int $perCategory, ?string $locale = null): TagCategoryStats
    {
        $locale = $locale ?? app()->getLocale();
        $perCategory = max(0, $perCategory);

        return Cache::remember(
            $this->cacheKey("user.{$userId}.hosted.{$locale}.{$perCategory}"),
            $this->ttl(),
            fn (): TagCategoryStats => $this->aggregate(
                function (Builder $query) use ($userId): Builder {
                    return $query->whereIn(
                        'taggables.taggable_id',
                        Activity::query()
                            ->where('created_by', $userId)
                            ->select('activities.id')
                    );
                },
                $perCategory,
                $locale,
            ),
        );
    }

    public function forUserParticipated(int $userId, int $perCategory, ?string $locale = null): TagCategoryStats
    {
        $locale = $locale ?? app()->getLocale();
        $perCategory = max(0, $perCategory);

        return Cache::remember(
            $this->cacheKey("user.{$userId}.participated.{$locale}.{$perCategory}"),
            $this->ttl(),
            fn (): TagCategoryStats => $this->aggregate(
                function (Builder $query) use ($userId): Builder {
                    return $query->whereIn(
                        'taggables.taggable_id',
                        ActivityUser::query()
                            ->where('user_id', $userId)
                            ->whereNull('deleted_at')
                            ->whereIn(
                                'activity_id',
                                Activity::query()->select('activities.id')
                            )
                            ->select('activity_id')
                    );
                },
                $perCategory,
                $locale,
            ),
        );
    }

    public function forEventSeries(EventSeries|int $series, int $perCategory, ?string $locale = null): TagCategoryStats
    {
        $seriesId = $series instanceof EventSeries ? (int) $series->id : $series;
        $locale = $locale ?? app()->getLocale();
        $perCategory = max(0, $perCategory);

        return Cache::remember(
            $this->cacheKey("event_series.{$seriesId}.{$locale}.{$perCategory}"),
            $this->ttl(),
            function () use ($seriesId, $perCategory, $locale): TagCategoryStats {
                return $this->aggregate(
                    function (Builder $query) use ($seriesId): Builder {
                        return $query->whereIn(
                            'taggables.taggable_id',
                            Activity::query()
                                ->whereHas('slot.event', fn ($q) => $q->where('event_series_id', $seriesId))
                                ->select('activities.id')
                        );
                    },
                    $perCategory,
                    $locale,
                );
            },
        );
    }

    public function forActivitySeries(ActivitySeries|int $series, int $perCategory, ?string $locale = null): TagCategoryStats
    {
        $seriesId = $series instanceof ActivitySeries ? (int) $series->id : $series;
        $locale = $locale ?? app()->getLocale();
        $perCategory = max(0, $perCategory);

        return Cache::remember(
            $this->cacheKey("activity_series.{$seriesId}.{$locale}.{$perCategory}"),
            $this->ttl(),
            function () use ($seriesId, $perCategory, $locale): TagCategoryStats {
                return $this->aggregate(
                    function (Builder $query) use ($seriesId): Builder {
                        return $query->whereIn(
                            'taggables.taggable_id',
                            Activity::query()
                                ->where('activity_series_id', $seriesId)
                                ->select('activities.id')
                        );
                    },
                    $perCategory,
                    $locale,
                );
            },
        );
    }

    public function forPlatform(int $perCategory, ?string $locale = null): TagCategoryStats
    {
        $locale = $locale ?? app()->getLocale();
        $perCategory = max(0, $perCategory);

        return Cache::remember(
            $this->cacheKey("platform.{$locale}.{$perCategory}"),
            $this->ttl(),
            function () use ($perCategory, $locale): TagCategoryStats {
                return $this->aggregate(
                    function (Builder $query): Builder {
                        return $query->whereIn(
                            'taggables.taggable_id',
                            Activity::query()->attachedToPublicEvent(false)->select('activities.id')
                        );
                    },
                    $perCategory,
                    $locale,
                );
            },
        );
    }

    /**
     * @param  callable(Builder): Builder  $constrainActivityIds
     */
    private function aggregate(callable $constrainActivityIds, int $perCategory, string $locale): TagCategoryStats
    {
        if ($perCategory < 1) {
            return TagCategoryStats::empty();
        }

        $categoryIds = $this->categoryIdsByKey();
        if ($categoryIds === []) {
            return TagCategoryStats::empty();
        }

        $activityMorph = (new Activity)->getMorphClass();

        $query = DB::table('taggables')
            ->join('tags', function ($join): void {
                $join->on('tags.id', '=', 'taggables.tag_id')
                    ->whereNull('tags.deleted_at');
            })
            ->where('taggables.taggable_type', $activityMorph)
            ->whereIn('tags.tag_category_id', array_values($categoryIds))
            ->select('tags.id as tag_id', 'tags.tag_category_id', DB::raw('COUNT(*) as total'))
            ->groupBy('tags.id', 'tags.tag_category_id')
            ->orderByDesc('total')
            ->orderBy('tags.id');

        $query = $constrainActivityIds($query);

        /** @var list<object{tag_id: int|string, tag_category_id: int|string, total: int|string}> $rows */
        $rows = $query->get()->all();

        $idToKey = array_flip($categoryIds);
        $subgenreTagIds = $this->subgenreTagIdSet($categoryIds[TagCategory::KEY_GENRE] ?? null);

        $buckets = [];
        foreach (self::CATEGORY_KEYS as $key) {
            $buckets[$key] = [];
        }

        foreach ($rows as $row) {
            $categoryId = (int) $row->tag_category_id;
            $key = $idToKey[$categoryId] ?? null;
            if ($key === null) {
                continue;
            }

            if ($key === TagCategory::KEY_GENRE) {
                $tagId = (int) $row->tag_id;
                $key = isset($subgenreTagIds[$tagId])
                    ? self::STATS_KEY_SUBGENRE
                    : TagCategory::KEY_GENRE;
            }

            if (count($buckets[$key]) >= $perCategory) {
                continue;
            }

            $buckets[$key][] = [
                'id' => (int) $row->tag_id,
                'label' => '',
                'count' => (int) $row->total,
            ];
        }

        $tagIds = [];
        foreach ($buckets as $items) {
            foreach ($items as $item) {
                $tagIds[] = $item['id'];
            }
        }

        $labels = $this->labelsForTagIds($tagIds, $locale);

        foreach ($buckets as $key => $items) {
            foreach ($items as $index => $item) {
                $buckets[$key][$index]['label'] = $labels[$item['id']] ?? '#'.$item['id'];
            }
        }

        return new TagCategoryStats($buckets);
    }

    /**
     * @param  list<int|string>  $activityIds
     * @return list<int>
     */
    private function normalizeActivityIds(array $activityIds): array
    {
        return array_values(array_unique(array_filter(
            array_map(static fn ($id): int => (int) $id, $activityIds),
            static fn (int $id): bool => $id > 0
        )));
    }

    /**
     * @return array<string, int>
     */
    private function categoryIdsByKey(): array
    {
        $map = [];
        foreach (self::QUERY_CATEGORY_KEYS as $key) {
            $id = TagCategory::idByKey($key);
            if ($id !== null) {
                $map[$key] = $id;
            }
        }

        return $map;
    }

    /**
     * Genre-category tag IDs that list another genre tag as related parent.
     *
     * @return array<int, true>
     */
    private function subgenreTagIdSet(?int $genreCategoryId): array
    {
        if ($genreCategoryId === null) {
            return [];
        }

        $ids = DB::table('tag_relations')
            ->join('tags as child', function ($join) use ($genreCategoryId): void {
                $join->on('child.id', '=', 'tag_relations.tag_id')
                    ->where('child.tag_category_id', $genreCategoryId)
                    ->whereNull('child.deleted_at');
            })
            ->join('tags as parent', function ($join) use ($genreCategoryId): void {
                $join->on('parent.id', '=', 'tag_relations.related_tag_id')
                    ->where('parent.tag_category_id', $genreCategoryId)
                    ->whereNull('parent.deleted_at');
            })
            ->distinct()
            ->pluck('tag_relations.tag_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $set = [];
        foreach ($ids as $id) {
            $set[$id] = true;
        }

        return $set;
    }

    /**
     * @param  list<int>  $tagIds
     * @return array<int, string>
     */
    private function labelsForTagIds(array $tagIds, string $locale): array
    {
        if ($tagIds === []) {
            return [];
        }

        return Tag::query()
            ->with('translations')
            ->whereIn('id', $tagIds)
            ->get()
            ->mapWithKeys(fn (Tag $tag): array => [(int) $tag->id => $tag->displayLabel($locale)])
            ->all();
    }

    private function cacheKey(string $suffix): string
    {
        return 'tag_stats.'.self::CACHE_VERSION.'.'.$suffix;
    }

    private function ttl(): int
    {
        return (int) config('tag-stats.cache_ttl_seconds', 600);
    }
}

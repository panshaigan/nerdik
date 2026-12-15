<?php

namespace App\Models\Builders;

use App\Models\Activity;
use App\Models\Group;
use App\Models\Tag;
use App\Models\TagCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Additional scope methods for {@see Tag}.
 *
 * @extends Builder<Tag>
 */
class TagBuilder extends Builder
{
    public function unused(): self
    {
        return $this->whereDoesntHave('activities');
    }

    public function createdByNonAdminUser(): self
    {
        return $this->whereNotNull('created_by')
            ->whereHas('creator', fn (Builder $query): Builder => $query->where('is_admin', false));
    }

    public function ofCategory(string $categoryKey): self
    {
        $categoryId = TagCategory::idByKey($categoryKey);

        return $this->where('tag_category_id', $categoryId);
    }

    public function games(): self
    {
        return $this->ofCategory(TagCategory::KEY_GAME);
    }

    public function formats(): self
    {
        return $this->ofCategory(TagCategory::KEY_FORMAT);
    }

    public function triggers(): self
    {
        return $this->ofCategory(TagCategory::KEY_TRIGGER);
    }

    public function others(): self
    {
        return $this->ofCategory(TagCategory::KEY_OTHER);
    }

    public function genres(): self
    {
        return $this->ofCategory(TagCategory::KEY_GENRE);
    }

    public function mechanics(): self
    {
        return $this->ofCategory(TagCategory::KEY_MECHANIC);
    }

    public function withRelated(): self
    {
        return $this->with('relatedTags');
    }

    public function orderedForSelector(): self
    {
        return $this->with(['translations', 'aliases', 'tagRelations', 'tagCategory.translations'])
            ->orderBy('tag_category_id')
            ->orderBy('id');
    }

    /** Tags for activity form picker: includes contexts for suggestion filtering. */
    public function forActivityFormPicker(): self
    {
        return $this->with(['translations', 'aliases', 'tagRelations', 'tagCategory.translations', 'contexts'])
            ->orderBy('tag_category_id')
            ->orderBy('id');
    }

    public function orderedByPopularity(): self
    {
        return $this->orderByDesc('popularity_score')->orderBy('id');
    }

    public function usedOnBrowseVisibleActivities(bool $upcomingOnly = true): self
    {
        $activityMorph = (new Activity)->getMorphClass();

        return $this->whereIn($this->getModel()->getQualifiedKeyName(), function ($query) use ($activityMorph, $upcomingOnly): void {
            $query->select('tag_id')
                ->from('taggables')
                ->where('taggable_type', $activityMorph)
                ->whereIn('taggable_id', Activity::query()->attachedToPublicEvent($upcomingOnly)->select('activities.id'));
        });
    }

    public function usedOnPublicGroups(): self
    {
        $groupMorph = (new Group)->getMorphClass();

        return $this->whereIn($this->getModel()->getQualifiedKeyName(), function ($query) use ($groupMorph): void {
            $query->select('tag_id')
                ->from('taggables')
                ->where('taggable_type', $groupMorph)
                ->whereIn('taggable_id', Group::query()->publiclyDiscoverable()->select('groups.id'));
        });
    }

    public function usedOnActivitiesVisibleTo(?User $user): self
    {
        $activityMorph = (new Activity)->getMorphClass();

        return $this->whereIn($this->getModel()->getQualifiedKeyName(), function ($query) use ($activityMorph, $user): void {
            $query->select('tag_id')
                ->from('taggables')
                ->where('taggable_type', $activityMorph)
                ->whereIn('taggable_id', Activity::query()->visibleTo($user)->select('activities.id'));
        });
    }

    /**
     * @return Collection<int, Tag>
     */
    public function searchForGlobalNav(string $query, ?User $user, int $limit): Collection
    {
        $normalized = mb_strtolower(trim($query));
        if ($normalized === '') {
            return collect();
        }

        $like = '%'.$normalized.'%';
        $similarityThreshold = 0.2;
        $useSimilarity = mb_strlen($normalized) >= 3;

        return $this->getModel()->newQuery()
            ->with(['translations', 'aliases', 'tagCategory.translations'])
            ->usedOnActivitiesVisibleTo($user)
            ->where(function (Builder $outer) use ($like, $normalized, $similarityThreshold, $useSimilarity): void {
                $outer->whereHas('translations', function (Builder $q) use ($like, $normalized, $similarityThreshold, $useSimilarity): void {
                    $q->where(function (Builder $inner) use ($like): void {
                        $inner->whereRaw('LOWER(label) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(slug) LIKE ?', [$like]);
                    });
                    if ($useSimilarity) {
                        $q->orWhere(function (Builder $inner) use ($normalized, $similarityThreshold): void {
                            $inner->whereRaw('similarity(LOWER(label), ?) >= ?', [$normalized, $similarityThreshold])
                                ->orWhereRaw('similarity(LOWER(slug), ?) >= ?', [$normalized, $similarityThreshold]);
                        });
                    }
                })->orWhereHas('aliases', function (Builder $q) use ($like, $normalized, $similarityThreshold, $useSimilarity): void {
                    $q->whereRaw('LOWER(alias) LIKE ?', [$like]);
                    if ($useSimilarity) {
                        $q->orWhereRaw('similarity(LOWER(alias), ?) >= ?', [$normalized, $similarityThreshold]);
                    }
                });
            })
            ->orderByRaw(
                '
                (
                    CASE WHEN EXISTS (
                        SELECT 1
                        FROM tag_translations
                        WHERE tag_translations.tag_id = tags.id
                          AND (LOWER(tag_translations.label) = ? OR LOWER(tag_translations.slug) = ?)
                    ) THEN 2 ELSE 0 END
                    +
                    CASE WHEN EXISTS (
                        SELECT 1
                        FROM tag_aliases
                        WHERE tag_aliases.tag_id = tags.id
                          AND LOWER(tag_aliases.alias) = ?
                    ) THEN 2 ELSE 0 END
                    +
                    CASE WHEN EXISTS (
                        SELECT 1
                        FROM tag_translations
                        WHERE tag_translations.tag_id = tags.id
                          AND (LOWER(tag_translations.label) LIKE ? OR LOWER(tag_translations.slug) LIKE ?)
                    ) THEN 1 ELSE 0 END
                    +
                    CASE WHEN EXISTS (
                        SELECT 1
                        FROM tag_aliases
                        WHERE tag_aliases.tag_id = tags.id
                          AND LOWER(tag_aliases.alias) LIKE ?
                    ) THEN 1 ELSE 0 END
                ) DESC,
                GREATEST(
                    COALESCE((
                        SELECT MAX(
                            GREATEST(
                                similarity(LOWER(tag_translations.label), ?),
                                similarity(LOWER(tag_translations.slug), ?)
                            )
                        )
                        FROM tag_translations
                        WHERE tag_translations.tag_id = tags.id
                    ), 0),
                    COALESCE((
                        SELECT MAX(similarity(LOWER(tag_aliases.alias), ?))
                        FROM tag_aliases
                        WHERE tag_aliases.tag_id = tags.id
                    ), 0)
                ) DESC
                ',
                [
                    $normalized,
                    $normalized,
                    $normalized,
                    $like,
                    $like,
                    $like,
                    $normalized,
                    $normalized,
                    $normalized,
                ]
            )
            ->orderedByPopularity()
            ->limit($limit)
            ->get();
    }

    /**
     * @param  list<string>  $categoryKeys
     */
    public function excludingCategories(array $categoryKeys): self
    {
        $ids = array_values(array_filter(array_map(
            static fn (string $key): ?int => TagCategory::idByKey($key),
            $categoryKeys
        )));

        if ($ids === []) {
            return $this;
        }

        return $this->whereNotIn('tag_category_id', $ids);
    }

    /**
     * @param  list<string>  $excludeCategoryKeys
     * @param  list<string>  $categoryOrder
     * @return Collection<int, Tag>
     */
    public function forBrowsePreloadSuggestions(
        int $perCategory,
        array $excludeCategoryKeys = [],
        array $categoryOrder = [],
        bool $includePast = false,
    ): Collection {
        if ($perCategory < 1) {
            return collect();
        }

        if ($categoryOrder === []) {
            $categoryOrder = config('browse.tag_suggestions.category_order', []);
        }

        $categoryIds = collect($categoryOrder)
            ->reject(static fn (string $categoryKey): bool => in_array($categoryKey, $excludeCategoryKeys, true))
            ->map(static fn (string $categoryKey): ?int => TagCategory::idByKey($categoryKey))
            ->filter(static fn (?int $categoryId): bool => $categoryId !== null)
            ->map(static fn (int $categoryId): int => $categoryId)
            ->unique()
            ->values()
            ->all();

        if ($categoryIds === []) {
            return collect();
        }

        $cacheKey = 'browse.tag_preload.'.hash('xxh3', json_encode([
            $perCategory,
            $excludeCategoryKeys,
            $categoryIds,
            $includePast,
        ], JSON_THROW_ON_ERROR));

        /** @var list<int> $orderedIds */
        $orderedIds = Cache::remember($cacheKey, 600, function () use ($perCategory, $categoryIds, $includePast): array {
            $rankedTags = $this->getModel()->newQuery()
                ->select('tags.*')
                ->selectRaw(
                    'ROW_NUMBER() OVER (PARTITION BY tags.tag_category_id ORDER BY tags.popularity_score DESC, tags.id ASC) AS browse_category_rank'
                )
                ->usedOnBrowseVisibleActivities(! $includePast)
                ->where('popularity_score', '>', 0)
                ->whereIn('tag_category_id', $categoryIds);

            $categoryOrderSql = collect($categoryIds)
                ->map(static fn (int $categoryId, int $index): string => "WHEN {$categoryId} THEN {$index}")
                ->implode(' ');

            return $this->getModel()->newQuery()
                ->fromSub($rankedTags->toBase(), 'tags')
                ->where('browse_category_rank', '<=', $perCategory)
                ->orderByRaw("CASE tags.tag_category_id {$categoryOrderSql} ELSE ".count($categoryIds).' END')
                ->orderBy('browse_category_rank')
                ->orderBy('tags.id')
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->values()
                ->all();
        });

        if ($orderedIds === []) {
            return collect();
        }

        $tagsById = $this->getModel()->newQuery()
            ->with(['translations', 'aliases', 'tagCategory.translations'])
            ->whereIn('id', $orderedIds)
            ->get()
            ->keyBy(static fn (Tag $tag): int => (int) $tag->id);

        return collect($orderedIds)
            ->map(static fn (int $id): ?Tag => $tagsById->get($id))
            ->filter()
            ->values();
    }

    /**
     * @return Collection<int, Tag>
     */
    public function searchForBrowseSelector(string $query, bool $includePast, int $limit): Collection
    {
        $normalized = mb_strtolower(trim($query));
        if ($normalized === '') {
            return collect();
        }

        $like = '%'.$normalized.'%';
        $similarityThreshold = 0.2;
        $useSimilarity = mb_strlen($normalized) >= 3;

        return $this->getModel()->newQuery()
            ->with(['translations', 'aliases', 'tagCategory.translations'])
            ->usedOnBrowseVisibleActivities(! $includePast)
            ->where(function (Builder $outer) use ($like, $normalized, $similarityThreshold, $useSimilarity): void {
                $outer->whereHas('translations', function (Builder $q) use ($like, $normalized, $similarityThreshold, $useSimilarity): void {
                    $q->where(function (Builder $inner) use ($like): void {
                        $inner->whereRaw('LOWER(label) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(slug) LIKE ?', [$like]);
                    });
                    if ($useSimilarity) {
                        $q->orWhere(function (Builder $inner) use ($normalized, $similarityThreshold): void {
                            $inner->whereRaw('similarity(LOWER(label), ?) >= ?', [$normalized, $similarityThreshold])
                                ->orWhereRaw('similarity(LOWER(slug), ?) >= ?', [$normalized, $similarityThreshold]);
                        });
                    }
                })->orWhereHas('aliases', function (Builder $q) use ($like, $normalized, $similarityThreshold, $useSimilarity): void {
                    $q->whereRaw('LOWER(alias) LIKE ?', [$like]);
                    if ($useSimilarity) {
                        $q->orWhereRaw('similarity(LOWER(alias), ?) >= ?', [$normalized, $similarityThreshold]);
                    }
                });
            })
            ->orderByRaw(
                '
                (
                    CASE WHEN EXISTS (
                        SELECT 1
                        FROM tag_translations
                        WHERE tag_translations.tag_id = tags.id
                          AND (LOWER(tag_translations.label) = ? OR LOWER(tag_translations.slug) = ?)
                    ) THEN 2 ELSE 0 END
                    +
                    CASE WHEN EXISTS (
                        SELECT 1
                        FROM tag_aliases
                        WHERE tag_aliases.tag_id = tags.id
                          AND LOWER(tag_aliases.alias) = ?
                    ) THEN 2 ELSE 0 END
                    +
                    CASE WHEN EXISTS (
                        SELECT 1
                        FROM tag_translations
                        WHERE tag_translations.tag_id = tags.id
                          AND (LOWER(tag_translations.label) LIKE ? OR LOWER(tag_translations.slug) LIKE ?)
                    ) THEN 1 ELSE 0 END
                    +
                    CASE WHEN EXISTS (
                        SELECT 1
                        FROM tag_aliases
                        WHERE tag_aliases.tag_id = tags.id
                          AND LOWER(tag_aliases.alias) LIKE ?
                    ) THEN 1 ELSE 0 END
                ) DESC,
                GREATEST(
                    COALESCE((
                        SELECT MAX(
                            GREATEST(
                                similarity(LOWER(tag_translations.label), ?),
                                similarity(LOWER(tag_translations.slug), ?)
                            )
                        )
                        FROM tag_translations
                        WHERE tag_translations.tag_id = tags.id
                    ), 0),
                    COALESCE((
                        SELECT MAX(similarity(LOWER(tag_aliases.alias), ?))
                        FROM tag_aliases
                        WHERE tag_aliases.tag_id = tags.id
                    ), 0)
                ) DESC
                ',
                [
                    $normalized,
                    $normalized,
                    $normalized,
                    $like,
                    $like,
                    $like,
                    $normalized,
                    $normalized,
                    $normalized,
                ]
            )
            ->orderedByPopularity()
            ->limit($limit)
            ->get();
    }

    /**
     * Top popular tags for browse selector plus any currently selected tags not in that set.
     *
     * @param  list<int|string>  $selectedIds
     * @return Collection<int, Tag>
     */
    public function forBrowseSelector(array $selectedIds, bool $includePast = false): Collection
    {
        $normalized = array_values(array_unique(array_filter(
            array_map(static fn ($id) => (int) $id, $selectedIds),
            static fn (int $id) => $id > 0
        )));

        $perCategory = (int) config('browse.tag_suggestions.preload_per_category', 7);
        $excludeKeys = config('browse.tag_suggestions.exclude_category_keys_from_preload', []);

        $popular = $this->getModel()->newQuery()->forBrowsePreloadSuggestions(
            $perCategory,
            $excludeKeys,
            includePast: $includePast,
        );

        $missing = array_values(array_diff($normalized, $popular->pluck('id')->map(fn ($id) => (int) $id)->all()));
        if ($missing === []) {
            return $popular;
        }

        $extra = $this->getModel()->newQuery()
            ->with(['translations', 'aliases', 'tagCategory.translations'])
            ->whereIn('id', $missing)
            ->orderBy('id')
            ->get();

        return $popular->merge($extra)->unique('id')->values();
    }

    /**
     * @return Collection<int, Tag>
     */
    public function searchForPublicGroupSelector(string $query, int $limit): Collection
    {
        $normalized = mb_strtolower(trim($query));
        if ($normalized === '') {
            return collect();
        }

        $like = '%'.$normalized.'%';
        $similarityThreshold = 0.2;
        $useSimilarity = mb_strlen($normalized) >= 3;

        return $this->getModel()->newQuery()
            ->with(['translations', 'aliases', 'tagCategory.translations'])
            ->usedOnPublicGroups()
            ->where(function (Builder $outer) use ($like, $normalized, $similarityThreshold, $useSimilarity): void {
                $outer->whereHas('translations', function (Builder $q) use ($like, $normalized, $similarityThreshold, $useSimilarity): void {
                    $q->where(function (Builder $inner) use ($like): void {
                        $inner->whereRaw('LOWER(label) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(slug) LIKE ?', [$like]);
                    });
                    if ($useSimilarity) {
                        $q->orWhere(function (Builder $inner) use ($normalized, $similarityThreshold): void {
                            $inner->whereRaw('similarity(LOWER(label), ?) >= ?', [$normalized, $similarityThreshold])
                                ->orWhereRaw('similarity(LOWER(slug), ?) >= ?', [$normalized, $similarityThreshold]);
                        });
                    }
                })->orWhereHas('aliases', function (Builder $q) use ($like, $normalized, $similarityThreshold, $useSimilarity): void {
                    $q->whereRaw('LOWER(alias) LIKE ?', [$like]);
                    if ($useSimilarity) {
                        $q->orWhereRaw('similarity(LOWER(alias), ?) >= ?', [$normalized, $similarityThreshold]);
                    }
                });
            })
            ->orderByRaw(
                '
                (
                    CASE WHEN EXISTS (
                        SELECT 1
                        FROM tag_translations
                        WHERE tag_translations.tag_id = tags.id
                          AND (LOWER(tag_translations.label) = ? OR LOWER(tag_translations.slug) = ?)
                    ) THEN 2 ELSE 0 END
                    +
                    CASE WHEN EXISTS (
                        SELECT 1
                        FROM tag_aliases
                        WHERE tag_aliases.tag_id = tags.id
                          AND LOWER(tag_aliases.alias) = ?
                    ) THEN 2 ELSE 0 END
                    +
                    CASE WHEN EXISTS (
                        SELECT 1
                        FROM tag_translations
                        WHERE tag_translations.tag_id = tags.id
                          AND (LOWER(tag_translations.label) LIKE ? OR LOWER(tag_translations.slug) LIKE ?)
                    ) THEN 1 ELSE 0 END
                    +
                    CASE WHEN EXISTS (
                        SELECT 1
                        FROM tag_aliases
                        WHERE tag_aliases.tag_id = tags.id
                          AND LOWER(tag_aliases.alias) LIKE ?
                    ) THEN 1 ELSE 0 END
                ) DESC,
                GREATEST(
                    COALESCE((
                        SELECT MAX(
                            GREATEST(
                                similarity(LOWER(tag_translations.label), ?),
                                similarity(LOWER(tag_translations.slug), ?)
                            )
                        )
                        FROM tag_translations
                        WHERE tag_translations.tag_id = tags.id
                    ), 0),
                    COALESCE((
                        SELECT MAX(similarity(LOWER(tag_aliases.alias), ?))
                        FROM tag_aliases
                        WHERE tag_aliases.tag_id = tags.id
                    ), 0)
                ) DESC
                ',
                [
                    $normalized,
                    $normalized,
                    $normalized,
                    $like,
                    $like,
                    $like,
                    $normalized,
                    $normalized,
                    $normalized,
                ]
            )
            ->orderedByPopularity()
            ->limit($limit)
            ->get();
    }

    /**
     * Tags attached to public groups, plus any selected ids needed for chip labels.
     *
     * @param  list<int|string>  $selectedIds
     * @return Collection<int, Tag>
     */
    public function forPublicGroupSelector(array $selectedIds): Collection
    {
        $normalized = array_values(array_unique(array_filter(
            array_map(static fn ($id) => (int) $id, $selectedIds),
            static fn (int $id) => $id > 0
        )));

        $limit = (int) config('browse.tag_suggestions.search_limit', 30);

        $popular = $this->getModel()->newQuery()
            ->with(['translations', 'aliases', 'tagCategory.translations'])
            ->usedOnPublicGroups()
            ->orderedByPopularity()
            ->limit($limit)
            ->get();

        $missing = array_values(array_diff($normalized, $popular->pluck('id')->map(fn ($id) => (int) $id)->all()));
        if ($missing === []) {
            return $popular;
        }

        $extra = $this->getModel()->newQuery()
            ->with(['translations', 'aliases', 'tagCategory.translations'])
            ->whereIn('id', $missing)
            ->orderBy('id')
            ->get();

        return $popular->merge($extra)->unique('id')->values();
    }
}

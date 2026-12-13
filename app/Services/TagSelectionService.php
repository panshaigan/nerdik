<?php

namespace App\Services;

use App\Models\ActivityType;
use App\Models\Tag;
use App\Models\TagCategory;
use App\Models\TagContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

use function is_numeric;
use function is_string;

class TagSelectionService
{
    /**
     * @param  array<int|string, mixed>  $tagIds
     * @param  array<int|string, mixed>  $newTags
     * @return list<int>
     *
     * @throws Throwable
     */
    public function resolveFinalTagIds(array $tagIds, array $newTags = []): array
    {
        $baseIds = collect($tagIds)->map(fn ($id) => (int) $id)->filter()->values()->all();

        $createdOrMatchedIds = [];
        foreach ($newTags as $row) {
            if (! is_array($row)) {
                continue;
            }
            $label = trim((string) ($row['label'] ?? ''));
            $categoryId = (int) ($row['category_id'] ?? 0);
            if ($label === '' || $categoryId <= 0) {
                continue;
            }

            $createdOrMatchedIds[] = $this->findOrCreateTagByLabel(
                $label,
                $categoryId,
                $this->normalizeSuggestedBringLabels($row['suggested_bring'] ?? []),
            );
        }

        $all = array_values(array_unique(array_merge($baseIds, $createdOrMatchedIds)));

        return $this->expandTagIdsViaRelations($all);
    }

    /**
     * @param  list<string>  $suggestedBringLabels  Applied only when a new tag is created.
     *
     * @throws Throwable
     */
    public function findOrCreateTagByLabel(string $label, int $categoryId, array $suggestedBringLabels = []): int
    {
        $lower = mb_strtolower(trim($label));
        $locale = app()->getLocale();

        $existing = Tag::query()
            ->whereHas('translations', function ($q) use ($lower) {
                $q->whereRaw('LOWER(label) = LOWER(?)', [$lower]);
            })
            ->orWhereHas('aliases', function ($q) use ($lower) {
                $q->whereRaw('LOWER(alias) = LOWER(?)', [$lower]);
            })
            ->first();

        if ($existing !== null) {
            return (int) $existing->id;
        }

        return DB::transaction(function () use ($label, $categoryId, $locale, $suggestedBringLabels) {
            $tag = Tag::create([
                'tag_category_id' => $categoryId,
            ]);

            $tag->translations()->create([
                'locale' => $locale,
                'label' => $label,
            ]);
            if ($locale !== 'en') {
                $tag->translations()->firstOrCreate(
                    ['locale' => 'en'],
                    ['label' => $label]
                );
            }

            if ($suggestedBringLabels !== []) {
                app(ActivitySuggestedBringService::class)->attachKitToNewTag($tag, $suggestedBringLabels);
            }

            $this->forgetActivityFormPickerTaxonomy();

            return (int) $tag->id;
        });
    }

    /**
     * @return list<string>
     */
    private function normalizeSuggestedBringLabels(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $labels = [];
        foreach ($raw as $entry) {
            if (is_string($entry)) {
                $trimmed = trim($entry);
                if ($trimmed !== '') {
                    $labels[] = $trimmed;
                }

                continue;
            }
            if (is_array($entry) && isset($entry['label'])) {
                $trimmed = trim((string) $entry['label']);
                if ($trimmed !== '') {
                    $labels[] = $trimmed;
                }
            }
        }

        return $labels;
    }

    /**
     * Include tag IDs reachable via `tag_relations` (tag_id → related_tag_id).
     *
     * Related tags whose category is already occupied by a selected tag are not attached,
     * but are still traversed so deeper genre/setting links remain reachable.
     *
     * @param  list<int>  $tagIds
     * @return list<int>
     */
    public function expandTagIdsViaRelations(array $tagIds): array
    {
        $all = array_values(array_unique($tagIds));
        if ($all === []) {
            return [];
        }

        $categoryByTagId = DB::table('tags')
            ->whereIn('id', $all)
            ->pluck('tag_category_id', 'id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $occupiedCategoryIds = [];
        foreach ($all as $id) {
            $categoryId = $categoryByTagId[$id] ?? null;
            if ($categoryId !== null && $categoryId > 0) {
                $occupiedCategoryIds[$categoryId] = true;
            }
        }

        $queue = $all;
        $visited = array_fill_keys($all, true);

        while (! empty($queue)) {
            $chunk = $queue;
            $queue = [];

            $linkedIds = DB::table('tag_relations')
                ->whereIn('tag_id', $chunk)
                ->pluck('related_tag_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $missingCategoryIds = array_values(array_diff($linkedIds, array_keys($categoryByTagId)));
            if ($missingCategoryIds !== []) {
                $fetched = DB::table('tags')
                    ->whereIn('id', $missingCategoryIds)
                    ->pluck('tag_category_id', 'id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
                foreach ($fetched as $tagId => $categoryId) {
                    $categoryByTagId[(int) $tagId] = $categoryId;
                }
            }

            foreach ($linkedIds as $id) {
                if (isset($visited[$id])) {
                    continue;
                }
                $visited[$id] = true;
                $queue[] = $id;

                $categoryId = $categoryByTagId[$id] ?? 0;
                if ($categoryId > 0 && isset($occupiedCategoryIds[$categoryId])) {
                    continue;
                }

                $all[] = $id;
                if ($categoryId > 0) {
                    $occupiedCategoryIds[$categoryId] = true;
                }
            }
        }

        sort($all);

        return $all;
    }

    /**
     * Include tag IDs that list the given IDs as their related parent (inverse of {@see expandTagIdsViaRelations}).
     *
     * @param  list<int>  $tagIds
     * @return list<int>
     */
    public function expandTagIdsToDescendants(array $tagIds): array
    {
        $all = array_values(array_unique($tagIds));
        $queue = $all;

        while (! empty($queue)) {
            $chunk = $queue;
            $queue = [];

            $linkedIds = DB::table('tag_relations')
                ->whereIn('related_tag_id', $chunk)
                ->pluck('tag_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            foreach ($linkedIds as $id) {
                if (! in_array($id, $all, true)) {
                    $all[] = $id;
                    $queue[] = $id;
                }
            }
        }

        sort($all);

        return $all;
    }

    public function syncActivityTypeContexts(Tag $tag, array $types): void
    {
        $tag->contexts()->where('context_type', TagContext::CONTEXT_TYPE_ACTIVITY_TYPE)->delete();

        foreach ($types as $type) {
            $id = is_numeric($type) ? (int) $type : null;
            if (is_string($type) && ! is_numeric($type)) {
                $id = ActivityType::query()->where('slug', $type)->value('id');
            }
            if ($id !== null && ActivityType::query()->whereKey($id)->exists()) {
                $tag->contexts()->create([
                    'context_type' => TagContext::CONTEXT_TYPE_ACTIVITY_TYPE,
                    'context_id' => $id,
                ]);
            }
        }
    }

    /**
     * Whether a tag may appear in typeahead suggestions for the given activity type.
     * Tags with no activity_type contexts are universal; otherwise the type must match.
     */
    public function isTagEligibleForActivityTypeSuggestions(Tag $tag, ?int $activityTypeId): bool
    {
        $tag->loadMissing('contexts');

        $ids = $tag->contexts
            ->where('context_type', TagContext::CONTEXT_TYPE_ACTIVITY_TYPE)
            ->pluck('context_id')
            ->map(fn ($id) => (int) $id)
            ->values();

        if ($ids->isEmpty()) {
            return true;
        }

        if ($activityTypeId === null || $activityTypeId <= 0) {
            return false;
        }

        return $ids->contains($activityTypeId);
    }

    /**
     * Categories + tags payload for activity/group/profile tag pickers (shared, TTL-cached).
     *
     * @return array{
     *     categories: list<array{id: int, key: string, name: string}>,
     *     tags: list<array<string, mixed>>
     * }
     */
    public function cachedActivityFormPickerTaxonomy(string $locale): array
    {
        /** @var array{categories: list<array{id: int, key: string, name: string}>, tags: list<array<string, mixed>>} */
        return Cache::remember(
            'tag-picker-taxonomy:'.$locale.':v1',
            300,
            function () use ($locale): array {
                $categories = TagCategory::query()
                    ->with('translations')
                    ->orderBy('key')
                    ->get()
                    ->map(static fn (TagCategory $cat): array => [
                        'id' => (int) $cat->id,
                        'key' => (string) $cat->key,
                        'name' => (string) $cat->name($locale),
                    ])
                    ->values()
                    ->all();

                return [
                    'categories' => $categories,
                    'tags' => $this->tagsPayloadForActivityPicker(
                        Tag::query()->forActivityFormPicker()->get(),
                        $locale,
                    ),
                ];
            },
        );
    }

    public function forgetActivityFormPickerTaxonomy(?string $locale = null): void
    {
        if ($locale !== null) {
            Cache::forget('tag-picker-taxonomy:'.$locale.':v1');

            return;
        }

        foreach (['en', 'pl'] as $supportedLocale) {
            Cache::forget('tag-picker-taxonomy:'.$supportedLocale.':v1');
        }
    }

    /**
     * JSON-serializable rows for the activity tag picker (all tags; client filters suggestions by context).
     *
     * @param  Collection<int, Tag>  $tags
     * @return list<array<string, mixed>>
     */
    public function tagsPayloadForActivityPicker(Collection $tags, string $locale): array
    {
        $categoryNamesById = TagCategory::query()
            ->with('translations')
            ->orderBy('key')
            ->get()
            ->mapWithKeys(fn (TagCategory $cat) => [(int) $cat->id => (string) $cat->name($locale)])
            ->all();

        return $tags->map(function (Tag $tag) use ($locale, $categoryNamesById) {
            $tag->loadMissing(['translations', 'aliases', 'tagRelations', 'tagCategory.translations', 'contexts']);

            $localeTranslation = $tag->translations->firstWhere('locale', $locale);
            $fallbackTranslation = $localeTranslation ?: $tag->translations->firstWhere('locale', 'en');
            $categoryId = (int) ($tag->tag_category_id ?? 0);
            $categoryName = (string) (($tag->tagCategory?->name($locale) ?? '') ?: ($categoryNamesById[$categoryId] ?? ''));

            $contextActivityTypeIds = $tag->contexts
                ->where('context_type', TagContext::CONTEXT_TYPE_ACTIVITY_TYPE)
                ->pluck('context_id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();

            return [
                'id' => (int) $tag->id,
                'category_id' => $categoryId,
                'category_name' => $categoryName,
                'popularity_score' => (int) ($tag->popularity_score ?? 0),
                'slug' => (string) ($fallbackTranslation?->slug ?? ''),
                'labels' => $tag->translations->mapWithKeys(fn ($t) => [(string) $t->locale => (string) $t->label])->all(),
                'aliases' => $tag->aliases->pluck('alias')->filter()->map(fn ($a) => (string) $a)->values()->all(),
                'related_ids' => $tag->tagRelations->pluck('related_tag_id')->map(fn ($id) => (int) $id)->values()->all(),
                'context_activity_type_ids' => $contextActivityTypeIds,
            ];
        })->values()->all();
    }

    /**
     * @return Collection<int, ActivityType>
     */
    public function getActivityTypeContextsAttribute($tag): Collection
    {
        return $tag->contexts()
            ->where('context_type', TagContext::CONTEXT_TYPE_ACTIVITY_TYPE)
            ->get()
            ->map(fn (TagContext $c) => $c->activityType())
            ->filter();
    }
}

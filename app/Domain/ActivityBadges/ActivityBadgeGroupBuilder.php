<?php

namespace App\Domain\ActivityBadges;

use App\Enums\BadgeSemantic;
use App\Models\Activity;
use App\Models\Tag;
use Illuminate\Support\Collection;

class ActivityBadgeGroupBuilder
{
    /**
     * @return list<ActivityBadgeItem>
     */
    public function build(Activity $activity, ActivityBadgeGroupConfig $config): array
    {
        $surface = $this->surfaceKey($config->preset);
        /** @var array<string, mixed> $surfaceCfg */
        $surfaceCfg = config('activity-badges.surfaces.'.$surface, []);

        $chipOrder = config('activity-badges.chip_order', []);
        $orderIndices = [];
        foreach ($chipOrder as $index => $key) {
            if (is_string($key)) {
                $orderIndices[$key] = $index;
            }
        }

        $rows = [];

        if (($surfaceCfg['activity_type'] ?? false) && $activity->activityType?->slug) {
            $slug = $activity->activityType->slug;
            $rows[] = [
                'order' => $orderIndices['activity_type'] ?? 0,
                'tie' => (int) ($activity->activity_type_id ?? 0),
                'item' => new ActivityBadgeItem(
                    ActivityBadgeKind::ActivityType,
                    'activity_type:'.$activity->activity_type_id,
                    __('ui.activities.types.'.$slug),
                    $config->semanticFor(ActivityBadgeKind::ActivityType),
                    $config->iconFor(ActivityBadgeKind::ActivityType),
                    ActivityBadgeDefaults::outlineForKind(ActivityBadgeKind::ActivityType),
                    true,
                ),
            ];
        }

        $allowedTagCats = $config->onlyTagCategoryKeys ?? ($surfaceCfg['tag_category_keys'] ?? null);
        $tags = $this->resolveTags($activity, $config, $allowedTagCats);

        foreach ($tags as $tag) {
            $category = $tag->category;
            if ($category === null || $category === '') {
                continue;
            }
            $slotKey = 'tags:'.$category;
            $order = $orderIndices[$slotKey] ?? 800;
            $rows[] = [
                'order' => $order,
                'tie' => $tag->id,
                'item' => new ActivityBadgeItem(
                    ActivityBadgeKind::TaxonomyTag,
                    'tag:'.$tag->id,
                    $this->tagLabel($tag),
                    $config->semanticForTaxonomyTag($category),
                    $config->iconForTaxonomyTag($category),
                    ActivityBadgeDefaults::outlineForTaxonomyTag($category),
                    true,
                    null,
                    $tag->tagCategory?->name(app()->getLocale()),
                    $category,
                ),
            ];
        }

        if (($surfaceCfg['participation_mode'] ?? $surfaceCfg['requires_approval'] ?? false) && $activity->isHostApprovalMode()) {
            $rows[] = [
                'order' => $orderIndices['meta:requires_approval'] ?? 50,
                'tie' => 0,
                'item' => new ActivityBadgeItem(
                    ActivityBadgeKind::RequiresApproval,
                    'meta:requires_approval',
                    __('ui.activities.requires_approval_badge'),
                    $config->semanticFor(ActivityBadgeKind::RequiresApproval),
                    $config->iconFor(ActivityBadgeKind::RequiresApproval),
                    ActivityBadgeDefaults::outlineForKind(ActivityBadgeKind::RequiresApproval),
                    true,
                ),
            ];
        }
        if (($surfaceCfg['participation_mode'] ?? false) && $activity->isLotteryMode()) {
            $rows[] = [
                'order' => $orderIndices['meta:lottery'] ?? 50,
                'tie' => 1,
                'item' => new ActivityBadgeItem(
                    ActivityBadgeKind::Lottery,
                    'meta:lottery',
                    __('ui.activities.participation_mode_lottery_badge'),
                    $config->semanticFor(ActivityBadgeKind::Lottery),
                    $config->iconFor(ActivityBadgeKind::Lottery),
                    ActivityBadgeDefaults::outlineForKind(ActivityBadgeKind::Lottery),
                    true,
                ),
            ];
        }
        if (($surfaceCfg['allows_observers'] ?? false) && $activity->allows_observers) {
            $rows[] = [
                'order' => $orderIndices['meta:allows_observers'] ?? 51,
                'tie' => 0,
                'item' => new ActivityBadgeItem(
                    ActivityBadgeKind::AllowsObservers,
                    'meta:allows_observers',
                    __('ui.activities.allows_observers_badge'),
                    $config->semanticFor(ActivityBadgeKind::AllowsObservers),
                    $config->iconFor(ActivityBadgeKind::AllowsObservers),
                    ActivityBadgeDefaults::outlineForKind(ActivityBadgeKind::AllowsObservers),
                    true,
                ),
            ];
        }
        if (($surfaceCfg['collect_familiarity'] ?? false) && $activity->collect_familiarity) {
            $rows[] = [
                'order' => $orderIndices['meta:collect_familiarity'] ?? 52,
                'tie' => 0,
                'item' => new ActivityBadgeItem(
                    ActivityBadgeKind::CollectFamiliarity,
                    'meta:collect_familiarity',
                    __('ui.familiarity.badge'),
                    $config->semanticFor(ActivityBadgeKind::CollectFamiliarity),
                    $config->iconFor(ActivityBadgeKind::CollectFamiliarity),
                    ActivityBadgeDefaults::outlineForKind(ActivityBadgeKind::CollectFamiliarity),
                    true,
                ),
            ];
        }
        [$minimumAge, $maximumAge] = $this->resolvedAgeBounds($activity);
        if (($surfaceCfg['minimum_age'] ?? false) && ($minimumAge !== null || $maximumAge !== null)) {
            $rows[] = [
                'order' => $orderIndices['meta:minimum_age'] ?? 53,
                'tie' => 0,
                'item' => new ActivityBadgeItem(
                    ActivityBadgeKind::MinimumAge,
                    'meta:minimum_age',
                    $this->ageRangeBadgeLabel($minimumAge, $maximumAge),
                    $config->semanticFor(ActivityBadgeKind::MinimumAge),
                    $config->iconFor(ActivityBadgeKind::MinimumAge),
                    ActivityBadgeDefaults::outlineForKind(ActivityBadgeKind::MinimumAge),
                ),
            ];
        }

        usort($rows, function (array $a, array $b): int {
            if ($a['order'] !== $b['order']) {
                return $a['order'] <=> $b['order'];
            }

            return $a['tie'] <=> $b['tie'];
        });

        return array_map(static fn (array $r): ActivityBadgeItem => $r['item'], $rows);
    }

    /**
     * Activity type chips for contexts without an Activity model (e.g. open slot allowed types).
     *
     * @param  iterable<int, string>  $typeLabels  Already translated display strings
     * @return list<ActivityBadgeItem>
     */
    public function buildActivityTypeChips(
        iterable $typeLabels,
        ?BadgeSemantic $semantic = null,
        ?string $icon = null
    ): array {
        $resolvedSemantic = $semantic ?? ActivityBadgeDefaults::semanticForKind(ActivityBadgeKind::ActivityType);
        $resolvedIcon = $icon ?? ActivityBadgeDefaults::iconForKind(ActivityBadgeKind::ActivityType);
        $items = [];
        $i = 0;
        foreach ($typeLabels as $label) {
            $label = trim((string) $label);
            if ($label === '') {
                continue;
            }
            $items[] = new ActivityBadgeItem(
                ActivityBadgeKind::ActivityType,
                'activity_type:slot:'.$i,
                $label,
                $resolvedSemantic,
                $resolvedIcon,
                ActivityBadgeDefaults::outlineForKind(ActivityBadgeKind::ActivityType),
            );
            $i++;
        }

        return $items;
    }

    public function tagLabel(Tag $tag, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $translation = $tag->translations->firstWhere('locale', $locale)
            ?? $tag->translations->first();

        return $translation?->label
            ?? $translation?->slug
            ?? '#'.$tag->id;
    }

    /**
     * @return array{0: int|null, 1: int|null}
     */
    private function resolvedAgeBounds(Activity $activity): array
    {
        return [
            $this->positiveAgeOrNull($activity->minimum_age),
            $this->positiveAgeOrNull($activity->maximum_age),
        ];
    }

    private function positiveAgeOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $age = (int) $value;

        return $age >= 1 ? $age : null;
    }

    private function ageRangeBadgeLabel(?int $min, ?int $max): string
    {
        if ($min !== null && $max !== null) {
            return __('ui.activities.age_badge', ['range' => $min.'–'.$max]);
        }

        if ($min !== null) {
            return __('ui.activities.age_badge', ['range' => $min.'+']);
        }

        return __('ui.activities.age_badge_max_only', ['max' => $max]);
    }

    private function surfaceKey(ActivityBadgePreset $preset): string
    {
        return match ($preset) {
            ActivityBadgePreset::ActivityHero => 'activity_hero',
            ActivityBadgePreset::EventSlotCard => 'event_slot',
            ActivityBadgePreset::BrowseCard => 'browse_card',
            ActivityBadgePreset::EventProposal => 'event_proposal',
        };
    }

    /**
     * @param  list<string>|null  $allowedCategoryKeys
     * @return Collection<int, Tag>
     */
    private function resolveTags(Activity $activity, ActivityBadgeGroupConfig $config, ?array $allowedCategoryKeys): Collection
    {
        /** @var Collection<int, Tag> $tags */
        $tags = $config->tagsOverride ?? $activity->tags;
        $tags = $tags->values();

        if ($allowedCategoryKeys !== null) {
            $tags = $tags->filter(fn (Tag $t) => in_array($t->category, $allowedCategoryKeys, true))->values();
        }

        return $tags;
    }
}

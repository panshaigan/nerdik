<?php

namespace App\Domain\ActivityBadges;

final class ActivityBadgeShowHeaderPartition
{
    /**
     * @param  list<ActivityBadgeItem>  $items
     * @return array{decision: list<ActivityBadgeItem>, taxonomy: list<ActivityBadgeItem>}
     */
    public static function partition(array $items): array
    {
        $decision = [];
        $taxonomy = [];

        foreach ($items as $item) {
            if ($item->isDecisionSignal()) {
                $decision[] = $item;

                continue;
            }

            if (
                $item->kind === ActivityBadgeKind::TaxonomyTag
                || $item->kind === ActivityBadgeKind::ActivityType
            ) {
                $taxonomy[] = $item;
            }
        }

        return [
            'decision' => $decision,
            'taxonomy' => $taxonomy,
        ];
    }
}

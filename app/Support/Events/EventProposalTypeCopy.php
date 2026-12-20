<?php

declare(strict_types=1);

namespace App\Support\Events;

use App\Models\Activity;
use App\Models\ActivityType;
use App\Models\Event;
use App\Models\Slot;
use Illuminate\Support\Collection;

/**
 * Builds locale-aware propose-noun phrases from an event programme's known activity types.
 */
final class EventProposalTypeCopy
{
    private const MAX_LISTED_NOUNS = 3;

    public function typesPhraseForEvent(Event $event): string
    {
        if (! $event->relationLoaded('slots')) {
            $event->load(['slots.activityTypes', 'slots.activity.activityType']);
        } else {
            $event->slots->loadMissing(['activityTypes', 'activity.activityType']);
        }

        return $this->typesPhraseForSlots($event->slots);
    }

    public function proposeActivityLabelForEvent(Event $event): string
    {
        return (string) __('ui.events.propose_activity', [
            'types' => $this->typesPhraseForEvent($event),
        ]);
    }

    /**
     * @param  Collection<int, Slot>  $slots
     */
    public function typesPhraseForSlots(Collection $slots): string
    {
        if ($slots->isEmpty()) {
            return (string) __('ui.activities.propose_noun_fallback');
        }

        $nouns = $this->distinctProposeNounsFromSlots($slots);

        if ($nouns === []) {
            return (string) __('ui.activities.propose_noun_fallback');
        }

        return $this->joinNouns($nouns);
    }

    /**
     * @param  Collection<int, Slot>  $slots
     * @return list<string>
     */
    private function distinctProposeNounsFromSlots(Collection $slots): array
    {
        $slugOrder = array_flip(ActivityType::slugs());
        $slugs = [];

        foreach ($slots as $slot) {
            foreach ($this->typeSlugsForSlot($slot) as $slug) {
                $slugs[$slug] = true;
            }
        }

        $orderedSlugs = array_keys($slugs);
        usort($orderedSlugs, static fn (string $a, string $b): int => ($slugOrder[$a] ?? PHP_INT_MAX) <=> ($slugOrder[$b] ?? PHP_INT_MAX));

        $nouns = [];
        $seen = [];

        foreach ($orderedSlugs as $slug) {
            $noun = (string) __('ui.activities.propose_nouns.'.$slug);
            if ($noun === 'ui.activities.propose_nouns.'.$slug) {
                continue;
            }
            if (isset($seen[$noun])) {
                continue;
            }
            $seen[$noun] = true;
            $nouns[] = $noun;
        }

        return $nouns;
    }

    /**
     * @return list<string>
     */
    private function typeSlugsForSlot(Slot $slot): array
    {
        $slugs = [];

        $allowedTypes = $slot->relationLoaded('activityTypes')
            ? $slot->getRelationValue('activityTypes')
            : $slot->activityTypes;

        if ($allowedTypes->isNotEmpty()) {
            foreach ($allowedTypes as $type) {
                $slug = $type->slug ?? null;
                if (is_string($slug) && $slug !== '') {
                    $slugs[] = $slug;
                }
            }
        }

        $activity = $slot->relationLoaded('activity')
            ? $slot->getRelationValue('activity')
            : $slot->activity;

        if ($activity instanceof Activity) {
            $activityType = $activity->relationLoaded('activityType')
                ? $activity->getRelationValue('activityType')
                : $activity->activityType;
            $slug = $activityType?->slug;
            if (is_string($slug) && $slug !== '') {
                $slugs[] = $slug;
            }
        }

        return $slugs;
    }

    /**
     * @param  list<string>  $nouns
     */
    private function joinNouns(array $nouns): string
    {
        $total = count($nouns);

        if ($total === 1) {
            return $nouns[0];
        }

        if ($total === 2) {
            return (string) __('ui.events.propose_types_pair', [
                'first' => $nouns[0],
                'second' => $nouns[1],
            ]);
        }

        $hasOverflow = $total > self::MAX_LISTED_NOUNS;
        $listed = array_slice($nouns, 0, self::MAX_LISTED_NOUNS);

        $joined = (string) __('ui.events.propose_types_triple', [
            'first' => $listed[0],
            'second' => $listed[1],
            'third' => $listed[2],
        ]);

        if ($hasOverflow) {
            return trim($joined.' '.__('ui.events.propose_types_overflow'));
        }

        return $joined;
    }
}

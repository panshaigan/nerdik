<?php

declare(strict_types=1);

namespace App\Support\Browse;

use App\Models\ActivityType;
use Illuminate\Support\Facades\DB;

/**
 * Distinct activity-type slugs for event listing-card badges, without eager-loading
 * every slot/activity graph onto each Event model.
 */
final class EventListingActivityTypeSlugs
{
    private const string REQUEST_MEMO_KEY = 'nerdik.event_listing_activity_type_slugs';

    /**
     * @param  list<int>  $eventIds
     */
    public function prime(array $eventIds): void
    {
        $normalized = $this->normalizeIds($eventIds);
        if ($normalized === []) {
            return;
        }

        /** @var array<int, list<string>> $memo */
        $memo = request()->attributes->get(self::REQUEST_MEMO_KEY, []);
        $missing = array_values(array_filter(
            $normalized,
            static fn (int $id): bool => ! array_key_exists($id, $memo),
        ));
        if ($missing === []) {
            return;
        }

        foreach ($missing as $id) {
            $memo[$id] = [];
        }

        $rows = DB::query()
            ->fromSub(
                DB::table('slots')
                    ->join('activities', 'activities.id', '=', 'slots.activity_id')
                    ->join('activity_types', 'activity_types.id', '=', 'activities.activity_type_id')
                    ->whereIn('slots.event_id', $missing)
                    ->whereNull('slots.deleted_at')
                    ->whereNull('activities.deleted_at')
                    ->select([
                        'slots.event_id',
                        'activity_types.slug',
                    ])
                    ->unionAll(
                        DB::table('slots')
                            ->join('activity_type_slot', 'activity_type_slot.slot_id', '=', 'slots.id')
                            ->join('activity_types', 'activity_types.id', '=', 'activity_type_slot.activity_type_id')
                            ->whereIn('slots.event_id', $missing)
                            ->whereNull('slots.deleted_at')
                            ->select([
                                'slots.event_id',
                                'activity_types.slug',
                            ])
                    ),
                'listing_type_slugs',
            )
            ->select(['event_id', 'slug'])
            ->distinct()
            ->get();

        foreach ($rows as $row) {
            $eventId = (int) $row->event_id;
            $slug = is_string($row->slug) ? $row->slug : '';
            if ($slug === '' || ! array_key_exists($eventId, $memo)) {
                continue;
            }
            $memo[$eventId][] = $slug;
        }

        $order = array_flip(ActivityType::slugs());
        foreach ($memo as $eventId => $slugs) {
            if ($slugs === []) {
                continue;
            }
            $unique = array_values(array_unique($slugs));
            usort(
                $unique,
                static fn (string $a, string $b): int => ($order[$a] ?? PHP_INT_MAX) <=> ($order[$b] ?? PHP_INT_MAX),
            );
            $memo[$eventId] = $unique;
        }

        request()->attributes->set(self::REQUEST_MEMO_KEY, $memo);
    }

    /**
     * @return list<string>
     */
    public function forEvent(int $eventId): array
    {
        if ($eventId <= 0) {
            return [];
        }

        /** @var array<int, list<string>> $memo */
        $memo = request()->attributes->get(self::REQUEST_MEMO_KEY, []);
        if (! array_key_exists($eventId, $memo)) {
            $this->prime([$eventId]);
            /** @var array<int, list<string>> $memo */
            $memo = request()->attributes->get(self::REQUEST_MEMO_KEY, []);
        }

        return $memo[$eventId] ?? [];
    }

    /**
     * @param  list<int|string>  $eventIds
     * @return list<int>
     */
    private function normalizeIds(array $eventIds): array
    {
        return array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => (int) $id, $eventIds),
            static fn (int $id): bool => $id > 0,
        )));
    }
}

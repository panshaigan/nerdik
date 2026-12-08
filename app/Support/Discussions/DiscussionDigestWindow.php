<?php

declare(strict_types=1);

namespace App\Support\Discussions;

use Carbon\CarbonImmutable;
use DateTimeZone;

final class DiscussionDigestWindow
{
    /**
     * @param  list<int>  $digestHours  Local hours when digests send (e.g. 8, 14, 20).
     * @return array{start: CarbonImmutable, end: CarbonImmutable, slotHour: int}
     */
    public function forLocalNow(CarbonImmutable $nowUtc, DateTimeZone $timezone, array $digestHours): array
    {
        $sorted = array_values(array_unique(array_map(intval(...), $digestHours)));
        sort($sorted);

        $local = $nowUtc->setTimezone($timezone);
        $currentHour = (int) $local->format('G');

        if (! in_array($currentHour, $sorted, true)) {
            throw new \InvalidArgumentException('Current local hour is not a digest slot.');
        }

        $slotIndex = array_search($currentHour, $sorted, true);
        assert(is_int($slotIndex));

        $end = $local->startOfHour();

        if ($slotIndex === 0) {
            $previousHour = $sorted[count($sorted) - 1];
            $start = $end->subDay()->setTime($previousHour, 0);
        } else {
            $previousHour = $sorted[$slotIndex - 1];
            $start = $end->setTime($previousHour, 0);
        }

        return [
            'start' => $start,
            'end' => $end,
            'slotHour' => $currentHour,
        ];
    }
}

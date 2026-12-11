<?php

declare(strict_types=1);

namespace App\Support\Events;

use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Bumps an event datetime by one calendar month for duplicate prefill,
 * preserving local wall-clock time and weekday in the display timezone.
 *
 * Weekday correction always advances (never wraps backward) so a start/end
 * pair such as Saturday–Sunday stays in chronological order.
 */
final class EventEditionDateBumper
{
    /**
     * @return Carbon Mutable instance in the display timezone
     */
    public function bump(CarbonInterface $date): Carbon
    {
        $tz = display_timezone();
        $local = Carbon::parse($date)->timezone($tz);
        $weekday = $local->dayOfWeek;
        $hour = $local->hour;
        $minute = $local->minute;
        $second = $local->second;

        $bumped = $local->copy()->addMonthNoOverflow();
        $bumped->setTime($hour, $minute, $second);

        $daysUntilWeekday = ($weekday - $bumped->dayOfWeek + 7) % 7;
        if ($daysUntilWeekday !== 0) {
            $bumped->addDays($daysUntilWeekday);
            $bumped->setTime($hour, $minute, $second);
        }

        return $bumped;
    }

    public function formatForDatetimeLocal(CarbonInterface $date): string
    {
        return $this->bump($date)->format(datetime_local_input_format());
    }
}

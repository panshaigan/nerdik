<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Notifications\Scheduled\ScheduledPeriodicDigestSender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendScheduledPeriodicDigestJob implements ShouldQueue
{
    use Queueable;

    /**
     * Stay under the default queue retry_after (90s) with headroom for larger cohorts.
     */
    public int $timeout = 75;

    public function handle(ScheduledPeriodicDigestSender $sender): void
    {
        $sender->sendDueDigests();
    }
}

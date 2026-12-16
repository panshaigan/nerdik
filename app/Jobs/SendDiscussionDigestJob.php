<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Notifications\Scheduled\DiscussionDigestSender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendDiscussionDigestJob implements ShouldQueue
{
    use Queueable;

    /**
     * Stay under the default queue retry_after (90s) with headroom for larger cohorts.
     */
    public int $timeout = 75;

    public function handle(DiscussionDigestSender $sender): void
    {
        $sender->sendDueDigests();
    }
}

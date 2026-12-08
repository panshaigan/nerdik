<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Notifications\Scheduled\DiscussionDigestSender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendDiscussionDigestJob implements ShouldQueue
{
    use Queueable;

    public function handle(DiscussionDigestSender $sender): void
    {
        $sender->sendDueDigests();
    }
}

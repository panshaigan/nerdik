<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Notifications\Scheduled\DiscussionDigestSender;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('notifications:discussion-digest')]
#[Description('Send scheduled discussion digest emails')]
class SendDiscussionDigestCommand extends Command
{
    public function __construct(
        private readonly DiscussionDigestSender $sender,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $sent = $this->sender->sendDueDigests();

        $this->info("Sent {$sent} discussion digest(s).");

        return self::SUCCESS;
    }
}

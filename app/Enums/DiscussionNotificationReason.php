<?php

declare(strict_types=1);

namespace App\Enums;

enum DiscussionNotificationReason: string
{
    case Reply = 'reply';
    case Mention = 'mention';
    case NewPost = 'new_post';
}

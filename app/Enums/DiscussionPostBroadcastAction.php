<?php

declare(strict_types=1);

namespace App\Enums;

enum DiscussionPostBroadcastAction: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Deleted = 'deleted';
    case Hidden = 'hidden';
    case Restored = 'restored';
}

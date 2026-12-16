<?php

namespace App\Enums;

enum ActivityTimelineSource: string
{
    case Self = 'self';
    case Host = 'host';
    case Organizer = 'organizer';
    case Admin = 'admin';
    case Lottery = 'lottery';
    case GroupPrefill = 'group_prefill';
    case Proposal = 'proposal';
    case HostBan = 'host_ban';
    case System = 'system';
}

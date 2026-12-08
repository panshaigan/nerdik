<?php

namespace App\Enums;

enum ActivityProposalKind: string
{
    case Host = 'host';
    case Player = 'player';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

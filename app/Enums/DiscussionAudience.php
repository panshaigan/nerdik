<?php

declare(strict_types=1);

namespace App\Enums;

enum DiscussionAudience: string
{
    case Everyone = 'everyone';
    case Context = 'context';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return match ($this) {
            self::Everyone => __('ui.discussions.audience_everyone'),
            self::Context => __('ui.discussions.audience_context'),
        };
    }
}

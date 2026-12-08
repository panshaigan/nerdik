<?php

declare(strict_types=1);

namespace App\Support\Discussions;

final class DiscussionTabLabel
{
    public static function forCount(int $count): string
    {
        if ($count <= 0) {
            return (string) __('ui.discussions.tab');
        }

        return trans_choice('ui.discussions.tab_with_count', $count, ['count' => $count]);
    }
}

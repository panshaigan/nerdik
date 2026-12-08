<?php

declare(strict_types=1);

namespace App\Support\Discussions;

final class DiscussionTabLabel
{
    public static function forCount(int $count): string
    {
        $label = e((string) __('ui.discussions.tab'));

        if ($count <= 0) {
            return $label;
        }

        return $label.' <span class="badge badge-primary badge-sm ml-2">'.(int) $count.'</span>';
    }
}

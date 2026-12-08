<?php

declare(strict_types=1);

namespace App\Support\Events;

final class PlayerProposalTabLabel
{
    public static function forCount(int $count): string
    {
        $label = e((string) __('ui.player_proposals.tab_label'));

        if ($count <= 0) {
            return $label;
        }

        return $label.' <span class="badge badge-secondary badge-sm ml-2">'.(int) $count.'</span>';
    }
}

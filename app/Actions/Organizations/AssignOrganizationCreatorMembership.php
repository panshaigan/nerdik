<?php

declare(strict_types=1);

namespace App\Actions\Organizations;

use App\Models\Organization;
use App\Models\User;

final class AssignOrganizationCreatorMembership
{
    public function __invoke(Organization $organization): void
    {
        $creatorId = $organization->created_by;
        if ($creatorId === null) {
            return;
        }

        User::query()
            ->whereKey($creatorId)
            ->update(['organization_id' => $organization->id]);
    }
}

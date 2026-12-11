<?php

declare(strict_types=1);

namespace Tests\Unit\Actions\Organizations;

use App\Actions\Organizations\AssignOrganizationCreatorMembership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class AssignOrganizationCreatorMembershipTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_assigns_creator_to_the_new_organization(): void
    {
        $creator = User::factory()->create(['organization_id' => null]);

        $organization = Organization::factory()->create([
            'created_by' => $creator->id,
            'updated_by' => $creator->id,
        ]);

        $this->assertSame($organization->id, $creator->fresh()->organization_id);
    }

    #[Test]
    public function it_reassigns_creator_when_they_already_belong_to_another_organization(): void
    {
        $previousOrganization = Organization::factory()->create();
        $creator = User::factory()->create(['organization_id' => $previousOrganization->id]);

        $organization = Organization::factory()->create([
            'created_by' => $creator->id,
            'updated_by' => $creator->id,
        ]);

        $this->assertSame($organization->id, $creator->fresh()->organization_id);
    }

    #[Test]
    public function it_does_nothing_when_organization_has_no_creator(): void
    {
        $user = User::factory()->create(['organization_id' => null]);

        $organization = Organization::factory()->make([
            'created_by' => null,
        ]);
        $organization->id = 999;

        app(AssignOrganizationCreatorMembership::class)($organization);

        $this->assertNull($user->fresh()->organization_id);
    }
}

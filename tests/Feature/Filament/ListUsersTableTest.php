<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Filament\Admin\Resources\Users\Pages\ListUsers;
use App\Models\Activity;
use App\Models\ActivityUser;
use App\Models\ActivityWaitlistEntry;
use App\Models\Event;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ListUsersTableTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    #[Test]
    public function users_list_defaults_to_newest_id_first(): void
    {
        $older = User::factory()->create(['name' => 'Older Member']);
        $newer = User::factory()->create(['name' => 'Newer Member']);
        $admin = User::factory()->admin()->create();

        $this->assertTrue($newer->id > $older->id);

        Livewire::actingAs($admin)
            ->test(ListUsers::class)
            ->assertCanSeeTableRecords([$newer, $older], inOrder: true);
    }

    #[Test]
    public function users_list_shows_activity_and_event_engagement_counts(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create(['name' => 'Engaged Member']);

        Activity::factory()->count(2)->create(['created_by' => $user->id]);

        $participated = Activity::factory()->create();
        ActivityUser::query()->create([
            'activity_id' => $participated->id,
            'user_id' => $user->id,
            'is_absent' => false,
            'deleted_at' => null,
        ]);

        $softDeletedParticipation = Activity::factory()->create();
        ActivityUser::query()->create([
            'activity_id' => $softDeletedParticipation->id,
            'user_id' => $user->id,
            'is_absent' => false,
            'deleted_at' => now(),
        ]);

        ActivityWaitlistEntry::factory()->count(3)->create([
            'user_id' => $user->id,
        ]);

        Event::factory()->count(4)->create(['created_by' => $user->id]);

        Livewire::actingAs($admin)
            ->test(ListUsers::class)
            ->assertCanSeeTableRecords([$user])
            ->assertTableColumnStateSet('hosted_activities_count', 2, record: $user)
            ->assertTableColumnStateSet('participated_activities_count', 1, record: $user)
            ->assertTableColumnStateSet('waitlisted_activities_count', 3, record: $user)
            ->assertTableColumnStateSet('created_events_count', 4, record: $user);
    }
}

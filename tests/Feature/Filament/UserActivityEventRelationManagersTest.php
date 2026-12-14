<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Filament\Admin\Resources\Activities\ActivityResource;
use App\Filament\Admin\Resources\Events\EventResource;
use App\Filament\Admin\Resources\Users\Pages\EditUser;
use App\Filament\Admin\Resources\Users\RelationManagers\CreatedEventsRelationManager;
use App\Filament\Admin\Resources\Users\RelationManagers\HostedActivitiesRelationManager;
use App\Filament\Admin\Resources\Users\RelationManagers\ParticipatedActivitiesRelationManager;
use App\Filament\Admin\Resources\Users\RelationManagers\WaitlistedActivitiesRelationManager;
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

final class UserActivityEventRelationManagersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    #[Test]
    public function hosted_activities_relation_manager_lists_and_links_to_activity_edit(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();
        $activity = Activity::factory()->create([
            'name' => 'Hosted Laser Tag',
            'created_by' => $user->id,
        ]);

        Livewire::actingAs($admin)
            ->test(HostedActivitiesRelationManager::class, [
                'ownerRecord' => $user,
                'pageClass' => EditUser::class,
            ])
            ->assertCanSeeTableRecords([$activity])
            ->assertTableActionHasUrl(
                'edit',
                ActivityResource::getUrl('edit', ['record' => $activity]),
                $activity,
            );
    }

    #[Test]
    public function participated_activities_relation_manager_lists_active_roster_only(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        $active = Activity::factory()->create(['name' => 'Active Roster Game']);
        ActivityUser::query()->create([
            'activity_id' => $active->id,
            'user_id' => $user->id,
            'is_absent' => false,
            'deleted_at' => null,
        ]);

        $removed = Activity::factory()->create(['name' => 'Removed Roster Game']);
        ActivityUser::query()->create([
            'activity_id' => $removed->id,
            'user_id' => $user->id,
            'is_absent' => false,
            'deleted_at' => now(),
        ]);

        Livewire::actingAs($admin)
            ->test(ParticipatedActivitiesRelationManager::class, [
                'ownerRecord' => $user,
                'pageClass' => EditUser::class,
            ])
            ->assertCanSeeTableRecords([$active])
            ->assertCanNotSeeTableRecords([$removed])
            ->assertTableActionHasUrl(
                'edit',
                ActivityResource::getUrl('edit', ['record' => $active]),
                $active,
            );
    }

    #[Test]
    public function waitlisted_activities_relation_manager_lists_and_links_to_activity_edit(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();
        $activity = Activity::factory()->create(['name' => 'Waitlisted Board Game']);
        ActivityWaitlistEntry::factory()->create([
            'activity_id' => $activity->id,
            'user_id' => $user->id,
            'position' => 1,
        ]);

        Livewire::actingAs($admin)
            ->test(WaitlistedActivitiesRelationManager::class, [
                'ownerRecord' => $user,
                'pageClass' => EditUser::class,
            ])
            ->assertCanSeeTableRecords([$activity])
            ->assertTableActionHasUrl(
                'edit',
                ActivityResource::getUrl('edit', ['record' => $activity]),
                $activity,
            );
    }

    #[Test]
    public function created_events_relation_manager_lists_and_links_to_event_edit(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();
        $event = Event::factory()->create([
            'name' => 'Organized Convention',
            'created_by' => $user->id,
        ]);

        Livewire::actingAs($admin)
            ->test(CreatedEventsRelationManager::class, [
                'ownerRecord' => $user,
                'pageClass' => EditUser::class,
            ])
            ->assertCanSeeTableRecords([$event])
            ->assertTableActionHasUrl(
                'edit',
                EventResource::getUrl('edit', ['record' => $event]),
                $event,
            );
    }
}

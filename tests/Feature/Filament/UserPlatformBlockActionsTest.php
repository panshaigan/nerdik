<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Enums\AvatarSource;
use App\Filament\Admin\Pages\ModerateContent;
use App\Filament\Admin\Resources\Users\Pages\EditUser;
use App\Filament\Admin\Resources\Users\Pages\ListUsers;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AttachesFixtureMedia;
use Tests\TestCase;

final class UserPlatformBlockActionsTest extends TestCase
{
    use AttachesFixtureMedia;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    #[Test]
    public function admin_can_block_user_from_users_list(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create();

        Livewire::actingAs($admin)
            ->test(ListUsers::class)
            ->callAction(TestAction::make('blockUser')->table($target), [
                'reason' => 'abuse',
            ])
            ->assertNotified();

        $fresh = $target->fresh();
        $this->assertTrue($fresh->isBlocked());
        $this->assertSame($admin->id, $fresh->blocked_by);
        $this->assertSame('abuse', $fresh->blocked_reason);
    }

    #[Test]
    public function admin_can_unblock_user_from_edit_page(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->blocked($admin)->create();

        Livewire::actingAs($admin)
            ->test(EditUser::class, ['record' => $target->id])
            ->callAction('unblockUser')
            ->assertNotified();

        $this->assertFalse($target->fresh()->isBlocked());
    }

    #[Test]
    public function impersonate_action_is_hidden_for_blocked_user(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->blocked($admin)->create();

        Livewire::actingAs($admin)
            ->test(ListUsers::class)
            ->assertActionHidden(TestAction::make('impersonate')->table($target));
    }

    #[Test]
    public function admin_can_block_user_from_moderation_profiles_tab(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create(['nickname' => 'moderation_block_target']);
        $target->profile()->update([
            'avatar_source' => AvatarSource::Uploaded,
        ]);
        $this->attachTagSampleMedia($target, collection: 'avatar');

        Livewire::actingAs($admin)
            ->test(ModerateContent::class)
            ->assertCanSeeTableRecords([$target])
            ->callAction(TestAction::make('blockUser')->table($target))
            ->assertNotified();

        $this->assertTrue($target->fresh()->isBlocked());
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire;

use App\Enums\ParticipationMode;
use App\Livewire\Activities\ShowActivityParticipationTab;
use App\Livewire\Layout\ContactBadgeSheet;
use App\Models\Activity;
use App\Models\ActivityUser;
use App\Models\ActivityWaitlistEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ShowActivityParticipationContactTriggerTest extends TestCase
{
    use RefreshDatabase;

    public function test_roster_uses_contact_sheet_triggers_instead_of_nested_livewire_badges(): void
    {
        $host = User::factory()->create();
        $participant = User::factory()->create();
        $waitlistUser = User::factory()->create();
        $viewer = User::factory()->create();

        $activity = Activity::factory()->create([
            'created_by' => $host->id,
            'updated_by' => $host->id,
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'participation_mode' => ParticipationMode::HostApproval,
        ]);

        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $participant->id,
        ]);

        ActivityWaitlistEntry::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $waitlistUser->id,
        ]);

        $html = Livewire::actingAs($viewer)
            ->test(ShowActivityParticipationTab::class, ['activityId' => $activity->id])
            ->html();

        $this->assertStringNotContainsString('data-ui="user-badge-contact"', $html);
        $this->assertStringContainsString('data-ui="activity-show-participant-contact-trigger"', $html);
        $this->assertStringContainsString('data-ui="activity-show-waitlist-contact-trigger"', $html);
        $this->assertStringContainsString(
            '$dispatch(\'open-user-contact-sheet\', { userId: '.$participant->id,
            $html
        );
    }

    public function test_roster_contact_trigger_opens_layout_contact_sheet(): void
    {
        $host = User::factory()->create();
        $participant = User::factory()->create(['nickname' => 'Roster Player']);
        $viewer = User::factory()->create();

        $activity = Activity::factory()->create([
            'created_by' => $host->id,
            'updated_by' => $host->id,
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
        ]);

        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $participant->id,
        ]);

        Livewire::actingAs($viewer)
            ->test(ContactBadgeSheet::class)
            ->dispatch('open-user-contact-sheet', userId: $participant->id, contextActivityId: $activity->id)
            ->assertSet('userModalOpen', true)
            ->assertSee('Roster Player');
    }
}

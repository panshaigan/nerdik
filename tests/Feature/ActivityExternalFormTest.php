<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ParticipationMode;
use App\Livewire\Activities\ManageActivityForm;
use App\Livewire\Activities\ShowActivityParticipationTab;
use App\Livewire\Browse\ListingActivityPreviewModal;
use App\Models\Activity;
use App\Models\ActivityUser;
use App\Models\ActivityWaitlistEntry;
use App\Models\User;
use App\Services\ActivityParticipantRosterService;
use App\Services\EventActivitySignupService;
use Database\Seeders\ActivityTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ActivityExternalFormTest extends TestCase
{
    use RefreshDatabase;

    private const MICROSOFT_FORM = 'https://forms.cloud.microsoft/Pages/ResponsePage.aspx?id=test-form-id&route=shorturl';

    private const GOOGLE_FORM = 'https://docs.google.com/forms/d/e/1FAIpQLSc-example/viewform';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ActivityTypeSeeder::class);
    }

    #[Test]
    public function test_host_can_save_microsoft_and_google_form_urls(): void
    {
        $host = User::factory()->create();
        $activity = Activity::factory()->create([
            'created_by' => $host->id,
            'updated_by' => $host->id,
            'hosting_mode' => Activity::HOSTING_MODE_DRAFT,
        ]);

        Livewire::actingAs($host)
            ->test(ManageActivityForm::class, ['activity' => $activity])
            ->set('external_form_url', self::MICROSOFT_FORM)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(self::MICROSOFT_FORM, $activity->fresh()->external_form_url);

        Livewire::actingAs($host)
            ->test(ManageActivityForm::class, ['activity' => $activity->fresh()])
            ->set('external_form_url', self::GOOGLE_FORM)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(self::GOOGLE_FORM, $activity->fresh()->external_form_url);
    }

    #[Test]
    public function test_invalid_form_urls_fail_validation(): void
    {
        $host = User::factory()->create();
        $activity = Activity::factory()->create([
            'created_by' => $host->id,
            'updated_by' => $host->id,
            'hosting_mode' => Activity::HOSTING_MODE_DRAFT,
        ]);

        Livewire::actingAs($host)
            ->test(ManageActivityForm::class, ['activity' => $activity])
            ->set('external_form_url', 'https://forms.gle/short')
            ->call('save')
            ->assertHasErrors(['external_form_url']);

        Livewire::actingAs($host)
            ->test(ManageActivityForm::class, ['activity' => $activity])
            ->set('external_form_url', 'http://forms.cloud.microsoft/Pages/ResponsePage.aspx?id=x')
            ->call('save')
            ->assertHasErrors(['external_form_url']);
    }

    #[Test]
    public function test_join_enrolls_immediately_opens_sheet_and_acknowledge_stores_timestamp(): void
    {
        [$host, $member, $activity] = $this->openActivityWithForm();

        Livewire::actingAs($member)
            ->test(ShowActivityParticipationTab::class, ['activityId' => $activity->id])
            ->call('join')
            ->assertSet('externalFormModalOpen', true)
            ->assertSet('participantsInfoModalOpen', false);

        $participant = ActivityUser::query()
            ->where('activity_id', $activity->id)
            ->where('user_id', $member->id)
            ->first();

        $this->assertNotNull($participant);
        $this->assertNull($participant->external_form_acknowledged_at);

        Livewire::actingAs($member)
            ->test(ShowActivityParticipationTab::class, ['activityId' => $activity->id])
            ->call('reopenExternalFormSheet')
            ->assertSet('externalFormModalOpen', true)
            ->call('acknowledgeExternalFormSubmitted')
            ->assertSet('externalFormModalOpen', false);

        $this->assertNotNull($participant->fresh()->external_form_acknowledged_at);
    }

    #[Test]
    public function test_close_without_acknowledge_leaves_timestamp_null(): void
    {
        [, $member, $activity] = $this->openActivityWithForm();

        Livewire::actingAs($member)
            ->test(ShowActivityParticipationTab::class, ['activityId' => $activity->id])
            ->call('join')
            ->call('closeExternalFormSheetWithoutAcknowledgement')
            ->assertSet('externalFormModalOpen', false);

        $participant = ActivityUser::query()
            ->where('activity_id', $activity->id)
            ->where('user_id', $member->id)
            ->first();

        $this->assertNotNull($participant);
        $this->assertNull($participant->external_form_acknowledged_at);
    }

    #[Test]
    public function test_waitlist_join_opens_external_form_sheet(): void
    {
        $host = User::factory()->create();
        $member = User::factory()->create();
        $activity = Activity::factory()->create([
            'created_by' => $host->id,
            'updated_by' => $host->id,
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'participation_mode' => ParticipationMode::HostApproval,
            'external_form_url' => self::MICROSOFT_FORM,
            'max_participants' => 5,
            'starts_at' => now()->addWeek(),
            'ends_at' => now()->addWeek()->addHours(3),
        ]);

        Livewire::actingAs($member)
            ->test(ShowActivityParticipationTab::class, ['activityId' => $activity->id])
            ->call('joinWaitlist')
            ->assertSet('externalFormModalOpen', true);

        $entry = ActivityWaitlistEntry::query()
            ->where('activity_id', $activity->id)
            ->where('user_id', $member->id)
            ->first();

        $this->assertNotNull($entry);
        $this->assertNull($entry->external_form_acknowledged_at);
    }

    #[Test]
    public function test_join_with_form_and_participants_info_defers_info_modal_until_form_closes(): void
    {
        [, $member, $activity] = $this->openActivityWithForm(participantsOnly: '<p>Secret player briefing</p>');

        Livewire::actingAs($member)
            ->test(ShowActivityParticipationTab::class, ['activityId' => $activity->id])
            ->call('join')
            ->assertSet('externalFormModalOpen', true)
            ->assertSet('participantsInfoModalOpen', false)
            ->call('closeExternalFormSheetWithoutAcknowledgement')
            ->assertSet('externalFormModalOpen', false)
            ->assertSet('participantsInfoModalOpen', true);
    }

    #[Test]
    public function test_preview_join_and_waitlist_open_external_form_sheet(): void
    {
        [$host, $member, $activity] = $this->openActivityWithForm();

        Livewire::withoutLazyLoading()
            ->actingAs($member)
            ->test(ListingActivityPreviewModal::class)
            ->call('handleOpenListingActivityPreview', $activity->id)
            ->call('joinPreviewActivity')
            ->assertSet('externalFormModalOpen', true);

        ActivityUser::query()->where('activity_id', $activity->id)->where('user_id', $member->id)->delete();

        $approvalActivity = Activity::factory()->create([
            'created_by' => $host->id,
            'updated_by' => $host->id,
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'participation_mode' => ParticipationMode::HostApproval,
            'external_form_url' => self::MICROSOFT_FORM,
            'max_participants' => 5,
            'starts_at' => now()->addWeek(),
            'ends_at' => now()->addWeek()->addHours(3),
        ]);

        Livewire::withoutLazyLoading()
            ->actingAs($member)
            ->test(ListingActivityPreviewModal::class)
            ->call('handleOpenListingActivityPreview', $approvalActivity->id)
            ->call('joinPreviewWaitlist')
            ->assertSet('externalFormModalOpen', true);
    }

    #[Test]
    public function test_waitlist_promotion_and_move_to_waitlist_carry_acknowledgement_timestamp(): void
    {
        $host = User::factory()->create();
        $member = User::factory()->create();
        $activity = Activity::factory()->create([
            'created_by' => $host->id,
            'updated_by' => $host->id,
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'participation_mode' => ParticipationMode::HostApproval,
            'external_form_url' => self::MICROSOFT_FORM,
            'max_participants' => 5,
            'starts_at' => now()->addWeek(),
            'ends_at' => now()->addWeek()->addHours(3),
        ]);

        $acknowledgedAt = now()->subHour();
        $entry = ActivityWaitlistEntry::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $member->id,
            'position' => 1,
            'external_form_acknowledged_at' => $acknowledgedAt,
        ]);

        app(EventActivitySignupService::class)->hostApproveWaitlistEntry($activity, $entry, $host);

        $participant = ActivityUser::query()
            ->where('activity_id', $activity->id)
            ->where('user_id', $member->id)
            ->first();

        $this->assertNotNull($participant);
        $this->assertNotNull($participant->external_form_acknowledged_at);
        $this->assertSame(
            $acknowledgedAt->toDateTimeString(),
            $participant->external_form_acknowledged_at->toDateTimeString(),
        );

        app(ActivityParticipantRosterService::class)->moveParticipantToWaitlist($participant);

        $movedEntry = ActivityWaitlistEntry::query()
            ->where('activity_id', $activity->id)
            ->where('user_id', $member->id)
            ->first();

        $this->assertNotNull($movedEntry);
        $this->assertNotNull($movedEntry->external_form_acknowledged_at);
        $this->assertSame(
            $acknowledgedAt->toDateTimeString(),
            $movedEntry->external_form_acknowledged_at->toDateTimeString(),
        );
    }

    /**
     * @return array{0: User, 1: User, 2: Activity}
     */
    private function openActivityWithForm(?string $participantsOnly = null): array
    {
        $host = User::factory()->create();
        $member = User::factory()->create();
        $activity = Activity::factory()->create([
            'created_by' => $host->id,
            'updated_by' => $host->id,
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'participation_mode' => ParticipationMode::Open,
            'external_form_url' => self::MICROSOFT_FORM,
            'participants_only_description' => $participantsOnly,
            'max_participants' => 5,
            'starts_at' => now()->addWeek(),
            'ends_at' => now()->addWeek()->addHours(3),
        ]);

        return [$host, $member, $activity];
    }
}

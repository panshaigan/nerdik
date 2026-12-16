<?php

namespace Tests\Unit;

use App\Models\Activity;
use App\Models\ActivityUser;
use App\Models\Event;
use App\Models\EventEnrollmentWindow;
use App\Models\Slot;
use App\Models\User;
use App\Services\ActivityParticipationViewService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ActivityParticipationViewServiceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function guest_has_no_join_and_no_participation_flags(): void
    {
        $activity = Activity::factory()->create([
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'starts_at' => now()->addDay(),
        ]);

        $vm = app(ActivityParticipationViewService::class)->forShow($activity, null);

        $this->assertFalse($vm->isParticipant);
        $this->assertFalse($vm->onWaitlist);
        $this->assertFalse($vm->canJoin);
        $this->assertTrue($vm->canPromptGuestJoin);
        $this->assertFalse($vm->hasInterest);
        $this->assertFalse($vm->canManageActivity);
        $this->assertFalse($vm->canMarkParticipantsAbsent);
    }

    #[Test]
    public function guest_cannot_prompt_join_when_activity_is_cancelled(): void
    {
        $activity = Activity::factory()->create([
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'starts_at' => now()->addDay(),
            'cancelled_at' => now(),
        ]);

        $vm = app(ActivityParticipationViewService::class)->forShow($activity, null);

        $this->assertFalse($vm->canJoin);
        $this->assertFalse($vm->canPromptGuestJoin);
        $this->assertSame(__('ui.activities.signup_blocked_cancelled'), $vm->stateBlockedMessage);
    }

    #[Test]
    public function guest_cannot_prompt_join_when_mode_is_not_joinable(): void
    {
        $activity = Activity::factory()->create([
            'hosting_mode' => Activity::HOSTING_MODE_DRAFT,
        ]);

        $vm = app(ActivityParticipationViewService::class)->forShow($activity, null);

        $this->assertFalse($vm->canJoin);
        $this->assertFalse($vm->canPromptGuestJoin);
        $this->assertSame(__('ui.activities.signup_blocked_not_joinable_mode'), $vm->stateBlockedMessage);
    }

    #[Test]
    public function cancelled_activity_sets_state_blocked_and_disallows_join(): void
    {
        $user = User::factory()->create();
        $activity = Activity::factory()->create([
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'starts_at' => now()->addDay(),
            'cancelled_at' => now(),
        ]);

        $vm = app(ActivityParticipationViewService::class)->forShow($activity, $user);

        $this->assertSame(__('ui.activities.signup_blocked_cancelled'), $vm->stateBlockedMessage);
        $this->assertNull($vm->signupBlockedMessage);
        $this->assertFalse($vm->canJoin);
    }

    #[Test]
    public function non_joinable_mode_sets_state_blocked_without_signup_block_message(): void
    {
        $user = User::factory()->create();
        $activity = Activity::factory()->create([
            'hosting_mode' => Activity::HOSTING_MODE_DRAFT,
        ]);

        $vm = app(ActivityParticipationViewService::class)->forShow($activity, $user);

        $this->assertSame(__('ui.activities.signup_blocked_not_joinable_mode'), $vm->stateBlockedMessage);
        $this->assertNull($vm->signupBlockedMessage);
        $this->assertFalse($vm->canJoin);
    }

    #[Test]
    public function unverified_user_cannot_join_and_gets_signup_blocked_message(): void
    {
        $host = User::factory()->create();
        $user = User::factory()->unverified()->create();
        $activity = Activity::factory()->create([
            'created_by' => $host->id,
            'updated_by' => $host->id,
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'starts_at' => now()->addDay(),
        ]);

        $vm = app(ActivityParticipationViewService::class)->forShow($activity, $user);

        $this->assertFalse($vm->canJoin);
        $this->assertSame(
            __('ui.activities.signup_blocked_unverified_email'),
            $vm->signupBlockedMessage
        );
    }

    #[Test]
    public function activity_host_cannot_join_own_activity(): void
    {
        $host = User::factory()->create();
        $activity = Activity::factory()->create([
            'created_by' => $host->id,
            'updated_by' => $host->id,
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'starts_at' => now()->addDay(),
        ]);

        $vm = app(ActivityParticipationViewService::class)->forShow($activity, $host);

        $this->assertFalse($vm->canJoin);
        $this->assertTrue($vm->canManageActivity);
        $this->assertTrue($vm->canMarkParticipantsAbsent);
    }

    #[Test]
    public function admin_who_is_not_host_can_join_activity(): void
    {
        $host = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $activity = Activity::factory()->create([
            'created_by' => $host->id,
            'updated_by' => $host->id,
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'starts_at' => now()->addDay(),
        ]);

        $vm = app(ActivityParticipationViewService::class)->forShow($activity, $admin);

        $this->assertTrue($vm->canJoin);
        $this->assertTrue($vm->canManageActivity);
        $this->assertTrue($vm->canMarkParticipantsAbsent);
    }

    #[Test]
    public function event_organizer_can_mark_participants_absent_without_managing_activity(): void
    {
        $organizer = User::factory()->organizer()->create();
        $host = User::factory()->create();
        $event = Event::factory()->create([
            'created_by' => $organizer->id,
            'updated_by' => $organizer->id,
        ]);
        $activity = Activity::factory()->scheduled()->create([
            'created_by' => $host->id,
            'updated_by' => $host->id,
        ]);
        Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $activity->id,
            'created_by' => $organizer->id,
        ]);

        $vm = app(ActivityParticipationViewService::class)->forShow($activity->fresh(), $organizer);

        $this->assertFalse($vm->canManageActivity);
        $this->assertTrue($vm->canMarkParticipantsAbsent);
    }

    #[Test]
    public function active_enrollment_window_exposes_per_activity_remaining(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00', 'UTC'));

        $event = Event::factory()->create([
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addWeek(),
        ]);

        EventEnrollmentWindow::factory()->create([
            'event_id' => $event->id,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHour(),
            'max_allowed_participants_per_activity' => 5,
            'max_activities_per_user' => 0,
        ]);

        $activity = Activity::factory()->create([
            'hosting_mode' => Activity::HOSTING_MODE_SCHEDULED_ON_EVENT,
        ]);
        Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $activity->id,
        ]);
        $event->load('enrollmentWindows');

        $vm = app(ActivityParticipationViewService::class)->forShow($activity->fresh(['slot.event.enrollmentWindows']), null);

        $this->assertSame(5, $vm->activeWindowPerActivityMax);
        $this->assertSame(5, $vm->activeWindowRemainingForActivity);

        Carbon::setTestNow();
    }

    #[Test]
    public function loaded_roster_is_used_for_participant_and_capacity_flags(): void
    {
        $host = User::factory()->create();
        $member = User::factory()->create();
        $activity = Activity::factory()->create([
            'created_by' => $host->id,
            'updated_by' => $host->id,
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'starts_at' => now()->addDay(),
            'max_participants' => 1,
        ]);
        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $member->id,
        ]);
        $activity->load(['participants', 'waitlist']);

        $vm = app(ActivityParticipationViewService::class)->forShow($activity, $member);

        $this->assertTrue($vm->isParticipant);
        $this->assertTrue($vm->isFull);
        $this->assertFalse($vm->onWaitlist);
    }
}

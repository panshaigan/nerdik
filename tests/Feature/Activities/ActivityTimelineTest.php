<?php

declare(strict_types=1);

namespace Tests\Feature\Activities;

use App\Enums\ActivityTimelineEventType;
use App\Enums\ActivityTimelineSource;
use App\Enums\ParticipationMode;
use App\Models\Activity;
use App\Models\ActivityTimelineEvent;
use App\Models\ActivityUser;
use App\Models\ActivityWaitlistEntry;
use App\Models\User;
use App\Services\ActivityHostingModeService;
use App\Services\ActivityParticipationService;
use App\Services\EventActivitySignupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityTimelineTest extends TestCase
{
    use RefreshDatabase;

    public function test_join_and_leave_write_timeline_rows(): void
    {
        $host = User::factory()->create();
        $member = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create([
            'created_by' => $host->id,
            'participation_mode' => ParticipationMode::Open,
            'max_participants' => 10,
            'starts_at' => now()->addWeek(),
            'ends_at' => now()->addWeek()->addHours(3),
        ]);

        app(EventActivitySignupService::class)->userJoinActivity($activity, $member);
        $participant = ActivityUser::query()
            ->where('activity_id', $activity->id)
            ->where('user_id', $member->id)
            ->firstOrFail();
        app(EventActivitySignupService::class)->userLeaveActivity($activity->fresh(), $participant);

        $this->assertDatabaseHas('activity_timeline_events', [
            'activity_id' => $activity->id,
            'type' => ActivityTimelineEventType::Joined->value,
            'source' => ActivityTimelineSource::Self->value,
            'subject_user_id' => $member->id,
        ]);
        $this->assertDatabaseHas('activity_timeline_events', [
            'activity_id' => $activity->id,
            'type' => ActivityTimelineEventType::Left->value,
            'subject_user_id' => $member->id,
        ]);
    }

    public function test_host_remove_and_cancel_record_actor(): void
    {
        $host = User::factory()->create();
        $member = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create([
            'created_by' => $host->id,
            'participation_mode' => ParticipationMode::Open,
            'starts_at' => now()->addWeek(),
            'ends_at' => now()->addWeek()->addHours(3),
        ]);
        app(EventActivitySignupService::class)->userJoinActivity($activity, $member);
        $participant = ActivityUser::query()
            ->where('activity_id', $activity->id)
            ->where('user_id', $member->id)
            ->firstOrFail();

        app(ActivityParticipationService::class)->removeParticipant($participant, $host);

        $this->assertDatabaseHas('activity_timeline_events', [
            'activity_id' => $activity->id,
            'type' => ActivityTimelineEventType::HostRemoved->value,
            'actor_user_id' => $host->id,
            'subject_user_id' => $member->id,
        ]);

        app(ActivityHostingModeService::class)->cancel($activity->fresh(), $host, 'Weather');

        $this->assertTrue(
            ActivityTimelineEvent::query()
                ->where('activity_id', $activity->id)
                ->where('type', ActivityTimelineEventType::Cancelled->value)
                ->where('actor_user_id', $host->id)
                ->exists()
        );
    }

    public function test_waitlist_join_and_approve_record_events(): void
    {
        $host = User::factory()->create();
        $member = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->hostApproval()->create([
            'created_by' => $host->id,
            'max_participants' => 5,
            'starts_at' => now()->addWeek(),
            'ends_at' => now()->addWeek()->addHours(3),
        ]);

        app(EventActivitySignupService::class)->userJoinWaitlist($activity, $member);
        $entry = ActivityWaitlistEntry::query()
            ->where('activity_id', $activity->id)
            ->where('user_id', $member->id)
            ->firstOrFail();
        app(EventActivitySignupService::class)->hostApproveWaitlistEntry($activity, $entry, $host);

        $this->assertDatabaseHas('activity_timeline_events', [
            'activity_id' => $activity->id,
            'type' => ActivityTimelineEventType::WaitlistJoined->value,
        ]);
        $this->assertDatabaseHas('activity_timeline_events', [
            'activity_id' => $activity->id,
            'type' => ActivityTimelineEventType::WaitlistApproved->value,
            'actor_user_id' => $host->id,
        ]);
    }
}

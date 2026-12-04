<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRequestStatus;
use App\Enums\UserRequestType;
use App\Livewire\Activities\ShowActivity;
use App\Models\Activity;
use App\Models\Event;
use App\Models\Slot;
use App\Models\User;
use App\Models\UserRequest;
use App\Notifications\UserRequestReceivedNotification;
use App\Services\UserRequests\ActivityStartChangeRequestService;
use App\Services\UserRequests\UserRequestDecisionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ActivityStartChangeRequestTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @return array{owner: User, host: User, maintainer: User, event: Event, activity: Activity, slot: Slot}
     */
    private function scheduledFixture(): array
    {
        Carbon::setTestNow(Carbon::parse('2026-06-01 08:00:00', 'UTC'));

        $owner = User::factory()->create();
        $host = User::factory()->create();
        $maintainer = User::factory()->create();

        $event = Event::factory()->public()->withMaintainer($maintainer)->create([
            'created_by' => $owner->id,
            'starts_at' => Carbon::parse('2026-06-10 08:00:00', 'UTC'),
            'ends_at' => Carbon::parse('2026-06-10 22:00:00', 'UTC'),
        ]);

        $activity = Activity::factory()->create([
            'created_by' => $host->id,
            'updated_by' => $host->id,
            'hosting_mode' => Activity::HOSTING_MODE_SCHEDULED_ON_EVENT,
            'duration_in_minutes' => 240,
        ]);

        $slot = Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $activity->id,
            'starts_at' => Carbon::parse('2026-06-10 10:00:00', 'UTC'),
            'ends_at' => Carbon::parse('2026-06-10 14:00:00', 'UTC'),
        ]);

        return compact('owner', 'host', 'maintainer', 'event', 'activity', 'slot');
    }

    public function test_host_can_send_start_change_request(): void
    {
        Notification::fake();

        ['host' => $host, 'owner' => $owner, 'maintainer' => $maintainer, 'activity' => $activity] = $this->scheduledFixture();

        $requestedLocal = format_datetime_local_input(Carbon::parse('2026-06-10 11:00:00', 'UTC'));

        $request = app(ActivityStartChangeRequestService::class)->send(
            $host,
            $activity->fresh(['slot.event']),
            $requestedLocal,
            'Please shift one hour later',
        );

        $this->assertSame(UserRequestType::ActivityStartChange, $request->type);
        $this->assertSame(UserRequestStatus::Pending, $request->status);
        $this->assertSame((int) $owner->id, (int) $request->recipient_id);
        $this->assertSame('Please shift one hour later', $request->message);

        Notification::assertSentTo($owner, UserRequestReceivedNotification::class);
        Notification::assertSentTo($maintainer, UserRequestReceivedNotification::class);
        Notification::assertNotSentTo($host, UserRequestReceivedNotification::class);
    }

    public function test_accept_updates_slot_start_and_activity_duration(): void
    {
        ['host' => $host, 'owner' => $owner, 'activity' => $activity, 'slot' => $slot] = $this->scheduledFixture();

        $requestedLocal = format_datetime_local_input(Carbon::parse('2026-06-10 11:00:00', 'UTC'));
        $request = app(ActivityStartChangeRequestService::class)->send(
            $host,
            $activity->fresh(['slot.event']),
            $requestedLocal,
        );

        $slotEndBefore = $slot->ends_at?->copy()->utc()->toDateTimeString();

        app(UserRequestDecisionService::class)->accept($request, $owner);

        $activity->refresh();
        $slot->refresh();

        $this->assertSame(UserRequestStatus::Accepted, $request->fresh()->status);
        $this->assertSame('2026-06-10 11:00:00', $slot->starts_at?->utc()->toDateTimeString());
        $this->assertSame($slotEndBefore, $slot->ends_at?->utc()->toDateTimeString());
        $this->assertSame(180, (int) $activity->duration_in_minutes);
    }

    public function test_maintainer_who_is_not_owner_can_accept(): void
    {
        ['host' => $host, 'maintainer' => $maintainer, 'activity' => $activity] = $this->scheduledFixture();

        $requestedLocal = format_datetime_local_input(Carbon::parse('2026-06-10 11:30:00', 'UTC'));
        $request = app(ActivityStartChangeRequestService::class)->send(
            $host,
            $activity->fresh(['slot.event']),
            $requestedLocal,
        );

        app(UserRequestDecisionService::class)->accept($request, $maintainer);

        $this->assertSame(UserRequestStatus::Accepted, $request->fresh()->status);
    }

    public function test_decline_does_not_mutate_schedule(): void
    {
        ['host' => $host, 'owner' => $owner, 'activity' => $activity, 'slot' => $slot] = $this->scheduledFixture();

        $originalStart = $slot->starts_at?->copy()->utc()->toDateTimeString();
        $originalDuration = (int) $activity->duration_in_minutes;

        $requestedLocal = format_datetime_local_input(Carbon::parse('2026-06-10 11:00:00', 'UTC'));
        $request = app(ActivityStartChangeRequestService::class)->send(
            $host,
            $activity->fresh(['slot.event']),
            $requestedLocal,
        );

        app(UserRequestDecisionService::class)->decline($request, $owner);

        $activity->refresh();
        $slot->refresh();

        $this->assertSame(UserRequestStatus::Declined, $request->fresh()->status);
        $this->assertSame($originalStart, $slot->starts_at?->utc()->toDateTimeString());
        $this->assertSame($originalDuration, (int) $activity->duration_in_minutes);
    }

    public function test_accept_fails_when_slot_end_moved_before_requested_start(): void
    {
        ['host' => $host, 'owner' => $owner, 'activity' => $activity, 'slot' => $slot] = $this->scheduledFixture();

        $requestedLocal = format_datetime_local_input(Carbon::parse('2026-06-10 11:00:00', 'UTC'));
        $request = app(ActivityStartChangeRequestService::class)->send(
            $host,
            $activity->fresh(['slot.event']),
            $requestedLocal,
        );

        $slot->update([
            'ends_at' => Carbon::parse('2026-06-10 10:30:00', 'UTC'),
        ]);

        try {
            app(UserRequestDecisionService::class)->accept($request, $owner);
            $this->fail('Expected validation failure when slot end precedes requested start.');
        } catch (ValidationException) {
            //
        }

        $this->assertSame(UserRequestStatus::Pending, $request->fresh()->status);
    }

    public function test_event_owner_cannot_send_request(): void
    {
        ['owner' => $owner, 'activity' => $activity] = $this->scheduledFixture();

        $activity->update(['created_by' => $owner->id]);

        $this->expectException(ValidationException::class);

        app(ActivityStartChangeRequestService::class)->send(
            $owner,
            $activity->fresh(['slot.event']),
            format_datetime_local_input(Carbon::parse('2026-06-10 11:00:00', 'UTC')),
        );
    }

    public function test_host_sees_request_action_but_event_owner_does_not(): void
    {
        ['host' => $host, 'owner' => $owner, 'activity' => $activity] = $this->scheduledFixture();

        Livewire::actingAs($host)
            ->test(ShowActivity::class, ['activity' => $activity])
            ->assertViewHas('canRequestActivityStartChange', true)
            ->assertSee(__('ui.user_requests.request_activity_start_change_action'), false);

        $activityAsOwner = Activity::factory()->create([
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
            'hosting_mode' => Activity::HOSTING_MODE_SCHEDULED_ON_EVENT,
        ]);
        Slot::factory()->create([
            'event_id' => $activity->slot->event_id,
            'activity_id' => $activityAsOwner->id,
            'starts_at' => Carbon::parse('2026-06-10 15:00:00', 'UTC'),
            'ends_at' => Carbon::parse('2026-06-10 17:00:00', 'UTC'),
        ]);

        Livewire::actingAs($owner)
            ->test(ShowActivity::class, ['activity' => $activityAsOwner])
            ->assertViewHas('canRequestActivityStartChange', false)
            ->assertDontSee(__('ui.user_requests.request_activity_start_change_action'), false);
    }

    public function test_host_modal_send_creates_pending_request(): void
    {
        ['host' => $host, 'activity' => $activity] = $this->scheduledFixture();

        $newStart = format_datetime_local_input(Carbon::parse('2026-06-10 11:00:00', 'UTC'));

        Livewire::actingAs($host)
            ->test(ShowActivity::class, ['activity' => $activity])
            ->call('openStartChangeModal')
            ->set('startChangeStartsAt', $newStart)
            ->call('sendStartChangeRequest')
            ->assertDispatched('user-request-sent');

        $this->assertTrue(
            UserRequest::query()
                ->pending()
                ->where('type', UserRequestType::ActivityStartChange)
                ->where('requester_id', $host->id)
                ->where('subject_id', $activity->id)
                ->exists()
        );
    }
}

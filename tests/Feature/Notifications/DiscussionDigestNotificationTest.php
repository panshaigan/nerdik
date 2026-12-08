<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Enums\DiscussionAudience;
use App\Enums\DiscussionMentionKind;
use App\Enums\DiscussionNotificationReason;
use App\Enums\NotificationPreferenceKey;
use App\Models\Activity;
use App\Models\ActivityUser;
use App\Models\Discussion;
use App\Models\DiscussionMention;
use App\Models\DiscussionPost;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\Group;
use App\Models\Slot;
use App\Models\User;
use App\Notifications\DiscussionNotification;
use App\Notifications\Scheduled\DiscussionDigestNotification;
use App\Services\Discussions\DiscussionPostService;
use App\Services\Discussions\DiscussionProvisionerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class DiscussionDigestNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('scheduled_notifications.discussion_digest_hours', [8, 14, 20]);
        config()->set('scheduled_notifications.timezone_fallback', 'UTC');
    }

    public function test_command_sends_digest_with_mention_emphasis_and_subject(): void
    {
        $this->travelTo('2026-06-01 14:00:00');

        $host = User::factory()->create();
        $mentioned = User::factory()->create(['nickname' => 'mentioned_one']);
        $mentioned->profile()->update(['timezone' => 'UTC']);

        $activity = Activity::factory()->selfHosted()->create(['created_by' => $host->id]);
        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $host->id,
        ]);

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update([
            'read_audience' => DiscussionAudience::Everyone,
            'write_audience' => DiscussionAudience::Context,
        ]);

        $this->postAt($discussion, $host, '2026-06-01 10:00:00', [
            'body' => '<p>General update</p>',
        ]);

        app(DiscussionPostService::class)->create(
            $discussion,
            $activity,
            $host,
            '<p>Hi <span class="mention mention-user">@mentioned_one</span></p>',
        );

        Notification::fake();

        $this->artisan('notifications:discussion-digest')->assertExitCode(0);

        Notification::assertSentTo($mentioned, DiscussionDigestNotification::class, function (DiscussionDigestNotification $notification) use ($mentioned): bool {
            $mail = $notification->toMail($mentioned);
            $subject = $mail->subject;
            $this->assertStringContainsString('mentioned', strtolower($subject));

            $rendered = implode("\n", $mail->introLines);
            $mentionIndex = strpos($rendered, 'You were mentioned');
            $generalIndex = strpos($rendered, 'General update');
            $this->assertNotFalse($mentionIndex);
            if ($generalIndex !== false) {
                $this->assertLessThan($generalIndex, $mentionIndex);
            }

            return true;
        });
    }

    public function test_command_is_idempotent_for_same_slot(): void
    {
        $this->travelTo('2026-06-01 14:00:00');

        $host = User::factory()->create();
        $participant = User::factory()->create();
        $participant->profile()->update(['timezone' => 'UTC']);

        $activity = $this->activityWithParticipant($host, $participant);
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update(['write_audience' => DiscussionAudience::Context]);

        $this->postAt($discussion, $host, '2026-06-01 11:00:00');

        Notification::fake();

        $this->artisan('notifications:discussion-digest')->assertExitCode(0);
        Notification::assertSentToTimes($participant, DiscussionDigestNotification::class, 1);

        $this->artisan('notifications:discussion-digest')->assertExitCode(0);
        Notification::assertSentToTimes($participant, DiscussionDigestNotification::class, 1);
    }

    public function test_command_skips_off_hour_and_empty_window(): void
    {
        $this->travelTo('2026-06-01 13:00:00');

        $host = User::factory()->create();
        $participant = User::factory()->create();
        $participant->profile()->update(['timezone' => 'UTC']);
        $activity = $this->activityWithParticipant($host, $participant);

        Notification::fake();
        $this->artisan('notifications:discussion-digest')->assertExitCode(0);
        Notification::assertNothingSent();

        $this->travelTo('2026-06-01 14:00:00');

        Notification::fake();
        $this->artisan('notifications:discussion-digest')->assertExitCode(0);
        Notification::assertNothingSent();
    }

    public function test_digest_omits_own_posts_hidden_posts_and_strangers(): void
    {
        $this->travelTo('2026-06-01 14:00:00');

        $host = User::factory()->create();
        $participant = User::factory()->create();
        $participant->profile()->update(['timezone' => 'UTC']);
        $stranger = User::factory()->create();
        $stranger->profile()->update(['timezone' => 'UTC']);

        $activity = $this->activityWithParticipant($host, $participant);
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update(['write_audience' => DiscussionAudience::Context]);

        $this->postAt($discussion, $participant, '2026-06-01 11:00:00');

        $hidden = $this->postAt($discussion, $host, '2026-06-01 11:30:00');
        $hidden->update(['hidden_at' => now()]);

        Notification::fake();
        $this->artisan('notifications:discussion-digest')->assertExitCode(0);

        Notification::assertNotSentTo($participant, DiscussionDigestNotification::class);
        Notification::assertNotSentTo($stranger, DiscussionDigestNotification::class);
    }

    public function test_event_standing_audience_and_outsider_reply(): void
    {
        $this->travelTo('2026-06-01 14:00:00');

        $organizer = User::factory()->create();
        $maintainer = User::factory()->create();
        $follower = User::factory()->create();
        $slottedParticipant = User::factory()->create();
        $outsider = User::factory()->create(['nickname' => 'outsider_reply']);

        foreach ([$maintainer, $follower, $slottedParticipant, $outsider] as $user) {
            $user->profile()->update(['timezone' => 'UTC']);
        }

        $event = Event::factory()->public()->create(['created_by' => $organizer->id]);
        $event->maintainers()->attach($maintainer->id);
        $follower->interestedEvents()->attach($event->id);

        $activity = Activity::factory()->create(['created_by' => $organizer->id]);
        Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $activity->id,
        ]);
        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $slottedParticipant->id,
        ]);

        $discussion = Discussion::factory()->create([
            'discussable_type' => 'event',
            'discussable_id' => $event->id,
            'read_audience' => DiscussionAudience::Everyone,
            'write_audience' => DiscussionAudience::Everyone,
        ]);

        $parent = $this->postAt($discussion, $outsider, '2026-06-01 09:00:00');

        $this->postAt($discussion, $organizer, '2026-06-01 11:00:00', [
            'reply_to_id' => $parent->id,
        ]);

        Notification::fake();
        $this->artisan('notifications:discussion-digest')->assertExitCode(0);

        Notification::assertSentTo($maintainer, DiscussionDigestNotification::class);
        Notification::assertSentTo($follower, DiscussionDigestNotification::class);
        Notification::assertSentTo($slottedParticipant, DiscussionDigestNotification::class);
        Notification::assertSentTo($outsider, DiscussionDigestNotification::class);
    }

    public function test_older_post_included_when_new_mention_arrives_in_window(): void
    {
        $this->travelTo('2026-06-01 14:00:00');

        $author = User::factory()->create();
        $mentioned = User::factory()->create(['nickname' => 'late_mention']);
        $mentioned->profile()->update(['timezone' => 'UTC']);

        $event = Event::factory()->public()->create(['created_by' => $author->id]);
        $discussion = Discussion::factory()->create([
            'discussable_type' => 'event',
            'discussable_id' => $event->id,
            'read_audience' => DiscussionAudience::Everyone,
            'write_audience' => DiscussionAudience::Everyone,
        ]);

        $oldPost = $this->postAt($discussion, $author, '2026-06-01 07:00:00');

        $mention = DiscussionMention::factory()->create([
            'post_id' => $oldPost->id,
            'kind' => DiscussionMentionKind::User,
            'user_id' => $mentioned->id,
            'target_key' => DiscussionMention::targetKeyForUser((int) $mentioned->id),
        ]);
        $mention->updateQuietly(['created_at' => '2026-06-01 11:00:00', 'updated_at' => '2026-06-01 11:00:00']);

        Notification::fake();
        $this->artisan('notifications:discussion-digest')->assertExitCode(0);

        Notification::assertSentTo($mentioned, DiscussionDigestNotification::class);
    }

    public function test_series_follower_and_group_member_receive_digest(): void
    {
        $this->travelTo('2026-06-01 14:00:00');

        $owner = User::factory()->create();
        $seriesFollower = User::factory()->create();
        $groupMember = User::factory()->create();
        $seriesFollower->profile()->update(['timezone' => 'UTC']);
        $groupMember->profile()->update(['timezone' => 'UTC']);

        $eventSeries = EventSeries::factory()->create(['created_by' => $owner->id]);
        $event = Event::factory()->public()->create([
            'created_by' => $owner->id,
            'event_series_id' => $eventSeries->id,
        ]);
        $seriesFollower->interestedEvents()->attach($event->id);

        $seriesDiscussion = Discussion::factory()->create([
            'discussable_type' => 'event_series',
            'discussable_id' => $eventSeries->id,
        ]);
        $this->postAt($seriesDiscussion, $owner, '2026-06-01 10:00:00');

        $group = Group::factory()->create(['created_by' => $owner->id]);
        $group->users()->attach($groupMember->id);

        $groupDiscussion = Discussion::factory()->create([
            'discussable_type' => 'group',
            'discussable_id' => $group->id,
        ]);
        $this->postAt($groupDiscussion, $owner, '2026-06-01 10:30:00');

        Notification::fake();
        $this->artisan('notifications:discussion-digest')->assertExitCode(0);

        Notification::assertSentTo($seriesFollower, DiscussionDigestNotification::class);
        Notification::assertSentTo($groupMember, DiscussionDigestNotification::class);
    }

    public function test_skips_when_discussion_email_preference_disabled(): void
    {
        $this->travelTo('2026-06-01 14:00:00');

        $host = User::factory()->create();
        $participant = User::factory()->create();
        $participant->profile()->update([
            'timezone' => 'UTC',
            'notification_preferences' => $this->discussionsEmailDisabled(),
        ]);

        $activity = $this->activityWithParticipant($host, $participant);
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $this->postAt($discussion, $host, '2026-06-01 11:00:00');

        Notification::fake();
        $this->artisan('notifications:discussion-digest')->assertExitCode(0);
        Notification::assertNothingSent();
    }

    public function test_immediate_discussion_notification_excludes_mail_channel(): void
    {
        $host = User::factory()->create();
        $participant = User::factory()->create();
        $activity = $this->activityWithParticipant($host, $participant);
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update(['write_audience' => DiscussionAudience::Context]);

        $post = DiscussionPost::factory()->create([
            'discussion_id' => $discussion->id,
            'user_id' => $participant->id,
        ]);

        $notification = new DiscussionNotification(
            $post,
            $participant,
            DiscussionNotificationReason::Reply,
        );

        $channels = $notification->via($host);
        $this->assertNotContains('mail', $channels);
        $this->assertContains('database', $channels);
    }

    /**
     * @return array<string, array{in_app: bool, email: bool, push: bool}>
     */
    private function discussionsEmailDisabled(): array
    {
        $matrix = NotificationPreferenceKey::defaultMatrix();
        $matrix[NotificationPreferenceKey::Discussions->value]['email'] = false;

        return $matrix;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function postAt(Discussion $discussion, User $author, string $timestamp, array $attributes = []): DiscussionPost
    {
        $post = DiscussionPost::factory()->create(array_merge([
            'discussion_id' => $discussion->id,
            'user_id' => $author->id,
        ], $attributes));
        $post->updateQuietly(['created_at' => $timestamp, 'updated_at' => $timestamp]);

        return $post->fresh();
    }

    private function activityWithParticipant(User $host, User $participant): Activity
    {
        $activity = Activity::factory()->selfHosted()->create(['created_by' => $host->id]);
        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $host->id,
        ]);
        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $participant->id,
        ]);

        return $activity;
    }
}

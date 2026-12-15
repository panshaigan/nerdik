<?php

declare(strict_types=1);

namespace Tests\Feature\Discussions;

use App\Enums\DiscussionAudience;
use App\Enums\DiscussionNotificationReason;
use App\Models\Activity;
use App\Models\ActivityUser;
use App\Models\ActivityWaitlistEntry;
use App\Models\Group;
use App\Models\User;
use App\Notifications\DiscussionNotification;
use App\Services\Discussions\DiscussionPostService;
use App\Services\Discussions\DiscussionProvisionerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class DiscussionOwnerNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_activity_plain_post_notifies_host_not_participant_or_waitlist(): void
    {
        Notification::fake();

        $host = User::factory()->create();
        $participant = User::factory()->create();
        $waitlisted = User::factory()->create();
        $author = User::factory()->create();

        $activity = Activity::factory()->selfHosted()->create(['created_by' => $host->id]);
        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $host->id,
        ]);
        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $participant->id,
        ]);
        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $author->id,
        ]);
        ActivityWaitlistEntry::factory()->create([
            'activity_id' => $activity->id,
            'user_id' => $waitlisted->id,
            'position' => 1,
        ]);

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update(['write_audience' => DiscussionAudience::Everyone]);

        app(DiscussionPostService::class)->create(
            $discussion,
            $activity,
            $author,
            '<p>Hello host</p>',
        );

        Notification::assertSentTo($host, DiscussionNotification::class, function (DiscussionNotification $notification): bool {
            return $notification->reason === DiscussionNotificationReason::NewPost;
        });
        Notification::assertNotSentTo($participant, DiscussionNotification::class);
        Notification::assertNotSentTo($waitlisted, DiscussionNotification::class);
        Notification::assertNotSentTo($author, DiscussionNotification::class);
    }

    public function test_activity_host_post_does_not_notify_host(): void
    {
        Notification::fake();

        $host = User::factory()->create();
        $participant = User::factory()->create();

        $activity = Activity::factory()->selfHosted()->create(['created_by' => $host->id]);
        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $host->id,
        ]);
        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $participant->id,
        ]);

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update(['write_audience' => DiscussionAudience::Everyone]);

        app(DiscussionPostService::class)->create(
            $discussion,
            $activity,
            $host,
            '<p>From the host</p>',
        );

        Notification::assertNotSentTo($host, DiscussionNotification::class);
        Notification::assertNotSentTo($participant, DiscussionNotification::class);
    }

    public function test_activity_reply_notifies_parent_author_and_host(): void
    {
        Notification::fake();

        $host = User::factory()->create();
        $parentAuthor = User::factory()->create();
        $replier = User::factory()->create();

        $activity = Activity::factory()->selfHosted()->create(['created_by' => $host->id]);
        foreach ([$host, $parentAuthor, $replier] as $user) {
            ActivityUser::query()->create([
                'activity_id' => $activity->id,
                'user_id' => $user->id,
            ]);
        }

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update(['write_audience' => DiscussionAudience::Everyone]);

        $parent = app(DiscussionPostService::class)->create(
            $discussion,
            $activity,
            $parentAuthor,
            '<p>Parent</p>',
        );

        Notification::fake();

        app(DiscussionPostService::class)->create(
            $discussion,
            $activity,
            $replier,
            '<p>Reply</p>',
            $parent->id,
        );

        Notification::assertSentTo($parentAuthor, DiscussionNotification::class, function (DiscussionNotification $notification): bool {
            return $notification->reason === DiscussionNotificationReason::Reply;
        });
        Notification::assertSentTo($host, DiscussionNotification::class, function (DiscussionNotification $notification): bool {
            return $notification->reason === DiscussionNotificationReason::NewPost;
        });
        Notification::assertNotSentTo($replier, DiscussionNotification::class);
    }

    public function test_activity_mention_notifies_mentioned_user_and_host(): void
    {
        Notification::fake();

        $host = User::factory()->create();
        $mentioned = User::factory()->create(['nickname' => 'mention_me']);
        $author = User::factory()->create();

        $activity = Activity::factory()->selfHosted()->create(['created_by' => $host->id]);
        foreach ([$host, $mentioned, $author] as $user) {
            ActivityUser::query()->create([
                'activity_id' => $activity->id,
                'user_id' => $user->id,
            ]);
        }

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update(['write_audience' => DiscussionAudience::Everyone]);

        app(DiscussionPostService::class)->create(
            $discussion,
            $activity,
            $author,
            '<p>Hi <span class="mention mention-user">@mention_me</span></p>',
        );

        Notification::assertSentTo($mentioned, DiscussionNotification::class, function (DiscussionNotification $notification): bool {
            return $notification->reason === DiscussionNotificationReason::Mention;
        });
        Notification::assertSentTo($host, DiscussionNotification::class, function (DiscussionNotification $notification): bool {
            return $notification->reason === DiscussionNotificationReason::NewPost;
        });
        Notification::assertNotSentTo($author, DiscussionNotification::class);
    }

    public function test_activity_reply_to_host_uses_reply_reason(): void
    {
        Notification::fake();

        $host = User::factory()->create();
        $replier = User::factory()->create();

        $activity = Activity::factory()->selfHosted()->create(['created_by' => $host->id]);
        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $host->id,
        ]);
        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $replier->id,
        ]);

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update(['write_audience' => DiscussionAudience::Everyone]);

        $parent = app(DiscussionPostService::class)->create(
            $discussion,
            $activity,
            $host,
            '<p>Parent</p>',
        );

        Notification::fake();

        app(DiscussionPostService::class)->create(
            $discussion,
            $activity,
            $replier,
            '<p>Reply to host</p>',
            $parent->id,
        );

        Notification::assertSentTo($host, DiscussionNotification::class, function (DiscussionNotification $notification): bool {
            return $notification->reason === DiscussionNotificationReason::Reply;
        });
    }

    public function test_group_plain_post_notifies_creator_not_other_members(): void
    {
        Notification::fake();

        $creator = User::factory()->create();
        $member = User::factory()->create();
        $author = User::factory()->create();

        $group = Group::factory()->create(['created_by' => $creator->id]);
        $group->users()->attach([$creator->id, $member->id, $author->id]);

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($group);
        $discussion->update(['write_audience' => DiscussionAudience::Everyone]);

        app(DiscussionPostService::class)->create(
            $discussion,
            $group,
            $author,
            '<p>Hello group</p>',
        );

        Notification::assertSentTo($creator, DiscussionNotification::class, function (DiscussionNotification $notification): bool {
            return $notification->reason === DiscussionNotificationReason::NewPost;
        });
        Notification::assertNotSentTo($member, DiscussionNotification::class);
        Notification::assertNotSentTo($author, DiscussionNotification::class);
    }

    public function test_group_creator_post_does_not_notify_creator(): void
    {
        Notification::fake();

        $creator = User::factory()->create();
        $member = User::factory()->create();

        $group = Group::factory()->create(['created_by' => $creator->id]);
        $group->users()->attach([$creator->id, $member->id]);

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($group);
        $discussion->update(['write_audience' => DiscussionAudience::Everyone]);

        app(DiscussionPostService::class)->create(
            $discussion,
            $group,
            $creator,
            '<p>From creator</p>',
        );

        Notification::assertNotSentTo($creator, DiscussionNotification::class);
        Notification::assertNotSentTo($member, DiscussionNotification::class);
    }
}

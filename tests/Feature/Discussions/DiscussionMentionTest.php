<?php

declare(strict_types=1);

namespace Tests\Feature\Discussions;

use App\Enums\DiscussionAudience;
use App\Enums\DiscussionMentionKind;
use App\Enums\DiscussionNotificationReason;
use App\Models\Activity;
use App\Models\ActivityUser;
use App\Models\DiscussionMention;
use App\Models\Group;
use App\Models\User;
use App\Notifications\DiscussionNotification;
use App\Services\Discussions\DiscussionPostService;
use App\Services\Discussions\DiscussionProvisionerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class DiscussionMentionTest extends TestCase
{
    use RefreshDatabase;

    public function test_html_user_mention_persists_and_notifies_mentioned_user(): void
    {
        Notification::fake();

        $host = User::factory()->create();
        $mentioned = User::factory()->create(['nickname' => 'mention_target']);

        ActivityUser::query()->create([
            'activity_id' => ($activity = Activity::factory()->selfHosted()->create(['created_by' => $host->id]))->id,
            'user_id' => $host->id,
        ]);
        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $mentioned->id,
        ]);

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update(['write_audience' => DiscussionAudience::Everyone]);

        $post = app(DiscussionPostService::class)->create(
            $discussion,
            $activity,
            $host,
            '<p>Hi <span class="mention mention-user">@mention_target</span></p>',
        );

        $this->assertDatabaseHas('discussion_mentions', [
            'post_id' => $post->id,
            'kind' => DiscussionMentionKind::User->value,
            'user_id' => $mentioned->id,
        ]);

        Notification::assertSentTo($mentioned, DiscussionNotification::class, function (DiscussionNotification $notification): bool {
            return $notification->reason === DiscussionNotificationReason::Mention;
        });

        Notification::assertNotSentTo($host, DiscussionNotification::class);
    }

    public function test_html_participants_audience_mention_notifies_other_participants(): void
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
            '<p><span class="mention mention-audience-participants">@participants</span></p>',
        );

        $this->assertDatabaseHas('discussion_mentions', [
            'kind' => DiscussionMentionKind::Audience->value,
            'audience_key' => 'participants',
            'target_key' => DiscussionMention::targetKeyForAudience('participants'),
        ]);

        Notification::assertSentTo($participant, DiscussionNotification::class, function (DiscussionNotification $notification): bool {
            return $notification->reason === DiscussionNotificationReason::Mention;
        });

        Notification::assertNotSentTo($host, DiscussionNotification::class);
    }

    public function test_html_members_audience_mention_notifies_group_members(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $member = User::factory()->create();

        $group = Group::factory()->create(['created_by' => $owner->id]);
        $group->users()->attach([$owner->id, $member->id]);

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($group);
        $discussion->update(['write_audience' => DiscussionAudience::Everyone]);

        app(DiscussionPostService::class)->create(
            $discussion,
            $group,
            $owner,
            '<p><span class="mention mention-audience-members">@members</span></p>',
        );

        $this->assertDatabaseHas('discussion_mentions', [
            'kind' => DiscussionMentionKind::Audience->value,
            'audience_key' => 'members',
        ]);

        Notification::assertSentTo($member, DiscussionNotification::class, function (DiscussionNotification $notification): bool {
            return $notification->reason === DiscussionNotificationReason::Mention;
        });

        Notification::assertNotSentTo($owner, DiscussionNotification::class);
    }

    public function test_plain_text_mention_resolves_only_for_mentionable_users(): void
    {
        Notification::fake();

        $host = User::factory()->create();
        $participant = User::factory()->create(['nickname' => 'in_context']);
        $outsider = User::factory()->create(['nickname' => 'out_context']);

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
            '<p>Hello @in_context and @out_context</p>',
        );

        $this->assertDatabaseHas('discussion_mentions', [
            'user_id' => $participant->id,
        ]);
        $this->assertDatabaseMissing('discussion_mentions', [
            'user_id' => $outsider->id,
        ]);

        Notification::assertSentTo($participant, DiscussionNotification::class);
        Notification::assertNotSentTo($outsider, DiscussionNotification::class);
    }

    public function test_edit_notifies_only_newly_added_mention(): void
    {
        $host = User::factory()->create();
        $first = User::factory()->create(['nickname' => 'first_mention']);
        $second = User::factory()->create(['nickname' => 'second_mention']);

        $activity = Activity::factory()->selfHosted()->create(['created_by' => $host->id]);
        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $host->id,
        ]);
        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $first->id,
        ]);
        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $second->id,
        ]);

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update(['write_audience' => DiscussionAudience::Everyone]);

        $post = app(DiscussionPostService::class)->create(
            $discussion,
            $activity,
            $host,
            '<p><span class="mention mention-user">@first_mention</span></p>',
        );

        Notification::fake();

        app(DiscussionPostService::class)->update(
            $post,
            $activity,
            $host,
            '<p><span class="mention mention-user">@first_mention</span> and <span class="mention mention-user">@second_mention</span></p>',
        );

        Notification::assertSentTo($second, DiscussionNotification::class, function (DiscussionNotification $notification): bool {
            return $notification->reason === DiscussionNotificationReason::Mention;
        });

        Notification::assertNotSentTo($first, DiscussionNotification::class);
    }
}

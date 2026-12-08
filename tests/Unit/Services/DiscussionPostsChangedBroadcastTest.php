<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Enums\DiscussionAudience;
use App\Enums\DiscussionPostBroadcastAction;
use App\Events\DiscussionPostsChanged;
use App\Models\Activity;
use App\Models\ActivityUser;
use App\Models\DiscussionPost;
use App\Models\User;
use App\Services\Discussions\DiscussionBroadcaster;
use App\Services\Discussions\DiscussionPostService;
use App\Services\Discussions\DiscussionProvisionerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class DiscussionPostsChangedBroadcastTest extends TestCase
{
    use RefreshDatabase;

    public function test_broadcaster_dispatches_discussion_posts_changed(): void
    {
        Event::fake([DiscussionPostsChanged::class]);

        DiscussionBroadcaster::changed(99, DiscussionPostBroadcastAction::Created);

        Event::assertDispatched(DiscussionPostsChanged::class, function (DiscussionPostsChanged $event): bool {
            return $event->discussionId === 99
                && $event->action === DiscussionPostBroadcastAction::Created;
        });
    }

    public function test_create_post_dispatches_broadcast_event(): void
    {
        Event::fake([DiscussionPostsChanged::class]);

        $host = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create(['created_by' => $host->id]);
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update(['write_audience' => DiscussionAudience::Everyone]);

        app(DiscussionPostService::class)->create(
            $discussion,
            $activity,
            $host,
            '<p>Hello</p>',
        );

        Event::assertDispatched(DiscussionPostsChanged::class, function (DiscussionPostsChanged $event) use ($discussion): bool {
            return $event->discussionId === $discussion->id
                && $event->action === DiscussionPostBroadcastAction::Created;
        });
    }

    public function test_update_post_dispatches_broadcast_event(): void
    {
        Event::fake([DiscussionPostsChanged::class]);

        $host = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create(['created_by' => $host->id]);
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update(['write_audience' => DiscussionAudience::Everyone]);

        $post = app(DiscussionPostService::class)->create(
            $discussion,
            $activity,
            $host,
            '<p>Hello</p>',
        );

        Event::fake([DiscussionPostsChanged::class]);

        app(DiscussionPostService::class)->update(
            $post,
            $activity,
            $host,
            '<p>Updated</p>',
        );

        Event::assertDispatched(DiscussionPostsChanged::class, function (DiscussionPostsChanged $event) use ($discussion): bool {
            return $event->discussionId === $discussion->id
                && $event->action === DiscussionPostBroadcastAction::Updated;
        });
    }

    public function test_delete_hide_and_restore_dispatch_broadcast_events(): void
    {
        $host = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create(['created_by' => $host->id]);
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update(['write_audience' => DiscussionAudience::Everyone]);

        $post = DiscussionPost::factory()->create([
            'discussion_id' => $discussion->id,
            'user_id' => $host->id,
            'body' => '<p>Hello</p>',
        ]);

        Event::fake([DiscussionPostsChanged::class]);
        app(DiscussionPostService::class)->hide($post, $host);
        Event::assertDispatched(DiscussionPostsChanged::class, fn (DiscussionPostsChanged $e) => $e->action === DiscussionPostBroadcastAction::Hidden);

        Event::fake([DiscussionPostsChanged::class]);
        app(DiscussionPostService::class)->restore($post->fresh(), $host);
        Event::assertDispatched(DiscussionPostsChanged::class, fn (DiscussionPostsChanged $e) => $e->action === DiscussionPostBroadcastAction::Restored);

        Event::fake([DiscussionPostsChanged::class]);
        app(DiscussionPostService::class)->delete($post->fresh(), $host);
        Event::assertDispatched(DiscussionPostsChanged::class, fn (DiscussionPostsChanged $e) => $e->action === DiscussionPostBroadcastAction::Deleted);
    }

    public function test_report_does_not_dispatch_broadcast_event(): void
    {
        $host = User::factory()->create();
        $reporter = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create(['created_by' => $host->id]);
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update(['write_audience' => DiscussionAudience::Everyone]);

        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $reporter->id,
        ]);

        $post = DiscussionPost::factory()->create([
            'discussion_id' => $discussion->id,
            'user_id' => $host->id,
            'body' => '<p>Hello</p>',
        ]);

        Event::fake([DiscussionPostsChanged::class]);

        app(DiscussionPostService::class)->report($post, $reporter, 'spam');

        Event::assertNotDispatched(DiscussionPostsChanged::class);
    }
}

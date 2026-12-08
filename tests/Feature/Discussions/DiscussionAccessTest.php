<?php

declare(strict_types=1);

namespace Tests\Feature\Discussions;

use App\Enums\DiscussionAudience;
use App\Models\Activity;
use App\Models\ActivityUser;
use App\Models\Discussion;
use App\Models\User;
use App\Services\Discussions\DiscussionAccessService;
use App\Services\Discussions\DiscussionPostQueryService;
use App\Services\Discussions\DiscussionPostService;
use App\Services\Discussions\DiscussionProvisionerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class DiscussionAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_context_audience_allows_host_and_participant_denies_stranger(): void
    {
        $host = User::factory()->create();
        $participant = User::factory()->create();
        $stranger = User::factory()->create();

        [$discussion, $activity] = $this->contextActivityDiscussion($host, $participant);

        $access = app(DiscussionAccessService::class);
        $discussion = $discussion->fresh(['discussable']);

        $this->assertTrue($access->canReadDiscussion($discussion, $host));
        $this->assertTrue($access->canWriteDiscussion($discussion, $host));
        $this->assertTrue($access->canReadDiscussion($discussion, $participant));
        $this->assertTrue($access->canWriteDiscussion($discussion, $participant));
        $this->assertFalse($access->canReadDiscussion($discussion, $stranger));
        $this->assertFalse($access->canWriteDiscussion($discussion, $stranger));
    }

    public function test_locked_discussion_blocks_participant_but_not_owner(): void
    {
        $host = User::factory()->create();
        $participant = User::factory()->create();

        [$discussion, $activity] = $this->contextActivityDiscussion($host, $participant);
        $discussion->update(['locked_at' => now()]);

        $access = app(DiscussionAccessService::class);
        $discussion = $discussion->fresh(['discussable']);

        $this->assertFalse($access->canWriteDiscussion($discussion, $participant));
        $this->assertTrue($access->canWriteDiscussion($discussion, $host));

        $posts = app(DiscussionPostService::class);

        $posts->create($discussion, $activity, $host, '<p>Owner still posts</p>');

        $this->expectException(HttpException::class);
        $posts->create($discussion, $activity, $participant, '<p>Blocked</p>');
    }

    public function test_hidden_post_visibility_and_pagination(): void
    {
        $host = User::factory()->create();
        $author = User::factory()->create();
        $otherParticipant = User::factory()->create();

        [$discussion, $activity] = $this->contextActivityDiscussion($host, $author);
        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $otherParticipant->id,
        ]);

        $discussion->update([
            'read_audience' => DiscussionAudience::Everyone,
            'write_audience' => DiscussionAudience::Everyone,
        ]);

        $post = app(DiscussionPostService::class)->create(
            $discussion,
            $activity,
            $author,
            '<p>Will be hidden</p>',
        );

        app(DiscussionPostService::class)->hide($post, $host);
        $post = $post->fresh(['discussion.discussable']);

        $access = app(DiscussionAccessService::class);

        $this->assertFalse($access->canViewPost($post, $otherParticipant));
        $this->assertTrue($access->canViewPost($post, $author));
        $this->assertTrue($access->canViewPost($post, $host));

        $postQuery = app(DiscussionPostQueryService::class);
        $discussion = $discussion->fresh(['discussable']);

        $visibleToOther = $postQuery->paginatedPosts($discussion, $otherParticipant, 1)
            ->getCollection()
            ->pluck('id')
            ->all();
        $visibleToHost = $postQuery->paginatedPosts($discussion, $host, 1)
            ->getCollection()
            ->pluck('id')
            ->all();

        $this->assertNotContains($post->id, $visibleToOther);
        $this->assertContains($post->id, $visibleToHost);
    }

    public function test_soft_deleted_post_visibility(): void
    {
        $host = User::factory()->create();
        $author = User::factory()->create();
        $otherParticipant = User::factory()->create();
        $admin = User::factory()->admin()->create();

        [$discussion, $activity] = $this->contextActivityDiscussion($host, $author);
        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $otherParticipant->id,
        ]);

        $discussion->update(['write_audience' => DiscussionAudience::Everyone]);

        $post = app(DiscussionPostService::class)->create(
            $discussion,
            $activity,
            $author,
            '<p>Deleted soon</p>',
        );

        app(DiscussionPostService::class)->delete($post, $author);
        $post = $post->fresh(['discussion.discussable']);

        $access = app(DiscussionAccessService::class);

        $this->assertFalse($access->canViewPost($post, $otherParticipant));
        $this->assertTrue($access->canViewPost($post, $author));
        $this->assertTrue($access->canViewPost($post, $admin));
    }

    public function test_edit_delete_and_report_rules(): void
    {
        $host = User::factory()->create();
        $author = User::factory()->create();
        $otherParticipant = User::factory()->create();
        $stranger = User::factory()->create();

        [$discussion, $activity] = $this->contextActivityDiscussion($host, $author);
        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $otherParticipant->id,
        ]);

        $discussion->update(['write_audience' => DiscussionAudience::Everyone]);

        $post = app(DiscussionPostService::class)->create(
            $discussion,
            $activity,
            $author,
            '<p>Moderation target</p>',
        );
        $post = $post->fresh(['discussion.discussable']);

        $access = app(DiscussionAccessService::class);

        $this->assertTrue($access->canEditPost($post, $author));
        $this->assertFalse($access->canEditPost($post, $host));
        $this->assertFalse($access->canEditPost($post, $stranger));

        $this->assertTrue($access->canDeletePost($post, $author));
        $this->assertTrue($access->canDeletePost($post, $host));
        $this->assertFalse($access->canDeletePost($post, $stranger));

        $this->assertFalse($access->canReportPost($post, $author));
        $this->assertTrue($access->canReportPost($post, $otherParticipant));

        app(DiscussionPostService::class)->hide($post, $host);
        $post = $post->fresh(['discussion.discussable']);

        $this->assertFalse($access->canEditPost($post, $author));

        app(DiscussionPostService::class)->delete($post->fresh(), $author);
        $post = $post->fresh(['discussion.discussable']);

        $this->assertFalse($access->canReportPost($post, $otherParticipant));
    }

    public function test_reply_to_hidden_post_denied_when_actor_cannot_view_parent(): void
    {
        $host = User::factory()->create();
        $author = User::factory()->create();
        $otherParticipant = User::factory()->create();

        [$discussion, $activity] = $this->contextActivityDiscussion($host, $author);
        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $otherParticipant->id,
        ]);

        $discussion->update(['write_audience' => DiscussionAudience::Everyone]);

        $parent = app(DiscussionPostService::class)->create(
            $discussion,
            $activity,
            $author,
            '<p>Parent</p>',
        );

        app(DiscussionPostService::class)->hide($parent, $host);

        $this->expectException(HttpException::class);

        app(DiscussionPostService::class)->create(
            $discussion,
            $activity,
            $otherParticipant,
            '<p>Reply</p>',
            $parent->id,
        );
    }

    /**
     * @return array{0: Discussion, 1: Activity}
     */
    private function contextActivityDiscussion(User $host, User $participant): array
    {
        $activity = Activity::factory()->selfHosted()->create([
            'created_by' => $host->id,
        ]);

        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $participant->id,
        ]);

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update([
            'read_audience' => DiscussionAudience::Context,
            'write_audience' => DiscussionAudience::Context,
        ]);

        return [$discussion, $activity];
    }
}

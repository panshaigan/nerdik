<?php

declare(strict_types=1);

namespace Tests\Feature\Discussions;

use App\Enums\DiscussionAudience;
use App\Enums\GroupVisibility;
use App\Livewire\Activities\ShowActivity;
use App\Livewire\Discussions\DiscussionPanel;
use App\Models\Activity;
use App\Models\ActivityUser;
use App\Models\Discussion;
use App\Models\Event;
use App\Models\Group;
use App\Models\User;
use App\Notifications\DiscussionNotification;
use App\Services\Discussions\DiscussionAccessService;
use App\Services\Discussions\DiscussionDefaultAudienceService;
use App\Services\Discussions\DiscussionPostService;
use App\Services\Discussions\DiscussionProvisionerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class DiscussionEngineTest extends TestCase
{
    use RefreshDatabase;

    public function test_activity_default_discussion_audiences(): void
    {
        $activity = Activity::factory()->selfHosted()->create();
        $defaults = app(DiscussionDefaultAudienceService::class)->defaultsFor($activity);

        $this->assertSame(DiscussionAudience::Everyone, $defaults['read']);
        $this->assertSame(DiscussionAudience::Context, $defaults['write']);
    }

    public function test_private_group_forces_context_audiences(): void
    {
        $group = Group::factory()->create([
            'visibility' => GroupVisibility::Private,
        ]);

        $defaults = app(DiscussionDefaultAudienceService::class)->defaultsFor($group);

        $this->assertSame(DiscussionAudience::Context, $defaults['read']);
        $this->assertSame(DiscussionAudience::Context, $defaults['write']);
    }

    public function test_participant_can_post_when_write_audience_is_context(): void
    {
        $host = User::factory()->create();
        $participant = User::factory()->create();

        $activity = Activity::factory()->selfHosted()->create([
            'created_by' => $host->id,
        ]);

        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $participant->id,
        ]);

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update([
            'read_audience' => DiscussionAudience::Everyone,
            'write_audience' => DiscussionAudience::Context,
        ]);

        $post = app(DiscussionPostService::class)->create(
            $discussion,
            $activity,
            $participant,
            '<p>Hello table</p>',
        );

        $this->assertDatabaseHas('discussion_posts', [
            'id' => $post->id,
            'user_id' => $participant->id,
        ]);
    }

    public function test_profanity_list_rejects_post(): void
    {
        Config::set('discussions.blocked_terms', ['badword']);

        $user = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create(['created_by' => $user->id]);
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update([
            'write_audience' => DiscussionAudience::Everyone,
        ]);

        $this->expectException(ValidationException::class);

        app(DiscussionPostService::class)->create(
            $discussion,
            $activity,
            $user,
            '<p>This contains badword here</p>',
        );
    }

    public function test_reply_notifies_parent_author(): void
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

        $parent = app(DiscussionPostService::class)->create(
            $discussion,
            $activity,
            $host,
            '<p>Parent</p>',
        );

        app(DiscussionPostService::class)->create(
            $discussion,
            $activity,
            $participant,
            '<p>Reply</p>',
            $parent->id,
        );

        Notification::assertSentTo($host, DiscussionNotification::class);
    }

    public function test_guest_can_read_open_discussion_on_public_event(): void
    {
        $event = Event::factory()->public()->create();
        $discussion = Discussion::factory()->create([
            'discussable_type' => 'event',
            'discussable_id' => $event->id,
            'read_audience' => DiscussionAudience::Everyone,
            'write_audience' => DiscussionAudience::Everyone,
        ]);

        $access = app(DiscussionAccessService::class);

        $this->assertTrue($access->canReadDiscussion($discussion->fresh(['discussable']), null));
        $this->assertFalse($access->canWriteDiscussion($discussion->fresh(['discussable']), null));
    }

    public function test_discussion_panel_renders_for_activity(): void
    {
        $activity = Activity::factory()->selfHosted()->create();

        Livewire::test(DiscussionPanel::class, [
            'discussableType' => 'activity',
            'discussableId' => $activity->id,
        ])->assertOk();
    }

    public function test_show_activity_accepts_discussion_tab(): void
    {
        $activity = Activity::factory()->selfHosted()->create();

        Livewire::test(ShowActivity::class, ['activity' => $activity])
            ->set('tab', 'discussion')
            ->assertSet('tab', 'discussion');
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Discussions;

use App\Enums\DiscussionAudience;
use App\Enums\DiscussionPostBroadcastAction;
use App\Livewire\Discussions\DiscussionPostStream;
use App\Models\Activity;
use App\Models\DiscussionPost;
use App\Models\User;
use App\Services\Discussions\DiscussionProvisionerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Livewire\Livewire;
use Tests\TestCase;

class DiscussionPostStreamTest extends TestCase
{
    use RefreshDatabase;

    public function test_remote_create_on_last_page_renders_new_post(): void
    {
        $viewer = User::factory()->create();
        $author = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create(['created_by' => $author->id]);
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update([
            'read_audience' => DiscussionAudience::Everyone,
            'write_audience' => DiscussionAudience::Everyone,
        ]);

        DiscussionPost::factory()->create([
            'discussion_id' => $discussion->id,
            'user_id' => $author->id,
            'body' => '<p>First</p>',
        ]);

        $component = Livewire::actingAs($viewer)
            ->test(DiscussionPostStream::class, [
                'discussionId' => $discussion->id,
                'discussionPage' => 1,
                'canWrite' => true,
            ]);

        DiscussionPost::factory()->create([
            'discussion_id' => $discussion->id,
            'user_id' => $author->id,
            'body' => '<p>Second live</p>',
        ]);

        $component
            ->dispatch('discussion-posts-changed', discussionId: $discussion->id, action: DiscussionPostBroadcastAction::Created->value)
            ->assertSee('Second live')
            ->assertSet('pendingNewPosts', 0)
            ->assertSet('discussionPage', 1);
    }

    public function test_remote_create_on_older_page_shows_new_messages_prompt(): void
    {
        Config::set('discussions.posts_page_size', 2);

        $viewer = User::factory()->create();
        $author = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create(['created_by' => $author->id]);
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update([
            'read_audience' => DiscussionAudience::Everyone,
            'write_audience' => DiscussionAudience::Everyone,
        ]);

        foreach (['One', 'Two', 'Three'] as $label) {
            DiscussionPost::factory()->create([
                'discussion_id' => $discussion->id,
                'user_id' => $author->id,
                'body' => '<p>'.$label.'</p>',
            ]);
        }

        Livewire::actingAs($viewer)
            ->test(DiscussionPostStream::class, [
                'discussionId' => $discussion->id,
                'discussionPage' => 1,
                'canWrite' => false,
            ])
            ->dispatch('discussion-posts-changed', discussionId: $discussion->id, action: DiscussionPostBroadcastAction::Created->value)
            ->assertSet('pendingNewPosts', 1)
            ->assertSet('discussionPage', 1)
            ->call('showLatestPosts')
            ->assertSet('discussionPage', 2)
            ->assertSet('pendingNewPosts', 0);
    }

    public function test_remote_update_refreshes_current_page_without_changing_page(): void
    {
        $viewer = User::factory()->create();
        $author = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create(['created_by' => $author->id]);
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update([
            'read_audience' => DiscussionAudience::Everyone,
            'write_audience' => DiscussionAudience::Everyone,
        ]);

        $post = DiscussionPost::factory()->create([
            'discussion_id' => $discussion->id,
            'user_id' => $author->id,
            'body' => '<p>Before edit</p>',
        ]);

        $post->update(['body' => '<p>After edit</p>']);

        Livewire::actingAs($viewer)
            ->test(DiscussionPostStream::class, [
                'discussionId' => $discussion->id,
                'discussionPage' => 1,
                'canWrite' => false,
            ])
            ->dispatch('discussion-posts-changed', discussionId: $discussion->id, action: DiscussionPostBroadcastAction::Updated->value)
            ->assertSee('After edit')
            ->assertSet('discussionPage', 1);
    }
}

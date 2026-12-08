<?php

declare(strict_types=1);

namespace Tests\Feature\Discussions;

use App\Enums\DiscussionAudience;
use App\Livewire\Discussions\DiscussionPanel;
use App\Models\Activity;
use App\Models\ActivityUser;
use App\Models\DiscussionPost;
use App\Models\User;
use App\Services\Discussions\DiscussionPostService;
use App\Services\Discussions\DiscussionProvisionerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DiscussionPanelActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_author_save_edit_persists_body_and_clears_editing_state(): void
    {
        $author = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create(['created_by' => $author->id]);
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update(['write_audience' => DiscussionAudience::Everyone]);

        $post = app(DiscussionPostService::class)->create(
            $discussion,
            $activity,
            $author,
            '<p>Original</p>',
        );

        Livewire::actingAs($author)
            ->test(DiscussionPanel::class, [
                'discussableType' => 'activity',
                'discussableId' => $activity->id,
            ])
            ->call('startEdit', $post->id)
            ->assertSet('editingPostId', $post->id)
            ->call('saveEdit', '<p>Edited</p>')
            ->assertSet('editingPostId', null)
            ->assertSee('Edited');

        $post = $post->fresh();
        $this->assertSame('<p>Edited</p>', $post->body);
        $this->assertNotNull($post->edited_at);
    }

    public function test_author_delete_post_removes_post_from_stream(): void
    {
        $author = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create(['created_by' => $author->id]);
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update(['write_audience' => DiscussionAudience::Everyone]);

        $post = app(DiscussionPostService::class)->create(
            $discussion,
            $activity,
            $author,
            '<p>Remove me</p>',
        );

        Livewire::actingAs($author)
            ->test(DiscussionPanel::class, [
                'discussableType' => 'activity',
                'discussableId' => $activity->id,
            ])
            ->call('deletePost', $post->id)
            ->assertDontSee('Remove me');

        $this->assertSoftDeleted('discussion_posts', ['id' => $post->id]);
    }

    public function test_report_post_creates_row_and_can_be_updated(): void
    {
        $host = User::factory()->create();
        $reporter = User::factory()->create();

        $activity = Activity::factory()->selfHosted()->create(['created_by' => $host->id]);
        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $reporter->id,
        ]);

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update([
            'read_audience' => DiscussionAudience::Everyone,
            'write_audience' => DiscussionAudience::Everyone,
        ]);

        $post = DiscussionPost::factory()->create([
            'discussion_id' => $discussion->id,
            'user_id' => $host->id,
            'body' => '<p>Report target</p>',
        ]);

        Livewire::actingAs($reporter)
            ->test(DiscussionPanel::class, [
                'discussableType' => 'activity',
                'discussableId' => $activity->id,
            ])
            ->call('openReport', $post->id)
            ->assertSet('showReportModal', true)
            ->set('reportNote', 'First note')
            ->call('reportPost')
            ->assertSet('showReportModal', false);

        $this->assertDatabaseHas('discussion_reports', [
            'post_id' => $post->id,
            'reporter_id' => $reporter->id,
            'note' => 'First note',
        ]);

        Livewire::actingAs($reporter)
            ->test(DiscussionPanel::class, [
                'discussableType' => 'activity',
                'discussableId' => $activity->id,
            ])
            ->call('openReport', $post->id)
            ->set('reportNote', 'Updated note')
            ->call('reportPost');

        $this->assertDatabaseCount('discussion_reports', 1);
        $this->assertDatabaseHas('discussion_reports', [
            'post_id' => $post->id,
            'reporter_id' => $reporter->id,
            'note' => 'Updated note',
        ]);
    }

    public function test_owner_toggle_lock_blocks_participant_write(): void
    {
        $host = User::factory()->create();
        $participant = User::factory()->create();

        $activity = Activity::factory()->selfHosted()->create(['created_by' => $host->id]);
        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $participant->id,
        ]);

        app(DiscussionProvisionerService::class)->defaultFor($activity);

        Livewire::actingAs($host)
            ->test(DiscussionPanel::class, [
                'discussableType' => 'activity',
                'discussableId' => $activity->id,
            ])
            ->call('toggleLock');

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $this->assertNotNull($discussion->fresh()->locked_at);

        Livewire::actingAs($participant)
            ->test(DiscussionPanel::class, [
                'discussableType' => 'activity',
                'discussableId' => $activity->id,
            ])
            ->assertViewHas('canWrite', false);

        Livewire::actingAs($host)
            ->test(DiscussionPanel::class, [
                'discussableType' => 'activity',
                'discussableId' => $activity->id,
            ])
            ->call('toggleLock');

        $this->assertNull($discussion->fresh()->locked_at);
    }

    public function test_forbidden_panel_actions_for_stranger_and_self_report(): void
    {
        $host = User::factory()->create();
        $stranger = User::factory()->create();

        $activity = Activity::factory()->selfHosted()->create(['created_by' => $host->id]);
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update([
            'read_audience' => DiscussionAudience::Context,
            'write_audience' => DiscussionAudience::Everyone,
        ]);

        $post = app(DiscussionPostService::class)->create(
            $discussion,
            $activity,
            $host,
            '<p>Protected</p>',
        );

        Livewire::actingAs($stranger)
            ->test(DiscussionPanel::class, [
                'discussableType' => 'activity',
                'discussableId' => $activity->id,
            ])
            ->call('startEdit', $post->id)
            ->assertForbidden();

        Livewire::actingAs($stranger)
            ->test(DiscussionPanel::class, [
                'discussableType' => 'activity',
                'discussableId' => $activity->id,
            ])
            ->call('deletePost', $post->id)
            ->assertForbidden();

        Livewire::actingAs($stranger)
            ->test(DiscussionPanel::class, [
                'discussableType' => 'activity',
                'discussableId' => $activity->id,
            ])
            ->call('openReport', $post->id)
            ->call('reportPost')
            ->assertForbidden();

        Livewire::actingAs($stranger)
            ->test(DiscussionPanel::class, [
                'discussableType' => 'activity',
                'discussableId' => $activity->id,
            ])
            ->call('toggleLock')
            ->assertForbidden();

        Livewire::actingAs($host)
            ->test(DiscussionPanel::class, [
                'discussableType' => 'activity',
                'discussableId' => $activity->id,
            ])
            ->call('openReport', $post->id)
            ->call('reportPost')
            ->assertForbidden();
    }
}

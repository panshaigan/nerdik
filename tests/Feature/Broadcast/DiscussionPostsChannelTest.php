<?php

declare(strict_types=1);

namespace Tests\Feature\Broadcast;

use App\Enums\DiscussionAudience;
use App\Models\Activity;
use App\Models\ActivityUser;
use App\Models\User;
use App\Services\Discussions\DiscussionProvisionerService;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiscussionPostsChannelTest extends TestCase
{
    use RefreshDatabase;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
            'broadcasting.connections.reverb.options.host' => 'localhost',
            'broadcasting.connections.reverb.options.port' => 8080,
            'broadcasting.connections.reverb.options.scheme' => 'http',
            'broadcasting.connections.reverb.options.useTLS' => false,
        ]);

        app(BroadcastManager::class)->forgetDrivers();

        require base_path('routes/channels.php');
    }

    public function test_reader_can_authorize_discussion_channel(): void
    {
        $participant = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create();
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update(['read_audience' => DiscussionAudience::Everyone]);

        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $participant->id,
        ]);

        $this->actingAs($participant)
            ->postJson('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'private-discussion.'.$discussion->id,
            ])
            ->assertSuccessful();
    }

    public function test_user_without_read_access_is_denied(): void
    {
        $outsider = User::factory()->create();
        $activity = Activity::factory()->create();
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);

        $this->actingAs($outsider)
            ->postJson('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'private-discussion.'.$discussion->id,
            ])
            ->assertForbidden();
    }

    public function test_guest_cannot_authorize_discussion_channel(): void
    {
        $activity = Activity::factory()->selfHosted()->create();
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);

        $this->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-discussion.'.$discussion->id,
        ])->assertForbidden();
    }
}

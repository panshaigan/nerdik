<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Events\SessionInvalidated;
use App\Models\User;
use App\Services\UserPlatformBlockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class UserPlatformBlockServiceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function block_sets_columns_invalidates_sessions_and_dispatches_event(): void
    {
        Event::fake([SessionInvalidated::class]);

        $admin = User::factory()->admin()->create();
        $target = User::factory()->create();

        DB::table('sessions')->insert([
            'id' => 'session-for-target',
            'user_id' => $target->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'test',
            'payload' => 'payload',
            'last_activity' => now()->timestamp,
        ]);

        app(UserPlatformBlockService::class)->block($admin, $target, 'spam');

        $fresh = $target->fresh();
        $this->assertNotNull($fresh->blocked_at);
        $this->assertSame($admin->id, $fresh->blocked_by);
        $this->assertSame('spam', $fresh->blocked_reason);
        $this->assertDatabaseMissing('sessions', ['user_id' => $target->id]);

        Event::assertDispatched(
            SessionInvalidated::class,
            fn (SessionInvalidated $event): bool => $event->userId === $target->id,
        );
    }

    #[Test]
    public function block_refuses_self_admin_and_deleted_targets(): void
    {
        $admin = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();
        $deleted = User::factory()->create(['is_deleted' => true]);

        $service = app(UserPlatformBlockService::class);

        try {
            $service->block($admin, $admin);
            $this->fail('Expected ValidationException');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('_', $exception->errors());
        }

        try {
            $service->block($admin, $otherAdmin);
            $this->fail('Expected ValidationException');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('_', $exception->errors());
        }

        try {
            $service->block($admin, $deleted);
            $this->fail('Expected ValidationException');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('_', $exception->errors());
        }
    }

    #[Test]
    public function unblock_clears_block_columns(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->blocked($admin)->create();

        app(UserPlatformBlockService::class)->unblock($admin, $target);

        $fresh = $target->fresh();
        $this->assertNull($fresh->blocked_at);
        $this->assertNull($fresh->blocked_by);
        $this->assertNull($fresh->blocked_reason);
    }
}

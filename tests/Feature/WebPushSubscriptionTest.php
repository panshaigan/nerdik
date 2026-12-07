<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebPushSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_store_push_subscription(): void
    {
        $user = User::factory()->create();

        $endpoint = 'https://push.example.test/subscriptions/'.fake()->uuid();

        $this->actingAs($user)
            ->postJson(route('push-subscriptions.store'), [
                'endpoint' => $endpoint,
                'public_key' => 'test-public-key',
                'auth_token' => 'test-auth-token',
                'content_encoding' => 'aes128gcm',
            ])
            ->assertNoContent();

        $this->assertDatabaseHas('push_subscriptions', [
            'subscribable_type' => $user->getMorphClass(),
            'subscribable_id' => $user->id,
            'endpoint' => $endpoint,
        ]);
    }

    public function test_authenticated_user_can_delete_push_subscription(): void
    {
        $user = User::factory()->create();
        $endpoint = 'https://push.example.test/subscriptions/'.fake()->uuid();
        $user->updatePushSubscription($endpoint, 'pub', 'auth', 'aes128gcm');

        $this->actingAs($user)
            ->deleteJson(route('push-subscriptions.destroy'), [
                'endpoint' => $endpoint,
            ])
            ->assertNoContent();

        $this->assertDatabaseMissing('push_subscriptions', [
            'endpoint' => $endpoint,
        ]);
    }

    public function test_guest_cannot_store_push_subscription(): void
    {
        $this->postJson(route('push-subscriptions.store'), [
            'endpoint' => 'https://push.example.test/subscriptions/guest',
        ])->assertUnauthorized();
    }
}

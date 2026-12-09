<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use App\Services\UserPlatformBlockService;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Livewire\Volt\Volt;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class PlatformUserBlockTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function blocked_user_cannot_log_in_with_valid_password(): void
    {
        $user = User::factory()->blocked()->create();

        Volt::test('pages.auth.login')
            ->set('form.email', $user->email)
            ->set('form.password', UserFactory::SAMPLE_PASSWORD)
            ->call('login')
            ->assertHasErrors(['form.email']);

        $this->assertGuest();
    }

    #[Test]
    public function blocked_user_is_logged_out_on_next_request(): void
    {
        $user = User::factory()->blocked()->create();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));
    }

    #[Test]
    public function forgot_password_does_not_send_link_for_blocked_user(): void
    {
        Notification::fake();

        $user = User::factory()->blocked()->create();

        Volt::test('pages.auth.forgot-password')
            ->set('email', $user->email)
            ->call('sendPasswordResetLink')
            ->assertHasErrors(['email']);

        Notification::assertNotSentTo($user, ResetPasswordNotification::class);
    }

    #[Test]
    public function google_oauth_callback_rejects_blocked_existing_user(): void
    {
        $user = User::factory()->blocked()->create();
        $user->profile()->update(['google_id' => 'blocked-google-id']);

        $googleUser = new SocialiteUser;
        $googleUser->id = 'blocked-google-id';
        $googleUser->name = 'Blocked';
        $googleUser->email = $user->email;
        $googleUser->token = 'fake-token';
        $googleUser->user = ['verified_email' => true];

        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->andReturn($googleUser);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $response = $this->get(route('google.callback'));

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('status', __('ui.auth.account_blocked'));
        $this->assertGuest();
    }

    #[Test]
    public function unblock_restores_password_login(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->blocked($admin)->create();
        $service = app(UserPlatformBlockService::class);

        $service->unblock($admin, $user);

        Volt::test('pages.auth.login')
            ->set('form.email', $user->email)
            ->set('form.password', UserFactory::SAMPLE_PASSWORD)
            ->call('login')
            ->assertHasNoErrors()
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user->fresh());
    }
}

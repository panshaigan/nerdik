<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AppLocale;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
final class UserFactory extends Factory
{
    const SAMPLE_PASSWORD = 'password';

    /**
     * The name of the factory's corresponding model.
     *
     * @var string
     */
    protected $model = User::class;

    /**
     * Define the model's default state.
     */
    #[\Override]
    public function definition(): array
    {
        return [
            'name' => fake()->name,
            'nickname' => fake()->unique()->userName,
            'email' => fake()->unique()->safeEmail(),
            'password' => Hash::make(self::SAMPLE_PASSWORD),
            'is_admin' => 0,
            'is_event_organizer' => 0,
            'remember_token' => Str::random(10),
            'email_verified_at' => fake()->dateTime(),
        ];
    }

    #[\Override]
    public function configure(): static
    {
        return $this->afterCreating(function (User $user): void {
            UserProfile::factory()->create([
                'user_id' => $user->id,
            ]);
        });
    }

    public function admin(): self
    {
        return $this->state(fn (array $attributes) => [
            'is_admin' => 1,
        ]);
    }

    public function organizer(): self
    {
        return $this->state(fn (array $attributes) => [
            'is_event_organizer' => 1,
        ]);
    }

    public function specific(string $name, string $nickname, string $email): self
    {
        return $this->state(fn (array $attributes) => [
            'nickname' => $nickname,
            'name' => $name,
            'email' => $email,
        ]);
    }

    public function unverified(): self
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function locale(AppLocale $locale): self
    {
        return $this->state(fn (array $attributes) => [
            'locale' => $locale,
        ]);
    }

    public function blocked(?User $blockedBy = null): self
    {
        return $this->state(fn (array $attributes) => [
            'blocked_at' => now(),
            'blocked_by' => $blockedBy?->id,
        ]);
    }
}

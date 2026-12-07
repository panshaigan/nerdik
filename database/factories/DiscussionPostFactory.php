<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Discussion;
use App\Models\DiscussionPost;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DiscussionPost>
 */
final class DiscussionPostFactory extends Factory
{
    protected $model = DiscussionPost::class;

    #[\Override]
    public function definition(): array
    {
        return [
            'discussion_id' => Discussion::factory(),
            'user_id' => User::factory(),
            'body' => '<p>'.fake()->sentence().'</p>',
        ];
    }
}

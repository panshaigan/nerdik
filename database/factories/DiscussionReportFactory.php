<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\DiscussionPost;
use App\Models\DiscussionReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DiscussionReport>
 */
final class DiscussionReportFactory extends Factory
{
    protected $model = DiscussionReport::class;

    #[\Override]
    public function definition(): array
    {
        return [
            'post_id' => DiscussionPost::factory(),
            'reporter_id' => User::factory(),
            'note' => fake()->optional()->sentence(),
        ];
    }
}

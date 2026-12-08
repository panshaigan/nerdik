<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\DiscussionBlockedTerm;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DiscussionBlockedTerm>
 */
final class DiscussionBlockedTermFactory extends Factory
{
    protected $model = DiscussionBlockedTerm::class;

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    public function definition(): array
    {
        return [
            'word' => fake()->unique()->lexify('swear????'),
        ];
    }
}

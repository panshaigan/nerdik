<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DiscussionAudience;
use App\Models\Activity;
use App\Models\Discussion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Discussion>
 */
final class DiscussionFactory extends Factory
{
    protected $model = Discussion::class;

    #[\Override]
    public function definition(): array
    {
        return [
            'discussable_type' => 'activity',
            'discussable_id' => Activity::factory(),
            'key' => Discussion::DEFAULT_KEY,
            'read_audience' => DiscussionAudience::Everyone,
            'write_audience' => DiscussionAudience::Context,
        ];
    }
}

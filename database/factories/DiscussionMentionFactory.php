<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DiscussionMentionKind;
use App\Models\DiscussionMention;
use App\Models\DiscussionPost;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DiscussionMention>
 */
final class DiscussionMentionFactory extends Factory
{
    protected $model = DiscussionMention::class;

    #[\Override]
    public function definition(): array
    {
        $user = User::factory()->create();

        return [
            'post_id' => DiscussionPost::factory(),
            'kind' => DiscussionMentionKind::User,
            'user_id' => $user->id,
            'audience_key' => null,
            'target_key' => DiscussionMention::targetKeyForUser((int) $user->id),
        ];
    }
}

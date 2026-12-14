<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire;

use App\Livewire\Activities\UserContactPopover;
use App\Models\Activity;
use App\Models\ActivityUser;
use App\Models\Tag;
use App\Models\TagCategory;
use App\Models\TagTranslation;
use App\Models\User;
use App\Services\Tags\TagCategoryStats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class UserContactTagStatsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    #[Test]
    public function contact_statistics_include_hosted_and_participated_tag_stats(): void
    {
        $viewer = User::factory()->create();
        $target = User::factory()->create();
        $otherHost = User::factory()->create();

        $gameCategory = TagCategory::factory()->create(['key' => TagCategory::KEY_GAME]);
        TagCategory::factory()->create(['key' => TagCategory::KEY_GENRE]);
        TagCategory::factory()->create(['key' => TagCategory::KEY_SETTING]);
        TagCategory::factory()->create(['key' => TagCategory::KEY_MECHANIC]);

        $hostedTag = Tag::factory()->create(['tag_category_id' => $gameCategory->id]);
        TagTranslation::factory()->create([
            'tag_id' => $hostedTag->id,
            'locale' => 'en',
            'label' => 'Hosted Tag Game',
        ]);
        $playedTag = Tag::factory()->create(['tag_category_id' => $gameCategory->id]);
        TagTranslation::factory()->create([
            'tag_id' => $playedTag->id,
            'locale' => 'en',
            'label' => 'Played Tag Game',
        ]);

        $hosted = Activity::factory()->create([
            'created_by' => $target->id,
            'updated_by' => $target->id,
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'starts_at' => now()->subMonth(),
            'ends_at' => now()->subMonth()->addHours(3),
        ]);
        $hosted->tags()->attach([$hostedTag->id]);

        $played = Activity::factory()->create([
            'created_by' => $otherHost->id,
            'updated_by' => $otherHost->id,
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'starts_at' => now()->subWeeks(2),
            'ends_at' => now()->subWeeks(2)->addHours(3),
        ]);
        $played->tags()->attach([$playedTag->id]);
        ActivityUser::query()->create([
            'activity_id' => $played->id,
            'user_id' => $target->id,
            'is_absent' => false,
            'deleted_at' => null,
        ]);

        Livewire::actingAs($viewer)
            ->test(UserContactPopover::class, ['targetUserId' => $target->id])
            ->assertViewHas('hostedTagStats', function (TagCategoryStats $stats): bool {
                return ($stats->forCategory(TagCategory::KEY_GAME)[0]['label'] ?? null) === 'Hosted Tag Game';
            })
            ->assertViewHas('participationTagStats', function (TagCategoryStats $stats): bool {
                return ($stats->forCategory(TagCategory::KEY_GAME)[0]['label'] ?? null) === 'Played Tag Game';
            });
    }
}

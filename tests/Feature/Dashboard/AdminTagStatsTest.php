<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use App\Livewire\Dashboard\Dashboard;
use App\Models\Activity;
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

final class AdminTagStatsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    #[Test]
    public function admin_dashboard_loads_platform_tag_stats_only_after_toggle(): void
    {
        $admin = User::factory()->admin()->create();
        $host = User::factory()->create();
        $gameCategory = TagCategory::factory()->create(['key' => TagCategory::KEY_GAME]);
        TagCategory::factory()->create(['key' => TagCategory::KEY_GENRE]);
        TagCategory::factory()->create(['key' => TagCategory::KEY_SETTING]);
        TagCategory::factory()->create(['key' => TagCategory::KEY_MECHANIC]);

        $tag = Tag::factory()->create(['tag_category_id' => $gameCategory->id]);
        TagTranslation::factory()->create([
            'tag_id' => $tag->id,
            'locale' => 'en',
            'label' => 'Dashboard Game',
        ]);

        $activity = Activity::factory()->create([
            'created_by' => $host->id,
            'updated_by' => $host->id,
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'starts_at' => now()->subDays(10),
            'ends_at' => now()->subDays(9),
        ]);
        $activity->tags()->attach([$tag->id]);

        Livewire::actingAs($admin)
            ->test(Dashboard::class)
            ->assertSet('adminTagStatsOpen', false)
            ->assertViewHas('platformTagStats', null)
            ->assertSeeHtml('data-ui="dashboard-admin-tag-stats-toggle"')
            ->call('toggleAdminTagStats')
            ->assertSet('adminTagStatsOpen', true)
            ->assertViewHas('platformTagStats', function (?TagCategoryStats $stats): bool {
                return $stats !== null
                    && ! $stats->isEmpty()
                    && ($stats->forCategory(TagCategory::KEY_GAME)[0]['label'] ?? null) === 'Dashboard Game';
            });
    }

    #[Test]
    public function non_admin_dashboard_does_not_show_tag_stats_toggle(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(Dashboard::class)
            ->assertViewHas('platformTagStats', null)
            ->assertDontSeeHtml('data-ui="dashboard-admin-tag-stats-toggle"');
    }

    #[Test]
    public function non_admin_cannot_toggle_admin_tag_stats(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(Dashboard::class)
            ->call('toggleAdminTagStats')
            ->assertForbidden();
    }
}

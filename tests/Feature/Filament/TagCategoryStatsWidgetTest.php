<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Filament\Admin\Widgets\TagCategoryStatsWidget;
use App\Models\Activity;
use App\Models\Tag;
use App\Models\TagCategory;
use App\Models\TagTranslation;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class TagCategoryStatsWidgetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    #[Test]
    public function admin_can_see_tag_category_stats_widget(): void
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
            'label' => 'Filament Game',
        ]);

        $activity = Activity::factory()->create([
            'created_by' => $host->id,
            'updated_by' => $host->id,
            'hosting_mode' => Activity::HOSTING_MODE_SELF_HOSTED,
            'starts_at' => now()->subDays(5),
            'ends_at' => now()->subDays(4),
        ]);
        $activity->tags()->attach([$tag->id]);

        Livewire::actingAs($admin)
            ->test(TagCategoryStatsWidget::class)
            ->assertSee(__('ui.tag_stats.platform_heading'))
            ->assertSee('Filament Game')
            ->assertSee(__('ui.tag_stats.categories.game'));
    }
}

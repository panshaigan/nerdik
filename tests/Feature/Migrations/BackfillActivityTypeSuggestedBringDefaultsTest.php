<?php

declare(strict_types=1);

namespace Tests\Feature\Migrations;

use App\Models\ActivityType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class BackfillActivityTypeSuggestedBringDefaultsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_seeds_rpg_paper_and_pencil_when_type_has_no_kit(): void
    {
        $rpg = ActivityType::factory()->create(['slug' => ActivityType::SLUG_RPG]);

        $rpgItemIds = DB::table('suggested_bring_items')
            ->where('bringable_type', 'activity_type')
            ->where('bringable_id', $rpg->id)
            ->pluck('id');
        DB::table('suggested_bring_item_translations')->whereIn('suggested_bring_item_id', $rpgItemIds)->delete();
        DB::table('suggested_bring_items')
            ->where('bringable_type', 'activity_type')
            ->where('bringable_id', $rpg->id)
            ->delete();

        $this->runBackfillMigration();

        $labels = $this->englishLabelsForActivityType($rpg->id);

        $this->assertSame(['Paper', 'Pencil'], $labels);
    }

    #[Test]
    public function it_does_not_replace_an_existing_activity_type_kit(): void
    {
        $board = ActivityType::factory()->create(['slug' => ActivityType::SLUG_BOARD]);

        $boardItemIds = DB::table('suggested_bring_items')
            ->where('bringable_type', 'activity_type')
            ->where('bringable_id', $board->id)
            ->pluck('id');
        DB::table('suggested_bring_item_translations')->whereIn('suggested_bring_item_id', $boardItemIds)->delete();
        DB::table('suggested_bring_items')
            ->where('bringable_type', 'activity_type')
            ->where('bringable_id', $board->id)
            ->delete();

        DB::table('suggested_bring_items')->insert([
            'bringable_type' => 'activity_type',
            'bringable_id' => $board->id,
            'sort_order' => 0,
            'host_provides' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $itemId = (int) DB::getPdo()->lastInsertId();

        DB::table('suggested_bring_item_translations')->insert([
            'suggested_bring_item_id' => $itemId,
            'locale' => 'en',
            'label' => 'Custom board kit',
        ]);

        $this->runBackfillMigration();

        $labels = $this->englishLabelsForActivityType($board->id);

        $this->assertSame(['Custom board kit'], $labels);
    }

    private function runBackfillMigration(): void
    {
        $migration = require database_path('migrations/2026_12_11_120001_backfill_activity_type_suggested_bring_defaults.php');
        $migration->up();
    }

    /**
     * @return list<string>
     */
    private function englishLabelsForActivityType(int $activityTypeId): array
    {
        return DB::table('suggested_bring_items')
            ->join(
                'suggested_bring_item_translations',
                'suggested_bring_item_translations.suggested_bring_item_id',
                '=',
                'suggested_bring_items.id',
            )
            ->where('suggested_bring_items.bringable_type', 'activity_type')
            ->where('suggested_bring_items.bringable_id', $activityTypeId)
            ->where('suggested_bring_item_translations.locale', 'en')
            ->orderBy('suggested_bring_items.sort_order')
            ->pluck('suggested_bring_item_translations.label')
            ->all();
    }
}

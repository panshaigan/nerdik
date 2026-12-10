<?php

use App\Models\ActivityType;
use App\Services\ActivitySuggestedBringService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('suggested_bring_items')) {
            return;
        }

        $bring = app(ActivitySuggestedBringService::class);

        $defaultsBySlug = [
            ActivityType::SLUG_RPG => [
                ['en' => 'Paper', 'pl' => 'Kartka'],
                ['en' => 'Pencil', 'pl' => 'Ołówek'],
            ],
            ActivityType::SLUG_BOARD => [
                ['en' => 'The game (box)', 'pl' => 'Gra (pudełko)'],
            ],
        ];

        foreach ($defaultsBySlug as $slug => $entries) {
            $type = ActivityType::findBySlug($slug);
            if ($type === null) {
                continue;
            }

            $hasKit = DB::table('suggested_bring_items')
                ->where('bringable_type', 'activity_type')
                ->where('bringable_id', $type->id)
                ->exists();

            if ($hasKit) {
                continue;
            }

            $bring->syncBringLabelsForBringable($type, $entries);
        }
    }

    public function down(): void
    {
        // Data migration: kits can be re-seeded from ActivityTypeSeeder if needed.
    }
};

<?php

declare(strict_types=1);

namespace App\Filament\Admin\Widgets;

use App\Services\Tags\TagCategoryStats;
use App\Services\Tags\TagCategoryStatsService;
use Filament\Widgets\Widget;

class TagCategoryStatsWidget extends Widget
{
    protected static ?int $sort = 0;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.admin.widgets.tag-category-stats-widget';

    public function getStats(): TagCategoryStats
    {
        return app(TagCategoryStatsService::class)->forPlatform(
            (int) config('tag-stats.per_category.filament', 15),
        );
    }
}

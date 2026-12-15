<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\DiscussionPosts\Pages;

use App\Filament\Admin\Resources\DiscussionPosts\DiscussionPostResource;
use Filament\Resources\Pages\ListRecords;

class ListDiscussionPosts extends ListRecords
{
    protected static string $resource = DiscussionPostResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}

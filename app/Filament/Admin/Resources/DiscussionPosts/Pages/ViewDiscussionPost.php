<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\DiscussionPosts\Pages;

use App\Filament\Admin\Resources\DiscussionPosts\Actions\DiscussionPostModerationActions;
use App\Filament\Admin\Resources\DiscussionPosts\DiscussionPostResource;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Database\Eloquent\Model;

class ViewDiscussionPost extends ViewRecord
{
    protected static string $resource = DiscussionPostResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DiscussionPostModerationActions::hide(),
            DiscussionPostModerationActions::restore(),
            DiscussionPostModerationActions::viewPublic(),
        ];
    }

    protected function resolveRecord(int|string $key): Model
    {
        return parent::resolveRecord($key)->loadMissing([
            'user',
            'discussion.discussable',
            'hiddenBy',
            'reports.reporter',
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Users\RelationManagers;

use App\Filament\Admin\Resources\Activities\ActivityResource;
use App\Filament\Admin\Resources\Users\RelationManagers\Tables\UserRelatedActivitiesTable;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;

class ParticipatedActivitiesRelationManager extends RelationManager
{
    protected static string $relationship = 'participatedActivities';

    protected static ?string $relatedResource = ActivityResource::class;

    protected static ?string $title = 'Participated activities';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return UserRelatedActivitiesTable::configure($table);
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Users\RelationManagers;

use App\Filament\Admin\Resources\Events\EventResource;
use App\Filament\Admin\Resources\Users\RelationManagers\Tables\UserRelatedEventsTable;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;

class CreatedEventsRelationManager extends RelationManager
{
    protected static string $relationship = 'createdEvents';

    protected static ?string $relatedResource = EventResource::class;

    protected static ?string $title = 'Events';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return UserRelatedEventsTable::configure($table);
    }
}

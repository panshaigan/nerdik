<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Users\RelationManagers\Tables;

use App\Filament\Admin\Resources\Events\EventResource;
use App\Filament\Tables\Columns\IdColumn;
use App\Models\Event;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

final class UserRelatedEventsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                IdColumn::make(),
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('starts_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('ends_at')
                    ->dateTime()
                    ->sortable(),
            ])
            ->defaultSort('starts_at', 'desc')
            ->recordUrl(fn (Event $record): string => EventResource::getUrl('edit', ['record' => $record]))
            ->recordActions([
                EditAction::make()
                    ->url(fn (Event $record): string => EventResource::getUrl('edit', ['record' => $record])),
            ])
            ->toolbarActions([]);
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Users\RelationManagers\Tables;

use App\Filament\Admin\Resources\Activities\ActivityResource;
use App\Filament\Tables\Columns\IdColumn;
use App\Models\Activity;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

final class UserRelatedActivitiesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                IdColumn::make(),
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('hosting_mode')
                    ->badge()
                    ->formatStateUsing(fn (int $state): string => Activity::hostingModeLabel($state))
                    ->sortable(),
                TextColumn::make('starts_at')
                    ->dateTime()
                    ->sortable(),
            ])
            ->defaultSort('starts_at', 'desc')
            ->recordUrl(fn (Activity $record): string => ActivityResource::getUrl('edit', ['record' => $record]))
            ->recordActions([
                EditAction::make()
                    ->url(fn (Activity $record): string => ActivityResource::getUrl('edit', ['record' => $record])),
            ])
            ->toolbarActions([]);
    }
}

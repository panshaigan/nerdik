<?php

namespace App\Filament\Admin\Resources\Tags\Tables;

use App\Filament\Tables\Columns\BelongsToColumn;
use App\Filament\Tables\Columns\IdColumn;
use App\Filament\Tables\Filters\BelongsToFilter;
use App\Filament\Tables\Filters\CommonFilters;
use App\Models\Tag;
use App\Models\TagCategory;
use App\Models\TagTranslation;
use App\Support\Filament\FilamentRecordLabel;
use App\Support\Filament\FilamentSearch;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\SpatieMediaLibraryImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TagsTable
{
    public static function configure(Table $table): Table
    {
        return BelongsToColumn::withEagerLoads($table, [
            'tagCategory.translations',
            'translations',
            'creator',
            'updater',
            'deleter',
        ])
            ->columns([
                IdColumn::make(),
                TextInputColumn::make('label_en')
                    ->label('English')
                    ->state(fn (Tag $record): string => $record->translationLabel('en'))
                    ->updateStateUsing(function (Tag $record, mixed $state): string {
                        $record->syncTranslationLabel('en', is_string($state) ? $state : null);

                        return $record->translationLabel('en');
                    })
                    ->rules(['nullable', 'string', 'max:255'])
                    ->searchable(query: fn (Builder $query, string $search): Builder => FilamentSearch::whereTagHasTranslationLabel($query, $search, 'en')),
                TextInputColumn::make('label_pl')
                    ->label('Polish')
                    ->state(fn (Tag $record): string => $record->translationLabel('pl'))
                    ->updateStateUsing(function (Tag $record, mixed $state): string {
                        $record->syncTranslationLabel('pl', is_string($state) ? $state : null);

                        return $record->translationLabel('pl');
                    })
                    ->rules(['nullable', 'string', 'max:255'])
                    ->searchable(query: fn (Builder $query, string $search): Builder => FilamentSearch::whereTagHasTranslationLabel($query, $search, 'pl')),
                SelectColumn::make('tag_category_id')
                    ->label('Category')
                    ->options(fn (): array => TagCategory::query()
                        ->with('translations')
                        ->orderBy('key')
                        ->get()
                        ->mapWithKeys(fn (TagCategory $category): array => [
                            $category->getKey() => FilamentRecordLabel::for($category),
                        ])
                        ->all())
                    ->searchable(query: fn (Builder $query, string $search): Builder => FilamentSearch::whereHasRelationship($query, 'tagCategory', $search))
                    ->sortable(query: BelongsToColumn::relationshipSortQuery(['tagCategory.key'])),
                SpatieMediaLibraryImageColumn::make('images')
                    ->collection('images')
                    ->limit(3)
                    ->stacked(),
                TextColumn::make('popularity_score')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('deleted_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                BelongsToColumn::user('created_by'),
                BelongsToColumn::user('updated_by'),
                BelongsToColumn::user('deleted_by'),
            ])
            ->filters([
                BelongsToFilter::tagCategory(),
                SelectFilter::make('locale')
                    ->options(fn (): array => TagTranslation::query()
                        ->whereNotNull('locale')
                        ->distinct()
                        ->orderBy('locale')
                        ->pluck('locale', 'locale')
                        ->all())
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['value'] ?? null),
                        fn (Builder $builder): Builder => $builder->whereHas(
                            'translations',
                            fn (Builder $translationQuery): Builder => $translationQuery->where('locale', $data['value']),
                        ),
                    )),
                ...CommonFilters::auditUserFilters(),
                ...CommonFilters::auditTimestampFilters(),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}

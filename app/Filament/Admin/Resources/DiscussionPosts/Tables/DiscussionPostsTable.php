<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\DiscussionPosts\Tables;

use App\Filament\Admin\Resources\DiscussionPosts\Actions\DiscussionPostModerationActions;
use App\Filament\Admin\Resources\DiscussionPosts\Support\DiscussionPostSubjectLabel;
use App\Filament\Tables\Columns\IdColumn;
use App\Filament\Tables\Filters\BelongsToFilter;
use App\Filament\Tables\Filters\CommonFilters;
use App\Models\Discussion;
use App\Models\DiscussionPost;
use App\Support\Discussions\DiscussionSubject;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;

class DiscussionPostsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with(['user', 'discussion.discussable'])
                ->withCount('reports'))
            ->columns([
                IdColumn::make(),
                TextColumn::make('user.nickname')
                    ->label('Author')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('body')
                    ->label('Message')
                    ->formatStateUsing(fn (?string $state): string => Str::limit(trim(strip_tags((string) $state)), 80))
                    ->wrap()
                    ->searchable(),
                TextColumn::make('discussion_subject')
                    ->label('Discussion')
                    ->state(fn (DiscussionPost $record): string => DiscussionPostSubjectLabel::forPost($record))
                    ->description(fn (DiscussionPost $record): string => 'Discussion #'.$record->discussion_id)
                    ->wrap(),
                TextColumn::make('discussion.discussable_type')
                    ->label('Subject type')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => self::subjectTypeLabel($state))
                    ->sortable(),
                TextColumn::make('reports_count')
                    ->label('Reports')
                    ->sortable(),
                TextColumn::make('hidden_at')
                    ->label('Hidden at')
                    ->dateTime()
                    ->placeholder('—')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                BelongsToFilter::user('user_id'),
                SelectFilter::make('discussable_type')
                    ->label('Subject type')
                    ->options(self::subjectTypeOptions())
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        if (! filled($value)) {
                            return $query;
                        }

                        return $query->whereHas(
                            'discussion',
                            fn (Builder $discussionQuery): Builder => $discussionQuery
                                ->where('discussable_type', $value),
                        );
                    }),
                SelectFilter::make('discussion')
                    ->label('Discussion')
                    ->relationship('discussion', 'id')
                    ->getOptionLabelFromRecordUsing(
                        fn (Discussion $record): string => DiscussionPostSubjectLabel::forDiscussion($record),
                    )
                    ->searchable()
                    ->preload(),
                TernaryFilter::make('hidden_at')
                    ->label('Hidden')
                    ->nullable()
                    ->trueLabel('Hidden')
                    ->falseLabel('Visible')
                    ->placeholder('All'),
                Filter::make('has_reports')
                    ->label('Has reports')
                    ->query(fn (Builder $query): Builder => $query->whereHas('reports')),
                CommonFilters::dateRange('created_at'),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make(),
                DiscussionPostModerationActions::hide(),
                DiscussionPostModerationActions::restore(),
                DiscussionPostModerationActions::viewPublic(),
            ])
            ->toolbarActions([])
            ->defaultSort('created_at', 'desc');
    }

    /**
     * @return array<string, string>
     */
    private static function subjectTypeOptions(): array
    {
        $options = [];

        foreach (DiscussionSubject::supportedClasses() as $class) {
            $alias = Relation::getMorphAlias($class);
            if (! is_string($alias) || $alias === '') {
                /** @var Model $instance */
                $instance = new $class;
                $alias = $instance->getMorphClass();
            }

            $options[$alias] = self::subjectTypeLabel($alias);
        }

        return $options;
    }

    private static function subjectTypeLabel(?string $state): string
    {
        if ($state === null || $state === '') {
            return '—';
        }

        return str($state)->replace('_', ' ')->headline()->toString();
    }
}

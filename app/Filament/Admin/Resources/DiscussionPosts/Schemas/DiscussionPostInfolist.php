<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\DiscussionPosts\Schemas;

use App\Filament\Admin\Resources\DiscussionPosts\Support\DiscussionPostSubjectLabel;
use App\Models\DiscussionPost;
use App\Models\DiscussionReport;
use App\Support\RichText;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class DiscussionPostInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Details')
                    ->schema([
                        TextEntry::make('id')
                            ->label('ID'),
                        TextEntry::make('user.nickname')
                            ->label('Author'),
                        TextEntry::make('discussion_subject')
                            ->label('Discussion')
                            ->state(fn (DiscussionPost $record): string => DiscussionPostSubjectLabel::forPost($record)),
                        TextEntry::make('discussion.discussable_type')
                            ->label('Subject type')
                            ->badge()
                            ->formatStateUsing(fn (?string $state): string => filled($state)
                                ? str($state)->replace('_', ' ')->headline()->toString()
                                : '—'),
                        TextEntry::make('reply_to_id')
                            ->label('Reply to')
                            ->placeholder('—'),
                        TextEntry::make('created_at')
                            ->dateTime(),
                        TextEntry::make('edited_at')
                            ->dateTime()
                            ->placeholder('—'),
                        TextEntry::make('hidden_at')
                            ->dateTime()
                            ->placeholder('—'),
                        TextEntry::make('hiddenBy.nickname')
                            ->label('Hidden by')
                            ->placeholder('—'),
                        TextEntry::make('deleted_at')
                            ->dateTime()
                            ->placeholder('—'),
                    ])
                    ->columns(2),
                Section::make('Message')
                    ->schema([
                        TextEntry::make('body')
                            ->hiddenLabel()
                            ->html()
                            ->prose()
                            ->formatStateUsing(fn (?string $state): string => RichText::html($state)->toHtml())
                            ->columnSpanFull(),
                    ])
                    ->columnSpanFull(),
                Section::make('Reports')
                    ->schema([
                        RepeatableEntry::make('reports')
                            ->hiddenLabel()
                            ->state(fn (DiscussionPost $record): array => $record->reports
                                ->map(fn (DiscussionReport $report): array => [
                                    'reporter' => $report->reporter?->nickname ?? '—',
                                    'note' => $report->note,
                                    'created_at' => $report->created_at,
                                ])
                                ->all())
                            ->schema([
                                TextEntry::make('reporter')
                                    ->label('Reporter'),
                                TextEntry::make('note')
                                    ->placeholder('—'),
                                TextEntry::make('created_at')
                                    ->label('Reported at')
                                    ->dateTime(),
                            ])
                            ->columns(3)
                            ->columnSpanFull(),
                    ])
                    ->columnSpanFull()
                    ->visible(fn (DiscussionPost $record): bool => $record->reports->isNotEmpty()),
            ]);
    }
}

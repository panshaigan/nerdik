<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\DiscussionBlockedTerms\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class DiscussionBlockedTermForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('word')
                    ->label('Word')
                    ->required()
                    ->minLength(3)
                    ->maxLength(64)
                    ->unique(ignoreRecord: true)
                    ->dehydrateStateUsing(fn (?string $state): string => Str::lower(trim((string) $state)))
                    ->helperText('Whole words only, case-insensitive. Matched text is shown as c******d. “WTF” is never masked.'),
            ]);
    }
}

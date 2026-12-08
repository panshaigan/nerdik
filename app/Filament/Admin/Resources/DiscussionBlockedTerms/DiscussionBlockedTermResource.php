<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\DiscussionBlockedTerms;

use App\Filament\Admin\Enums\AdminNavigationGroup;
use App\Filament\Admin\Resources\DiscussionBlockedTerms\Pages\ManageDiscussionBlockedTerms;
use App\Filament\Admin\Resources\DiscussionBlockedTerms\Schemas\DiscussionBlockedTermForm;
use App\Filament\Admin\Resources\DiscussionBlockedTerms\Tables\DiscussionBlockedTermsTable;
use App\Filament\Admin\Resources\Resource;
use App\Models\DiscussionBlockedTerm;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class DiscussionBlockedTermResource extends Resource
{
    protected static ?string $model = DiscussionBlockedTerm::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEyeSlash;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Moderation;

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'word';

    protected static ?string $navigationLabel = 'Blocked words';

    protected static ?string $modelLabel = 'blocked word';

    protected static ?string $pluralModelLabel = 'blocked words';

    public static function form(Schema $schema): Schema
    {
        return DiscussionBlockedTermForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return DiscussionBlockedTermsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageDiscussionBlockedTerms::route('/'),
        ];
    }
}

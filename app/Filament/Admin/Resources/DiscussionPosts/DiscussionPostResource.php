<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\DiscussionPosts;

use App\Filament\Admin\Enums\AdminNavigationGroup;
use App\Filament\Admin\Resources\DiscussionPosts\Pages\ListDiscussionPosts;
use App\Filament\Admin\Resources\DiscussionPosts\Pages\ViewDiscussionPost;
use App\Filament\Admin\Resources\DiscussionPosts\Schemas\DiscussionPostInfolist;
use App\Filament\Admin\Resources\DiscussionPosts\Tables\DiscussionPostsTable;
use App\Filament\Admin\Resources\Resource;
use App\Models\DiscussionPost;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class DiscussionPostResource extends Resource
{
    protected static ?string $model = DiscussionPost::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleBottomCenterText;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Moderation;

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Discussion posts';

    protected static ?string $modelLabel = 'discussion post';

    protected static ?string $pluralModelLabel = 'discussion posts';

    public static function infolist(Schema $schema): Schema
    {
        return DiscussionPostInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return DiscussionPostsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDiscussionPosts::route('/'),
            'view' => ViewDiscussionPost::route('/{record}'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }
}

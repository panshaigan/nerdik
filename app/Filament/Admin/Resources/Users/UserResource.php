<?php

namespace App\Filament\Admin\Resources\Users;

use App\Filament\Admin\Enums\AdminNavigationGroup;
use App\Filament\Admin\Resources\Resource;
use App\Filament\Admin\Resources\Users\Pages\CreateUser;
use App\Filament\Admin\Resources\Users\Pages\EditUser;
use App\Filament\Admin\Resources\Users\Pages\ListUsers;
use App\Filament\Admin\Resources\Users\RelationManagers\CreatedEventsRelationManager;
use App\Filament\Admin\Resources\Users\RelationManagers\HostedActivitiesRelationManager;
use App\Filament\Admin\Resources\Users\RelationManagers\ParticipatedActivitiesRelationManager;
use App\Filament\Admin\Resources\Users\RelationManagers\SentEmailsRelationManager;
use App\Filament\Admin\Resources\Users\RelationManagers\WaitlistedActivitiesRelationManager;
use App\Filament\Admin\Resources\Users\Schemas\UserForm;
use App\Filament\Admin\Resources\Users\Tables\UsersTable;
use App\Models\User;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Users;

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return UserForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UsersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            HostedActivitiesRelationManager::class,
            ParticipatedActivitiesRelationManager::class,
            WaitlistedActivitiesRelationManager::class,
            CreatedEventsRelationManager::class,
            SentEmailsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }

    /**
     * Users index sorted by participated-activity count (highest first).
     */
    public static function getIndexUrlSortedByParticipatedDesc(): string
    {
        return static::getUrl('index', [
            'sort' => 'participated_activities_count:desc',
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Users\Actions;

use App\Models\User;
use App\Services\UserPlatformBlockService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

final class UserPlatformBlockActions
{
    public static function block(): Action
    {
        return Action::make('blockUser')
            ->label('Block')
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Block user')
            ->modalDescription('The user will be signed out and cannot log in until you unblock them.')
            ->schema([
                Textarea::make('reason')
                    ->label('Internal note (optional)')
                    ->rows(3),
            ])
            ->visible(fn (User $record): bool => self::canBlock($record))
            ->action(function (User $record, array $data, UserPlatformBlockService $platformBlock): void {
                $admin = Auth::user();
                if (! $admin instanceof User) {
                    return;
                }

                try {
                    $platformBlock->block(
                        $admin,
                        $record,
                        isset($data['reason']) ? (string) $data['reason'] : null,
                    );
                } catch (ValidationException $exception) {
                    Notification::make()
                        ->danger()
                        ->title((string) collect($exception->errors())->flatten()->first())
                        ->send();

                    return;
                }

                Notification::make()
                    ->success()
                    ->title('User blocked')
                    ->send();
            });
    }

    public static function unblock(): Action
    {
        return Action::make('unblockUser')
            ->label('Unblock')
            ->icon(Heroicon::OutlinedLockOpen)
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading('Unblock user')
            ->modalDescription('The user will be able to sign in again.')
            ->visible(fn (User $record): bool => $record->isBlocked())
            ->action(function (User $record, UserPlatformBlockService $platformBlock): void {
                $admin = Auth::user();
                if (! $admin instanceof User) {
                    return;
                }

                $platformBlock->unblock($admin, $record);

                Notification::make()
                    ->success()
                    ->title('User unblocked')
                    ->send();
            });
    }

    private static function canBlock(User $record): bool
    {
        $admin = Auth::user();
        if (! $admin instanceof User) {
            return false;
        }

        if ((int) $admin->id === (int) $record->id) {
            return false;
        }

        if ($record->is_admin || $record->isDeleted() || $record->isBlocked()) {
            return false;
        }

        return true;
    }
}

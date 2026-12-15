<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\DiscussionPosts\Actions;

use App\Models\DiscussionPost;
use App\Models\User;
use App\Services\Discussions\DiscussionPostService;
use App\Support\Discussions\DiscussionSubjectUrl;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

final class DiscussionPostModerationActions
{
    public static function hide(): Action
    {
        return Action::make('hide')
            ->label('Hide')
            ->icon(Heroicon::OutlinedEyeSlash)
            ->color('warning')
            ->requiresConfirmation()
            ->visible(fn (DiscussionPost $record): bool => $record->hidden_at === null)
            ->action(function (DiscussionPost $record): void {
                $admin = auth()->user();
                abort_unless($admin instanceof User, 403);

                app(DiscussionPostService::class)->hide($record, $admin);

                Notification::make()
                    ->title('Message hidden')
                    ->success()
                    ->send();
            });
    }

    public static function restore(): Action
    {
        return Action::make('restore')
            ->label('Restore')
            ->icon(Heroicon::OutlinedEye)
            ->color('success')
            ->requiresConfirmation()
            ->visible(fn (DiscussionPost $record): bool => $record->hidden_at !== null)
            ->action(function (DiscussionPost $record): void {
                $admin = auth()->user();
                abort_unless($admin instanceof User, 403);

                app(DiscussionPostService::class)->restore($record, $admin);

                Notification::make()
                    ->title('Message restored')
                    ->success()
                    ->send();
            });
    }

    public static function viewPublic(): Action
    {
        return Action::make('viewPublic')
            ->label('View public')
            ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
            ->url(fn (DiscussionPost $record): string => DiscussionSubjectUrl::forPost($record), shouldOpenInNewTab: true);
    }
}

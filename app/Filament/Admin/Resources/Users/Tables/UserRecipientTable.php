<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Users\Tables;

use App\Filament\Admin\Resources\Users\Actions\UserPlatformBlockActions;
use App\Filament\Admin\Support\AdminCustomEmailForm;
use App\Filament\Tables\Columns\IdColumn;
use App\Filament\Tables\Filters\BelongsToFilter;
use App\Filament\Tables\Filters\CommonFilters;
use App\Models\User;
use App\Services\AdminEmail\AdminCustomEmailService;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use STS\FilamentImpersonate\Actions\Impersonate;

final class UserRecipientTable
{
    /**
     * @return list<Column>
     */
    public static function columns(bool $withActivityAndEventCounts = false): array
    {
        return [
            IdColumn::make(),
            TextColumn::make('name')
                ->searchable(),
            TextColumn::make('nickname')
                ->searchable(),
            TextColumn::make('email')
                ->label('Email address')
                ->searchable(),
            TextColumn::make('sent_emails_count')
                ->counts('sentEmails')
                ->label('Sent emails')
                ->sortable(),
            ...($withActivityAndEventCounts ? self::activityAndEventCountColumns() : []),
            TextColumn::make('organization.name')
                ->searchable(),
            IconColumn::make('is_admin')
                ->boolean(),
            IconColumn::make('is_event_organizer')
                ->boolean(),
            IconColumn::make('blocked_at')
                ->label('Blocked')
                ->boolean()
                ->getStateUsing(fn (User $record): bool => $record->isBlocked()),
            TextColumn::make('blocked_at')
                ->label('Blocked at')
                ->dateTime()
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('email_verified_at')
                ->dateTime()
                ->sortable(),
            TextColumn::make('created_at')
                ->dateTime()
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('updated_at')
                ->dateTime()
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),
        ];
    }

    /**
     * @return list<Column>
     */
    public static function activityAndEventCountColumns(): array
    {
        return [
            TextColumn::make('hosted_activities_count')
                ->counts('hostedActivities')
                ->label('Hosted')
                ->sortable(),
            TextColumn::make('participated_activities_count')
                ->counts('participatedActivities')
                ->label('Participated')
                ->sortable(),
            TextColumn::make('waitlisted_activities_count')
                ->counts('waitlistedActivities')
                ->label('Waitlisted')
                ->sortable(),
            TextColumn::make('created_events_count')
                ->counts('createdEvents')
                ->label('Events')
                ->sortable(),
        ];
    }

    public static function configureForUserResource(Table $table): Table
    {
        return $table
            ->columns(self::columns(withActivityAndEventCounts: true))
            ->defaultSort('id', direction: 'desc')
            ->filters([
                TernaryFilter::make('is_event_organizer'),
                TernaryFilter::make('is_admin'),
                TernaryFilter::make('blocked_at')
                    ->label('Blocked')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('blocked_at'),
                        false: fn (Builder $query): Builder => $query->whereNull('blocked_at'),
                        blank: fn (Builder $query): Builder => $query,
                    ),
                BelongsToFilter::make('organization_id', 'organization'),
                ...CommonFilters::auditTimestampFilters(includeDeletedAt: false),
            ])
            ->recordActions([
                Impersonate::make()
                    ->redirectTo(route('dashboard'))
                    ->visible(fn (User $record): bool => $record->canBeImpersonated()),
                UserPlatformBlockActions::block(),
                UserPlatformBlockActions::unblock(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    self::sendCustomEmailBulkAction(),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function sendCustomEmailBulkAction(): BulkAction
    {
        return BulkAction::make('sendCustomEmail')
            ->label(__('admin_custom_email.actions.send'))
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->schema(AdminCustomEmailForm::components())
            ->requiresConfirmation()
            ->modalHeading(__('admin_custom_email.confirm.send_heading'))
            ->action(function (Collection $records, array $data, AdminCustomEmailService $adminEmail): void {
                $admin = Auth::user();

                if (! $admin instanceof User) {
                    return;
                }

                try {
                    $result = $adminEmail->dispatchToRecipients(
                        $admin,
                        (string) ($data['subject'] ?? ''),
                        (string) ($data['bodyHtml'] ?? ''),
                        $records->modelKeys(),
                        (bool) ($data['sendAsNotification'] ?? false),
                        (string) ($data['notificationUrl'] ?? ''),
                    );
                } catch (ValidationException $exception) {
                    Notification::make()
                        ->danger()
                        ->title((string) collect($exception->errors())->flatten()->first())
                        ->send();

                    return;
                }

                $asNotification = (bool) ($data['sendAsNotification'] ?? false);

                Notification::make()
                    ->success()
                    ->title($asNotification
                        ? __('admin_custom_email.notifications.sent_title_notifications')
                        : __('admin_custom_email.notifications.sent_title'))
                    ->body(__('admin_custom_email.notifications.sent_summary', [
                        'queued' => $result->queued,
                        'skipped' => $result->skippedIneligible,
                        'over_limit' => $result->skippedOverLimit,
                    ]))
                    ->send();
            });
    }

    public static function configureForEmailRecipients(Table $table): Table
    {
        return $table
            ->columns(self::columns())
            ->defaultSort('name')
            ->filters([
                Filter::make('verified_only')
                    ->label(__('admin_custom_email.filters.verified_only'))
                    ->query(fn (Builder $query): Builder => $query->whereNotNull('email_verified_at'))
                    ->toggle(),
                Filter::make('exclude_admins')
                    ->label(__('admin_custom_email.filters.exclude_admins'))
                    ->query(fn (Builder $query): Builder => $query->where('is_admin', false))
                    ->toggle(),
                BelongsToFilter::make('organization_id', 'organization'),
            ])
            ->selectCurrentPageOnly(false)
            ->selectable()
            ->checkIfRecordIsSelectableUsing(
                fn ($record): bool => app(AdminCustomEmailService::class)->isEligibleRecipient($record),
            );
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\Enums\AdminNavigationGroup;
use App\Filament\Admin\Resources\Activities\ActivityResource;
use App\Filament\Admin\Resources\Events\EventResource;
use App\Filament\Admin\Resources\Users\Actions\UserPlatformBlockActions;
use App\Filament\Admin\Resources\Users\UserResource;
use App\Filament\Tables\Columns\IdColumn;
use App\Models\Activity;
use App\Models\DiscussionPost;
use App\Models\DiscussionReport;
use App\Models\Event;
use App\Models\User;
use App\Services\ContentModerationService;
use App\Services\Discussions\DiscussionPostService;
use App\Support\Discussions\DiscussionSubjectUrl;
use App\Support\RichText;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Resources\Concerns\HasTabs;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use UnitEnum;

class ModerateContent extends Page implements HasTable
{
    use HasTabs;
    use InteractsWithTable {
        makeTable as makeBaseTable;
    }

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldExclamation;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Moderation;

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Content moderation';

    protected static ?string $title = 'Content moderation';

    protected string $view = 'filament-panels::pages.page';

    #[Url(as: 'tab')]
    public ?string $activeTab = null;

    public function mount(): void
    {
        $this->mountCanAuthorizeAccess();
        $this->loadDefaultActiveTab();
    }

    public function updatedActiveTab(): void
    {
        $this->resetPage();

        $this->cachedDefaultTableColumnState = null;

        $this->applyTableColumnManager();

        $this->resetTable();
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->is_admin;
    }

    public function getTabs(): array
    {
        return [
            'profiles' => Tab::make('Profiles'),
            'activities' => Tab::make('Activities'),
            'events' => Tab::make('Events'),
            'discussions' => Tab::make('Reported posts'),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->getTabsContentComponent(),
                EmbeddedTable::make(),
            ]);
    }

    public function table(Table $table): Table
    {
        return match ($this->resolveModerationTab()) {
            'activities' => $this->configureActivitiesTable($table),
            'events' => $this->configureEventsTable($table),
            'discussions' => $this->configureDiscussionsTable($table),
            default => $this->configureProfilesTable($table),
        };
    }

    protected function makeTable(): Table
    {
        return $this->makeBaseTable()
            ->query(fn (): Builder => $this->getTableQuery());
    }

    protected function getTableQuery(): Builder
    {
        $moderation = app(ContentModerationService::class);

        return match ($this->resolveModerationTab()) {
            'activities' => $moderation->constrainActivitiesWithChosenImage(
                Activity::query()
                    ->with(Activity::listingCardEagerLoad())
                    ->whereNull('deleted_at'),
            ),
            'events' => $moderation->constrainEventsWithChosenImage(
                Event::query()
                    ->with(['listingMedia', 'galleryMedia', 'creator', 'media'])
                    ->whereNull('deleted_at'),
            ),
            'discussions' => DiscussionPost::query()
                ->with(['user', 'discussion.discussable', 'reports.reporter'])
                ->withCount('reports')
                ->where(function (Builder $query): void {
                    $query->whereNotNull('hidden_at')
                        ->orWhereHas('reports');
                }),
            default => $moderation->constrainUsersWithChosenImage(
                User::query()
                    ->with('profile')
                    ->where('is_deleted', false),
            ),
        };
    }

    protected function resolveModerationTab(): string
    {
        $tab = $this->activeTab ?? array_key_first($this->getCachedTabs());

        return is_string($tab) && $tab !== '' ? $tab : 'profiles';
    }

    private function configureProfilesTable(Table $table): Table
    {
        $moderation = app(ContentModerationService::class);

        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                IdColumn::make(),
                ImageColumn::make('preview_image')
                    ->label('Image')
                    ->state(fn (User $record): ?string => $moderation->profilePreviewImageUrl($record))
                    ->square()
                    ->imageHeight(48),
                TextColumn::make('nickname')
                    ->label('Nickname')
                    ->searchable(),
                TextColumn::make('name')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable(),
            ])
            ->recordActions([
                $this->removeProfilePictureAction(),
                $this->replaceProfilePlaceholderAction(),
                $this->editProfileTextAction(),
                UserPlatformBlockActions::block(),
                UserPlatformBlockActions::unblock(),
                EditAction::make()
                    ->url(fn (User $record): string => UserResource::getUrl('edit', ['record' => $record])),
            ]);
    }

    private function configureActivitiesTable(Table $table): Table
    {
        $moderation = app(ContentModerationService::class);

        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                IdColumn::make(),
                ImageColumn::make('preview_image')
                    ->label('Image')
                    ->state(fn (Activity $record): ?string => $moderation->activityPreviewImageUrl($record))
                    ->square()
                    ->imageHeight(48),
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('description')
                    ->limit(80)
                    ->searchable(),
                TextColumn::make('creator.nickname')
                    ->label('Author')
                    ->searchable(),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable(),
            ])
            ->recordActions([
                $this->removeActivityPictureAction(),
                $this->replaceActivityPlaceholderAction(),
                $this->editActivityTextAction(),
                Action::make('viewPublic')
                    ->label('View public')
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->url(fn (Activity $record): string => route('activities.show', $record), shouldOpenInNewTab: true),
                EditAction::make()
                    ->url(fn (Activity $record): string => ActivityResource::getUrl('edit', ['record' => $record])),
            ]);
    }

    private function configureEventsTable(Table $table): Table
    {
        $moderation = app(ContentModerationService::class);

        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                IdColumn::make(),
                ImageColumn::make('preview_image')
                    ->label('Image')
                    ->state(fn (Event $record): ?string => $moderation->eventPreviewImageUrl($record))
                    ->square()
                    ->imageHeight(48),
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('description')
                    ->limit(80)
                    ->searchable(),
                TextColumn::make('creator.nickname')
                    ->label('Author')
                    ->searchable(),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable(),
            ])
            ->recordActions([
                $this->removeEventPictureAction(),
                $this->replaceEventPlaceholderAction(),
                $this->editEventTextAction(),
                Action::make('viewPublic')
                    ->label('View public')
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->url(fn (Event $record): string => route('events.show', $record), shouldOpenInNewTab: true),
                EditAction::make()
                    ->url(fn (Event $record): string => EventResource::getUrl('edit', ['record' => $record])),
            ]);
    }

    private function removeProfilePictureAction(): Action
    {
        return Action::make('removePicture')
            ->label('Remove picture')
            ->icon(Heroicon::OutlinedPhoto)
            ->color('danger')
            ->requiresConfirmation()
            ->visible(fn (User $record): bool => app(ContentModerationService::class)->hasUserChosenProfileImage($record))
            ->action(function (User $record): void {
                app(ContentModerationService::class)->removeProfilePicture($record);

                Notification::make()
                    ->title('Profile picture removed')
                    ->success()
                    ->send();
            });
    }

    private function removeActivityPictureAction(): Action
    {
        return Action::make('removePicture')
            ->label('Remove picture')
            ->icon(Heroicon::OutlinedPhoto)
            ->color('danger')
            ->requiresConfirmation()
            ->visible(fn (Activity $record): bool => app(ContentModerationService::class)->hasUserChosenActivityImage($record))
            ->action(function (Activity $record): void {
                app(ContentModerationService::class)->removeActivityPicture($record);

                Notification::make()
                    ->title('Activity picture removed')
                    ->success()
                    ->send();
            });
    }

    private function removeEventPictureAction(): Action
    {
        return Action::make('removePicture')
            ->label('Remove picture')
            ->icon(Heroicon::OutlinedPhoto)
            ->color('danger')
            ->requiresConfirmation()
            ->visible(fn (Event $record): bool => app(ContentModerationService::class)->hasUserChosenEventImage($record))
            ->action(function (Event $record): void {
                app(ContentModerationService::class)->removeEventPicture($record);

                Notification::make()
                    ->title('Event picture removed')
                    ->success()
                    ->send();
            });
    }

    private function replaceProfilePlaceholderAction(): Action
    {
        return Action::make('replacePlaceholder')
            ->label('Replace with placeholder')
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('warning')
            ->requiresConfirmation()
            ->action(function (User $record): void {
                app(ContentModerationService::class)->applyPlaceholderToProfile($record);

                Notification::make()
                    ->title('Nickname replaced')
                    ->success()
                    ->send();
            });
    }

    private function replaceActivityPlaceholderAction(): Action
    {
        return Action::make('replacePlaceholder')
            ->label('Replace with placeholder')
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('warning')
            ->requiresConfirmation()
            ->action(function (Activity $record): void {
                app(ContentModerationService::class)->applyPlaceholderToActivity($record);

                Notification::make()
                    ->title('Activity text replaced')
                    ->success()
                    ->send();
            });
    }

    private function replaceEventPlaceholderAction(): Action
    {
        return Action::make('replacePlaceholder')
            ->label('Replace with placeholder')
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('warning')
            ->requiresConfirmation()
            ->action(function (Event $record): void {
                app(ContentModerationService::class)->applyPlaceholderToEvent($record);

                Notification::make()
                    ->title('Event text replaced')
                    ->success()
                    ->send();
            });
    }

    private function editProfileTextAction(): Action
    {
        return Action::make('editText')
            ->label('Edit text')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->schema([
                TextInput::make('nickname')
                    ->required()
                    ->maxLength(255),
            ])
            ->fillForm(fn (User $record): array => [
                'nickname' => $record->nickname,
            ])
            ->action(function (User $record, array $data): void {
                app(ContentModerationService::class)->updateProfileNickname($record, (string) $data['nickname']);

                Notification::make()
                    ->title('Nickname updated')
                    ->success()
                    ->send();
            });
    }

    private function editActivityTextAction(): Action
    {
        return Action::make('editText')
            ->label('Edit text')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->schema([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),
                Textarea::make('description')
                    ->rows(4),
            ])
            ->fillForm(fn (Activity $record): array => [
                'name' => $record->name,
                'description' => $record->description,
            ])
            ->action(function (Activity $record, array $data): void {
                app(ContentModerationService::class)->updateActivityText(
                    $record,
                    (string) $data['name'],
                    isset($data['description']) ? (string) $data['description'] : null,
                );

                Notification::make()
                    ->title('Activity text updated')
                    ->success()
                    ->send();
            });
    }

    private function configureDiscussionsTable(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                IdColumn::make(),
                TextColumn::make('user.nickname')
                    ->label('Author')
                    ->searchable(),
                TextColumn::make('body')
                    ->label('Message')
                    ->formatStateUsing(fn (?string $state): string => Str::limit(trim(strip_tags((string) $state)), 80))
                    ->wrap(),
                TextColumn::make('discussion.discussable_type')
                    ->label('Subject type'),
                TextColumn::make('reports_count')
                    ->label('Reports')
                    ->sortable(),
                TextColumn::make('hidden_at')
                    ->dateTime()
                    ->label('Hidden at')
                    ->placeholder('—'),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable(),
            ])
            ->recordUrl(null)
            ->recordAction('view')
            ->recordActions([
                Action::make('view')
                    ->label('View')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('gray')
                    ->modalHeading(fn (DiscussionPost $record): string => 'Reported post #'.$record->getKey())
                    ->modalSubmitAction(false)
                    ->schema($this->reportedPostViewSchema()),
                Action::make('hide')
                    ->label('Hide')
                    ->icon(Heroicon::OutlinedEyeSlash)
                    ->visible(fn (DiscussionPost $record): bool => $record->hidden_at === null)
                    ->action(function (DiscussionPost $record): void {
                        $admin = auth()->user();
                        abort_unless($admin instanceof User, 403);

                        app(DiscussionPostService::class)->hide($record, $admin);

                        Notification::make()
                            ->title('Message hidden')
                            ->success()
                            ->send();
                    }),
                Action::make('restore')
                    ->label('Restore')
                    ->icon(Heroicon::OutlinedEye)
                    ->visible(fn (DiscussionPost $record): bool => $record->hidden_at !== null)
                    ->action(function (DiscussionPost $record): void {
                        $admin = auth()->user();
                        abort_unless($admin instanceof User, 403);

                        app(DiscussionPostService::class)->restore($record, $admin);

                        Notification::make()
                            ->title('Message restored')
                            ->success()
                            ->send();
                    }),
                Action::make('viewPublic')
                    ->label('View public')
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->url(fn (DiscussionPost $record): string => DiscussionSubjectUrl::forPost($record), shouldOpenInNewTab: true),
            ]);
    }

    /**
     * @return array<int, TextEntry|RepeatableEntry>
     */
    private function reportedPostViewSchema(): array
    {
        return [
            TextEntry::make('user.nickname')
                ->label('Author'),
            TextEntry::make('subject')
                ->label('Subject')
                ->state(function (DiscussionPost $record): string {
                    $subject = $record->discussion?->discussable;
                    if (! $subject instanceof Model) {
                        return '—';
                    }

                    $type = class_basename($subject);
                    $name = $subject->getAttribute('name');

                    return is_string($name) && $name !== ''
                        ? "{$type}: {$name}"
                        : $type;
                }),
            TextEntry::make('body')
                ->label('Message')
                ->html()
                ->prose()
                ->formatStateUsing(fn (?string $state): string => RichText::html($state)->toHtml())
                ->columnSpanFull(),
            RepeatableEntry::make('reports')
                ->label('Reports')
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
                ->columnSpanFull(),
            TextEntry::make('hidden_at')
                ->dateTime()
                ->placeholder('—'),
        ];
    }

    private function editEventTextAction(): Action
    {
        return Action::make('editText')
            ->label('Edit text')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->schema([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),
                Textarea::make('description')
                    ->rows(4),
            ])
            ->fillForm(fn (Event $record): array => [
                'name' => $record->name,
                'description' => $record->description,
            ])
            ->action(function (Event $record, array $data): void {
                app(ContentModerationService::class)->updateEventText(
                    $record,
                    (string) $data['name'],
                    isset($data['description']) ? (string) $data['description'] : null,
                );

                Notification::make()
                    ->title('Event text updated')
                    ->success()
                    ->send();
            });
    }
}

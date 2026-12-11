<?php

namespace App\Filament\Admin\Resources\Activities\Schemas;

use App\Enums\ParticipationMode;
use App\Filament\Forms\Components\BelongsToSelect;
use App\Models\Activity;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class ActivityForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required(),
                BelongsToSelect::activityType('activity_type_id'),
                BelongsToSelect::make('activity_series_id', 'activitySeries'),
                BelongsToSelect::make('organization_id', 'organization'),
                Select::make('hosting_mode')
                    ->options(Activity::hostingModeOptions())
                    ->required()
                    ->default(Activity::HOSTING_MODE_DRAFT),
                BelongsToSelect::place(),
                TextInput::make('min_participants')
                    ->numeric()
                    ->nullable()
                    ->minValue(1),
                TextInput::make('max_participants')
                    ->numeric()
                    ->nullable()
                    ->minValue(1),
                TextInput::make('minimum_age')
                    ->numeric()
                    ->nullable()
                    ->minValue(1)
                    ->maxValue(18),
                TextInput::make('maximum_age')
                    ->numeric()
                    ->nullable()
                    ->minValue(1)
                    ->maxValue(18),
                TextInput::make('cancellation_deadline_in_hours')
                    ->numeric(),
                TextInput::make('lottery_draw_in_hours')
                    ->numeric(),
                TextInput::make('duration_in_minutes')
                    ->numeric(),
                Toggle::make('allows_observers')
                    ->required(),
                Toggle::make('collect_familiarity')
                    ->label('Collect familiarity')
                    ->helperText('Ask joiners how familiar they are with the activity type, games, mechanics, and settings. Informative only — does not block signup.'),
                TextInput::make('external_form_url')
                    ->label('External signup form URL')
                    ->maxLength(2048)
                    ->helperText('HTTPS Microsoft Forms or Google Forms link shown after join.'),
                Toggle::make('is_host_passive')
                    ->required(),
                Select::make('participation_mode')
                    ->options(ParticipationMode::class)
                    ->required(),
                TextInput::make('price')
                    ->numeric()
                    ->prefix('$'),
                TextInput::make('logo_path'),
                TextInput::make('slug')
                    ->required(),
                Textarea::make('description')
                    ->rows(9)
                    ->columnSpanFull(),
                Textarea::make('cancel_reason')
                    ->columnSpanFull(),
                DateTimePicker::make('starts_at'),
                DateTimePicker::make('ends_at'),
                BelongsToSelect::event('cancelled_with_event_id', 'cancelledWithEvent'),
                DateTimePicker::make('cancelled_at'),
                BelongsToSelect::user('cancelled_by', 'canceller'),
                BelongsToSelect::user('created_by'),
                BelongsToSelect::user('updated_by'),
                BelongsToSelect::user('deleted_by'),
                TextInput::make('search_vector'),
            ]);
    }
}

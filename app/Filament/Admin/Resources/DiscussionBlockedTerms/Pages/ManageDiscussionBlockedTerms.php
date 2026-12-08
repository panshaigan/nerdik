<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\DiscussionBlockedTerms\Pages;

use App\Filament\Admin\Resources\DiscussionBlockedTerms\DiscussionBlockedTermResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageDiscussionBlockedTerms extends ManageRecords
{
    protected static string $resource = DiscussionBlockedTermResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}

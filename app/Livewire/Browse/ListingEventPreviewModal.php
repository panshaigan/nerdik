<?php

declare(strict_types=1);

namespace App\Livewire\Browse;

use App\Livewire\Concerns\WithEventPreviewModal;
use App\Support\Ui\BrowseListingCardPresenter;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Listing event preview sheet for browse/dashboard/series pages.
 * Isolated so opening a preview does not re-render the listing grid.
 */
class ListingEventPreviewModal extends Component
{
    use WithEventPreviewModal;

    #[On('open-listing-event-preview')]
    public function handleOpenListingEventPreview(int $eventId): void
    {
        $this->openEventPreview($eventId);
    }

    public function render(BrowseListingCardPresenter $listingCardPresenter): View
    {
        return view(
            'livewire.browse.listing-event-preview-modal',
            $this->resolveEventPreviewViewData($listingCardPresenter),
        );
    }
}

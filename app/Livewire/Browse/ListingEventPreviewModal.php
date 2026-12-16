<?php

declare(strict_types=1);

namespace App\Livewire\Browse;

use App\Livewire\Concerns\WithEventPreviewModal;
use App\Support\Ui\BrowseListingCardPresenter;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Defer;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Listing event preview sheet for browse/dashboard/series pages.
 * Isolated so opening a preview does not re-render the listing grid.
 * Deferred after first paint; #[On] registers once the deferred mount finishes.
 * Nested player-proposal form mounts with this shell so its listeners are available after load.
 * Event-show activity preview stays eager because plan slots can paint before a deferred listener.
 */
#[Defer]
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

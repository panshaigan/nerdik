<?php

declare(strict_types=1);

namespace App\Livewire\Browse;

use App\Domain\ActivityBadges\ActivityBadgeGroupBuilder;
use App\Livewire\Concerns\WithActivityPreviewModal;
use App\Services\ActivityParticipationViewService;
use App\Services\EventActivitySignupService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Defer;
use Livewire\Attributes\On;
use Livewire\Component;
use Mary\Traits\Toast;

/**
 * Listing activity preview sheet for browse/dashboard/series pages.
 * Isolated so opening a preview does not re-render the listing grid.
 * Deferred after first paint; #[On] registers once the deferred mount finishes.
 */
#[Defer]
class ListingActivityPreviewModal extends Component
{
    use Toast;
    use WithActivityPreviewModal;

    #[On('open-listing-activity-preview')]
    public function handleOpenListingActivityPreview(int $activityId): void
    {
        $this->openActivityPreview($activityId);
    }

    public function render(
        ActivityParticipationViewService $participationView,
        ActivityBadgeGroupBuilder $badgeGroupBuilder,
        EventActivitySignupService $signupService,
    ): View {
        return view(
            'livewire.browse.listing-activity-preview-modal',
            $this->resolveActivityPreviewViewData(
                $participationView,
                $badgeGroupBuilder,
                $signupService,
            ),
        );
    }

    protected function useListingCardLocationInActivityPreview(): bool
    {
        return true;
    }
}

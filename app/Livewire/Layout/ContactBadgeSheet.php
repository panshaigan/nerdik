<?php

declare(strict_types=1);

namespace App\Livewire\Layout;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Single page-level host for user/organization contact sheets opened from listing cards.
 * Keeps per-card Livewire badge-contact instances off browse/dashboard grids.
 */
class ContactBadgeSheet extends Component
{
    public bool $userModalOpen = false;

    public bool $organizationModalOpen = false;

    #[Locked]
    public ?int $userId = null;

    #[Locked]
    public ?int $contextActivityId = null;

    #[Locked]
    public ?int $contextOrganizationId = null;

    #[Locked]
    public ?int $organizationId = null;

    #[On('open-user-contact-sheet')]
    public function openUserContact(
        int $userId,
        ?int $contextActivityId = null,
        ?int $contextOrganizationId = null,
    ): void {
        User::query()
            ->whereKey($userId)
            ->where('is_deleted', false)
            ->firstOrFail();

        $this->closeOrganizationModal();

        $this->userId = $userId;
        $this->contextActivityId = $contextActivityId;
        $this->contextOrganizationId = $contextOrganizationId;
        $this->userModalOpen = true;
    }

    #[On('open-organization-contact-sheet')]
    public function openOrganizationContact(int $organizationId): void
    {
        Organization::query()->whereKey($organizationId)->firstOrFail();

        $this->closeUserModal();

        $this->organizationId = $organizationId;
        $this->organizationModalOpen = true;
    }

    public function updatedUserModalOpen(bool $value): void
    {
        if (! $value) {
            $this->closeUserModal();
        }
    }

    public function updatedOrganizationModalOpen(bool $value): void
    {
        if (! $value) {
            $this->closeOrganizationModal();
        }
    }

    public function render(): View
    {
        $previewUser = $this->userId !== null
            ? User::query()->with('organization')->whereKey($this->userId)->first()
            : null;

        return view('livewire.layout.contact-badge-sheet', [
            'previewUser' => $previewUser,
        ]);
    }

    private function closeUserModal(): void
    {
        $this->userModalOpen = false;
        $this->userId = null;
        $this->contextActivityId = null;
        $this->contextOrganizationId = null;
    }

    private function closeOrganizationModal(): void
    {
        $this->organizationModalOpen = false;
        $this->organizationId = null;
    }
}

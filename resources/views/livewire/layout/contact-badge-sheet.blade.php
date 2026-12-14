<div data-ui="contact-badge-sheet">
    @if ($userModalOpen && $userId !== null)
        @teleport('body')
            <x-modal
                wire:model="userModalOpen"
                :title="$previewUser?->displayName() ?? __('ui.common.user')"
                box-class="overflow-x-hidden ui-modal-surface ui-overlay-shell ui-overlay-sheet"
                class="backdrop-blur modal-bottom md:modal-end"
                separator
                data-ui="overlay-sheet"
            >
                @if ($previewUser?->organization !== null)
                    <x-slot:title-addon>
                        <livewire:activities.organization-badge-contact
                            :organization="$previewUser->organization"
                            size="sm"
                            name-class="truncate text-xs font-medium text-base-content/80"
                            container-class="inline-flex max-w-full min-w-0"
                            :key="'contact-badge-sheet-user-modal-org-'.$previewUser->organization->id.'-'.$previewUser->id"
                        />
                    </x-slot:title-addon>
                @endif
                <livewire:activities.user-contact-popover
                    :target-user-id="$userId"
                    :context-activity-id="$contextActivityId"
                    :context-organization-id="$contextOrganizationId"
                    :key="'contact-badge-sheet-user-popover-'.$userId.'-'.($contextActivityId ?? '0').'-'.($contextOrganizationId ?? '0')"
                />
            </x-modal>
        @endteleport
    @endif

    @if ($organizationModalOpen && $organizationId !== null)
        @teleport('body')
            <x-modal
                wire:model="organizationModalOpen"
                :title="__('ui.common.organization')"
                box-class="overflow-x-hidden ui-modal-surface ui-overlay-shell ui-overlay-sheet"
                class="backdrop-blur modal-bottom md:modal-end"
                separator
                data-ui="overlay-sheet"
            >
                <livewire:activities.organization-contact-popover
                    :target-organization-id="$organizationId"
                    :key="'contact-badge-sheet-organization-popover-'.$organizationId"
                />
            </x-modal>
        @endteleport
    @endif
</div>

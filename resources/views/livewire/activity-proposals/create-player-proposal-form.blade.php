<div data-ui="player-proposal-form-host">
    @auth
        <x-modal
            wire:model="modalOpen"
            :title="__('ui.player_proposals.modal_title')"
            box-class="overflow-x-hidden ui-modal-surface ui-overlay-shell ui-overlay-sheet !max-w-lg w-full"
            class="backdrop-blur modal-bottom md:modal-end"
            separator
            data-ui="overlay-sheet player-proposal-modal"
        >
            <form
                wire:submit.prevent="save"
                id="player-proposal-form"
                wire:key="player-proposal-form-body-{{ $pickerBootKey }}"
                class="min-h-0 space-y-4 pt-2"
                data-ui="player-proposal-form"
            >
                <p class="text-sm text-base-content/75">
                    {{ __('ui.player_proposals.modal_description') }}
                </p>

                <x-activity.category-tags-picker
                    :config="$activityTagPickerConfig"
                    :category-order="[\App\Models\TagCategory::KEY_GAME]"
                    item-class="min-w-0 basis-full"
                    icon="o-puzzle-piece"
                />
            </form>

            <x-slot:actions>
                <x-button type="button" class="btn-ghost" wire:click="closeModal">
                    {{ __('ui.common.cancel') }}
                </x-button>
                <x-button
                    class="btn-primary"
                    type="submit"
                    form="player-proposal-form"
                    wire:loading.attr="disabled"
                    wire:target="save"
                    spinner="save"
                >
                    <span wire:loading.remove wire:target="save">{{ __('ui.player_proposals.submit') }}</span>
                    <span wire:loading wire:target="save">{{ __('ui.common.saving') }}</span>
                </x-button>
            </x-slot:actions>
        </x-modal>
    @endauth
</div>
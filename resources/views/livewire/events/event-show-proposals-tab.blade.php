<div data-ui="event-show-proposals-tab-livewire">
    @include('livewire.events.partials.show-proposals-tab')

    @php
        $datetimeMinuteStepSeconds = max(1, (int) config('ui-datetime.minute_step', 5)) * 60;
        $eventStartBound = isset($eventDatetimeBounds['starts_at']) ? str_replace('T', ' ', (string) $eventDatetimeBounds['starts_at']) : '';
        $eventEndBound = isset($eventDatetimeBounds['ends_at']) ? str_replace('T', ' ', (string) $eventDatetimeBounds['ends_at']) : '';
    @endphp

    <x-modal
        wire:model="acceptCreateSlotModalOpen"
        :title="__('ui.events.accept_proposal_create_slot_modal_title')"
        box-class="overflow-x-hidden ui-modal-surface ui-overlay-shell ui-overlay-sheet !max-w-lg w-full"
        class="backdrop-blur modal-bottom md:modal-end"
        separator
        data-ui="overlay-sheet event-show-proposal-accept-create-slot-modal"
    >
        <form
            wire:submit.prevent="saveAcceptCreateSlot"
            id="event-proposal-accept-create-slot-form"
            class="min-h-0 space-y-4 pt-3 pb-2"
            data-ui="event-proposal-accept-create-slot-form"
            novalidate
        >
            <x-input
                wire:model="acceptCreateSlotName"
                :label="__('ui.events.accept_proposal_create_slot_name')"
                type="text"
                required
                inline
            />
            @error('acceptCreateSlot.slot_name')
                <div class="text-error text-sm">{{ $message }}</div>
            @enderror

            <x-input
                wire:model.live="acceptCreateSlotStartsAt"
                :label="__('ui.slots.starts_at_optional')"
                type="text"
                :step="$datetimeMinuteStepSeconds"
                required
                error-field="acceptCreateSlot.starts_at"
                data-ui-datetime
                icon="o-calendar-days"
                inline
                autocomplete="off"
                inputmode="none"
                @if ($eventStartBound !== '') min="{{ $eventStartBound }}" @endif
                @if ($eventEndBound !== '') max="{{ $eventEndBound }}" @endif
            />
            @error('acceptCreateSlot.starts_at')
                <div class="text-error text-sm">{{ $message }}</div>
            @enderror
            @error('acceptCreateSlot.slot_id')
                <div class="text-error text-sm">{{ $message }}</div>
            @enderror

            @if ($acceptCreateSlotEndsAtPreview !== null)
                <p class="text-sm text-base-content/70" data-ui="event-proposal-accept-create-slot-end-preview">
                    {{ __('ui.events.accept_proposal_create_slot_end_preview', ['end' => $acceptCreateSlotEndsAtPreview]) }}
                </p>
            @elseif (($acceptCreateSlotDurationMinutes ?? 0) === 0)
                <p class="text-sm text-base-content/70" data-ui="event-proposal-accept-create-slot-end-preview">
                    {{ __('ui.events.accept_proposal_create_slot_no_duration') }}
                </p>
            @endif
        </form>

        <x-slot:actions>
            <x-button type="button" class="btn-outline" wire:click="closeAcceptCreateSlotModal" wire:loading.attr="disabled">
                {{ __('ui.common.cancel') }}
            </x-button>
            <x-button
                class="btn-primary"
                type="submit"
                form="event-proposal-accept-create-slot-form"
                wire:loading.attr="disabled"
                wire:target="saveAcceptCreateSlot"
                spinner="saveAcceptCreateSlot"
                data-ui="event-show-proposal-accept-create-slot-submit"
            >
                <span wire:loading.remove wire:target="saveAcceptCreateSlot">{{ __('ui.events.accept_proposal_create_slot_submit') }}</span>
                <span wire:loading wire:target="saveAcceptCreateSlot">{{ __('ui.common.saving') }}</span>
            </x-button>
        </x-slot:actions>
    </x-modal>
</div>

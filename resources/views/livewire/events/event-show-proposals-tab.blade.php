<div data-ui="event-show-proposals-tab-livewire">
    @include('livewire.events.partials.show-proposals-tab')

    @php
        $eventStartBound = isset($eventDatetimeBounds['starts_at']) ? str_replace('T', ' ', (string) $eventDatetimeBounds['starts_at']) : '';
        $eventEndBound = isset($eventDatetimeBounds['ends_at']) ? str_replace('T', ' ', (string) $eventDatetimeBounds['ends_at']) : '';
        $slotMassConfig = [
            'eventDatetimeBounds' => [
                (int) $event->id => $eventDatetimeBounds,
            ],
        ];
    @endphp

    <x-modal
        wire:model="acceptCreateSlotModalOpen"
        :title="__('ui.events.accept_proposal_create_slot_modal_title')"
        box-class="overflow-x-hidden ui-modal-surface ui-overlay-shell ui-overlay-sheet !max-w-3xl w-full"
        class="backdrop-blur modal-bottom md:modal-end"
        separator
        data-ui="overlay-sheet event-show-proposal-accept-create-slot-modal"
    >
        <form
            wire:submit.prevent="saveAcceptCreateSlot"
            id="event-proposal-accept-create-slot-form"
            class="min-h-0 space-y-4 pt-3 pb-2"
            data-ui="event-proposal-accept-create-slot-form"
            data-schedule-activity-form
            data-slot-mass-form
            novalidate
        >
            <script type="application/json" data-slot-mass-config>@json($slotMassConfig)</script>
            <script type="application/json" data-schedule-activity-rooms>@json($slotMassRoomsByVenueId)</script>

            <x-input
                wire:model="acceptCreateSlotName"
                :label="__('ui.events.accept_proposal_create_slot_name')"
                type="text"
                required
                inline
            />
            @error('acceptCreateSlotName')
                <div class="text-error text-sm">{{ $message }}</div>
            @enderror
            @error('acceptCreateSlot.slot_name')
                <div class="text-error text-sm">{{ $message }}</div>
            @enderror

            <div data-schedule-activity-field="starts_at">
                <x-input
                    wire:model.live="acceptCreateSlotStartsAt"
                    :label="__('ui.slots.starts_at_optional')"
                    :placeholder="__('ui.slots.starts_at_optional')"
                    type="text"
                    :step="$datetimeMinuteStepSeconds"
                    required
                    data-ui-datetime
                    icon="o-calendar-days"
                    inline
                    autocomplete="off"
                    inputmode="none"
                    @if ($eventStartBound !== '') min="{{ $eventStartBound }}" @endif
                    @if ($eventEndBound !== '') max="{{ $eventEndBound }}" @endif
                />
            </div>
            @error('acceptCreateSlotStartsAt')
                <div class="text-error text-sm">{{ $message }}</div>
            @enderror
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

            <div data-ui="schedule-activity-place-root" data-slot-mass-place-root>
                @if ($slotMassVenues->isEmpty())
                    <p class="text-sm text-base-content/70">{{ __('ui.slots.no_places_on_event') }}</p>
                @else
                    <div class="grid grid-cols-1 gap-4 overflow-visible lg:grid-cols-2 lg:items-start">
                        <div class="min-w-0 overflow-visible" data-schedule-activity-venue-select>
                            @if ($singleVenueLocked)
                                <input type="hidden" wire:model="acceptCreateSlotVenuePlaceId" />
                                <x-select
                                    :label="__('ui.slots.venue_optional')"
                                    :options="[[
                                        'id' => $slotMassVenues->first()->id,
                                        'name' => $slotMassVenues->first()->name,
                                    ]]"
                                    inline
                                    disabled
                                />
                            @else
                                <x-select
                                    wire:model.live="acceptCreateSlotVenuePlaceId"
                                    id="proposal_accept_venue_place_id"
                                    :label="__('ui.slots.venue_optional')"
                                    :options="$slotMassVenues
                                        ->map(fn ($venue) => ['id' => $venue->id, 'name' => $venue->name.' ('.$venue->type.')'])
                                        ->values()
                                        ->all()"
                                    inline
                                    data-slot-venue-select
                                />
                            @endif
                            @error('acceptCreateSlotVenuePlaceId')
                                <div class="text-error mt-2 text-sm">{{ $message }}</div>
                            @enderror
                            @error('acceptCreateSlot.venue_place_id')
                                <div class="text-error mt-2 text-sm">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="min-w-0 overflow-visible" data-slot-room-block>
                            <div class="relative overflow-visible" data-slot-room-input>
                                <x-input
                                    wire:model="acceptCreateSlotNewRoomName"
                                    :label="__('ui.slots.room_optional')"
                                    :placeholder="__('ui.slots.room_placeholder')"
                                    type="text"
                                    autocomplete="off"
                                    aria-autocomplete="list"
                                    aria-expanded="false"
                                    aria-controls="proposal-accept-room-suggestions-popup"
                                    inline
                                />
                                <div
                                    id="proposal-accept-room-suggestions-popup"
                                    class="fixed z-[9999] hidden max-h-[min(14rem,50vh)] overflow-y-auto rounded-lg border border-base-300 bg-base-100 py-1 shadow-lg"
                                    data-slot-room-popup
                                    role="listbox"
                                ></div>
                            </div>
                            @error('acceptCreateSlotNewRoomName')
                                <div class="text-error mt-2 text-sm">{{ $message }}</div>
                            @enderror
                            @error('acceptCreateSlot.new_room_name')
                                <div class="text-error mt-2 text-sm">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                @endif
            </div>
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
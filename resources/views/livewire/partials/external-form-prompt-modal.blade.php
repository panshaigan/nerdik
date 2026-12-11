<x-modal
    wire:model="externalFormModalOpen"
    box-class="overflow-x-hidden ui-modal-surface ui-overlay-shell ui-overlay-sheet ui-external-form-prompt-sheet !max-w-xl w-full"
    class="backdrop-blur modal-bottom md:modal-end"
    data-ui="external-form-prompt-modal"
    :title="__('ui.activities.external_form_modal_title')"
    persistent
    separator
>
    <div class="ui-external-form-prompt" data-ui="external-form-prompt">
        <p class="text-sm text-base-content/70">{{ __('ui.activities.external_form_modal_intro') }}</p>

        @if ($externalFormOpenInTabUrl !== '')
            <a
                href="{{ $externalFormOpenInTabUrl }}"
                target="_blank"
                rel="noopener noreferrer"
                class="btn btn-outline btn-sm w-full sm:w-auto"
                data-ui="external-form-open-tab"
            >{{ __('ui.activities.external_form_open_in_tab') }}</a>
        @endif

        @if ($externalFormIframeSrc !== '')
            <div class="ui-external-form-prompt-iframe-host" wire:ignore>
                <iframe
                    src="{{ $externalFormIframeSrc }}"
                    title="{{ __('ui.activities.external_form_modal_title') }}"
                    class="ui-external-form-prompt-iframe"
                    width="100%"
                    height="100%"
                    loading="lazy"
                    allowfullscreen
                ></iframe>
            </div>
        @endif
    </div>

    <x-slot:actions>
        <div class="flex w-full flex-wrap items-center justify-end gap-2">
            <x-button
                type="button"
                class="btn-ghost"
                wire:click="closeExternalFormSheetWithoutAcknowledgement"
                spinner="closeExternalFormSheetWithoutAcknowledgement"
            >
                {{ __('ui.common.close') }}
            </x-button>
            <x-button
                type="button"
                class="btn-primary"
                wire:click="acknowledgeExternalFormSubmitted"
                spinner="acknowledgeExternalFormSubmitted"
            >
                {{ __('ui.activities.external_form_acknowledge') }}
            </x-button>
        </div>
    </x-slot:actions>
</x-modal>
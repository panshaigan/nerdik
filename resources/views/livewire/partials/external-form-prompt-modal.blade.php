<x-modal
    wire:model="externalFormModalOpen"
    box-class="overflow-x-hidden ui-modal-surface ui-overlay-shell ui-overlay-sheet !max-w-xl w-full"
    class="backdrop-blur modal-bottom md:modal-end"
    data-ui="external-form-prompt-modal"
    :title="__('ui.activities.external_form_modal_title')"
    persistent
    separator
>
    <div class="space-y-3" data-ui="external-form-prompt">
        <p class="text-sm text-base-content/70">{{ __('ui.activities.external_form_modal_intro') }}</p>

        @if ($externalFormOpenInTabUrl !== '')
            <p class="text-sm">
                <a
                    href="{{ $externalFormOpenInTabUrl }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="link link-primary"
                >{{ __('ui.activities.external_form_open_in_tab') }}</a>
            </p>
        @endif

        @if ($externalFormIframeSrc !== '')
            <div class="min-h-[70vh] w-full overflow-hidden rounded-lg border border-base-300 bg-base-100" wire:ignore>
                <iframe
                    src="{{ $externalFormIframeSrc }}"
                    title="{{ __('ui.activities.external_form_modal_title') }}"
                    class="h-[70vh] w-full border-0"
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
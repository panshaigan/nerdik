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
        <div class="ui-external-form-prompt-meta">
            <p class="text-xs leading-snug text-base-content/70 sm:text-sm">{{ __('ui.activities.external_form_modal_intro') }}</p>

            @if ($externalFormOpenInTabUrl !== '')
                <a
                    href="{{ $externalFormOpenInTabUrl }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="btn btn-outline btn-xs sm:btn-sm w-full sm:w-auto sm:self-start"
                    data-ui="external-form-open-tab"
                >{{ __('ui.activities.external_form_open_in_tab') }}</a>
            @endif
        </div>

        @if ($externalFormModalOpen && $externalFormIframeSrc !== '')
            <div
                wire:key="external-form-iframe-{{ md5($externalFormIframeSrc) }}"
                class="ui-external-form-prompt-iframe-host"
                wire:ignore
                x-data="{
                    observer: null,
                    loaded: false,
                    load() {
                        if (this.loaded) {
                            return true;
                        }

                        const iframe = this.$refs.iframe;
                        const src = iframe?.dataset.src ?? '';
                        const dialog = this.$el.closest('dialog');

                        if (! iframe || src === '') {
                            return false;
                        }

                        if (dialog && ! dialog.open) {
                            return false;
                        }

                        if (this.$el.clientWidth > 0 && this.$el.clientHeight > 0) {
                            this.loaded = true;
                            iframe.src = src;
                            this.observer?.disconnect();
                            this.observer = null;

                            return true;
                        }

                        return false;
                    },
                    init() {
                        if (this.load()) {
                            return;
                        }

                        this.observer = new ResizeObserver(() => this.load());
                        this.observer.observe(this.$el);
                        requestAnimationFrame(() => this.load());
                        setTimeout(() => this.load(), 150);
                    },
                    destroy() {
                        this.observer?.disconnect();
                        this.observer = null;
                    },
                }"
                x-on:nerdik-modal-open.window="$nextTick(() => load())"
                x-on:nerdik-modal-stack.window="load()"
            >
                <iframe
                    x-ref="iframe"
                    data-src="{{ $externalFormIframeSrc }}"
                    title="{{ __('ui.activities.external_form_modal_title') }}"
                    class="ui-external-form-prompt-iframe"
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
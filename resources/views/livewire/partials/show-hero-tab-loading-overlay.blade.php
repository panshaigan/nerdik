@php
    $dataUi = $dataUi ?? 'show-hero-tab-loading';
@endphp
<div
    wire:loading.delay.shortest
    wire:target="tab"
    class="absolute inset-0 z-20 flex cursor-wait items-center justify-center rounded-b-2xl bg-base-100/45 backdrop-blur-[2px]"
    aria-live="polite"
    role="status"
    data-ui="{{ $dataUi }}"
>
    <span class="sr-only">{{ __('ui.common.loading') }}</span>
    <span class="loading loading-spinner loading-md text-primary" aria-hidden="true"></span>
</div>
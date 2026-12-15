@php
    $dataUi = $dataUi ?? 'series-tab-loading';
@endphp
<div
    class="flex min-h-[12rem] items-center justify-center p-8"
    data-ui="{{ $dataUi }}"
    aria-live="polite"
    role="status"
>
    <span class="sr-only">{{ __('ui.common.loading') }}</span>
    <span class="loading loading-spinner loading-lg text-primary" aria-hidden="true"></span>
</div>

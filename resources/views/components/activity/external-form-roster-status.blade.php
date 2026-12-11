@props([
    'acknowledgedAt' => null,
])

@if ($acknowledgedAt !== null)
    <p {{ $attributes->class(['text-xs text-success']) }} data-ui="external-form-roster-submitted">
        {{ __('ui.activities.external_form_roster_submitted') }}
    </p>
@else
    <p {{ $attributes->class(['text-xs text-warning']) }} data-ui="external-form-roster-pending">
        {{ __('ui.activities.external_form_roster_pending') }}
    </p>
@endif
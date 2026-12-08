@php
    $durationLabel = format_activity_duration_compact($pa->duration_in_minutes);
@endphp
<x-ui.activity-badge-group
    :items="$proposalBadgeItems"
    class="mt-0.5"
    data-ui="event-show-proposal-badge-group"
/>
<div class="space-y-1.5 min-w-0">
    @if ($durationLabel !== null || filled($pa->max_participants))
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 text-sm">
            @if ($durationLabel !== null)
                <span class="inline-flex shrink-0 items-center gap-1.5 text-base-content/70" title="{{ __('ui.activities.show_duration') }}">
                    <x-icon name="o-clock" class="h-4 w-4 shrink-0 text-base-content/50" />
                    <span class="tabular-nums">{{ $durationLabel }}</span>
                </span>
            @endif
            @if (filled($pa->max_participants))
                <span class="inline-flex shrink-0 items-center gap-1.5 tabular-nums text-base-content/60" title="{{ __('ui.activities.max_participants') }}">
                    <x-icon name="o-users" class="h-4 w-4 shrink-0" />
                    <span>{{ $pa->max_participants }}</span>
                </span>
            @endif
        </div>
    @endif
    @if ($proposal->proposedSlots->isNotEmpty())
        <p class="text-sm text-base-content/80">
            <span class="font-medium text-base-content">{{ __('ui.events.preferred_slots') }}:</span>
            {{ $proposal->proposedSlots->pluck('name')->join(', ') }}
        </p>
    @endif
    @if ($proposal->preferred_start_time)
        <p class="text-sm text-base-content/80">
            <span class="font-medium text-base-content">{{ __('ui.events.preferred_time') }}:</span>
            {{ format_in_user_tz($proposal->preferred_start_time) }}
        </p>
    @endif
</div>
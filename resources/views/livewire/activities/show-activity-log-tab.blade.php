<div data-ui="activity-show-log">
    @forelse ($events as $event)
        @php
            $row = $rows[$event->id];
        @endphp
        <div
            @class([
                'flex flex-col gap-2 px-3 py-3 transition-colors sm:flex-row sm:items-start sm:justify-between sm:gap-4',
                'bg-base-200/35' => $loop->odd,
                'hover:bg-base-200/70' => true,
                'rounded-lg' => true,
            ])
            wire:key="activity-timeline-{{ $event->id }}"
            data-ui="activity-show-log-row"
        >
            <div class="min-w-0 flex-1">
                @include('livewire.activities.partials.activity-timeline-row-message', [
                    'event' => $event,
                    'row' => $row,
                    'activityId' => $activityId,
                ])
            </div>
            <time
                class="shrink-0 text-xs text-base-content/60 sm:text-end"
                datetime="{{ $event->created_at?->toIso8601String() }}"
                title="{{ $event->created_at ? format_in_user_tz($event->created_at) : '' }}"
            >
                {{ $row->timeAgo }}
            </time>
        </div>
    @empty
        <p class="py-8 text-center text-sm text-base-content/70">
            {{ __('ui.activities.timeline.empty') }}
        </p>
    @endforelse

    @if ($events->hasPages())
        <div class="mt-4 border-t border-base-300 pt-4">
            {{ $events->links() }}
        </div>
    @endif
</div>
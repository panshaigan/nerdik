<div class="sm:px-2" data-ui="activity-show-log">
    @forelse ($events as $event)
        @php
            $row = $rows[$event->id];
        @endphp
        <div
            @class([
                'border-b border-base-300 last:border-b-0',
                'transition-colors hover:bg-base-200/50' => true,
            ])
            wire:key="activity-timeline-{{ $event->id }}"
            data-ui="activity-show-log-row"
        >
            <div class="px-2 py-0 sm:px-4">
                <x-ui.activity-timeline-item
                    :icon="$row->icon"
                    :subtitle="$row->timeAgo"
                    :first="$loop->first"
                    :last="$loop->last"
                    :pending="false"
                >
                    @include('livewire.activities.partials.activity-timeline-row-message', [
                        'event' => $event,
                        'row' => $row,
                        'activityId' => $activityId,
                    ])
                </x-ui.activity-timeline-item>
            </div>
        </div>
    @empty
        <p class="py-8 text-center text-sm text-base-content/70">
            {{ __('ui.activities.timeline.empty') }}
        </p>
    @endforelse

    @if ($events->hasPages())
        <div class="mt-4 border-t border-base-300 p-4">
            {{ $events->links() }}
        </div>
    @endif
</div>
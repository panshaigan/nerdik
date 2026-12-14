@php
    $stats = $this->getStats();
@endphp

<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">
            {{ __('ui.tag_stats.platform_heading') }}
        </x-slot>

        @if ($stats->isEmpty())
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('ui.tag_stats.empty') }}</p>
        @else
            <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-4">
                @foreach ($stats->categoryKeys() as $categoryKey)
                    @php $rows = $stats->forCategory($categoryKey); @endphp
                    @continue($rows === [])

                    <div>
                        <h3 class="mb-2 text-sm font-semibold text-gray-950 dark:text-white">
                            {{ __('ui.tag_stats.categories.'.$categoryKey) }}
                        </h3>
                        <ul class="space-y-1.5">
                            @foreach ($rows as $row)
                                <li class="flex items-center justify-between gap-3 text-sm text-gray-600 dark:text-gray-300">
                                    <span class="truncate">{{ $row['label'] }}</span>
                                    <span class="shrink-0 font-semibold tabular-nums text-gray-950 dark:text-white">{{ $row['count'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>

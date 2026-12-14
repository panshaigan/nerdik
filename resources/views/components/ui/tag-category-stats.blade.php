@props([
    'stats',
    'heading' => null,
    'emptyMessage' => null,
    'surface' => 'tag-category-stats',
    'showWhenEmpty' => false,
])

@php
    /** @var \App\Services\Tags\TagCategoryStats $stats */
    $emptyMessage = $emptyMessage ?? __('ui.tag_stats.empty');
@endphp

@if ($stats->isEmpty())
    @if ($showWhenEmpty)
        <p {{ $attributes->class('text-sm text-base-content/50') }} data-ui="{{ $surface }}-empty">{{ $emptyMessage }}</p>
    @endif
@else
    <div {{ $attributes->class('space-y-4') }} data-ui="{{ $surface }}">
        @if (filled($heading))
            <p class="text-sm font-semibold text-base-content">{{ $heading }}</p>
        @endif

        @foreach ($stats->categoryKeys() as $categoryKey)
            @php $rows = $stats->forCategory($categoryKey); @endphp
            @continue($rows === [])

            <div class="space-y-2" data-ui="{{ $surface }}-{{ $categoryKey }}">
                <p class="text-xs font-semibold uppercase tracking-wide text-base-content/55">
                    {{ __('ui.tag_stats.categories.'.$categoryKey) }}
                </p>
                @foreach ($rows as $row)
                    <div class="flex items-center justify-between gap-3 text-sm text-base-content/65">
                        <span>{{ $row['label'] }}</span>
                        <span class="font-semibold tabular-nums text-base-content">{{ $row['count'] }}</span>
                    </div>
                @endforeach
            </div>
        @endforeach
    </div>
@endif

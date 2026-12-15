@props([
    'stats',
    'heading' => null,
    'emptyMessage' => null,
    'surface' => 'tag-category-stats',
    'showWhenEmpty' => false,
    'variant' => 'list',
])

@php
    /** @var \App\Services\Tags\TagCategoryStats $stats */
    $emptyMessage = $emptyMessage ?? __('ui.tag_stats.empty');
    $isRich = $variant === 'rich';
    $categoryIcons = [
        'game' => 'o-puzzle-piece',
        'genre' => 'o-book-open',
        'subgenre' => 'o-bookmark',
        'topic' => 'o-chat-bubble-left-right',
        'setting' => 'o-globe-alt',
        'mechanic' => 'o-cog-6-tooth',
    ];
@endphp

@if ($stats->isEmpty())
    @if ($showWhenEmpty)
        <p {{ $attributes->class('text-sm text-base-content/50') }} data-ui="{{ $surface }}-empty">{{ $emptyMessage }}</p>
    @endif
@elseif ($isRich)
    <div {{ $attributes->class('space-y-4') }} data-ui="{{ $surface }}">
        @if (filled($heading))
            <p class="text-sm font-semibold text-base-content">{{ $heading }}</p>
        @endif

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            @foreach ($stats->categoryKeys() as $categoryKey)
                @php $rows = $stats->forCategory($categoryKey); @endphp
                @continue($rows === [])
                @php $maxCount = max(1, ...array_column($rows, 'count')); @endphp

                <div
                    class="rounded-xl border border-base-300/70 bg-base-100/40 p-3"
                    data-ui="{{ $surface }}-{{ $categoryKey }}"
                >
                    <div class="mb-3 flex items-center gap-2">
                        <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-primary/10 text-primary">
                            <x-icon :name="$categoryIcons[$categoryKey] ?? 'o-tag'" class="h-4 w-4" />
                        </span>
                        <p class="text-sm font-semibold text-base-content">
                            {{ __('ui.tag_stats.categories.'.$categoryKey) }}
                        </p>
                    </div>

                    <ul class="space-y-2.5">
                        @foreach ($rows as $row)
                            @php $pct = (int) round(($row['count'] / $maxCount) * 100); @endphp
                            <li class="space-y-1">
                                <div class="flex items-center justify-between gap-2 text-sm">
                                    <span class="truncate text-base-content/75">{{ $row['label'] }}</span>
                                    <span class="shrink-0 rounded-md bg-base-200 px-1.5 py-0.5 text-xs font-semibold tabular-nums text-base-content">
                                        {{ $row['count'] }}
                                    </span>
                                </div>
                                <div class="h-1.5 overflow-hidden rounded-full bg-base-300/80" aria-hidden="true">
                                    <div
                                        class="h-full rounded-full bg-primary/70"
                                        style="width: {{ $pct }}%"
                                    ></div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    </div>
@else
    <div {{ $attributes->class('space-y-3') }} data-ui="{{ $surface }}">
        @if (filled($heading))
            <p class="text-xs font-semibold uppercase tracking-wide text-base-content/55">{{ $heading }}</p>
        @endif

        @foreach ($stats->categoryKeys() as $categoryKey)
            @php $rows = $stats->forCategory($categoryKey); @endphp
            @continue($rows === [])

            <div class="space-y-1.5" data-ui="{{ $surface }}-{{ $categoryKey }}">
                <p class="text-[0.7rem] font-semibold uppercase tracking-wide text-base-content/45">
                    {{ __('ui.tag_stats.categories.'.$categoryKey) }}
                </p>
                <div class="flex flex-wrap gap-1.5">
                    @foreach ($rows as $row)
                        <span class="badge badge-outline badge-sm gap-1.5 font-normal">
                            <span class="truncate max-w-[9rem]">{{ $row['label'] }}</span>
                            <span class="tabular-nums opacity-70">{{ $row['count'] }}</span>
                        </span>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
@endif

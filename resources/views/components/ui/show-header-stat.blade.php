@props([
    'title',
    'value',
    'icon' => null,
])

<div {{ $attributes->class(['ui-show-header-stat inline-flex min-w-0 items-baseline gap-1.5']) }}>
    @if (filled($icon))
        <x-icon :name="$icon" class="h-4 w-4 shrink-0 self-center text-base-content/55" />
    @endif
    <span class="truncate text-xs font-medium text-base-content/55">{{ $title }}</span>
    <span class="shrink-0 text-sm font-semibold tabular-nums text-base-content">{{ $value }}</span>
</div>

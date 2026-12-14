@props([
    'title',
])

<div {{ $attributes->class(['ui-show-sticky-title', 'sm:mx-6', 'lg:mx-8']) }}>
    <div class="flex h-[var(--show-sticky-title-height)] items-center gap-2 px-3 sm:px-4">
        <h1
            class="font-display min-w-0 flex-1 truncate text-xl font-medium leading-tight text-glow-base-100 sm:text-2xl"
            data-ui="show-sticky-title-text"
        >
            {{ $title }}
        </h1>
        @isset($suffix)
            <div class="shrink-0">
                {{ $suffix }}
            </div>
        @endisset
    </div>
</div>

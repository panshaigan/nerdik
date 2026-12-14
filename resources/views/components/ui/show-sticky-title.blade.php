@props([
    'title',
])

<div class="ui-show-sticky-title-sentinel" aria-hidden="true"></div>
<div
    {{ $attributes->class(['ui-show-sticky-title']) }}
    x-data="{ stuck: false }"
    x-init="
        const navCss = getComputedStyle(document.documentElement).getPropertyValue('--app-nav-height').trim() || '4rem';
        const probe = document.createElement('div');
        probe.style.cssText = 'position:absolute;visibility:hidden;pointer-events:none;height:' + navCss;
        document.documentElement.appendChild(probe);
        const navPx = probe.getBoundingClientRect().height || 64;
        probe.remove();

        const sentinel = $el.previousElementSibling;
        if (! sentinel) {
            return;
        }
        const io = new IntersectionObserver(
            ([entry]) => { stuck = ! entry.isIntersecting; },
            { rootMargin: '-' + navPx + 'px 0px 0px 0px', threshold: 0 }
        );
        io.observe(sentinel);
    "
    :class="{ 'is-stuck': stuck }"
    data-ui-sticky-title
>
    <div
        class="flex items-center gap-2 px-3 sm:px-4"
        :class="stuck ? 'h-[var(--show-sticky-title-height)]' : 'min-h-[var(--show-sticky-title-height)] py-1.5'"
    >
        <h1
            class="font-display min-w-0 flex-1 text-xl font-medium leading-tight text-glow-base-100 sm:text-2xl"
            :class="stuck ? 'truncate' : 'whitespace-normal'"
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

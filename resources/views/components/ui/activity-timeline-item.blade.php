@props([
    'icon' => null,
    'subtitle' => null,
    'first' => false,
    'last' => false,
    'pending' => false,
])

@php
    $connectorPendingClass = 'border-s-base-300';
    $connectorActiveClass = '!border-s-primary';
    $bulletActiveClass = '!bg-primary';
    $bulletPendingClass = 'bg-base-300';
@endphp

<div>
    <div @class(["border-s-2 {$connectorPendingClass} h-5 -mb-5" => $last, $connectorActiveClass => ! $pending])></div>

    <div @class([
        "border-s-2 {$connectorPendingClass} ps-8 py-3",
        $connectorActiveClass => ! $pending,
        'pt-0' => $first,
        '!border-s-0' => $last,
    ])>
        <div @class([
            "w-4 h-4 -mb-5 -ms-[41px] {$bulletPendingClass} rounded-full",
            $bulletActiveClass => ! $pending,
            '!-ms-[39px]' => $last,
            'w-8 h-8 !-ms-[48px] -mb-7' => $icon,
            '-ms-[46px]!' => $last && $icon,
        ])>
            @if ($icon)
                <x-mary-icon :name="$icon" @class(['ms-2 mt-1 w-4 h-4', 'text-base-100' => ! $pending]) />
            @endif
        </div>

        <div class="mb-1 min-w-0 text-sm text-base-content">
            {{ $slot }}
        </div>

        @if ($subtitle)
            <div class="text-xs font-bold text-base-content/30">{{ $subtitle }}</div>
        @endif
    </div>
</div>
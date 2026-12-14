@props([
    'title' => null,
    'backUrl' => null,
    'user' => null,
    'organization' => null,
    'hrIcon' => 'o-sparkles',
    'hrColor' => 'neutral',
    'headerClass' => '',
    'hrClass' => '',
    'userBadgeSize' => 'md',
    'userBadgeTitle' => null,
    'lateMinutes' => null,
])
@php
    $resolvedUserBadgeTitle = $userBadgeTitle ?? __('ui.events.host');
    $hasTitle = filled($title);
    $hasAct = isset($act) && ! $act->isEmpty();
    $hasHeading = isset($heading) && ! $heading->isEmpty();
    $hasInfo = isset($info) && ! $info->isEmpty();
    $hasAside = (bool) ($user || $hasAct);
    $useThreeCol = $hasInfo && $hasAside;
@endphp

<div
    {{ $attributes->class([
        'ui-activity-show-info-panel',
        'my-5 sm:mx-6 lg:mx-8' => ! $hasHeading,
        'ui-show-summary-shell my-5 sm:mx-6 lg:mx-8 p-0' => $hasHeading,
        $headerClass,
    ]) }}
>
    @if ($hasHeading)
        {{ $heading }}
    @endif

    <div @class([
        'ui-show-summary-body px-4 py-3 sm:px-5' => $hasHeading,
    ])>
        <div @class([
            'flex flex-col gap-4',
            'md:grid md:items-start md:gap-6' => $hasAside || $hasInfo,
            'md:grid-cols-[minmax(0,1fr)_auto]' => $hasAside && ! $useThreeCol,
            'md:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)_auto]' => $useThreeCol,
        ])>
            <div class="min-w-0 space-y-3">
                @if ($hasTitle)
                    <h1 class="font-display text-xl font-medium leading-tight text-glow-base-100 mb-0 sm:text-4xl">
                        <span class="inline-flex flex-wrap items-center gap-x-3 gap-y-1">
                            @if ($backUrl)
                                <a
                                    href="{{ $backUrl }}"
                                    class="btn btn-ghost btn-square h-11 w-11 min-h-11 shrink-0"
                                    wire:navigate
                                    aria-label="{{ __('ui.common.back') }}"
                                    data-ui="page-header-back"
                                >
                                    <x-icon name="o-chevron-double-left" class="h-8 w-8 shrink-0" />
                                </a>
                            @endif
                            <span>{{ $title }}</span>
                            @isset($titleSuffix)
                                {{ $titleSuffix }}
                            @endisset
                        </span>
                    </h1>
                @elseif ($backUrl)
                    <div class="mb-1">
                        <a
                            href="{{ $backUrl }}"
                            class="btn btn-ghost btn-square h-11 w-11 min-h-11 shrink-0"
                            wire:navigate
                            aria-label="{{ __('ui.common.back') }}"
                            data-ui="page-header-back"
                        >
                            <x-icon name="o-chevron-double-left" class="h-8 w-8 shrink-0" />
                        </a>
                    </div>
                @endif

                @isset($subtitle)
                    <div class="text-sm text-base-content/60" data-ui="page-header-subtitle">
                        {{ $subtitle }}
                    </div>
                @endisset

                @if ($hasInfo && ! $useThreeCol)
                    <div data-ui="page-header-info">
                        {{ $info }}
                    </div>
                @endif
            </div>

            @if ($useThreeCol)
                <div class="min-w-0" data-ui="page-header-info">
                    {{ $info }}
                </div>
            @endif

            @if ($hasAside)
                <div class="flex w-full flex-col gap-3 md:w-auto md:min-w-[11rem] md:max-w-xs md:items-stretch" data-ui="page-header-aside">
                    @if ($user)
                        <x-user-badge
                            :user="$user"
                            :organization="$organization"
                            :size="$userBadgeSize"
                            data-ui="activity-show-host"
                            :title="$resolvedUserBadgeTitle"
                            :late-minutes="$lateMinutes"
                            name-class="text-sm font-normal text-base text-glow-base-100 max-sm:whitespace-normal sm:truncate"
                            class="w-full sm:w-auto sm:shrink-0 [&_.avatar>div]:border-base/60 [&_.avatar>div]:bg-base-100/80 [&_.avatar>div]:box-glow-base"
                        />
                    @endif
                    @if ($hasAct)
                        <div data-ui="page-header-act">
                            {{ $act }}
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>
</div>

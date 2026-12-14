<div class="p-1">
    <h1
        class="font-display my-5 text-xl font-medium leading-tight text-glow-base-100 sm:mx-6 sm:text-4xl lg:mx-8"
        data-ui="dashboard-title"
    >
        {{ __('ui.dashboard.title') }}
    </h1>
    <div class="max-w-7xl mx-auto space-y-8 sm:px-6 lg:px-8">
        @if ($platformStats !== null && $platformStatsUrls !== null)
            @include('livewire.dashboard.partials.admin-platform-stats', [
                'stats' => $platformStats,
                'urls' => $platformStatsUrls,
            ])
        @endif

        @include('livewire.dashboard.partials.personal-activity-stats', [
            'upcomingCreatedActivitiesCount' => $upcomingCreatedActivitiesCount,
            'upcomingParticipatingActivitiesCount' => $upcomingParticipatingActivitiesCount,
            'upcomingInterestedActivitiesCount' => $upcomingInterestedActivitiesCount,
            'userGroupsCount' => $userGroupsCount,
        ])

        @include('livewire.dashboard.partials.dashboard-toolbar', [
            'feedIsEmpty' => $feedIsEmpty,
            'groupsPanelOpen' => $groupsPanelOpen,
            'dashboardGroupsStrip' => $dashboardGroupsStrip,
            'adminTagStatsOpen' => $adminTagStatsOpen,
            'platformTagStats' => $platformTagStats,
        ])

        @include('livewire.dashboard.partials.this-week', [
            'thisWeekItems' => $thisWeekItems,
            'browsingReturnUrl' => $browsingReturnUrl,
            'interestedEventIds' => $interestedEventIds,
            'interestedActivityIds' => $interestedActivityIds,
            'eventProgrammeActivityCounts' => $eventProgrammeActivityCounts,
        ])

        @include('livewire.dashboard.partials.needs-action', [
            'actionItems' => $dashboardActionItems,
        ])

        <section id="dashboard-feed" class="space-y-4 scroll-mt-24">
            @if ($feedIsEmpty)
                <p class="text-sm opacity-70">{{ __('ui.dashboard.empty') }}</p>
            @else
                <p class="text-xs font-semibold uppercase tracking-wide text-base-content/55">
                    {{ __('ui.dashboard.upcoming') }}
                </p>
                <div class="relative min-h-[12rem]">
                    <x-ui.livewire-loading-overlay
                        target="previousPage,nextPage,gotoPage"
                        data-ui="dashboard-feed-loading"
                    />
                    <ul class="space-y-6">
                        @foreach ($feedMonthGroups as $group)
                            @php
                                $groupKey = (string) ($group['key'] ?? '');
                                $groupStartsAt = $group['starts_at'] ?? null;
                                $groupItems = $group['items'] ?? collect();
                                $groupLoaded = (bool) ($group['loaded'] ?? false);
                                $groupOpen = (bool) ($group['open'] ?? false);
                                $groupItemCount = (int) ($group['item_count'] ?? $groupItems->count());
                                $groupDataUi = $groupStartsAt
                                    ? 'dashboard-feed-group-'.$groupStartsAt->getTimestamp()
                                    : 'dashboard-feed-group-no-time';
                                $openTarget = "openMonthGroup('{$groupKey}')";
                            @endphp
                            <li class="list-none" wire:key="dashboard-month-{{ $groupKey !== '' ? $groupKey : 'unknown' }}">
                                @if ($groupItemCount > 0)
                                    {{-- Livewire-owned toggle + optimistic open while that month hydrates. --}}
                                    <div
                                        x-data="{ pendingOpen: false }"
                                        @class([
                                            'collapse collapse-arrow border-[length:var(--border)] border-base-content/10',
                                            'ui-timeline-collapse ui-dashboard-feed-collapse',
                                        ])
                                        data-ui="{{ $groupDataUi }}"
                                    >
                                        <input
                                            type="checkbox"
                                            class="pointer-events-none"
                                            x-bind:checked="pendingOpen || {{ $groupOpen ? 'true' : 'false' }}"
                                            tabindex="-1"
                                            aria-hidden="true"
                                        />
                                        @if ($groupOpen)
                                            <button
                                                type="button"
                                                class="collapse-title relative z-[2] font-semibold"
                                                wire:click="closeMonthGroup('{{ $groupKey }}')"
                                                x-on:click="pendingOpen = false"
                                                data-ui="dashboard-feed-group-heading-{{ $groupKey !== '' ? $groupKey : 'unknown' }}"
                                                aria-expanded="true"
                                            >
                                                <span class="mb-2 text-xs font-semibold uppercase tracking-wide text-base-content/55">{{ $group['label'] }}</span>
                                            </button>
                                        @else
                                            <button
                                                type="button"
                                                class="collapse-title relative z-[2] inline-flex items-center gap-2 font-semibold"
                                                wire:click="openMonthGroup('{{ $groupKey }}')"
                                                x-on:click="pendingOpen = true"
                                                wire:loading.attr="disabled"
                                                wire:target="{{ $openTarget }}"
                                                data-ui="dashboard-feed-group-heading-{{ $groupKey !== '' ? $groupKey : 'unknown' }}"
                                                aria-expanded="false"
                                            >
                                                <span class="mb-2 text-xs font-semibold uppercase tracking-wide text-base-content/55">{{ $group['label'] }}</span>
                                                @unless ($groupLoaded)
                                                    <span
                                                        class="loading loading-spinner loading-xs text-primary"
                                                        wire:loading
                                                        wire:target="{{ $openTarget }}"
                                                        aria-hidden="true"
                                                    ></span>
                                                @endunless
                                            </button>
                                        @endif
                                        <div class="collapse-content ui-dashboard-feed-collapse-content">
                                            <hr class="mb-3 border-t-[length:var(--border)] border-base-content/10" />
                                            @if ($groupLoaded)
                                                <div class="ui-dashboard-feed-listings grid grid-cols-1 gap-8 md:grid-cols-3">
                                                    @foreach ($groupItems as $row)
                                                        <x-cards.listing-card
                                                            :listing="$row['kind'] === 'event' ? $row['event'] : $row['activity']"
                                                            :interested-ids="$row['kind'] === 'event' ? ($interestedEventIds ?? []) : ($interestedActivityIds ?? [])"
                                                            :return-url="$browsingReturnUrl"
                                                            :confirmed-activities-count="$row['kind'] === 'event' ? ($eventProgrammeActivityCounts[$row['event']->id] ?? 0) : null"
                                                        />
                                                    @endforeach
                                                </div>
                                            @else
                                                <div
                                                    class="flex min-h-[6rem] items-center justify-center py-6"
                                                    wire:loading.flex
                                                    wire:target="{{ $openTarget }}"
                                                    data-ui="dashboard-feed-group-placeholder-{{ $groupKey !== '' ? $groupKey : 'unknown' }}"
                                                >
                                                    <span class="loading loading-spinner loading-md text-primary" aria-hidden="true"></span>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>

                @if ($feedMonthGroups->hasPages())
                    <div class="mt-5" data-ui="dashboard-feed-pagination">
                        {{ $feedMonthGroups->links() }}
                    </div>
                @endif
            @endif
        </section>
    </div>

    @include('livewire.partials.listing-preview-modals')
</div>

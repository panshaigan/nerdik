@php
    /** @var \App\Services\Tags\TagCategoryStats|null $tagStats */
    /** @var bool $adminTagStatsOpen */
@endphp

<div class="mt-3" data-ui="dashboard-admin-tag-stats">
    <x-button
        type="button"
        wire:click="toggleAdminTagStats"
        wire:loading.attr="disabled"
        wire:target="toggleAdminTagStats"
        class="btn-ghost btn-sm {{ $adminTagStatsOpen ? 'btn-active' : '' }}"
        icon="o-tag"
        :label="__('ui.tag_stats.platform_toggle')"
        :aria-expanded="$adminTagStatsOpen ? 'true' : 'false'"
        aria-controls="dashboard-admin-tag-stats-panel"
        spinner="toggleAdminTagStats"
        data-ui="dashboard-admin-tag-stats-toggle"
    />

    @if ($adminTagStatsOpen)
        <div
            id="dashboard-admin-tag-stats-panel"
            class="ui-activity-show-info-panel mt-3 rounded-2xl p-4 sm:p-5"
            wire:loading.class="opacity-60"
            wire:target="toggleAdminTagStats"
            data-ui="dashboard-admin-tag-stats-panel"
        >
            @if ($tagStats === null)
                <div class="flex items-center gap-2 text-sm text-base-content/60">
                    <span class="loading loading-spinner loading-sm"></span>
                    <span>{{ __('ui.common.loading') }}</span>
                </div>
            @elseif ($tagStats->isEmpty())
                <p class="text-sm text-base-content/50">{{ __('ui.tag_stats.empty') }}</p>
            @else
                <x-ui.tag-category-stats
                    :stats="$tagStats"
                    :heading="__('ui.tag_stats.platform_heading')"
                    variant="rich"
                    surface="dashboard-admin-tag-category-stats"
                />
            @endif
        </div>
    @endif
</div>

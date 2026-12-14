@php
    /** @var \App\Services\Tags\TagCategoryStats $tagStats */
@endphp

@unless ($tagStats->isEmpty())
    <div class="ui-activity-show-info-panel mt-3 rounded-2xl p-4 sm:p-5" data-ui="dashboard-admin-tag-stats">
        <x-ui.tag-category-stats
            :stats="$tagStats"
            :heading="__('ui.tag_stats.platform_heading')"
            surface="dashboard-admin-tag-category-stats"
        />
    </div>
@endunless

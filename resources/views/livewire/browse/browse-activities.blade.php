<div class="py-12">
    <div class="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
        <div class="ui-filter-form ui-filter-form-activities space-y-4" data-ui="browse-activities-form">
            <div class="card border border-base-300 bg-base-100 p-4 shadow-sm" data-ui="browse-activities-filters-card">
                <div class="flex flex-col gap-4">
                    <div class="flex flex-wrap items-end gap-x-4 gap-y-3">
                        <x-input
                            id="from_date"
                            wire:model.live.debounce.300ms="from_date"
                            type="date"
                            :label="__('ui.browse.from')"
                            class="ui-field ui-field-from-date w-full max-w-[12rem]"
                            :omit-error="true"
                            data-ui="browse-activities-from-date-input"
                        />
                        <x-input
                            id="to_date"
                            wire:model.live.debounce.300ms="to_date"
                            type="date"
                            :label="__('ui.browse.to')"
                            class="ui-field ui-field-to-date w-full max-w-[12rem]"
                            :omit-error="true"
                            data-ui="browse-activities-to-date-input"
                        />
                        <x-select
                            id="place_id"
                            wire:model.live="place_id"
                            :label="__('ui.browse.place')"
                            :options="$places->map(fn ($p) => ['id' => $p->id, 'name' => $p->name])->values()->all()"
                            :placeholder="__('ui.browse.any')"
                            placeholder-value=""
                            class="ui-field ui-field-place"
                            data-ui="browse-activities-place-select"
                            :omit-error="true"
                        />
                        @include('livewire.browse.partials.sort-controls', ['sortIdPrefix' => 'browse-activities'])
                        @if ($this->hasActiveFilters())
                            <x-button
                                id="ui-browse-activities-clear"
                                type="button"
                                wire:click="clearFilters"
                                class="btn-ghost ui-action ui-action-clear shrink-0"
                                data-ui="browse-activities-clear"
                            >{{ __('ui.browse.clear') }}</x-button>
                        @endif
                    </div>
                    <div class="min-w-0 w-full">
                        @include('livewire.browse.partials.tag-filter')
                    </div>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
            @forelse ($activities as $activity)
                <x-cards.listing-card
                    :listing="$activity"
                    :interested-ids="$interestedActivityIds ?? []"
                    :discussion-post-count="(int) ($discussionPostCounts[$activity->id] ?? 0)"
                />
            @empty
                <div class="col-span-full rounded-xl border border-base-300 bg-base-100 p-6 text-center opacity-80">
                    {{ __('ui.browse.no_activities_found') }}
                </div>
            @endforelse
        </div>

        @if ($activities->hasPages())
            <div class="rounded-xl border border-base-300 bg-base-100 p-4">{{ $activities->links() }}</div>
        @endif
    </div>

    @include('livewire.partials.listing-preview-modals')
</div>

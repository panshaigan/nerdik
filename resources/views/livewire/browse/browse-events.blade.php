<div class="pt-4 pb-12 px-1">
    <div
        class="ui-filter-form-events mx-auto w-full max-w-7xl space-y-6 mt-6 sm:px-6 lg:px-8"
        x-data="{ filtersOpen: false }"
    >
        <div
            class="ui-filter-form ui-filter-form-events ui-browse-events-filter-shell mb-10"
            data-ui="browse-events-form"
        >
            <div
                class="ui-browse-events-toolbar grid grid-cols-1 items-center gap-x-4 gap-y-3 lg:grid-cols-[auto_minmax(12rem,1fr)_auto]"
                data-ui="browse-events-toolbar"
            >
                @include('livewire.browse.partials.sort-controls', ['sortIdPrefix' => 'browse-events'])
                <div class="ui-browse-events-toolbar-search min-w-0 w-full">
                    @include('livewire.browse.partials.tag-filter', [
                        'fieldShellClass' => 'ui-browse-events-search-shell ui-gradient-frame-brand-bold rounded-2xl',
                    ])
                </div>
                <div class="browse-events-action-toolbar flex flex-wrap items-center gap-2 shrink-0 mt-4 md:mt-0">
                    @include('livewire.browse.partials.tag-filter-toggles', [
                        'buttonClass' => 'btn btn-sm rounded-2xl ui-browse-filter-toggle',
                    ])
                    <x-button
                        type="button"
                        wire:click="toggleMapView"
                        wire:key="browse-events-map-view-toggle"
                        class="btn btn-sm rounded-2xl ui-browse-filter-toggle {{ $map_view ? 'is-active' : '' }}"
                        :title="__('ui.browse.map_view_toggle')"
                        :aria-label="__('ui.browse.map_view_toggle')"
                        aria-pressed="{{ $map_view ? 'true' : 'false' }}"
                        data-ui="browse-events-map-toggle"
                    >
                        <x-icon name="o-map-pin" class="h-4 w-4 shrink-0" />
                        {{ __('ui.browse.map_view_toggle') }}
                    </x-button>
                </div>
            </div>

            <dialog
                class="modal backdrop-blur modal-bottom md:modal-end"
                x-bind:class="{ 'modal-open !animate-none': !!$data.filtersOpen }"
                x-bind:open="!!$data.filtersOpen"
                x-bind:inert="!$data.filtersOpen"
                x-on:keydown.escape.window="$data.filtersOpen = false"
                data-ui="browse-events-filters-panel"
            >
                <div class="modal-box ui-modal-surface ui-overlay-shell ui-overlay-sheet">
                    <form method="dialog" tabindex="-1">
                        <button
                            type="button"
                            class="btn btn-circle btn-sm btn-ghost absolute end-2 top-2 z-[999]"
                            x-on:click="$data.filtersOpen = false"
                            aria-label="{{ __('ui.common.close') }}"
                            tabindex="-1"
                        >
                            <x-icon name="o-x-mark" class="h-4 w-4" />
                        </button>
                    </form>

                    <div class="!mb-0 pr-10">
                        <h3 class="text-xl font-semibold leading-tight text-base-content">
                            {{ __('ui.browse.filters') }}
                        </h3>
                        <hr class="mt-3 border-t-[length:var(--border)] border-base-content/10" />
                    </div>

                    <div class="min-h-0 flex-1 overflow-y-auto">
                        @include('livewire.browse.partials.listing-type-filter')
                    </div>
                </div>
                <form class="modal-backdrop" method="dialog">
                    <button type="button" x-on:click="$data.filtersOpen = false">
                        {{ __('ui.common.close') }}
                    </button>
                </form>
            </dialog>
        </div>

        @if ($map_view)
            <div
                id="ui-browse-events-map"
                data-browse-events-map
                data-map-features-url="{{ $mapFeaturesUrl }}"
                data-str-clear="{{ __('ui.browse.map_clear_area') }}"
                data-map-country-listings="{{ __('ui.browse.map_country_listings') }}"
                data-map-popup-details="{{ __('ui.browse.map_popup_details') }}"
                data-bbox-min-lat="{{ $min_lat ?? '' }}"
                data-bbox-max-lat="{{ $max_lat ?? '' }}"
                data-bbox-min-lng="{{ $min_lng ?? '' }}"
                data-bbox-max-lng="{{ $max_lng ?? '' }}"
                @if ($mapFocusCoords !== null)
                    data-focus-lat="{{ $mapFocusCoords[0] }}"
                    data-focus-lng="{{ $mapFocusCoords[1] }}"
                    data-focus-zoom="14"
                @endif
                wire:ignore
                wire:key="browse-events-map-root"
                x-init="$nextTick(() => window.dispatchEvent(new CustomEvent('browse-events-map:visible')))"
                class="leaflet-container z-0 mt-6 min-h-[min(70vh,640px)] h-[min(70vh,640px)] w-full overflow-hidden rounded-xl"
                data-ui="browse-events-map"
            >
                <div class="hidden" aria-hidden="true" wire:key="browse-bbox-inputs">
                    <input type="hidden" id="bbox_min_lat" value="{{ $min_lat ?? '' }}">
                    <input type="hidden" id="bbox_max_lat" value="{{ $max_lat ?? '' }}">
                    <input type="hidden" id="bbox_min_lng" value="{{ $min_lng ?? '' }}">
                    <input type="hidden" id="bbox_max_lng" value="{{ $max_lng ?? '' }}">
                </div>
            </div>
        @else
            @island(name: 'browse-listings', defer: ! ($eagerBrowseListings ?? false), always: true)
                @placeholder
                    <div
                        class="flex min-h-[12rem] items-center justify-center p-8"
                        data-ui="browse-events-listings-placeholder"
                    >
                        <span class="loading loading-spinner loading-lg text-primary" aria-hidden="true"></span>
                    </div>
                @endplaceholder

                @php
                    $listings = $this->listingsViewData();
                    $browseListings = $listings['browseListings'];
                    $browsingReturnUrl = $listings['browsingReturnUrl'];
                    $eventProgrammeActivityCounts = $listings['eventProgrammeActivityCounts'];
                    $activityDiscussionPostCounts = $listings['activityDiscussionPostCounts'];
                    $eventDiscussionPostCounts = $listings['eventDiscussionPostCounts'];
                    $interestedEventIds = $listings['interestedEventIds'];
                    $interestedActivityIds = $listings['interestedActivityIds'];
                    $participatingActivityIds = $listings['participatingActivityIds'];
                    $participatingEventIds = $listings['participatingEventIds'];
                @endphp

                <div class="relative min-h-[12rem]">
                    <x-ui.livewire-loading-overlay
                        target="previousPage,nextPage,gotoPage"
                        data-ui="browse-events-listings-loading"
                    />
                    <div
                        class="ui-browse-events-listings grid grid-cols-1 gap-4 md:grid-cols-3 md:gap-6"
                        data-ui="browse-events-listings"
                    >
                    @forelse ($browseListings as $row)
                        @php
                            $listing = $row['kind'] === 'event' ? $row['event'] : $row['activity'];
                            $discussionPostCount = $row['kind'] === 'event'
                                ? (int) ($eventDiscussionPostCounts[$listing->id] ?? 0)
                                : (int) ($activityDiscussionPostCounts[$listing->id] ?? 0);
                        @endphp
                        <div wire:key="browse-listing-{{ $row['kind'] }}-{{ $listing->id }}" class="contents">
                            <x-cards.listing-card
                                :listing="$listing"
                                :interested-ids="$row['kind'] === 'event' ? ($interestedEventIds ?? []) : ($interestedActivityIds ?? [])"
                                :return-url="$browsingReturnUrl"
                                :publicly-showable="$row['kind'] === 'activity' ? true : null"
                                :confirmed-activities-count="$row['kind'] === 'event' ? ($eventProgrammeActivityCounts[$listing->id] ?? 0) : null"
                                :discussion-post-count="$discussionPostCount"
                                :image-loading="$loop->first ? 'eager' : 'lazy'"
                                :image-fetch-priority="$loop->first ? 'high' : null"
                            />
                        </div>
                    @empty
                        <div class="col-span-full rounded-xl border border-base-300 bg-base-100 p-6 text-center opacity-80" data-ui="browse-events-empty">
                            <p>{{ __('ui.browse.no_events_or_activities') }}</p>
                            @unless ($include_past_events)
                                <p class="mt-3">
                                    <button
                                        type="button"
                                        wire:click="$set('include_past_events', true)"
                                        class="link link-primary"
                                        data-ui="browse-empty-include-past"
                                    >
                                        {{ __('ui.browse.search_past_events') }}
                                    </button>
                                </p>
                            @endunless
                            @auth
                                @if (auth()->user()?->canCreateEvents())
                                    <div class="mt-3">
                                        <a href="{{ url_with_return(route('events.create')) }}" class="link link-primary">{{ __('Create one') }}</a>
                                    </div>
                                @endif
                            @endauth
                        </div>
                    @endforelse
                    </div>
                </div>

                @if ($browseListings->hasPages())
                    <div class="ui-browse-events-pagination mx-auto rounded-xl max-w-5xl p-4 mt-10" data-ui="browse-events-pagination">
                        {{ $browseListings->links() }}
                    </div>
                @endif
            @endisland
        @endif
    </div>

    @include('livewire.partials.listing-preview-modals')
</div>

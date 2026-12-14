@php
    $d = $viewData;
    $addInterestWireMethod = $overrides?->addInterestWireMethod ?? $d->interestWireMethod;
    $removeInterestWireMethod = $overrides?->removeInterestWireMethod ?? $d->interestWireMethod;
    $timeIcon = $overrides?->timeIcon ?? 'o-calendar';
    $timeSrLabelKey = $overrides?->timeSrLabelKey ?? 'ui.browse.date_label';
    $previewDataUi = $overrides?->previewDataUi ?? $d->dataUiPrefix.'-open-preview';
    $previewLoadingDataUi = $overrides?->previewLoadingDataUi ?? $d->dataUiPrefix.'-preview-loading';
    $useEventPlanAlpinePreview = (bool) ($overrides?->useEventPlanAlpinePreview ?? false);
    $planSortable = (bool) ($overrides?->planSortable ?? false);
    $mutedCancelled = $overrides?->mutedWhenCancelled
        && $listing instanceof \App\Models\Activity
        && $listing->isCancelled();
@endphp

<article
    {{ $attributes->class([
        'ui-card ui-listing-card',
        $d->cardModifierClass,
        'card group relative z-0 isolate flex h-full flex-col',
        'opacity-60' => $isPast || $mutedCancelled,
    ]) }}
    data-ui="{{ $d->dataUiPrefix }}"
    id="ui-{{ $d->dataUiPrefix }}-{{ $d->id }}"
    @if ($isPast) data-past="1" @endif
>
    <div
        @class(['ui-listing-card__toolbar pointer-events-auto absolute right-2 top-2 z-30 flex shrink-0 items-start gap-2'])
        @if ($planSortable) wire:sort:ignore @endif
    >
        @auth
            @if ($d->showDetailsLink)
                <x-button
                    :link="$d->detailsUrl"
                    wire:navigate
                    class="ui-listing-card__tool ui-listing-card__tool--details btn btn-square h-11 w-11 min-h-11 rounded-lg"
                    :tooltip-top="$d->kind === 'activity' ? __('ui.activities.show_details') : __('ui.events.show_details')"
                    :aria-label="$d->openDetailsAriaLabel"
                    icon="o-arrow-top-right-on-square"
                    data-ui="{{ $d->dataUiPrefix }}-open-details"
                />
            @endif
            <div class="flex flex-col items-center gap-2">
                <x-ui.icon-count-badge :count="$d->interestedPeopleCount" data-ui="{{ $d->dataUiPrefix }}-interest-count">
                    @if ($d->isInterested)
                        <x-button
                            type="button"
                            wire:click.stop="{{ $removeInterestWireMethod }}({{ $d->id }})"
                            class="ui-listing-card__tool ui-listing-card__tool--interest ui-listing-card__tool--interested btn btn-square h-11 w-11 min-h-11 rounded-lg ui-action ui-action-interest-remove"
                            :tooltip-top="__('ui.interests.remove_from_interests')"
                            :aria-label="__('ui.interests.remove_from_interests')"
                            icon="s-star"
                            data-ui="{{ $d->dataUiPrefix }}-interest-remove"
                        />
                    @else
                        <x-button
                            type="button"
                            wire:click.stop="{{ $addInterestWireMethod }}({{ $d->id }})"
                            class="ui-listing-card__tool ui-listing-card__tool--interest btn btn-square h-11 w-11 min-h-11 rounded-lg ui-action ui-action-interest-add"
                            :tooltip-top="__('ui.interests.add_to_interests')"
                            :aria-label="__('ui.interests.add_to_interests')"
                            icon="o-star"
                            data-ui="{{ $d->dataUiPrefix }}-interest-add"
                        />
                    @endif
                </x-ui.icon-count-badge>
                @if (isset($editAction))
                    <div class="flex items-center justify-center">
                        {{ $editAction }}
                    </div>
                @elseif ($d->canEdit)
                    <x-button
                        :link="$d->editUrl"
                        class="ui-listing-card__tool ui-listing-card__tool--accent btn btn-square h-11 w-11 min-h-11 rounded-lg"
                        :tooltip-top="$d->editTitle"
                        :aria-label="$d->editTitle"
                        icon="o-pencil"
                        data-ui="{{ $d->dataUiPrefix }}-edit"
                    />
                @endif
            </div>
        @else
            @if ($d->showDetailsLink)
                <x-button
                    :link="$d->detailsUrl"
                    wire:navigate
                    class="ui-listing-card__tool ui-listing-card__tool--details btn btn-square h-11 w-11 min-h-11 rounded-lg"
                    :tooltip-top="$d->kind === 'activity' ? __('ui.activities.show_details') : __('ui.events.show_details')"
                    :aria-label="$d->openDetailsAriaLabel"
                    icon="o-arrow-top-right-on-square"
                    data-ui="{{ $d->dataUiPrefix }}-open-details"
                />
            @endif
        @endauth
    </div>
    <div class="ui-listing-card__surface ui-content-card flex min-h-0 flex-1 flex-col overflow-visible">
        <div class="ui-listing-card__media relative aspect-video w-full shrink-0 overflow-hidden rounded-2xl bg-transparent">
            <x-listing-card-picture
                :picture="$d->coverPicture"
                class="ui-card-media-fade absolute inset-0 block size-full object-cover"
                :loading="$imageLoading"
                :fetchpriority="$imageFetchPriority"
            />
            <div class="pointer-events-none absolute left-2 top-2 z-20 flex max-w-[calc(100%-3.5rem)] flex-row flex-wrap items-center gap-1">
                @if ($d->kindCornerLabel)
                    <span
                        class="pointer-events-none shrink-0 rounded-md border border-amber-400/35 bg-black/70 px-2 py-0.5 text-[0.65rem] font-semibold uppercase tracking-wide text-amber-100/95"
                        data-ui="{{ $d->dataUiPrefix }}-kind-label"
                    >{{ $d->kindCornerLabel }}</span>
                @endif
                @if ($d->hasActiveEnrollmentWindow)
                    <span
                        class="pointer-events-none shrink-0 rounded-md border border-accent/35 bg-black/70 px-2 py-0.5 text-[0.65rem] font-semibold uppercase tracking-wide text-accent/95"
                        data-ui="event-card-enrollment-open"
                    >{{ __('ui.events.enrollment_window_active_badge') }}</span>
                @endif
                @if ($d->kind === 'activity' && $d->hostUser)
                    @php
                        $listingHostContactTip = __('ui.common.click_for_details');
                        $listingHostBadgeClass = $overrides?->hostBadgeDataUi
                            ? 'rounded-full bg-black/70 py-0.5 pl-0.5 pr-2'
                            : 'pointer-events-auto w-fit max-w-full rounded-full bg-black/70 py-0.5 pl-0.5 pr-2';
                    @endphp
                    <div
                        class="pointer-events-auto inline-flex w-fit max-w-full"
                        @if ($overrides?->hostBadgeDataUi) data-ui="{{ $overrides->hostBadgeDataUi }}" @endif
                    >
                        @auth
                            @if ($d->hostOrganization)
                                <button
                                    type="button"
                                    wire:click.stop="$dispatch('open-organization-contact-sheet', { organizationId: {{ $d->hostOrganization->id }} })"
                                    class="ui-user-badge-contact-trigger tooltip tooltip-top ui-tooltip-elevated inline-flex w-fit max-w-full min-w-0 cursor-pointer overflow-hidden text-left"
                                    data-tip="{{ $listingHostContactTip }}"
                                    aria-label="{{ $listingHostContactTip }}"
                                    data-ui="listing-host-contact-trigger"
                                >
                                    <x-user-badge
                                        :user="$d->hostUser"
                                        :organization="$d->hostOrganization"
                                        size="sm"
                                        nameClass="truncate text-xs font-medium text-amber-50"
                                        class="{{ $listingHostBadgeClass }}"
                                        :contact-popover="false"
                                    />
                                </button>
                            @else
                                <button
                                    type="button"
                                    wire:click.stop="$dispatch('open-user-contact-sheet', { userId: {{ $d->hostUser->id }}, contextActivityId: {{ $d->id }} })"
                                    class="ui-user-badge-contact-trigger tooltip tooltip-top ui-tooltip-elevated inline-flex w-fit max-w-full min-w-0 cursor-pointer overflow-hidden text-left"
                                    data-tip="{{ $listingHostContactTip }}"
                                    aria-label="{{ $listingHostContactTip }}"
                                    data-ui="listing-host-contact-trigger"
                                >
                                    <x-user-badge
                                        :user="$d->hostUser"
                                        size="sm"
                                        nameClass="truncate text-xs font-medium text-amber-50"
                                        class="{{ $listingHostBadgeClass }}"
                                        :contact-popover="false"
                                    />
                                </button>
                            @endif
                        @else
                            <x-user-badge
                                :user="$d->hostUser"
                                :organization="$d->hostOrganization"
                                size="sm"
                                nameClass="truncate text-xs font-medium text-amber-50"
                                class="{{ $listingHostBadgeClass }}"
                                :contact-popover="false"
                            />
                        @endauth
                    </div>
                @endif
            </div>
        </div>
        <div class="relative flex min-h-0 flex-1 flex-col px-3 pb-2">
            <h3 class="min-w-0 text-lg font-bold leading-snug text-neutral sm:text-xl">
                <span class="ui-link ui-link-title block truncate" data-ui="{{ $d->dataUiPrefix }}-title-link">{{ $d->name }}</span>
            </h3>
            @if ($listing instanceof \App\Models\Activity && $listing->isCancelled())
                <div class="mt-1">
                    <span class="badge badge-warning">{{ __('ui.activities.cancelled_badge') }}</span>
                </div>
            @endif
            @php
                $showWaitlistCount = $d->kind === 'activity' && $d->waitlistCount > 0;
                $showDiscussionOnMetaRow = $d->kind === 'activity' && $d->discussionPostCount > 0;
                $showMetaCounts = $d->showParticipants || $showWaitlistCount;
            @endphp
            <dl class="mt-3 mb-3 min-h-0 flex-1 space-y-2.5 text-sm">
                @if ($d->timeSummary !== '')
                    <div class="flex gap-2" @if ($showMetaCounts) data-ui="browse-card-participants" @endif>
                        <dt class="sr-only">{{ __($timeSrLabelKey) }}</dt>
                        <dd class="flex min-w-0 flex-1 flex-wrap items-center gap-x-4 gap-y-1 text-base-content">
                            <span class="inline-flex min-w-0 items-start gap-2">
                                <x-icon :name="$timeIcon" class="mt-0.5 h-4 w-4 shrink-0 text-primary" />
                                <span class="min-w-0 leading-snug">
                                    {{ $d->timeSummary }}
                                </span>
                            </span>
                            @if ($d->showParticipants)
                                <span class="inline-flex min-w-0 items-center gap-2">
                                    <x-icon name="o-users" class="h-4 w-4 shrink-0 text-primary" />
                                    <span class="sr-only">{{ __('ui.browse.participants_count') }}</span>
                                    <span class="min-w-0 leading-snug tabular-nums">
                                        @if ($d->participantsMax !== null)
                                            {{ __('ui.browse.participants_filled_max', ['filled' => $d->participantsFilled, 'max' => $d->participantsMax]) }}
                                        @else
                                            {{ $d->participantsFilled }}
                                        @endif
                                    </span>
                                </span>
                            @endif
                            @if ($showWaitlistCount)
                                <span class="inline-flex min-w-0 items-center gap-2" data-ui="browse-card-waitlist-count">
                                    <x-icon name="o-queue-list" class="h-4 w-4 shrink-0 text-primary" />
                                    <span class="sr-only">{{ __('ui.browse.waitlist_count') }}</span>
                                    <span class="min-w-0 leading-snug tabular-nums">{{ $d->waitlistCount }}</span>
                                </span>
                            @endif
                            @if ($d->showParticipants && $showDiscussionOnMetaRow)
                                <span class="inline-flex min-w-0 items-center gap-2" data-ui="browse-card-discussion-count">
                                    <x-icon name="o-chat-bubble-left-right" class="h-4 w-4 shrink-0 text-primary" />
                                    <span class="sr-only">{{ __('ui.browse.discussion_messages_count') }}</span>
                                    <span class="min-w-0 leading-snug tabular-nums">{{ $d->discussionPostCount }}</span>
                                </span>
                            @endif
                        </dd>
                    </div>
                @elseif ($showMetaCounts)
                    <div class="flex gap-2" data-ui="browse-card-participants">
                        <dt class="sr-only">{{ __('ui.browse.participants_count') }}</dt>
                        <dd class="flex min-w-0 flex-1 flex-wrap items-center gap-x-4 gap-y-1 text-base-content">
                            @if ($d->showParticipants)
                                <span class="inline-flex min-w-0 items-center gap-2">
                                    <x-icon name="o-users" class="h-4 w-4 shrink-0 text-primary" />
                                    <span class="min-w-0 leading-snug tabular-nums">
                                        @if ($d->participantsMax !== null)
                                            {{ __('ui.browse.participants_filled_max', ['filled' => $d->participantsFilled, 'max' => $d->participantsMax]) }}
                                        @else
                                            {{ $d->participantsFilled }}
                                        @endif
                                    </span>
                                </span>
                            @endif
                            @if ($showWaitlistCount)
                                <span class="inline-flex min-w-0 items-center gap-2" data-ui="browse-card-waitlist-count">
                                    <x-icon name="o-queue-list" class="h-4 w-4 shrink-0 text-primary" />
                                    <span class="sr-only">{{ __('ui.browse.waitlist_count') }}</span>
                                    <span class="min-w-0 leading-snug tabular-nums">{{ $d->waitlistCount }}</span>
                                </span>
                            @endif
                            @if ($d->showParticipants && $showDiscussionOnMetaRow)
                                <span class="inline-flex min-w-0 items-center gap-2" data-ui="browse-card-discussion-count">
                                    <x-icon name="o-chat-bubble-left-right" class="h-4 w-4 shrink-0 text-primary" />
                                    <span class="sr-only">{{ __('ui.browse.discussion_messages_count') }}</span>
                                    <span class="min-w-0 leading-snug tabular-nums">{{ $d->discussionPostCount }}</span>
                                </span>
                            @endif
                        </dd>
                    </div>
                @endif
                @if ($d->locationSummary !== '' || $d->locationPlaces !== [])
                    <div class="relative z-20 flex gap-2 pointer-events-auto">
                        <dt class="sr-only">{{ __('ui.browse.location_label') }}</dt>
                        <dd class="flex min-w-0 flex-1 gap-2 text-base-content">
                            <x-icon name="o-map-pin" class="mt-0.5 h-4 w-4 shrink-0 text-primary" />
                            @if ($overrides?->locationPlainText ?? false)
                                <span class="min-w-0 leading-snug">{{ $d->locationSummary }}</span>
                            @else
                                <x-browse.place-search-links
                                    :places="$d->locationPlaces"
                                    :fallback="$d->locationSummary"
                                />
                            @endif
                        </dd>
                    </div>
                @endif
                @if ($d->parentEventName !== null && $d->parentEventUrl !== null)
                    <div class="relative z-20 flex gap-2 pointer-events-auto" data-ui="activity-card-parent-event">
                        <dt class="sr-only">{{ __('ui.browse.parent_event') }}</dt>
                        <dd class="flex min-w-0 flex-1 gap-2 text-base-content">
                            <x-icon name="o-calendar-days" class="mt-0.5 h-4 w-4 shrink-0 text-primary" />
                            <span class="min-w-0 leading-snug">
                                <a
                                    href="{{ $d->parentEventUrl }}"
                                    wire:navigate
                                    class="link link-primary break-words"
                                    data-ui="activity-card-parent-event-link"
                                >{{ $d->parentEventName }}</a>
                            </span>
                        </dd>
                    </div>
                @endif
                @if ($d->seriesName !== null && $d->seriesUrl !== null)
                    @php
                        $seriesLabelKey = $d->kind === 'activity'
                            ? 'ui.browse.activity_series'
                            : 'ui.browse.event_series';
                        $seriesNameKey = $d->kind === 'activity'
                            ? 'ui.browse.activity_series_label'
                            : 'ui.browse.event_series_label';
                    @endphp
                    <div class="relative z-20 flex gap-2 pointer-events-auto" data-ui="{{ $d->dataUiPrefix }}-series">
                        <dt class="sr-only">{{ __($seriesLabelKey) }}</dt>
                        <dd class="flex min-w-0 flex-1 gap-2 text-base-content">
                            <x-icon name="o-rectangle-stack" class="mt-0.5 h-4 w-4 shrink-0 text-primary" />
                            <span class="min-w-0 leading-snug">
                                <a
                                    href="{{ $d->seriesUrl }}"
                                    wire:navigate
                                    class="link link-primary break-words"
                                    data-ui="{{ $d->dataUiPrefix }}-series-link"
                                >{{ __($seriesNameKey, ['name' => $d->seriesName]) }}</a>
                            </span>
                        </dd>
                    </div>
                @endif
                @if ($d->kind === 'event' && $d->discussionPostCount > 0)
                    <div class="flex gap-2" data-ui="browse-card-discussion-count">
                        <dt class="sr-only">{{ __('ui.browse.discussion_messages_count') }}</dt>
                        <dd class="flex min-w-0 flex-1 gap-2 text-base-content">
                            <x-icon name="o-chat-bubble-left-right" class="mt-0.5 h-4 w-4 shrink-0 text-primary" />
                            <span class="min-w-0 leading-snug tabular-nums">{{ $d->discussionPostCount }}</span>
                        </dd>
                    </div>
                @endif
            </dl>
            @if (isset($afterMeta))
                <div class="relative z-20 mb-3 space-y-2 text-sm pointer-events-none">
                    {{ $afterMeta }}
                </div>
            @endif
        </div>
        @if ($d->badgeItems !== [])
            <div class="relative z-20 p-4 pointer-events-auto">
                <x-ui.activity-badge-group
                    :items="$d->badgeItems"
                    class="!my-0 gap-2"
                    :data-ui="$d->badgeGroupDataUi"
                />
            </div>
        @endif
        @if ($useEventPlanAlpinePreview)
            <button
                type="button"
                x-on:click="if (document.body.classList.contains('sorting')) { $event.preventDefault(); $event.stopPropagation(); return }; $el.setAttribute('data-loading', 'true'); $dispatch('open-event-activity-preview', { activityId: {{ $d->id }} })"
                @class([
                    'peer absolute inset-0 z-10 block rounded-2xl motion-reduce:transition-none data-loading:cursor-wait',
                    'cursor-pointer bg-transparent ring-inset ring-primary/0 transition duration-200 group-hover:ring-2 group-hover:ring-primary/25 active:bg-primary/[0.08] active:ring-2 active:ring-primary/40' => ! $planSortable,
                    'cursor-grab bg-transparent ring-0 active:cursor-grabbing active:bg-transparent' => $planSortable,
                ])
                aria-label="{{ $d->openAriaLabel }}"
                data-ui="{{ $previewDataUi }}"
            ></button>
            <div
                @class(['pointer-events-none absolute inset-0 z-[15] flex items-center justify-center rounded-2xl bg-base-100/60 backdrop-blur-[1px] not-peer-data-loading:hidden'])
                @if ($planSortable) wire:sort:ignore @endif
                aria-live="polite"
                role="status"
                data-ui="{{ $previewLoadingDataUi }}"
            >
                <span class="sr-only">{{ __('ui.common.loading') }}</span>
                <span class="loading loading-spinner loading-lg text-primary" aria-hidden="true"></span>
            </div>
        @else
            <button
                type="button"
                @if ($d->kind === 'activity')
                    x-on:click="$el.setAttribute('data-loading', 'true'); $dispatch('open-listing-activity-preview', { activityId: {{ $d->id }} })"
                @else
                    x-on:click="$el.setAttribute('data-loading', 'true'); $dispatch('open-listing-event-preview', { eventId: {{ $d->id }} })"
                @endif
                class="peer absolute inset-0 z-10 block cursor-pointer rounded-2xl bg-transparent motion-reduce:transition-none data-loading:cursor-wait"
                aria-label="{{ $d->openAriaLabel }}"
                data-ui="{{ $previewDataUi }}"
            ></button>
            <div
                class="pointer-events-none absolute inset-0 z-[15] flex items-center justify-center rounded-2xl bg-base-100/50 backdrop-blur-[1px] not-peer-data-loading:hidden"
                aria-live="polite"
                role="status"
                data-ui="{{ $previewLoadingDataUi }}"
            >
                <span class="sr-only">{{ __('ui.common.loading') }}</span>
                <span class="loading loading-spinner loading-lg text-primary" aria-hidden="true"></span>
            </div>
        @endif
    </div>
</article>

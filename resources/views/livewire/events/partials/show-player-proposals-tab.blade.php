<div
    wire:key="event-show-player-proposals-{{ $organizerProposalRefreshTick }}-{{ $pendingGroups->count() }}-{{ $ignoredOnlyGroups->count() }}"
    class="p-4 sm:p-6"
    data-ui="event-show-player-proposals"
>
    @if ($pendingGroups->isNotEmpty())
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <h3 class="text-lg font-semibold text-base-content">{{ __('ui.player_proposals.pending_title') }}</h3>
            @if ($ignoredOnlyGroups->isNotEmpty())
                <x-button
                    type="button"
                    class="btn-ghost btn-sm"
                    wire:click="toggleIgnoredGroups"
                    data-ui="event-show-player-proposals-toggle-ignored"
                >
                    {{ $showIgnoredGroups ? __('ui.events.hide_ignored_proposals') : __('ui.events.show_ignored_proposals') }}
                </x-button>
            @endif
        </div>
        <ul class="space-y-4">
            @foreach ($pendingGroups as $group)
                @php
                    $tag = $group->tag;
                    $tagLabel = $tag?->displayLabel() ?? __('ui.player_proposals.game_request');
                @endphp
                <li class="rounded-xl border border-primary/25 bg-base-200/40 p-4 sm:p-6">
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                        <div class="min-w-0 flex-1 space-y-3">
                            <h4 class="text-lg font-semibold text-base-content">{{ $tagLabel }}</h4>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($group->pending as $proposal)
                                    @if ($proposal->creator)
                                        <x-user-badge
                                            :user="$proposal->creator"
                                            size="sm"
                                            :contact-wire-key="'player-proposal-'.$proposal->id"
                                        />
                                    @endif
                                @endforeach
                            </div>
                            <p class="text-sm text-base-content/70">
                                {{ trans_choice('ui.player_proposals.requesters_count', $group->pending->count(), ['count' => $group->pending->count()]) }}
                            </p>
                        </div>
                        <div class="flex shrink-0 flex-wrap gap-2">
                            <x-button
                                type="button"
                                class="btn-primary btn-sm"
                                wire:click="scheduleForGameGroup({{ (int) $group->tag_id }})"
                                data-ui="event-show-player-proposal-schedule"
                            >
                                {{ __('ui.player_proposals.schedule_activity') }}
                            </x-button>
                            <x-button
                                type="button"
                                class="btn-outline btn-sm"
                                wire:click="ignoreGameGroup({{ (int) $group->tag_id }})"
                            >
                                {{ __('ui.events.ignore') }}
                            </x-button>
                            <x-button
                                type="button"
                                class="btn-outline btn-error btn-sm"
                                wire:click="rejectGameGroup({{ (int) $group->tag_id }})"
                            >
                                {{ __('ui.events.reject') }}
                            </x-button>
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($showIgnoredGroups && $ignoredOnlyGroups->isNotEmpty())
        <div class="@if ($pendingGroups->isNotEmpty()) mt-8 @endif">
            <h3 class="mb-4 text-lg font-semibold text-base-content/80">{{ __('ui.player_proposals.ignored_title') }}</h3>
            <ul class="space-y-4">
                @foreach ($ignoredOnlyGroups as $group)
                    @php
                        $tagLabel = $group->tag?->displayLabel() ?? __('ui.player_proposals.game_request');
                    @endphp
                    <li class="rounded-xl border border-base-300 bg-base-200/30 p-4 opacity-90">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div class="min-w-0">
                                <h4 class="font-medium">{{ $tagLabel }}</h4>
                                <p class="text-sm text-base-content/60">
                                    {{ trans_choice('ui.player_proposals.requesters_count', $group->ignored->count(), ['count' => $group->ignored->count()]) }}
                                </p>
                            </div>
                            <div class="flex gap-2">
                                <x-button
                                    type="button"
                                    class="btn-sm btn-ghost"
                                    wire:click="unignoreGameGroup({{ (int) $group->tag_id }})"
                                >
                                    {{ __('ui.events.unignore') }}
                                </x-button>
                                <x-button
                                    type="button"
                                    class="btn-primary btn-sm"
                                    wire:click="scheduleForGameGroup({{ (int) $group->tag_id }})"
                                >
                                    {{ __('ui.player_proposals.schedule_activity') }}
                                </x-button>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($pendingGroups->isEmpty() && (! $showIgnoredGroups || $ignoredOnlyGroups->isEmpty()))
        <p class="text-sm text-base-content/70">{{ __('ui.player_proposals.inbox_empty') }}</p>
    @endif
</div>
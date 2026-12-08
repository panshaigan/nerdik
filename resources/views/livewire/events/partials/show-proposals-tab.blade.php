<div
    id="ui-event-show-pending-proposals"
    wire:key="event-show-pending-proposals-{{ $organizerProposalRefreshTick }}-{{ $pendingProposals->count() }}"
    class="ui-event-show-pending-proposals p-4 sm:p-6"
    data-ui="event-show-pending-proposals"
>
    <h3 class="mb-4 text-lg font-semibold text-base-content">{{ __('ui.events.pending_proposals') }}</h3>
    <ul class="divide-y divide-primary/15">
        @foreach ($pendingProposals as $proposal)
            @php
                $pa = $proposal->activity;
                $durationLabel = format_activity_duration_compact($pa->duration_in_minutes);
                $proposalBadgeItems = $proposalBadgeItemsByProposalId[(int) $proposal->id] ?? [];
            @endphp
            <li class="mb-3 space-y-3 rounded-xl border border-primary/25 bg-base-200/40 p-4 sm:p-6">
                @php
                    $freeSlots = $freeSlotsAllForProposals->filter(fn ($s) => $s->fitsProposalActivity($pa))->values();
                @endphp
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between sm:gap-4">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                            <span class="relative inline-block min-w-0 max-w-full">
                                <button
                                    type="button"
                                    wire:click.preserve-scroll="openActivityPreview({{ (int) $pa->id }})"
                                    class="link link-primary min-w-0 break-words text-left text-lg font-medium"
                                    data-ui="event-show-proposal-open-activity-preview"
                                >
                                    {{ $pa->name }}
                                </button>
                            </span>
                            @if ($proposal->creator !== null)
                                <span class="text-sm text-base-content/70">{{ __('ui.common.by') }}</span>
                                <x-user-badge
                                    :user="$proposal->creator"
                                    size="sm"
                                    name-class="text-sm font-medium text-base-content/80"
                                    class="min-w-0 max-w-full"
                                    :contact-wire-key="'event-proposal-'.$proposal->id"
                                />
                            @endif
                        </div>
                    </div>
                    <div
                        class="flex w-full min-w-0 flex-col gap-2 sm:w-auto sm:min-w-[12rem] sm:max-w-[min(100%,28rem)] sm:shrink sm:flex-row sm:items-center sm:justify-end sm:gap-2"
                        data-ui="event-show-proposal-actions"
                    >
                        @if ($freeSlotsAllForProposals->isEmpty())
                            <span class="min-w-0 text-sm text-base-content/55 sm:flex-1">{{ __('ui.events.no_free_slots') }}</span>
                        @elseif ($freeSlots->isEmpty())
                            <span class="min-w-0 text-sm text-base-content/55 sm:flex-1">{{ __('ui.events.no_compatible_slots') }}</span>
                        @else
                            @php
                                $acceptSlotSelectOptions = $freeSlots->map(fn ($s) => [
                                    'id' => $s->id,
                                    'name' => $s->proposalAcceptOptionLabel(),
                                    'short' => (string) $s->name,
                                ])->values()->all();
                            @endphp
                            <div
                                class="w-full min-w-0 sm:flex-1"
                                wire:key="proposal-accept-{{ $proposal->id }}"
                                data-ui="event-show-proposal-slot-select"
                            >
                                <label class="select select-sm w-full min-w-0">
                                    <select
                                        wire:model="proposalAcceptSlotId.{{ $proposal->id }}"
                                        class="w-full min-w-0"
                                        data-ui="event-show-proposal-slot-native"
                                        x-data="{
                                            applyOpenLabels() {
                                                for (const option of this.$el.options) {
                                                    const full = option.dataset.full;
                                                    if (full) {
                                                        option.textContent = full;
                                                    }
                                                }
                                            },
                                            applyClosedLabels() {
                                                for (const option of this.$el.options) {
                                                    const full = option.dataset.full;
                                                    const short = option.dataset.short;
                                                    if (! full) {
                                                        continue;
                                                    }
                                                    option.textContent = option.selected && short ? short : full;
                                                }
                                            },
                                        }"
                                        x-init="applyClosedLabels()"
                                        x-on:focus="applyOpenLabels()"
                                        x-on:mousedown="applyOpenLabels()"
                                        x-on:blur="applyClosedLabels()"
                                        x-on:change="applyClosedLabels()"
                                    >
                                        <option
                                            value=""
                                            data-full="{{ __('ui.events.choose_slot_or_auto') }}"
                                            data-short="{{ __('ui.events.choose_slot_or_auto') }}"
                                        >
                                            {{ __('ui.events.choose_slot_or_auto') }}
                                        </option>
                                        @foreach ($acceptSlotSelectOptions as $acceptSlotOption)
                                            <option
                                                value="{{ $acceptSlotOption['id'] }}"
                                                data-full="{{ $acceptSlotOption['name'] }}"
                                                data-short="{{ $acceptSlotOption['short'] }}"
                                            >
                                                {{ $acceptSlotOption['name'] }}
                                            </option>
                                        @endforeach
                                    </select>
                                </label>
                                @error('proposalAcceptSlot.'.$proposal->id)
                                    <div class="text-error">{{ $message }}</div>
                                @enderror
                            </div>
                        @endif
                        <div class="flex shrink-0 items-center gap-2" data-ui="event-show-proposal-action-buttons">
                            @if (! $freeSlotsAllForProposals->isEmpty() && ! $freeSlots->isEmpty())
                                <x-button
                                    type="button"
                                    class="btn-success btn-square btn-sm shrink-0 tooltip tooltip-top"
                                    :tooltip="__('ui.events.accept')"
                                    :aria-label="__('ui.events.accept')"
                                    wire:click="acceptPendingProposal({{ $proposal->id }})"
                                    wire:loading.attr="disabled"
                                    data-ui="event-show-proposal-accept"
                                >
                                    <span class="sr-only">{{ __('ui.events.accept') }}</span>
                                    <x-icon name="o-check" class="h-5 w-5" />
                                </x-button>
                            @endif
                            <x-button
                                type="button"
                                class="btn-error btn-square btn-sm shrink-0 tooltip tooltip-top"
                                :tooltip="__('ui.events.reject')"
                                :aria-label="__('ui.events.reject')"
                                wire:click="rejectPendingProposal({{ $proposal->id }})"
                                wire:loading.attr="disabled"
                                data-ui="event-show-proposal-reject"
                            >
                                <span class="sr-only">{{ __('ui.events.reject') }}</span>
                                <x-icon name="o-x-mark" class="h-5 w-5" />
                            </x-button>
                            <x-button
                                type="button"
                                class="btn-ghost btn-square btn-sm shrink-0 tooltip tooltip-top"
                                :tooltip="__('ui.events.ignore')"
                                :aria-label="__('ui.events.ignore')"
                                wire:click="ignorePendingProposal({{ $proposal->id }})"
                                wire:loading.attr="disabled"
                                data-ui="event-show-proposal-ignore"
                            >
                                <span class="sr-only">{{ __('ui.events.ignore') }}</span>
                                <x-icon name="o-eye-slash" class="h-5 w-5" />
                            </x-button>
                        </div>
                    </div>
                </div>
                <x-ui.activity-badge-group
                    :items="$proposalBadgeItems"
                    class="mt-0.5"
                    data-ui="event-show-proposal-badge-group"
                />
                <div class="space-y-1.5 min-w-0">
                    @if ($durationLabel !== null || filled($pa->max_participants))
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 text-sm">
                            @if ($durationLabel !== null)
                                <span class="inline-flex shrink-0 items-center gap-1.5 text-base-content/70" title="{{ __('ui.activities.show_duration') }}">
                                    <x-icon name="o-clock" class="h-4 w-4 shrink-0 text-base-content/50" />
                                    <span class="tabular-nums">{{ $durationLabel }}</span>
                                </span>
                            @endif
                            @if (filled($pa->max_participants))
                                <span class="inline-flex shrink-0 items-center gap-1.5 tabular-nums text-base-content/60" title="{{ __('ui.activities.max_participants') }}">
                                    <x-icon name="o-users" class="h-4 w-4 shrink-0" />
                                    <span>{{ $pa->max_participants }}</span>
                                </span>
                            @endif
                        </div>
                    @endif
                    @if ($proposal->proposedSlots->isNotEmpty())
                        <p class="text-sm text-base-content/80">
                            <span class="font-medium text-base-content">{{ __('ui.events.preferred_slots') }}:</span>
                            {{ $proposal->proposedSlots->pluck('name')->join(', ') }}
                        </p>
                    @endif
                    @if ($proposal->preferred_start_time)
                        <p class="text-sm text-base-content/80">
                            <span class="font-medium text-base-content">{{ __('ui.events.preferred_time') }}:</span>
                            {{ format_in_user_tz($proposal->preferred_start_time) }}
                        </p>
                    @endif
                </div>
            </li>
        @endforeach
    </ul>
</div>

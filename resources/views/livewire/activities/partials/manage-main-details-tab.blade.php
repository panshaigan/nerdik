<div>
    @if ($showPastActivityPrefillPicker ?? false)
        <div
            class="mb-4"
            data-past-activity-prefill-autocomplete
            data-ui="activity-past-prefill"
            wire:key="past-activity-prefill-{{ $past_activity_prefill_activity_id ?: 'none' }}"
            @if ($past_activity_prefill_activity_id)
                data-past-activity-prefill-locked
            @endif
        >
            <div class="relative min-w-0">
                <x-input
                    id="past_activity_prefill_search"
                    class="ui-field ui-field-past-activity-prefill"
                    :label="__('ui.activities.start_from_past_activity')"
                    wire:model="past_activity_prefill_label"
                    type="text"
                    autocomplete="off"
                    data-past-activity-prefill-input
                    aria-autocomplete="list"
                    aria-expanded="false"
                    aria-controls="past-activity-prefill-suggestions-popup"
                    :placeholder="__('ui.activities.past_activity_prefill_placeholder')"
                    :readonly="(bool) $past_activity_prefill_activity_id"
                    :clearable="false"
                    :omit-error="true"
                    icon="o-clock"
                    inline
                />
                <div
                    id="past-activity-prefill-suggestions-popup"
                    class="absolute inset-x-0 top-full z-20 mt-1 hidden max-h-56 w-full min-w-0 overflow-y-auto rounded-lg border border-base-300 bg-base-100 py-1 shadow-lg"
                    data-past-activity-prefill-popup
                    wire:ignore
                    role="listbox"
                ></div>
            </div>
            @if ($past_activity_prefill_activity_id)
                <div class="mt-2 flex justify-end">
                    <button
                        type="button"
                        class="btn btn-ghost btn-xs text-base-content/70"
                        wire:click="clearPastActivityPrefill"
                        data-ui="activity-past-prefill-clear"
                    >
                        {{ __('ui.activities.past_activity_prefill_clear_action') }}
                    </button>
                </div>
            @endif
        </div>
    @endif

    <div class="grid min-w-0 gap-4 sm:grid-cols-2">
        <div class="min-w-0">
            <x-input
                wire:model="name"
                label="{{ __('ui.activities.name') }}"
                placeholder="{{ __('ui.activities.name') }}"
                type="text"
                error-field="name"
                required
                autocomplete="off"
                data-activity-name-input
                icon="o-bookmark"
                inline
            />
        </div>

        <div class="min-w-0">
            <x-select
                id="activity_type_id"
                wire:model.live="activity_type_id"
                :label="__('ui.activities.type')"
                error-field="activity_type_id"
                required
                :options="$activityTypes->map(fn ($type) => [
                    'id' => $type->id,
                    'name' => __('ui.activities.types.'.$type->slug),
                ])->values()->all()"
                :placeholder="__('ui.activities.choose_type')"
                placeholder-value=""
                icon="o-squares-2x2"
                inline
            />
        </div>

        <div class="relative min-w-0">
            <input type="hidden" wire:model="organization_id" data-activity-org-id />
            <x-input
                wire:model="organization_name"
                label="{{ __('ui.events.form_organization') }}"
                placeholder="{{ __('ui.events.form_organization_optional') }}"
                type="text"
                error-field="organization_name"
                autocomplete="off"
                data-activity-org-input
                aria-autocomplete="list"
                aria-expanded="false"
                aria-controls="activity-org-suggestions-popup"
                icon="o-building-office-2"
                inline
            />
            <div id="activity-org-suggestions-popup"
                 class="absolute inset-x-0 top-full z-20 mt-1 hidden max-h-56 w-full min-w-0 overflow-y-auto rounded-lg border border-base-300 bg-base-100 py-1 shadow-lg"
                 data-activity-org-popup
                 wire:ignore
                 role="listbox"></div>
            <x-field-error :messages="$errors->get('organization_id')" class="mt-2" />
            <x-field-error :messages="$errors->get('organization_name')" class="mt-2" />
        </div>

        <div class="relative min-w-0">
            <input type="hidden" wire:model="activity_series_id" data-activity-series-id />
            <x-input
                wire:model="activity_series_name"
                label="{{ __('ui.activities.form_activity_series') }}"
                placeholder="{{ __('ui.activities.form_activity_series_optional') }}"
                type="text"
                error-field="activity_series_name"
                autocomplete="off"
                data-activity-series-input
                aria-autocomplete="list"
                aria-expanded="false"
                aria-controls="activity-series-suggestions-popup"
                icon="o-rectangle-stack"
                inline
            />
            <div id="activity-series-suggestions-popup"
                 class="absolute inset-x-0 top-full z-20 mt-1 hidden max-h-56 w-full min-w-0 overflow-y-auto rounded-lg border border-base-300 bg-base-100 py-1 shadow-lg"
                 data-activity-series-popup
                 wire:ignore
                 role="listbox"></div>
            <x-field-error :messages="$errors->get('activity_series_id')" class="mt-2" />
            <x-field-error :messages="$errors->get('activity_series_name')" class="mt-2" />
        </div>

        <div class="ui-tile-empty min-w-0 rounded-2xl p-4 sm:p-8 sm:col-span-2">
            <div class="grid min-w-0 grid-cols-1 gap-4 space-y-4 md:grid-cols-1">
                <x-range-dual
                    wire:key="participants-range-{{ $participantsMaxLimit }}"
                    class="min-w-0"
                    :label="__('ui.activities.participants')"
                    min-wire-model="min_participants"
                    max-wire-model="max_participants"
                    :min-limit="1"
                    :max-limit="$participantsMaxLimit"
                    :step="1"
                    range-class="range-xs"
                />

                <x-range-dual
                    wire:key="age-range"
                    class="min-w-0"
                    :label="__('ui.activities.age')"
                    min-wire-model="minimum_age"
                    max-wire-model="maximum_age"
                    :min-limit="1"
                    :max-limit="18"
                    :step="1"
                    range-class="range-xs"
                />

                <div
                    x-data="{
                        value: @entangle('duration_in_minutes'),
                        localValue: 30,
                        min: 30,
                        max: 720,
                        step: 30,
                        hoursShort: @js(__('ui.activities.duration_hours_short')),
                        minutesShort: @js(__('ui.activities.duration_minutes_short')),
                        snapToStep(raw, min, max, step) {
                            const snapped = Math.round((raw - min) / step) * step + min;
                            return Math.min(max, Math.max(min, snapped));
                        },
                        coerceSliderValue(wire) {
                            if (wire !== null && wire !== '') {
                                return Number(wire);
                            }
                            return this.snapToStep((this.min + this.max) / 2, this.min, this.max, this.step);
                        },
                        formatDuration() {
                            const v = Number(this.localValue);
                            const h = Math.floor(v / 60);
                            const m = v % 60;
                            let parts = [];
                            if (h > 0) {
                                parts.push(`${h}${this.hoursShort}`);
                            }
                            if (m > 0) {
                                parts.push(`${m}${this.minutesShort}`);
                            }
                            return parts.join(' ') || `0${this.hoursShort}`;
                        },
                        onSliderInput() {
                            this.value = Number(this.localValue);
                        },
                        init() {
                            this.$nextTick(() => {
                                this.localValue = this.coerceSliderValue(this.value);
                                this.$watch('value', (v) => {
                                    if (v !== null && v !== '') {
                                        this.localValue = Number(v);
                                    }
                                });
                            });
                        },
                    }"
                    class="min-w-0 space-y-1"
                >
                    <label class="text-sm font-medium flex justify-between">
                        <span>
                            {{ __('ui.activities.duration_in_minutes') }}:
                            <span class="font-semibold" x-text="formatDuration()"></span>
                        </span>
                    </label>
                    <x-range
                        x-model.number="localValue"
                        @input="onSliderInput()"
                        min="30"
                        max="720"
                        step="30"
                        class="range-xs w-full"
                    />
                </div>

                @if ($max_participants !== null)
                <div
                    x-data="{
                        value: @entangle('cancellation_deadline_in_hours'),
                        localValue: 0,
                        min: 0,
                        max: 48,
                        step: 1,
                        noneLabel: @js(__('ui.common.none')),
                        dayLabel: @js(__('ui.activities.duration_day')),
                        daysLabel: @js(__('ui.activities.duration_days')),
                        hoursShort: @js(__('ui.activities.duration_hours_short')),
                        snapToStep(raw, min, max, step) {
                            const snapped = Math.round((raw - min) / step) * step + min;
                            return Math.min(max, Math.max(min, snapped));
                        },
                        coerceSliderValue(wire) {
                            if (wire !== null && wire !== '') {
                                return this.snapToStep(Number(wire), this.min, this.max, this.step);
                            }
                            return 0;
                        },
                        formatDeadline() {
                            const v = Number(this.localValue);
                            if (v === 0) {
                                return this.noneLabel;
                            }
                            let parts = [];
                            if (v >= 24) {
                                const days = Math.floor(v / 24);
                                parts.push(`${days} ${days === 1 ? this.dayLabel : this.daysLabel}`);
                            }
                            if (v % 24 > 0) {
                                parts.push(`${v % 24}${this.hoursShort}`);
                            }
                            return parts.join(' ');
                        },
                        onSliderInput() {
                            const v = Number(this.localValue);
                            this.value = v === 0 ? null : v;
                        },
                        init() {
                            this.$nextTick(() => {
                                this.localValue = this.coerceSliderValue(this.value);
                                this.$watch('value', (v) => {
                                    this.localValue = this.coerceSliderValue(v);
                                });
                            });
                        },
                    }"
                    class="min-w-0 space-y-1"
                >
                    <label class="flex min-w-0 justify-between gap-2 text-sm font-medium">
                        <span class="min-w-0">
                            {{ __('ui.activities.cancellation_deadline_in_hours') }}:
                            <span class="font-semibold" x-text="formatDeadline()"></span>
                        </span>
                        <x-popover class="shrink-0 transition-none">
                            <x-slot:trigger>
                                <x-icon name="o-information-circle" class="" :popover="__('ui.activities.cancellation_deadline_description')"/>
                            </x-slot:trigger>
                            <x-slot:content class="!z-[100]">
                                {{ __('ui.activities.cancellation_deadline_description') }}
                            </x-slot:content>
                        </x-popover>
                    </label>
                    <x-range
                        x-model.number="localValue"
                        @input="onSliderInput()"
                        min="0"
                        max="48"
                        step="1"
                        class="range-xs w-full"
                    />
                </div>
                @endif
            </div>
        </div>
    </div>
</div>

<div class="pt-6">
    <x-editor
        id="activity-description-editor"
        wire:model="description"
        :gpl-license="true"
    />
    <x-field-error :messages="$errors->get('description')" class="mt-2" />
</div>

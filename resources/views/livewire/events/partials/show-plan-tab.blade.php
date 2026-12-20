{{-- Plan meta SSR (description / LCP) stays outside the deferred slots island. --}}
<div class="p-0 sm:p-6" data-ui="event-show-plan-panel">
    @php
        $hasEventDescription = filled(rich_text_excerpt($event->description));
        $hasEnrollmentWindows = $event->enrollmentWindows->isNotEmpty();
        $hasEntityLinks = $event->links->isNotEmpty() || ($canManageEvent ?? false);
        $proposeReturnPath = route('events.show', ['event' => $event, 'tab' => 'plan'], false);
    @endphp

    @if ($hasEventDescription || $hasEnrollmentWindows || $hasEntityLinks)
        <div class="py-2" data-ui="event-show-plan-meta">
            <x-collapse
                class="border border-primary/25 bg-base-200/40"
                separator
                :open="! $activeEnrollmentWindow"
                data-ui="event-show-plan-info"
            >
                <x-slot:heading>
                    <span class="inline-flex flex-wrap items-center gap-2">
                        <span class="text-base font-semibold text-base-content">{{ __('ui.events.show_info') }}</span>
                        @if ($activeEnrollmentWindow)
                            <span class="badge badge-success badge-sm shrink-0" data-ui="event-show-plan-info-enrollment-badge">
                                {{ __('ui.events.enrollment_window_active_badge') }}
                            </span>
                        @endif
                    </span>
                </x-slot:heading>
                <x-slot:content>
                    @if ($hasEventDescription)
                        <div class="rich-text-content text-base-content/80 p-1" data-ui="event-show-plan-info-description">
                            {!! rich_text($event->description, prioritizeFirstImage: true) !!}
                        </div>
                    @endif

                    @if ($hasEntityLinks)
                        <div
                            @class(['mt-2' => $hasEventDescription])
                            data-ui="event-show-plan-links"
                        >
                            <livewire:entity-links.manage-entity-links
                                :linkable="$event"
                                :show-list="true"
                                :listen-for-open-add="false"
                                instance-suffix="plan"
                                appearance="default"
                                data-ui="event-show-entity-links"
                                :key="'event-entity-links-plan-'.$event->id"
                            />
                        </div>
                    @endif

                    @if ($hasEnrollmentWindows)
                        <div @class(['mt-2' => $hasEventDescription || $hasEntityLinks]) data-ui="event-show-plan-enrollment">
                            @include('livewire.events.partials.show-plan-enrollment-windows', [
                                'event' => $event,
                                'activeEnrollmentWindow' => $activeEnrollmentWindow,
                            ])
                        </div>
                    @endif
                </x-slot:content>
            </x-collapse>
        </div>
    @endif

    @island(name: 'event-plan-slots', defer: ! $eagerPlanSlots, always: true)
        @placeholder
            <div
                class="flex min-h-[16rem] items-center justify-center p-8"
                data-ui="event-show-plan-slots-placeholder"
            >
                <span class="loading loading-spinner loading-lg text-primary" aria-hidden="true"></span>
            </div>
        @endplaceholder

        @php
            $planSlots = $this->planSlotsViewData();
            $slotHourGroups = $planSlots['slotHourGroups'];
            $planTabAutoOpenDay = $planSlots['planTabAutoOpenDay'];
            $showEmptySlots = $planSlots['showEmptySlots'];
            $hasEmptySlots = $planSlots['hasEmptySlots'];
            $emptySlotsRestricted = $planSlots['emptySlotsRestricted'];
            $interestedActivityIds = $planSlots['interestedActivityIds'];
            $slotCardBadgeItemsByActivityId = $planSlots['slotCardBadgeItemsByActivityId'];
            $slotTypeBadgeItemsBySlotId = $planSlots['slotTypeBadgeItemsBySlotId'];
            $discussionPostCountsByActivityId = $planSlots['discussionPostCountsByActivityId'];
            $eventHasMultipleVenues = $planSlots['eventHasMultipleVenues'];
            $activeWindowRemainingByActivityId = $planSlots['activeWindowRemainingByActivityId'];
            $activeEnrollmentWindow = $planSlots['activeEnrollmentWindow'];
            $canShowPlanActivityProposalUi = $planSlots['canShowPlanActivityProposalUi'];
            $proposalTypesPhrase = $planSlots['proposalTypesPhrase'];
            $event = $planSlots['event'];
            $canManageEvent = $planSlots['canManageEvent'];
            $proposalSlotIds = $this->proposalSlotIds;
        @endphp

        @include('livewire.events.partials.show-plan-slots')

        <x-ui.confirm-modal
            wire:model="confirmModalOpen"
            :title="$confirmModalTitle"
            :message="$confirmModalMessage"
            confirm-action="runConfirmedAction"
        >
            @if ($pendingAction === 'cancel_slot_activity' && $pendingContextId !== null)
                <div class="form-control">
                    <label class="label">
                        <span class="label-text">{{ __('ui.activities.cancel_reason_label') }}</span>
                    </label>
                    <textarea
                        class="textarea textarea-bordered w-full"
                        rows="4"
                        wire:model.defer="slotCancelReason.{{ (int) $pendingContextId }}"
                    ></textarea>
                    @error('slotCancelReason.'.$pendingContextId)
                        <div class="mt-2 text-xs text-error">{{ $message }}</div>
                    @enderror
                </div>
            @endif
        </x-ui.confirm-modal>
    @endisland
</div>

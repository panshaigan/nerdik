@props([
    'user',
    'organization' => null,
    'contextActivityId' => null,
    'contextOrganizationId' => null,
    'size' => 'md',
    'nameClass' => '',
    'subline' => null,
    'lateMinutes' => null,
    'contactTooltip' => null,
    'triggerDataUi' => 'roster-contact-trigger',
])

@php
    $contactTip = is_string($contactTooltip) && $contactTooltip !== ''
        ? $contactTooltip
        : __('ui.common.click_for_details');
    $badgeContainerClass = trim('min-w-0 '.(string) ($attributes->get('class') ?? ''));
@endphp

@guest
    <x-user-badge
        :user="$user"
        :organization="$organization"
        :size="$size"
        :name-class="$nameClass"
        :subline="$subline"
        :late-minutes="$lateMinutes"
        :contact-popover="false"
        :class="$badgeContainerClass"
    />
@else
    @if ($organization !== null)
        <button
            type="button"
            wire:click.stop="$dispatch('open-organization-contact-sheet', { organizationId: {{ $organization->id }} })"
            class="ui-user-badge-contact-trigger tooltip tooltip-top ui-tooltip-elevated inline-flex w-fit max-w-full min-w-0 cursor-pointer overflow-hidden text-left"
            data-tip="{{ $contactTip }}"
            aria-label="{{ $contactTip }}"
            data-ui="{{ $triggerDataUi }}"
        >
            <x-user-badge
                :user="$user"
                :organization="$organization"
                :size="$size"
                :name-class="$nameClass"
                :subline="$subline"
                :late-minutes="$lateMinutes"
                :contact-popover="false"
                class="max-w-full {{ $badgeContainerClass }}"
            />
        </button>
    @else
        <button
            type="button"
            wire:click.stop="$dispatch('open-user-contact-sheet', { userId: {{ $user->id }}@if ($contextActivityId !== null), contextActivityId: {{ $contextActivityId }}@endif @if ($contextOrganizationId !== null), contextOrganizationId: {{ $contextOrganizationId }}@endif })"
            class="ui-user-badge-contact-trigger tooltip tooltip-top ui-tooltip-elevated inline-flex w-fit max-w-full min-w-0 cursor-pointer overflow-hidden text-left"
            data-tip="{{ $contactTip }}"
            aria-label="{{ $contactTip }}"
            data-ui="{{ $triggerDataUi }}"
        >
            <x-user-badge
                :user="$user"
                :size="$size"
                :name-class="$nameClass"
                :subline="$subline"
                :late-minutes="$lateMinutes"
                :contact-popover="false"
                class="max-w-full {{ $badgeContainerClass }}"
            />
        </button>
    @endif
@endguest
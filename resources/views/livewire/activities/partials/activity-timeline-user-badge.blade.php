@props([
    'user',
    'activityId',
])

@if ($user instanceof \App\Models\User)
    <x-ui.user-badge-contact-trigger
        :user="$user"
        :context-activity-id="$activityId"
        size="sm"
        name-class="text-sm font-semibold text-base-content"
        class="inline-flex max-w-[14rem] align-middle"
        trigger-data-ui="activity-log-contact-trigger"
    />
@endif
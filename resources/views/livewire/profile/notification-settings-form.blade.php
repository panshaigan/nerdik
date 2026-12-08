<?php

use App\Enums\NotificationPreferenceKey;
use App\Livewire\Profile\Concerns\ReportsProfileTabValidation;
use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Component;

new class extends Component
{
    use ReportsProfileTabValidation;

    /**
     * @var array<string, array{in_app: bool, email: bool, push: bool, every_join?: bool}>
     */
    public array $preferences = [];

    public bool $hasRegisteredPushDevice = false;

    public function mount(): void
    {
        $user = Auth::user();
        $this->preferences = $user->resolvedNotificationPreferences();
        $this->hasRegisteredPushDevice = $user->hasAnyPushSubscription();
    }

    /**
     * @return array<string, mixed>
     */
    private function preferenceValidationRules(): array
    {
        $rules = [];
        foreach (array_keys(NotificationPreferenceKey::defaultMatrix()) as $key) {
            $rules[sprintf('preferences.%s.in_app', $key)] = ['required', 'boolean'];
            $rules[sprintf('preferences.%s.email', $key)] = ['required', 'boolean'];
            $rules[sprintf('preferences.%s.push', $key)] = ['required', 'boolean'];
        }

        $rules['preferences.'.NotificationPreferenceKey::ActivityParticipantJoined->value.'.every_join'] = ['required', 'boolean'];

        return $rules;
    }

    /**
     * @return array<string, array{in_app: bool, email: bool, push: bool, every_join?: bool}>
     */
    private function buildCleanPreferences(): array
    {
        $defaults = NotificationPreferenceKey::defaultMatrix();
        $joinKey = NotificationPreferenceKey::ActivityParticipantJoined->value;
        /** @var array<string, array{in_app: bool, email: bool, push: bool, every_join?: bool}> $clean */
        $clean = [];
        foreach (array_keys($defaults) as $key) {
            $block = [
                'in_app' => (bool) ($this->preferences[$key]['in_app'] ?? $defaults[$key]['in_app'] ?? true),
                'email' => (bool) ($this->preferences[$key]['email'] ?? $defaults[$key]['email'] ?? true),
                'push' => (bool) ($this->preferences[$key]['push'] ?? $defaults[$key]['push'] ?? false),
            ];
            if ($key === $joinKey) {
                $block['every_join'] = (bool) ($this->preferences[$key]['every_join'] ?? $defaults[$key]['every_join'] ?? false);
            }
            $clean[(string) $key] = $block;
        }

        return $clean;
    }

    private function persistPreferences(): void
    {
        $user = Auth::user();
        $clean = $this->buildCleanPreferences();
        $profile = $user->profile()->firstOrCreate();
        $profile->notification_preferences = $clean;
        $profile->save();
        $user->setRelation('profile', $profile);
        $this->preferences = $user->resolvedNotificationPreferences();
        $this->hasRegisteredPushDevice = $user->hasAnyPushSubscription();
    }

    public function updateNotificationSettings(): void
    {
        $this->reportProfileTabValidation('notifications', function (): void {
            $this->validate($this->preferenceValidationRules());
            $this->persistPreferences();
            $this->dispatch('profile-notifications-updated');
        });
    }

    public function enableAllPushPreferences(): void
    {
        $this->reportProfileTabValidation('notifications', function (): void {
            foreach (array_keys(NotificationPreferenceKey::defaultMatrix()) as $key) {
                $this->preferences[$key]['push'] = true;
            }

            $this->validate($this->preferenceValidationRules());
            $this->persistPreferences();
            $this->dispatch('profile-notifications-updated');
        });
    }

    public function replaceEmailWithPush(): void
    {
        $this->reportProfileTabValidation('notifications', function (): void {
            $user = Auth::user();
            if (! $user->hasAnyPushSubscription()) {
                $this->addError('push_device', __('ui.profile.notifications.push_replace_requires_device'));

                return;
            }

            foreach (array_keys(NotificationPreferenceKey::defaultMatrix()) as $key) {
                $this->preferences[$key]['email'] = false;
                $this->preferences[$key]['push'] = true;
            }

            $this->validate($this->preferenceValidationRules());
            $this->persistPreferences();
            $this->dispatch('profile-notifications-updated');
        });
    }

    public function refreshPushDeviceState(): void
    {
        $this->hasRegisteredPushDevice = Auth::user()->hasAnyPushSubscription();
    }
}; ?>

<section id="ui-profile-notifications-section" class="ui-profile-section ui-profile-notifications" data-ui="profile-notifications-section">
    <header>
        <h2 class="text-lg font-medium text-base-content">
            {{ __('ui.profile.notifications.title') }}
        </h2>
    </header>

    <x-ui.form-errors :title="__('ui.status.oops')" :description="__('ui.status.fix_errors')" icon="o-face-frown" class="!mx-0 mb-4" />

    <div
        class="mt-6 space-y-4 rounded-lg border border-base-300 bg-base-200/40 p-4"
        data-ui="profile-push-device-panel"
        x-data="{
            supported: false,
            subscribed: false,
            busy: false,
            error: '',
            async init() {
                this.supported = Boolean(window.__nerdikWebPush?.isSupported?.());
                await this.refresh();
            },
            async refresh() {
                if (! window.__nerdikWebPush?.getSubscription) {
                    return;
                }
                const subscription = await window.__nerdikWebPush.getSubscription();
                this.subscribed = Boolean(subscription);
                $wire.refreshPushDeviceState();
            },
            async enablePush() {
                this.busy = true;
                this.error = '';
                try {
                    await window.__nerdikWebPush.enable();
                    await this.refresh();
                    await $wire.enableAllPushPreferences();
                } catch {
                    this.error = @js(__('ui.profile.notifications.push_enable_failed'));
                } finally {
                    this.busy = false;
                }
            },
            async disablePush() {
                this.busy = true;
                this.error = '';
                try {
                    await window.__nerdikWebPush.disable();
                    await this.refresh();
                } catch {
                    this.error = @js(__('ui.profile.notifications.push_disable_failed'));
                } finally {
                    this.busy = false;
                }
            },
        }"
    >
        <h3 class="font-medium text-base-content">{{ __('ui.profile.notifications.push_device_title') }}</h3>
        <p class="text-sm text-base-content/80">{{ __('ui.profile.notifications.push_device_intro') }}</p>
        <p class="text-sm text-base-content/70">{{ __('ui.profile.notifications.push_ios_hint') }}</p>

        <p class="text-sm text-base-content" x-show="supported && subscribed" x-cloak>
            {{ __('ui.profile.notifications.push_device_enabled') }}
        </p>
        <p class="text-sm text-base-content/70" x-show="supported && ! subscribed" x-cloak>
            {{ __('ui.profile.notifications.push_device_disabled') }}
        </p>
        <p class="text-sm text-base-content/70" x-show="! supported" x-cloak>
            {{ __('ui.profile.notifications.push_unsupported') }}
        </p>
        <p class="text-sm text-error" x-show="error !== ''" x-text="error" x-cloak></p>
        @error('push_device')
            <p class="text-sm text-error">{{ $message }}</p>
        @enderror

        <div class="flex flex-wrap items-center gap-3">
            <button
                type="button"
                class="btn btn-sm btn-primary"
                x-show="supported && ! subscribed"
                x-bind:disabled="busy"
                x-on:click="enablePush()"
            >
                {{ __('ui.profile.notifications.push_enable_button') }}
            </button>
            <button
                type="button"
                class="btn btn-sm btn-outline"
                x-show="supported && subscribed"
                x-bind:disabled="busy"
                x-on:click="disablePush()"
            >
                {{ __('ui.profile.notifications.push_disable_button') }}
            </button>
            <x-button
                type="button"
                class="btn-sm btn-secondary"
                wire:click="replaceEmailWithPush"
                wire:loading.attr="disabled"
                :disabled="! $hasRegisteredPushDevice"
                :tooltip="__('ui.profile.notifications.push_replace_email_tooltip')"
                :tooltip-top="true"
                :aria-label="__('ui.profile.notifications.push_replace_email_button')"
                data-ui="profile-push-replace-email"
            >
                {{ __('ui.profile.notifications.push_replace_email_button') }}
            </x-button>
        </div>
    </div>

    <form id="ui-profile-notifications-form" wire:submit="updateNotificationSettings" novalidate class="ui-form ui-form-profile-notifications mt-6 space-y-8" data-ui="profile-notifications-form">
        @foreach (\App\Enums\NotificationPreferenceKey::uiSections() as $section)
            <div class="space-y-3" data-ui="profile-notifications-section-group">
                <h3 class="text-base font-semibold tracking-tight text-base-content">
                    {{ __('ui.profile.notifications.'.$section['group_key']) }}
                </h3>
                <div class="overflow-hidden rounded-lg border border-base-300 bg-base-100/50">
                    <div class="hidden border-b border-base-300 bg-base-200/50 px-4 py-2.5 text-xs font-semibold uppercase tracking-wide text-base-content/55 md:grid md:grid-cols-[minmax(0,1fr)_5rem_5rem_5rem] md:items-center md:gap-4">
                        <span aria-hidden="true"></span>
                        <span class="text-center">{{ __('ui.profile.notifications.in_app_short') }}</span>
                        <span class="text-center">{{ __('ui.profile.notifications.email_short') }}</span>
                        <span class="text-center">{{ __('ui.profile.notifications.push_short') }}</span>
                    </div>
                    <div class="divide-y divide-base-300">
                        @foreach ($section['keys'] as $preferenceKeyEnum)
                            @php
                                $pkey = $preferenceKeyEnum->value;
                            @endphp
                            <div wire:key="{{ $pkey }}" class="flex flex-col gap-3 p-4 md:grid md:grid-cols-[minmax(0,1fr)_5rem_5rem_5rem] md:items-center md:gap-4">
                                <p class="text-sm leading-snug text-base-content/85">{{ __('ui.profile.notifications.keys.'.$pkey) }}</p>
                                <div class="flex items-center gap-6 md:contents">
                                    <label class="flex items-center gap-2 md:justify-center">
                                        <span class="text-xs text-base-content/70 md:sr-only">{{ __('ui.profile.notifications.in_app_short') }}</span>
                                        <input
                                            type="checkbox"
                                            wire:model="preferences.{{ $pkey }}.in_app"
                                            class="checkbox checkbox-sm ui-field ui-field-notification-in-app"
                                            aria-label="{{ __('ui.profile.notifications.in_app_short') }}"
                                        />
                                    </label>
                                    <label class="flex items-center gap-2 md:justify-center">
                                        <span class="text-xs text-base-content/70 md:sr-only">{{ __('ui.profile.notifications.email_short') }}</span>
                                        <input
                                            type="checkbox"
                                            wire:model="preferences.{{ $pkey }}.email"
                                            class="checkbox checkbox-sm ui-field ui-field-notification-email"
                                            aria-label="{{ __('ui.profile.notifications.email_short') }}"
                                        />
                                    </label>
                                    <label class="flex items-center gap-2 md:justify-center">
                                        <span class="text-xs text-base-content/70 md:sr-only">{{ __('ui.profile.notifications.push_short') }}</span>
                                        <input
                                            type="checkbox"
                                            wire:model="preferences.{{ $pkey }}.push"
                                            class="checkbox checkbox-sm ui-field ui-field-notification-push"
                                            aria-label="{{ __('ui.profile.notifications.push_short') }}"
                                        />
                                    </label>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @endforeach

        <div class="flex items-center justify-end gap-4">
            <x-action-message class="me-3" on="profile-notifications-updated">
                {{ __('ui.common.saved') }}
            </x-action-message>
            <x-button id="ui-profile-notifications-submit" class="btn-primary ui-action ui-action-submit" type="submit" data-ui="profile-notifications-submit">{{ __('ui.common.save') }}</x-button>
        </div>
    </form>
</section>
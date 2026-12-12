<?php

use App\Livewire\Forms\LoginForm;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

new #[Layout('layouts.guest')] class extends Component
{
    public LoginForm $form;

    /**
     * Captured on first paint so the Livewire login commit still has the
     * destination after session regenerate and guest XHR intended-url writes.
     */
    #[Locked]
    public ?string $returnUrl = null;

    public function mount(): void
    {
        $this->returnUrl = $this->returnUrlFromRequest();
        if ($this->returnUrl !== null) {
            session(['auth.login_return' => $this->returnUrl]);
            Redirect::setIntendedUrl(url($this->returnUrl));
        }
    }

    /**
     * Handle an incoming authentication request.
     */
    public function login(): void
    {
        $this->validate();

        $this->form->authenticate();

        Session::regenerate();

        $intended = safe_return_url($this->returnUrl)
            ?? $this->returnUrlFromRequest()
            ?? safe_return_url(session()->pull('auth.login_return'))
            ?? safe_return_url(session()->pull('url.intended'));

        $this->redirect($intended ?? route('dashboard', absolute: false));
    }

    private function returnUrlFromRequest(): ?string
    {
        $fromQuery = safe_return_url(request()->query('return'));
        if ($fromQuery !== null) {
            return $fromQuery;
        }

        $referer = request()->headers->get('referer');
        if (! is_string($referer) || $referer === '') {
            return null;
        }

        $path = parse_url($referer, PHP_URL_PATH);
        if ($path !== '/login') {
            return null;
        }

        $query = [];
        $queryString = parse_url($referer, PHP_URL_QUERY);
        if (is_string($queryString) && $queryString !== '') {
            parse_str($queryString, $query);
        }

        $fromReferer = $query['return'] ?? null;

        return is_string($fromReferer) ? safe_return_url($fromReferer) : null;
    }
}; ?>

<div id="ui-auth-login-root" class="ui-auth ui-auth-login" data-ui="auth-login-root">
    <x-flash-status class="mb-4" :status="session('status')" />

    @if (config('services.google.client_id'))
        <div class="mb-4">
            {{-- OAuth must use full document navigation; wire:navigate would fetch redirect → CORS on accounts.google.com --}}
            <x-button id="ui-auth-login-google" :link="route('google.redirect')" :no-wire-navigate="true" class="btn-outline w-full gap-2 border-base-300 ui-action ui-action-google" data-ui="auth-login-google">
                <svg class="h-5 w-5" viewBox="0 0 24 24"><path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/><path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/><path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"/><path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/></svg>
                {{ __('ui.auth.log_in_with_google') }}
            </x-button>
        </div>
    @endif

    @if (config('services.facebook.client_id'))
        <div class="mb-4">
            {{-- OAuth must use full document navigation; wire:navigate would fetch redirect → CORS on facebook.com --}}
            <x-button id="ui-auth-login-facebook" :link="route('facebook.redirect')" :no-wire-navigate="true" class="btn-outline w-full gap-2 border-base-300 ui-action ui-action-facebook" data-ui="auth-login-facebook">
                <svg class="h-5 w-5" viewBox="0 0 24 24"><path fill="#1877F2" d="M24 12.073C24 5.405 18.627 0 12 0S0 5.405 0 12.073C0 18.1 4.388 23.094 10.125 24v-8.437H7.078v-3.49h3.047V9.413c0-3.017 1.792-4.683 4.533-4.683 1.313 0 2.686.235 2.686.235v2.971h-1.513c-1.491 0-1.956.93-1.956 1.886v2.262h3.328l-.532 3.49h-2.796V24C19.612 23.094 24 18.1 24 12.073z"/></svg>
                {{ __('ui.auth.log_in_with_facebook') }}
            </x-button>
        </div>
    @endif

    @if (config('services.discord.client_id'))
        <div class="mb-4">
            {{-- OAuth must use full document navigation; wire:navigate would fetch redirect → CORS on discord.com --}}
            <x-button id="ui-auth-login-discord" :link="route('discord.redirect')" :no-wire-navigate="true" class="btn-outline w-full gap-2 border-base-300 ui-action ui-action-discord" data-ui="auth-login-discord">
                <svg class="h-5 w-5" viewBox="0 0 24 24"><path fill="#5865F2" d="M20.317 4.37a19.791 19.791 0 0 0-4.885-1.515.074.074 0 0 0-.079.037 12.983 12.983 0 0 0-.608 1.25 18.27 18.27 0 0 0-5.487 0 12.64 12.64 0 0 0-.617-1.25.077.077 0 0 0-.079-.037A19.736 19.736 0 0 0 3.677 4.37a.07.07 0 0 0-.032.027C.533 9.046-.32 13.58.099 18.057a.082.082 0 0 0 .031.057 19.9 19.9 0 0 0 5.993 3.03.078.078 0 0 0 .084-.028 14.09 14.09 0 0 0 1.226-1.994.076.076 0 0 0-.041-.106 13.107 13.107 0 0 1-1.872-.892.077.077 0 0 1-.008-.128 10.2 10.2 0 0 0 .372-.292.074.074 0 0 1 .077-.01c3.928 1.793 8.18 1.793 12.062 0a.074.074 0 0 1 .078.01c.12.098.246.198.373.292a.077.077 0 0 1-.006.127 12.299 12.299 0 0 1-1.873.892.077.077 0 0 0-.041.107c.36.698.772 1.362 1.225 1.993a.076.076 0 0 0 .084.028 19.839 19.839 0 0 0 6.002-3.03.077.077 0 0 0 .032-.054c.5-5.177-.838-9.674-3.549-13.66a.061.061 0 0 0-.031-.03zM8.02 15.33c-1.183 0-2.157-1.085-2.157-2.419 0-1.333.956-2.419 2.157-2.419 1.21 0 2.176 1.096 2.157 2.42 0 1.333-.956 2.418-2.157 2.418zm7.975 0c-1.183 0-2.157-1.085-2.157-2.419 0-1.333.955-2.419 2.157-2.419 1.21 0 2.176 1.096 2.157 2.42 0 1.333-.946 2.418-2.157 2.418z"/></svg>
                {{ __('ui.auth.log_in_with_discord') }}
            </x-button>
        </div>
    @endif

    @if (config('services.google.client_id') || config('services.facebook.client_id') || config('services.discord.client_id'))
        <div class="relative my-4">
            <div class="absolute inset-0 flex items-center"><div class="w-full border-t border-base-300"></div></div>
            <div class="relative flex justify-center text-sm"><span class="bg-base-100 px-2 text-base-content/60">{{ __('ui.common.or') }}</span></div>
        </div>
    @endif

    <form
        id="ui-auth-login-form"
        wire:submit="login"
        class="ui-form ui-form-auth-login space-y-4"
        data-ui="auth-login-form"
        x-data="{
            submitting: false,
            navigating: false,
            get isLocked() {
                return this.submitting || this.navigating || document.documentElement.classList.contains('ui-navigating');
            },
        }"
        x-on:submit="submitting = true"
        x-on:livewire:navigate.window="navigating = true"
    >
        <x-input
            wire:model="form.email"
            label="{{ __('ui.common.email') }}"
            type="email"
            name="email"
            error-field="form.email"
            required
            autofocus
            autocomplete="username"
            class="ui-field ui-field-email"
            data-ui="auth-login-email"
        />

        <x-password
            wire:model="form.password"
            label="{{ __('ui.common.password') }}"
            name="password"
            error-field="form.password"
            required
            autocomplete="current-password"
            class="ui-field ui-field-password"
            data-ui="auth-login-password"
        />

        <x-checkbox
            wire:model="form.remember"
            id="remember"
            name="remember"
            :label="__('ui.auth.remember_me')"
            class="ui-field ui-field-remember"
            data-ui="auth-login-remember"
        />

        <div class="flex items-center justify-between gap-3">
            <div class="flex flex-col gap-1">
                @if (Route::has('register'))
                    <a class="link link-primary text-sm" href="{{ route('register') }}" wire:navigate>
                        {{ __('ui.auth.not_registered') }}
                    </a>
                @endif

                @if (Route::has('password.request'))
                    <a class="link link-primary text-sm" href="{{ route('password.request') }}" wire:navigate>
                        {{ __('ui.auth.forgot_password') }}
                    </a>
                @endif
            </div>

            <div wire:ignore>
                <button
                    id="ui-auth-login-submit"
                    type="submit"
                    class="btn btn-primary ui-action ui-action-submit"
                    data-ui="auth-login-submit"
                    x-bind:disabled="isLocked"
                    x-bind:aria-busy="isLocked"
                >
                    <span x-show="! isLocked">{{ __('ui.auth.log_in') }}</span>
                    <span x-show="isLocked" x-cloak class="inline-flex items-center gap-2">
                        <span class="loading loading-spinner loading-sm" aria-hidden="true"></span>
                        {{ __('ui.common.loading') }}
                    </span>
                </button>
            </div>
        </div>
    </form>
</div>

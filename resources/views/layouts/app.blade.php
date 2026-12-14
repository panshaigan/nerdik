<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark" data-theme="dark">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">

        <x-theme-script />
        @vite(['resources/js/app.js'])

        <x-seo.head-meta :metadata="$seo ?? \App\Support\Seo\Seo::defaults()" />

        <script>
            window.__ui = {
                ...(window.__ui ?? {}),
                copied: @json(__('ui.common.copied')),
                copy_failed: @json(__('ui.common.copy_failed')),
            };
        </script>

        @stack('head')

        <x-echo-config />
        <x-webpush-config />
        <x-spa-navigate-config />
        <x-sentry-config />
        <x-umami-analytics />
    </head>
    <body
        class="bg-transparent font-sans antialiased text-base-content"
        data-locale="{{ app()->getLocale() }}"
        data-time-display-format="{{ display_time_format()->value }}"
        data-datetime-minute-step="{{ max(1, (int) config('ui-datetime.minute_step', 5)) }}"
        data-datetime-input-format="{{ config('ui-datetime.input_format', 'Y-m-d H:i') }}"
        @auth data-user-id="{{ auth()->id() }}" @endauth
    >
        <x-app-shell-background :enabled="! request()->routeIs('activities.show', 'events.show')" />

        <x-environment-indicator />

        <div class="relative z-10 flex min-h-screen flex-col">
            <livewire:layout.navigation />

            <div class="flex min-h-0 min-w-0 flex-1 flex-col [&>main]:flex [&>main]:min-h-0 [&>main]:flex-1 [&>main]:flex-col">
                <main class="mx-auto mb-4 min-h-0 min-w-0 w-full max-w-7xl flex-1 sm:mb-6">
                    {{ $slot }}
                </main>
            </div>

            <footer class="border-t border-white/10 backdrop-blur-xs">
                <div class="mx-auto flex max-w-7xl flex-col gap-2 px-4 py-5 text-sm sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-8">
                    <!--p class="opacity-70">&copy;{{ __('ui.footer.copyright', ['year' => date('Y')]) }}</p-->
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                        <a href="{{ route('features') }}" class="link link-hover opacity-80" wire:navigate>{{ __('ui.footer.features') }}</a>
                        <a href="{{ route('privacy') }}" class="link link-hover opacity-80" wire:navigate>{{ __('ui.footer.privacy') }}</a>
                        <a href="{{ route('terms') }}" class="link link-hover opacity-80" wire:navigate>{{ __('ui.footer.terms') }}</a>
                        <button
                            type="button"
                            class="link link-hover opacity-80"
                            x-data="{ loadingFeedback: false }"
                            x-bind:disabled="loadingFeedback"
                            x-on:click="
                                if (loadingFeedback) return;
                                loadingFeedback = true;
                                Promise.resolve(window.prepareNerdikFeedbackModal?.())
                                    .catch((error) => console.error('Feedback dependency load failed', error))
                                    .then(() => $dispatch('open-feedback-modal'))
                                    .finally(() => loadingFeedback = false);
                            "
                        >{{ __('ui.footer.contact') }}</button>
                    </div>
                </div>
            </footer>
        </div>

        <livewire:feedback.feedback-modal />
        @auth
            <livewire:layout.contact-badge-sheet />
        @endauth

        <x-toast />
        <x-ui.toast-from-session />
        <x-impersonate::banner :display="auth()->user()?->displayName()" position="bottom" />

        <dialog
            id="ui-session-expired-modal"
            class="modal backdrop-blur"
            x-data="{ redirecting: false }"
            x-on:session-expired.window.prevent="
                if (redirecting) return;
                if (window.location.pathname === '{{ route('login', absolute: false) }}') return;

                redirecting = true;
                $el.showModal();

                window.setTimeout(() => {
                    window.location.href = '{{ route('login', absolute: true) }}';
                }, 2000);
            "
        >
            <div class="modal-box max-w-md ui-modal-surface">
                <h3 class="text-lg font-semibold">{{ __('ui.auth.session_expired') }}</h3>
                <p class="mt-2 text-sm opacity-70">
                    {{ __('ui.auth.session_expired_redirect') }}
                </p>

                <div class="mt-4 flex justify-center">
                    <span class="loading loading-spinner loading-lg"></span>
                </div>

                <div class="mt-6 modal-action">
                    <form method="dialog">
                        <button type="submit" class="btn btn-ghost">
                            {{ __('ui.common.cancel') }}
                        </button>
                    </form>
                </div>
            </div>

            <form method="dialog" class="modal-backdrop">
                <button type="submit" class="sr-only">{{ __('ui.common.close') }}</button>
            </form>
        </dialog>

        @stack('scripts')
    </body>
</html>

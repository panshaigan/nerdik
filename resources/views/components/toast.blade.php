@props([
    'position' => 'toast-top toast-end',
])

<div>
    @persist('mary-toaster')
    <div
        x-cloak
        x-data="{
            show: false,
            toast: {},
            timer: null,
            interval: null,

            maxProgress: 100,
            progress: 100,
            initialProgress: 0,

            startTime: 0,
            remaining: 0,

            start(toast) {
                this.clearTimers();

                this.toast = toast;
                this.progress = this.maxProgress;

                this.remaining = toast.timeout;

                this.initialProgress = this.progress;
                this.startTime = Date.now();

                setTimeout(() => {
                    this.show = true;
                    this.$nextTick(() => this.promoteToTopLayer());
                }, 50);

                this.startProgress();
                this.startCloseTimer();
            },

            promoteToTopLayer() {
                const el = this.$refs.toast;

                if (! this.show || ! el || typeof el.showPopover !== 'function') {
                    return;
                }

                try {
                    if (el.matches(':popover-open')) {
                        el.hidePopover();
                    }

                    el.showPopover();
                } catch {
                    // Popover API unavailable or the node is detached mid-navigate.
                }
            },

            startProgress() {
                if (this.toast.noProgress) return;

                const intervalRefreshRate = 8;
                this.startTime = Date.now();

                const startProgressValue = this.initialProgress;

                this.interval = setInterval(() => {
                    const elapsed = Date.now() - this.startTime;
                    const ratio = elapsed / this.remaining;

                    this.progress = startProgressValue * (1 - ratio);

                    if (this.progress <= 0) {
                        this.progress = 0;
                        clearInterval(this.interval);
                        this.interval = null;
                    }
                }, intervalRefreshRate);
            },

            startCloseTimer() {
                this.startTime = Date.now();

                this.timer = setTimeout(() => {
                    this.close();
                }, this.remaining);
            },

            pause() {
                if (!this.show) return;

                const elapsed = Date.now() - this.startTime;
                this.remaining -= elapsed;

                this.initialProgress = this.progress;

                this.clearTimers();
            },

            resume() {
                if (!this.show || this.remaining <= 0) return;

                this.startProgress();
                this.startCloseTimer();
            },

            close() {
                this.show = false;
                this.clearTimers();

                const el = this.$refs.toast;

                if (el && typeof el.hidePopover === 'function') {
                    try {
                        if (el.matches(':popover-open')) {
                            el.hidePopover();
                        }
                    } catch {
                        // Already closed or detached.
                    }
                }
            },

            clearTimers() {
                clearTimeout(this.timer);
                clearInterval(this.interval);
                this.timer = null;
                this.interval = null;
            },

            activate() {
                const notificationId = typeof this.toast?.notificationId === 'string'
                    ? this.toast.notificationId.trim()
                    : '';

                if (notificationId !== '') {
                    window.location.assign('/notifications/' + encodeURIComponent(notificationId) + '/open');

                    return;
                }

                const href = this.toast?.href;

                if (typeof href === 'string' && href !== '') {
                    window.location.assign(href);

                    return;
                }

                this.close();
            },
        }"
        @mary-toast.window="start($event.detail.toast)"
        @nerdik-modal-stack.window="if (show) promoteToTopLayer()"
    >
        <div
            x-ref="toast"
            popover="manual"
            data-ui="app-toast"
            class="toast ui-app-toast !whitespace-normal rounded-box fixed cursor-pointer overflow-hidden"
            :class="toast.position || '{{ $position }}'"
            x-show="show"
            @mouseenter="pause()"
            @mouseleave="resume()"
            x-classes="alert alert-success alert-warning alert-error alert-info top-10 end-10 toast toast-top toast-bottom toast-center toast-end toast-middle toast-start"
            @click="activate()"
            @keydown.enter.prevent="activate()"
            role="button"
            :tabindex="(toast.href || toast.notificationId) ? 0 : -1"
            :aria-label="(toast.href || toast.notificationId) ? '{{ __('ui.notifications.open') }}' : null"
        >
            <div class="alert gap-2" :class="toast.css">
                <div x-html="toast.icon" class="hidden sm:inline-block"></div>
                <div class="grid">
                    <div x-html="toast.title" class="font-bold"></div>
                    <div x-html="toast.description" class="text-xs"></div>
                </div>
            </div>
            <progress
                x-show="!toast.noProgress"
                class="-mt-3 h-1 w-full progress"
                :class="toast.progressClass"
                :max="maxProgress"
                :value="progress">
            </progress>
        </div>
    </div>
    @endpersist

    <script data-navigate-once>
        window.toast = function(payload){
            window.dispatchEvent(new CustomEvent('mary-toast', {detail: payload}))
        }

        if (! window.__nerdikToastLivewireHook) {
            window.__nerdikToastLivewireHook = true;

            document.addEventListener('livewire:init', () => {
                Livewire.hook('request', ({fail}) => {
                    fail(({status, content, preventDefault}) => {
                        try {
                            let result = JSON.parse(content);

                            if (result?.toast && typeof window.toast === "function") {
                                window.toast(result);
                            }

                            if ((result?.prevent_default ?? false) === true) {
                                preventDefault();
                            }
                        } catch (e) {
                            console.log(e)
                        }
                    })
                })
            })
        }
    </script>
</div>
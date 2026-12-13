/**
 * Always-on bridge so date-range fields work when Livewire injects them after first paint
 * (e.g. profile availability tab) and before the lazy flatpickr chunk finishes loading.
 */

/** @type {Promise<typeof import('./browse-date-range-picker') | null> | null} */
let browseDateRangePickerModulePromise = null;

/**
 * @param {EventTarget | null} target
 * @returns {HTMLElement | null}
 */
function dateRangeRootFromTarget(target) {
    if (!(target instanceof Element)) {
        return null;
    }

    const root = target.closest('[data-browse-date-range]');
    if (!(root instanceof HTMLElement) || !root.isConnected) {
        return null;
    }

    return root;
}

/**
 * @param {Element} target
 * @param {HTMLElement} root
 */
function mightActivateBrowseDateRangePicker(target, root) {
    const trigger = target.closest('[data-browse-date-range-trigger]');
    if (trigger instanceof HTMLElement && root.contains(trigger)) {
        return true;
    }

    const rangeInput = target.closest('[data-browse-date-range-input]');
    if (rangeInput instanceof HTMLInputElement && root.contains(rangeInput)) {
        return true;
    }

    const visibleInput = root.querySelector('input[data-browse-date-range-input]:not(.sr-only)');
    if (!(visibleInput instanceof HTMLInputElement)) {
        return false;
    }

    return Boolean(visibleInput.closest('.relative')?.contains(target));
}

export function loadBrowseDateRangePickerModule() {
    if (browseDateRangePickerModulePromise !== null) {
        return browseDateRangePickerModulePromise;
    }

    browseDateRangePickerModulePromise = import('./browse-date-range-picker')
        .then((mod) => {
            mod.bootBrowseDateRangePickers();

            return mod;
        })
        .catch((error) => {
            browseDateRangePickerModulePromise = null;
            console.error('Failed to load browse date range picker', error);

            return null;
        });

    return browseDateRangePickerModulePromise;
}

export function preloadBrowseDateRangePickerModule() {
    void loadBrowseDateRangePickerModule();
}

/**
 * @param {Event} event
 */
function openFromActivationEvent(event) {
    const target = event.target instanceof Element ? event.target : null;
    const root = dateRangeRootFromTarget(target);
    if (!target || !root || !mightActivateBrowseDateRangePicker(target, root)) {
        return;
    }

    event.preventDefault();
    event.stopImmediatePropagation();

    loadBrowseDateRangePickerModule()
        .then((mod) => {
            // Resolve the live root again after the async chunk load — Livewire may have
            // morphed the tree while the import was in flight.
            const ui = root.dataset.ui;
            const liveRoot = dateRangeRootFromTarget(event.target)
                ?? (ui
                    ? document.querySelector(`[data-browse-date-range][data-ui="${CSS.escape(ui)}"]`)
                    : null)
                ?? (root.isConnected ? root : null);

            if (!(liveRoot instanceof HTMLElement) || !liveRoot.isConnected) {
                return;
            }

            mod?.openBrowseDateRangePicker?.(liveRoot);
        })
        .catch((error) => {
            console.error('Failed to open browse date range picker', error);
        });
}

if (typeof window !== 'undefined' && window.__nerdikBrowseDateRangePickerBridge !== true) {
    window.__nerdikBrowseDateRangePickerBridge = true;

    document.addEventListener('pointerdown', openFromActivationEvent, true);

    document.addEventListener(
        'keydown',
        (event) => {
            if (event.key !== 'Enter' && event.key !== ' ' && event.key !== 'ArrowDown') {
                return;
            }

            const input = event.target;
            if (!(input instanceof HTMLInputElement) || !input.hasAttribute('data-browse-date-range-input')) {
                return;
            }

            if (input.classList.contains('sr-only')) {
                return;
            }

            openFromActivationEvent(event);
        },
        true,
    );
}

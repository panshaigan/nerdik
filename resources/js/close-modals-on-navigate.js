function pinLivewireAlpineRuntime() {
    if (window.__nerdikLivewireAlpinePinned) {
        return;
    }

    const livewire = window.Livewire;
    const alpine = window.Alpine;

    if (! livewire || ! alpine) {
        return;
    }

    window.__nerdikLivewireAlpinePinned = true;

    Object.defineProperty(window, 'Livewire', {
        configurable: true,
        enumerable: true,
        get: () => livewire,
        set() {
            // Ignore a second Livewire bundle after SPA navigate.
        },
    });

    Object.defineProperty(window, 'Alpine', {
        configurable: true,
        enumerable: true,
        get: () => alpine,
        set() {
            // Ignore a second Alpine bundle after SPA navigate.
        },
    });
}

function stopModalStackListener(element) {
    if (typeof element?._nerdikModalStopStack === 'function') {
        element._nerdikModalStopStack();
        element._nerdikModalStopStack = undefined;
    }
}

function destroyAlpineTree(element) {
    stopModalStackListener(element);

    if (typeof window.Alpine?.destroyTree === 'function') {
        window.Alpine.destroyTree(element);

        return;
    }

    element.removeAttribute('x-data');
    element.removeAttribute('x-init');
    element.removeAttribute('x-trap');
    element.removeAttribute('x-bind:inert');
    element.removeAttribute('x-bind:class');
}

function modalAlpineRootForDialog(dialog) {
    const root = dialog.closest('[data-ui="modal-alpine-root"]');

    return root ?? dialog;
}

function modalAlpineDataForDialog(dialog) {
    const root = modalAlpineRootForDialog(dialog);

    return root.__x?.$data ?? dialog.__x?.$data;
}

function resetMaryModalDialog(dialog) {
    const data = modalAlpineDataForDialog(dialog);
    if (data) {
        if ('isOpen' in data) {
            data.isOpen = false;
        } else if ('open' in data) {
            data.open = false;
        }
    }

    if (typeof dialog.close === 'function' && dialog.open) {
        dialog.close();
    }

    dialog.classList.remove('modal-open', '!animate-none');
    dialog.removeAttribute('open');
}

function closeMaryModalsInDocument(root = document, { removeDuringNavigate = false } = {}) {
    root.querySelectorAll('dialog.modal').forEach((dialog) => {
        if (dialog.id === 'ui-session-expired-modal' || dialog.id === 'ui-image-crop-modal') {
            return;
        }

        resetMaryModalDialog(dialog);

        if (removeDuringNavigate && document.documentElement.classList.contains('ui-navigating')) {
            const alpineRoot = modalAlpineRootForDialog(dialog);
            destroyAlpineTree(alpineRoot);
            alpineRoot.remove();
        }
    });
}

function closeLivewireModalsBeforeNavigate() {
    if (typeof window.Livewire?.all !== 'function') {
        return;
    }

    const modalProperties = [
        'eventPreviewModalOpen',
        'activityPreviewModalOpen',
        'confirmModalOpen',
        'editSeriesModalOpen',
    ];

    window.Livewire.all().forEach((component) => {
        const wire = component?.$wire;

        if (!wire || typeof wire.get !== 'function' || typeof wire.set !== 'function') {
            return;
        }

        modalProperties.forEach((property) => {
            if (wire.get(property) === true) {
                wire.set(property, false);
            }
        });
    });
}

function markNavigating() {
    document.documentElement.classList.add('ui-navigating');
}

function unmarkNavigating() {
    document.documentElement.classList.remove('ui-navigating');
}

function spaFullPagePrefixes() {
    return Array.isArray(window.__nerdikSpaFullPagePrefixes)
        ? window.__nerdikSpaFullPagePrefixes
        : [];
}

function requiresFullPageLoad(url) {
    if (!(url instanceof URL)) {
        return false;
    }

    const path = url.pathname || '/';

    return spaFullPagePrefixes().some(
        (prefix) => typeof prefix === 'string'
            && prefix !== ''
            && (path === prefix || path.startsWith(`${prefix}/`)),
    );
}

/**
 * Filament/Pulse ship their own Alpine stores. SPA-swapping those pages into
 * the front app leaves bindings like filamentSchema / $store.sidebar undefined.
 */
function forceFullPageLoadForOpsPanels(event) {
    const url = event?.detail?.url;

    if (!requiresFullPageLoad(url)) {
        return false;
    }

    event.preventDefault();
    window.location.assign(url.href);

    return true;
}

function prepareForNavigate(event) {
    if (event?.type === 'livewire:navigate' && forceFullPageLoadForOpsPanels(event)) {
        return;
    }

    markNavigating();
    window.__nerdikOverlayModal?.abortStackListeners?.();
    closeLivewireModalsBeforeNavigate();
    closeMaryModalsInDocument(document, { removeDuringNavigate: true });
}

document.addEventListener('livewire:init', pinLivewireAlpineRuntime);
document.addEventListener('livewire:initialized', pinLivewireAlpineRuntime);

if (window.Livewire && window.Alpine) {
    pinLivewireAlpineRuntime();
}

document.addEventListener('livewire:navigate', prepareForNavigate, { capture: true });

document.addEventListener('livewire:navigating', (event) => {
    prepareForNavigate(event);

    if (typeof event.detail?.onSwap === 'function') {
        event.detail.onSwap(() => {
            window.__nerdikOverlayModal?.abortStackListeners?.();
            closeMaryModalsInDocument(document, { removeDuringNavigate: true });
        });
    }
});

document.addEventListener('livewire:navigated', () => {
    // Alpine/Livewire also fire this on first page load and after landing on a
    // new page. Closing dialogs here dismisses server-opened sheets (for example
    // `?proposal_discussion=`), then entangle restores them — open, close, open.
    unmarkNavigating();
});

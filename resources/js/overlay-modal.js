const STACK_EVENT = 'nerdik-modal-stack';

function overlayDialogs() {
    return [...document.querySelectorAll('dialog.modal')];
}

function openOverlayDialogs() {
    return overlayDialogs().filter((dialog) => dialog.open);
}

export function isTopOverlayDialog(dialog) {
    if (!(dialog instanceof HTMLDialogElement)) {
        return false;
    }

    const open = openOverlayDialogs();

    if (open.length === 0) {
        return true;
    }

    return open[open.length - 1] === dialog;
}

export function bumpOverlayModalStack() {
    window.dispatchEvent(new CustomEvent(STACK_EVENT));
}

function showModalSafely(dialog) {
    if (!(dialog instanceof HTMLDialogElement) || dialog.open) {
        return dialog instanceof HTMLDialogElement && dialog.open;
    }

    try {
        dialog.showModal();

        return true;
    } catch {
        return false;
    }
}

export function syncOverlayDialog(dialog, shouldOpen, nextTick) {
    if (!(dialog instanceof HTMLDialogElement)) {
        return Promise.resolve();
    }

    if (! shouldOpen) {
        if (dialog.open) {
            try {
                dialog.close();
            } catch {
                // Already closed after a morph or teleport.
            }
        }

        bumpOverlayModalStack();

        return Promise.resolve();
    }

    const tryOpen = () => {
        const opened = showModalSafely(dialog);
        bumpOverlayModalStack();

        return opened;
    };

    if (tryOpen()) {
        return Promise.resolve();
    }

    const retry = () => {
        tryOpen();
    };

    if (typeof nextTick === 'function') {
        return Promise.resolve(nextTick()).then(() => {
            if (dialog.open) {
                return;
            }

            retry();

            if (! dialog.open) {
                requestAnimationFrame(retry);
            }
        });
    }

    requestAnimationFrame(retry);

    return Promise.resolve();
}

function bindOverlayModalApi() {
    window.__nerdikOverlayModal = {
        syncDialog: syncOverlayDialog,
        isTopDialog: isTopOverlayDialog,
        bumpStack: bumpOverlayModalStack,
        stackEvent: STACK_EVENT,
    };
}

export function bootOverlayModals() {
    if (window.__nerdikOverlayModalBooted) {
        return;
    }

    window.__nerdikOverlayModalBooted = true;
    bindOverlayModalApi();
}

if (typeof window !== 'undefined') {
    bootOverlayModals();
}

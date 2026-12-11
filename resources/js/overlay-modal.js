const STACK_EVENT = 'nerdik-modal-stack';

/** @type {Set<AbortController>} */
const stackAborts = new Set();

/** @type {HTMLDialogElement[]} */
const logicalStack = [];

/** @type {WeakSet<HTMLDialogElement>} */
const reorderingDialogs = new WeakSet();

let morphHookRegistered = false;

function pruneLogicalStack() {
    for (let i = logicalStack.length - 1; i >= 0; i -= 1) {
        if (! logicalStack[i].isConnected) {
            logicalStack.splice(i, 1);
        }
    }
}

function addToLogicalStack(dialog, { promote = true } = {}) {
    pruneLogicalStack();

    const existingIndex = logicalStack.indexOf(dialog);

    if (existingIndex !== -1) {
        if (! promote) {
            return;
        }

        logicalStack.splice(existingIndex, 1);
    }

    logicalStack.push(dialog);
}

function removeFromLogicalStack(dialog) {
    const existingIndex = logicalStack.indexOf(dialog);

    if (existingIndex !== -1) {
        logicalStack.splice(existingIndex, 1);
    }

    pruneLogicalStack();

    return existingIndex !== -1;
}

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

    pruneLogicalStack();

    const trackedOpen = logicalStack.filter((item) => item.open);

    if (trackedOpen.length > 0) {
        return trackedOpen[trackedOpen.length - 1] === dialog;
    }

    const open = openOverlayDialogs();

    if (open.length === 0) {
        return true;
    }

    return open[open.length - 1] === dialog;
}

export function isReorderingOverlayDialog(dialog) {
    return dialog instanceof HTMLDialogElement && reorderingDialogs.has(dialog);
}

export function forgetOverlayDialog(dialog) {
    if (dialog instanceof HTMLDialogElement && removeFromLogicalStack(dialog)) {
        bumpOverlayModalStack();
    }
}

export function bumpOverlayModalStack() {
    window.dispatchEvent(new CustomEvent(STACK_EVENT));
}

/**
 * @param {() => void} handler
 * @param {Element | null} [element]
 * @returns {() => void}
 */
export function listenOverlayModalStack(handler, element = null) {
    const abort = new AbortController();
    stackAborts.add(abort);

    abort.signal.addEventListener('abort', () => {
        stackAborts.delete(abort);
    }, { once: true });

    const wrapped = () => {
        if (element instanceof Element && ! element.isConnected) {
            abort.abort();

            return;
        }

        try {
            handler();
        } catch {
            abort.abort();
        }
    };

    window.addEventListener(STACK_EVENT, wrapped, { signal: abort.signal });

    return () => abort.abort();
}

export function abortOverlayModalStackListeners() {
    [...stackAborts].forEach((abort) => abort.abort());
    logicalStack.length = 0;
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

/**
 * After a lower dialog re-enters the Top Layer, re-promote any open dialogs
 * above it in logicalStack so newer modals stay painted on top.
 */
function restoreTopLayerAbove(dialog) {
    pruneLogicalStack();

    const index = logicalStack.indexOf(dialog);

    if (index === -1 || index === logicalStack.length - 1) {
        return;
    }

    const above = logicalStack.slice(index + 1).filter((item) => item.open);

    above.forEach((item) => {
        reorderingDialogs.add(item);

        try {
            item.close();
            item.showModal();
        } catch {
            // Ignore dialogs detached or invalidated mid-morph.
        } finally {
            reorderingDialogs.delete(item);
        }
    });
}

export function syncOverlayDialog(dialog, shouldOpen, nextTick, { promote = true } = {}) {
    if (!(dialog instanceof HTMLDialogElement)) {
        return Promise.resolve();
    }

    if (! shouldOpen) {
        removeFromLogicalStack(dialog);

        if (dialog.open) {
            try {
                dialog.close();
            } catch {
                // Already closed after a morph or teleport.
            }

            bumpOverlayModalStack();
        }

        return Promise.resolve();
    }

    addToLogicalStack(dialog, { promote });

    const tryOpen = () => {
        const opened = showModalSafely(dialog);

        if (opened) {
            restoreTopLayerAbove(dialog);
        }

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
                restoreTopLayerAbove(dialog);
                bumpOverlayModalStack();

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

export function recoverOverlayDialog(dialog, nextTick) {
    return syncOverlayDialog(dialog, true, nextTick, { promote: false });
}

function registerLivewireMorphHook() {
    if (morphHookRegistered || typeof window.Livewire?.hook !== 'function') {
        return;
    }

    morphHookRegistered = true;

    // Livewire renders <dialog class="modal"> without `open`; keep `open` on
    // already-open dialogs during morph so they don't close and re-promote over
    // newer Top Layer dialogs.
    window.Livewire.hook('morph.updating', ({ el, toEl }) => {
        if (
            el instanceof HTMLDialogElement
            && el.classList.contains('modal')
            && el.open
            && toEl instanceof Element
            && ! toEl.hasAttribute('open')
        ) {
            toEl.setAttribute('open', el.getAttribute('open') ?? '');
        }
    });
}

function bindOverlayModalApi() {
    window.__nerdikOverlayModal = {
        syncDialog: syncOverlayDialog,
        recoverDialog: recoverOverlayDialog,
        forgetDialog: forgetOverlayDialog,
        isTopDialog: isTopOverlayDialog,
        isReordering: isReorderingOverlayDialog,
        bumpStack: bumpOverlayModalStack,
        listenStack: listenOverlayModalStack,
        abortStackListeners: abortOverlayModalStackListeners,
        stackEvent: STACK_EVENT,
    };
}

export function bootOverlayModals() {
    if (window.__nerdikOverlayModalBooted) {
        registerLivewireMorphHook();

        return;
    }

    window.__nerdikOverlayModalBooted = true;
    bindOverlayModalApi();
    registerLivewireMorphHook();

    document.addEventListener('livewire:init', registerLivewireMorphHook);
    document.addEventListener('livewire:initialized', registerLivewireMorphHook);
}

if (typeof window !== 'undefined') {
    bootOverlayModals();
}

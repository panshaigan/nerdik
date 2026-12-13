const STACK_EVENT = 'nerdik-modal-stack';

/** @type {Set<AbortController>} */
const stackAborts = new Set();

/** @type {HTMLDialogElement[]} */
const logicalStack = [];

/** @type {WeakSet<HTMLDialogElement>} */
const reorderingDialogs = new WeakSet();

/**
 * Indexes vacated by a dialog node Livewire just swapped out. The replacement
 * node is inserted there so a morph cannot become "newer" than a shelf that
 * opened on top of it. Cleared on the next microtask so a later, real open
 * still appends.
 *
 * @type {number[]}
 */
const replacementSlots = [];

let replacementSlotClearQueued = false;

let restackGeneration = 0;

/** @type {HTMLDialogElement | null} */
let lastShownDialog = null;

let morphHookRegistered = false;

function armReplacementSlot(index) {
    replacementSlots.push(index);

    if (replacementSlotClearQueued) {
        return;
    }

    replacementSlotClearQueued = true;

    queueMicrotask(() => {
        replacementSlots.length = 0;
        replacementSlotClearQueued = false;
    });
}

function takeReplacementSlot() {
    if (replacementSlots.length === 0) {
        return null;
    }

    return replacementSlots.shift();
}

function forgetLastShown(dialog) {
    if (lastShownDialog === dialog) {
        lastShownDialog = null;
    }
}

function pruneLogicalStack() {
    for (let i = logicalStack.length - 1; i >= 0; i -= 1) {
        if (! logicalStack[i].isConnected) {
            const [removed] = logicalStack.splice(i, 1);
            forgetLastShown(removed);
            armReplacementSlot(i);
        }
    }
}

/**
 * @returns {boolean} True when the dialog was not already tracked.
 */
function addToLogicalStack(dialog) {
    pruneLogicalStack();

    if (logicalStack.includes(dialog)) {
        return false;
    }

    const slot = takeReplacementSlot();

    if (slot === null) {
        logicalStack.push(dialog);
    } else {
        logicalStack.splice(Math.min(slot, logicalStack.length), 0, dialog);
    }

    return true;
}

function removeFromLogicalStack(dialog) {
    const existingIndex = logicalStack.indexOf(dialog);

    if (existingIndex !== -1) {
        logicalStack.splice(existingIndex, 1);
        forgetLastShown(dialog);

        if (! dialog.isConnected) {
            armReplacementSlot(existingIndex);
        }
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

function trackedOpenDialogs() {
    pruneLogicalStack();

    return logicalStack.filter((dialog) => dialog.isConnected && dialog.open);
}

/**
 * `dialog.open` is also true for a non-modal dialog (the open attribute set
 * without showModal()). Only `:modal` is in the Top Layer, above z-index.
 */
function isTopLayerModal(dialog) {
    if (!(dialog instanceof HTMLDialogElement) || ! dialog.open) {
        return false;
    }

    try {
        return dialog.matches(':modal');
    } catch {
        return true;
    }
}

/**
 * True when a later showModal() painted an older shelf above a newer one, or
 * a dialog is open without entering the Top Layer.
 */
function topLayerNeedsRepair() {
    const tracked = trackedOpenDialogs();

    if (tracked.length === 0) {
        return false;
    }

    if (tracked.some((dialog) => ! isTopLayerModal(dialog))) {
        return true;
    }

    return lastShownDialog instanceof HTMLDialogElement
        && lastShownDialog.isConnected
        && lastShownDialog.open
        && lastShownDialog !== tracked[tracked.length - 1];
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
    restackGeneration += 1;
    lastShownDialog = null;
    replacementSlots.length = 0;
    [...stackAborts].forEach((abort) => abort.abort());
    logicalStack.length = 0;
}

function hasOpenOverlayMenuPopover() {
    if (typeof document?.querySelector !== 'function') {
        return false;
    }

    return document.querySelector('[data-ui-overflow-menu-panel][popover]:popover-open') !== null;
}

/**
 * showModal() leaves dialogs above any already-open popovers in the Top Layer.
 * Re-open menu/toast popovers so they keep receiving clicks.
 */
function promoteOpenOverlayPopovers() {
    if (typeof document?.querySelectorAll !== 'function') {
        return;
    }

    document.querySelectorAll('[popover]:popover-open').forEach((el) => {
        if (!(el instanceof HTMLElement) || typeof el.showPopover !== 'function') {
            return;
        }

        try {
            el.hidePopover();
            el.showPopover();
        } catch {
            // Detached mid-morph.
        }
    });
}

function promoteOpenOverlayPopoversAfterPaint() {
    requestAnimationFrame(() => {
        requestAnimationFrame(() => {
            promoteOpenOverlayPopovers();
        });
    });
}

/**
 * @param {HTMLDialogElement} dialog
 */
function reopenInTopLayer(dialog) {
    // An open overflow menu owns the Top Layer. Re-showing this dialog would
    // cover the menu and steal clicks (visible but dead controls).
    if (hasOpenOverlayMenuPopover()) {
        return isTopLayerModal(dialog);
    }

    reorderingDialogs.add(dialog);

    try {
        if (dialog.open) {
            dialog.close();
        }

        dialog.showModal();
        lastShownDialog = dialog;
        promoteOpenOverlayPopoversAfterPaint();

        return true;
    } catch {
        return false;
    } finally {
        reorderingDialogs.delete(dialog);
    }
}

function showModalSafely(dialog) {
    if (!(dialog instanceof HTMLDialogElement) || ! dialog.isConnected) {
        return false;
    }

    if (isTopLayerModal(dialog)) {
        return true;
    }

    return reopenInTopLayer(dialog);
}

/**
 * Close and showModal every tracked dialog from oldest to newest so the
 * newest shelf is the last one in the Top Layer. Also rebuilds compositor
 * layers when backdrop-filter left an older dialog painted on top.
 */
function replayTopLayer() {
    pruneLogicalStack();

    const tracked = logicalStack.filter((dialog) => dialog.isConnected);

    if (tracked.length === 0) {
        return;
    }

    // Keep open shelf menus above dialogs; restacking would bury them.
    if (hasOpenOverlayMenuPopover()) {
        promoteOpenOverlayPopoversAfterPaint();

        return;
    }

    if (tracked.length === 1 && isTopLayerModal(tracked[0]) && lastShownDialog === tracked[0]) {
        return;
    }

    tracked.forEach((dialog) => {
        reorderingDialogs.add(dialog);
    });

    try {
        tracked.forEach((dialog) => {
            if (! dialog.isConnected) {
                return;
            }

            try {
                if (dialog.open) {
                    dialog.close();
                }

                dialog.showModal();
                lastShownDialog = dialog;
            } catch {
                // Detached or not yet in the document.
            }
        });
    } finally {
        tracked.forEach((dialog) => {
            reorderingDialogs.delete(dialog);
        });
    }

    promoteOpenOverlayPopoversAfterPaint();
}

/**
 * Run after same-turn showModal retries. Replays only when a later showModal
 * left an older shelf above the logical top.
 */
function scheduleTopLayerRestack() {
    const generation = ++restackGeneration;

    requestAnimationFrame(() => {
        requestAnimationFrame(() => {
            if (generation !== restackGeneration) {
                return;
            }

            if (! topLayerNeedsRepair()) {
                return;
            }

            replayTopLayer();
            bumpOverlayModalStack();
        });
    });
}

export function syncOverlayDialog(dialog, shouldOpen, nextTick) {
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

    const newlyAdded = addToLogicalStack(dialog);

    const tryOpen = () => {
        const opened = showModalSafely(dialog);

        if (opened && (newlyAdded || topLayerNeedsRepair())) {
            replayTopLayer();
        }

        if (topLayerNeedsRepair() || (opened && newlyAdded)) {
            scheduleTopLayerRestack();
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
            if (! tryOpen()) {
                requestAnimationFrame(retry);
            }
        });
    }

    requestAnimationFrame(retry);

    return Promise.resolve();
}

export function recoverOverlayDialog(dialog, nextTick) {
    return syncOverlayDialog(dialog, true, nextTick);
}

function registerLivewireMorphHook() {
    if (morphHookRegistered || typeof window.Livewire?.hook !== 'function') {
        return;
    }

    morphHookRegistered = true;

    // Livewire renders <dialog class="modal"> without `open`. Copying `open`
    // onto the incoming node keeps an already-modal dialog from dialog.close()
    // during morph, which would showModal() it again above a newer shelf.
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

import assert from 'node:assert/strict';
import { afterEach, before, describe, test } from 'node:test';

class FakeDialog {
    constructor(name) {
        this.name = name;
        this.open = false;
        this.modal = false;
        this.connected = true;
        this.className = 'modal';
        this.classList = {
            contains: (token) => this.className.split(/\s+/).includes(token),
        };
        /** @type {Record<string, Array<() => void>>} */
        this.listeners = {};
    }

    get isConnected() {
        return this.connected;
    }

    matches(selector) {
        return selector === ':modal' && this.modal;
    }

    showModal() {
        if (! this.connected) {
            throw new Error('not connected');
        }

        if (this.open) {
            throw new Error('already open');
        }

        this.open = true;
        this.modal = true;
        showOrder.push(this.name);
    }

    close() {
        this.open = false;
        this.modal = false;
        (this.listeners.close ?? []).forEach((handler) => handler());
    }

    addEventListener(type, handler) {
        this.listeners[type] ??= [];
        this.listeners[type].push(handler);
    }
}

/** @type {string[]} */
const showOrder = [];

/** @type {Array<(time: number) => void>} */
const animationFrames = [];

globalThis.HTMLDialogElement = FakeDialog;
globalThis.CustomEvent = class CustomEvent {
    constructor(type) {
        this.type = type;
    }
};
globalThis.window = {
    dispatchEvent() {},
    addEventListener() {},
};
globalThis.document = {
    addEventListener() {},
    querySelectorAll() {
        return [];
    },
};
globalThis.requestAnimationFrame = (callback) => {
    animationFrames.push(callback);

    return animationFrames.length;
};

const overlay = await import('./overlay-modal.js');

function flushFrames(limit = 6) {
    for (let i = 0; i < limit && animationFrames.length > 0; i += 1) {
        const batch = animationFrames.splice(0, animationFrames.length);
        batch.forEach((callback) => callback());
    }
}

function lastShown() {
    return showOrder.at(-1);
}

describe('overlay modal top layer', () => {
    before(() => {
        overlay.bootOverlayModals();
    });

    afterEach(() => {
        overlay.abortOverlayModalStackListeners();
        showOrder.length = 0;
        animationFrames.length = 0;
    });

    test('a newly opened shelf is showModal last, above the one already open', () => {
        const activity = new FakeDialog('activity');
        const form = new FakeDialog('form');

        overlay.syncOverlayDialog(activity, true);
        overlay.syncOverlayDialog(form, true);
        flushFrames();

        assert.equal(lastShown(), 'form');
        assert.equal(overlay.isTopOverlayDialog(form), true);
        assert.equal(activity.modal, true);
        assert.equal(form.modal, true);
    });

    test('re-syncing the older shelf does not leave it above the newer one', () => {
        const activity = new FakeDialog('activity');
        const form = new FakeDialog('form');

        overlay.syncOverlayDialog(activity, true);
        overlay.syncOverlayDialog(form, true);

        activity.modal = false;
        activity.open = false;
        overlay.recoverOverlayDialog(activity);
        flushFrames();

        assert.equal(lastShown(), 'form');
        assert.equal(overlay.isTopOverlayDialog(form), true);
    });

    test('an open dialog that is not modal is shown with showModal before the newer shelf', () => {
        const activity = new FakeDialog('activity');
        const form = new FakeDialog('form');

        overlay.syncOverlayDialog(activity, true);
        activity.modal = false;
        overlay.syncOverlayDialog(form, true);
        flushFrames();

        assert.equal(activity.modal, true);
        assert.equal(lastShown(), 'form');
    });

    test('replacing the open shelf before the next shelf opens keeps the next shelf on top', () => {
        const activity = new FakeDialog('activity');

        overlay.syncOverlayDialog(activity, true);
        activity.connected = false;
        overlay.forgetOverlayDialog(activity);

        const replaced = new FakeDialog('activity-replaced');
        const form = new FakeDialog('form');

        overlay.syncOverlayDialog(replaced, true);
        overlay.syncOverlayDialog(form, true);
        flushFrames();

        assert.equal(lastShown(), 'form');
        assert.equal(overlay.isTopOverlayDialog(replaced), false);
    });

    test('a morphed shelf node keeps its place under a shelf opened on top of it', () => {
        const activity = new FakeDialog('activity');
        const form = new FakeDialog('form');

        overlay.syncOverlayDialog(activity, true);
        overlay.syncOverlayDialog(form, true);

        activity.connected = false;
        overlay.forgetOverlayDialog(activity);

        const replaced = new FakeDialog('activity-replaced');
        overlay.syncOverlayDialog(replaced, true);
        flushFrames();

        assert.equal(lastShown(), 'form');
        assert.equal(overlay.isTopOverlayDialog(form), true);
        assert.equal(overlay.isTopOverlayDialog(replaced), false);
    });
});

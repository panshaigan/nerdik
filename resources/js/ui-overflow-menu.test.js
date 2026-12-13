import assert from 'node:assert/strict';
import { describe, test } from 'node:test';
import {
    computeOverflowMenuPosition,
    hideOpenOverflowMenuPopovers,
} from './ui-overflow-menu.js';

describe('computeOverflowMenuPosition', () => {
    test('opens upward when openUpward is forced', () => {
        const placed = computeOverflowMenuPosition({
            triggerRect: { top: 700, bottom: 740, left: 800, right: 900 },
            panelWidth: 224,
            panelHeight: 160,
            viewportWidth: 1200,
            viewportHeight: 800,
            openUpward: true,
            align: 'end',
        });

        assert.equal(placed.openUpward, true);
        assert.equal(placed.top, 700 - 2 - 160);
        assert.equal(placed.left, 900 - 224);
        assert.ok(placed.maxHeight >= 160);
    });

    test('opens downward when there is room below and openUpward is false', () => {
        const placed = computeOverflowMenuPosition({
            triggerRect: { top: 40, bottom: 80, left: 100, right: 140 },
            panelWidth: 224,
            panelHeight: 120,
            viewportWidth: 1200,
            viewportHeight: 800,
            openUpward: false,
            align: 'start',
        });

        assert.equal(placed.openUpward, false);
        assert.equal(placed.top, 82);
        assert.equal(placed.left, 100);
    });

    test('flips upward when the panel would overflow the viewport bottom', () => {
        const placed = computeOverflowMenuPosition({
            triggerRect: { top: 720, bottom: 760, left: 100, right: 140 },
            panelWidth: 224,
            panelHeight: 200,
            viewportWidth: 1200,
            viewportHeight: 800,
            openUpward: false,
            align: 'end',
        });

        assert.equal(placed.openUpward, true);
        assert.ok(placed.top < 720);
    });

    test('clamps left within the viewport', () => {
        const placed = computeOverflowMenuPosition({
            triggerRect: { top: 40, bottom: 80, left: 10, right: 50 },
            panelWidth: 300,
            panelHeight: 100,
            viewportWidth: 320,
            viewportHeight: 800,
            openUpward: false,
            align: 'end',
        });

        assert.equal(placed.left, 2);
    });
});

describe('hideOpenOverflowMenuPopovers', () => {
    test('hides open overflow menu popovers', () => {
        let hideCount = 0;
        const panel = {
            hidePopover() {
                hideCount += 1;
            },
        };

        const previousDocument = globalThis.document;
        globalThis.document = {
            querySelectorAll(selector) {
                assert.equal(selector, '[data-ui-overflow-menu-panel][popover]:popover-open');

                return [panel];
            },
        };
        globalThis.HTMLElement = class HTMLElement {};
        Object.setPrototypeOf(panel, globalThis.HTMLElement.prototype);

        try {
            hideOpenOverflowMenuPopovers();
            assert.equal(hideCount, 1);
        } finally {
            globalThis.document = previousDocument;
        }
    });
});

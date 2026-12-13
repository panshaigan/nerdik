/**
 * Shared positioning + Popover top-layer helpers for overflow menus
 * (share / calendar / propose / late-announce) that open over dialog shelves.
 *
 * Panels stay in-tree (no body teleport). A body teleport sits under the open
 * <dialog> for hit-testing even when painted; popover="manual" still escapes
 * overflow clipping via the Top Layer.
 */

/**
 * @param {{
 *   triggerRect: { top: number, bottom: number, left: number, right: number },
 *   panelWidth: number,
 *   panelHeight: number,
 *   viewportWidth: number,
 *   viewportHeight: number,
 *   openUpward?: boolean,
 *   align?: 'start' | 'end',
 *   gap?: number,
 *   minMaxHeight?: number,
 * }} input
 * @returns {{ top: number, left: number, maxHeight: number, openUpward: boolean }}
 */
export function computeOverflowMenuPosition({
    triggerRect,
    panelWidth,
    panelHeight,
    viewportWidth,
    viewportHeight,
    openUpward = false,
    align = 'end',
    gap = 2,
    minMaxHeight = 120,
}) {
    const width = Math.max(0, panelWidth);
    const height = Math.max(0, panelHeight);
    const maxLeft = Math.max(gap, viewportWidth - width - gap);
    const preferredLeft = align === 'start'
        ? triggerRect.left
        : triggerRect.right - width;
    const left = Math.min(Math.max(gap, preferredLeft), maxLeft);

    const spaceBelow = viewportHeight - triggerRect.bottom - gap;
    const spaceAbove = triggerRect.top - gap;
    const overflowsBelow = triggerRect.bottom + gap + height > viewportHeight;
    const shouldOpenUpward = openUpward
        || (overflowsBelow && spaceAbove >= height)
        || (overflowsBelow && spaceAbove > spaceBelow);

    let top;
    let maxHeight;

    if (shouldOpenUpward) {
        maxHeight = Math.max(spaceAbove, minMaxHeight);
        const usedHeight = height > 0 ? Math.min(height, maxHeight) : maxHeight;
        top = triggerRect.top - gap - usedHeight;
    } else {
        maxHeight = Math.max(spaceBelow, minMaxHeight);
        top = triggerRect.bottom + gap;
    }

    const maxTop = Math.max(gap, viewportHeight - Math.min(height || maxHeight, maxHeight) - gap);
    top = Math.min(Math.max(gap, top), maxTop);

    return {
        top,
        left,
        maxHeight,
        openUpward: shouldOpenUpward,
    };
}

/**
 * Hide any leftover overflow-menu popovers (e.g. after Alpine tears down a shelf).
 */
export function hideOpenOverflowMenuPopovers() {
    if (typeof document?.querySelectorAll !== 'function') {
        return;
    }

    document.querySelectorAll('[data-ui-overflow-menu-panel][popover]:popover-open').forEach((el) => {
        if (!(el instanceof HTMLElement) || typeof el.hidePopover !== 'function') {
            return;
        }

        try {
            el.hidePopover();
        } catch {
            // Already closed or detached.
        }
    });
}

/**
 * @param {{
 *   openUpward?: boolean,
 *   align?: 'start' | 'end',
 *   fallbackWidth?: number,
 *   minMaxHeight?: number,
 *   mobileSheet?: boolean,
 *   closeOnScroll?: boolean,
 * }} [options]
 */
export function createOverflowMenuState(options = {}) {
    const align = options.align ?? 'end';
    const fallbackWidth = options.fallbackWidth ?? 224;
    const minMaxHeight = options.minMaxHeight ?? 120;
    const mobileSheet = options.mobileSheet === true;
    const closeOnScroll = options.closeOnScroll !== false;

    return {
        isOpen: false,
        openUpward: options.openUpward === true,
        menuStyle: '',
        ignoreScrollClose: false,
        hideTimer: null,
        align,
        fallbackWidth,
        minMaxHeight,
        mobileSheet,
        closeOnScroll,

        destroy() {
            this.forceHide();
        },

        toggle() {
            if (this.isOpen) {
                this.forceHide();

                return;
            }

            this.$dispatch('ui-overflow-menu-open', { el: this.$el });
            this.isOpen = true;
            this.ignoreScrollClose = true;
            this.$nextTick(() => {
                this.promoteToTopLayer();
                this.updatePosition();
                requestAnimationFrame(() => {
                    this.promoteToTopLayer();
                    this.updatePosition();
                    requestAnimationFrame(() => {
                        this.promoteToTopLayer();
                        this.updatePosition();
                        this.ignoreScrollClose = false;
                    });
                });
            });
        },

        /**
         * Soft close after an activating click — defer hidePopover so <a>/button
         * defaults and Livewire wire:click still run.
         */
        close() {
            this.isOpen = false;
            this.clearHideTimer();
            this.hideTimer = setTimeout(() => {
                this.hideTimer = null;

                if (! this.isOpen) {
                    this.hideFromTopLayer();
                }
            }, 0);
        },

        /**
         * Immediate hide (outside click, Escape, modal close, destroy).
         */
        forceHide() {
            this.isOpen = false;
            this.clearHideTimer();
            this.hideFromTopLayer();
            this.menuStyle = '';
        },

        clearHideTimer() {
            if (this.hideTimer !== null) {
                clearTimeout(this.hideTimer);
                this.hideTimer = null;
            }
        },

        promoteToTopLayer() {
            const el = this.$refs.panel;

            if (! this.isOpen || ! el || typeof el.showPopover !== 'function') {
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

        hideFromTopLayer() {
            const el = this.$refs.panel;

            if (! el || typeof el.hidePopover !== 'function') {
                return;
            }

            try {
                if (el.matches(':popover-open')) {
                    el.hidePopover();
                }
            } catch {
                // Already closed or detached.
            }
        },

        updatePosition() {
            const trigger = this.$refs.trigger;
            const panel = this.$refs.panel;

            if (! trigger || ! panel || ! this.isOpen) {
                return;
            }

            if (this.mobileSheet && typeof window.matchMedia === 'function'
                && window.matchMedia('(max-width: 639px)').matches) {
                this.menuStyle = 'position:fixed;left:0;right:0;bottom:0;top:auto;width:100%;max-height:min(70vh,24rem);border-radius:1rem 1rem 0 0;';

                return;
            }

            const rect = trigger.getBoundingClientRect();
            const gap = 2;
            const measuredWidth = panel.offsetWidth || this.fallbackWidth;
            const panelWidth = this.mobileSheet
                ? Math.min(20 * 16, window.innerWidth - (gap * 2))
                : measuredWidth;
            const panelHeight = panel.scrollHeight || panel.offsetHeight || 0;
            const placed = computeOverflowMenuPosition({
                triggerRect: rect,
                panelWidth,
                panelHeight,
                viewportWidth: window.innerWidth,
                viewportHeight: window.innerHeight,
                openUpward: this.openUpward,
                align: this.align,
                gap,
                minMaxHeight: this.minMaxHeight,
            });

            const widthRule = this.mobileSheet ? `width:${panelWidth}px;` : '';
            this.menuStyle = `position:fixed;left:${placed.left}px;top:${placed.top}px;bottom:auto;right:auto;${widthRule}max-height:${placed.maxHeight}px;overflow-y:auto;`;
        },

        eventTouchesMenu(event) {
            const path = typeof event.composedPath === 'function'
                ? event.composedPath()
                : [];

            return path.includes(this.$refs.trigger)
                || path.includes(this.$refs.panel)
                || Boolean(this.$refs.trigger?.contains(event.target))
                || Boolean(this.$refs.panel?.contains(event.target));
        },

        onPointerDownOutside(event) {
            if (! this.isOpen) {
                return;
            }

            if (this.eventTouchesMenu(event)) {
                this.promoteToTopLayer();

                return;
            }

            this.forceHide();
        },

        onWindowScroll() {
            if (! this.closeOnScroll || this.ignoreScrollClose || ! this.isOpen) {
                return;
            }

            this.forceHide();
        },

        onModalStack() {
            if (this.isOpen) {
                this.promoteToTopLayer();
            }
        },

        onModalClose() {
            this.forceHide();
            hideOpenOverflowMenuPopovers();
        },

        /**
         * Close after choosing an item; keep the event's default / Livewire action.
         */
        onPanelActivate() {
            this.close();
        },
    };
}

if (typeof document !== 'undefined' && typeof document.addEventListener === 'function') {
    document.addEventListener('alpine:init', () => {
        if (typeof Alpine === 'undefined' || typeof Alpine.data !== 'function') {
            return;
        }

        Alpine.data('uiOverflowMenu', (options = {}) => createOverflowMenuState(options));
    });

    document.addEventListener('nerdik-modal-close', () => {
        hideOpenOverflowMenuPopovers();
    });
}

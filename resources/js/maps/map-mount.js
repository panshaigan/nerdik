/**
 * Shared helpers for Leaflet mounts that appear inside Mary/Alpine x-show tabs
 * (display:none until selected) or other deferred layouts.
 */

/**
 * @param {Element} el
 * @param {{ minWidth?: number, minHeight?: number }} [options]
 */
export function containerHasRenderableSize(el, options = {}) {
    const minWidth = options.minWidth ?? 32;
    const minHeight = options.minHeight ?? 32;
    const rect = el.getBoundingClientRect();

    return rect.width >= minWidth && rect.height >= minHeight;
}

/**
 * Run callback once `el` has a real layout size (e.g. after an x-show tab opens).
 *
 * @param {Element} el
 * @param {() => void} callback
 * @param {{ minWidth?: number, minHeight?: number }} [options]
 */
export function whenContainerReady(el, callback, options = {}) {
    let done = false;

    const finish = () => {
        if (done) {
            return;
        }
        if (!containerHasRenderableSize(el, options)) {
            return;
        }
        done = true;
        io.disconnect();
        mo.disconnect();
        callback();
    };

    const io = new IntersectionObserver(
        (entries) => {
            for (const entry of entries) {
                if (entry.isIntersecting && entry.intersectionRatio > 0) {
                    finish();
                    break;
                }
            }
        },
        { threshold: [0, 0.01] },
    );
    io.observe(el);

    const mo = new MutationObserver(() => finish());
    mo.observe(el, { attributes: true, attributeFilter: ['style', 'class', 'hidden'] });
    let parent = el.parentElement;
    while (parent && parent !== document.body) {
        mo.observe(parent, { attributes: true, attributeFilter: ['style', 'class', 'hidden'] });
        parent = parent.parentElement;
    }

    finish();
}

/**
 * @param {import('leaflet').Map} map
 * @param {number[]} [delaysMs]
 */
export function scheduleMapInvalidate(map, delaysMs = [0, 50, 200, 600]) {
    if (!map || typeof map.invalidateSize !== 'function') {
        return;
    }

    requestAnimationFrame(() => {
        map.invalidateSize({ animate: false });
    });

    delaysMs.forEach((ms) => {
        if (ms <= 0) {
            return;
        }
        setTimeout(() => {
            map.invalidateSize({ animate: false });
        }, ms);
    });
}

/**
 * Keep tiles sized correctly when a tab/panel reveals after Leaflet mounted (or remounted).
 *
 * @param {import('leaflet').Map} map
 * @param {HTMLElement} mapEl
 * @param {HTMLElement|null} [root]
 * @returns {() => void} disconnect
 */
export function attachMapVisibilityInvalidation(map, mapEl, root = null) {
    const kick = () => {
        if (!containerHasRenderableSize(mapEl, { minWidth: 2, minHeight: 2 })) {
            return;
        }
        scheduleMapInvalidate(map, [0, 120, 320]);
    };

    /** @type {ResizeObserver|null} */
    let ro = null;
    if (typeof ResizeObserver !== 'undefined') {
        ro = new ResizeObserver(() => kick());
        ro.observe(mapEl);
        if (root?.parentElement) {
            ro.observe(root.parentElement);
        }
    }

    /** @type {IntersectionObserver|null} */
    let io = null;
    if (typeof IntersectionObserver !== 'undefined') {
        io = new IntersectionObserver(
            (entries) => {
                for (const entry of entries) {
                    if (entry.isIntersecting && entry.intersectionRatio > 0) {
                        kick();
                        break;
                    }
                }
            },
            { threshold: [0, 0.01] },
        );
        io.observe(root || mapEl);
    }

    /** @type {MutationObserver|null} */
    let mo = null;
    if (typeof MutationObserver !== 'undefined') {
        mo = new MutationObserver(() => kick());
        let node = root || mapEl;
        for (let i = 0; i < 4 && node; i += 1) {
            mo.observe(node, { attributes: true, attributeFilter: ['style', 'class', 'hidden'] });
            node = node.parentElement;
        }
    }

    window.addEventListener('resize', kick);
    kick();

    return () => {
        ro?.disconnect();
        io?.disconnect();
        mo?.disconnect();
        window.removeEventListener('resize', kick);
    };
}

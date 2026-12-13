/**
 * After a map module runs, clear the in-flight LoadStarted flag when init did not stick
 * so a later morph/boot can retry (DOM may have been incomplete on the first attempt).
 * Keep the guard while a deferred mount is pending (tab still hidden / zero size).
 *
 * @param {HTMLElement} root
 * @param {string} loadKey
 * @param {string} readyKey
 * @param {string|null} [pendingKey]
 */
function releaseLoadGuardIfNotReady(root, loadKey, readyKey, pendingKey = null) {
    if (root.dataset[readyKey] === '1') {
        return;
    }
    if (pendingKey && root.dataset[pendingKey] === '1') {
        return;
    }
    delete root.dataset[loadKey];
}

function bootEventPlacesUnified() {
    document.querySelectorAll('[data-event-places-unified]').forEach((root) => {
        if (!(root instanceof HTMLElement)) {
            return;
        }
        if (root.dataset.epInitialized === '1' || root.dataset.epLoadStarted === '1') {
            return;
        }
        root.dataset.epLoadStarted = '1';
        import('./maps/event-places-unified.js')
            .then((m) => {
                m.initEventPlacesUnified(root);
                releaseLoadGuardIfNotReady(root, 'epLoadStarted', 'epInitialized');
            })
            .catch(() => {
                delete root.dataset.epLoadStarted;
            });
    });
}

function bootPlaceLocationMaps() {
    document.querySelectorAll('[data-place-location-map]').forEach((root) => {
        if (!(root instanceof HTMLElement)) {
            return;
        }
        if (
            root.dataset.plmInitialized === '1'
            || root.dataset.plmPending === '1'
            || root.dataset.plmLoadStarted === '1'
        ) {
            return;
        }
        root.dataset.plmLoadStarted = '1';
        import('./maps/place-location-map.js')
            .then((m) => {
                m.initPlaceLocationMap(root);
                releaseLoadGuardIfNotReady(root, 'plmLoadStarted', 'plmInitialized', 'plmPending');
            })
            .catch(() => {
                delete root.dataset.plmLoadStarted;
            });
    });
}

function bootPlayAreaMaps() {
    document.querySelectorAll('[data-play-area-map]').forEach((root) => {
        if (!(root instanceof HTMLElement)) {
            return;
        }
        if (
            root.dataset.pamInitialized === '1'
            || root.dataset.pamPending === '1'
            || root.dataset.pamLoadStarted === '1'
        ) {
            return;
        }
        root.dataset.pamLoadStarted = '1';
        import('./maps/play-area-map.js')
            .then((m) => {
                m.initPlayAreaMap(root);
                releaseLoadGuardIfNotReady(root, 'pamLoadStarted', 'pamInitialized', 'pamPending');
            })
            .catch(() => {
                delete root.dataset.pamLoadStarted;
            });
    });
}

function bootUserPlayAreaPreviewMaps() {
    document.querySelectorAll('[data-user-play-area-preview-map]').forEach((root) => {
        if (root.dataset.upapmInitialized === '1' || root.dataset.upapmPending === '1') {
            return;
        }
        import('./maps/user-play-area-preview-map.js')
            .then((m) => m.initUserPlayAreaPreviewMap(root))
            .catch(() => {});
    });
}

function bootEventShowMaps() {
    document.querySelectorAll('[data-event-show-map-root]').forEach((root) => {
        if (!(root instanceof HTMLElement)) {
            return;
        }
        if (root.dataset.eventShowMapInit === '1' || root.dataset.eventShowMapLoadStarted === '1') {
            return;
        }
        root.dataset.eventShowMapLoadStarted = '1';
        import('./maps/event-show-map.js')
            .then((m) => {
                m.initEventShowMap(root);
                releaseLoadGuardIfNotReady(root, 'eventShowMapLoadStarted', 'eventShowMapInit');
            })
            .catch(() => {
                delete root.dataset.eventShowMapLoadStarted;
            });
    });
}

function bootBrowseEventsMap() {
    if (!document.querySelector('[data-browse-events-map]')) {
        return;
    }
    import('./maps/browse-events-map.js')
        .then((m) => {
            m.initBrowseEventsMap();
        })
        .catch(() => {});
}

export function bootMaps() {
    bootEventPlacesUnified();
    bootPlaceLocationMaps();
    bootPlayAreaMaps();
    bootUserPlayAreaPreviewMaps();
    bootEventShowMaps();
    bootBrowseEventsMap();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootMaps);
} else {
    bootMaps();
}

window.addEventListener('load', () => {
    bootEventPlacesUnified();
    bootPlaceLocationMaps();
    bootPlayAreaMaps();
    bootUserPlayAreaPreviewMaps();
    bootEventShowMaps();
    bootBrowseEventsMap();
});

document.addEventListener('livewire:navigated', bootMaps);

// Hosting mode toggles re-insert `[data-event-places-unified]` via morph. Two gotchas:
// 1) `commit` hook `succeed` runs before the queued morph (see Livewire effect + morph microtasks),
//    so booting there can run before the new map root exists.
// 2) Injected Livewire may run before deferred Vite bundles, so `livewire:init` can fire before
//    this module registers — register on morphed and retry until Livewire is available.
let livewireMapsMorphHookRegistered = false;

function registerLivewireMapsMorphHook() {
    if (livewireMapsMorphHookRegistered) {
        return true;
    }
    if (typeof window.Livewire === 'undefined' || typeof window.Livewire.hook !== 'function') {
        return false;
    }
    livewireMapsMorphHookRegistered = true;
    window.Livewire.hook('morphed', () => {
        requestAnimationFrame(() => {
            bootMaps();
            import('./maps/event-show-map.js')
                .then((m) => m.invalidateAllEventShowMaps())
                .catch(() => {});
        });
    });

    return true;
}

document.addEventListener('livewire:init', registerLivewireMapsMorphHook);
document.addEventListener('livewire:initialized', registerLivewireMapsMorphHook);
document.addEventListener('DOMContentLoaded', registerLivewireMapsMorphHook);
window.addEventListener('load', registerLivewireMapsMorphHook);
registerLivewireMapsMorphHook();

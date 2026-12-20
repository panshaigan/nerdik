function getLivewire(root) {
    if (typeof window.Livewire === 'undefined' || typeof window.Livewire.find !== 'function') {
        return null;
    }
    const host = root.closest('[wire\\:id]');
    const wireId = host?.getAttribute('wire:id');
    if (!wireId) {
        return null;
    }

    return window.Livewire.find(wireId);
}

function callLivewireMethod(wire, method, ...args) {
    if (!wire) {
        return Promise.resolve();
    }
    if (typeof wire.call === 'function') {
        return Promise.resolve(wire.call(method, ...args));
    }
    if (typeof wire.$call === 'function') {
        return Promise.resolve(wire.$call(method, ...args));
    }

    return Promise.resolve();
}

function parseConfig(root) {
    const cfgEl = root.querySelector('script[type="application/json"][data-past-activity-prefill-config]');
    if (!cfgEl) {
        return {};
    }
    try {
        return JSON.parse(cfgEl.textContent || '{}');
    } catch {
        return {};
    }
}

function closePopup(input, popup) {
    popup.classList.add('hidden');
    popup.innerHTML = '';
    input.setAttribute('aria-expanded', 'false');
    input.removeAttribute('aria-activedescendant');
}

function openPopup(input, popup) {
    popup.classList.remove('hidden');
    input.setAttribute('aria-expanded', 'true');
}

function applySelectionStyles(popup, activeIndex) {
    [...popup.querySelectorAll('[data-past-activity-prefill-idx]')].forEach((el, idx) => {
        const isActive = idx === activeIndex;
        el.classList.toggle('bg-base-200', isActive);
        el.setAttribute('aria-selected', isActive ? 'true' : 'false');
        if (isActive) {
            el.scrollIntoView({ block: 'nearest' });
        }
    });
}

function normalizeItems(raw) {
    if (!Array.isArray(raw)) {
        return [];
    }

    return raw
        .map((item) => ({
            id: Number(item?.id),
            label: String(item?.label || ''),
        }))
        .filter((item) => Number.isInteger(item.id) && item.id > 0 && item.label !== '');
}

function debounce(fn, waitMs) {
    let timer = null;
    return (...args) => {
        clearTimeout(timer);
        timer = setTimeout(() => fn(...args), waitMs);
    };
}

const stateByRoot = new WeakMap();
let pastActivityPrefillAutocompleteBound = false;

function getState(root) {
    if (!stateByRoot.has(root)) {
        stateByRoot.set(root, { active: -1, shown: [], lastQuery: '', reqSeq: 0, loading: false });
    }

    return stateByRoot.get(root);
}

function initRoot(root) {
    if (!root) {
        return;
    }
    getState(root);
}

async function fetchSuggestions(root, query) {
    const wire = getLivewire(root);
    const state = getState(root);
    const seq = ++state.reqSeq;
    const result = await callLivewireMethod(wire, 'searchPastActivitiesForPrefill', query);
    if (seq !== state.reqSeq) {
        return [];
    }

    return normalizeItems(result);
}

function renderSuggestionItems(root, items, state) {
    const input = root.querySelector('[data-past-activity-prefill-input]');
    const popup = root.querySelector('[data-past-activity-prefill-popup]');
    if (!input || !popup) {
        return;
    }
    popup.innerHTML = '';
    state.shown = items;
    state.active = -1;

    if (items.length === 0) {
        const cfg = parseConfig(root);
        const empty = document.createElement('div');
        empty.className = 'px-3 py-2 text-sm text-base-content/60';
        empty.textContent = cfg.noResultsLabel || 'No results';
        popup.appendChild(empty);
        openPopup(input, popup);

        return;
    }

    const frag = document.createDocumentFragment();
    items.forEach((item, idx) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'block w-full cursor-pointer px-3 py-2 text-left text-sm hover:bg-base-200';
        btn.textContent = item.label;
        btn.dataset.pastActivityPrefillIdx = String(idx);
        btn.id = `past-activity-prefill-opt-${idx}`;
        btn.setAttribute('role', 'option');
        btn.setAttribute('aria-selected', 'false');
        btn.addEventListener('mousedown', (e) => e.preventDefault());
        btn.addEventListener('click', () => selectPastActivity(root, item));
        frag.appendChild(btn);
    });
    popup.appendChild(frag);
    openPopup(input, popup);
}

async function selectPastActivity(root, item) {
    const input = root.querySelector('[data-past-activity-prefill-input]');
    const popup = root.querySelector('[data-past-activity-prefill-popup]');
    if (!input || !popup || !item?.id) {
        return;
    }

    const state = getState(root);
    if (state.loading) {
        return;
    }
    state.loading = true;
    root.dataset.pastActivityPrefillSelecting = '1';

    const wire = getLivewire(root);
    await callLivewireMethod(wire, 'loadFromPastActivity', item.id);

    delete root.dataset.pastActivityPrefillSelecting;
    state.loading = false;
    closePopup(input, popup);
}

function bindDelegation() {
    if (pastActivityPrefillAutocompleteBound) {
        return;
    }
    pastActivityPrefillAutocompleteBound = true;

    const debouncedFetchByRoot = new WeakMap();

    document.addEventListener('focusin', async (event) => {
        const input = event.target.closest?.('[data-past-activity-prefill-input]');
        if (!input) {
            return;
        }
        if (input.readOnly) {
            return;
        }
        const root = input.closest('[data-past-activity-prefill-autocomplete]');
        if (!root) {
            return;
        }
        initRoot(root);
        const state = getState(root);
        state.lastQuery = '';
        const cfg = parseConfig(root);
        const live = await fetchSuggestions(root, '');
        const initial = live.length > 0 ? live : normalizeItems(cfg.initialSuggestions || []);
        renderSuggestionItems(root, initial, state);
    });

    document.addEventListener('input', (event) => {
        const input = event.target.closest?.('[data-past-activity-prefill-input]');
        if (!input) {
            return;
        }
        const root = input.closest('[data-past-activity-prefill-autocomplete]');
        if (!root) {
            return;
        }
        initRoot(root);
        const state = getState(root);
        if (root.dataset.pastActivityPrefillSelecting === '1') {
            return;
        }

        let run = debouncedFetchByRoot.get(root);
        if (!run) {
            run = debounce(async (query) => {
                const items = await fetchSuggestions(root, query);
                renderSuggestionItems(root, items, state);
            }, 220);
            debouncedFetchByRoot.set(root, run);
        }

        const query = input.value.trim();
        state.lastQuery = query;
        run(query);
    });

    document.addEventListener('keydown', (event) => {
        const input = event.target.closest?.('[data-past-activity-prefill-input]');
        if (!input) {
            return;
        }
        const root = input.closest('[data-past-activity-prefill-autocomplete]');
        const popup = root?.querySelector('[data-past-activity-prefill-popup]');
        if (!root || !popup || popup.classList.contains('hidden')) {
            return;
        }
        const state = getState(root);
        if (state.shown.length === 0) {
            return;
        }
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            state.active = (state.active + 1) % state.shown.length;
            applySelectionStyles(popup, state.active);
            input.setAttribute('aria-activedescendant', `past-activity-prefill-opt-${state.active}`);
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            state.active = state.active <= 0 ? state.shown.length - 1 : state.active - 1;
            applySelectionStyles(popup, state.active);
            input.setAttribute('aria-activedescendant', `past-activity-prefill-opt-${state.active}`);
        } else if (event.key === 'Enter') {
            event.preventDefault();
            const pick = state.active >= 0 ? state.active : 0;
            selectPastActivity(root, state.shown[pick]);
        } else if (event.key === 'Escape') {
            closePopup(input, popup);
        }
    });

    document.addEventListener('click', (event) => {
        const root = event.target.closest?.('[data-past-activity-prefill-autocomplete]');
        if (!root) {
            document.querySelectorAll('[data-past-activity-prefill-autocomplete]').forEach((candidate) => {
                const input = candidate.querySelector('[data-past-activity-prefill-input]');
                const popup = candidate.querySelector('[data-past-activity-prefill-popup]');
                if (input && popup) {
                    closePopup(input, popup);
                }
            });
            return;
        }
        const inInput = event.target.closest('[data-past-activity-prefill-input]');
        const inPopup = event.target.closest('[data-past-activity-prefill-popup]');
        if (inInput || inPopup) {
            return;
        }
        const input = root.querySelector('[data-past-activity-prefill-input]');
        const popup = root.querySelector('[data-past-activity-prefill-popup]');
        if (input && popup) {
            closePopup(input, popup);
        }
    });
}

export function bootPastActivityPrefillAutocomplete() {
    bindDelegation();
    document.querySelectorAll('[data-past-activity-prefill-autocomplete]').forEach((root) => initRoot(root));
}
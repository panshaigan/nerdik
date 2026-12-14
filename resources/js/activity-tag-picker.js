/**
 * Per-category activity tag picker (Mary-style chips + typeahead).
 * Syncs tag_ids and new_tags on the enclosing Livewire component.
 */

function norm(v) {
    return String(v || '')
        .toLowerCase()
        .trim();
}

function displayLabel(tag, locale) {
    return tag.labels?.[locale] || tag.labels?.en || tag.slug || `#${tag.id}`;
}

function normTagIds(arr) {
    return [...new Set((arr || []).map((x) => Number(x)).filter((n) => n > 0))].sort((a, b) => a - b);
}

function sameTagIds(a, b) {
    const na = normTagIds(a);
    const nb = normTagIds(b);
    return na.length === nb.length && na.every((v, i) => v === nb[i]);
}

function sameNewTagsPayload(a, b) {
    return JSON.stringify(a || []) === JSON.stringify(b || []);
}

function mergeSuggestedBringFromWire(root, payload) {
    if (typeof window.Livewire === 'undefined' || typeof window.Livewire.find !== 'function') {
        return payload;
    }
    const host = root.closest('[wire\\:id]');
    const wireId = host?.getAttribute('wire:id');
    const wire = wireId ? window.Livewire.find(wireId) : null;
    if (!wire) {
        return payload;
    }
    const get = typeof wire.get === 'function' ? wire.get.bind(wire) : typeof wire.$get === 'function' ? wire.$get.bind(wire) : null;
    if (!get) {
        return payload;
    }
    const existing = get('new_tags');
    if (!Array.isArray(existing)) {
        return payload.map((row) => ({
            ...row,
            suggested_bring: Array.isArray(row.suggested_bring) ? row.suggested_bring : [],
        }));
    }

    return payload.map((row) => {
        const match = existing.find(
            (entry) =>
                String(entry?.label || '').trim() === String(row.label || '').trim()
                && Number(entry?.category_id) === Number(row.category_id),
        );
        const suggested = match?.suggested_bring;

        return {
            ...row,
            suggested_bring: Array.isArray(suggested) ? suggested : [],
        };
    });
}

function sortByPopularity(tags) {
    return [...tags].sort((a, b) => {
        const scoreDiff = (Number(b.popularity_score) || 0) - (Number(a.popularity_score) || 0);
        if (scoreDiff !== 0) {
            return scoreDiff;
        }

        return Number(a.id) - Number(b.id);
    });
}

/** Semantic tone class suffixes; aligned with `config/activity-badges.php` and `BadgeSemantic::badgeClasses()`. */
const BADGE_TONE_CLASS = {
    primary: 'badge-primary',
    secondary: 'badge-secondary',
    accent: 'badge-accent',
    neutral: 'badge-neutral',
    info: 'badge-info',
    success: 'badge-success',
    warning: 'badge-warning',
    error: 'badge-error',
};

function readAtpLivewireSyncMethod(root) {
    const cfgEl = root.querySelector('script[type="application/json"][data-atp-config]');
    if (!cfgEl) {
        return null;
    }
    try {
        const method = JSON.parse(cfgEl.textContent || '{}').livewireSyncMethod;

        return typeof method === 'string' && method.trim() !== '' ? method.trim() : null;
    } catch {
        return null;
    }
}

function syncLivewireTagState(root, tagIds, newTagsPayload) {
    if (typeof window.Livewire === 'undefined' || typeof window.Livewire.find !== 'function') {
        return;
    }
    const host = root.closest('[wire\\:id]');
    if (!host) {
        return;
    }
    const id = host.getAttribute('wire:id');
    if (!id) {
        return;
    }
    const wire = window.Livewire.find(id);
    if (!wire) {
        return;
    }

    const syncMethod = readAtpLivewireSyncMethod(root);
    if (syncMethod && typeof wire.call === 'function') {
        wire.call(syncMethod, tagIds, newTagsPayload);

        return;
    }

    if (typeof wire.set !== 'function') {
        return;
    }
    if (typeof wire.get === 'function' || typeof wire.$get === 'function') {
        const get = typeof wire.get === 'function' ? wire.get.bind(wire) : wire.$get.bind(wire);
        if (sameTagIds(tagIds, get('tag_ids')) && sameNewTagsPayload(newTagsPayload, get('new_tags'))) {
            return;
        }
    }
    wire.set('tag_ids', tagIds);
    wire.set('new_tags', newTagsPayload);
}

function getActivityTypeIdFromLivewire(root) {
    if (typeof window.Livewire === 'undefined' || typeof window.Livewire.find !== 'function') {
        return null;
    }
    const host = root.closest('[wire\\:id]');
    const wireId = host?.getAttribute('wire:id');
    const wire = wireId ? window.Livewire.find(wireId) : null;
    if (!wire) {
        return null;
    }
    const get = typeof wire.get === 'function' ? wire.get.bind(wire) : typeof wire.$get === 'function' ? wire.$get.bind(wire) : null;
    if (!get) {
        return null;
    }
    const raw = get('activity_type_id');
    const n = Number(raw);
    return n > 0 ? n : null;
}

function isSuggestible(tag, activityTypeId, ignoreActivityTypeContexts = false) {
    if (ignoreActivityTypeContexts) {
        return true;
    }

    const ctx = tag.context_activity_type_ids;
    if (!Array.isArray(ctx) || ctx.length === 0) {
        return true;
    }
    if (activityTypeId === null || activityTypeId <= 0) {
        return false;
    }
    return ctx.map(Number).includes(activityTypeId);
}

export function initActivityTagPicker(root) {
    if (!root || root.dataset.atpInitialized === '1') {
        return;
    }

    const MAX_RESULTS = 18;

    const cfgEl = root.querySelector('script[type="application/json"][data-atp-config]');
    if (!cfgEl) {
        return;
    }

    let cfg = {};
    try {
        cfg = JSON.parse(cfgEl.textContent || '{}');
    } catch {
        cfg = {};
    }

    const locale = cfg.locale || 'en';
    const ignoreActivityTypeContexts = cfg.ignoreActivityTypeContexts === true;
    const allTags = Array.isArray(cfg.tags) ? cfg.tags : [];
    const byId = new Map(allTags.map((t) => [Number(t.id), t]));
    const selected = new Set((cfg.initialSelectedIds || []).map((x) => Number(x)));
    const explicitSelected = new Set((cfg.initialSelectedIds || []).map((x) => Number(x)));
    const autoSelected = new Set();
    let pendingNew = Array.isArray(cfg.initialNewTags) ? [...cfg.initialNewTags] : [];

    const rows = [...root.querySelectorAll('[data-atp-category-row]')];
    if (rows.length === 0) {
        return;
    }

    const categoryIdToKey = new Map(
        (cfg.categories || [])
            .filter((c) => c && (c.id ?? 0) > 0)
            .map((c) => [Number(c.id), String(c.key || '')]),
    );

    function resolveSemanticForCategoryId(cid) {
        const key = categoryIdToKey.get(Number(cid));
        const byCat = cfg.semanticByTagCategory || {};
        if (key && byCat[key] != null && String(byCat[key]).trim() !== '') {
            return String(byCat[key]).toLowerCase();
        }

        return String(cfg.defaultTaxonomySemantic || 'neutral').toLowerCase();
    }

    function chipClassesForCategoryId(cid) {
        const sem = resolveSemanticForCategoryId(cid);
        const tone = BADGE_TONE_CLASS[sem] || BADGE_TONE_CLASS.neutral;

        return `mary-tags-element badge ${tone} h-auto min-h-0 max-w-full gap-1 border-0 px-2 py-1 text-xs font-normal normal-case inline-flex items-center whitespace-normal`;
    }

    /** @type {Map<number, { input: HTMLInputElement, results: HTMLElement, chips: HTMLElement, activeIndex: number }>} */
    const rowUi = new Map();

    rows.forEach((rowEl) => {
        const catId = Number(rowEl.dataset.categoryId);
        const input = rowEl.querySelector('[data-atp-input]');
        const results = rowEl.querySelector('[data-atp-results]');
        const chips = rowEl.querySelector('[data-atp-chips]');
        if (!input || !results || !chips || !catId) {
            return;
        }
        rowUi.set(catId, { input, results, chips, activeIndex: -1 });
    });

    function countTagsInCategory(catId) {
        let n = 0;
        const cid = Number(catId);
        selected.forEach((id) => {
            const t = byId.get(id);
            if (t && Number(t.category_id) === cid) {
                n += 1;
            }
        });
        pendingNew
            .filter((t) => Number(t.category_id) === cid)
            .forEach(() => {
                n += 1;
            });

        return n;
    }

    function maxTagsForCategory(catId) {
        const raw = cfg.maxTagsPerCategory;
        if (typeof raw === 'number' && raw > 0) {
            return raw;
        }

        return Number.POSITIVE_INFINITY;
    }

    function isAtCategoryMax(catId) {
        return countTagsInCategory(catId) >= maxTagsForCategory(catId);
    }

    function clearSelectionsForCategory(catId) {
        const cid = Number(catId);
        [...selected].forEach((id) => {
            const t = byId.get(id);
            if (t && Number(t.category_id) === cid) {
                selected.delete(id);
                explicitSelected.delete(id);
                autoSelected.delete(id);
            }
        });
        pendingNew = pendingNew.filter((t) => Number(t.category_id) !== cid);
    }

    function clearAutoSelectionsForCategory(catId) {
        const cid = Number(catId);
        [...autoSelected].forEach((id) => {
            if (explicitSelected.has(id)) {
                return;
            }
            const t = byId.get(id);
            if (t && Number(t.category_id) === cid) {
                selected.delete(id);
                autoSelected.delete(id);
            }
        });
    }

    function categoryHasExplicitOrPending(catId) {
        const cid = Number(catId);
        if (cid <= 0) {
            return false;
        }
        for (const id of explicitSelected) {
            const t = byId.get(id);
            if (t && Number(t.category_id) === cid) {
                return true;
            }
        }

        return pendingNew.some((t) => Number(t.category_id) === cid);
    }

    function updateInputPlaceholders() {
        const fallback = String(cfg.inputPlaceholder || cfg.strings?.typeToSearch || '');
        rowUi.forEach((ui) => {
            const base = (ui.input?.dataset?.atpPlaceholder || '').trim() || fallback;
            const catId = Number(ui.input?.closest?.('[data-atp-category-row]')?.dataset?.categoryId);
            if (!ui.input || !Number.isFinite(catId) || catId <= 0) {
                return;
            }
            const atMax = isAtCategoryMax(catId);
            ui.input.disabled = atMax;
            ui.input.classList.toggle('pointer-events-none', atMax);
            ui.input.classList.toggle('opacity-40', atMax);
            ui.input.placeholder = countTagsInCategory(catId) > 0 ? '' : base;
        });
    }

    function tagIdsForLivewireSync() {
        let ids = Array.from(selected);
        if (cfg.limitSyncedTagIdsToCategoryRows === true) {
            const rowCategoryIds = new Set([...rowUi.keys()]);
            ids = ids.filter((id) => {
                const tag = byId.get(Number(id));
                return tag != null && rowCategoryIds.has(Number(tag.category_id));
            });
        }

        return ids
            .sort((a, b) => a - b)
            .map((id) => Number(id));
    }

    function emitTagsChange() {
        const tagIds = tagIdsForLivewireSync();
        const newTagsPayload = mergeSuggestedBringFromWire(
            root,
            pendingNew.map((t) => ({
                label: t.label,
                category_id: Number(t.category_id),
            })),
        );
        syncLivewireTagState(root, tagIds, newTagsPayload);
        root.dispatchEvent(
            new CustomEvent('activity-tags-changed', {
                bubbles: true,
                detail: { tagIds, newTags: newTagsPayload },
            })
        );
    }

    function clearRowStack(catId) {
        const ui = rowUi.get(catId);
        const row = ui?.input.closest('[data-atp-category-row]');
        if (row) {
            row.style.zIndex = '';
        }
    }

    /** Later category rows share z-index and paint over earlier dropdowns; raise the open row. */
    function prepareOpenDropdown(catId) {
        rowUi.forEach((_, id) => {
            if (id !== catId) {
                closeResults(id);
            }
        });
        const row = rowUi.get(catId)?.input.closest('[data-atp-category-row]');
        if (row) {
            row.style.zIndex = '2000';
        }
    }

    function closeResults(catId) {
        const ui = rowUi.get(catId);
        if (!ui) {
            return;
        }
        ui.results.classList.add('hidden');
        ui.activeIndex = -1;
        clearRowStack(catId);
    }

    function resultButtons(catId) {
        const ui = rowUi.get(catId);
        if (!ui) {
            return [];
        }
        return Array.from(ui.results.querySelectorAll('button[data-atp-item="1"]'));
    }

    function paintActive(catId) {
        const ui = rowUi.get(catId);
        if (!ui) {
            return;
        }
        const items = resultButtons(catId);
        items.forEach((el, idx) => el.classList.toggle('bg-base-200', idx === ui.activeIndex));
        if (ui.activeIndex >= 0) {
            items[ui.activeIndex]?.scrollIntoView({ block: 'nearest' });
        }
    }

    function removeTag(id) {
        const n = Number(id);
        selected.delete(n);
        explicitSelected.delete(n);
        autoSelected.delete(n);
        renderAllRows();
    }

    function removePending(catId, labelNorm) {
        pendingNew = pendingNew.filter((t) => !(Number(t.category_id) === catId && norm(t.label) === labelNorm));
        renderAllRows();
    }

    function isGenreCategoryId(catId) {
        return categoryIdToKey.get(Number(catId)) === 'genre';
    }

    function isGenreTag(tag) {
        return tag != null && isGenreCategoryId(tag.category_id);
    }

    function hasGenreAmongSelected() {
        for (const id of selected) {
            if (isGenreTag(byId.get(id))) {
                return true;
            }
        }

        return pendingNew.some((t) => isGenreCategoryId(t.category_id));
    }

    function addWithAttached(id) {
        const rootId = Number(id);
        if (!rootId) {
            return;
        }

        const rootTag = byId.get(rootId);
        const catId = rootTag ? Number(rootTag.category_id) : 0;
        if (catId > 0 && maxTagsForCategory(catId) === 1) {
            clearSelectionsForCategory(catId);
        } else if (catId > 0) {
            clearAutoSelectionsForCategory(catId);
        }

        if (!selected.has(rootId)) {
            selected.add(rootId);
            explicitSelected.add(rootId);
            autoSelected.delete(rootId);
        } else {
            explicitSelected.add(rootId);
            autoSelected.delete(rootId);
        }

        if (cfg.attachRelatedTags === false) {
            renderAllRows();

            return;
        }

        if (hasGenreAmongSelected()) {
            renderAllRows();

            return;
        }

        const queue = [];
        const visited = new Set([rootId]);
        (rootTag?.related_ids || []).forEach((aid) => {
            const relatedId = Number(aid);
            if (relatedId > 0 && !visited.has(relatedId)) {
                visited.add(relatedId);
                queue.push(relatedId);
            }
        });

        while (queue.length > 0 && !hasGenreAmongSelected()) {
            const curId = queue.shift();
            if (!curId) {
                continue;
            }

            const tag = byId.get(curId);
            const relatedCatId = tag ? Number(tag.category_id) : 0;
            const skipAttach =
                !selected.has(curId) && relatedCatId > 0 && categoryHasExplicitOrPending(relatedCatId);

            if (!selected.has(curId) && !skipAttach) {
                selected.add(curId);
                autoSelected.add(curId);
            }

            (tag?.related_ids || []).forEach((aid) => {
                const relatedId = Number(aid);
                if (relatedId > 0 && !visited.has(relatedId)) {
                    visited.add(relatedId);
                    queue.push(relatedId);
                }
            });
        }

        renderAllRows();
    }

    function addNewTagLabel(label, categoryId) {
        const l = label.trim();
        if (!l) {
            return;
        }
        const cid = Number(categoryId);
        if (isAtCategoryMax(cid)) {
            if (maxTagsForCategory(cid) === 1) {
                clearSelectionsForCategory(cid);
            } else {
                return;
            }
        }
        if (pendingNew.some((t) => norm(t.label) === norm(l) && Number(t.category_id) === cid)) {
            return;
        }
        pendingNew.push({ label: l, category_id: cid });
        renderAllRows();
    }

    function exactTagForQuery(q, categoryId) {
        const qn = norm(q);
        if (!qn) {
            return null;
        }
        const activityTypeId = getActivityTypeIdFromLivewire(root);
        return (
            allTags.find((t) => {
                if (Number(t.category_id) !== Number(categoryId)) {
                    return false;
                }
                if (!isSuggestible(t, activityTypeId, ignoreActivityTypeContexts)) {
                    return false;
                }
                const labels = Object.values(t.labels || {}).map(norm);
                const aliases = (t.aliases || []).map(norm);
                const hay = [...labels, ...aliases, norm(t.slug)];
                return hay.includes(qn);
            }) || null
        );
    }

    function tagsForCategoryRow(categoryId, q) {
        const activityTypeId = getActivityTypeIdFromLivewire(root);
        const qn = norm(q);
        let pool = allTags.filter((t) => Number(t.category_id) === Number(categoryId) && isSuggestible(t, activityTypeId, ignoreActivityTypeContexts));

        if (!qn) {
            return sortByPopularity(pool).slice(0, MAX_RESULTS);
        }

        return sortByPopularity(
            pool
                .map((tag) => {
                    const labels = Object.values(tag.labels || {}).map(norm);
                    const aliases = (tag.aliases || []).map((a) => norm(a));
                    const hay = [...labels, ...aliases, norm(tag.slug)];
                    const matched = hay.some((h) => h.includes(qn));
                    return matched ? tag : null;
                })
                .filter(Boolean),
        ).slice(0, MAX_RESULTS);
    }

    function buildResults(catId, q) {
        const ui = rowUi.get(catId);
        if (!ui) {
            return;
        }
        if (isAtCategoryMax(catId)) {
            closeResults(catId);
            return;
        }
        const { results } = ui;
        results.innerHTML = '';
        ui.activeIndex = -1;

        const found = tagsForCategoryRow(catId, q);
        if (!found.length) {
            const qn = norm(q);
            if (qn) {
                const make = document.createElement('button');
                make.type = 'button';
                make.dataset.atpItem = '1';
                make.className =
                    'block w-full px-3 py-2 text-left text-sm font-medium text-primary hover:bg-base-200';
                make.textContent = `+ ${cfg.strings?.createTag || 'Create tag'}: "${q.trim()}"`;
                make.addEventListener('click', () => {
                    addNewTagLabel(q.trim(), catId);
                    ui.input.value = '';
                    closeResults(catId);
                });
                results.appendChild(make);
                prepareOpenDropdown(catId);
                results.classList.remove('hidden');
            } else {
                closeResults(catId);
            }
            return;
        }

        const qn = norm(q);
        const exact = qn
            ? found.some((t) =>
                  [norm(displayLabel(t, locale)), norm(t.labels?.en || ''), ...(t.aliases || []).map(norm)].includes(qn)
              )
            : false;

        const frag = document.createDocumentFragment();
        found.forEach((t) => {
            const b = document.createElement('button');
            b.type = 'button';
            b.dataset.atpItem = '1';
            b.className = 'block w-full cursor-pointer px-3 py-2 text-left text-sm hover:bg-base-200';
            const local = displayLabel(t, locale);
            const en = t.labels?.en && norm(t.labels.en) !== norm(local) ? ` / ${t.labels.en}` : '';
            b.textContent = `${local}${en}`;
            b.addEventListener('click', () => {
                addWithAttached(t.id);
                ui.input.value = '';
                closeResults(catId);
            });
            frag.appendChild(b);
        });

        if (qn && !exact) {
            const make = document.createElement('button');
            make.type = 'button';
            make.dataset.atpItem = '1';
            make.className =
                'block w-full border-t border-base-300 px-3 py-2 text-left text-sm font-medium text-primary hover:bg-base-200';
            make.textContent = `+ ${cfg.strings?.createTag || 'Create tag'}: "${q.trim()}"`;
            make.addEventListener('click', () => {
                addNewTagLabel(q.trim(), catId);
                ui.input.value = '';
                closeResults(catId);
            });
            frag.appendChild(make);
        }

        results.appendChild(frag);
        prepareOpenDropdown(catId);
        results.classList.remove('hidden');
    }

    function renderRowChips(catId) {
        const ui = rowUi.get(catId);
        if (!ui) {
            return;
        }
        const { chips } = ui;
        chips.innerHTML = '';

        Array.from(selected)
            .sort((a, b) => a - b)
            .forEach((id) => {
                const t = byId.get(id);
                if (!t || Number(t.category_id) !== Number(catId)) {
                    return;
                }
                const label = displayLabel(t, locale);
                const isAuto = autoSelected.has(id) && !explicitSelected.has(id);
                const chip = document.createElement('span');
                chip.className = chipClassesForCategoryId(catId);
                chip.append(document.createTextNode(label));
                if (isAuto) {
                    chip.append(document.createTextNode(' '));
                    const badge = document.createElement('span');
                    badge.className = 'rounded bg-base-300 px-1 py-0.5 text-[10px] uppercase';
                    badge.textContent = cfg.strings?.auto || 'auto';
                    chip.appendChild(badge);
                }
                chip.append(document.createTextNode(' '));
                const removeBtn = document.createElement('button');
                removeBtn.type = 'button';
                removeBtn.className = 'shrink-0 opacity-60 hover:opacity-100';
                removeBtn.dataset.rm = String(id);
                removeBtn.textContent = '×';
                removeBtn.addEventListener('click', () => removeTag(id));
                chip.appendChild(removeBtn);
                chips.appendChild(chip);
            });

        pendingNew
            .filter((t) => Number(t.category_id) === Number(catId))
            .forEach((t) => {
                const chip = document.createElement('span');
                chip.className = chipClassesForCategoryId(catId);
                chip.append(document.createTextNode(t.label));
                chip.append(document.createTextNode(' '));
                const removeBtn = document.createElement('button');
                removeBtn.type = 'button';
                removeBtn.className = 'shrink-0 opacity-60 hover:opacity-100';
                removeBtn.dataset.rmPending = norm(t.label);
                removeBtn.textContent = '×';
                removeBtn.addEventListener('click', () => removePending(catId, norm(t.label)));
                chip.appendChild(removeBtn);
                chips.appendChild(chip);
            });

        const row = ui.input.closest('[data-atp-category-row]');
        if (row?.dataset.atpSuggested === '1') {
            if (countTagsInCategory(catId) > 0) {
                row.dataset.atpSuggestedFilled = '1';
            } else {
                delete row.dataset.atpSuggestedFilled;
            }
        }
    }

    function renderAllRows() {
        rowUi.forEach((_, catId) => renderRowChips(catId));
        updateInputPlaceholders();
        emitTagsChange();
    }

    rowUi.forEach((ui, catId) => {
        const { input } = ui;
        const fieldShell = input.closest('[data-atp-field]');
        if (fieldShell && fieldShell.dataset.atpShellClickBound !== '1') {
            fieldShell.dataset.atpShellClickBound = '1';
            fieldShell.addEventListener('click', (e) => {
                const t = e.target;
                if (t === input) {
                    return;
                }
                if (t.closest?.('button')) {
                    return;
                }
                input.focus();
                buildResults(catId, input.value);
            });
        }
        input.addEventListener('input', () => buildResults(catId, input.value));
        input.addEventListener('focus', () => buildResults(catId, input.value));
        input.addEventListener('keydown', (e) => {
            const items = resultButtons(catId);
            const dropdownOpen = !ui.results.classList.contains('hidden') && items.length > 0;

            if (e.key === 'ArrowDown') {
                if (!dropdownOpen) {
                    return;
                }
                e.preventDefault();
                ui.activeIndex = (ui.activeIndex + 1 + items.length) % items.length;
                paintActive(catId);
                return;
            }
            if (e.key === 'ArrowUp') {
                if (!dropdownOpen) {
                    return;
                }
                e.preventDefault();
                ui.activeIndex = (ui.activeIndex - 1 + items.length) % items.length;
                paintActive(catId);
                return;
            }
            if (e.key === 'Enter' || e.key === ',') {
                e.preventDefault();
                const q = input.value.replace(/,/g, '').trim();
                if (!q) {
                    closeResults(catId);
                    return;
                }
                if (dropdownOpen && ui.activeIndex >= 0) {
                    items[ui.activeIndex]?.click();
                    return;
                }
                const exact = exactTagForQuery(q, catId);
                if (exact) {
                    addWithAttached(exact.id);
                    input.value = '';
                    closeResults(catId);
                    return;
                }
                addNewTagLabel(q, catId);
                input.value = '';
                closeResults(catId);
                return;
            }
            if (e.key === 'Escape') {
                closeResults(catId);
            }
        });
    });

    document.addEventListener('click', (e) => {
        if (!root.contains(e.target)) {
            rowUi.forEach((_, catId) => closeResults(catId));
        }
    });

    renderAllRows();
    root.dataset.atpInitialized = '1';
}

export function bootActivityTagPickers(container = document) {
    container.querySelectorAll('[data-activity-tag-picker]').forEach((el) => {
        initActivityTagPicker(el);
    });
}

function norm(v) {
    return String(v || '').toLowerCase().trim();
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

function sortByPopularity(tags) {
    return [...tags].sort((a, b) => {
        const scoreDiff = (Number(b.popularity_score) || 0) - (Number(a.popularity_score) || 0);
        if (scoreDiff !== 0) {
            return scoreDiff;
        }
        return Number(a.id) - Number(b.id);
    });
}

function tagCategoryKey(tag) {
    return String(tag?.category_key || '').trim();
}

function orderedCategoryKeysForDisplay(categoryOrder, groupedKeys) {
    const seen = new Set();
    const ordered = [];
    (categoryOrder || []).forEach((key) => {
        const normalized = String(key || '').trim();
        if (!normalized || seen.has(normalized) || !groupedKeys.has(normalized)) {
            return;
        }
        seen.add(normalized);
        ordered.push(normalized);
    });
    [...groupedKeys].sort().forEach((key) => {
        if (!seen.has(key)) {
            ordered.push(key);
        }
    });
    return ordered;
}

function fillTagsByCategoryOrder(pool, categoryOrder, limits = {}) {
    const { maxPerCategory, maxTotal } = limits;
    const byKey = new Map();
    pool.forEach((tag) => {
        const key = tagCategoryKey(tag) || 'other';
        if (!byKey.has(key)) {
            byKey.set(key, []);
        }
        byKey.get(key).push(tag);
    });
    byKey.forEach((tags, key) => {
        const sorted = sortByPopularity(tags);
        if (maxPerCategory != null) {
            byKey.set(key, sorted.slice(0, maxPerCategory));
        } else {
            byKey.set(key, sorted);
        }
    });

    const keys = orderedCategoryKeysForDisplay(categoryOrder, new Set(byKey.keys()));
    const result = [];
    for (const key of keys) {
        const tags = byKey.get(key) || [];
        for (const tag of tags) {
            if (maxTotal != null && result.length >= maxTotal) {
                return result;
            }
            result.push(tag);
        }
    }
    return result;
}

/**
 * Sync tag state into the nearest Livewire component that wraps this selector.
 * Window-level Alpine listeners using $wire can attach to the wrong component when multiple Livewire roots exist (e.g. nav + form).
 */
function syncLivewireTagState(root, tagIds, newTagsPayload) {
    if (root.dataset.tsSkipLivewireSync === '1') {
        return;
    }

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
    if (!wire || typeof wire.set !== 'function') {
        return;
    }

    if (root.hasAttribute('data-browse-tag-selector') && typeof wire.call === 'function') {
        wire.call('syncBrowseTagsFromSelector', tagIds, newTagsPayload);
        return;
    }

    wire.set('tag_ids', tagIds);
    wire.set('new_tags', newTagsPayload);
}

export function initTagSelector(root) {
    if (root.dataset.tsInitialized) return;

    const MAX_RESULTS = 18;

    const cfgEl = root.querySelector('script[type="application/json"][data-ts-config]');
    const input = root.querySelector('[data-ts-input]');
    const results = root.querySelector('[data-ts-results]');
    const chips = root.querySelector('[data-ts-chips]');
    const hiddenIds = root.querySelector('[data-ts-hidden-ids]');
    const newTagsWrap = root.querySelector('[data-ts-new-wrap]');
    const newTags = root.querySelector('[data-ts-new]');
    if (!cfgEl || !input || !results || !chips || !hiddenIds || !newTagsWrap || !newTags) return;

    const fieldShell = input.closest('[data-ts-field]');

    let cfg = {};
    try {
        cfg = JSON.parse(cfgEl.textContent || '{}');
    } catch {
        cfg = {};
    }

    const locale = cfg.locale || 'en';
    const allowCreate = cfg.allowCreate !== false;
    const allTags = Array.isArray(cfg.tags) ? cfg.tags : [];
    const categories = Array.isArray(cfg.categories) ? cfg.categories : [];
    const categoryNameById = new Map(categories.map((c) => [Number(c.id), String(c.name || '')]));
    const categoryNameByKey = new Map(categories.map((c) => [String(c.key || ''), String(c.name || '')]));
    const browseSuggestions = cfg.browseSuggestions || null;
    const browseCategoryOrder = Array.isArray(browseSuggestions?.categoryOrder) ? browseSuggestions.categoryOrder : [];
    const browseHiddenOnEmpty = new Set(
        Array.isArray(browseSuggestions?.hiddenCategoryKeysOnEmptySearch)
            ? browseSuggestions.hiddenCategoryKeysOnEmptySearch.map((k) => String(k || '').trim()).filter(Boolean)
            : []
    );
    const isBrowseSelector = root.hasAttribute('data-browse-tag-selector');
    const browseMaxPerCategory = Number(browseSuggestions?.maxPerCategory) || 7;
    const browseSearchLimit = Number(browseSuggestions?.searchLimit) || 30;
    const emptyFillLimits = isBrowseSelector ? { maxPerCategory: browseMaxPerCategory } : { maxTotal: MAX_RESULTS };
    const byId = new Map(allTags.map((t) => [Number(t.id), t]));
    const selected = new Set((cfg.initialSelectedIds || []).map((x) => Number(x)));
    const explicitSelected = new Set((cfg.initialSelectedIds || []).map((x) => Number(x)));
    const autoSelected = new Set();
    let pendingNew = Array.isArray(cfg.initialNewTags) ? [...cfg.initialNewTags] : [];
    let activeIndex = -1;
    const browseSearchDebounceMs = 400;
    let browseSearchDebounce = null;
    let browseSearchRequestId = 0;
    let browseSearchLoading = false;
    /** @type {{ tags: object[], events: object[], activities: object[] }|null} */
    let browseSearchResults = null;
    /** @type {string|null} */
    let browseSearchQuery = null;
    /** @type {string|null} */
    let browseSearchLastFetchedQuery = null;

    const browseTextSearch = cfg.browseTextSearch;

    function findBrowseWire() {
        if (typeof window.Livewire === 'undefined' || typeof window.Livewire.find !== 'function') {
            return null;
        }
        const host = root.closest('[wire\\:id]');
        const id = host?.getAttribute('wire:id');
        if (!id) {
            return null;
        }
        const wire = window.Livewire.find(id);
        if (!wire || typeof wire.call !== 'function') {
            return null;
        }
        return wire;
    }

    function mergeTagsIntoById(tags) {
        (tags || []).forEach((tag) => {
            const id = Number(tag.id);
            if (id > 0) {
                byId.set(id, tag);
            }
        });
    }

    function normalizeBrowseSuggestionsPayload(payload) {
        if (!payload || typeof payload !== 'object') {
            return { tags: [], events: [], activities: [] };
        }
        if (Array.isArray(payload)) {
            return { tags: payload, events: [], activities: [] };
        }

        return {
            tags: Array.isArray(payload.tags) ? payload.tags : [],
            events: Array.isArray(payload.events) ? payload.events : [],
            activities: Array.isArray(payload.activities) ? payload.activities : [],
        };
    }

    function renderBrowseLoadingSpinner() {
        results.innerHTML = '';
        activeIndex = -1;
        const wrap = document.createElement('div');
        wrap.className = 'flex items-center justify-center gap-2 px-4 py-6 text-sm text-base-content/70';
        wrap.dataset.tsLoading = '1';
        wrap.setAttribute('role', 'status');

        const spinner = document.createElement('span');
        spinner.className = 'loading loading-spinner loading-sm text-primary';
        spinner.setAttribute('aria-hidden', 'true');

        const label = document.createElement('span');
        label.textContent = cfg.strings?.browseSuggestionsLoading || 'Loading suggestions…';

        wrap.appendChild(spinner);
        wrap.appendChild(label);
        results.appendChild(wrap);
        results.classList.remove('hidden');
    }

    function setBrowseSearchLoading(loading) {
        browseSearchLoading = loading;
        if (loading && isBrowseSelector) {
            renderBrowseLoadingSpinner();
        }
    }

    function scheduleBrowseTagSearch(q) {
        if (!isBrowseSelector) {
            return;
        }
        const trimmed = String(q || '').trim();
        if (browseSearchDebounce) {
            clearTimeout(browseSearchDebounce);
            browseSearchDebounce = null;
        }
        if (!trimmed) {
            browseSearchResults = null;
            browseSearchQuery = null;
            browseSearchLastFetchedQuery = null;
            setBrowseSearchLoading(false);
            buildResults('');
            return;
        }
        if (trimmed === browseSearchLastFetchedQuery && browseSearchResults !== null) {
            buildResults(trimmed);
            return;
        }
        const requestId = ++browseSearchRequestId;
        browseSearchQuery = trimmed;
        setBrowseSearchLoading(true);
        browseSearchDebounce = setTimeout(() => {
            browseSearchDebounce = null;
            const wire = findBrowseWire();
            if (!wire) {
                setBrowseSearchLoading(false);
                buildResults(trimmed);
                return;
            }
            wire
                .call('searchBrowseSuggestions', trimmed)
                .then((payload) => {
                    if (requestId !== browseSearchRequestId || browseSearchQuery !== trimmed) {
                        return;
                    }
                    browseSearchResults = normalizeBrowseSuggestionsPayload(payload);
                    browseSearchLastFetchedQuery = trimmed;
                    mergeTagsIntoById(browseSearchResults.tags);
                    setBrowseSearchLoading(false);
                    buildResults(trimmed);
                })
                .catch(() => {
                    if (requestId !== browseSearchRequestId) {
                        return;
                    }
                    browseSearchResults = null;
                    browseSearchLastFetchedQuery = null;
                    setBrowseSearchLoading(false);
                    buildResults(trimmed);
                });
        }, browseSearchDebounceMs);
    }

    let browseTextQuery = String(browseTextSearch?.value || '').trim();

    function renderBrowseTextChip() {
        if (!browseTextSearch?.enabled) {
            return;
        }

        chips.querySelectorAll('[data-ts-browse-text-chip="1"]').forEach((el) => el.remove());
        if (!browseTextQuery) {
            return;
        }

        const chip = document.createElement('span');
        chip.dataset.tsBrowseTextChip = '1';
        chip.className =
            'inline-flex max-w-full items-center gap-1 rounded-full border border-secondary/40 bg-secondary/10 px-3 py-1 text-xs text-base-content';
        chip.title = cfg.strings?.browseTextSearchHint || 'Text search';

        const label = document.createElement('span');
        label.className = 'sr-only';
        label.textContent = `${cfg.strings?.browseTextSearchLabel || 'Text search'}:`;

        const value = document.createElement('span');
        value.className = 'min-w-0 truncate';
        value.textContent = browseTextQuery;

        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'opacity-60 hover:opacity-100';
        remove.setAttribute('aria-label', cfg.strings?.browseTextSearchRemove || 'Remove text search');
        remove.textContent = '×';
        remove.addEventListener('click', () => {
            setBrowseTextQuery('');
            renderBrowseTextChip();
        });

        chip.append(label, value, remove);
        chips.appendChild(chip);
        updateInputPlaceholder();
    }

    /** Browse only: set Livewire name/description query (`q`) and keep inline text chip in sync. */
    function setBrowseTextQuery(raw) {
        if (!browseTextSearch?.enabled) {
            return;
        }
        const prop = browseTextSearch.property || 'q';
        if (typeof window.Livewire === 'undefined' || typeof window.Livewire.find !== 'function') {
            return;
        }
        const host = root.closest('[wire\\:id]');
        const id = host?.getAttribute('wire:id');
        const wire = id ? window.Livewire.find(id) : null;
        if (!wire || typeof wire.set !== 'function') {
            return;
        }
        const get =
            typeof wire.get === 'function' ? wire.get.bind(wire) : typeof wire.$get === 'function' ? wire.$get.bind(wire) : null;
        const val = String(raw ?? '').trim();
        browseTextQuery = val;
        if (get && get(prop) === val) {
            renderBrowseTextChip();
            return;
        }
        wire.set(prop, val);
        renderBrowseTextChip();
    }

    /** Clear typing field only (does not change committed text search `q`). */
    function clearTagSearchInput() {
        input.value = '';
    }

    if (browseTextSearch?.enabled) {
        input.value = '';
    }

    const defaultPlaceholder =
        input.dataset.tsPlaceholder || input.getAttribute('placeholder') || '';

    function hasVisibleChips() {
        return (
            selected.size > 0 ||
            pendingNew.length > 0 ||
            (browseTextSearch?.enabled && browseTextQuery.length > 0)
        );
    }

    function updateInputPlaceholder() {
        const showPlaceholder = !hasVisibleChips();
        input.placeholder = showPlaceholder ? defaultPlaceholder : '';
        fieldShell?.classList.toggle('ts-has-selection', !showPlaceholder);
    }

    function emitTagsChange() {
        const tagIds = Array.from(selected)
            .sort((a, b) => a - b)
            .map((id) => Number(id));
        const newTagsPayload = pendingNew.map((t) => ({
            label: t.label,
            category_id: Number(t.category_id),
        }));

        if (typeof window.Livewire !== 'undefined' && typeof window.Livewire.find === 'function') {
            const host = root.closest('[wire\\:id]');
            const id = host?.getAttribute('wire:id');
            const wire = id ? window.Livewire.find(id) : null;
            const get =
                wire && (typeof wire.get === 'function' ? wire.get.bind(wire) : typeof wire.$get === 'function' ? wire.$get.bind(wire) : null);
            if (get && sameTagIds(tagIds, get('tag_ids')) && sameNewTagsPayload(newTagsPayload, get('new_tags'))) {
                return;
            }
        }

        syncLivewireTagState(root, tagIds, newTagsPayload);
        root.dispatchEvent(
            new CustomEvent('tags-changed', {
                bubbles: true,
                detail: { tagIds, newTags: newTagsPayload },
            })
        );
    }

    function updateHiddenInputs() {
        hiddenIds.innerHTML = '';
        Array.from(selected)
            .sort((a, b) => a - b)
            .forEach((id) => {
                const inp = document.createElement('input');
                inp.type = 'hidden';
                inp.name = 'tag_ids[]';
                inp.value = String(id);
                hiddenIds.appendChild(inp);
            });
    }

    function renderPendingNew() {
        newTags.innerHTML = '';
        pendingNew.forEach((t, idx) => {
            const row = document.createElement('div');
            row.className = 'flex items-center gap-2 rounded-md border border-base-300 bg-base-100 px-2 py-1';

            const name = document.createElement('span');
            name.className = 'text-sm';
            name.textContent = t.label;

            const sel = document.createElement('select');
            sel.className = 'select select-bordered select-xs';
            categories.forEach((cat) => {
                const opt = document.createElement('option');
                opt.value = String(cat.id);
                opt.textContent = cat.name;
                opt.selected = Number(t.category_id) === Number(cat.id);
                sel.appendChild(opt);
            });
            sel.addEventListener('change', () => {
                pendingNew[idx].category_id = Number(sel.value);
                renderPendingNew();
            });

            const rm = document.createElement('button');
            rm.type = 'button';
            rm.className = 'btn btn-ghost btn-square h-8 w-8 min-h-8';
            rm.textContent = '×';
            rm.addEventListener('click', () => {
                pendingNew = pendingNew.filter((_, i) => i !== idx);
                renderPendingNew();
            });

            row.append(name, sel, rm);

            const hLabel = document.createElement('input');
            hLabel.type = 'hidden';
            hLabel.name = `new_tags[${idx}][label]`;
            hLabel.value = t.label;

            const hCategory = document.createElement('input');
            hCategory.type = 'hidden';
            hCategory.name = `new_tags[${idx}][category_id]`;
            hCategory.value = String(Number(t.category_id));

            row.append(hLabel, hCategory);

            newTags.appendChild(row);
        });

        newTagsWrap.classList.toggle('hidden', pendingNew.length === 0);
        updateInputPlaceholder();
        emitTagsChange();
    }

    function removeTag(id) {
        const n = Number(id);
        selected.delete(n);
        explicitSelected.delete(n);
        autoSelected.delete(n);
        renderSelected();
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

    function categoryHasExplicitSelection(catId) {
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

    function addWithAttached(id) {
        const rootId = Number(id);
        if (root.hasAttribute('data-browse-tag-selector')) {
            if (!rootId || selected.has(rootId)) return;
            selected.add(rootId);
            explicitSelected.add(rootId);
            autoSelected.delete(rootId);
            renderSelected();
            return;
        }

        const rootTag = byId.get(rootId);
        const rootCatId = rootTag ? Number(rootTag.category_id) : 0;
        if (rootCatId > 0) {
            clearAutoSelectionsForCategory(rootCatId);
        }

        const stack = [{ id: rootId, isAuto: false }];
        const visited = new Set();
        while (stack.length) {
            const curMeta = stack.pop();
            const cur = curMeta?.id;
            if (!cur || visited.has(cur)) continue;
            visited.add(cur);

            const t = byId.get(cur);
            const catId = t ? Number(t.category_id) : 0;
            const isAuto = Boolean(curMeta?.isAuto);
            const skipAttach =
                isAuto && !selected.has(cur) && catId > 0 && categoryHasExplicitSelection(catId);

            if (!selected.has(cur) && !skipAttach) {
                selected.add(cur);
                if (isAuto) {
                    autoSelected.add(cur);
                } else {
                    explicitSelected.add(cur);
                    autoSelected.delete(cur);
                }
            } else if (!isAuto) {
                selected.add(cur);
                explicitSelected.add(cur);
                autoSelected.delete(cur);
            }

            (t?.related_ids || []).forEach((aid) => {
                const relatedId = Number(aid);
                if (relatedId > 0 && !visited.has(relatedId)) {
                    stack.push({ id: relatedId, isAuto: true });
                }
            });
        }
        renderSelected();
    }

    function renderSelected() {
        chips.innerHTML = '';
        Array.from(selected)
            .sort((a, b) => a - b)
            .forEach((id) => {
                const t = byId.get(id);
                const label = t ? displayLabel(t, locale) : `#${id}`;
                const catName = t?.category_name || categoryNameById.get(Number(t?.category_id || 0)) || '';
                const cat = catName ? ` (${catName})` : '';
                const isAuto = autoSelected.has(id) && !explicitSelected.has(id);
                const chip = document.createElement('span');
                chip.className =
                    'pointer-events-none inline-flex items-center gap-1 rounded-full border border-base-300 bg-base-200 px-3 py-1 text-xs';
                chip.append(document.createTextNode(`${label}${cat}`));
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
                removeBtn.className = 'pointer-events-auto opacity-60 hover:opacity-100';
                removeBtn.dataset.rm = String(id);
                removeBtn.textContent = '×';
                removeBtn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    removeTag(id);
                });
                chip.appendChild(removeBtn);
                chips.appendChild(chip);
            });
        renderBrowseTextChip();
        updateInputPlaceholder();
        updateHiddenInputs();
        emitTagsChange();
    }

    function closeResults() {
        results.classList.add('hidden');
        activeIndex = -1;
    }

    function resultButtons() {
        return Array.from(results.querySelectorAll('button[data-ts-item="1"], a[data-ts-listing-item="1"]'));
    }

    function paintActive() {
        const items = resultButtons();
        items.forEach((el, idx) => el.classList.toggle('bg-base-200', idx === activeIndex));
        if (activeIndex >= 0) items[activeIndex]?.scrollIntoView({ block: 'nearest' });
    }

    function addNewTagLabel(label) {
        const l = label.trim();
        if (!l) return;
        if (pendingNew.some((t) => norm(t.label) === norm(l))) return;
        pendingNew.push({ label: l, category_id: Number(categories[0]?.id || 0) });
        renderPendingNew();
    }

    /** Returns the tag object if the query matches an existing tag label/slug/alias exactly. */
    function exactTagForQuery(q) {
        const qn = norm(q);
        if (!qn) return null;
        return (
            allTags.find((t) => {
                const labels = Object.values(t.labels || {}).map(norm);
                const aliases = (t.aliases || []).map(norm);
                const hay = [...labels, ...aliases, norm(t.slug)];
                return hay.includes(qn);
            }) || null
        );
    }

    function filterTagsByQuery(pool, qn) {
        return sortByPopularity(
            pool
                .map((tag) => {
                    const labels = Object.values(tag.labels || {}).map(norm);
                    const aliases = (tag.aliases || []).map((a) => norm(a));
                    const hay = [...labels, ...aliases, norm(tag.slug)];
                    const matched = hay.some((h) => h.includes(qn));
                    return matched ? tag : null;
                })
                .filter(Boolean)
        );
    }

    function appendListingSuggestionSection(parent, title, items) {
        if (!items.length) {
            return;
        }
        const head = document.createElement('div');
        head.className =
            'px-2 py-1 text-[10px] font-semibold uppercase tracking-wide text-base-content/50 border-t border-base-300/60 first:border-t-0 first:pt-0';
        head.textContent = title;
        parent.appendChild(head);
        items.forEach((item) => {
            const link = document.createElement('a');
            link.href = String(item.url || '#');
            link.dataset.tsListingItem = '1';
            link.className =
                'block w-full cursor-pointer px-2 py-1.5 text-left text-sm hover:bg-base-200 rounded-md no-underline text-base-content';
            link.textContent = String(item.label || '');
            link.addEventListener('click', (e) => {
                e.stopPropagation();
                closeResults();
            });
            parent.appendChild(link);
        });
    }

    function buildResults(q) {
        if (isBrowseSelector && browseSearchLoading && browseSearchQuery === String(q || '').trim()) {
            return;
        }

        results.innerHTML = '';
        activeIndex = -1;
        const qn = norm(q);
        const trimmedQuery = String(q || '').trim();

        let pool = allTags;
        if (!qn && browseHiddenOnEmpty.size > 0) {
            pool = pool.filter((tag) => !browseHiddenOnEmpty.has(tagCategoryKey(tag)));
        }

        let found;
        let listingEvents = [];
        let listingActivities = [];
        if (!qn) {
            found = fillTagsByCategoryOrder(pool, browseCategoryOrder, emptyFillLimits);
        } else if (isBrowseSelector && browseSearchQuery === trimmedQuery && browseSearchResults !== null) {
            found = fillTagsByCategoryOrder(browseSearchResults.tags, browseCategoryOrder, {
                maxTotal: browseSearchLimit,
            });
            listingEvents = browseSearchResults.events || [];
            listingActivities = browseSearchResults.activities || [];
        } else {
            if (isBrowseSelector) {
                closeResults();
                return;
            }
            found = fillTagsByCategoryOrder(filterTagsByQuery(pool, qn), browseCategoryOrder, emptyFillLimits);
        }

        const hasListings = listingEvents.length > 0 || listingActivities.length > 0;
        if (!found.length && !hasListings) {
            closeResults();
            return;
        }

        const grouped = new Map();
        found.forEach((tag) => {
            const key = tagCategoryKey(tag) || 'other';
            if (!grouped.has(key)) {
                const displayName =
                    tag.category_name ||
                    categoryNameByKey.get(key) ||
                    categoryNameById.get(Number(tag.category_id || 0)) ||
                    key;
                grouped.set(key, { displayName, tags: [] });
            }
            grouped.get(key).tags.push(tag);
        });

        const exact = qn
            ? found.some((t) =>
                  [norm(displayLabel(t, locale)), norm(t.labels?.en || ''), ...(t.aliases || []).map(norm)].includes(
                      qn
                  )
              )
            : false;

        const frag = document.createDocumentFragment();
        const groupKeys =
            browseCategoryOrder.length > 0
                ? orderedCategoryKeysForDisplay(browseCategoryOrder, new Set(grouped.keys()))
                : [...grouped.keys()];

        const appendTagButton = (parent, t) => {
            const b = document.createElement('button');
            b.type = 'button';
            b.dataset.tsItem = '1';
            b.className = 'block w-full cursor-pointer px-2 py-1.5 text-left text-sm hover:bg-base-200 rounded-md';
            const local = displayLabel(t, locale);
            const en = t.labels?.en && norm(t.labels.en) !== norm(local) ? ` / ${t.labels.en}` : '';
            b.textContent = `${local}${en}`;
            b.addEventListener('click', () => {
                addWithAttached(t.id);
                clearTagSearchInput();
                closeResults();
            });
            parent.appendChild(b);
        };

        const appendCategoryGroup = (parent, key) => {
            const group = grouped.get(key);
            if (!group) {
                return;
            }
            const head = document.createElement('div');
            head.className = 'px-1 py-1 text-[10px] font-semibold uppercase tracking-wide text-base-content/50';
            head.textContent = group.displayName;
            parent.appendChild(head);
            group.tags.forEach((t) => appendTagButton(parent, t));
        };

        if (isBrowseSelector) {
            const grid = document.createElement('div');
            grid.className = 'grid grid-cols-1 gap-x-4 gap-y-2 px-2 py-1 sm:grid-cols-2 lg:grid-cols-3';
            groupKeys.forEach((key) => {
                const column = document.createElement('div');
                column.className = 'min-w-0 flex flex-col';
                appendCategoryGroup(column, key);
                if (column.childElementCount > 0) {
                    grid.appendChild(column);
                }
            });
            if (grid.childElementCount > 0) {
                frag.appendChild(grid);
            }

            const listingsWrap = document.createElement('div');
            listingsWrap.className = 'border-t border-base-300/60 px-1 py-1';
            appendListingSuggestionSection(
                listingsWrap,
                cfg.strings?.browseSuggestionsEvents || 'Events',
                listingEvents
            );
            appendListingSuggestionSection(
                listingsWrap,
                cfg.strings?.browseSuggestionsActivities || 'Activities',
                listingActivities
            );
            if (listingsWrap.childElementCount > 0) {
                frag.appendChild(listingsWrap);
            }
        } else {
            groupKeys.forEach((key) => {
                appendCategoryGroup(frag, key);
            });
        }

        if (allowCreate && qn && !exact) {
            const make = document.createElement('button');
            make.type = 'button';
            make.dataset.tsItem = '1';
            make.className = 'block w-full cursor-pointer border-t border-base-300 px-3 py-2 text-left text-sm font-medium text-primary hover:bg-base-200';
            make.textContent = `+ ${cfg.strings?.createTag || 'Create tag'}: "${q.trim()}"`;
            make.addEventListener('click', () => {
                addNewTagLabel(q.trim());
                clearTagSearchInput();
                closeResults();
            });
            frag.appendChild(make);
        }

        results.appendChild(frag);
        results.classList.remove('hidden');
    }

    if (fieldShell && fieldShell.dataset.tsShellClickBound !== '1') {
        fieldShell.dataset.tsShellClickBound = '1';
        fieldShell.addEventListener('click', (e) => {
            const t = e.target;
            if (t.closest?.('[data-ts-chips] button')) {
                return;
            }
            if (t === input || t.closest?.('[data-ts-input]')) {
                return;
            }
            if (t.closest?.('[data-ts-chips]')) {
                input.focus();
                return;
            }
            input.focus();
        });
    }

    function openSuggestionsForCurrentInput() {
        const value = input.value;
        const trimmed = String(value || '').trim();
        if (isBrowseSelector && norm(value)) {
            if (trimmed !== browseSearchLastFetchedQuery || browseSearchResults === null) {
                scheduleBrowseTagSearch(value);
            }
        } else if (isBrowseSelector) {
            scheduleBrowseTagSearch('');
        }
        buildResults(value);
    }

    input.addEventListener('input', () => {
        openSuggestionsForCurrentInput();
    });
    input.addEventListener('focus', () => {
        openSuggestionsForCurrentInput();
    });
    input.addEventListener('keydown', (e) => {
        const items = resultButtons();
        const dropdownOpen = !results.classList.contains('hidden') && items.length > 0;

        if (e.key === 'ArrowDown') {
            if (!dropdownOpen) return;
            e.preventDefault();
            activeIndex = (activeIndex + 1 + items.length) % items.length;
            paintActive();
            return;
        }
        if (e.key === 'ArrowUp') {
            if (!dropdownOpen) return;
            e.preventDefault();
            activeIndex = (activeIndex - 1 + items.length) % items.length;
            paintActive();
            return;
        }
        if (e.key === 'Backspace' && input.value === '') {
            e.preventDefault();
            const removeButtons = chips.querySelectorAll('button[data-rm]');
            const lastRemove = removeButtons[removeButtons.length - 1];
            if (lastRemove?.dataset?.rm) {
                removeTag(lastRemove.dataset.rm);
            }
            return;
        }
        if (e.key === 'Delete' && input.value === '') {
            e.preventDefault();
            return;
        }
        if (e.key === 'Enter' || e.key === ',') {
            e.preventDefault();
            const q = input.value.replace(/,/g, '').trim();
            if (!q) {
                closeResults();
                setBrowseTextQuery('');
                return;
            }
            if (dropdownOpen && activeIndex >= 0) {
                items[activeIndex]?.click();
                return;
            }
            const exact = exactTagForQuery(q);
            if (exact) {
                addWithAttached(exact.id);
                clearTagSearchInput();
                closeResults();
                return;
            }
            if (!allowCreate) {
                closeResults();
                setBrowseTextQuery(q);
                clearTagSearchInput();
                return;
            }
            addNewTagLabel(q);
            clearTagSearchInput();
            closeResults();
            return;
        }
        if (e.key === 'Escape') {
            closeResults();
        }
    });

    document.addEventListener('click', (e) => {
        if (!root.contains(e.target)) closeResults();
    });

    renderSelected();
    renderPendingNew();
    updateInputPlaceholder();
    root.dataset.tsInitialized = '1';

    // Deferred module load often finishes after focusin already fired — open suggestions now.
    if (document.activeElement === input || (fieldShell && fieldShell.contains(document.activeElement))) {
        openSuggestionsForCurrentInput();
    }
}


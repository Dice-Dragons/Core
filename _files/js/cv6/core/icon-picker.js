((window, document) => {
    'use strict';

    const RECENT_STORAGE_KEY = 'cv6_frontend_recent_icons_v1';
    const MAX_RECENT = 18;
    const responseCache = new Map();

    function readRecentIcons() {
        try {
            const raw = window.localStorage.getItem(RECENT_STORAGE_KEY);
            if (!raw) {
                return [];
            }
            const parsed = JSON.parse(raw);
            return Array.isArray(parsed)
                ? parsed.filter((v) => typeof v === 'string' && v.trim() !== '').slice(0, MAX_RECENT)
                : [];
        } catch (e) {
            return [];
        }
    }

    function saveRecentIcon(iconValue) {
        if (!iconValue) {
            return;
        }
        try {
            const list = readRecentIcons().filter((v) => v !== iconValue);
            list.unshift(iconValue);
            window.localStorage.setItem(RECENT_STORAGE_KEY, JSON.stringify(list.slice(0, MAX_RECENT)));
        } catch (e) {
            // Ignore storage quota or private-mode restrictions
        }
    }

    XF.cv6IconPicker = XF.Element.newHandler({
        eventNameSpace: 'cv6IconPicker',

        options: {
            browseUrl: null,
            size: 'full',
            restrictProviders: '',
            presets: '',
            defaultCategory: 'popular',
            optional: 1,
            phraseChoose: 'Choose icon',
            phraseChange: 'Change icon',
            phraseNone: 'No icon selected',
            phraseNoResults: 'No matching icons found.',
            phraseNoRecent: 'Icons you select will appear here for quick access.',
            phraseLoading: 'Loading icons...',
            phraseLoadMore: 'Load more icons',
        },

        valueInput: null,
        previewEl: null,
        labelEl: null,
        toggleEls: [],
        toggleBtn: null,
        toggleLabelEl: null,
        clearBtns: [],
        panelEl: null,
        searchInput: null,
        searchClearBtn: null,
        closeBtn: null,
        providersWrap: null,
        categoriesWrap: null,
        bodyEl: null,
        statusEl: null,
        gridEl: null,
        moreWrap: null,
        moreBtn: null,
        hoverInfoEl: null,

        isOpen: false,
        isInOverlay: false,
        hasLoadedOnce: false,
        activeProvider: 'all',
        activeCategory: 'popular',
        currentQuery: '',
        currentPage: 1,
        requestId: 0,
        searchTimer: null,
        currentItems: [],

        init() {
            const root = this.target;
            this.valueInput = root.querySelector('.js-cv6IconPickerValue');
            this.previewEl = root.querySelector('.js-cv6IconPickerPreview');
            this.labelEl = root.querySelector('.js-cv6IconPickerLabel');
            this.toggleEls = Array.from(root.querySelectorAll('.js-cv6IconPickerToggle'));
            this.toggleBtn = root.querySelector('.js-cv6IconPickerToggleBtn') || this.toggleEls[0] || null;
            this.toggleLabelEl = root.querySelector('.js-cv6IconPickerToggleLabel');
            this.clearBtns = Array.from(root.querySelectorAll('.js-cv6IconPickerClear'));
            this.panelEl = root.querySelector('.js-cv6IconPickerPanel');
            this.searchInput = root.querySelector('.js-cv6IconPickerSearch');
            this.searchClearBtn = root.querySelector('.js-cv6IconPickerSearchClear');
            this.closeBtn = root.querySelector('.js-cv6IconPickerClose');
            this.providersWrap = root.querySelector('.js-cv6IconPickerProviders');
            this.categoriesWrap = root.querySelector('.js-cv6IconPickerCategories');
            this.bodyEl = root.querySelector('.cv6IconPicker-body');
            this.statusEl = root.querySelector('.js-cv6IconPickerStatus');
            this.gridEl = root.querySelector('.js-cv6IconPickerGrid');
            this.moreWrap = root.querySelector('.js-cv6IconPickerMoreWrap');
            this.moreBtn = root.querySelector('.js-cv6IconPickerMore');
            this.hoverInfoEl = root.querySelector('.js-cv6IconPickerHoverInfo');

            if (!this.valueInput || !this.panelEl || !this.gridEl || !this.options.browseUrl) {
                return;
            }

            this.activeCategory = this.options.defaultCategory || 'popular';
            this.isInOverlay = Boolean(root.closest('.overlay, .overlay-container'));
            if (this.isInlinePanel()) {
                root.classList.add('is-inlinePanel');
            }

            this.toggleEls.forEach((el) => {
                XF.on(el, 'click', this.onToggleClick.bind(this));
                if (el.tagName === 'INPUT') {
                    XF.on(el, 'keydown', (e) => {
                        if (e.key === 'Enter' || e.key === ' ') {
                            e.preventDefault();
                            this.onToggleClick(e);
                        }
                    });
                }
            });
            this.clearBtns.forEach((btn) => {
                XF.on(btn, 'click', this.onClearClick.bind(this));
            });
            if (this.closeBtn) {
                XF.on(this.closeBtn, 'click', () => this.close(true));
            }
            if (this.searchInput) {
                XF.on(this.searchInput, 'input', this.onSearchInput.bind(this));
                XF.on(this.searchInput, 'keydown', this.onSearchKeyDown.bind(this));
            }
            if (this.searchClearBtn) {
                XF.on(this.searchClearBtn, 'click', this.onSearchClear.bind(this));
            }
            if (this.providersWrap) {
                XF.on(this.providersWrap, 'click', this.onProviderClick.bind(this));
            }
            if (this.categoriesWrap) {
                XF.on(this.categoriesWrap, 'click', this.onCategoryClick.bind(this));
            }
            if (this.moreBtn) {
                XF.on(this.moreBtn, 'click', this.onLoadMoreClick.bind(this));
            }

            XF.on(this.gridEl, 'click', this.onGridClick.bind(this));
            XF.on(this.gridEl, 'keydown', this.onGridKeyDown.bind(this));
            XF.on(this.gridEl, 'mouseover', this.onGridHover.bind(this));
            XF.on(this.gridEl, 'focusin', this.onGridHover.bind(this));
            XF.on(this.panelEl, 'keydown', this.onPanelKeyDown.bind(this));

            XF.on(document, 'click', (e) => {
                if (this.isOpen && !this.isInlinePanel() && !this.target.contains(e.target)) {
                    this.close(false);
                }
            });
        },

        isInlinePanel() {
            return this.isInOverlay && this.options.size !== 'mini';
        },

        onToggleClick(e) {
            e.preventDefault();
            if (this.isOpen) {
                this.close(false);
            } else {
                this.open();
            }
        },

        open() {
            if (this.isOpen) {
                return;
            }
            this.isOpen = true;
            this.target.classList.add('is-open');
            this.panelEl.setAttribute('aria-hidden', 'false');
            if (this.toggleBtn) {
                this.toggleBtn.setAttribute('aria-expanded', 'true');
            }
            this.toggleEls.forEach((el) => {
                if (el.hasAttribute('aria-expanded')) {
                    el.setAttribute('aria-expanded', 'true');
                }
            });

            if (!this.hasLoadedOnce) {
                this.hasLoadedOnce = true;
                this.fetchItems(1, false);
            } else if (this.activeCategory === 'recent' && this.currentQuery === '') {
                this.fetchItems(1, false);
            }

            XF.Animate.fadeDown(this.panelEl, {
                speed: XF.config.speed.fast,
                complete: () => {
                    XF.layoutChange();
                    if (this.isOpen && this.searchInput) {
                        this.searchInput.focus();
                    }
                },
            });
        },

        close(restoreFocus = false) {
            if (!this.isOpen) {
                return;
            }
            this.isOpen = false;
            this.panelEl.setAttribute('aria-hidden', 'true');
            if (this.toggleBtn) {
                this.toggleBtn.setAttribute('aria-expanded', 'false');
            }
            this.toggleEls.forEach((el) => {
                if (el.hasAttribute('aria-expanded')) {
                    el.setAttribute('aria-expanded', 'false');
                }
            });
            if (restoreFocus && this.toggleBtn) {
                this.toggleBtn.focus();
            }

            XF.Animate.fadeUp(this.panelEl, {
                speed: XF.config.speed.fast,
                complete: () => {
                    if (!this.isOpen) {
                        this.target.classList.remove('is-open');
                    }
                    XF.layoutChange();
                },
            });
        },

        animateBodyResize(mutateFn) {
            if (!this.bodyEl || !this.isOpen || window.getComputedStyle(this.panelEl).display === 'none') {
                mutateFn();
                return;
            }

            const fromHeight = this.bodyEl.offsetHeight;
            this.bodyEl.style.height = '';
            this.bodyEl.style.overflow = '';
            mutateFn();
            const toHeight = this.bodyEl.offsetHeight;

            if (fromHeight <= 0 || Math.abs(toHeight - fromHeight) <= 2) {
                XF.layoutChange();
                return;
            }

            XF.Animate.animate(this.bodyEl, {
                speed: XF.config.speed.fast,
                start: (el) => {
                    el.style.height = fromHeight + 'px';
                    el.style.overflow = 'hidden';
                    return { fromHeight, deltaHeight: toHeight - fromHeight };
                },
                step: (el, { delta, fromHeight: startH, deltaHeight }) => {
                    el.style.height = Math.max(0, startH + deltaHeight * delta) + 'px';
                },
                finish: (el) => {
                    el.style.height = '';
                    el.style.overflow = '';
                    XF.layoutChange();
                },
            });
        },

        onClearClick(e) {
            e.preventDefault();
            e.stopPropagation();
            const btn = e.target.closest('.js-cv6IconPickerClear');
            if (btn && btn.disabled) {
                return;
            }
            this.setSelection('', '', '');
            if (this.isOpen) {
                this.close(true);
            }
        },

        onSearchInput() {
            const q = this.searchInput.value.trim();
            if (this.searchClearBtn) {
                this.searchClearBtn.classList.toggle('is-hidden', q === '');
            }

            clearTimeout(this.searchTimer);
            this.searchTimer = setTimeout(() => {
                if (q === this.currentQuery) {
                    return;
                }
                this.currentQuery = q;
                this.syncCategoryHighlight();
                this.fetchItems(1, false);
            }, 220);
        },

        onSearchKeyDown(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                clearTimeout(this.searchTimer);
                this.currentQuery = this.searchInput.value.trim();
                this.syncCategoryHighlight();
                this.fetchItems(1, false);
            } else if (e.key === 'ArrowDown') {
                const firstTile = this.gridEl.querySelector('.cv6IconPicker-tile');
                if (firstTile) {
                    e.preventDefault();
                    firstTile.focus();
                }
            }
        },

        onSearchClear(e) {
            e.preventDefault();
            this.searchInput.value = '';
            this.currentQuery = '';
            if (this.searchClearBtn) {
                this.searchClearBtn.classList.add('is-hidden');
            }
            this.syncCategoryHighlight();
            this.fetchItems(1, false);
            this.searchInput.focus();
        },

        onProviderClick(e) {
            const btn = e.target.closest('.js-cv6IconPickerProvider');
            if (!btn) {
                return;
            }
            e.preventDefault();
            const provider = btn.getAttribute('data-provider') || 'all';
            if (provider === this.activeProvider) {
                return;
            }

            this.activeProvider = provider;
            this.providersWrap.querySelectorAll('.js-cv6IconPickerProvider').forEach((el) => {
                const isActive = el === btn;
                el.classList.toggle('is-active', isActive);
                el.setAttribute('aria-selected', isActive ? 'true' : 'false');
            });

            this.fetchItems(1, false);
        },

        onCategoryClick(e) {
            const btn = e.target.closest('.js-cv6IconPickerCategory');
            if (!btn) {
                return;
            }
            e.preventDefault();

            const category = btn.getAttribute('data-category') || 'popular';
            this.activeCategory = category;

            // Clicking a category exits active text search cleanly
            if (this.currentQuery !== '' && this.searchInput) {
                this.searchInput.value = '';
                this.currentQuery = '';
                if (this.searchClearBtn) {
                    this.searchClearBtn.classList.add('is-hidden');
                }
            }

            this.syncCategoryHighlight();
            this.fetchItems(1, false);
        },

        syncCategoryHighlight() {
            if (!this.categoriesWrap) {
                return;
            }
            const searching = this.currentQuery !== '';
            this.categoriesWrap.querySelectorAll('.js-cv6IconPickerCategory').forEach((el) => {
                const isActive = !searching && el.getAttribute('data-category') === this.activeCategory;
                el.classList.toggle('is-active', isActive);
                el.setAttribute('aria-selected', isActive ? 'true' : 'false');
            });
        },

        onLoadMoreClick(e) {
            e.preventDefault();
            this.fetchItems(this.currentPage + 1, true);
        },

        fetchItems(page, append) {
            const reqId = ++this.requestId;
            this.currentPage = page;

            const isRecent = this.currentQuery === '' && this.activeCategory === 'recent';
            const recentList = isRecent ? readRecentIcons() : [];

            if (isRecent && recentList.length === 0) {
                this.animateBodyResize(() => {
                    this.currentItems = [];
                    this.gridEl.innerHTML = '';
                    this.setStatus(this.options.phraseNoRecent);
                    this.toggleMore(false);
                    this.setHoverInfo('');
                });
                return;
            }

            const params = {
                q: this.currentQuery,
                provider: this.activeProvider,
                category: this.activeCategory,
                page: page,
            };

            if (this.options.restrictProviders) {
                params.restrict_providers = this.options.restrictProviders;
            }
            if (this.options.presets && this.activeCategory === 'presets') {
                params.presets = this.options.presets;
            }
            if (isRecent) {
                params.recent = recentList.join(',');
            }

            const cacheKey = isRecent
                ? null
                : JSON.stringify([this.options.browseUrl, params.q, params.provider, params.category, params.restrict_providers || '', params.presets || '', params.page]);

            if (cacheKey && responseCache.has(cacheKey)) {
                this.renderResponse(responseCache.get(cacheKey), append);
                return;
            }

            if (!append) {
                this.gridEl.innerHTML = '';
                this.setStatus(this.options.phraseLoading);
                this.toggleMore(false);
            }

            XF.ajax('GET', this.options.browseUrl, params, (data) => {
                if (reqId !== this.requestId) {
                    return;
                }
                const payload = (data && Array.isArray(data.items))
                    ? data
                    : { items: [], hasMore: false };

                if (cacheKey) {
                    responseCache.set(cacheKey, payload);
                }

                this.renderResponse(payload, append);
            }, { skipDefault: true });
        },

        renderResponse(data, append) {
            const items = Array.isArray(data.items) ? data.items : [];
            const currentVal = this.valueInput.value.trim();

            this.animateBodyResize(() => {
                if (!append) {
                    this.currentItems = items.slice();
                    this.gridEl.innerHTML = '';
                } else {
                    this.currentItems = this.currentItems.concat(items);
                }

                if (this.currentItems.length === 0) {
                    this.setStatus(
                        this.activeCategory === 'recent' && this.currentQuery === ''
                            ? this.options.phraseNoRecent
                            : this.options.phraseNoResults
                    );
                    this.toggleMore(false);
                    this.setHoverInfo('');
                    return;
                }

                this.setStatus('');

                const fragment = document.createDocumentFragment();
                items.forEach((item) => {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'cv6IconPicker-tile';
                    btn.setAttribute('role', 'option');
                    btn.setAttribute('data-value', item.value || '');
                    btn.setAttribute('data-label', item.label || item.value || '');
                    btn.setAttribute('data-provider-title', item.providerTitle || '');
                    btn.setAttribute('aria-label', item.label || item.value || '');
                    btn.title = item.label + (item.providerTitle ? ' (' + item.providerTitle + ')' : '');
                    btn.innerHTML = item.html || '';

                    const isSelected = currentVal !== '' && item.value === currentVal;
                    btn.classList.toggle('is-selected', isSelected);
                    btn.setAttribute('aria-selected', isSelected ? 'true' : 'false');

                    fragment.appendChild(btn);
                });

                this.gridEl.appendChild(fragment);
                this.toggleMore(Boolean(data.hasMore));
            });
        },

        onGridClick(e) {
            const tile = e.target.closest('.cv6IconPicker-tile');
            if (!tile) {
                return;
            }
            e.preventDefault();

            const value = tile.getAttribute('data-value') || '';
            const label = tile.getAttribute('data-label') || value;
            const html = tile.innerHTML;

            saveRecentIcon(value);
            this.setSelection(value, label, html);
            this.close(true);
        },

        onGridHover(e) {
            const tile = e.target.closest('.cv6IconPicker-tile');
            if (!tile) {
                return;
            }
            const label = tile.getAttribute('data-label') || '';
            const providerTitle = tile.getAttribute('data-provider-title') || '';
            this.setHoverInfo(providerTitle ? label + ' \u00B7 ' + providerTitle : label);
        },

        onGridKeyDown(e) {
            const tile = e.target.closest('.cv6IconPicker-tile');
            if (!tile) {
                return;
            }

            const tiles = Array.from(this.gridEl.querySelectorAll('.cv6IconPicker-tile'));
            const idx = tiles.indexOf(tile);
            if (idx === -1) {
                return;
            }

            let nextIdx = -1;
            const cols = this.getGridColumnCount();

            if (e.key === 'ArrowRight') {
                nextIdx = Math.min(tiles.length - 1, idx + 1);
            } else if (e.key === 'ArrowLeft') {
                nextIdx = Math.max(0, idx - 1);
            } else if (e.key === 'ArrowDown') {
                nextIdx = Math.min(tiles.length - 1, idx + cols);
            } else if (e.key === 'ArrowUp') {
                if (idx - cols < 0 && this.searchInput) {
                    e.preventDefault();
                    this.searchInput.focus();
                    return;
                }
                nextIdx = Math.max(0, idx - cols);
            }

            if (nextIdx !== -1 && nextIdx !== idx) {
                e.preventDefault();
                tiles[nextIdx].focus();
            }
        },

        onPanelKeyDown(e) {
            if (e.key === 'Escape') {
                e.preventDefault();
                this.close(true);
            }
        },

        getGridColumnCount() {
            const style = window.getComputedStyle(this.gridEl);
            const cols = (style.gridTemplateColumns || '').trim().split(/\s+/).filter(Boolean).length;
            return cols > 0 ? cols : 6;
        },

        setSelection(value, label, html) {
            this.valueInput.value = value;
            const hasValue = value !== '';

            this.target.classList.toggle('has-value', hasValue);

            if (this.previewEl) {
                if (hasValue && html) {
                    this.previewEl.innerHTML = html;
                } else {
                    this.previewEl.innerHTML = XF.Icon.getIcon('default', 'fa-icons', 'cv6IconPicker-placeholderIcon');
                }
                this.previewEl.setAttribute('title', hasValue ? (label || value) : this.options.phraseNone);
            }

            if (this.labelEl) {
                if (this.labelEl.tagName === 'INPUT') {
                    this.labelEl.value = hasValue ? (label || value) : '';
                } else {
                    this.labelEl.textContent = hasValue ? (label || value) : this.options.phraseNone;
                    this.labelEl.classList.toggle('is-empty', !hasValue);
                }
            }

            const actionLabel = hasValue ? this.options.phraseChange : this.options.phraseChoose;
            if (this.toggleLabelEl) {
                this.toggleLabelEl.textContent = actionLabel;
            }
            if (this.toggleBtn && this.options.size === 'mini') {
                this.toggleBtn.setAttribute('title', actionLabel);
                this.toggleBtn.setAttribute('aria-label', actionLabel);
            }

            this.clearBtns.forEach((btn) => {
                if (btn.classList.contains('cv6IconPicker-inlineClear')) {
                    btn.classList.toggle('is-hidden', !hasValue);
                } else {
                    btn.disabled = !hasValue;
                    btn.classList.toggle('is-disabled', !hasValue);
                }
            });

            this.gridEl.querySelectorAll('.cv6IconPicker-tile').forEach((tile) => {
                const isSelected = hasValue && tile.getAttribute('data-value') === value;
                tile.classList.toggle('is-selected', isSelected);
                tile.setAttribute('aria-selected', isSelected ? 'true' : 'false');
            });

            this.valueInput.dispatchEvent(new Event('change', { bubbles: true }));
        },

        setStatus(text) {
            if (!this.statusEl) {
                return;
            }
            this.statusEl.textContent = text || '';
            this.statusEl.classList.toggle('is-hidden', !text);
        },

        toggleMore(show) {
            if (!this.moreWrap) {
                return;
            }
            this.moreWrap.classList.toggle('is-hidden', !show);
        },

        setHoverInfo(text) {
            if (this.hoverInfoEl) {
                this.hoverInfoEl.textContent = text || '';
            }
        },
    });

    XF.Element.register('cv6-icon-picker', 'XF.cv6IconPicker');
})(window, document);

((window, document) => {
    'use strict';

    /**
     * Live-synchronizes Active checkboxes and Default radios inside a cv6 view-matrix datalist.
     *
     * Guarantees:
     * - Unchecking an Active checkbox immediately disables its Default radio and moves selection
     *   to the first remaining active row if needed.
     * - When `requireOne` is enabled (default), the last remaining active checkbox is locked
     *   (`disabled`) while its companion hidden input is enabled so the active flag still submits.
     * - Re-checking an Active checkbox re-enables its Default radio and unlocks any previously
     *   locked sole checkbox.
     */
    XF.cv6ViewMatrix = XF.Element.newHandler({
        options: {
            requireOne: true,
            lockTitle: '',
        },

        init() {
            XF.on(this.target, 'change', this.onChange.bind(this));
            this.sync();
        },

        getRows() {
            const rowEls = this.target.querySelectorAll('.js-cv6ViewMatrixRow');
            const rows = [];

            for (let i = 0; i < rowEls.length; i++) {
                const rowEl = rowEls[i];
                const activeCb = rowEl.querySelector('.js-cv6ViewMatrixActive');
                const defaultRadio = rowEl.querySelector('.js-cv6ViewMatrixDefault');
                const lockInput = rowEl.querySelector('.js-cv6ViewMatrixLockInput');

                if (activeCb && defaultRadio) {
                    rows.push({
                        rowEl: rowEl,
                        activeCb: activeCb,
                        defaultRadio: defaultRadio,
                        lockInput: lockInput || null,
                    });
                }
            }

            return rows;
        },

        onChange(e) {
            const target = e.target;
            if (!target) {
                return;
            }

            if (
                target.classList.contains('js-cv6ViewMatrixActive') ||
                target.classList.contains('js-cv6ViewMatrixDefault')
            ) {
                this.sync();
            }
        },

        sync() {
            const rows = this.getRows();
            if (!rows.length) {
                return;
            }

            const requireOne = Boolean(this.options.requireOne);
            const activeRows = [];

            for (let i = 0; i < rows.length; i++) {
                if (rows[i].activeCb.checked) {
                    activeRows.push(rows[i]);
                }
            }

            if (requireOne && activeRows.length === 0) {
                rows[0].activeCb.checked = true;
                activeRows.push(rows[0]);
            }

            const lockSingle = requireOne && activeRows.length === 1;
            const lockTitle = this.options.lockTitle ? String(this.options.lockTitle) : '';

            for (let i = 0; i < rows.length; i++) {
                const item = rows[i];
                const isActive = item.activeCb.checked;
                const isLocked = lockSingle && isActive;

                item.activeCb.disabled = isLocked;
                item.activeCb.setAttribute('aria-disabled', isLocked ? 'true' : 'false');

                const cbLabel = item.activeCb.closest('label');
                if (cbLabel) {
                    if (isLocked && lockTitle) {
                        cbLabel.setAttribute('title', lockTitle);
                    } else {
                        cbLabel.removeAttribute('title');
                    }
                }

                if (item.lockInput) {
                    item.lockInput.disabled = !isLocked;
                }

                item.defaultRadio.disabled = !isActive;
                item.defaultRadio.setAttribute('aria-disabled', isActive ? 'false' : 'true');

                if (!isActive && item.defaultRadio.checked) {
                    item.defaultRadio.checked = false;
                }

                item.rowEl.classList.toggle('is-disabled', !isActive);
            }

            let hasValidDefault = false;
            for (let i = 0; i < activeRows.length; i++) {
                if (activeRows[i].defaultRadio.checked) {
                    hasValidDefault = true;
                    break;
                }
            }

            if (!hasValidDefault && activeRows.length > 0) {
                activeRows[0].defaultRadio.checked = true;
            }
        },
    });

    XF.Element.register('cv6-view-matrix', 'XF.cv6ViewMatrix');
})(window, document);

(function (window, document) {
    'use strict';

    const EXCLUDED_SELECTORS = [
        '#order-form',
        '.order-supply-row',
        '#payment-details-container',
        '#preview-order-modal',
        '#preview-order-capture-area',
        '#preview-order-print-container',
        '#preview-order-print-area',
        '#order-preview-modal-container',
        '#excel-preview-table',
        '#pastePreviewTable',
        '.commands-table',
        '.label-specs',
        '.print-area',
        '.no-mobile-cards',
        '[data-no-mobile-cards]'
    ].join(',');

    function isEditableFormTable(table) {
        const tbody = table.tBodies && table.tBodies[0];
        if (!tbody) return false;
        const formControls = tbody.querySelectorAll(
            'input:not([type="checkbox"]):not([type="hidden"]):not([type="button"]):not([type="submit"]), select, textarea'
        );
        return formControls.length > 0;
    }

    function isActionCell(td, headerText, isLastCell) {
        const hLower = (headerText || '').trim().toLowerCase();
        if (/^(hành động|thao tác|action|actions)$/.test(hLower)) {
            return true;
        }
        if (!isLastCell) {
            return false;
        }
        const buttons = td.querySelectorAll('button, a, form');
        const text = (td.textContent || '').replace(/\s+/g, ' ').trim();
        if (buttons.length >= 2 && text.length <= 45) {
            return true;
        }
        if (buttons.length >= 1 && text === '') {
            return true;
        }
        return false;
    }

    function isFullWidthCell(td, headerText) {
        if (td.hasAttribute('colspan') && parseInt(td.getAttribute('colspan') || '1', 10) > 1) {
            return true;
        }
        const hLower = (headerText || '').trim().toLowerCase();
        if (/^(địa chỉ|ghi chú|chính sách|chi tiết|nội dung|phiếu kho)/.test(hLower)) {
            return true;
        }
        const text = (td.textContent || '').replace(/\s+/g, ' ').trim();
        if (text.length > 34) {
            return true;
        }
        // Stacked multi-item blocks (e.g. PXK/PNK stack, customer name + status badges)
        if (td.querySelectorAll('a, button, span.inline-flex, span.px-1\\.5, span.px-2').length >= 3) {
            return true;
        }
        const flexCol = td.querySelector('.flex-col');
        if (flexCol && flexCol.children.length >= 2) {
            return true;
        }
        return false;
    }

    function getHeaderTexts(table) {
        const thead = table.tHead;
        if (!thead || !thead.rows.length) return [];
        const lastHeaderRow = thead.rows[thead.rows.length - 1];
        return Array.from(lastHeaderRow.cells).map(th => (th.textContent || '').replace(/\s+/g, ' ').trim());
    }

    function shouldTransformTable(table) {
        if (!table || table.tagName !== 'TABLE') return false;
        if (table.closest(EXCLUDED_SELECTORS)) return false;
        if (table.matches(EXCLUDED_SELECTORS)) return false;
        if (!table.tHead || !table.tBodies || !table.tBodies.length) return false;

        const headerRow = table.tHead.rows[table.tHead.rows.length - 1];
        if (!headerRow || headerRow.cells.length < 3) return false;
        if (isEditableFormTable(table)) return false;

        return true;
    }

    function enhanceRow(tr, headers) {
        const cells = Array.from(tr.children).filter(el => el.tagName === 'TD');
        if (!cells.length) return;

        // Clear old helper classes
        cells.forEach(td => td.classList.remove('mtc-full', 'mtc-actions', 'mtc-empty', 'mtc-last-row'));

        if (cells.length === 1 && cells[0].hasAttribute('colspan')) {
            cells[0].classList.add('mtc-empty');
            return;
        }

        const visibleCells = cells.filter(td => {
            if (td.classList.contains('hidden')) return false;
            if (td.style && td.style.display === 'none') return false;
            return true;
        });

        let lastNonActionCell = null;

        visibleCells.forEach((td, idx) => {
            const isLast = idx === visibleCells.length - 1;
            const origIdx = cells.indexOf(td);
            const hText = headers[origIdx] || '';

            if (isActionCell(td, hText, isLast)) {
                td.classList.add('mtc-actions');
                return;
            }

            if (isFullWidthCell(td, hText)) {
                td.classList.add('mtc-full');
            }

            lastNonActionCell = td;
        });

        // Mark last data row cleanly (no trailing dashed divider before actions/card bottom)
        if (lastNonActionCell) {
            lastNonActionCell.classList.add('mtc-last-row');
            // If the cell right before lastNonActionCell is in the same 2-col grid row, also remove its bottom border
            const nonActionCells = visibleCells.filter(c => !c.classList.contains('mtc-actions'));
            if (nonActionCells.length >= 2) {
                let colPos = 0;
                const rowItems = [];
                let curRow = [];
                nonActionCells.forEach(c => {
                    const span = c.classList.contains('mtc-full') ? 2 : 1;
                    if (colPos + span > 2) {
                        rowItems.push(curRow);
                        curRow = [];
                        colPos = 0;
                    }
                    curRow.push(c);
                    colPos += span;
                    if (colPos === 2) {
                        rowItems.push(curRow);
                        curRow = [];
                        colPos = 0;
                    }
                });
                if (curRow.length) rowItems.push(curRow);

                if (rowItems.length) {
                    rowItems[rowItems.length - 1].forEach(c => c.classList.add('mtc-last-row'));
                }
            }
        }
    }

    function enhanceAllTables() {
        const tables = document.querySelectorAll('table');
        tables.forEach(table => {
            if (!shouldTransformTable(table)) return;
            table.classList.add('is-mobile-card-table');

            const respParent = table.closest('.table-responsive, .overflow-x-auto');
            if (respParent) {
                respParent.classList.add('has-mobile-card-table');
            }

            const headers = getHeaderTexts(table);
            Array.from(table.tBodies).forEach(tbody => {
                Array.from(tbody.rows).forEach(tr => enhanceRow(tr, headers));
            });
        });
    }

    let observer = null;
    let rafId = null;

    function runEnhanceSafely() {
        if (observer) observer.disconnect();
        try {
            enhanceAllTables();
        } finally {
            if (observer && document.body) {
                observer.observe(document.body, {
                    childList: true,
                    subtree: true,
                    attributes: true,
                    attributeFilter: ['style', 'class']
                });
            }
        }
    }

    function scheduleEnhance() {
        if (rafId !== null) return;
        rafId = window.requestAnimationFrame(() => {
            rafId = null;
            runEnhanceSafely();
        });
    }

    function init() {
        if (typeof MutationObserver !== 'undefined' && document.body) {
            observer = new MutationObserver(scheduleEnhance);
        }
        runEnhanceSafely();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    window.refreshMobileTableCards = runEnhanceSafely;
})(window, document);

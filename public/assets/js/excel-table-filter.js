/**
 * Excel-style AutoFilter & Sort for all PC data tables (>= 768px).
 * Supports both:
 *  - Client-side filtering/sorting for non-paginated/report tables.
 *  - Full-DB Server-side filtering/sorting via `data-excel-server-url` & `th[data-excel-col]`.
 */
(function (window, document) {
    'use strict';

    const DESKTOP_MIN_WIDTH = 768;
    const EMPTY_TOKEN = '__EMPTY__';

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
        '.table-yearly-summary',
        '.no-excel-filter',
        '[data-no-excel-filter]'
    ].join(',');

    let activePopup = null;
    let activeContext = null; // { table, th, btn, state }
    const tableStates = new WeakMap();

    function isDesktopMode() {
        return window.innerWidth >= DESKTOP_MIN_WIDTH;
    }

    function isEditableFormTable(table) {
        const tbody = table.tBodies && table.tBodies[0];
        if (!tbody) return false;
        const formControls = tbody.querySelectorAll(
            'input:not([type="checkbox"]):not([type="hidden"]):not([type="button"]):not([type="submit"]), select, textarea'
        );
        return formControls.length > 0;
    }

    function shouldEnhanceTable(table) {
        if (!isDesktopMode()) return false;
        if (!table || table.tagName !== 'TABLE') return false;
        if (table.closest(EXCLUDED_SELECTORS)) return false;
        if (table.matches(EXCLUDED_SELECTORS)) return false;
        if (!table.tHead || !table.tHead.rows.length) return false;
        if (!table.tBodies || !table.tBodies.length) return false;
        if (isEditableFormTable(table)) return false;

        const leafHeaders = getLeafColumnHeaders(table);
        return leafHeaders.length >= 2;
    }

    function getLeafColumnHeaders(table) {
        const thead = table.tHead;
        if (!thead || !thead.rows.length) return [];

        const trList = Array.from(thead.rows);
        const totalRows = trList.length;
        const grid = Array.from({ length: totalRows }, () => []);
        const leaves = [];

        trList.forEach((tr, rIdx) => {
            let cIdx = 0;
            Array.from(tr.children).forEach(cell => {
                if (cell.tagName.toLowerCase() !== 'th') return;
                while (grid[rIdx][cIdx]) cIdx++;

                const rs = Math.max(1, parseInt(cell.getAttribute('rowspan') || '1', 10));
                const cs = Math.max(1, parseInt(cell.getAttribute('colspan') || '1', 10));

                for (let r = rIdx; r < Math.min(totalRows, rIdx + rs); r++) {
                    for (let c = cIdx; c < cIdx + cs; c++) {
                        grid[r][c] = cell;
                    }
                }

                if (cs === 1 && (rIdx + rs === totalRows)) {
                    leaves.push({ th: cell, colIndex: cIdx });
                }

                cIdx += cs;
            });
        });

        leaves.sort((a, b) => a.colIndex - b.colIndex);
        return leaves;
    }

    function getCleanHeaderTitle(th) {
        if (!th) return '';
        if (th.getAttribute('data-excel-title')) {
            return th.getAttribute('data-excel-title').trim();
        }
        if (th.getAttribute('data-column-name')) {
            return th.getAttribute('data-column-name').trim();
        }
        const clone = th.cloneNode(true);
        // Remove filter buttons, icons, checkboxes and small sub-labels, but keep sort-button label text
        clone.querySelectorAll(
            '.excel-col-filter-btn, input, select, iconify-icon, svg, ' +
            '[style*="font-size: 9px"], [style*="font-size: 10px"], .excel-sub-label, .badge'
        ).forEach(el => el.remove());

        let text = (clone.textContent || '').replace(/\s+/g, ' ').trim();
        if (!text) {
            text = (th.textContent || '').replace(/\s+/g, ' ').trim();
        }
        return text;
    }

    function isSkippedColumn(th, title) {
        if (!th) return true;
        if (th.hasAttribute('data-no-excel-filter')) return true;
        if (th.querySelector('input[type="checkbox"]')) return true;
        const lower = (title || '').trim().toLowerCase();
        if (!lower) return true;
        if (/^(stt|#|hành động|thao tác|action|actions)$/i.test(lower)) return true;
        return false;
    }

    function isPinnedRow(tr) {
        if (!tr) return true;
        if (tr.classList.contains('excel-filter-empty-row')) return true;
        if (tr.classList.contains('row-total-day') || tr.hasAttribute('data-excel-pinned')) return true;
        const spanned = tr.querySelectorAll('td[colspan], th[colspan]');
        for (const cell of spanned) {
            if (parseInt(cell.getAttribute('colspan') || '1', 10) > 1) {
                return true;
            }
        }
        return false;
    }

    function getCellAtCol(tr, colIndex) {
        if (!tr) return null;
        let idx = 0;
        for (const cell of Array.from(tr.children)) {
            const cs = Math.max(1, parseInt(cell.getAttribute('colspan') || '1', 10));
            if (colIndex >= idx && colIndex < idx + cs) {
                return cell;
            }
            idx += cs;
        }
        return null;
    }

    function getCellFilterText(td) {
        if (!td) return '';
        const explicitVal = td.getAttribute('data-excel-value');
        if (explicitVal !== null) return explicitVal.trim();

        const clone = td.cloneNode(true);
        clone.querySelectorAll('.excel-ignore, button, iconify-icon, svg').forEach(el => el.remove());
        const raw = (clone.textContent || '').replace(/\s+/g, ' ').trim();
        if (raw === '' || raw === '-' || raw === '—') {
            return '';
        }
        return raw;
    }

    function getDisplayLabelForValue(val) {
        return (val === '' || val === EMPTY_TOKEN) ? '(Trống)' : val;
    }

    function parseSortValue(rawStr) {
        if (!rawStr) return { type: 'empty', val: '' };

        // Match Vietnamese date/datetime: "15/12/2026", "14:30 15/12/2026", "15/12/2026 14:30"
        let m = rawStr.match(/^(\d{1,2}):(\d{2})(?::(\d{2}))?\s+(\d{1,2})\/(\d{1,2})\/(\d{4})$/);
        if (m) {
            const ts = new Date(+m[6], +m[5] - 1, +m[4], +m[1], +m[2], +(m[3] || 0)).getTime();
            if (!isNaN(ts)) return { type: 'num', val: ts };
        }
        m = rawStr.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})(?:\s+(\d{1,2}):(\d{2})(?::(\d{2}))?)?$/);
        if (m) {
            const ts = new Date(+m[3], +m[2] - 1, +m[1], +(m[4] || 0), +(m[5] || 0), +(m[6] || 0)).getTime();
            if (!isNaN(ts)) return { type: 'num', val: ts };
        }

        // Match numeric / Vietnamese currency strings: "15.000.000 đ", "-110,270,000", "5,46 m²", "50 tấm"
        let numCandidate = rawStr
            .replace(/DS:.*$/i, '')
            .replace(/(VNĐ|VND|₫|đ|m²|m2|tấm|t|%|kh|đơn|ngày)/gi, '')
            .trim();
        if (/^[+\-]?\d[\d.,\s]*$/.test(numCandidate)) {
            const cleaned = parseVietnameseOrCommaNumber(numCandidate);
            if (!isNaN(cleaned)) {
                return { type: 'num', val: cleaned };
            }
        }

        return { type: 'str', val: rawStr.toLowerCase() };
    }

    function parseVietnameseOrCommaNumber(str) {
        const s = str.replace(/\s+/g, '');
        if (/^[+\-]?\d{1,3}(\.\d{3})+(,\d+)?$/.test(s)) {
            return parseFloat(s.replace(/\./g, '').replace(',', '.'));
        }
        if (/^[+\-]?\d{1,3}(,\d{3})+(\.\d+)?$/.test(s)) {
            return parseFloat(s.replace(/,/g, ''));
        }
        if (/^[+\-]?\d+,\d{1,3}$/.test(s)) {
            return parseFloat(s.replace(',', '.'));
        }
        return parseFloat(s.replace(/,/g, ''));
    }

    function compareCellValues(aRaw, bRaw, dir) {
        const pa = parseSortValue(aRaw);
        const pb = parseSortValue(bRaw);

        if (pa.type === 'empty' && pb.type === 'empty') return 0;
        if (pa.type === 'empty') return 1;
        if (pb.type === 'empty') return -1;

        let res = 0;
        if (pa.type === 'num' && pb.type === 'num') {
            res = pa.val - pb.val;
        } else {
            res = String(aRaw).localeCompare(String(bRaw), 'vi', { numeric: true, sensitivity: 'base' });
        }
        return dir === 'desc' ? -res : res;
    }

    function getServerUrl(table) {
        return table ? (table.getAttribute('data-excel-server-url') || '').trim() : '';
    }

    function isServerColumn(table, th) {
        return !!(getServerUrl(table) && th && th.getAttribute('data-excel-col'));
    }

    function parseServerStateFromUrl(table) {
        const params = new URLSearchParams(window.location.search);
        const filters = new Map();
        const leafHeaders = getLeafColumnHeaders(table);
        const colToTh = new Map();
        leafHeaders.forEach(({ th }) => {
            const c = th.getAttribute('data-excel-col');
            if (c) colToTh.set(c, th);
        });

        const parsedByCol = {};
        for (const [k, v] of params.entries()) {
            const mVals = k.match(/^excel_filters\[([^\]]+)\]\[values\](?:\[\d*\])?$/);
            if (mVals) {
                const col = mVals[1];
                parsedByCol[col] = parsedByCol[col] || { selected: new Set(), textOp: '', textVal: '' };
                parsedByCol[col].selected.add(v);
                continue;
            }
            const mOp = k.match(/^excel_filters\[([^\]]+)\]\[op\]$/);
            if (mOp) {
                const col = mOp[1];
                parsedByCol[col] = parsedByCol[col] || { selected: null, textOp: '', textVal: '' };
                parsedByCol[col].textOp = v;
                continue;
            }
            const mTxt = k.match(/^excel_filters\[([^\]]+)\]\[val\]$/);
            if (mTxt) {
                const col = mTxt[1];
                parsedByCol[col] = parsedByCol[col] || { selected: null, textOp: '', textVal: '' };
                parsedByCol[col].textVal = v;
            }
        }

        Object.entries(parsedByCol).forEach(([col, rule]) => {
            const th = colToTh.get(col);
            if (!th) return;
            if (rule.selected && rule.selected.size === 0) {
                rule.selected = null;
            }
            if ((rule.selected && rule.selected.size > 0) || (rule.textOp && rule.textVal !== '')) {
                filters.set(th, rule);
            }
        });

        const sortCol = params.get('excel_sort_col') || '';
        const sortDir = params.get('excel_sort_dir') || '';
        let sort = null;
        if (sortCol && colToTh.has(sortCol) && (sortDir === 'asc' || sortDir === 'desc')) {
            sort = { th: colToTh.get(sortCol), dir: sortDir };
        }

        return { filters, sort };
    }

    function getTableState(table) {
        let st = tableStates.get(table);
        if (!st) {
            if (getServerUrl(table)) {
                st = parseServerStateFromUrl(table);
            } else {
                st = {
                    filters: new Map(), // th -> { selected: Set|null, textOp: string, textVal: string }
                    sort: null,         // { th, dir: 'asc'|'desc' }
                };
            }
            tableStates.set(table, st);
        }
        return st;
    }

    function matchesTextRule(cellVal, op, targetVal) {
        if (!op || targetVal === '') return true;
        const cLow = cellVal.toLowerCase();
        const tLow = targetVal.toLowerCase();

        if (op === 'equals') return cLow === tLow;
        if (op === 'not_equals') return cLow !== tLow;
        if (op === 'contains') return cLow.includes(tLow);
        if (op === 'not_contains') return !cLow.includes(tLow);
        if (op === 'starts_with') return cLow.startsWith(tLow);
        if (op === 'ends_with') return cLow.endsWith(tLow);

        const pCell = parseSortValue(cellVal);
        const pTarget = parseSortValue(targetVal);
        if (pCell.type === 'num' && pTarget.type === 'num') {
            if (op === 'gt') return pCell.val > pTarget.val;
            if (op === 'lt') return pCell.val < pTarget.val;
        }
        return true;
    }

    function triggerNavigation(url) {
        try {
            if (typeof window.showGlobalLoading === 'function') {
                window.showGlobalLoading();
            } else {
                const loader = document.getElementById('global-page-loader');
                if (loader) loader.classList.remove('hidden');
            }
        } catch (_) {}
        window.location.assign(url);
    }

    function navigateWithServerState(table, mutatorFn) {
        const params = new URLSearchParams(window.location.search);
        params.delete('page');
        mutatorFn(params);
        const base = window.location.pathname;
        const qs = params.toString();
        triggerNavigation(qs ? `${base}?${qs}` : base);
    }

    function removeServerColFilterParams(params, colKey) {
        const prefix = `excel_filters[${colKey}]`;
        Array.from(params.keys()).forEach(k => {
            if (k === prefix || k.startsWith(prefix + '[')) {
                params.delete(k);
            }
        });
    }

    function removeAllServerFilterParams(params) {
        Array.from(params.keys()).forEach(k => {
            if (k.startsWith('excel_filters[') || k === 'excel_sort_col' || k === 'excel_sort_dir') {
                params.delete(k);
            }
        });
    }

    function applyTableFiltersAndSort(table) {
        const state = getTableState(table);
        const tbody = table.tBodies && table.tBodies[0];
        if (!tbody) return;

        const leafHeaders = getLeafColumnHeaders(table);
        const thToColIdx = new Map();
        leafHeaders.forEach(item => thToColIdx.set(item.th, item.colIndex));

        const rows = Array.from(tbody.rows).filter(r => !r.classList.contains('excel-filter-empty-row'));

        rows.forEach((tr, i) => {
            if (!tr.dataset.excelOrigIdx) {
                tr.dataset.excelOrigIdx = String(i);
            }
        });

        if (state.sort && state.sort.th && thToColIdx.has(state.sort.th)) {
            const sortCol = thToColIdx.get(state.sort.th);
            const sortDir = state.sort.dir;
            const pinnedTop = [];
            const pinnedBottom = [];
            const sortable = [];

            let seenNonPinned = false;
            rows.forEach(tr => {
                if (isPinnedRow(tr)) {
                    if (!seenNonPinned) pinnedTop.push(tr);
                    else pinnedBottom.push(tr);
                } else {
                    seenNonPinned = true;
                    sortable.push(tr);
                }
            });

            sortable.sort((rA, rB) => {
                const vA = getCellFilterText(getCellAtCol(rA, sortCol));
                const vB = getCellFilterText(getCellAtCol(rB, sortCol));
                const cmp = compareCellValues(vA, vB, sortDir);
                if (cmp !== 0) return cmp;
                return parseInt(rA.dataset.excelOrigIdx, 10) - parseInt(rB.dataset.excelOrigIdx, 10);
            });

            const ordered = [...pinnedTop, ...sortable, ...pinnedBottom];
            ordered.forEach(tr => tbody.appendChild(tr));
        }

        let visibleDataCount = 0;
        let dataRowCount = 0;

        Array.from(tbody.rows).forEach(tr => {
            if (tr.classList.contains('excel-filter-empty-row')) return;
            if (isPinnedRow(tr)) {
                tr.style.display = '';
                return;
            }
            dataRowCount++;

            let visible = true;
            for (const [th, fRule] of state.filters.entries()) {
                const colIdx = thToColIdx.get(th);
                if (colIdx === undefined) continue;
                const cellVal = getCellFilterText(getCellAtCol(tr, colIdx));

                if (fRule.selected !== null && !fRule.selected.has(cellVal)) {
                    visible = false;
                    break;
                }
                if (fRule.textOp && fRule.textVal !== '' && !matchesTextRule(cellVal, fRule.textOp, fRule.textVal)) {
                    visible = false;
                    break;
                }
            }

            tr.style.display = visible ? '' : 'none';
            if (visible) visibleDataCount++;
        });

        let emptyRow = tbody.querySelector('tr.excel-filter-empty-row');
        if (dataRowCount > 0 && visibleDataCount === 0) {
            const colCount = Math.max(1, leafHeaders.length);
            if (!emptyRow) {
                emptyRow = document.createElement('tr');
                emptyRow.className = 'excel-filter-empty-row';
                emptyRow.innerHTML = `<td colspan="${colCount}" style="text-align:center; padding: 18px; color:#64748b; font-size:12px;">
                    Không có dòng nào khớp bộ lọc cột.
                    <button type="button" class="excel-inline-clear-all" style="margin-left:8px; color:#2563eb; font-weight:700; text-decoration:underline; background:none; border:none; cursor:pointer;">Xóa bộ lọc cột</button>
                </td>`;
                tbody.appendChild(emptyRow);
                emptyRow.querySelector('.excel-inline-clear-all')?.addEventListener('click', () => clearAllFilters(table));
            }
        } else if (emptyRow) {
            emptyRow.remove();
        }

        updateHeaderButtonIndicators(table);
    }

    function clearAllFilters(table) {
        if (getServerUrl(table)) {
            navigateWithServerState(table, params => removeAllServerFilterParams(params));
            return;
        }
        const state = getTableState(table);
        state.filters.clear();
        applyTableFiltersAndSort(table);
    }

    function updateHeaderButtonIndicators(table) {
        const state = getTableState(table);
        const leafHeaders = getLeafColumnHeaders(table);

        leafHeaders.forEach(({ th }) => {
            const btn = th.querySelector('.excel-col-filter-btn');
            if (!btn) return;
            const isFiltered = state.filters.has(th);
            const sortDir = (state.sort && state.sort.th === th) ? state.sort.dir : null;

            btn.classList.toggle('is-filtered', isFiltered);
            btn.classList.toggle('is-sorted', !!sortDir);

            if (isFiltered && sortDir) {
                btn.innerHTML = `<span style="font-size:11px;font-weight:800;letter-spacing:-0.5px;">${sortDir === 'asc' ? '↑▼' : '↓▼'}</span>`;
            } else if (isFiltered) {
                btn.innerHTML = `<svg width="12" height="12" viewBox="0 0 16 16" fill="currentColor"><path d="M1.5 1.5A.5.5 0 0 1 2 1h12a.5.5 0 0 1 .39.812L10 7.298V13.5a.5.5 0 0 1-.757.429l-2.5-1.5A.5.5 0 0 1 6.5 12V7.298L1.61 1.812A.5.5 0 0 1 1.5 1.5z"/></svg>`;
            } else if (sortDir) {
                btn.innerHTML = `<span style="font-size:13px;font-weight:800;line-height:1;">${sortDir === 'asc' ? '↑' : '↓'}</span>`;
            } else {
                btn.innerHTML = `<svg width="13" height="13" viewBox="0 0 12 12" fill="currentColor"><path d="M2 4l4 4 4-4H2z"/></svg>`;
            }
        });
    }

    function getUniqueColumnValuesClient(table, targetTh, colIndex) {
        const state = getTableState(table);
        const tbody = table.tBodies && table.tBodies[0];
        if (!tbody) return [];

        const leafHeaders = getLeafColumnHeaders(table);
        const thToColIdx = new Map();
        leafHeaders.forEach(item => thToColIdx.set(item.th, item.colIndex));

        const uniqueSet = new Set();
        Array.from(tbody.rows).forEach(tr => {
            if (isPinnedRow(tr)) return;

            let matchesOthers = true;
            for (const [th, fRule] of state.filters.entries()) {
                if (th === targetTh) continue;
                const otherColIdx = thToColIdx.get(th);
                if (otherColIdx === undefined) continue;
                const otherVal = getCellFilterText(getCellAtCol(tr, otherColIdx));
                if (fRule.selected !== null && !fRule.selected.has(otherVal)) {
                    matchesOthers = false;
                    break;
                }
                if (fRule.textOp && fRule.textVal !== '' && !matchesTextRule(otherVal, fRule.textOp, fRule.textVal)) {
                    matchesOthers = false;
                    break;
                }
            }

            const val = getCellFilterText(getCellAtCol(tr, colIndex));
            const currRule = state.filters.get(targetTh);
            if (matchesOthers || (currRule && currRule.selected && currRule.selected.has(val))) {
                uniqueSet.add(val);
            }
        });

        return Array.from(uniqueSet)
            .sort((a, b) => compareCellValues(a, b, 'asc'))
            .map(v => ({ value: v, label: getDisplayLabelForValue(v) }));
    }

    function closePopup() {
        if (activePopup) {
            activePopup.remove();
            activePopup = null;
        }
        activeContext = null;
    }

    function positionPopupNearButton(popup, btn) {
        if (!popup || !btn) return;
        const rect = btn.getBoundingClientRect();
        const margin = 8;
        const gap = 4;

        // Reset constraint temporarily to measure natural height accurately
        popup.style.maxHeight = Math.max(200, window.innerHeight - margin * 2) + 'px';

        const popW = popup.offsetWidth || 288;
        const naturalH = popup.scrollHeight || popup.offsetHeight || 400;

        let left = rect.right - popW;
        if (left < margin) left = Math.max(margin, rect.left);
        if (left + popW > window.innerWidth - margin) {
            left = Math.max(margin, window.innerWidth - popW - margin);
        }

        const spaceBelow = window.innerHeight - rect.bottom - gap - margin;
        const spaceAbove = rect.top - gap - margin;
        const placeBelow = (naturalH <= spaceBelow) || (spaceBelow >= spaceAbove);

        const availableH = Math.max(180, Math.floor(placeBelow ? spaceBelow : spaceAbove));
        popup.style.maxHeight = Math.min(window.innerHeight - margin * 2, availableH) + 'px';

        const renderedH = Math.min(naturalH, popup.offsetHeight || availableH);
        let top = placeBelow
            ? (rect.bottom + gap)
            : (rect.top - renderedH - gap);

        if (top + renderedH > window.innerHeight - margin) {
            top = window.innerHeight - renderedH - margin;
        }
        if (top < margin) {
            top = margin;
        }

        popup.style.left = Math.round(left) + 'px';
        popup.style.top = Math.round(top) + 'px';
    }

    function ensureStyles() {
        if (document.getElementById('excel-auto-filter-styles')) return;
        const style = document.createElement('style');
        style.id = 'excel-auto-filter-styles';
        style.textContent = `
            th.excel-filter-th {
                padding-right: 34px !important;
            }
            .excel-col-filter-btn {
                position: absolute;
                right: 4px;
                top: 50%;
                transform: translateY(-50%);
                width: 24px;
                height: 24px;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                border-radius: 5px;
                border: 1px solid #94a3b8;
                background: rgba(255, 255, 255, 0.96);
                color: #334155;
                font-size: 11px;
                font-weight: 700;
                line-height: 1;
                cursor: pointer;
                padding: 0;
                z-index: 4;
                box-shadow: 0 1px 2px rgba(15, 23, 42, 0.08);
                transition: all 0.15s ease;
            }
            .excel-col-filter-btn:hover {
                background: #dbeafe;
                color: #1d4ed8;
                border-color: #3b82f6;
            }
            .excel-col-filter-btn.is-filtered,
            .excel-col-filter-btn.is-sorted {
                background: #2563eb;
                color: #ffffff;
                border-color: #1d4ed8;
                box-shadow: 0 1px 4px rgba(37, 99, 235, 0.35);
            }
            .excel-filter-popup {
                position: fixed;
                z-index: 999999;
                width: 288px;
                display: flex;
                flex-direction: column;
                max-height: calc(100vh - 16px);
                overflow-y: auto;
                overflow-x: hidden;
                background: #ffffff;
                border: 1px solid #cbd5e1;
                border-radius: 8px;
                box-shadow: 0 14px 34px rgba(15, 23, 42, 0.24);
                font-family: inherit;
                font-size: 12.5px;
                color: #1e293b;
                user-select: none;
            }
            .excel-filter-menu-item {
                display: flex;
                align-items: center;
                gap: 8px;
                width: 100%;
                padding: 7px 12px;
                border: none;
                background: transparent;
                text-align: left;
                font-size: 12.5px;
                color: #1e293b;
                cursor: pointer;
            }
            .excel-filter-menu-item:hover:not(:disabled) {
                background: #eff6ff;
                color: #1d4ed8;
            }
            .excel-filter-menu-item:disabled {
                color: #94a3b8;
                cursor: not-allowed;
            }
            .excel-filter-menu-item.is-active {
                font-weight: 700;
                color: #1d4ed8;
                background: #eff6ff;
            }
            .excel-filter-sep {
                height: 1px;
                background: #e2e8f0;
                margin: 3px 0;
                flex-shrink: 0;
            }
            .excel-filter-search-wrap {
                padding: 6px 10px;
                flex-shrink: 0;
            }
            .excel-filter-search {
                width: 100%;
                padding: 6px 9px;
                border: 1px solid #cbd5e1;
                border-radius: 5px;
                font-size: 12.5px;
                outline: none;
                box-sizing: border-box;
            }
            .excel-filter-search:focus {
                border-color: #2563eb;
                box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.12);
            }
            .excel-filter-scope-note {
                margin: 0 10px 4px;
                padding: 3px 7px;
                border-radius: 4px;
                font-size: 11px;
                line-height: 1.35;
                flex-shrink: 0;
            }
            .excel-filter-valuelist {
                margin: 0 10px 8px;
                border: 1px solid #cbd5e1;
                border-radius: 5px;
                flex: 1 1 auto;
                min-height: 72px;
                max-height: 225px;
                overflow-y: auto;
                padding: 4px 6px;
                background: #ffffff;
            }
            .excel-filter-val-item {
                display: flex;
                align-items: center;
                gap: 7px;
                padding: 4px 4px;
                cursor: pointer;
                border-radius: 4px;
                font-size: 12px;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }
            .excel-filter-val-item:hover {
                background: #f1f5f9;
            }
            .excel-filter-val-item input[type="checkbox"] {
                width: 14px;
                height: 14px;
                margin: 0;
                flex-shrink: 0;
                accent-color: #2563eb;
                cursor: pointer;
            }
            .excel-filter-footer {
                position: sticky;
                bottom: 0;
                z-index: 2;
                flex-shrink: 0;
                display: flex;
                align-items: center;
                justify-content: flex-end;
                gap: 6px;
                padding: 8px 10px;
                border-top: 1px solid #e2e8f0;
                background: #f8fafc;
                border-radius: 0 0 8px 8px;
            }
            .excel-filter-btn-ok {
                padding: 5px 16px;
                border: 1px solid #0f172a;
                background: #ffffff;
                color: #0f172a;
                font-size: 12px;
                font-weight: 700;
                border-radius: 5px;
                cursor: pointer;
            }
            .excel-filter-btn-ok:hover {
                background: #0f172a;
                color: #ffffff;
            }
            .excel-filter-btn-cancel {
                padding: 5px 12px;
                border: 1px solid #cbd5e1;
                background: #ffffff;
                color: #475569;
                font-size: 12px;
                font-weight: 600;
                border-radius: 5px;
                cursor: pointer;
            }
            .excel-filter-btn-cancel:hover {
                background: #f1f5f9;
            }
            .excel-filter-text-box {
                margin: 4px 10px 6px;
                padding: 6px;
                background: #f8fafc;
                border: 1px solid #cbd5e1;
                border-radius: 5px;
                display: flex;
                flex-direction: column;
                gap: 5px;
                flex-shrink: 0;
            }
        `;
        document.head.appendChild(style);
    }

    function openFilterPopup(btn, table, th) {
        if (!isDesktopMode()) return;

        if (activePopup && activeContext && activeContext.th === th) {
            closePopup();
            return;
        }
        closePopup();
        ensureStyles();

        const leafHeaders = getLeafColumnHeaders(table);
        const matchLeaf = leafHeaders.find(item => item.th === th);
        if (!matchLeaf) return;

        const serverMode = isServerColumn(table, th);
        const serverUrl = getServerUrl(table);
        const colKey = th.getAttribute('data-excel-col') || '';
        const colIndex = matchLeaf.colIndex;
        const colTitle = getCleanHeaderTitle(th);
        const state = getTableState(table);
        const existingFilter = state.filters.get(th);
        const isSortedAsc = state.sort && state.sort.th === th && state.sort.dir === 'asc';
        const isSortedDesc = state.sort && state.sort.th === th && state.sort.dir === 'desc';

        let textOp = existingFilter ? (existingFilter.textOp || '') : '';
        let textVal = existingFilter ? (existingFilter.textVal || '') : '';

        const popup = document.createElement('div');
        popup.className = 'excel-filter-popup';
        popup.innerHTML = `
            <div style="padding: 4px 0; flex-shrink: 0;">
                <button type="button" class="excel-filter-menu-item ${isSortedAsc ? 'is-active' : ''}" data-action="sort-asc">
                    <span style="display:inline-flex;align-items:center;justify-content:center;width:18px;font-weight:800;color:#1d4ed8;">A↓Z</span>
                    <span>Sort A to Z</span>
                </button>
                <button type="button" class="excel-filter-menu-item ${isSortedDesc ? 'is-active' : ''}" data-action="sort-desc">
                    <span style="display:inline-flex;align-items:center;justify-content:center;width:18px;font-weight:800;color:#1d4ed8;">Z↓A</span>
                    <span>Sort Z to A</span>
                </button>
            </div>
            <div class="excel-filter-sep"></div>
            <div style="padding: 2px 0; flex-shrink: 0;">
                <button type="button" class="excel-filter-menu-item" data-action="clear-col" ${existingFilter ? '' : 'disabled'}>
                    <span style="display:inline-flex;align-items:center;justify-content:center;width:18px;">✕</span>
                    <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">Clear Filter From "${escapeHtml(colTitle)}"</span>
                </button>
                <button type="button" class="excel-filter-menu-item ${textOp ? 'is-active' : ''}" data-action="toggle-text-filter">
                    <span style="display:inline-flex;align-items:center;justify-content:center;width:18px;">☰</span>
                    <span style="flex:1;">Text / Number Filters</span>
                    <span style="font-size:10px;color:#64748b;">▸</span>
                </button>
            </div>
            <div class="excel-filter-text-box" style="${textOp ? '' : 'display:none;'}">
                <select class="excel-text-op" style="width:100%;padding:4px 6px;border:1px solid #cbd5e1;border-radius:4px;font-size:12px;background:#fff;">
                    <option value="">-- Điều kiện --</option>
                    <option value="contains" ${textOp === 'contains' ? 'selected' : ''}>Contains (Chứa)</option>
                    <option value="not_contains" ${textOp === 'not_contains' ? 'selected' : ''}>Does Not Contain (Không chứa)</option>
                    <option value="equals" ${textOp === 'equals' ? 'selected' : ''}>Equals (Bằng)</option>
                    <option value="starts_with" ${textOp === 'starts_with' ? 'selected' : ''}>Begins With (Bắt đầu)</option>
                    <option value="ends_with" ${textOp === 'ends_with' ? 'selected' : ''}>Ends With (Kết thúc)</option>
                    <option value="gt" ${textOp === 'gt' ? 'selected' : ''}>Greater Than (&gt; Số/Ngày)</option>
                    <option value="lt" ${textOp === 'lt' ? 'selected' : ''}>Less Than (&lt; Số/Ngày)</option>
                </select>
                <input type="text" class="excel-text-val" value="${escapeHtml(textVal)}" placeholder="Nhập giá trị lọc..."
                    style="width:100%;padding:4px 6px;border:1px solid #cbd5e1;border-radius:4px;font-size:12px;box-sizing:border-box;">
            </div>
            <div class="excel-filter-sep"></div>
            <div class="excel-filter-search-wrap">
                <input type="text" class="excel-filter-search" placeholder="${serverMode ? 'Tìm trong toàn bộ dữ liệu...' : 'Search'}">
            </div>
            <div class="excel-filter-scope-note" style="display:none;"></div>
            <div class="excel-filter-valuelist">
                <label class="excel-filter-val-item" style="font-weight:700; border-bottom:1px solid #f1f5f9; margin-bottom:2px; padding-bottom:4px;">
                    <input type="checkbox" class="excel-select-all">
                    <span>(Select All)</span>
                </label>
                <div class="excel-filter-items-container"></div>
            </div>
            <div class="excel-filter-footer">
                ${(state.filters.size > 0 || state.sort) ? '<button type="button" class="excel-filter-btn-cancel" data-action="clear-all" style="margin-right:auto;color:#dc2626;border-color:#fecaca;">Xóa hết</button>' : ''}
                <button type="button" class="excel-filter-btn-ok">OK</button>
                <button type="button" class="excel-filter-btn-cancel" data-action="cancel">Cancel</button>
            </div>
        `;

        document.body.appendChild(popup);
        activePopup = popup;
        activeContext = { table, th, btn, state };
        positionPopupNearButton(popup, btn);

        const itemsContainer = popup.querySelector('.excel-filter-items-container');
        const selectAllCb = popup.querySelector('.excel-select-all');
        const searchInput = popup.querySelector('.excel-filter-search');
        const scopeNote = popup.querySelector('.excel-filter-scope-note');
        const textBox = popup.querySelector('.excel-filter-text-box');
        const textOpSel = popup.querySelector('.excel-text-op');
        const textValInp = popup.querySelector('.excel-text-val');

        let allItems = []; // [{ value, label }]
        let visibleItems = [];
        let serverHasMore = false;
        let serverTotal = 0;
        let tempSelected = existingFilter && existingFilter.selected !== null
            ? new Set(existingFilter.selected)
            : null; // null means "all currently checked by default"
        let hasExistingSelection = !!(existingFilter && existingFilter.selected !== null);
        let searchTimer = null;
        let activeFetchId = 0;

        function isValueChecked(val) {
            if (tempSelected === null) return true;
            return tempSelected.has(val);
        }

        function ensureTempSelectedInitialized() {
            if (tempSelected === null) {
                tempSelected = new Set(allItems.map(it => it.value));
            }
        }

        function syncSelectAllState() {
            if (!selectAllCb) return;
            const totalVis = visibleItems.length;
            const checkedVis = visibleItems.filter(it => isValueChecked(it.value)).length;
            selectAllCb.checked = totalVis > 0 && checkedVis === totalVis;
            selectAllCb.indeterminate = checkedVis > 0 && checkedVis < totalVis;
        }

        function renderVisibleItems() {
            itemsContainer.innerHTML = '';
            visibleItems.forEach(item => {
                const lbl = document.createElement('label');
                lbl.className = 'excel-filter-val-item';
                lbl.title = item.label;

                const cb = document.createElement('input');
                cb.type = 'checkbox';
                cb.checked = isValueChecked(item.value);
                cb.addEventListener('change', () => {
                    ensureTempSelectedInitialized();
                    if (cb.checked) tempSelected.add(item.value);
                    else tempSelected.delete(item.value);
                    syncSelectAllState();
                });

                const span = document.createElement('span');
                span.textContent = item.label;
                if (item.value === '' || item.value === EMPTY_TOKEN) {
                    span.style.color = '#64748b';
                }

                lbl.appendChild(cb);
                lbl.appendChild(span);
                itemsContainer.appendChild(lbl);
            });

            if (visibleItems.length === 0) {
                itemsContainer.innerHTML = '<div style="padding:10px;text-align:center;color:#94a3b8;font-size:11.5px;">Không tìm thấy giá trị</div>';
            }
            syncSelectAllState();
            positionPopupNearButton(popup, btn);
        }

        function filterLocalAndRender(filterQuery = '') {
            const q = filterQuery.trim().toLowerCase();
            visibleItems = q
                ? allItems.filter(it => (it.label || '').toLowerCase().includes(q))
                : [...allItems];
            renderVisibleItems();
        }

        function updateScopeNote(html, bg, color) {
            if (!scopeNote) return;
            if (!html) {
                scopeNote.style.display = 'none';
                scopeNote.innerHTML = '';
                return;
            }
            scopeNote.style.display = 'block';
            scopeNote.style.background = bg;
            scopeNote.style.color = color;
            scopeNote.innerHTML = html;
        }

        async function fetchServerValues(queryStr = '') {
            const fetchId = ++activeFetchId;
            itemsContainer.innerHTML = '<div style="padding:12px;text-align:center;color:#64748b;font-size:11.5px;">Đang tải toàn bộ dữ liệu...</div>';

            const params = new URLSearchParams(window.location.search);
            params.delete('page');
            removeServerColFilterParams(params, colKey);
            params.set('col', colKey);
            if (queryStr.trim() !== '') {
                params.set('q', queryStr.trim());
            } else {
                params.delete('q');
            }

            // Ensure currently selected values stay included when no search query
            if (hasExistingSelection && existingFilter?.selected) {
                Array.from(existingFilter.selected).forEach(sv => {
                    params.append('include_values[]', sv);
                });
            }

            try {
                const resp = await fetch(`${serverUrl}?${params.toString()}`, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                if (!resp.ok) throw new Error(`HTTP ${resp.status}`);
                const data = await resp.json();
                if (fetchId !== activeFetchId || activePopup !== popup) return;

                allItems = Array.isArray(data.values) ? data.values.map(item => ({
                    value: String(item.value ?? ''),
                    label: String(item.label ?? getDisplayLabelForValue(item.value ?? ''))
                })) : [];
                serverHasMore = !!data.has_more;
                serverTotal = Number(data.total || allItems.length);
                visibleItems = [...allItems];

                if (tempSelected === null && !hasExistingSelection) {
                    // Fresh unfiltered popup: all checked conceptually
                    tempSelected = null;
                } else if (tempSelected !== null) {
                    // Keep previously known checked set + check newly searched matches if user hasn't explicitly unchecked
                }

                if (serverHasMore) {
                    updateScopeNote(
                        `Đang hiện <strong>${allItems.length}</strong>/${serverTotal} giá trị. Gõ ô tìm để lọc thêm toàn DB.`,
                        '#eff6ff',
                        '#1d4ed8'
                    );
                } else {
                    updateScopeNote(
                        `Toàn bộ <strong>${allItems.length}</strong> giá trị trong dữ liệu đang lọc.`,
                        '#f0fdf4',
                        '#15803d'
                    );
                }

                renderVisibleItems();
            } catch (err) {
                if (fetchId !== activeFetchId || activePopup !== popup) return;
                itemsContainer.innerHTML = `<div style="padding:10px;text-align:center;color:#dc2626;font-size:11.5px;">Lỗi tải dữ liệu lọc (${escapeHtml(err.message)}).</div>`;
            }
        }

        if (serverMode) {
            fetchServerValues('');
        } else {
            allItems = getUniqueColumnValuesClient(table, th, colIndex);
            tempSelected = existingFilter && existingFilter.selected !== null
                ? new Set(existingFilter.selected)
                : new Set(allItems.map(it => it.value));
            filterLocalAndRender('');
        }

        popup.addEventListener('click', e => e.stopPropagation());

        selectAllCb?.addEventListener('change', () => {
            ensureTempSelectedInitialized();
            if (selectAllCb.checked) {
                visibleItems.forEach(it => tempSelected.add(it.value));
            } else {
                visibleItems.forEach(it => tempSelected.delete(it.value));
            }
            renderVisibleItems();
        });

        searchInput?.addEventListener('input', () => {
            const q = searchInput.value;
            if (serverMode && (serverHasMore || q.trim() === '')) {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(() => {
                    // When searching a fresh query in server mode, reset tempSelected if not yet explicitly customized
                    if (!hasExistingSelection) {
                        tempSelected = null;
                    }
                    fetchServerValues(q);
                }, 250);
            } else {
                filterLocalAndRender(q);
            }
        });

        searchInput?.addEventListener('keydown', e => {
            if (e.key === 'Enter') {
                e.preventDefault();
                popup.querySelector('.excel-filter-btn-ok')?.click();
            }
        });

        popup.querySelector('[data-action="sort-asc"]')?.addEventListener('click', () => {
            if (serverMode) {
                navigateWithServerState(table, params => {
                    params.set('excel_sort_col', colKey);
                    params.set('excel_sort_dir', 'asc');
                });
                return;
            }
            state.sort = { th, dir: 'asc' };
            applyTableFiltersAndSort(table);
            closePopup();
        });

        popup.querySelector('[data-action="sort-desc"]')?.addEventListener('click', () => {
            if (serverMode) {
                navigateWithServerState(table, params => {
                    params.set('excel_sort_col', colKey);
                    params.set('excel_sort_dir', 'desc');
                });
                return;
            }
            state.sort = { th, dir: 'desc' };
            applyTableFiltersAndSort(table);
            closePopup();
        });

        popup.querySelector('[data-action="clear-col"]')?.addEventListener('click', () => {
            if (serverMode) {
                navigateWithServerState(table, params => {
                    removeServerColFilterParams(params, colKey);
                });
                return;
            }
            state.filters.delete(th);
            applyTableFiltersAndSort(table);
            closePopup();
        });

        popup.querySelector('[data-action="clear-all"]')?.addEventListener('click', () => {
            if (serverMode) {
                navigateWithServerState(table, params => removeAllServerFilterParams(params));
                return;
            }
            state.sort = null;
            clearAllFilters(table);
            closePopup();
        });

        popup.querySelector('[data-action="toggle-text-filter"]')?.addEventListener('click', () => {
            const isHidden = textBox.style.display === 'none';
            textBox.style.display = isHidden ? 'flex' : 'none';
            positionPopupNearButton(popup, btn);
            if (isHidden) {
                if (!textOpSel.value) textOpSel.value = 'contains';
                setTimeout(() => textValInp?.focus(), 30);
            }
        });

        popup.querySelector('[data-action="cancel"]')?.addEventListener('click', closePopup);

        popup.querySelector('.excel-filter-btn-ok')?.addEventListener('click', () => {
            const opVal = (textOpSel?.value || '').trim();
            const txtVal = (textValInp?.value || '').trim();
            const searchQ = (searchInput?.value || '').trim();
            const hasTextRule = opVal !== '' && txtVal !== '';

            if (serverMode) {
                navigateWithServerState(table, params => {
                    removeServerColFilterParams(params, colKey);

                    // If searched with all visible items still checked and server truncated (>limit),
                    // apply a DB-wide "contains" text filter so records beyond top-N also match!
                    const allVisibleChecked = visibleItems.length > 0 && visibleItems.every(it => isValueChecked(it.value));
                    if (searchQ !== '' && serverHasMore && allVisibleChecked && !hasTextRule) {
                        params.set(`excel_filters[${colKey}][op]`, 'contains');
                        params.set(`excel_filters[${colKey}][val]`, searchQ);
                        return;
                    }

                    const selectedVisible = visibleItems.filter(it => isValueChecked(it.value)).map(it => it.value);
                    const isUnfilteredAll = searchQ === '' && !serverHasMore && selectedVisible.length === allItems.length && allItems.length > 0;

                    if (isUnfilteredAll && !hasTextRule) {
                        return;
                    }

                    if (!isUnfilteredAll && !(tempSelected === null && searchQ === '')) {
                        if (selectedVisible.length === 0 && !hasTextRule) {
                            params.append(`excel_filters[${colKey}][values][]`, '__NONE__');
                        } else {
                            selectedVisible.forEach(val => {
                                params.append(`excel_filters[${colKey}][values][]`, val === '' ? EMPTY_TOKEN : val);
                            });
                        }
                    } else if (searchQ !== '' && visibleItems.length === 0 && !hasTextRule) {
                        params.append(`excel_filters[${colKey}][values][]`, '__NONE__');
                    }

                    if (hasTextRule) {
                        params.set(`excel_filters[${colKey}][op]`, opVal);
                        params.set(`excel_filters[${colKey}][val]`, txtVal);
                    }
                });
                return;
            }

            // Client-side OK apply
            ensureTempSelectedInitialized();
            let effectiveSelected = tempSelected;
            if (searchQ !== '' && visibleItems.length < allItems.length) {
                effectiveSelected = new Set(
                    visibleItems.map(it => it.value).filter(v => tempSelected.has(v))
                );
            }

            const allChecked = effectiveSelected.size === allItems.length;
            if (allChecked && !hasTextRule) {
                state.filters.delete(th);
            } else {
                state.filters.set(th, {
                    selected: allChecked ? null : effectiveSelected,
                    textOp: hasTextRule ? opVal : '',
                    textVal: hasTextRule ? txtVal : '',
                });
            }

            applyTableFiltersAndSort(table);
            closePopup();
        });

        setTimeout(() => searchInput?.focus(), 40);
    }

    function escapeHtml(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function enhanceTable(table) {
        if (!shouldEnhanceTable(table)) return;
        ensureStyles();

        const leafHeaders = getLeafColumnHeaders(table);
        leafHeaders.forEach(({ th }) => {
            const title = getCleanHeaderTitle(th);
            if (isSkippedColumn(th, title)) return;
            if (th.querySelector('.excel-col-filter-btn')) return;

            if (window.getComputedStyle(th).position === 'static') {
                th.style.position = 'relative';
            }
            th.classList.add('excel-filter-th');

            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'excel-col-filter-btn ledger-no-capture';
            btn.title = `Lọc & Sắp xếp cột "${title}"`;
            btn.setAttribute('draggable', 'false');
            btn.innerHTML = `<svg width="13" height="13" viewBox="0 0 12 12" fill="currentColor"><path d="M2 4l4 4 4-4H2z"/></svg>`;

            btn.addEventListener('mousedown', e => e.stopPropagation());
            btn.addEventListener('dragstart', e => { e.preventDefault(); e.stopPropagation(); });
            btn.addEventListener('click', e => {
                e.preventDefault();
                e.stopPropagation();
                openFilterPopup(btn, table, th);
            });

            th.appendChild(btn);
        });

        updateHeaderButtonIndicators(table);
    }

    function enhanceAllTables() {
        if (!isDesktopMode()) return;
        document.querySelectorAll('table').forEach(enhanceTable);
    }

    document.addEventListener('click', e => {
        if (activePopup && !e.target.closest('.excel-filter-popup') && !e.target.closest('.excel-col-filter-btn')) {
            closePopup();
        }
    });

    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') {
            closePopup();
        }
    });

    // Reposition popup cleanly on scroll; only close if trigger button scrolls out of view
    window.addEventListener('scroll', e => {
        if (!activePopup || !activeContext || !activeContext.btn) return;
        if (e.target && e.target.closest && e.target.closest('.excel-filter-popup')) {
            return;
        }
        const rect = activeContext.btn.getBoundingClientRect();
        if (rect.width === 0 || rect.bottom < 0 || rect.top > window.innerHeight || rect.right < 0 || rect.left > window.innerWidth) {
            closePopup();
        } else {
            positionPopupNearButton(activePopup, activeContext.btn);
        }
    }, true);

    window.addEventListener('resize', () => {
        closePopup();
        if (isDesktopMode()) {
            enhanceAllTables();
        }
    });

    function init() {
        if (!isDesktopMode()) return;
        ensureStyles();
        enhanceAllTables();

        const observer = new MutationObserver(mutations => {
            if (!isDesktopMode()) return;
            let foundNewTable = false;
            for (const m of mutations) {
                for (const node of m.addedNodes) {
                    if (node.nodeType !== 1) continue;
                    if (node.classList?.contains('excel-filter-popup') || node.classList?.contains('excel-filter-empty-row')) continue;
                    if (node.tagName === 'TABLE' || (node.querySelector && node.querySelector('table'))) {
                        foundNewTable = true;
                        break;
                    }
                }
                if (foundNewTable) break;
            }
            if (foundNewTable) {
                clearTimeout(window._excelFilterMutationTimer);
                window._excelFilterMutationTimer = setTimeout(enhanceAllTables, 80);
            }
        });
        observer.observe(document.body, { childList: true, subtree: true });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => setTimeout(init, 60));
    } else {
        setTimeout(init, 60);
    }

    window.ExcelTableFilter = {
        enhanceAll: enhanceAllTables,
        enhanceTable: enhanceTable,
        clearAll: clearAllFilters,
        closePopup: closePopup,
    };

})(window, document);

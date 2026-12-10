function romanize(num) {
    if (isNaN(num)) return '';
    const digits = String(+num).split('');
    const key = ["", "C", "CC", "CCC", "CD", "D", "DC", "DCC", "DCCC", "CM",
        "", "X", "XX", "XXX", "XL", "L", "LX", "LXX", "LXXX", "XC",
        "", "I", "II", "III", "IV", "V", "VI", "VII", "VIII", "IX"];
    let roman = '';
    let i = 3;
    while (i--) {
        roman = (key[+digits.pop() + (i * 10)] || "") + roman;
    }
    return Array(+digits.join("") + 1).join("M") + roman;
}

// Helper to estimate height of merged cell with wrapped text
function estimateRowHeight(text, mergedWidth) {
    if (!text) return 18;
    const charsPerLine = Math.max(10, Math.floor(mergedWidth * 0.75));
    const paragraphs = text.split(/\r?\n/);
    let totalLines = 0;
    paragraphs.forEach(p => {
        totalLines += Math.max(1, Math.ceil(p.length / charsPerLine));
    });
    return Math.max(18, totalLines * 16);
}

function getMaterialName(supply) {
    if (!supply) return '';
    const rawCode = (supply.order_supply_code || '').trim();
    const name = (supply.supply_name || '').trim();

    let colorCode = '';
    if (rawCode) {
        colorCode = rawCode.split('.')[0].split('_')[0].trim();
    }

    if (colorCode && name) {
        if (name.toLowerCase().startsWith(colorCode.toLowerCase())) {
            return name;
        }
        return `${colorCode} ${name}`;
    }

    return colorCode || name || '';
}

function getItemNoteText(item) {
    if (!item) return '';
    const notes = item.notes !== null && item.notes !== undefined ? String(item.notes).trim() : '';
    if (notes !== '') return notes;
    const cnc = item.vertical_grain_cnc !== null && item.vertical_grain_cnc !== undefined ? String(item.vertical_grain_cnc).trim() : '';
    return cnc;
}

function isLaborItem(item) {
    if (!item) return false;
    const name = (item.product_name || item.name || '').trim().toLowerCase();
    const notes = getItemNoteText(item).toLowerCase();

    // 1. Dòng tiền công rõ ràng (Công giả dày / Bắt đầu bằng chữ "công")
    if (name === 'công giả dày' || name.startsWith('công ') || name === 'công') {
        return true;
    }

    // 2. Chi tiết tấm ván / thanh nẹp vật lý cần xả tem CNC (ví dụ: "Tấm giả dày", "Thanh giả dày", "Tấm cánh") -> KHÔNG PHẢI công
    if (name.includes('tấm') || name.includes('thanh') || notes.includes('tấm') || notes.includes('thanh')) {
        return false;
    }

    // 3. Cờ is_labor được bật trong DB hoặc form
    if (item.is_labor === 1 || item.is_labor === true || item.is_labor === '1') {
        return true;
    }

    // 4. Ghi chú là tiền công
    if (notes === 'công giả dày' || notes.startsWith('công ') || notes === 'công') {
        return true;
    }

    // 5. Nếu có đủ kích thước gia công hợp lệ (dài > 0 và rộng > 0) -> Là chi tiết vật lý, không phải công
    const h = parseFloat(item.height) || 0;
    const w = parseFloat(item.width) || 0;
    if (h > 0 && w > 0) {
        return false;
    }

    // 6. Nếu không có kích thước hợp lệ (rộng = 0/trống) và có từ khóa "công" hoặc "giả dày"
    if (name.includes('công') || notes.includes('công') || name.includes('giả dày') || notes.includes('giả dày')) {
        return true;
    }

    return false;
}

function formatGrainText(val) {
    const s = String(val ?? '').trim();
    if (s === '' || s === '0' || s === '0.00' || s === '0,00' || s === 'Không vân') return 'Không vân';
    if (s === '1' || s.toLowerCase() === 'dọc' || s.toLowerCase().includes('vân dọc')) return 'Vân dọc';
    if (s === '2' || s.toLowerCase() === 'ngang' || s.toLowerCase().includes('vân ngang')) return 'Vân ngang';
    return s || '—';
}

async function exportToExcel(customData = null, returnBlob = false) {
    let btn = null;
    let originalHtml = '';
    if (!returnBlob) {
        btn = document.querySelector('button[onclick="exportToExcel()"]');
        if (btn) {
            originalHtml = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<iconify-icon icon="lucide:loader" class="animate-spin text-base"></iconify-icon> Đang xuất...';
        }
    }

    try {
        const orderData = customData || window.orderExportData;
        if (!orderData) {
            throw new Error("Dữ liệu đơn hàng không tìm thấy.");
        }
        const workbook = new ExcelJS.Workbook();
        const worksheet = workbook.addWorksheet('Báo giá', {
            views: [{ showGridLines: true }]
        });

        // Thin border styling
        const thinBorder = {
            top: { style: 'thin', color: { argb: 'FFD1D5DB' } },
            left: { style: 'thin', color: { argb: 'FFD1D5DB' } },
            bottom: { style: 'thin', color: { argb: 'FFD1D5DB' } },
            right: { style: 'thin', color: { argb: 'FFD1D5DB' } }
        };

        // Orange fill for header row
        const headerFill = {
            type: 'pattern',
            pattern: 'solid',
            fgColor: { argb: 'FFF79646' }
        };

        // Helper to set cell value, font, alignment
        const setCellOnSheet = (sheet, row, col, value, bold = false, align = 'center', size = 11, italic = false) => {
            const cell = sheet.getCell(row, col);
            cell.value = value;
            cell.font = { name: 'Times New Roman', size: size, bold: bold, italic: italic };
            cell.alignment = { horizontal: align, vertical: 'middle', wrapText: true };
            return cell;
        };
        const setCell = (row, col, value, bold = false, align = 'center', size = 11, italic = false) => {
            return setCellOnSheet(worksheet, row, col, value, bold, align, size, italic);
        };

        const appendDebtSummary = (startRow, maxCol, labelCol, valCol, labelColEnd) => {
            if (!orderData.customer_debt_info) return startRow;
            let r = startRow;
            const debt = orderData.customer_debt_info;
            const rowsData = [
                { text: "Công nợ:", val: debt.old_debt, color: null },
                { text: "Đã TT:", val: debt.this_order_paid, color: 'FF16A34A' },
                { text: "Tổng:", val: debt.total_combined_debt, color: 'FFDC2626' }
            ];
            rowsData.forEach((item, index) => {
                const row = worksheet.getRow(r);
                row.height = item.text.length > 15 ? 32 : 22;
                if (labelColEnd) {
                    worksheet.mergeCells(r, labelCol, r, labelColEnd);
                }
                const labelCell = row.getCell(labelCol);
                labelCell.value = item.text;
                labelCell.font = { name: 'Times New Roman', size: 11, bold: true };
                labelCell.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };

                const valCell = row.getCell(valCol);
                valCell.value = Math.round(parseFloat(item.val) / 1000) * 1000;
                valCell.font = { name: 'Times New Roman', size: 11, bold: true };
                if (item.color) valCell.font.color = { argb: item.color };
                valCell.numFmt = '#,##0';
                valCell.alignment = { horizontal: 'center', vertical: 'middle' };

                for (let c = 1; c <= maxCol; c++) {
                    const cell = row.getCell(c);
                    const isLast = (index === rowsData.length - 1);
                    cell.border = {
                        top: { style: 'thin', color: { argb: 'FF9CA3AF' } },
                        bottom: isLast ? { style: 'double', color: { argb: 'FF1F2937' } } : { style: 'thin', color: { argb: 'FF9CA3AF' } }
                    };
                }
                r++;
            });
            return r;
        };

        // ─── Always render Logo + Company header (rows 1-4) for ALL order types ───
        worksheet.getRow(1).height = 20;
        worksheet.getRow(2).height = 20;
        worksheet.getRow(3).height = 20;
        worksheet.getRow(4).height = 20;

        worksheet.mergeCells('C1:J1');
        worksheet.mergeCells('C2:J2');
        worksheet.mergeCells('C3:J3');
        worksheet.mergeCells('C4:J4');

        setCell(1, 3, 'CÔNG TY TNHH GỖ GERVIN', true, 'left', 14);
        setCell(2, 3, 'Địa chỉ: Xóm 3, Hưng Thịnh, Hưng Nguyên, Nghệ An', false, 'left', 10);
        setCell(3, 3, 'Điện thoại: 0967.181.786 - Email: contact@gervinwood.com', false, 'left', 10);
        setCell(4, 3, 'WWW.GERVINWOOD.COM', true, 'left', 10);

        // Embed square logo in A1:B4 (ext ensures 1:1 ratio, no stretching)
        let logoId = null;
        const logoBase64 = await getLogoBase64('/logo.png');
        if (logoBase64) {
            logoId = workbook.addImage({
                base64: logoBase64,
                extension: 'png',
            });
            worksheet.addImage(logoId, {
                tl: { col: 0.1, row: 0.1 },
                ext: { width: 80, height: 80 },
                editAs: 'oneCell'
            });
        }

        // Parse Dates
        let dateStr = '';
        if (orderData.order_date) {
            const d = new Date(orderData.order_date.replace(/-/g, '/'));
            if (!isNaN(d.getTime())) {
                dateStr = `Ngày ${d.getDate()} tháng ${d.getMonth() + 1} năm ${d.getFullYear()}`;
            }
        }
        if (!dateStr && orderData.created_at) {
            const parts = orderData.created_at.split(' ');
            if (parts[0]) {
                const dateParts = parts[0].split('/');
                if (dateParts.length === 3) {
                    dateStr = `Ngày ${parseInt(dateParts[0])} tháng ${parseInt(dateParts[1])} năm ${dateParts[2]}`;
                }
            }
        }
        if (!dateStr) {
            const today = new Date();
            dateStr = `Ngày ${today.getDate()} tháng ${today.getMonth() + 1} năm ${today.getFullYear()}`;
        }

        let chotDonStr = '—';
        if (orderData.order_date) {
            const d = new Date(orderData.order_date.replace(/-/g, '/'));
            if (!isNaN(d.getTime())) {
                chotDonStr = d.toLocaleDateString('vi-VN') + ' ' + d.toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' });
            }
        }

        let deadlineStr = '—';
        if (orderData.deadline) {
            const d = new Date(orderData.deadline.replace(/-/g, '/'));
            if (!isNaN(d.getTime())) {
                deadlineStr = d.toLocaleDateString('vi-VN') + ' 12:00';
            }
        }

        let currentRow = 12;

        const normalizeExportSupplyType = (rawType) => {
            const t = (rawType || '').toString().trim();
            if (!t) return null;
            const tl = t.toLowerCase();
            if (['min_late', 'flywood', 'lic'].includes(tl)) return 'min_late';
            if (['glass', 'acrylic', 'service'].includes(tl)) return tl;
            return 'acrylic';
        };
        const defaultOrderExportType = normalizeExportSupplyType(orderData.type) || 'acrylic';
        const resolveExportSupplyType = (supply) => normalizeExportSupplyType(supply && supply.supply_type) || defaultOrderExportType;

        const allSuppliesList = Array.isArray(orderData.supplies) ? orderData.supplies : [];
        const acrylicSuppliesList = allSuppliesList.filter(s => resolveExportSupplyType(s) === 'acrylic');
        const glassSuppliesList = allSuppliesList.filter(s => resolveExportSupplyType(s) === 'glass');
        const minLateSuppliesList = allSuppliesList.filter(s => resolveExportSupplyType(s) === 'min_late');
        const isMixedOrderExport = [
            acrylicSuppliesList.length > 0,
            glassSuppliesList.length > 0,
            minLateSuppliesList.length > 0
        ].filter(Boolean).length > 1;

        const primaryExportType = (
            (defaultOrderExportType === 'acrylic' && acrylicSuppliesList.length > 0) ||
            (defaultOrderExportType === 'glass' && glassSuppliesList.length > 0) ||
            (defaultOrderExportType === 'min_late' && minLateSuppliesList.length > 0)
        )
            ? defaultOrderExportType
            : (acrylicSuppliesList.length > 0 ? 'acrylic' : (glassSuppliesList.length > 0 ? 'glass' : (minLateSuppliesList.length > 0 ? 'min_late' : defaultOrderExportType)));

        const ensureColMinWidths = (widths) => {
            widths.forEach((w, idx) => {
                const colObj = worksheet.getColumn(idx + 1);
                if (!colObj.width || colObj.width < w) {
                    colObj.width = w;
                }
            });
        };

        const appendMixedBanner = (title, colCount) => {
            worksheet.getRow(currentRow).height = 12;
            currentRow++;
            const bannerRow = worksheet.getRow(currentRow);
            bannerRow.height = 22;
            worksheet.mergeCells(currentRow, 1, currentRow, colCount);
            const cell = bannerRow.getCell(1);
            cell.value = title;
            cell.font = { name: 'Times New Roman', size: 11, bold: true, color: { argb: 'FF1E3A8A' } };
            cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFDBEAFE' } };
            cell.alignment = { horizontal: 'left', vertical: 'middle' };
            for (let c = 1; c <= colCount; c++) {
                bannerRow.getCell(c).border = thinBorder;
            }
            currentRow++;
        };

        const renderAcrylicRowsAndTotals = (targetSupplies) => {
            targetSupplies.forEach((supply) => {
                const supplyRow = worksheet.getRow(currentRow);
                supplyRow.height = 22;
                supplyRow.getCell(1).value = '';
                supplyRow.getCell(3).value = supply.supply_name;
                let sumQty = 0;
                let sumArea = 0;
                let sumMolding = 0;
                let sumPrice = 0;
                (supply.items || []).forEach(item => {
                    const isLabor = isLaborItem(item);
                    if (!isLabor) {
                        sumQty += parseFloat(item.quantity) || 0;
                        sumArea += parseFloat(item.wing_area) || 0;
                    }
                    sumMolding += parseFloat(item.molding_length) || 0;
                    sumPrice += parseFloat(item.total_price) || 0;
                });

                const sQtyVal = parseFloat(sumQty.toFixed(2));
                supplyRow.getCell(6).value = sQtyVal;
                supplyRow.getCell(6).numFmt = Number.isInteger(sQtyVal) ? '#,##0' : '#,##0.00';
                supplyRow.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };

                supplyRow.getCell(9).value = sumArea > 0 ? parseFloat(sumArea.toFixed(2)) : '—';
                supplyRow.getCell(9).alignment = { horizontal: 'center', vertical: 'middle' };

                supplyRow.getCell(10).value = sumMolding > 0 ? parseFloat(sumMolding.toFixed(2)) : '—';
                supplyRow.getCell(10).alignment = { horizontal: 'center', vertical: 'middle' };

                supplyRow.getCell(12).value = Math.round(sumPrice / 1000) * 1000;
                supplyRow.getCell(12).numFmt = '#,##0';
                supplyRow.getCell(12).alignment = { horizontal: 'center', vertical: 'middle' };

                for (let c = 1; c <= 13; c++) {
                    const cell = supplyRow.getCell(c);
                    cell.font = { name: 'Times New Roman', size: 11, bold: true };
                    cell.border = thinBorder;
                }
                currentRow++;

                (supply.items || []).forEach((item, itemIdx) => {
                    const itemRow = worksheet.getRow(currentRow);
                    itemRow.height = 20;
                    const isLabor = isLaborItem(item);

                    itemRow.getCell(1).value = itemIdx + 1;
                    itemRow.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
                    itemRow.getCell(2).value = item.product_code || '';
                    itemRow.getCell(2).alignment = { horizontal: 'center', vertical: 'middle' };
                    itemRow.getCell(3).value = item.product_name || '';
                    itemRow.getCell(3).alignment = { horizontal: 'center', vertical: 'middle' };

                    const hVal = parseFloat(item.height) || 0;
                    itemRow.getCell(4).value = hVal > 0 ? parseFloat(hVal.toFixed(2)) : '—';
                    itemRow.getCell(4).alignment = { horizontal: 'center', vertical: 'middle' };

                    const wVal = parseFloat(item.width) || 0;
                    itemRow.getCell(5).value = wVal > 0 ? parseFloat(wVal.toFixed(2)) : '—';
                    itemRow.getCell(5).alignment = { horizontal: 'center', vertical: 'middle' };

                    const iQtyVal = parseFloat((parseFloat(item.quantity) || 1).toFixed(2));
                    itemRow.getCell(6).value = iQtyVal;
                    itemRow.getCell(6).numFmt = Number.isInteger(iQtyVal) ? '#,##0' : '#,##0.00';
                    itemRow.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };

                    let edgeBevel = item.edge_bevel || 'Vát 0';
                    itemRow.getCell(7).value = (edgeBevel === 'Vát 0' || edgeBevel === '0') ? '—' : edgeBevel;
                    itemRow.getCell(7).alignment = { horizontal: 'center', vertical: 'middle' };

                    itemRow.getCell(8).value = isLabor ? '—' : formatGrainText(item.grain_direction);
                    itemRow.getCell(8).alignment = { horizontal: 'center', vertical: 'middle' };

                    const wAreaVal = parseFloat(item.wing_area) || 0;
                    itemRow.getCell(9).value = wAreaVal > 0 ? parseFloat(wAreaVal.toFixed(2)) : '—';
                    itemRow.getCell(9).alignment = { horizontal: 'center', vertical: 'middle' };

                    const moldVal = parseFloat(item.molding_length) || 0;
                    itemRow.getCell(10).value = moldVal > 0 ? parseFloat(moldVal.toFixed(2)) : '—';
                    itemRow.getCell(10).alignment = { horizontal: 'center', vertical: 'middle' };

                    itemRow.getCell(11).value = parseFloat(item.unit_price) || 0;
                    itemRow.getCell(11).numFmt = '#,##0';
                    itemRow.getCell(11).alignment = { horizontal: 'center', vertical: 'middle' };

                    itemRow.getCell(12).value = parseFloat(item.total_price) || 0;
                    itemRow.getCell(12).numFmt = '#,##0';
                    itemRow.getCell(12).alignment = { horizontal: 'center', vertical: 'middle' };

                    itemRow.getCell(13).value = getItemNoteText(item);
                    itemRow.getCell(13).alignment = { horizontal: 'center', vertical: 'middle' };

                    for (let c = 1; c <= 13; c++) {
                        const cell = itemRow.getCell(c);
                        cell.font = { name: 'Times New Roman', size: 11 };
                        cell.border = thinBorder;
                    }
                    currentRow++;
                });
            });

            let totalQty = 0, totalArea = 0, totalMolding = 0, totalPrice = 0;
            targetSupplies.forEach(supply => {
                (supply.items || []).forEach(item => {
                    if (!isLaborItem(item)) {
                        totalQty += parseFloat(item.quantity) || 0;
                        totalArea += parseFloat(item.wing_area) || 0;
                    }
                    totalMolding += parseFloat(item.molding_length) || 0;
                    totalPrice += parseFloat(item.total_price) || 0;
                });
            });
            totalPrice = Math.round(totalPrice / 1000) * 1000;

            const suppliesTotalRow = worksheet.getRow(currentRow);
            suppliesTotalRow.height = 22;
            suppliesTotalRow.getCell(3).value = "TỔNG CỘNG (LIC / ACRYLIC)";
            suppliesTotalRow.getCell(3).font = { name: 'Times New Roman', size: 11, bold: true };
            suppliesTotalRow.getCell(3).alignment = { horizontal: 'center', vertical: 'middle' };
            const tQtyVal = parseFloat(totalQty.toFixed(2));
            suppliesTotalRow.getCell(6).value = tQtyVal;
            suppliesTotalRow.getCell(6).numFmt = Number.isInteger(tQtyVal) ? '#,##0' : '#,##0.00';
            suppliesTotalRow.getCell(6).font = { name: 'Times New Roman', size: 11, bold: true };
            suppliesTotalRow.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };
            suppliesTotalRow.getCell(9).value = totalArea > 0 ? parseFloat(totalArea.toFixed(2)) : '—';
            suppliesTotalRow.getCell(9).font = { name: 'Times New Roman', size: 11, bold: true };
            suppliesTotalRow.getCell(9).alignment = { horizontal: 'center', vertical: 'middle' };
            suppliesTotalRow.getCell(10).value = totalMolding > 0 ? parseFloat(totalMolding.toFixed(2)) : '—';
            suppliesTotalRow.getCell(10).font = { name: 'Times New Roman', size: 11, bold: true };
            suppliesTotalRow.getCell(10).alignment = { horizontal: 'center', vertical: 'middle' };
            suppliesTotalRow.getCell(12).value = totalPrice;
            suppliesTotalRow.getCell(12).font = { name: 'Times New Roman', size: 11, bold: true };
            suppliesTotalRow.getCell(12).numFmt = '#,##0';
            suppliesTotalRow.getCell(12).alignment = { horizontal: 'center', vertical: 'middle' };
            for (let c = 1; c <= 13; c++) {
                suppliesTotalRow.getCell(c).border = thinBorder;
            }
            currentRow++;
        };

        const renderGlassRowsAndTotals = (targetSupplies, printSectionTotal = true) => {
            targetSupplies.forEach((supply) => {
                const supplyRow = worksheet.getRow(currentRow);
                supplyRow.height = 22;
                supplyRow.getCell(1).value = '';
                supplyRow.getCell(2).value = supply.supply_name;
                let sumQty = 0, sumArea = 0, sumPrice = 0;
                (supply.items || []).forEach(item => {
                    if (!isLaborItem(item)) {
                        sumQty += parseInt(item.wing_quantity) || 0;
                        sumArea += parseFloat(item.area_m2) || 0;
                    }
                    sumPrice += parseFloat(item.total_price) || 0;
                });

                supplyRow.getCell(10).value = sumQty;
                supplyRow.getCell(10).alignment = { horizontal: 'center', vertical: 'middle' };
                supplyRow.getCell(11).value = sumArea > 0 ? parseFloat(sumArea.toFixed(2)) : '—';
                supplyRow.getCell(11).alignment = { horizontal: 'center', vertical: 'middle' };
                supplyRow.getCell(13).value = Math.round(sumPrice / 1000) * 1000;
                supplyRow.getCell(13).numFmt = '#,##0';
                supplyRow.getCell(13).alignment = { horizontal: 'center', vertical: 'middle' };

                for (let c = 1; c <= 14; c++) {
                    const cell = supplyRow.getCell(c);
                    cell.font = { name: 'Times New Roman', size: 11, bold: true };
                    cell.border = thinBorder;
                }
                currentRow++;

                (supply.items || []).forEach((item, itemIdx) => {
                    const itemRow = worksheet.getRow(currentRow);
                    itemRow.height = 20;
                    itemRow.getCell(1).value = itemIdx + 1;
                    itemRow.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
                    itemRow.getCell(2).value = item.product_name || '';
                    itemRow.getCell(2).alignment = { horizontal: 'center', vertical: 'middle' };
                    itemRow.getCell(3).value = item.product_code || '';
                    itemRow.getCell(3).alignment = { horizontal: 'center', vertical: 'middle' };
                    itemRow.getCell(4).value = item.wing_opening_direction || '—';
                    itemRow.getCell(4).alignment = { horizontal: 'center', vertical: 'middle' };
                    itemRow.getCell(5).value = item.aluminum_color || '—';
                    itemRow.getCell(5).alignment = { horizontal: 'center', vertical: 'middle' };
                    itemRow.getCell(6).value = item.glass_color || '—';
                    itemRow.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };
                    let heightVal = parseFloat(item.height) || 0;
                    itemRow.getCell(7).value = parseFloat(heightVal.toFixed(2));
                    itemRow.getCell(7).alignment = { horizontal: 'center', vertical: 'middle' };
                    let widthVal = parseFloat(item.width) || 0;
                    itemRow.getCell(8).value = parseFloat(widthVal.toFixed(2));
                    itemRow.getCell(8).alignment = { horizontal: 'center', vertical: 'middle' };
                    itemRow.getCell(9).value = item.unit || 'cánh';
                    itemRow.getCell(9).alignment = { horizontal: 'center', vertical: 'middle' };
                    itemRow.getCell(10).value = parseInt(item.wing_quantity) || 0;
                    itemRow.getCell(10).alignment = { horizontal: 'center', vertical: 'middle' };
                    let areaVal = parseFloat(item.area_m2) || 0;
                    itemRow.getCell(11).value = parseFloat(areaVal.toFixed(2));
                    itemRow.getCell(11).alignment = { horizontal: 'center', vertical: 'middle' };
                    itemRow.getCell(12).value = parseFloat(item.unit_price) || 0;
                    itemRow.getCell(12).numFmt = '#,##0';
                    itemRow.getCell(12).alignment = { horizontal: 'center', vertical: 'middle' };
                    itemRow.getCell(13).value = parseFloat(item.total_price) || 0;
                    itemRow.getCell(13).numFmt = '#,##0';
                    itemRow.getCell(13).alignment = { horizontal: 'center', vertical: 'middle' };
                    itemRow.getCell(14).value = getItemNoteText(item);
                    itemRow.getCell(14).alignment = { horizontal: 'center', vertical: 'middle' };
                    for (let c = 1; c <= 14; c++) {
                        const cell = itemRow.getCell(c);
                        cell.font = { name: 'Times New Roman', size: 11 };
                        cell.border = thinBorder;
                    }
                    currentRow++;
                });
            });

            if (printSectionTotal) {
                let totalQty = 0, totalArea = 0, totalPrice = 0;
                targetSupplies.forEach(supply => {
                    (supply.items || []).forEach(item => {
                        totalPrice += parseFloat(item.total_price) || 0;
                        if (!isLaborItem(item)) {
                            totalQty += parseInt(item.wing_quantity) || 0;
                            totalArea += parseFloat(item.area_m2) || 0;
                        }
                    });
                });
                const suppliesTotalRow = worksheet.getRow(currentRow);
                suppliesTotalRow.height = 22;
                suppliesTotalRow.getCell(2).value = "TỔNG CỘNG (KÍNH)";
                suppliesTotalRow.getCell(2).font = { name: 'Times New Roman', size: 11, bold: true };
                suppliesTotalRow.getCell(2).alignment = { horizontal: 'center', vertical: 'middle' };
                suppliesTotalRow.getCell(10).value = totalQty;
                suppliesTotalRow.getCell(10).font = { name: 'Times New Roman', size: 11, bold: true };
                suppliesTotalRow.getCell(10).alignment = { horizontal: 'center', vertical: 'middle' };
                suppliesTotalRow.getCell(11).value = totalArea > 0 ? parseFloat(totalArea.toFixed(2)) : '—';
                suppliesTotalRow.getCell(11).font = { name: 'Times New Roman', size: 11, bold: true };
                suppliesTotalRow.getCell(11).alignment = { horizontal: 'center', vertical: 'middle' };
                suppliesTotalRow.getCell(13).value = Math.round(totalPrice / 1000) * 1000;
                suppliesTotalRow.getCell(13).font = { name: 'Times New Roman', size: 11, bold: true };
                suppliesTotalRow.getCell(13).numFmt = '#,##0';
                suppliesTotalRow.getCell(13).alignment = { horizontal: 'center', vertical: 'middle' };
                for (let c = 1; c <= 14; c++) {
                    suppliesTotalRow.getCell(c).border = thinBorder;
                }
                currentRow++;
            }
        };

        const renderMinLateRowsAndTotals = (targetSupplies) => {
            const maxCol = 21;
            targetSupplies.forEach((supply) => {
                const supplyRow = worksheet.getRow(currentRow);
                supplyRow.height = 22;
                supplyRow.getCell(1).value = '';
                supplyRow.getCell(3).value = supply.supply_name;

                let sumQty = 0, sumStraightPaste = 0, sumBeveledPaste = 0, sumRong2535 = 0,
                    sumRong4059 = 0, sumRong1739 = 0, sumVatMoi = 0, sumBeveledHandle = 0, sumCNC = 0;

                (supply.items || []).forEach(item => {
                    if (!isLaborItem(item)) sumQty += parseInt(item.quantity) || 0;
                    sumStraightPaste += parseFloat(item.straight_paste_length) || 0;
                    sumBeveledPaste += parseFloat(item.beveled_length) || 0;
                    sumRong2535 += parseFloat(item.ban_rong_25_35) || 0;
                    sumRong4059 += parseFloat(item.ban_rong_40_59) || 0;
                    sumRong1739 += parseFloat(item.ban_rong_17_39) || 0;
                    sumVatMoi += parseFloat(item.vat_moi_length) || 0;
                    sumBeveledHandle += parseFloat(item.beveled_handle) || 0;
                    sumCNC += parseInt(item.cnc) || 0;
                });

                supplyRow.getCell(6).value = sumQty;
                supplyRow.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };
                supplyRow.getCell(12).value = parseFloat(sumStraightPaste.toFixed(2));
                supplyRow.getCell(12).alignment = { horizontal: 'center', vertical: 'middle' };
                supplyRow.getCell(13).value = parseFloat(sumBeveledPaste.toFixed(2));
                supplyRow.getCell(13).alignment = { horizontal: 'center', vertical: 'middle' };
                supplyRow.getCell(14).value = parseFloat(sumRong2535.toFixed(2));
                supplyRow.getCell(14).alignment = { horizontal: 'center', vertical: 'middle' };
                supplyRow.getCell(15).value = parseFloat(sumRong4059.toFixed(2));
                supplyRow.getCell(15).alignment = { horizontal: 'center', vertical: 'middle' };
                supplyRow.getCell(16).value = parseFloat(sumRong1739.toFixed(2));
                supplyRow.getCell(16).alignment = { horizontal: 'center', vertical: 'middle' };
                supplyRow.getCell(19).value = parseFloat(sumVatMoi.toFixed(2));
                supplyRow.getCell(19).alignment = { horizontal: 'center', vertical: 'middle' };
                supplyRow.getCell(20).value = parseFloat(sumBeveledHandle.toFixed(2));
                supplyRow.getCell(20).alignment = { horizontal: 'center', vertical: 'middle' };
                supplyRow.getCell(21).value = sumCNC;
                supplyRow.getCell(21).alignment = { horizontal: 'center', vertical: 'middle' };
                for (let c = 1; c <= maxCol; c++) {
                    const cell = supplyRow.getCell(c);
                    cell.font = { name: 'Times New Roman', size: 11, bold: true };
                    cell.border = thinBorder;
                }
                currentRow++;

                (supply.items || []).forEach((item, itemIdx) => {
                    const itemRow = worksheet.getRow(currentRow);
                    itemRow.height = 20;
                    itemRow.getCell(1).value = itemIdx + 1;
                    itemRow.getCell(2).value = item.product_code || '';
                    itemRow.getCell(3).value = item.name || item.product_name || '';
                    itemRow.getCell(4).value = parseFloat((parseFloat(item.height) || 0).toFixed(2));
                    itemRow.getCell(5).value = parseFloat((parseFloat(item.width) || 0).toFixed(2));
                    itemRow.getCell(6).value = parseInt(item.quantity) || 1;
                    const bevelVal = item.bevel ? item.bevel.toString().trim() : '';
                    itemRow.getCell(7).value = (bevelVal && bevelVal !== '0') ? (/^vát/i.test(bevelVal) ? bevelVal : 'Vát ' + bevelVal) : '—';
                    const gluing = item.edge_gluing || {};
                    itemRow.getCell(8).value = gluing.height_1 || '';
                    itemRow.getCell(9).value = gluing.height_2 || '';
                    itemRow.getCell(10).value = gluing.width_1 || '';
                    itemRow.getCell(11).value = gluing.width_2 || '';
                    itemRow.getCell(12).value = parseFloat((parseFloat(item.straight_paste_length) || 0).toFixed(2));
                    itemRow.getCell(13).value = parseFloat((parseFloat(item.beveled_length) || 0).toFixed(2));
                    itemRow.getCell(14).value = parseFloat((parseFloat(item.ban_rong_25_35) || 0).toFixed(2));
                    itemRow.getCell(15).value = parseFloat((parseFloat(item.ban_rong_40_59) || 0).toFixed(2));
                    itemRow.getCell(16).value = parseFloat((parseFloat(item.ban_rong_17_39) || 0).toFixed(2));
                    itemRow.getCell(17).value = getItemNoteText(item);
                    itemRow.getCell(18).value = item.direction || 0;
                    itemRow.getCell(19).value = parseFloat((parseFloat(item.vat_moi_length) || 0).toFixed(2));
                    itemRow.getCell(20).value = parseFloat((parseFloat(item.beveled_handle) || 0).toFixed(2));
                    itemRow.getCell(21).value = parseInt(item.cnc) || 0;
                    for (let c = 1; c <= maxCol; c++) {
                        const cell = itemRow.getCell(c);
                        cell.alignment = { horizontal: 'center', vertical: 'middle' };
                        cell.font = { name: 'Times New Roman', size: 11 };
                        cell.border = thinBorder;
                    }
                    currentRow++;
                });
            });

            let sumQty = 0, sumStraight = 0, sumBeveled = 0, sumR2535 = 0, sumR4059 = 0, sumR1739 = 0, sumVatMoi = 0, sumBH = 0, sumCNC = 0;
            targetSupplies.forEach(supply => {
                (supply.items || []).forEach(item => {
                    if (!isLaborItem(item)) sumQty += parseInt(item.quantity) || 0;
                    sumStraight += parseFloat(item.straight_paste_length) || 0;
                    sumBeveled += parseFloat(item.beveled_length) || 0;
                    sumR2535 += parseFloat(item.ban_rong_25_35) || 0;
                    sumR4059 += parseFloat(item.ban_rong_40_59) || 0;
                    sumR1739 += parseFloat(item.ban_rong_17_39) || 0;
                    sumVatMoi += parseFloat(item.vat_moi_length) || 0;
                    sumBH += parseFloat(item.beveled_handle) || 0;
                    sumCNC += parseInt(item.cnc) || 0;
                });
            });

            const minLateTotalRow = worksheet.getRow(currentRow);
            minLateTotalRow.height = 22;
            minLateTotalRow.getCell(3).value = "TỔNG CỘNG (GIA CÔNG):";
            minLateTotalRow.getCell(3).font = { name: 'Times New Roman', size: 11, bold: true };
            minLateTotalRow.getCell(3).alignment = { horizontal: 'center', vertical: 'middle' };
            minLateTotalRow.getCell(6).value = sumQty;
            minLateTotalRow.getCell(12).value = parseFloat(sumStraight.toFixed(2));
            minLateTotalRow.getCell(13).value = parseFloat(sumBeveled.toFixed(2));
            minLateTotalRow.getCell(14).value = parseFloat(sumR2535.toFixed(2));
            minLateTotalRow.getCell(15).value = parseFloat(sumR4059.toFixed(2));
            minLateTotalRow.getCell(16).value = parseFloat(sumR1739.toFixed(2));
            minLateTotalRow.getCell(19).value = parseFloat(sumVatMoi.toFixed(2));
            minLateTotalRow.getCell(20).value = parseFloat(sumBH.toFixed(2));
            minLateTotalRow.getCell(21).value = sumCNC;
            for (let c = 1; c <= maxCol; c++) {
                if ([6, 12, 13, 14, 15, 16, 19, 20, 21].includes(c)) {
                    minLateTotalRow.getCell(c).font = { name: 'Times New Roman', size: 11, bold: true };
                    minLateTotalRow.getCell(c).alignment = { horizontal: 'center', vertical: 'middle' };
                }
                minLateTotalRow.getCell(c).border = {
                    top: { style: 'thin', color: { argb: 'FF9CA3AF' } },
                    bottom: { style: 'double', color: { argb: 'FF1F2937' } }
                };
            }
            currentRow++;
        };

        const appendExtraMixedSupplySections = (excludeType) => {
            if (excludeType !== 'acrylic' && acrylicSuppliesList.length > 0) {
                ensureColMinWidths([5.375, 18.125, 38.75, 7.25, 5.75, 5.875, 10.5, 12.375, 11.75, 11.75, 13.75, 13.375, 16]);
                appendMixedBanner('PHẦN VẬT TƯ LIC (ACRYLIC)', 13);
                const r1 = currentRow, r2 = currentRow + 1;
                worksheet.getRow(r1).height = 24;
                worksheet.getRow(r2).height = 24;
                worksheet.mergeCells(r1, 1, r2, 1); worksheet.getCell(r1, 1).value = 'Stt';
                worksheet.mergeCells(r1, 2, r2, 2); worksheet.getCell(r1, 2).value = 'Mã hàng';
                worksheet.mergeCells(r1, 3, r2, 3); worksheet.getCell(r1, 3).value = 'Tên hàng hóa, dịch vụ';
                worksheet.mergeCells(r1, 4, r1, 5); worksheet.getCell(r1, 4).value = 'Kích thước (mm)';
                worksheet.getCell(r2, 4).value = 'Cao (chiều vân gỗ)';
                worksheet.getCell(r2, 5).value = 'Rộng';
                worksheet.mergeCells(r1, 6, r2, 6); worksheet.getCell(r1, 6).value = 'Số lượng';
                worksheet.mergeCells(r1, 7, r2, 7); worksheet.getCell(r1, 7).value = 'Cạnh vát';
                worksheet.mergeCells(r1, 8, r2, 8); worksheet.getCell(r1, 8).value = 'Chiều vân';
                worksheet.mergeCells(r1, 9, r2, 9); worksheet.getCell(r1, 9).value = 'Cánh (m2)';
                worksheet.mergeCells(r1, 10, r2, 10); worksheet.getCell(r1, 10).value = 'Thanh phào (m)';
                worksheet.mergeCells(r1, 11, r2, 11); worksheet.getCell(r1, 11).value = 'Đơn giá';
                worksheet.mergeCells(r1, 12, r2, 12); worksheet.getCell(r1, 12).value = 'Thành tiền';
                worksheet.mergeCells(r1, 13, r2, 13); worksheet.getCell(r1, 13).value = 'GHI CHÚ';
                for (let r = r1; r <= r2; r++) {
                    for (let c = 1; c <= 13; c++) {
                        const cell = worksheet.getCell(r, c);
                        cell.font = { name: 'Times New Roman', size: 11, bold: true };
                        cell.fill = headerFill;
                        cell.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
                        cell.border = thinBorder;
                    }
                }
                currentRow += 2;
                renderAcrylicRowsAndTotals(acrylicSuppliesList);
            }

            if (excludeType !== 'glass' && glassSuppliesList.length > 0) {
                ensureColMinWidths([5.5, 22, 16, 14, 13, 13, 10, 10, 9, 10, 11, 13, 14, 18]);
                appendMixedBanner('PHẦN VẬT TƯ KÍNH (HỆ NHÔM KÍNH)', 14);
                const r1 = currentRow, r2 = currentRow + 1;
                worksheet.getRow(r1).height = 24;
                worksheet.getRow(r2).height = 24;
                worksheet.mergeCells(r1, 1, r2, 1); worksheet.getCell(r1, 1).value = 'STT';
                worksheet.mergeCells(r1, 2, r2, 2); worksheet.getCell(r1, 2).value = 'TÊN SẢN PHẨM';
                worksheet.mergeCells(r1, 3, r2, 3); worksheet.getCell(r1, 3).value = 'MÃ SP';
                worksheet.mergeCells(r1, 4, r2, 4); worksheet.getCell(r1, 4).value = 'CHIỀU MỞ CÁNH';
                worksheet.mergeCells(r1, 5, r2, 5); worksheet.getCell(r1, 5).value = 'MÀU NHÔM';
                worksheet.mergeCells(r1, 6, r2, 6); worksheet.getCell(r1, 6).value = 'MÀU KÍNH';
                worksheet.mergeCells(r1, 7, r1, 8); worksheet.getCell(r1, 7).value = 'KÍCH THƯỚC CÁNH';
                worksheet.getCell(r2, 7).value = 'Dài (mm)';
                worksheet.getCell(r2, 8).value = 'Rộng (mm)';
                worksheet.mergeCells(r1, 9, r2, 9); worksheet.getCell(r1, 9).value = 'ĐƠN VỊ';
                worksheet.mergeCells(r1, 10, r2, 10); worksheet.getCell(r1, 10).value = 'SỐ LƯỢNG CÁNH';
                worksheet.mergeCells(r1, 11, r2, 11); worksheet.getCell(r1, 11).value = 'KHỐI LƯỢNG (m2)';
                worksheet.mergeCells(r1, 12, r2, 12); worksheet.getCell(r1, 12).value = 'ĐƠN GIÁ';
                worksheet.mergeCells(r1, 13, r2, 13); worksheet.getCell(r1, 13).value = 'THÀNH TIỀN';
                worksheet.mergeCells(r1, 14, r2, 14); worksheet.getCell(r1, 14).value = 'Ghi chú';
                for (let r = r1; r <= r2; r++) {
                    for (let c = 1; c <= 14; c++) {
                        const cell = worksheet.getCell(r, c);
                        cell.font = { name: 'Times New Roman', size: 11, bold: true };
                        cell.fill = headerFill;
                        cell.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
                        cell.border = thinBorder;
                    }
                }
                currentRow += 2;
                renderGlassRowsAndTotals(glassSuppliesList, true);
            }

            if (excludeType !== 'min_late' && minLateSuppliesList.length > 0) {
                ensureColMinWidths([6.375, 11.25, 47.375, 6.75, 13, 7.875, 11.25, 7.375, 13, 13, 13, 13, 13, 13, 13, 13, 18, 11, 11, 12, 8]);
                appendMixedBanner('PHẦN VẬT TƯ GIA CÔNG (MELAMINE / LAMINATE / FLYWOOD)', 21);
                const r1 = currentRow, r2 = currentRow + 1;
                worksheet.getRow(r1).height = 24;
                worksheet.getRow(r2).height = 24;
                worksheet.mergeCells(r1, 1, r2, 1); worksheet.getCell(r1, 1).value = 'Stt';
                worksheet.mergeCells(r1, 2, r2, 2); worksheet.getCell(r1, 2).value = 'Mã hàng';
                worksheet.mergeCells(r1, 3, r2, 3); worksheet.getCell(r1, 3).value = 'Tên hàng hóa, dịch vụ';
                worksheet.mergeCells(r1, 4, r1, 5); worksheet.getCell(r1, 4).value = 'Kích thước (mm)';
                worksheet.getCell(r2, 4).value = 'Cao (chiều vân gỗ)';
                worksheet.getCell(r2, 5).value = 'Rộng';
                worksheet.mergeCells(r1, 6, r2, 6); worksheet.getCell(r1, 6).value = 'Số lượng';
                worksheet.mergeCells(r1, 7, r2, 7); worksheet.getCell(r1, 7).value = 'Cạnh vát';
                worksheet.mergeCells(r1, 8, r1, 11); worksheet.getCell(r1, 8).value = 'Dán cạnh';
                worksheet.getCell(r2, 8).value = 'Cao';
                worksheet.getCell(r2, 9).value = 'Cao';
                worksheet.getCell(r2, 10).value = 'Rộng';
                worksheet.getCell(r2, 11).value = 'Rộng';
                worksheet.mergeCells(r1, 12, r2, 12); worksheet.getCell(r1, 12).value = 'Số mét dán thẳng';
                worksheet.mergeCells(r1, 13, r2, 13); worksheet.getCell(r1, 13).value = 'Số mét dán vát';
                worksheet.mergeCells(r1, 14, r2, 14); worksheet.getCell(r1, 14).value = 'Số mét dán bản rộng 25-35mm';
                worksheet.mergeCells(r1, 15, r2, 15); worksheet.getCell(r1, 15).value = 'Số mét dán ván chiều rộng 40-59mm';
                worksheet.mergeCells(r1, 16, r2, 16); worksheet.getCell(r1, 16).value = 'Số mét dán bản rộng 17-39mm';
                worksheet.mergeCells(r1, 17, r2, 17); worksheet.getCell(r1, 17).value = 'Ghi chú';
                worksheet.getCell(r2, 18).value = 'Chiều vân';
                worksheet.getCell(r2, 19).value = 'Vát mòi';
                worksheet.getCell(r2, 20).value = 'Tay nắm vát';
                worksheet.getCell(r2, 21).value = 'CNC';
                for (let r = r1; r <= r2; r++) {
                    for (let c = 1; c <= 21; c++) {
                        const cell = worksheet.getCell(r, c);
                        cell.font = { name: 'Times New Roman', size: 11, bold: true };
                        cell.fill = headerFill;
                        cell.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
                        cell.border = thinBorder;
                    }
                }
                currentRow += 2;
                renderMinLateRowsAndTotals(minLateSuppliesList);
            }
        };

        if (primaryExportType === 'acrylic') {
            // Column dimensions
            const colWidths = [
                { col: 'A', width: 5.375 },
                { col: 'B', width: 18.125 },
                { col: 'C', width: 38.75 },
                { col: 'D', width: 7.25 },
                { col: 'E', width: 5.75 },
                { col: 'F', width: 5.875 },
                { col: 'G', width: 10.5 },
                { col: 'H', width: 12.375 },
                { col: 'I', width: 7.5 },
                { col: 'J', width: 11 },
                { col: 'K', width: 10.75 },
                { col: 'L', width: 12.5 },
                { col: 'M', width: 20.75 }
            ];
            colWidths.forEach(w => { worksheet.getColumn(w.col).width = w.width; });

            // Metadata rows (using C:K merge)
            worksheet.getRow(5).height = 25;
            worksheet.mergeCells('C5:K5');
            const acrylicTitle = (orderData.is_nhap_kho || (orderData.order_code && /[._-]?NK$/i.test(orderData.order_code)))
                ? 'PHIẾU NHẬP KHO'
                : 'BÁO GIÁ KIÊM ĐƠN ĐẶT HÀNG';
            setCell(5, 3, acrylicTitle, true, 'center', 16);

            worksheet.getRow(6).height = 18;
            worksheet.mergeCells('C6:K6');
            setCell(6, 3, dateStr, false, 'center', 11, true);
            setCell(6, 12, 'Ngày giờ chốt đơn:', true, 'right', 10);
            worksheet.getCell('M6').value = chotDonStr;
            worksheet.getCell('M6').font = { name: 'Times New Roman', size: 10 };

            worksheet.getRow(7).height = 18;
            worksheet.mergeCells('C7:K7');
            setCell(7, 3, `Số phiếu: ${orderData.order_code}`, true, 'center', 11);
            setCell(7, 12, 'Số ngày phải giao từ lúc chốt đơn:', true, 'right', 10);
            worksheet.getCell('M7').value = parseInt(orderData.delivery_days);
            worksheet.getCell('M7').font = { name: 'Times New Roman', size: 10 };

            worksheet.getRow(8).height = 18;
            worksheet.mergeCells('C8:J8');
            setCell(8, 3, `Khách hàng: ${orderData.customer_name || ''}`, true, 'left', 11);
            setCell(8, 12, 'Ngày giờ phải giao hàng:', true, 'right', 10);
            worksheet.getCell('M8').value = deadlineStr;
            worksheet.getCell('M8').font = { name: 'Times New Roman', size: 10 };

            worksheet.getRow(9).height = 18;
            worksheet.mergeCells('C9:J9');
            setCell(9, 3, `Địa chỉ: ${orderData.address || ''}`, false, 'left', 10);
            setCell(9, 12, 'Điện thoại:', true, 'right', 10);
            worksheet.getCell('M9').value = orderData.phone || '—';
            worksheet.getCell('M9').font = { name: 'Times New Roman', size: 10, bold: true };
            worksheet.getCell('M9').alignment = { horizontal: 'left', vertical: 'middle' };

            worksheet.getRow(10).height = 18;
            worksheet.mergeCells('C10:M10');
            setCell(10, 3, `Chính sách KH: ${orderData.customer_policy || ''}`, false, 'left', 10);

            worksheet.getRow(11).height = 20;
            worksheet.mergeCells('C11:M11');
            setCell(11, 3, 'Công ty TNHH Gỗ GERVIN xin cảm ơn quý khách hàng đã tin dùng sản phẩm của chúng tôi và xin được báo giá như sau:', false, 'left', 10, true);

            // Double Row Headers (Row 12 & 13)
            worksheet.getRow(12).height = 24;
            worksheet.getRow(13).height = 24;

            const headersDef = [
                { range: 'A12:A13', val: 'Stt', col: 1 },
                { range: 'B12:B13', val: 'Mã hàng', col: 2 },
                { range: 'C12:C13', val: 'Tên hàng hóa, dịch vụ', col: 3 },
                { range: 'D12:E12', val: ' Kích thước (mm) ', col: 4 },
                { range: 'F12:F13', val: 'Số lượng', col: 6 },
                { range: 'G12:G13', val: 'Cạnh vát', col: 7 },
                { range: 'H12:H13', val: 'Chiều vân', col: 8 },
                { range: 'I12:I13', val: 'Cánh (m2)', col: 9 },
                { range: 'J12:J13', val: 'Thanh phào (m)', col: 10 },
                { range: 'K12:K13', val: 'Đơn giá', col: 11 },
                { range: 'L12:L13', val: 'Thành tiền', col: 12 },
                { range: 'M12:M13', val: 'GHI CHÚ', col: 13 }
            ];

            headersDef.forEach(h => {
                if (h.range.includes(':')) worksheet.mergeCells(h.range);
                const cell = worksheet.getCell(h.range.split(':')[0]);
                cell.value = h.val;
            });

            worksheet.getCell('D13').value = 'Cao (chiều vân gỗ) ';
            worksheet.getCell('E13').value = 'Rộng\n\n';

            // Style headers
            for (let r = 12; r <= 13; r++) {
                for (let c = 1; c <= 13; c++) {
                    const cell = worksheet.getCell(r, c);
                    cell.font = { name: 'Times New Roman', size: 11, bold: true };
                    cell.fill = headerFill;
                    cell.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
                    cell.border = thinBorder;
                }
            }

            currentRow = 14;

            // Loop supplies — supply header row shows supply_name only (no roman numeral in col 1)
            acrylicSuppliesList.forEach((supply, supplyIdx) => {
                const supplyRow = worksheet.getRow(currentRow);
                supplyRow.height = 22;
                supplyRow.getCell(1).value = '';
                supplyRow.getCell(3).value = supply.supply_name;
                let sumQty = 0;
                let sumArea = 0;
                let sumMolding = 0;
                let sumPrice = 0;
                supply.items.forEach(item => {
                    const isLabor = isLaborItem(item);
                    if (!isLabor) {
                        sumQty += parseFloat(item.quantity) || 0;
                        sumArea += parseFloat(item.wing_area) || 0;
                    }
                    sumMolding += parseFloat(item.molding_length) || 0;
                    sumPrice += parseFloat(item.total_price) || 0;
                });

                const sQtyVal = parseFloat(sumQty.toFixed(2));
                supplyRow.getCell(6).value = sQtyVal;
                supplyRow.getCell(6).numFmt = Number.isInteger(sQtyVal) ? '#,##0' : '#,##0.00';
                supplyRow.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };

                supplyRow.getCell(9).value = sumArea > 0 ? parseFloat(sumArea.toFixed(2)) : '—';
                supplyRow.getCell(9).alignment = { horizontal: 'center', vertical: 'middle' };

                supplyRow.getCell(10).value = sumMolding > 0 ? parseFloat(sumMolding.toFixed(2)) : '—';
                supplyRow.getCell(10).alignment = { horizontal: 'center', vertical: 'middle' };

                supplyRow.getCell(12).value = Math.round(sumPrice / 1000) * 1000;
                supplyRow.getCell(12).numFmt = '#,##0';
                supplyRow.getCell(12).alignment = { horizontal: 'center', vertical: 'middle' };

                for (let c = 1; c <= 13; c++) {
                    const cell = supplyRow.getCell(c);
                    cell.font = { name: 'Times New Roman', size: 11, bold: true };
                    cell.border = thinBorder;
                }
                currentRow++;

                // Loop items
                supply.items.forEach((item, itemIdx) => {
                    const itemRow = worksheet.getRow(currentRow);
                    itemRow.height = 20;

                    const isLabor = isLaborItem(item);

                    itemRow.getCell(1).value = itemIdx + 1;
                    itemRow.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };

                    itemRow.getCell(2).value = item.product_code || '';
                    itemRow.getCell(2).alignment = { horizontal: 'center', vertical: 'middle' };

                    itemRow.getCell(3).value = item.product_name || '';
                    itemRow.getCell(3).alignment = { horizontal: 'center', vertical: 'middle' };

                    const hVal = parseFloat(item.height) || 0;
                    itemRow.getCell(4).value = hVal > 0 ? parseFloat(hVal.toFixed(2)) : '—';
                    itemRow.getCell(4).alignment = { horizontal: 'center', vertical: 'middle' };

                    const wVal = parseFloat(item.width) || 0;
                    itemRow.getCell(5).value = wVal > 0 ? parseFloat(wVal.toFixed(2)) : '—';
                    itemRow.getCell(5).alignment = { horizontal: 'center', vertical: 'middle' };

                    const iQtyVal = parseFloat((parseFloat(item.quantity) || 1).toFixed(2));
                    itemRow.getCell(6).value = iQtyVal;
                    itemRow.getCell(6).numFmt = Number.isInteger(iQtyVal) ? '#,##0' : '#,##0.00';
                    itemRow.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };

                    let edgeBevel = item.edge_bevel || 'Vát 0';
                    itemRow.getCell(7).value = (edgeBevel === 'Vát 0' || edgeBevel === '0') ? '—' : edgeBevel;
                    itemRow.getCell(7).alignment = { horizontal: 'center', vertical: 'middle' };

                    itemRow.getCell(8).value = isLabor ? '—' : formatGrainText(item.grain_direction);
                    itemRow.getCell(8).alignment = { horizontal: 'center', vertical: 'middle' };

                    const wAreaVal = parseFloat(item.wing_area) || 0;
                    itemRow.getCell(9).value = wAreaVal > 0 ? parseFloat(wAreaVal.toFixed(2)) : '—';
                    itemRow.getCell(9).alignment = { horizontal: 'center', vertical: 'middle' };

                    const moldVal = parseFloat(item.molding_length) || 0;
                    itemRow.getCell(10).value = moldVal > 0 ? parseFloat(moldVal.toFixed(2)) : '—';
                    itemRow.getCell(10).alignment = { horizontal: 'center', vertical: 'middle' };

                    itemRow.getCell(11).value = parseFloat(item.unit_price) || 0;
                    itemRow.getCell(11).numFmt = '#,##0';
                    itemRow.getCell(11).alignment = { horizontal: 'center', vertical: 'middle' };

                    itemRow.getCell(12).value = parseFloat(item.total_price) || 0;
                    itemRow.getCell(12).numFmt = '#,##0';
                    itemRow.getCell(12).alignment = { horizontal: 'center', vertical: 'middle' };

                    itemRow.getCell(13).value = getItemNoteText(item);
                    itemRow.getCell(13).alignment = { horizontal: 'center', vertical: 'middle' };

                    for (let c = 1; c <= 13; c++) {
                        const cell = itemRow.getCell(c);
                        cell.font = { name: 'Times New Roman', size: 11 };
                        cell.border = thinBorder;
                    }
                    currentRow++;
                });
            });

            // Calculate acrylic totals (loại bỏ công giả dày khỏi số lượng và tổng diện tích m2, giống như xem trước đơn)
            let totalQtyAcrylic = 0;
            let totalAreaAcrylic = 0;
            let totalMoldingAcrylic = 0;
            let totalPriceAcrylic = 0;
            acrylicSuppliesList.forEach(supply => {
                supply.items.forEach(item => {
                    const isLabor = isLaborItem(item);
                    if (!isLabor) {
                        totalQtyAcrylic += parseFloat(item.quantity) || 0;
                        totalAreaAcrylic += parseFloat(item.wing_area) || 0;
                    }
                    totalMoldingAcrylic += parseFloat(item.molding_length) || 0;
                    totalPriceAcrylic += parseFloat(item.total_price) || 0;
                });
            });
            totalPriceAcrylic = Math.round(totalPriceAcrylic / 1000) * 1000;

            // Supplies Total Row
            const suppliesTotalRow = worksheet.getRow(currentRow);
            suppliesTotalRow.height = 22;

            suppliesTotalRow.getCell(3).value = "TỔNG CỘNG";
            suppliesTotalRow.getCell(3).font = { name: 'Times New Roman', size: 11, bold: true };
            suppliesTotalRow.getCell(3).alignment = { horizontal: 'center', vertical: 'middle' };

            const tQtyVal = parseFloat(totalQtyAcrylic.toFixed(2));
            suppliesTotalRow.getCell(6).value = tQtyVal;
            suppliesTotalRow.getCell(6).numFmt = Number.isInteger(tQtyVal) ? '#,##0' : '#,##0.00';
            suppliesTotalRow.getCell(6).font = { name: 'Times New Roman', size: 11, bold: true };
            suppliesTotalRow.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };

            suppliesTotalRow.getCell(9).value = totalAreaAcrylic > 0 ? parseFloat(totalAreaAcrylic.toFixed(2)) : '—';
            suppliesTotalRow.getCell(9).font = { name: 'Times New Roman', size: 11, bold: true };
            suppliesTotalRow.getCell(9).alignment = { horizontal: 'center', vertical: 'middle' };

            suppliesTotalRow.getCell(10).value = totalMoldingAcrylic > 0 ? parseFloat(totalMoldingAcrylic.toFixed(2)) : '—';
            suppliesTotalRow.getCell(10).font = { name: 'Times New Roman', size: 11, bold: true };
            suppliesTotalRow.getCell(10).alignment = { horizontal: 'center', vertical: 'middle' };

            suppliesTotalRow.getCell(12).value = Math.round(totalPriceAcrylic / 1000) * 1000;
            suppliesTotalRow.getCell(12).font = { name: 'Times New Roman', size: 11, bold: true };
            suppliesTotalRow.getCell(12).numFmt = '#,##0';
            suppliesTotalRow.getCell(12).alignment = { horizontal: 'center', vertical: 'middle' };

            for (let c = 1; c <= 13; c++) {
                suppliesTotalRow.getCell(c).border = thinBorder;
            }
            currentRow++;

            appendExtraMixedSupplySections('acrylic');

            // Payment Details Block
            if (orderData.payment_details && orderData.payment_details.length > 0) {
                worksheet.getRow(currentRow).height = 12;
                currentRow++;

                const payHeaderRow = worksheet.getRow(currentRow);
                payHeaderRow.height = 24;

                payHeaderRow.getCell(1).value = '';
                payHeaderRow.getCell(3).value = 'Tính giá bán sản phẩm, dịch vụ:';
                payHeaderRow.getCell(8).value = 'Đơn vị';
                payHeaderRow.getCell(6).value = 'Số lượng';
                payHeaderRow.getCell(11).value = 'Đơn giá';
                payHeaderRow.getCell(12).value = 'THÀNH TIỀN';

                const payHeaderFill = {
                    type: 'pattern',
                    pattern: 'solid',
                    fgColor: { argb: 'FF366092' }
                };
                const pCols = [1, 3, 6, 8, 11, 12];
                pCols.forEach(c => {
                    const cell = payHeaderRow.getCell(c);
                    cell.font = { name: 'Times New Roman', size: 11, bold: true, color: { argb: 'FFFFFFFF' } };
                    cell.fill = payHeaderFill;
                    cell.alignment = { horizontal: 'center', vertical: 'middle' };
                });

                for (let c = 1; c <= 13; c++) {
                    const cell = payHeaderRow.getCell(c);
                    cell.border = thinBorder;
                    if (!pCols.includes(c)) {
                        cell.fill = payHeaderFill;
                    }
                }
                currentRow++;

                orderData.payment_details.forEach((detail, detailIdx) => {
                    const row = worksheet.getRow(currentRow);
                    row.height = 20;

                    row.getCell(1).value = detailIdx + 1;
                    row.getCell(3).value = detail.name;
                    row.getCell(8).value = detail.unit || 'tấm';

                    const qtyVal = parseFloat((parseFloat(detail.quantity) || 0).toFixed(2));
                    row.getCell(6).value = qtyVal;
                    row.getCell(6).numFmt = Number.isInteger(qtyVal) ? '#,##0' : '#,##0.00';
                    row.getCell(11).value = parseFloat((parseFloat(detail.price) || 0).toFixed(2));
                    row.getCell(11).numFmt = '#,##0';
                    row.getCell(12).value = parseFloat((parseFloat(detail.total) || 0).toFixed(2));
                    row.getCell(12).numFmt = '#,##0';
                    row.getCell(12).font = { name: 'Times New Roman', size: 11, bold: true };

                    row.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
                    row.getCell(3).alignment = { horizontal: 'left', vertical: 'middle' };
                    row.getCell(8).alignment = { horizontal: 'center', vertical: 'middle' };
                    row.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };
                    row.getCell(11).alignment = { horizontal: 'center', vertical: 'middle' };
                    row.getCell(12).alignment = { horizontal: 'center', vertical: 'middle' };

                    for (let c = 1; c <= 13; c++) {
                        const cell = row.getCell(c);
                        if (c !== 12) cell.font = { name: 'Times New Roman', size: 11 };
                        cell.border = thinBorder;
                    }
                    currentRow++;
                });
            }

            // Grand total row
            const totalRow = worksheet.getRow(currentRow);
            totalRow.height = 22;

            totalRow.getCell(11).value = "TỔNG TIỀN HÀNG:";
            totalRow.getCell(11).font = { name: 'Times New Roman', size: 11, bold: true };
            totalRow.getCell(11).alignment = { horizontal: 'center', vertical: 'middle' };

            const subTotalAcrylic = parseFloat(orderData.total_amount) + parseFloat(orderData.discount_amount || 0) - parseFloat(orderData.vat_amount || 0) + parseFloat(orderData.additional_discount_amount || 0);
            totalRow.getCell(12).value = Math.round(subTotalAcrylic / 1000) * 1000;
            totalRow.getCell(12).font = { name: 'Times New Roman', size: 11, bold: true };
            totalRow.getCell(12).numFmt = '#,##0';
            totalRow.getCell(12).alignment = { horizontal: 'center', vertical: 'middle' };

            for (let c = 1; c <= 13; c++) {
                totalRow.getCell(c).border = {
                    top: { style: 'thin', color: { argb: 'FF9CA3AF' } },
                    bottom: { style: 'thin', color: { argb: 'FF9CA3AF' } }
                };
            }
            currentRow++;

            // Discount
            const discountRow = worksheet.getRow(currentRow);
            discountRow.height = 22;
            discountRow.getCell(11).value = `Chiết khấu (${parseFloat(orderData.discount_percent || 0)}%):`;
            discountRow.getCell(11).font = { name: 'Times New Roman', size: 11, bold: true };
            discountRow.getCell(11).alignment = { horizontal: 'center', vertical: 'middle' };

            discountRow.getCell(12).value = -Math.round(parseFloat(orderData.discount_amount || 0) / 1000) * 1000;
            discountRow.getCell(12).font = { name: 'Times New Roman', size: 11, bold: true, color: { argb: 'FFDC2626' } };
            discountRow.getCell(12).numFmt = '#,##0';
            discountRow.getCell(12).alignment = { horizontal: 'center', vertical: 'middle' };

            for (let c = 1; c <= 13; c++) {
                discountRow.getCell(c).border = {
                    top: { style: 'thin', color: { argb: 'FF9CA3AF' } },
                    bottom: { style: 'thin', color: { argb: 'FF9CA3AF' } }
                };
            }
            currentRow++;

            // VAT
            const vatRow = worksheet.getRow(currentRow);
            vatRow.height = 22;
            vatRow.getCell(11).value = `VAT (${parseFloat(orderData.vat_percent || 0)}%):`;
            vatRow.getCell(11).font = { name: 'Times New Roman', size: 11, bold: true };
            vatRow.getCell(11).alignment = { horizontal: 'center', vertical: 'middle' };

            vatRow.getCell(12).value = Math.round(parseFloat(orderData.vat_amount || 0) / 1000) * 1000;
            vatRow.getCell(12).font = { name: 'Times New Roman', size: 11, bold: true };
            vatRow.getCell(12).numFmt = '#,##0';
            vatRow.getCell(12).alignment = { horizontal: 'center', vertical: 'middle' };

            for (let c = 1; c <= 13; c++) {
                vatRow.getCell(c).border = {
                    top: { style: 'thin', color: { argb: 'FF9CA3AF' } },
                    bottom: { style: 'thin', color: { argb: 'FF9CA3AF' } }
                };
            }
            currentRow++;

            // Additional Discount
            if (parseFloat(orderData.additional_discount_percent || 0) > 0 || parseFloat(orderData.additional_discount_amount || 0) > 0) {
                const addDiscountRow = worksheet.getRow(currentRow);
                addDiscountRow.height = 22;
                addDiscountRow.getCell(11).value = `Chiết khấu thêm (${parseFloat(orderData.additional_discount_percent || 0)}%):`;
                addDiscountRow.getCell(11).font = { name: 'Times New Roman', size: 11, bold: true };
                addDiscountRow.getCell(11).alignment = { horizontal: 'center', vertical: 'middle' };

                addDiscountRow.getCell(12).value = -Math.round(parseFloat(orderData.additional_discount_amount || 0) / 1000) * 1000;
                addDiscountRow.getCell(12).font = { name: 'Times New Roman', size: 11, bold: true, color: { argb: 'FFDC2626' } };
                addDiscountRow.getCell(12).numFmt = '#,##0';
                addDiscountRow.getCell(12).alignment = { horizontal: 'center', vertical: 'middle' };

                for (let c = 1; c <= 13; c++) {
                    addDiscountRow.getCell(c).border = {
                        top: { style: 'thin', color: { argb: 'FF9CA3AF' } },
                        bottom: { style: 'thin', color: { argb: 'FF9CA3AF' } }
                    };
                }
                currentRow++;
            }

            // TỔNG THANH TOÁN
            const finalTotalRow = worksheet.getRow(currentRow);
            finalTotalRow.height = 22;
            finalTotalRow.getCell(11).value = "TỔNG THANH TOÁN:";
            finalTotalRow.getCell(11).font = { name: 'Times New Roman', size: 11, bold: true };
            finalTotalRow.getCell(11).alignment = { horizontal: 'center', vertical: 'middle' };

            finalTotalRow.getCell(12).value = Math.round(parseFloat(orderData.total_amount) / 1000) * 1000;
            finalTotalRow.getCell(12).font = { name: 'Times New Roman', size: 11, bold: true, color: { argb: 'FFDC2626' } };
            finalTotalRow.getCell(12).numFmt = '#,##0';
            finalTotalRow.getCell(12).alignment = { horizontal: 'center', vertical: 'middle' };

            for (let c = 1; c <= 13; c++) {
                finalTotalRow.getCell(c).border = {
                    top: { style: 'thin', color: { argb: 'FF9CA3AF' } },
                    bottom: orderData.customer_debt_info ? { style: 'thin', color: { argb: 'FF9CA3AF' } } : { style: 'double', color: { argb: 'FF1F2937' } }
                };
            }
            currentRow++;

            currentRow = appendDebtSummary(currentRow, 13, 11, 12, null);

            // ─── Sheet 2: BAZIS-PM (only for acrylic orders) ───
            const ws2 = workbook.addWorksheet('BAZIS-PM');

            // Column widths for BAZIS-PM
            const bazisColWidths = [
                { col: 'A', width: 8 },   // Cắt
                { col: 'B', width: 12 },  // Đơn hàng
                { col: 'C', width: 30 },  // Sản phẩm
                { col: 'D', width: 18 },  // STT
                { col: 'E', width: 30 },  // Tên
                { col: 'F', width: 50 },  // Vật liệu
                { col: 'G', width: 10 },  // Dài
                { col: 'H', width: 10 },  // Rộng
                { col: 'I', width: 8 },   // Dày
                { col: 'J', width: 12 },  // Chiều vân
                { col: 'K', width: 10 },  // Số lượng
                { col: 'L', width: 14 },  // Kí hiệu nẹp L1
                { col: 'M', width: 14 },  // Kí hiệu nẹp L2
                { col: 'N', width: 14 },  // Kí hiệu nẹp W1
                { col: 'O', width: 14 },  // Kí hiệu nẹp W2
                { col: 'P', width: 12 },  // Dày nẹp L1
                { col: 'Q', width: 12 },  // Dày nẹp L2
                { col: 'R', width: 12 },  // Dày nẹp W1
                { col: 'S', width: 12 },  // Dày nẹp W2
                { col: 'T', width: 15 },  // Ghi chú
                { col: 'U', width: 18 },  // Bao trong-Dịch trái
                { col: 'V', width: 18 },  // Bao trong-Dịch phải
                { col: 'W', width: 18 },  // Bao trong-Dịch trên
                { col: 'X', width: 18 },  // Bao trong-Dịch dưới
                { col: 'Y', width: 16 },  // Xoi-Dịch trái-1
                { col: 'Z', width: 16 },  // Xoi-Dịch phải-1
                { col: 'AA', width: 16 }, // Xoi-Dịch trên-1
                { col: 'AB', width: 16 }, // Xoi-Dịch dưới-1
                { col: 'AC', width: 12 }, // Xoi-Rộng-1
                { col: 'AD', width: 12 }, // Xoi-Sâu-1
            ];
            bazisColWidths.forEach(w => { ws2.getColumn(w.col).width = w.width; });

            // Row 1: Vietnamese headers
            const viHeaders = [
                'Cắt', 'Đơn hàng', 'Sản phẩm', 'STT', 'Tên', 'Vật liệu',
                'Dài', 'Rộng', 'Dày', 'Chiều vân', 'Số lượng',
                'Kí hiệu nẹp L1', 'Kí hiệu nẹp L2', 'Kí hiệu nẹp W1', 'Kí hiệu nẹp W2',
                'Dày nẹp L1', 'Dày nẹp L2', 'Dày nẹp W1', 'Dày nẹp W2',
                'Ghi chú',
                'Bao trong-Dịch trái', 'Bao trong-Dịch phải', 'Bao trong-Dịch trên', 'Bao trong-Dịch dưới',
                'Xoi-Dịch trái-1', 'Xoi-Dịch phải-1', 'Xoi-Dịch trên-1', 'Xoi-Dịch dưới-1',
                'Xoi-Rộng-1', 'Xoi-Sâu-1'
            ];
            const viRow = ws2.getRow(1);
            viHeaders.forEach((h, i) => {
                const cell = viRow.getCell(i + 1);
                cell.value = h;
                cell.font = { name: 'Times New Roman', size: 11, bold: true };
                cell.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
                cell.fill = headerFill;
                cell.border = thinBorder;
            });
            viRow.height = 20;

            // Row 2: English headers
            const enHeaders = [
                'Cutting', 'Order', 'Product Name', 'Order Number', 'Detail Name', 'Material',
                'Height', 'Width', 'Thickness', 'Texture Orientation', 'Quantity',
                'Edge Banding L1', 'Edge Banding L2', 'Edge Banding W1', 'Edge Banding W2',
                'L1 Thickness', 'L2 Thickness', 'W1 Thickness', 'W2 Thickness',
                'Note',
                'Internal Cutting Left Offset', 'Internal Cutting Right Offset',
                'Internal Cutting Top Offset', 'Internal Cutting Bottom Offset',
                'Milling Left Offset 1', 'Milling Right Offset 1',
                'Milling Top Offset 1', 'Milling Bottom Offset 1',
                'Milling Width 1', 'Milling Depth 1'
            ];
            const enRow = ws2.getRow(2);
            enHeaders.forEach((h, i) => {
                const cell = enRow.getCell(i + 1);
                cell.value = h;
                cell.font = { name: 'Times New Roman', size: 11, bold: true };
                cell.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
                cell.fill = headerFill;
                cell.border = thinBorder;
            });
            enRow.height = 20;

            // Data rows: one row per item across all acrylic supplies
            let bazisRow = 3;
            const customerLabel = `${orderData.order_code} - ${orderData.customer_name || ''}`;

            acrylicSuppliesList.forEach(supply => {
                supply.items.forEach(item => {
                    if (isLaborItem(item)) return; // Bỏ qua công giả dày, không tính vào xả tem cắt CNC
                    const row = ws2.getRow(bazisRow);

                    // Determine edge banding symbols from edge_bevel (e.g. 'Vát 0' or 'Vát 2')
                    // Convention: 'T' = straight edge (thẳng), 'V' = beveled (vát)
                    const isBeveled = item.edge_bevel && item.edge_bevel !== 'Vát 0';
                    const edgeL1 = 'T';
                    const edgeL2 = isBeveled ? 'V' : 'T';
                    const edgeW1 = 'T';
                    const edgeW2 = isBeveled ? 'V' : 'T';

                    row.getCell(1).value = 'V';                              // Cắt
                    row.getCell(2).value = 'ACRILYC';                        // Đơn hàng
                    row.getCell(3).value = customerLabel;                    // Sản phẩm (tên KH)
                    row.getCell(4).value = item.product_code || '';          // STT / mã SP
                    row.getCell(5).value = getItemNoteText(item) || '.'; // Tên chi tiết (Detail Name) - Lấy từ Ghi chú hoặc CNC (trống thì điền '.')
                    row.getCell(6).value = getMaterialName(supply);          // Vật liệu: [Mã màu không hậu tố] [Tên vật liệu]
                    row.getCell(7).value = parseFloat((parseFloat(item.height) || 0).toFixed(2));    // Dài
                    row.getCell(8).value = parseFloat((parseFloat(item.width) || 0).toFixed(2));     // Rộng
                    row.getCell(9).value = (item.thickness && !isNaN(parseFloat(item.thickness))) ? parseFloat(parseFloat(item.thickness).toFixed(2)) : 19; // Dày
                    row.getCell(10).value = (function() {
                        const gd = String(item.grain_direction ?? '').trim();
                        if (gd === '' || gd === '0' || gd === '0.00' || gd === 'Không vân') return 0;
                        return 2;
                    })(); // Chiều vân (Bazis: 0 = không vân, 2 = vân dọc)
                    row.getCell(11).value = parseInt(item.quantity) || 1;    // Số lượng
                    row.getCell(12).value = edgeL1;                           // Kí hiệu nẹp L1
                    row.getCell(13).value = edgeL2;                           // Kí hiệu nẹp L2
                    row.getCell(14).value = edgeW1;                           // Kí hiệu nẹp W1
                    row.getCell(15).value = edgeW2;                           // Kí hiệu nẹp W2
                    row.getCell(16).value = 0.00001;                          // Dày nẹp L1
                    row.getCell(17).value = 0.00001;                          // Dày nẹp L2
                    row.getCell(18).value = 0.00001;                          // Dày nẹp W1
                    row.getCell(19).value = 0.00001;                          // Dày nẹp W2
                    let bazisBevel = item.edge_bevel || 'Vát 0';
                    row.getCell(20).value = (bazisBevel === 'Vát 0' || bazisBevel === '0') ? '—' : bazisBevel;      // Ghi chú

                    // Columns U-AD (Bao trong / Xoi): empty by default
                    for (let c = 21; c <= 30; c++) {
                        row.getCell(c).value = null;
                    }

                    // Style: all cells centered, Times New Roman 11
                    for (let c = 1; c <= 30; c++) {
                        const cell = row.getCell(c);
                        cell.font = { name: 'Times New Roman', size: 11 };
                        cell.alignment = { horizontal: 'center', vertical: 'middle' };
                    }
                    // Name column left-aligned for readability
                    row.getCell(5).alignment = { horizontal: 'left', vertical: 'middle' };
                    row.getCell(6).alignment = { horizontal: 'left', vertical: 'middle' };

                    row.height = 18;
                    bazisRow++;
                });
            });

        } else if (primaryExportType === 'glass') {
            // Column dimensions
            const colWidths = [
                { col: 'A', width: 6.5 },
                { col: 'B', width: 46.66 },
                { col: 'C', width: 10.83 },
                { col: 'D', width: 18.33 },
                { col: 'E', width: 10.66 },
                { col: 'F', width: 12.33 },
                { col: 'G', width: 13.0 },
                { col: 'H', width: 13.0 },
                { col: 'I', width: 8.83 },
                { col: 'J', width: 10.16 },
                { col: 'K', width: 11.33 },
                { col: 'L', width: 21.0 },
                { col: 'M', width: 24.66 },
                { col: 'N', width: 23.33 },
                { col: 'O', width: 35 }
            ];
            colWidths.forEach(w => { worksheet.getColumn(w.col).width = w.width; });

            // Note in O5 (after logo/header block rows 1-4)
            setCell(5, 15, 'KT m2/cánh nhỏ hơn 0.35m2 thì tính = 0.35m2', false, 'right', 10, true);

            // Metadata rows — shifted down by 4 to accommodate header rows 1-4
            worksheet.getRow(6).height = 25;
            worksheet.mergeCells('C6:L6');
            setCell(6, 3, 'BÁO GIÁ CÁNH KÍNH', true, 'center', 16);

            worksheet.getRow(7).height = 18;
            worksheet.mergeCells('C7:L7');
            setCell(7, 3, dateStr, false, 'center', 11, true);
            setCell(7, 13, 'Ngày giờ chốt đơn:', true, 'right', 10);
            worksheet.getCell('N7').value = chotDonStr;
            worksheet.getCell('N7').font = { name: 'Times New Roman', size: 10 };

            worksheet.getRow(8).height = 18;
            worksheet.mergeCells('C8:L8');
            setCell(8, 3, `Số phiếu: ${orderData.order_code}`, true, 'center', 11);
            setCell(8, 13, 'Số ngày phải giao từ lúc chốt đơn:', true, 'right', 10);
            worksheet.getCell('N8').value = parseInt(orderData.delivery_days);
            worksheet.getCell('N8').font = { name: 'Times New Roman', size: 10 };

            worksheet.getRow(9).height = 18;
            worksheet.mergeCells('B9:J9');
            setCell(9, 2, `Khách hàng: ${orderData.customer_name || ''}`, true, 'left', 11);
            setCell(9, 13, 'Ngày giờ phải giao hàng:', true, 'right', 10);
            worksheet.getCell('N9').value = deadlineStr;
            worksheet.getCell('N9').font = { name: 'Times New Roman', size: 10 };

            worksheet.getRow(10).height = 18;
            worksheet.mergeCells('B10:I10');
            setCell(10, 2, `Địa chỉ: ${orderData.address || ''}`, false, 'left', 10);
            setCell(10, 13, 'Điện thoại:', true, 'right', 10);
            worksheet.getCell('N10').value = orderData.phone || '—';
            worksheet.getCell('N10').font = { name: 'Times New Roman', size: 10, bold: true };
            worksheet.getCell('N10').alignment = { horizontal: 'left', vertical: 'middle' };

            worksheet.getRow(11).height = 20;
            worksheet.mergeCells('A11:N11');
            setCell(11, 1, 'Lời đầu tiên, xin trân trọng cảm ơn quý khách hàng đã quan tâm đến sản phẩm cánh kính của công ty chúng tôi. GERVIN xin gửi tới Quý Khách hàng bảng báo giá chi tiết như sau:', false, 'left', 10, true);

            // Double Row Headers (Row 12 & 13)
            worksheet.getRow(12).height = 24;
            worksheet.getRow(13).height = 24;

            const headersDef = [
                { range: 'A12:A13', val: 'STT' },
                { range: 'B12:B13', val: 'TÊN SẢN PHẨM' },
                { range: 'C12:C13', val: 'MÃ SP' },
                { range: 'D12:D13', val: 'CHIỀU MỞ CÁNH' },
                { range: 'E12:E13', val: 'MÀU NHÔM' },
                { range: 'F12:F13', val: 'MÀU KÍNH' },
                { range: 'G12:H12', val: 'KÍCH THƯỚC CÁNH' },
                { range: 'I12:I13', val: 'ĐƠN VỊ' },
                { range: 'J12:J13', val: 'SỐ LƯỢNG CÁNH' },
                { range: 'K12:K13', val: 'KHỐI LƯỢNG (m2)' },
                { range: 'L12:L13', val: 'ĐƠN GIÁ' },
                { range: 'M12:M13', val: 'THÀNH TIỀN' },
                { range: 'N12:N13', val: 'Ghi chú' }
            ];

            headersDef.forEach(h => {
                if (h.range.includes(':')) worksheet.mergeCells(h.range);
                const cell = worksheet.getCell(h.range.split(':')[0]);
                cell.value = h.val;
            });

            worksheet.getCell('G13').value = 'Dài (mm)';
            worksheet.getCell('H13').value = 'Rộng (mm)';

            // Style headers
            for (let r = 12; r <= 13; r++) {
                for (let c = 1; c <= 14; c++) {
                    const cell = worksheet.getCell(r, c);
                    cell.font = { name: 'Times New Roman', size: 11, bold: true };
                    cell.fill = headerFill;
                    cell.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
                    cell.border = thinBorder;
                }
            }

            currentRow = 14;
            worksheet.getRow(currentRow).height = 20;
            worksheet.mergeCells(`A${currentRow}:E${currentRow}`);
            setCell(currentRow, 1, 'GIÁ CÁNH KÍNH, KHUNG NHÔM HOÀN THIỆN:', true, 'left', 11);
            for (let c = 1; c <= 14; c++) {
                worksheet.getCell(currentRow, c).border = thinBorder;
            }
            currentRow++;

            // Loop supplies — no roman numeral in col 1
            glassSuppliesList.forEach((supply, supplyIdx) => {
                const supplyRow = worksheet.getRow(currentRow);
                supplyRow.height = 22;
                supplyRow.getCell(1).value = '';
                supplyRow.getCell(2).value = supply.supply_name;
                let sumQty = 0;
                let sumArea = 0;
                let sumPrice = 0;
                supply.items.forEach(item => {
                    const isLabor = isLaborItem(item);
                    if (!isLabor) {
                        sumQty += parseInt(item.wing_quantity) || 0;
                        sumArea += parseFloat(item.area_m2) || 0;
                    }
                    sumPrice += parseFloat(item.total_price) || 0;
                });

                supplyRow.getCell(10).value = sumQty;
                supplyRow.getCell(10).alignment = { horizontal: 'center', vertical: 'middle' };

                supplyRow.getCell(11).value = sumArea > 0 ? parseFloat(sumArea.toFixed(2)) : '—';
                supplyRow.getCell(11).alignment = { horizontal: 'center', vertical: 'middle' };

                supplyRow.getCell(13).value = Math.round(sumPrice / 1000) * 1000;
                supplyRow.getCell(13).numFmt = '#,##0';
                supplyRow.getCell(13).alignment = { horizontal: 'center', vertical: 'middle' };

                for (let c = 1; c <= 14; c++) {
                    const cell = supplyRow.getCell(c);
                    cell.font = { name: 'Times New Roman', size: 11, bold: true };
                    cell.border = thinBorder;
                }
                currentRow++;

                // Loop items
                supply.items.forEach((item, itemIdx) => {
                    const itemRow = worksheet.getRow(currentRow);
                    itemRow.height = 20;

                    itemRow.getCell(1).value = itemIdx + 1;
                    itemRow.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };

                    itemRow.getCell(2).value = item.product_name || '';
                    itemRow.getCell(2).alignment = { horizontal: 'center', vertical: 'middle' };

                    itemRow.getCell(3).value = item.product_code || '';
                    itemRow.getCell(3).alignment = { horizontal: 'center', vertical: 'middle' };

                    itemRow.getCell(4).value = item.wing_opening_direction || '—';
                    itemRow.getCell(4).alignment = { horizontal: 'center', vertical: 'middle' };

                    itemRow.getCell(5).value = item.aluminum_color || '—';
                    itemRow.getCell(5).alignment = { horizontal: 'center', vertical: 'middle' };

                    itemRow.getCell(6).value = item.glass_color || '—';
                    itemRow.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };

                    let heightVal = parseFloat(item.height) || 0;
                    itemRow.getCell(7).value = parseFloat(heightVal.toFixed(2));
                    itemRow.getCell(7).alignment = { horizontal: 'center', vertical: 'middle' };

                    let widthVal = parseFloat(item.width) || 0;
                    itemRow.getCell(8).value = parseFloat(widthVal.toFixed(2));
                    itemRow.getCell(8).alignment = { horizontal: 'center', vertical: 'middle' };

                    itemRow.getCell(9).value = item.unit || 'cánh';
                    itemRow.getCell(9).alignment = { horizontal: 'center', vertical: 'middle' };

                    itemRow.getCell(10).value = parseInt(item.wing_quantity) || 0;
                    itemRow.getCell(10).alignment = { horizontal: 'center', vertical: 'middle' };

                    let areaVal = parseFloat(item.area_m2) || 0;
                    itemRow.getCell(11).value = parseFloat(areaVal.toFixed(2));
                    itemRow.getCell(11).alignment = { horizontal: 'center', vertical: 'middle' };

                    itemRow.getCell(12).value = parseFloat(item.unit_price) || 0;
                    itemRow.getCell(12).numFmt = '#,##0';
                    itemRow.getCell(12).alignment = { horizontal: 'center', vertical: 'middle' };

                    itemRow.getCell(13).value = parseFloat(item.total_price) || 0;
                    itemRow.getCell(13).numFmt = '#,##0';
                    itemRow.getCell(13).alignment = { horizontal: 'center', vertical: 'middle' };

                    itemRow.getCell(14).value = getItemNoteText(item);
                    itemRow.getCell(14).alignment = { horizontal: 'center', vertical: 'middle' };

                    for (let c = 1; c <= 14; c++) {
                        const cell = itemRow.getCell(c);
                        cell.font = { name: 'Times New Roman', size: 11 };
                        cell.border = thinBorder;
                    }
                    currentRow++;
                });
            });

            // Calculate glass totals (loại bỏ công giả dày)
            let totalQtyGlass = 0;
            let totalAreaGlass = 0;
            let totalPriceGlass = 0;
            glassSuppliesList.forEach(supply => {
                supply.items.forEach(item => {
                    totalPriceGlass += parseFloat(item.total_price) || 0;
                    const isLabor = isLaborItem(item);
                    if (!isLabor) {
                        totalQtyGlass += parseInt(item.wing_quantity) || 0;
                        totalAreaGlass += parseFloat(item.area_m2) || 0;
                    }
                });
            });

            const subTotal1 = parseFloat(orderData.total_amount) + parseFloat(orderData.discount_amount || 0) - parseFloat(orderData.vat_amount || 0) + parseFloat(orderData.additional_discount_amount || 0);

            const hasGlassPaymentDetails = orderData.payment_details && orderData.payment_details.length > 0;

            if (hasGlassPaymentDetails) {
                // Supplies total row
                const suppliesTotalRow = worksheet.getRow(currentRow);
                suppliesTotalRow.height = 22;

                suppliesTotalRow.getCell(2).value = "TỔNG CỘNG";
                suppliesTotalRow.getCell(2).font = { name: 'Times New Roman', size: 11, bold: true };
                suppliesTotalRow.getCell(2).alignment = { horizontal: 'center', vertical: 'middle' };

                suppliesTotalRow.getCell(10).value = totalQtyGlass;
                suppliesTotalRow.getCell(10).font = { name: 'Times New Roman', size: 11, bold: true };
                suppliesTotalRow.getCell(10).alignment = { horizontal: 'center', vertical: 'middle' };

                suppliesTotalRow.getCell(11).value = totalAreaGlass > 0 ? parseFloat(totalAreaGlass.toFixed(2)) : '—';
                suppliesTotalRow.getCell(11).font = { name: 'Times New Roman', size: 11, bold: true };
                suppliesTotalRow.getCell(11).alignment = { horizontal: 'center', vertical: 'middle' };

                suppliesTotalRow.getCell(13).value = Math.round(totalPriceGlass / 1000) * 1000;
                suppliesTotalRow.getCell(13).font = { name: 'Times New Roman', size: 11, bold: true };
                suppliesTotalRow.getCell(13).numFmt = '#,##0';
                suppliesTotalRow.getCell(13).alignment = { horizontal: 'center', vertical: 'middle' };

                for (let c = 1; c <= 14; c++) {
                    suppliesTotalRow.getCell(c).border = thinBorder;
                }
                currentRow++;

                appendExtraMixedSupplySections('glass');

                // Payment Details Block
                worksheet.getRow(currentRow).height = 12;
                currentRow++;

                const payHeaderRow = worksheet.getRow(currentRow);
                payHeaderRow.height = 24;

                payHeaderRow.getCell(1).value = '';
                payHeaderRow.getCell(2).value = 'Tính giá bán sản phẩm, dịch vụ:';
                payHeaderRow.getCell(9).value = 'Đơn vị';
                payHeaderRow.getCell(10).value = 'Số lượng';
                payHeaderRow.getCell(12).value = 'Đơn giá';
                payHeaderRow.getCell(13).value = 'THÀNH TIỀN';

                const payHeaderFill = {
                    type: 'pattern',
                    pattern: 'solid',
                    fgColor: { argb: 'FF366092' }
                };
                const pCols = [1, 2, 9, 10, 12, 13];
                pCols.forEach(c => {
                    const cell = payHeaderRow.getCell(c);
                    cell.font = { name: 'Times New Roman', size: 11, bold: true, color: { argb: 'FFFFFFFF' } };
                    cell.fill = payHeaderFill;
                    cell.alignment = { horizontal: 'center', vertical: 'middle' };
                });

                for (let c = 1; c <= 14; c++) {
                    const cell = payHeaderRow.getCell(c);
                    cell.border = thinBorder;
                    if (!pCols.includes(c)) {
                        cell.fill = payHeaderFill;
                    }
                }
                currentRow++;

                orderData.payment_details.forEach((detail, detailIdx) => {
                    const row = worksheet.getRow(currentRow);
                    row.height = 20;

                    row.getCell(1).value = detailIdx + 1;
                    row.getCell(2).value = detail.name;
                    row.getCell(9).value = detail.unit || 'tấm';

                    const qtyVal = parseFloat((parseFloat(detail.quantity) || 0).toFixed(2));
                    row.getCell(10).value = qtyVal;
                    row.getCell(10).numFmt = Number.isInteger(qtyVal) ? '#,##0' : '#,##0.00';
                    row.getCell(12).value = parseFloat((parseFloat(detail.price) || 0).toFixed(2));
                    row.getCell(12).numFmt = '#,##0';
                    row.getCell(13).value = parseFloat((parseFloat(detail.total) || 0).toFixed(2));
                    row.getCell(13).numFmt = '#,##0';
                    row.getCell(13).font = { name: 'Times New Roman', size: 11, bold: true };

                    row.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
                    row.getCell(2).alignment = { horizontal: 'left', vertical: 'middle' };
                    row.getCell(9).alignment = { horizontal: 'center', vertical: 'middle' };
                    row.getCell(10).alignment = { horizontal: 'center', vertical: 'middle' };
                    row.getCell(12).alignment = { horizontal: 'center', vertical: 'middle' };
                    row.getCell(13).alignment = { horizontal: 'center', vertical: 'middle' };

                    for (let c = 1; c <= 14; c++) {
                        const cell = row.getCell(c);
                        if (c !== 13) cell.font = { name: 'Times New Roman', size: 11 };
                        cell.border = thinBorder;
                    }
                    currentRow++;
                });

                // Grand total row after payment details
                const totalRow = worksheet.getRow(currentRow);
                totalRow.height = 22;
                totalRow.getCell(12).value = "TỔNG TIỀN HÀNG:";
                totalRow.getCell(12).font = { name: 'Times New Roman', size: 11, bold: true };
                totalRow.getCell(12).alignment = { horizontal: 'center', vertical: 'middle' };
                totalRow.getCell(13).value = Math.round(subTotal1 / 1000) * 1000;
                totalRow.getCell(13).font = { name: 'Times New Roman', size: 11, bold: true };
                totalRow.getCell(13).numFmt = '#,##0';
                totalRow.getCell(13).alignment = { horizontal: 'center', vertical: 'middle' };
                for (let c = 1; c <= 14; c++) {
                    totalRow.getCell(c).border = {
                        top: { style: 'thin', color: { argb: 'FF9CA3AF' } },
                        bottom: { style: 'thin', color: { argb: 'FF9CA3AF' } }
                    };
                }
                currentRow++;
            } else {
                if (isMixedOrderExport) {
                    const suppliesTotalRow = worksheet.getRow(currentRow);
                    suppliesTotalRow.height = 22;
                    suppliesTotalRow.getCell(2).value = "TỔNG CỘNG (KÍNH)";
                    suppliesTotalRow.getCell(2).font = { name: 'Times New Roman', size: 11, bold: true };
                    suppliesTotalRow.getCell(2).alignment = { horizontal: 'center', vertical: 'middle' };
                    suppliesTotalRow.getCell(10).value = totalQtyGlass;
                    suppliesTotalRow.getCell(10).font = { name: 'Times New Roman', size: 11, bold: true };
                    suppliesTotalRow.getCell(10).alignment = { horizontal: 'center', vertical: 'middle' };
                    suppliesTotalRow.getCell(11).value = totalAreaGlass > 0 ? parseFloat(totalAreaGlass.toFixed(2)) : '—';
                    suppliesTotalRow.getCell(11).font = { name: 'Times New Roman', size: 11, bold: true };
                    suppliesTotalRow.getCell(11).alignment = { horizontal: 'center', vertical: 'middle' };
                    suppliesTotalRow.getCell(13).value = Math.round(totalPriceGlass / 1000) * 1000;
                    suppliesTotalRow.getCell(13).font = { name: 'Times New Roman', size: 11, bold: true };
                    suppliesTotalRow.getCell(13).numFmt = '#,##0';
                    suppliesTotalRow.getCell(13).alignment = { horizontal: 'center', vertical: 'middle' };
                    for (let c = 1; c <= 14; c++) {
                        suppliesTotalRow.getCell(c).border = thinBorder;
                    }
                    currentRow++;
                    appendExtraMixedSupplySections('glass');
                }
                // Grand total row directly
                const totalRow = worksheet.getRow(currentRow);
                totalRow.height = 22;

                // Total wings quantity
                totalRow.getCell(10).value = totalQtyGlass;
                totalRow.getCell(10).font = { name: 'Times New Roman', size: 11, bold: true };
                totalRow.getCell(10).alignment = { horizontal: 'center', vertical: 'middle' };

                // Total wings area
                totalRow.getCell(11).value = totalAreaGlass > 0 ? parseFloat(totalAreaGlass.toFixed(2)) : '—';
                totalRow.getCell(11).font = { name: 'Times New Roman', size: 11, bold: true };
                totalRow.getCell(11).alignment = { horizontal: 'center', vertical: 'middle' };

                totalRow.getCell(12).value = "TỔNG TIỀN HÀNG:";
                totalRow.getCell(12).font = { name: 'Times New Roman', size: 11, bold: true };
                totalRow.getCell(12).alignment = { horizontal: 'center', vertical: 'middle' };

                totalRow.getCell(13).value = Math.round(subTotal1 / 1000) * 1000;
                totalRow.getCell(13).font = { name: 'Times New Roman', size: 11, bold: true };
                totalRow.getCell(13).numFmt = '#,##0';
                totalRow.getCell(13).alignment = { horizontal: 'center', vertical: 'middle' };

                for (let c = 1; c <= 14; c++) {
                    totalRow.getCell(c).border = {
                        top: { style: 'thin', color: { argb: 'FF9CA3AF' } },
                        bottom: { style: 'thin', color: { argb: 'FF9CA3AF' } }
                    };
                }
                currentRow++;
            }

            // Discount
            const discountRow = worksheet.getRow(currentRow);
            discountRow.height = 22;
            worksheet.mergeCells(`K${currentRow}:L${currentRow}`);
            discountRow.getCell(11).value = `Chiết khấu (${parseFloat(orderData.discount_percent || 0)}%):`;
            discountRow.getCell(11).font = { name: 'Times New Roman', size: 11, bold: true };
            discountRow.getCell(11).alignment = { horizontal: 'center', vertical: 'middle' };

            discountRow.getCell(13).value = -Math.round(parseFloat(orderData.discount_amount || 0) / 1000) * 1000;
            discountRow.getCell(13).font = { name: 'Times New Roman', size: 11, bold: true, color: { argb: 'FFDC2626' } };
            discountRow.getCell(13).numFmt = '#,##0';
            discountRow.getCell(13).alignment = { horizontal: 'center', vertical: 'middle' };

            for (let c = 1; c <= 14; c++) {
                discountRow.getCell(c).border = {
                    top: { style: 'thin', color: { argb: 'FF9CA3AF' } },
                    bottom: { style: 'thin', color: { argb: 'FF9CA3AF' } }
                };
            }
            currentRow++;

            // VAT
            const vatRow = worksheet.getRow(currentRow);
            vatRow.height = 22;
            worksheet.mergeCells(`K${currentRow}:L${currentRow}`);
            vatRow.getCell(11).value = `VAT (${parseFloat(orderData.vat_percent || 0)}%):`;
            vatRow.getCell(11).font = { name: 'Times New Roman', size: 11, bold: true };
            vatRow.getCell(11).alignment = { horizontal: 'center', vertical: 'middle' };

            vatRow.getCell(13).value = Math.round(parseFloat(orderData.vat_amount || 0) / 1000) * 1000;
            vatRow.getCell(13).font = { name: 'Times New Roman', size: 11, bold: true };
            vatRow.getCell(13).numFmt = '#,##0';
            vatRow.getCell(13).alignment = { horizontal: 'center', vertical: 'middle' };

            for (let c = 1; c <= 14; c++) {
                vatRow.getCell(c).border = {
                    top: { style: 'thin', color: { argb: 'FF9CA3AF' } },
                    bottom: { style: 'thin', color: { argb: 'FF9CA3AF' } }
                };
            }
            currentRow++;

            // Additional Discount
            if (parseFloat(orderData.additional_discount_percent || 0) > 0 || parseFloat(orderData.additional_discount_amount || 0) > 0) {
                const addDiscountRow = worksheet.getRow(currentRow);
                addDiscountRow.height = 22;
                worksheet.mergeCells(`K${currentRow}:L${currentRow}`);
                addDiscountRow.getCell(11).value = `Chiết khấu thêm (${parseFloat(orderData.additional_discount_percent || 0)}%):`;
                addDiscountRow.getCell(11).font = { name: 'Times New Roman', size: 11, bold: true };
                addDiscountRow.getCell(11).alignment = { horizontal: 'center', vertical: 'middle' };

                addDiscountRow.getCell(13).value = -Math.round(parseFloat(orderData.additional_discount_amount || 0) / 1000) * 1000;
                addDiscountRow.getCell(13).font = { name: 'Times New Roman', size: 11, bold: true, color: { argb: 'FFDC2626' } };
                addDiscountRow.getCell(13).numFmt = '#,##0';
                addDiscountRow.getCell(13).alignment = { horizontal: 'center', vertical: 'middle' };

                for (let c = 1; c <= 14; c++) {
                    addDiscountRow.getCell(c).border = {
                        top: { style: 'thin', color: { argb: 'FF9CA3AF' } },
                        bottom: { style: 'thin', color: { argb: 'FF9CA3AF' } }
                    };
                }
                currentRow++;
            }

            // Add TỔNG THANH TOÁN
            const finalTotalRow = worksheet.getRow(currentRow);
            finalTotalRow.height = 22;
            worksheet.mergeCells(`K${currentRow}:L${currentRow}`);
            finalTotalRow.getCell(11).value = "TỔNG THANH TOÁN:";
            finalTotalRow.getCell(11).font = { name: 'Times New Roman', size: 11, bold: true };
            finalTotalRow.getCell(11).alignment = { horizontal: 'center', vertical: 'middle' };

            finalTotalRow.getCell(13).value = Math.round(parseFloat(orderData.total_amount) / 1000) * 1000;
            finalTotalRow.getCell(13).font = { name: 'Times New Roman', size: 11, bold: true, color: { argb: 'FFDC2626' } };
            finalTotalRow.getCell(13).numFmt = '#,##0';
            finalTotalRow.getCell(13).alignment = { horizontal: 'center', vertical: 'middle' };

            for (let c = 1; c <= 14; c++) {
                finalTotalRow.getCell(c).border = {
                    top: { style: 'thin', color: { argb: 'FF9CA3AF' } },
                    bottom: { style: 'thin', color: { argb: 'FF9CA3AF' } }
                };
            }
            currentRow++;

            // Add a bottom thick line for the last summary row before debt
            const lastRowBeforeDebt = worksheet.getRow(currentRow - 1);
            for (let c = 1; c <= 14; c++) {
                lastRowBeforeDebt.getCell(c).border = {
                    top: { style: 'thin', color: { argb: 'FF9CA3AF' } },
                    bottom: orderData.customer_debt_info ? { style: 'thin', color: { argb: 'FF9CA3AF' } } : { style: 'double', color: { argb: 'FF1F2937' } }
                };
            }

            currentRow = appendDebtSummary(currentRow, 14, 11, 13, 12);

            // ─── GENERATE SECOND SHEET "ĐẶT KÍNH" ───
            const worksheet2 = workbook.addWorksheet('Đặt kính', {
                views: [{ showGridLines: true }]
            });

            // Column dimensions
            const colWidths2 = [
                { col: 'A', width: 6.5 },
                { col: 'B', width: 18.33 },
                { col: 'C', width: 46.66 },
                { col: 'D', width: 12.33 },
                { col: 'E', width: 8.83 },
                { col: 'F', width: 13.0 },
                { col: 'G', width: 13.0 },
                { col: 'H', width: 10.16 },
                { col: 'I', width: 11.33 },
                { col: 'J', width: 35 }
            ];
            colWidths2.forEach(w => { worksheet2.getColumn(w.col).width = w.width; });

            // Note in J5 (after logo/header block rows 1-4)
            setCellOnSheet(worksheet2, 5, 10, 'KT m2/cánh nhỏ hơn 0.35m2 thì tính = 0.35m2', false, 'right', 10, true);

            // Metadata rows
            worksheet2.getRow(1).height = 20;
            worksheet2.getRow(2).height = 20;
            worksheet2.getRow(3).height = 20;
            worksheet2.getRow(4).height = 20;

            worksheet2.mergeCells('C1:J1');
            worksheet2.mergeCells('C2:J2');
            worksheet2.mergeCells('C3:J3');
            worksheet2.mergeCells('C4:J4');

            setCellOnSheet(worksheet2, 1, 3, 'CÔNG TY TNHH GỖ GERVIN', true, 'left', 14);
            setCellOnSheet(worksheet2, 2, 3, 'Địa chỉ: Xóm 3, Hưng Thịnh, Hưng Nguyên, Nghệ An', false, 'left', 10);
            setCellOnSheet(worksheet2, 3, 3, 'Điện thoại: 0967.181.786 - Email: contact@gervinwood.com', false, 'left', 10);
            setCellOnSheet(worksheet2, 4, 3, 'WWW.GERVINWOOD.COM', true, 'left', 10);

            if (logoBase64 && logoId !== null) {
                worksheet2.addImage(logoId, {
                    tl: { col: 0.1, row: 0.1 },
                    ext: { width: 80, height: 80 },
                    editAs: 'oneCell'
                });
            }

            worksheet2.getRow(6).height = 25;
            worksheet2.mergeCells('C6:H6');
            setCellOnSheet(worksheet2, 6, 3, 'ĐƠN ĐẶT KÍNH', true, 'center', 16);

            worksheet2.getRow(7).height = 18;
            worksheet2.mergeCells('C7:H7');
            setCellOnSheet(worksheet2, 7, 3, dateStr, false, 'center', 11, true);
            setCellOnSheet(worksheet2, 7, 9, 'Ngày giờ chốt đơn:', true, 'right', 10);
            worksheet2.getCell('J7').value = chotDonStr;
            worksheet2.getCell('J7').font = { name: 'Times New Roman', size: 10 };

            worksheet2.getRow(8).height = 18;
            worksheet2.mergeCells('C8:H8');
            setCellOnSheet(worksheet2, 8, 3, `Số phiếu: ${orderData.order_code}`, true, 'center', 11);
            setCellOnSheet(worksheet2, 8, 9, 'Số ngày phải giao từ lúc chốt đơn:', true, 'right', 10);
            worksheet2.getCell('J8').value = parseInt(orderData.delivery_days);
            worksheet2.getCell('J8').font = { name: 'Times New Roman', size: 10 };

            worksheet2.getRow(9).height = 18;
            worksheet2.mergeCells('B9:H9');
            setCellOnSheet(worksheet2, 9, 2, `Khách hàng: ${orderData.customer_name || ''}`, true, 'left', 11);
            setCellOnSheet(worksheet2, 9, 9, 'Ngày giờ phải giao hàng:', true, 'right', 10);
            worksheet2.getCell('J9').value = deadlineStr;
            worksheet2.getCell('J9').font = { name: 'Times New Roman', size: 10 };

            worksheet2.getRow(10).height = 18;
            worksheet2.mergeCells('B10:H10');
            setCellOnSheet(worksheet2, 10, 2, `Địa chỉ: ${orderData.address || ''}`, false, 'left', 10);
            setCellOnSheet(worksheet2, 10, 9, 'Điện thoại:', true, 'right', 10);
            worksheet2.getCell('J10').value = orderData.phone || '—';
            worksheet2.getCell('J10').font = { name: 'Times New Roman', size: 10, bold: true };
            worksheet2.getCell('J10').alignment = { horizontal: 'left', vertical: 'middle' };

            // Double Row Headers (Row 12 & 13)
            worksheet2.getRow(12).height = 24;
            worksheet2.getRow(13).height = 24;

            const headersDef2 = [
                { range: 'A12:A13', val: 'TT' },
                { range: 'B12:B13', val: '' },
                { range: 'C12:C13', val: 'TÊN SẢN PHẨM' },
                { range: 'D12:D13', val: 'MÀU KÍNH' },
                { range: 'E12:E13', val: 'ĐƠN VỊ' },
                { range: 'F12:G12', val: 'KÍCH THƯỚC KÍNH' },
                { range: 'H12:H13', val: 'SỐ LƯỢNG' },
                { range: 'I12:I13', val: 'KHỐI LƯỢNG (m2)' },
                { range: 'J12:J13', val: 'Ghi chú' }
            ];

            headersDef2.forEach(h => {
                if (h.range.includes(':')) worksheet2.mergeCells(h.range);
                const cell = worksheet2.getCell(h.range.split(':')[0]);
                cell.value = h.val;
            });

            worksheet2.getCell('F13').value = 'Dài';
            worksheet2.getCell('G13').value = 'RỘNG';

            // Yellow fill for headers
            const yellowHeaderFill = {
                type: 'pattern',
                pattern: 'solid',
                fgColor: { argb: 'FFFFFF00' }
            };

            for (let r = 12; r <= 13; r++) {
                for (let c = 1; c <= 10; c++) {
                    const cell = worksheet2.getCell(r, c);
                    cell.font = { name: 'Times New Roman', size: 11, bold: true };
                    cell.fill = yellowHeaderFill;
                    cell.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
                    cell.border = thinBorder;
                }
            }

            let currentRow2 = 14;

            // Loop supplies
            glassSuppliesList.forEach((supply, supplyIdx) => {
                const isAccessory = supply.supply_name === 'Phụ kiện';
                if (isAccessory) return; // Skip accessories sheet since it is glass order sheet

                const supplyRow = worksheet2.getRow(currentRow2);
                supplyRow.height = 22;
                supplyRow.getCell(1).value = '';
                supplyRow.getCell(3).value = supply.supply_name;
                let sumQty2 = 0;
                let sumArea2 = 0;
                supply.items.forEach(item => {
                    if (isLaborItem(item)) return;
                    sumQty2 += parseInt(item.wing_quantity) || 0;

                    let originalHeight = parseFloat(item.height) || 0;
                    let originalWidth = parseFloat(item.width) || 0;
                    let glassHeight = originalHeight > 0 ? Math.max(0, originalHeight - 4) : 0;
                    let glassWidth = originalWidth > 0 ? Math.max(0, originalWidth - 4) : 0;
                    let wingQty = parseInt(item.wing_quantity) || 0;
                    let newArea = 0;
                    if (glassHeight > 0 && glassWidth > 0 && wingQty > 0) {
                        newArea = (glassHeight * glassWidth * wingQty) / 1000000;
                    }
                    sumArea2 += newArea;
                });

                supplyRow.getCell(8).value = sumQty2;
                supplyRow.getCell(8).alignment = { horizontal: 'center', vertical: 'middle' };

                supplyRow.getCell(9).value = parseFloat(sumArea2.toFixed(2));
                supplyRow.getCell(9).alignment = { horizontal: 'center', vertical: 'middle' };

                for (let c = 1; c <= 10; c++) {
                    const cell = supplyRow.getCell(c);
                    cell.font = { name: 'Times New Roman', size: 11, bold: true };
                    cell.border = thinBorder;
                }
                currentRow2++;

                // Loop items
                supply.items.forEach((item, itemIdx) => {
                    if (isLaborItem(item)) return;
                    const itemRow = worksheet2.getRow(currentRow2);
                    itemRow.height = 20;

                    itemRow.getCell(1).value = itemIdx + 1;
                    itemRow.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };

                    itemRow.getCell(2).value = item.product_code || '';
                    itemRow.getCell(2).alignment = { horizontal: 'center', vertical: 'middle' };

                    itemRow.getCell(3).value = item.product_name || '';
                    itemRow.getCell(3).alignment = { horizontal: 'center', vertical: 'middle' };

                    itemRow.getCell(4).value = item.glass_color || '—';
                    itemRow.getCell(4).alignment = { horizontal: 'center', vertical: 'middle' };

                    itemRow.getCell(5).value = item.unit || 'cánh';
                    itemRow.getCell(5).alignment = { horizontal: 'center', vertical: 'middle' };

                    // Height - 4, Width - 4
                    let originalHeight = parseFloat(item.height) || 0;
                    let originalWidth = parseFloat(item.width) || 0;
                    let glassHeight = originalHeight > 0 ? Math.max(0, originalHeight - 4) : 0;
                    let glassWidth = originalWidth > 0 ? Math.max(0, originalWidth - 4) : 0;

                    itemRow.getCell(6).value = parseFloat(glassHeight.toFixed(2));
                    itemRow.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };

                    itemRow.getCell(7).value = parseFloat(glassWidth.toFixed(2));
                    itemRow.getCell(7).alignment = { horizontal: 'center', vertical: 'middle' };

                    let wingQty = parseInt(item.wing_quantity) || 0;
                    itemRow.getCell(8).value = wingQty;
                    itemRow.getCell(8).alignment = { horizontal: 'center', vertical: 'middle' };

                    // Area recalculated based on new glass size
                    let newArea = 0;
                    if (glassHeight > 0 && glassWidth > 0 && wingQty > 0) {
                        newArea = (glassHeight * glassWidth * wingQty) / 1000000;
                    }
                    itemRow.getCell(9).value = parseFloat(newArea.toFixed(2));
                    itemRow.getCell(9).alignment = { horizontal: 'center', vertical: 'middle' };

                    itemRow.getCell(10).value = getItemNoteText(item);
                    itemRow.getCell(10).alignment = { horizontal: 'center', vertical: 'middle' };

                    for (let c = 1; c <= 10; c++) {
                        const cell = itemRow.getCell(c);
                        cell.font = { name: 'Times New Roman', size: 11 };
                        cell.border = thinBorder;
                    }
                    currentRow2++;
                });
            });

            // Grand total row for sheet 2
            const totalRow2 = worksheet2.getRow(currentRow2);
            totalRow2.height = 22;
            worksheet2.mergeCells(`A${currentRow2}:G${currentRow2}`);
            totalRow2.getCell(1).value = "TỔNG CỘNG:";
            totalRow2.getCell(1).font = { name: 'Times New Roman', size: 11, bold: true };
            totalRow2.getCell(1).alignment = { horizontal: 'right', vertical: 'middle' };

            let sumQty2 = 0;
            let sumArea2 = 0;
            glassSuppliesList.forEach(supply => {
                if (supply.supply_name === 'Phụ kiện') return;
                supply.items.forEach(item => {
                    if (isLaborItem(item)) return;
                    sumQty2 += parseInt(item.wing_quantity) || 0;

                    let originalHeight = parseFloat(item.height) || 0;
                    let originalWidth = parseFloat(item.width) || 0;
                    let glassHeight = originalHeight > 0 ? Math.max(0, originalHeight - 4) : 0;
                    let glassWidth = originalWidth > 0 ? Math.max(0, originalWidth - 4) : 0;
                    let wingQty = parseInt(item.wing_quantity) || 0;
                    let newArea = 0;
                    if (glassHeight > 0 && glassWidth > 0 && wingQty > 0) {
                        newArea = (glassHeight * glassWidth * wingQty) / 1000000;
                    }
                    sumArea2 += newArea;
                });
            });

            totalRow2.getCell(8).value = sumQty2;
            totalRow2.getCell(8).font = { name: 'Times New Roman', size: 11, bold: true };
            totalRow2.getCell(8).alignment = { horizontal: 'center', vertical: 'middle' };

            totalRow2.getCell(9).value = parseFloat(sumArea2.toFixed(2));
            totalRow2.getCell(9).font = { name: 'Times New Roman', size: 11, bold: true };
            totalRow2.getCell(9).alignment = { horizontal: 'center', vertical: 'middle' };

            for (let c = 1; c <= 10; c++) {
                totalRow2.getCell(c).border = {
                    top: { style: 'thin', color: { argb: 'FF9CA3AF' } },
                    bottom: { style: 'double', color: { argb: 'FF1F2937' } }
                };
            }
            currentRow2++;

        } else if (primaryExportType === 'min_late') {
            // Column dimensions
            const colWidths = [
                { col: 'A', width: 6.375 },
                { col: 'B', width: 11.25 },
                { col: 'C', width: 47.375 },
                { col: 'D', width: 6.75 },
                { col: 'E', width: 13.0 },
                { col: 'F', width: 7.875 },
                { col: 'G', width: 11.25 },
                { col: 'H', width: 7.375 },
                { col: 'I', width: 13.0 },
                { col: 'J', width: 13.0 },
                { col: 'K', width: 7.375 },
                { col: 'L', width: 10.625 },
                { col: 'M', width: 13.0 },
                { col: 'N', width: 13.0 },
                { col: 'O', width: 13.0 },
                { col: 'P', width: 13.0 },
                { col: 'Q', width: 23.75 },
                { col: 'R', width: 8.0 },
                { col: 'S', width: 9.0 },
                { col: 'T', width: 13.0 },
                { col: 'U', width: 13.0 }
            ];
            colWidths.forEach(w => { worksheet.getColumn(w.col).width = w.width; });

            const maxCol = colWidths.length;

            // Metadata rows
            worksheet.getRow(5).height = 25;
            worksheet.mergeCells('C5:O5');
            const minLateTitle = (orderData.is_nhap_kho || (orderData.order_code && /[._-]?NK$/i.test(orderData.order_code)))
                ? 'PHIẾU NHẬP KHO'
                : 'LỆNH SẢN XUẤT';
            setCell(5, 3, minLateTitle, true, 'center', 16);

            worksheet.getRow(6).height = 18;
            worksheet.mergeCells('C6:O6');
            setCell(6, 3, dateStr, false, 'center', 11, true);
            setCell(6, 16, 'Ngày giờ chốt đơn:', true, 'right', 10);
            worksheet.getCell('Q6').value = chotDonStr;
            worksheet.getCell('Q6').font = { name: 'Times New Roman', size: 10 };

            worksheet.getRow(7).height = 18;
            worksheet.mergeCells('C7:O7');
            setCell(7, 3, `Số phiếu: ${orderData.order_code}`, true, 'center', 11);
            setCell(7, 16, 'Số ngày phải giao từ lúc chốt đơn:', true, 'right', 10);
            worksheet.getCell('Q7').value = parseInt(orderData.delivery_days);
            worksheet.getCell('Q7').font = { name: 'Times New Roman', size: 10 };

            worksheet.getRow(8).height = 18;
            worksheet.mergeCells('C8:O8');
            setCell(8, 3, `Khách hàng: ${orderData.customer_name || ''}`, true, 'left', 11);
            setCell(8, 16, 'Ngày giờ phải giao hàng:', true, 'right', 10);
            worksheet.getCell('Q8').value = deadlineStr;
            worksheet.getCell('Q8').font = { name: 'Times New Roman', size: 10 };

            worksheet.getRow(9).height = 18;
            worksheet.mergeCells('C9:O9');
            setCell(9, 3, `Địa chỉ: ${orderData.address || ''}`, false, 'left', 10);
            setCell(9, 16, 'Điện thoại:', true, 'right', 10);
            worksheet.getCell('Q9').value = orderData.phone || '—';
            worksheet.getCell('Q9').font = { name: 'Times New Roman', size: 10, bold: true };
            worksheet.getCell('Q9').alignment = { horizontal: 'left', vertical: 'middle' };

            worksheet.getRow(10).height = 20;
            worksheet.mergeCells('C10:R10');
            setCell(10, 3, 'Công ty TNHH Gỗ GERVIN xin cảm ơn quý khách hàng đã tin dùng sản phẩm của chúng tôi và xin được báo giá như sau:', false, 'left', 10, true);

            // Double Row Headers (Row 11 & 12)
            worksheet.getRow(11).height = 24;
            worksheet.getRow(12).height = 24;

            const headersDef = [
                { range: 'A11:A12', val: 'Stt' },
                { range: 'B11:B12', val: 'Mã hàng' },
                { range: 'C11:C12', val: 'Tên hàng hóa, dịch vụ' },
                { range: 'D11:E11', val: ' Kích thước (mm) ' },
                { range: 'F11:F12', val: 'Số lượng' },
                { range: 'G11:G12', val: 'Cạnh vát' },
                { range: 'H11:K11', val: 'Dán cạnh' },
                { range: 'L11:L12', val: 'Số mét dán thẳng' },
                { range: 'M11:M12', val: 'Số mét dán vát' },
                { range: 'N11:N12', val: 'Số mét dán bản rộng 25-35mm' },
                { range: 'O11:O12', val: 'Số mét dán ván chiều rộng 40-59mm' },
                { range: 'P11:P12', val: 'Số mét dán bản rộng 17-39mm' },
                { range: 'Q11:Q12', val: 'Ghi chú' }
            ];

            headersDef.forEach(h => {
                if (h.range.includes(':')) worksheet.mergeCells(h.range);
                const cell = worksheet.getCell(h.range.split(':')[0]);
                cell.value = h.val;
            });

            worksheet.getCell('D12').value = 'Cao (chiều vân gỗ) ';
            worksheet.getCell('E12').value = 'Rộng';
            worksheet.getCell('H12').value = 'Cao';
            worksheet.getCell('I12').value = 'Cao';
            worksheet.getCell('J12').value = 'Rộng';
            worksheet.getCell('K12').value = 'Rộng';
            worksheet.getCell('R12').value = 'Chiều vân';
            worksheet.getCell('S12').value = 'Vát mòi';
            worksheet.getCell('T12').value = 'Tay nắm vát';
            worksheet.getCell('U12').value = 'CNC';

            // Style headers
            for (let r = 11; r <= 12; r++) {
                for (let c = 1; c <= maxCol; c++) {
                    const cell = worksheet.getCell(r, c);
                    cell.font = { name: 'Times New Roman', size: 11, bold: true };
                    cell.fill = headerFill;
                    cell.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
                    cell.border = thinBorder;
                }
            }

            currentRow = 13;

            // Loop supplies — no 'A'/roman numeral in col 1, no separate VẬT TƯ row
            minLateSuppliesList.forEach((supply, supplyIdx) => {
                const supplyRow = worksheet.getRow(currentRow);
                supplyRow.height = 22;
                supplyRow.getCell(1).value = '';
                supplyRow.getCell(3).value = supply.supply_name;

                let sumQty = 0;
                let sumStraightPaste = 0;
                let sumBeveledPaste = 0;
                let sumRong2535 = 0;
                let sumRong4059 = 0;
                let sumRong1739 = 0;
                let sumVatMoi = 0;
                let sumBeveledHandle = 0;
                let sumCNC = 0;

                supply.items.forEach(item => {
                    const isLabor = isLaborItem(item);
                    if (!isLabor) {
                        sumQty += parseInt(item.quantity) || 0;
                    }
                    sumStraightPaste += parseFloat(item.straight_paste_length) || 0;
                    sumBeveledPaste += parseFloat(item.beveled_length) || 0;
                    sumRong2535 += parseFloat(item.ban_rong_25_35) || 0;
                    sumRong4059 += parseFloat(item.ban_rong_40_59) || 0;
                    sumRong1739 += parseFloat(item.ban_rong_17_39) || 0;
                    sumVatMoi += parseFloat(item.vat_moi_length) || 0;
                    sumBeveledHandle += parseFloat(item.beveled_handle) || 0;
                    sumCNC += parseInt(item.cnc) || 0;
                });

                supplyRow.getCell(6).value = sumQty;
                supplyRow.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };

                supplyRow.getCell(12).value = parseFloat(sumStraightPaste.toFixed(2));
                supplyRow.getCell(12).alignment = { horizontal: 'center', vertical: 'middle' };

                supplyRow.getCell(13).value = parseFloat(sumBeveledPaste.toFixed(2));
                supplyRow.getCell(13).alignment = { horizontal: 'center', vertical: 'middle' };

                supplyRow.getCell(14).value = parseFloat(sumRong2535.toFixed(2));
                supplyRow.getCell(14).alignment = { horizontal: 'center', vertical: 'middle' };

                supplyRow.getCell(15).value = parseFloat(sumRong4059.toFixed(2));
                supplyRow.getCell(15).alignment = { horizontal: 'center', vertical: 'middle' };

                supplyRow.getCell(16).value = parseFloat(sumRong1739.toFixed(2));
                supplyRow.getCell(16).alignment = { horizontal: 'center', vertical: 'middle' };

                supplyRow.getCell(19).value = parseFloat(sumVatMoi.toFixed(2));
                supplyRow.getCell(19).alignment = { horizontal: 'center', vertical: 'middle' };

                supplyRow.getCell(20).value = parseFloat(sumBeveledHandle.toFixed(2));
                supplyRow.getCell(20).alignment = { horizontal: 'center', vertical: 'middle' };

                supplyRow.getCell(21).value = sumCNC;
                supplyRow.getCell(21).alignment = { horizontal: 'center', vertical: 'middle' };

                for (let c = 1; c <= maxCol; c++) {
                    const cell = supplyRow.getCell(c);
                    cell.font = { name: 'Times New Roman', size: 11, bold: true };
                    cell.border = thinBorder;
                }
                currentRow++;

                // Loop items
                supply.items.forEach((item, itemIdx) => {
                    const itemRow = worksheet.getRow(currentRow);
                    itemRow.height = 20;

                    itemRow.getCell(1).value = itemIdx + 1;
                    itemRow.getCell(2).value = item.product_code || '';
                    itemRow.getCell(3).value = item.name || '';

                    itemRow.getCell(4).value = parseFloat((parseFloat(item.height) || 0).toFixed(2));
                    itemRow.getCell(5).value = parseFloat((parseFloat(item.width) || 0).toFixed(2));
                    itemRow.getCell(6).value = parseInt(item.quantity) || 1;

                    const bevelVal = item.bevel ? item.bevel.toString().trim() : '';
                    itemRow.getCell(7).value = (bevelVal && bevelVal !== '0') ? (/^vát/i.test(bevelVal) ? bevelVal : 'Vát ' + bevelVal) : '—';

                    const gluing = item.edge_gluing || {};
                    itemRow.getCell(8).value = gluing.height_1 || '';
                    itemRow.getCell(9).value = gluing.height_2 || '';
                    itemRow.getCell(10).value = gluing.width_1 || '';
                    itemRow.getCell(11).value = gluing.width_2 || '';

                    itemRow.getCell(12).value = parseFloat((parseFloat(item.straight_paste_length) || 0).toFixed(2));
                    itemRow.getCell(13).value = parseFloat((parseFloat(item.beveled_length) || 0).toFixed(2));
                    itemRow.getCell(14).value = parseFloat((parseFloat(item.ban_rong_25_35) || 0).toFixed(2));
                    itemRow.getCell(15).value = parseFloat((parseFloat(item.ban_rong_40_59) || 0).toFixed(2));
                    itemRow.getCell(16).value = parseFloat((parseFloat(item.ban_rong_17_39) || 0).toFixed(2));
                    itemRow.getCell(17).value = getItemNoteText(item);
                    itemRow.getCell(18).value = item.direction || 0;
                    itemRow.getCell(19).value = parseFloat((parseFloat(item.vat_moi_length) || 0).toFixed(2));
                    itemRow.getCell(20).value = parseFloat((parseFloat(item.beveled_handle) || 0).toFixed(2));
                    itemRow.getCell(21).value = parseInt(item.cnc) || 0;

                    // All cells centered
                    for (let c = 1; c <= maxCol; c++) {
                        itemRow.getCell(c).alignment = { horizontal: 'center', vertical: 'middle' };
                    }

                    for (let c = 1; c <= maxCol; c++) {
                        const cell = itemRow.getCell(c);
                        cell.font = { name: 'Times New Roman', size: 11 };
                        cell.border = thinBorder;
                    }
                    currentRow++;
                });
            });

            // Calculate min_late items totals
            let sumQtyMinLate = 0;
            let sumStraightPasteMinLate = 0;
            let sumBeveledPasteMinLate = 0;
            let sumRong2535MinLate = 0;
            let sumRong4059MinLate = 0;
            let sumRong1739MinLate = 0;
            let sumVatMoiMinLate = 0;
            let sumBeveledHandleMinLate = 0;
            let sumCNCMinLate = 0;

            minLateSuppliesList.forEach(supply => {
                supply.items.forEach(item => {
                    const isLabor = isLaborItem(item);
                    if (!isLabor) {
                        sumQtyMinLate += parseInt(item.quantity) || 0;
                    }
                    sumStraightPasteMinLate += parseFloat(item.straight_paste_length) || 0;
                    sumBeveledPasteMinLate += parseFloat(item.beveled_length) || 0;
                    sumRong2535MinLate += parseFloat(item.ban_rong_25_35) || 0;
                    sumRong4059MinLate += parseFloat(item.ban_rong_40_59) || 0;
                    sumRong1739MinLate += parseFloat(item.ban_rong_17_39) || 0;
                    sumVatMoiMinLate += parseFloat(item.vat_moi_length) || 0;
                    sumBeveledHandleMinLate += parseFloat(item.beveled_handle) || 0;
                    sumCNCMinLate += parseInt(item.cnc) || 0;
                });
            });

            const minLateTotalRow = worksheet.getRow(currentRow);
            minLateTotalRow.height = 22;

            minLateTotalRow.getCell(3).value = "TỔNG CỘNG:";
            minLateTotalRow.getCell(3).font = { name: 'Times New Roman', size: 11, bold: true };
            minLateTotalRow.getCell(3).alignment = { horizontal: 'center', vertical: 'middle' };

            // Quantity (col F / 6)
            minLateTotalRow.getCell(6).value = sumQtyMinLate;
            minLateTotalRow.getCell(6).font = { name: 'Times New Roman', size: 11, bold: true };
            minLateTotalRow.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };

            // Straight paste (col L / 12)
            minLateTotalRow.getCell(12).value = parseFloat(sumStraightPasteMinLate.toFixed(2));
            minLateTotalRow.getCell(12).font = { name: 'Times New Roman', size: 11, bold: true };
            minLateTotalRow.getCell(12).alignment = { horizontal: 'center', vertical: 'middle' };

            // Beveled paste (col M / 13)
            minLateTotalRow.getCell(13).value = parseFloat(sumBeveledPasteMinLate.toFixed(2));
            minLateTotalRow.getCell(13).font = { name: 'Times New Roman', size: 11, bold: true };
            minLateTotalRow.getCell(13).alignment = { horizontal: 'center', vertical: 'middle' };

            // Rong 25-35 (col N / 14)
            minLateTotalRow.getCell(14).value = parseFloat(sumRong2535MinLate.toFixed(2));
            minLateTotalRow.getCell(14).font = { name: 'Times New Roman', size: 11, bold: true };
            minLateTotalRow.getCell(14).alignment = { horizontal: 'center', vertical: 'middle' };

            // Rong 40-59 (col O / 15)
            minLateTotalRow.getCell(15).value = parseFloat(sumRong4059MinLate.toFixed(2));
            minLateTotalRow.getCell(15).font = { name: 'Times New Roman', size: 11, bold: true };
            minLateTotalRow.getCell(15).alignment = { horizontal: 'center', vertical: 'middle' };

            // Rong 17-39 (col P / 16)
            minLateTotalRow.getCell(16).value = parseFloat(sumRong1739MinLate.toFixed(2));
            minLateTotalRow.getCell(16).font = { name: 'Times New Roman', size: 11, bold: true };
            minLateTotalRow.getCell(16).alignment = { horizontal: 'center', vertical: 'middle' };

            // Vat moi (col S / 19)
            minLateTotalRow.getCell(19).value = parseFloat(sumVatMoiMinLate.toFixed(2));
            minLateTotalRow.getCell(19).font = { name: 'Times New Roman', size: 11, bold: true };
            minLateTotalRow.getCell(19).alignment = { horizontal: 'center', vertical: 'middle' };

            // Beveled handle (col T / 20)
            minLateTotalRow.getCell(20).value = parseFloat(sumBeveledHandleMinLate.toFixed(2));
            minLateTotalRow.getCell(20).font = { name: 'Times New Roman', size: 11, bold: true };
            minLateTotalRow.getCell(20).alignment = { horizontal: 'center', vertical: 'middle' };

            // CNC (col U / 21)
            minLateTotalRow.getCell(21).value = sumCNCMinLate;
            minLateTotalRow.getCell(21).font = { name: 'Times New Roman', size: 11, bold: true };
            minLateTotalRow.getCell(21).alignment = { horizontal: 'center', vertical: 'middle' };

            // Set borders for entire minLateTotalRow
            for (let c = 1; c <= maxCol; c++) {
                minLateTotalRow.getCell(c).border = {
                    top: { style: 'thin', color: { argb: 'FF9CA3AF' } },
                    bottom: { style: 'double', color: { argb: 'FF1F2937' } }
                };
            }
            currentRow++;

            appendExtraMixedSupplySections('min_late');

            // Separator
            worksheet.getRow(currentRow).height = 12;
            currentRow++;

            // Payment Details Header
            if (orderData.payment_details && orderData.payment_details.length > 0) {
                const payHeaderRow = worksheet.getRow(currentRow);
                payHeaderRow.height = 24;

                payHeaderRow.getCell(1).value = '';
                payHeaderRow.getCell(3).value = 'Tính giá bán sản phẩm, dịch vụ:';
                payHeaderRow.getCell(8).value = 'Đơn vị';
                payHeaderRow.getCell(11).value = 'Số lượng';
                payHeaderRow.getCell(12).value = 'Đơn giá';
                payHeaderRow.getCell(13).value = 'Đơn giá chỉ';
                payHeaderRow.getCell(17).value = 'THÀNH TIỀN';

                // Formatting headers (Using #366092 blue background with white bold text)
                const payHeaderFill = {
                    type: 'pattern',
                    pattern: 'solid',
                    fgColor: { argb: 'FF366092' }
                };
                const pCols = [1, 3, 8, 11, 12, 13, 17];
                pCols.forEach(c => {
                    const cell = payHeaderRow.getCell(c);
                    cell.font = { name: 'Times New Roman', size: 11, bold: true, color: { argb: 'FFFFFFFF' } };
                    cell.fill = payHeaderFill;
                    cell.alignment = { horizontal: 'center', vertical: 'middle' };
                });

                // Set borders for entire payHeaderRow
                for (let c = 1; c <= maxCol; c++) {
                    const cell = payHeaderRow.getCell(c);
                    cell.border = thinBorder;
                    if (!pCols.includes(c)) {
                        cell.fill = payHeaderFill;
                    }
                }
                currentRow++;

                // Write Payment Rows
                orderData.payment_details.forEach((detail, detailIdx) => {
                    const row = worksheet.getRow(currentRow);
                    row.height = 20;

                    row.getCell(1).value = detailIdx + 1;
                    row.getCell(3).value = detail.name;
                    row.getCell(8).value = detail.unit || 'tấm';

                    const qtyVal = parseFloat((parseFloat(detail.quantity) || 0).toFixed(2));
                    row.getCell(11).value = qtyVal;
                    row.getCell(11).numFmt = Number.isInteger(qtyVal) ? '#,##0' : '#,##0.00';
                    row.getCell(12).value = parseFloat((parseFloat(detail.price) || 0).toFixed(2));
                    row.getCell(12).numFmt = '#,##0';
                    row.getCell(13).value = parseFloat((parseFloat(detail.price_only) || 0).toFixed(2));
                    row.getCell(13).numFmt = '#,##0';
                    row.getCell(17).value = parseFloat((parseFloat(detail.total) || 0).toFixed(2));
                    row.getCell(17).numFmt = '#,##0';
                    row.getCell(17).font = { name: 'Times New Roman', size: 11, bold: true };

                    // All cells centered
                    row.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
                    row.getCell(3).alignment = { horizontal: 'center', vertical: 'middle' };
                    row.getCell(8).alignment = { horizontal: 'center', vertical: 'middle' };
                    row.getCell(11).alignment = { horizontal: 'center', vertical: 'middle' };
                    row.getCell(12).alignment = { horizontal: 'center', vertical: 'middle' };
                    row.getCell(13).alignment = { horizontal: 'center', vertical: 'middle' };
                    row.getCell(17).alignment = { horizontal: 'center', vertical: 'middle' };

                    for (let c = 1; c <= maxCol; c++) {
                        const cell = row.getCell(c);
                        if (c !== 17) cell.font = { name: 'Times New Roman', size: 11 };
                        cell.border = thinBorder;
                    }
                    currentRow++;
                });

                // Payment summary: TỔNG TIỀN HÀNG:
                const sumRow = worksheet.getRow(currentRow);
                sumRow.height = 22;
                sumRow.getCell(16).value = "TỔNG TIỀN HÀNG:";
                sumRow.getCell(16).font = { name: 'Times New Roman', size: 11, bold: true };
                sumRow.getCell(16).alignment = { horizontal: 'center', vertical: 'middle' };

                const subTotal2 = parseFloat(orderData.total_amount) + parseFloat(orderData.discount_amount || 0) - parseFloat(orderData.vat_amount || 0) + parseFloat(orderData.additional_discount_amount || 0);
                sumRow.getCell(17).value = Math.round(subTotal2 / 1000) * 1000;
                sumRow.getCell(17).font = { name: 'Times New Roman', size: 11, bold: true };
                sumRow.getCell(17).numFmt = '#,##0';
                sumRow.getCell(17).alignment = { horizontal: 'center', vertical: 'middle' };

                for (let c = 1; c <= maxCol; c++) {
                    sumRow.getCell(c).border = {
                        top: { style: 'thin', color: { argb: 'FF9CA3AF' } },
                        bottom: { style: 'thin', color: { argb: 'FF9CA3AF' } }
                    };
                }
                currentRow++;

                // Discount
                const discountRow = worksheet.getRow(currentRow);
                discountRow.height = 22;
                discountRow.getCell(16).value = `Chiết khấu (${parseFloat(orderData.discount_percent || 0)}%):`;
                discountRow.getCell(16).font = { name: 'Times New Roman', size: 11, bold: true };
                discountRow.getCell(16).alignment = { horizontal: 'center', vertical: 'middle' };

                discountRow.getCell(17).value = -Math.round(parseFloat(orderData.discount_amount || 0) / 1000) * 1000;
                discountRow.getCell(17).font = { name: 'Times New Roman', size: 11, bold: true, color: { argb: 'FFDC2626' } };
                discountRow.getCell(17).numFmt = '#,##0';
                discountRow.getCell(17).alignment = { horizontal: 'center', vertical: 'middle' };

                for (let c = 1; c <= maxCol; c++) {
                    discountRow.getCell(c).border = {
                        top: { style: 'thin', color: { argb: 'FF9CA3AF' } },
                        bottom: { style: 'thin', color: { argb: 'FF9CA3AF' } }
                    };
                }
                currentRow++;

                // VAT
                const vatRow = worksheet.getRow(currentRow);
                vatRow.height = 22;
                vatRow.getCell(16).value = `VAT (${parseFloat(orderData.vat_percent || 0)}%):`;
                vatRow.getCell(16).font = { name: 'Times New Roman', size: 11, bold: true };
                vatRow.getCell(16).alignment = { horizontal: 'center', vertical: 'middle' };

                vatRow.getCell(17).value = Math.round(parseFloat(orderData.vat_amount || 0) / 1000) * 1000;
                vatRow.getCell(17).font = { name: 'Times New Roman', size: 11, bold: true };
                vatRow.getCell(17).numFmt = '#,##0';
                vatRow.getCell(17).alignment = { horizontal: 'center', vertical: 'middle' };

                for (let c = 1; c <= maxCol; c++) {
                    vatRow.getCell(c).border = {
                        top: { style: 'thin', color: { argb: 'FF9CA3AF' } },
                        bottom: { style: 'thin', color: { argb: 'FF9CA3AF' } }
                    };
                }
                currentRow++;

                // Additional Discount
                if (parseFloat(orderData.additional_discount_percent || 0) > 0 || parseFloat(orderData.additional_discount_amount || 0) > 0) {
                    const addDiscountRow = worksheet.getRow(currentRow);
                    addDiscountRow.height = 22;
                    addDiscountRow.getCell(16).value = `Chiết khấu thêm (${parseFloat(orderData.additional_discount_percent || 0)}%):`;
                    addDiscountRow.getCell(16).font = { name: 'Times New Roman', size: 11, bold: true };
                    addDiscountRow.getCell(16).alignment = { horizontal: 'center', vertical: 'middle' };

                    addDiscountRow.getCell(17).value = -Math.round(parseFloat(orderData.additional_discount_amount || 0) / 1000) * 1000;
                    addDiscountRow.getCell(17).font = { name: 'Times New Roman', size: 11, bold: true, color: { argb: 'FFDC2626' } };
                    addDiscountRow.getCell(17).numFmt = '#,##0';
                    addDiscountRow.getCell(17).alignment = { horizontal: 'center', vertical: 'middle' };

                    for (let c = 1; c <= maxCol; c++) {
                        addDiscountRow.getCell(c).border = {
                            top: { style: 'thin', color: { argb: 'FF9CA3AF' } },
                            bottom: { style: 'thin', color: { argb: 'FF9CA3AF' } }
                        };
                    }
                    currentRow++;
                }
                // Payment summary: TỔNG THANH TOÁN
                const remainRow = worksheet.getRow(currentRow);
                remainRow.height = 22;
                remainRow.getCell(16).value = "TỔNG THANH TOÁN:";
                remainRow.getCell(16).font = { name: 'Times New Roman', size: 11, bold: true };
                remainRow.getCell(16).alignment = { horizontal: 'center', vertical: 'middle' };

                remainRow.getCell(17).value = Math.round(parseFloat(orderData.total_amount) / 1000) * 1000;
                remainRow.getCell(17).font = { name: 'Times New Roman', size: 11, bold: true, color: { argb: 'FFDC2626' } };
                remainRow.getCell(17).numFmt = '#,##0';
                remainRow.getCell(17).alignment = { horizontal: 'center', vertical: 'middle' };

                for (let c = 1; c <= maxCol; c++) {
                    remainRow.getCell(c).border = {
                        top: { style: 'thin', color: { argb: 'FF9CA3AF' } },
                        bottom: orderData.customer_debt_info ? { style: 'thin', color: { argb: 'FF9CA3AF' } } : { style: 'double', color: { argb: 'FF1F2937' } }
                    };
                }
                currentRow++;
            } else {
                // Payment summary when no payment details
                const sumRow = worksheet.getRow(currentRow);
                sumRow.height = 22;
                sumRow.getCell(16).value = "TỔNG TIỀN HÀNG:";
                sumRow.getCell(16).font = { name: 'Times New Roman', size: 11, bold: true };
                sumRow.getCell(16).alignment = { horizontal: 'center', vertical: 'middle' };

                const subTotal2 = parseFloat(orderData.total_amount) + parseFloat(orderData.discount_amount || 0) - parseFloat(orderData.vat_amount || 0) + parseFloat(orderData.additional_discount_amount || 0);
                sumRow.getCell(17).value = Math.round(subTotal2 / 1000) * 1000;
                sumRow.getCell(17).font = { name: 'Times New Roman', size: 11, bold: true };
                sumRow.getCell(17).numFmt = '#,##0';
                sumRow.getCell(17).alignment = { horizontal: 'center', vertical: 'middle' };

                for (let c = 1; c <= maxCol; c++) {
                    sumRow.getCell(c).border = {
                        top: { style: 'thin', color: { argb: 'FF9CA3AF' } },
                        bottom: { style: 'thin', color: { argb: 'FF9CA3AF' } }
                    };
                }
                currentRow++;

                // Discount
                const discountRow = worksheet.getRow(currentRow);
                discountRow.height = 22;
                discountRow.getCell(16).value = `Chiết khấu (${parseFloat(orderData.discount_percent || 0)}%):`;
                discountRow.getCell(16).font = { name: 'Times New Roman', size: 11, bold: true };
                discountRow.getCell(16).alignment = { horizontal: 'center', vertical: 'middle' };

                discountRow.getCell(17).value = -Math.round(parseFloat(orderData.discount_amount || 0) / 1000) * 1000;
                discountRow.getCell(17).font = { name: 'Times New Roman', size: 11, bold: true, color: { argb: 'FFDC2626' } };
                discountRow.getCell(17).numFmt = '#,##0';
                discountRow.getCell(17).alignment = { horizontal: 'center', vertical: 'middle' };

                for (let c = 1; c <= maxCol; c++) {
                    discountRow.getCell(c).border = {
                        top: { style: 'thin', color: { argb: 'FF9CA3AF' } },
                        bottom: { style: 'thin', color: { argb: 'FF9CA3AF' } }
                    };
                }
                currentRow++;

                // VAT
                const vatRow = worksheet.getRow(currentRow);
                vatRow.height = 22;
                vatRow.getCell(16).value = `VAT (${parseFloat(orderData.vat_percent || 0)}%):`;
                vatRow.getCell(16).font = { name: 'Times New Roman', size: 11, bold: true };
                vatRow.getCell(16).alignment = { horizontal: 'center', vertical: 'middle' };

                vatRow.getCell(17).value = Math.round(parseFloat(orderData.vat_amount || 0) / 1000) * 1000;
                vatRow.getCell(17).font = { name: 'Times New Roman', size: 11, bold: true };
                vatRow.getCell(17).numFmt = '#,##0';
                vatRow.getCell(17).alignment = { horizontal: 'center', vertical: 'middle' };

                for (let c = 1; c <= maxCol; c++) {
                    vatRow.getCell(c).border = {
                        top: { style: 'thin', color: { argb: 'FF9CA3AF' } },
                        bottom: { style: 'thin', color: { argb: 'FF9CA3AF' } }
                    };
                }
                currentRow++;

                // Additional Discount
                if (parseFloat(orderData.additional_discount_percent || 0) > 0 || parseFloat(orderData.additional_discount_amount || 0) > 0) {
                    const addDiscountRow = worksheet.getRow(currentRow);
                    addDiscountRow.height = 22;
                    addDiscountRow.getCell(16).value = `Chiết khấu thêm (${parseFloat(orderData.additional_discount_percent || 0)}%):`;
                    addDiscountRow.getCell(16).font = { name: 'Times New Roman', size: 11, bold: true };
                    addDiscountRow.getCell(16).alignment = { horizontal: 'center', vertical: 'middle' };

                    addDiscountRow.getCell(17).value = -Math.round(parseFloat(orderData.additional_discount_amount || 0) / 1000) * 1000;
                    addDiscountRow.getCell(17).font = { name: 'Times New Roman', size: 11, bold: true, color: { argb: 'FFDC2626' } };
                    addDiscountRow.getCell(17).numFmt = '#,##0';
                    addDiscountRow.getCell(17).alignment = { horizontal: 'center', vertical: 'middle' };

                    for (let c = 1; c <= maxCol; c++) {
                        addDiscountRow.getCell(c).border = {
                            top: { style: 'thin', color: { argb: 'FF9CA3AF' } },
                            bottom: { style: 'thin', color: { argb: 'FF9CA3AF' } }
                        };
                    }
                    currentRow++;
                }

                // Payment summary: TỔNG THANH TOÁN
                const remainRow = worksheet.getRow(currentRow);
                remainRow.height = 22;
                remainRow.getCell(16).value = "TỔNG THANH TOÁN:";
                remainRow.getCell(16).font = { name: 'Times New Roman', size: 11, bold: true };
                remainRow.getCell(16).alignment = { horizontal: 'center', vertical: 'middle' };

                remainRow.getCell(17).value = Math.round(parseFloat(orderData.total_amount) / 1000) * 1000;
                remainRow.getCell(17).font = { name: 'Times New Roman', size: 11, bold: true, color: { argb: 'FFDC2626' } };
                remainRow.getCell(17).numFmt = '#,##0';
                remainRow.getCell(17).alignment = { horizontal: 'center', vertical: 'middle' };

                for (let c = 1; c <= maxCol; c++) {
                    remainRow.getCell(c).border = {
                        top: { style: 'thin', color: { argb: 'FF9CA3AF' } },
                        bottom: orderData.customer_debt_info ? { style: 'thin', color: { argb: 'FF9CA3AF' } } : { style: 'double', color: { argb: 'FF1F2937' } }
                    };
                }
                currentRow++;
            } // Close the `if (orderData.payment_details && orderData.payment_details.length > 0)` block

            currentRow = appendDebtSummary(currentRow, 17, 16, 17, null);
        }

        // Auto fit row heights by clearing custom heights, and ensure wrap text is enabled on all cells
        worksheet.eachRow((row) => {
            row.height = null;
            row.eachCell({ includeEmpty: true }, (cell) => {
                if (!cell.alignment) {
                    cell.alignment = {};
                }
                cell.alignment.wrapText = true;
                if (!cell.alignment.vertical) {
                    cell.alignment.vertical = 'middle';
                }
            });
        });

        // Specific manual auto-fit for merged customer row
        const custText = 'Khách hàng: ' + (orderData.customer_name || '');
        let custRowNumber = 8;
        let custMergedWidth = 96.5;

        if (primaryExportType === 'glass') {
            custRowNumber = 9;
            custMergedWidth = 133.6;
        } else if (primaryExportType === 'min_late') {
            custRowNumber = 8;
            custMergedWidth = 176.3;
        }

        const custRowHeight = estimateRowHeight(custText, custMergedWidth);
        worksheet.getRow(custRowNumber).height = Math.max(18, custRowHeight);
        if (primaryExportType === 'glass') {
            const worksheet2 = workbook.getWorksheet('Đặt kính');
            if (worksheet2) {
                worksheet2.getRow(9).height = Math.max(18, custRowHeight);
            }
        }

        // Specific manual auto-fit for merged address row
        const addressText = 'Địa chỉ: ' + (orderData.address || '');
        let addressRowNumber = 9;
        let addressMergedWidth = 96.5;

        if (primaryExportType === 'glass') {
            addressRowNumber = 10;
            addressMergedWidth = 133.6;
        } else if (primaryExportType === 'min_late') {
            addressRowNumber = 9;
            addressMergedWidth = 176.3;
        }

        const addressRowHeight = estimateRowHeight(addressText, addressMergedWidth);
        worksheet.getRow(addressRowNumber).height = addressRowHeight;
        if (primaryExportType === 'glass') {
            const worksheet2 = workbook.getWorksheet('Đặt kính');
            if (worksheet2) {
                worksheet2.getRow(10).height = addressRowHeight;
            }
        }

        const buffer = await workbook.xlsx.writeBuffer();
        const blob = new Blob([buffer], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
        
        if (returnBlob) {
            return blob;
        }
        
        let finalFileName = orderData.export_file_name || '';
        if (!finalFileName) {
            const isNK = orderData.is_nhap_kho || (orderData.order_code && /[._-]?NK$/i.test(orderData.order_code));
            const orderCode = (orderData.order_code || '').trim();
            if (isNK) {
                finalFileName = `Phieu_Nhap_Kho_${orderCode}.xlsx`;
            } else {
                const custName = (orderData.customer_company_name || (orderData.customer ? orderData.customer.name : '') || '').trim();
                const projName = (orderData.project_name || orderData.customer_name || '').trim();
                let parts = [];
                if (custName && projName && custName.toLowerCase() !== projName.toLowerCase()) {
                    parts.push(`${custName} (${projName})`);
                } else if (custName) {
                    parts.push(custName);
                } else if (projName) {
                    parts.push(projName);
                }
                if (orderCode) parts.push(orderCode);
                let rawName = parts.join(' ').trim();
                if (!rawName) rawName = `Bao_Gia_${orderCode || 'Don_Hang'}`;
                finalFileName = rawName.replace(/[/\\:*?"<>|]/g, '').replace(/\s+/g, ' ').trim() + '.xlsx';
            }
        }
        if (!finalFileName.endsWith('.xlsx')) {
            finalFileName += '.xlsx';
        }
        saveAs(blob, finalFileName);
    } catch (error) {
        console.error("Export error", error);
        if (!returnBlob) {
            alert("Có lỗi xảy ra khi xuất file Excel: " + error.message);
        }
        throw error;
    } finally {
        if (!returnBlob && btn) {
            btn.disabled = false;
            btn.innerHTML = originalHtml;
        }
    }
}

async function getLogoBase64(url) {
    try {
        const response = await fetch(url);
        const blob = await response.blob();
        return new Promise((resolve, reject) => {
            const reader = new FileReader();
            reader.onloadend = () => resolve(reader.result.split(',')[1]);
            reader.onerror = reject;
            reader.readAsDataURL(blob);
        });
    } catch (e) {
        console.error("Failed to load logo", e);
        return null;
    }
}

window.getOrderExportFileName = function(orderData) {
    if (orderData.export_file_name) {
        return orderData.export_file_name.endsWith('.xlsx') ? orderData.export_file_name : `${orderData.export_file_name}.xlsx`;
    }
    const isNK = orderData.is_nhap_kho || (orderData.order_code && /[._-]?NK$/i.test(orderData.order_code));
    const orderCode = (orderData.order_code || '').trim();
    if (isNK) {
        return `Phieu_Nhap_Kho_${orderCode}.xlsx`;
    }
    const custName = (orderData.customer_company_name || (orderData.customer ? orderData.customer.name : '') || '').trim();
    const projName = (orderData.project_name || orderData.customer_name || '').trim();
    let parts = [];
    if (custName && projName && custName.toLowerCase() !== projName.toLowerCase()) {
        parts.push(`${custName} (${projName})`);
    } else if (custName) {
        parts.push(custName);
    } else if (projName) {
        parts.push(projName);
    }
    if (orderCode) parts.push(orderCode);
    let rawName = parts.join(' ').trim();
    if (!rawName) rawName = `Bao_Gia_${orderCode || 'Don_Hang'}`;
    return rawName.replace(/[/\\:*?"<>|]/g, '').replace(/\s+/g, ' ').trim() + '.xlsx';
};

// Expose globally for Vite-compiled modules
window.exportToExcel = exportToExcel;

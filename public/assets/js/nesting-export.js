function isSupportedNestingType(type) {
    if (!type) return false;
    const t = String(type).trim().toLowerCase();
    return ['acrylic', 'min_late', 'flywood', 'plywood', 'lic'].includes(t);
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

function parseMullionMillingDetails(itemName) {
    const res = {
        offsetLeft: null, offsetRight: null, offsetTop: null, offsetBottom: null,
        millLeft: null, millRight: null, millTop: null, millBottom: null,
        millWidth: null, millDepth: null
    };
    if (!itemName) return res;

    const nameLower = itemName.toLowerCase();
    // Regex to match e.g. "kính đố 70 hèm s5r10" or "kính đố 70 hèm s5 r10"
    const match = nameLower.match(/kính\s+đố\s+(\d+)\s+hèm\s+s(\d+)r(\d+)/)
               || nameLower.match(/kính\s+đố\s+(\d+)\s+hèm\s+s(\d+)\s+r(\d+)/);

    if (match) {
        const border = parseInt(match[1]); // e.g. 70
        const depth = parseInt(match[2]);  // e.g. 5
        const width = parseInt(match[3]);  // e.g. 10

        res.offsetLeft = border;
        res.offsetRight = border;
        res.offsetTop = border;
        res.offsetBottom = border;

        const millOffset = border - width;
        res.millLeft = millOffset;
        res.millRight = millOffset;
        res.millTop = millOffset;
        res.millBottom = millOffset;

        res.millWidth = width;
        res.millDepth = (depth === 5) ? 6 : depth; // standard depth adjustment for s5 in sample is 6
    }
    return res;
}

/**
 * Lấy tên vật liệu cho Nesting: lấy trực tiếp tên vật tư (supply_name), không ghép thêm mã màu phía trước.
 */
function getMaterialName(supply) {
    if (!supply) return '';
    const name = (supply.supply_name || '').trim();
    if (name) {
        return name;
    }
    return (supply.order_supply_code || '').trim();
}

/**
 * Rút gọn Tên khách hàng (chỉ lấy Tên KH + Mã KH nếu có, không kèm Tên công trình)
 * Cột "Đơn hàng" đã có Tên công trình nên cột "Sản phẩm" chỉ cần Tên KH.
 */
function getShortCustomerName(data, projectName) {
    if (!data) return '';
    if (data.customer_short_name && String(data.customer_short_name).trim() !== '') {
        return String(data.customer_short_name).trim();
    }
    if (data.customer_company_name && String(data.customer_company_name).trim() !== '') {
        const cName = String(data.customer_company_name).trim();
        const cCode = data.customer_code ? String(data.customer_code).trim() : '';
        return cCode ? `${cName} (${cCode})` : cName;
    }
    let raw = String(data.customer_name || data.full_customer_display || '').trim();
    if (!raw) return '';

    const proj = String(projectName || data.project_name || '').trim();
    if (proj) {
        const escapedProj = proj.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        const regex = new RegExp(`\\s*\\(${escapedProj}\\)$`, 'i');
        raw = raw.replace(regex, '').trim();
    }
    return raw;
}

/**
 * Build one BAZIS-PM nesting workbook and trigger download.
 * @param {Object} orderData   - Full order export data (window.orderExportData)
 * @param {Array}  suppliesData - Filtered supplies (each with their .items subset)
 * @param {string} filename    - Output .xlsx filename
 * @param {boolean|null} includeDc - Có xuất kèm Sheet Stock boards (Kho DC) hay không. Mặc định tự động: false nếu là file phào, true nếu là file nesting thường.
 */
async function generateNestingWorkbook(orderData, suppliesData, filename, includeDc = null) {
    const hasItems = suppliesData.some(s => s.items && s.items.length > 0);
    if (!hasItems) {
        console.warn(`[Nesting] No items for "${filename}", skipping.`);
        return null;
    }

    const wb = new ExcelJS.Workbook();
    const wsName = 'Panels for cutting';
    const ws = wb.addWorksheet(wsName);

    const thinBorder = {
        top: { style: 'thin', color: { argb: 'FFD1D5DB' } },
        left: { style: 'thin', color: { argb: 'FFD1D5DB' } },
        bottom: { style: 'thin', color: { argb: 'FFD1D5DB' } },
        right: { style: 'thin', color: { argb: 'FFD1D5DB' } }
    };
    const hdrFill = {
        type: 'pattern', pattern: 'solid',
        fgColor: { argb: 'FFF79646' }
    };

    // Column widths
    [
        ['A', 8], ['B', 30], ['C', 22], ['D', 26], ['E', 35], ['F', 52],
        ['G', 10], ['H', 10], ['I', 8], ['J', 14], ['K', 10],
        ['L', 16], ['M', 16], ['N', 16], ['O', 16],
        ['P', 14], ['Q', 14], ['R', 14], ['S', 14],
        ['T', 22],
        ['U', 20], ['V', 20], ['W', 20], ['X', 20],
        ['Y', 18], ['Z', 18], ['AA', 18], ['AB', 18], ['AC', 14], ['AD', 14],
        ['AE', 18], ['AF', 18], ['AG', 18], ['AH', 18], ['AI', 14], ['AJ', 14]
    ].forEach(([col, w]) => { ws.getColumn(col).width = w; });

    // Row 1 – Vietnamese headers (exact sample column order)
    const viHdr = [
        'Cắt', 'Sản phẩm', 'Đơn hàng', 'STT', 'Tên', 'Vật liệu',
        'Dài', 'Rộng', 'Dày', 'Chiều vân', 'Số lượng',
        'Kí hiệu nẹp L1', 'Kí hiệu nẹp L2', 'Kí hiệu nẹp W1', 'Kí hiệu nẹp W2',
        'Dày nẹp L1', 'Dày nẹp L2', 'Dày nẹp W1', 'Dày nẹp W2',
        'Ghi chú',
        'Bao trong-Dịch trái', 'Bao trong-Dịch phải', 'Bao trong-Dịch trên', 'Bao trong-Dịch dưới',
        'Xoi-Dịch trái-1', 'Xoi-Dịch phải-1', 'Xoi-Dịch trên-1', 'Xoi-Dịch dưới-1',
        'Xoi-Rộng-1', 'Xoi-Sâu-1',
        'Xoi-Dịch trái-2', 'Xoi-Dịch phải-2', 'Xoi-Dịch trên-2', 'Xoi-Dịch dưới-2',
        'Xoi-Rộng-2', 'Xoi-Sâu-2'
    ];
    const r1 = ws.getRow(1);
    r1.height = 20;
    viHdr.forEach((h, i) => {
        const c = r1.getCell(i + 1);
        c.value = h;
        c.font = { name: 'Times New Roman', size: 11, bold: true };
        c.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
        c.fill = hdrFill;
        c.border = thinBorder;
    });

    // Row 2 – English headers
    const enHdr = [
        'Cutting', 'Product Name', 'Order', 'Order Number', 'Detail Name', 'Material',
        'Height', 'Width', 'Thickness', 'Texture Orientation', 'Quantity',
        'Edge Banding L1', 'Edge Banding L2', 'Edge Banding W1', 'Edge Banding W2',
        'L1 Thickness', 'L2 Thickness', 'W1 Thickness', 'W2 Thickness',
        'Note',
        'Internal Cutting Left Offset', 'Internal Cutting Right Offset',
        'Internal Cutting Top Offset', 'Internal Cutting Bottom Offset',
        'Milling Left Offset 1', 'Milling Right Offset 1',
        'Milling Top Offset 1', 'Milling Bottom Offset 1',
        'Milling Width 1', 'Milling Depth 1',
        'Milling Left Offset 2', 'Milling Right Offset 2',
        'Milling Top Offset 2', 'Milling Bottom Offset 2',
        'Milling Width 2', 'Milling Depth 2'
    ];
    const r2 = ws.getRow(2);
    r2.height = 20;
    enHdr.forEach((h, i) => {
        const c = r2.getCell(i + 1);
        c.value = h;
        c.font = { name: 'Times New Roman', size: 11, bold: true };
        c.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
        c.fill = hdrFill;
        c.border = thinBorder;
    });

    // Data rows
    let rowIdx = 3;
    const projectLabel = (orderData.project_name && String(orderData.project_name).trim() !== '')
        ? orderData.project_name.trim()
        : (orderData.order_code || '');
    const custLabel = getShortCustomerName(orderData, projectLabel);
    const orderLabel = orderData.order_code || '';

    suppliesData.forEach(supply => {
        (supply.items || []).forEach(item => {
            const h = parseFloat((parseFloat(item.height) || 0).toFixed(2));
            const w = parseFloat((parseFloat(item.width) || 0).toFixed(2));

            // Determine edge banding:
            let edgeL1 = 'T', edgeL2 = 'T', edgeW1 = 'T', edgeW2 = 'T';
            if (item.edge_gluing && typeof item.edge_gluing === 'object') {
                edgeL1 = (item.edge_gluing.height_1 || '').trim().toUpperCase();
                edgeL2 = (item.edge_gluing.height_2 || '').trim().toUpperCase();
                edgeW1 = (item.edge_gluing.width_1 || '').trim().toUpperCase();
                edgeW2 = (item.edge_gluing.width_2 || '').trim().toUpperCase();
            } else {
                // Default / Acrylic logic: 'Vát XXX' → if XXX ≈ W → W2='V', if ≈ H → L2='V'
                const bevelText = (item.edge_bevel || item.bevel || '').replace(/[^0-9.]/g, '');
                const bevelVal = parseFloat(bevelText) || 0;
                if (bevelVal > 0) {
                    if (Math.abs(bevelVal - h) < 1) {
                        edgeL2 = 'V';   // bevel on the Height/Dài side
                    } else {
                        edgeW2 = 'V';   // bevel on the Width/Rộng side (default)
                    }
                }
            }

            // Parse Mullion/Milling Details:
            // Prefer saved DB values; fall back to regex parser for legacy records.
            const hasDbParams = (item.offset_left !== null && item.offset_left !== undefined);
            let milling;
            if (hasDbParams) {
                milling = {
                    offsetLeft:   item.offset_left,
                    offsetRight:  item.offset_right,
                    offsetTop:    item.offset_top,
                    offsetBottom: item.offset_bottom,
                    millLeft:     item.mill_left,
                    millRight:    item.mill_right,
                    millTop:      item.mill_top,
                    millBottom:   item.mill_bottom,
                    millWidth:    item.mill_width,
                    millDepth:    item.mill_depth,
                    millLeft2:    item.mill_left_2,
                    millRight2:   item.mill_right_2,
                    millTop2:     item.mill_top_2,
                    millBottom2:  item.mill_bottom_2,
                    millWidth2:   item.mill_width_2,
                    millDepth2:   item.mill_depth_2,
                };
            } else {
                const parsed = parseMullionMillingDetails(getItemNoteText(item) || item.product_name || '');
                milling = {
                    ...parsed,
                    millLeft2: null, millRight2: null, millTop2: null,
                    millBottom2: null, millWidth2: null, millDepth2: null,
                };
            }

            const qty = parseInt(item.quantity) || 1;
            const codes = item.product_codes || [];

            for (let i = 0; i < qty; i++) {
                const sttCode = codes[i] || item.product_code || '';

                const row = ws.getRow(rowIdx++);
                row.height = 18;

                const itemProject = (item.project_name && String(item.project_name).trim() !== '')
                    ? item.project_name.trim()
                    : ((supply.project_name && String(supply.project_name).trim() !== '')
                        ? supply.project_name.trim()
                        : projectLabel);

                const itemCust = getShortCustomerName(item, itemProject)
                    || getShortCustomerName(supply, itemProject)
                    || custLabel;

                const vals = [
                    'V',                                                      // A Cắt
                    itemCust,                                                 // B Sản phẩm (Chỉ Tên KH)
                    itemProject,                                              // C Đơn hàng (Tên công trình)
                    sttCode,                                                  // D STT
                    getItemNoteText(item) || '.', // E Tên (Detail Name) - Lấy từ Ghi chú hoặc CNC (trống thì điền '.')
                    getMaterialName(supply),                                  // F Vật liệu: [Mã màu không hậu tố] [Tên vật liệu]
                    h,                                                        // G Dài
                    w,                                                        // H Rộng
                    (function() {
                        const thick = parseFloat(item.thickness);
                        const isAcrylic = (orderData.type && String(orderData.type).toLowerCase() === 'acrylic');
                        if (isAcrylic) {
                            if (!isNaN(thick)) {
                                return parseFloat((thick + 2).toFixed(2));
                            }
                            return 21;
                        }
                        if (!isNaN(thick) && thick > 0) {
                            return parseFloat(thick.toFixed(2));
                        }
                        return 17;
                    })(), // I Dày (+2 mm cho Acrylic, giữ nguyên cho Min-late/Flywood)
                    (function() {
                        const gd = String(item.grain_direction || item.direction || '').trim();
                        if (gd === '0' || gd === '' || gd === 'Không vân' || gd === '—') return 0;
                        return 2;
                    })(), // J Chiều vân (0 or empty -> 0, other -> 2)
                    1,                                                        // K Số lượng (always 1 per expanded sheet row)
                    edgeL1, edgeL2, edgeW1, edgeW2,                         // L M N O Nẹp
                    (edgeL1 ? 0.00001 : null), (edgeL2 ? 0.00001 : null),
                    (edgeW1 ? 0.00001 : null), (edgeW2 ? 0.00001 : null),   // P Q R S Dày nẹp
                    item.edge_bevel || (item.bevel ? ('Vát ' + item.bevel) : '') || '', // T Ghi chú
                    milling.offsetLeft, milling.offsetRight, milling.offsetTop, milling.offsetBottom, // U-X Bao trong
                    milling.millLeft, milling.millRight, milling.millTop, milling.millBottom,         // Y-AB Xoi 1
                    milling.millWidth, milling.millDepth,                                             // AC-AD Rộng/Sâu 1
                    milling.millLeft2 ?? null, milling.millRight2 ?? null,
                    milling.millTop2 ?? null, milling.millBottom2 ?? null,
                    milling.millWidth2 ?? null, milling.millDepth2 ?? null   // AE-AJ Xoi 2
                ];

                vals.forEach((v, idx) => {
                    const cell = row.getCell(idx + 1);
                    cell.value = (v === null) ? null : v;
                    cell.font = { name: 'Times New Roman', size: 11 };
                    cell.alignment = { horizontal: 'center', vertical: 'middle' };
                });
                // Left-align name & material
                row.getCell(5).alignment = { horizontal: 'left', vertical: 'middle' };
                row.getCell(6).alignment = { horizontal: 'left', vertical: 'middle' };
            }
        });
    });

    // Sheet 2: Stock boards (từ Kho DC) - Chỉ xuất cho file Nesting thường, BỎ ở file Phào
    const isPhaoFile = filename.toLowerCase().includes('phao');
    const shouldIncludeDc = (includeDc !== null) ? Boolean(includeDc) : !isPhaoFile;

    if (shouldIncludeDc) {
        const wsDc = wb.addWorksheet('Stock boards', {
            views: [{ showGridLines: true }]
        });

        // 6 cột theo chuẩn nesting: Material, Texture, Height, Width, Amount, Note
        const dcCols = [
            { col: 'A', width: 34 }, // Material
            { col: 'B', width: 14 }, // Texture
            { col: 'C', width: 14 }, // Height
            { col: 'D', width: 14 }, // Width
            { col: 'E', width: 14 }, // Amount
            { col: 'F', width: 28 }, // Note
        ];
        dcCols.forEach(c => { wsDc.getColumn(c.col).width = c.width; });

        // Dòng 1: Tiêu đề cột
        const dcHeaders = [
            'Material',
            'Texture',
            'Height',
            'Width',
            'Amount',
            'Note'
        ];
        const r1Dc = wsDc.getRow(1);
        r1Dc.height = 24;
        dcHeaders.forEach((h, i) => {
            const cell = r1Dc.getCell(i + 1);
            cell.value = h;
            cell.font = { name: 'Times New Roman', size: 11, bold: true };
            cell.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
            cell.fill = hdrFill;
            cell.border = thinBorder;
        });

        const rawDcMatches = orderData.dc_stock_matches || [];
        const seenCurDc = new Set();
        const dcMatches = [];
        rawDcMatches.forEach(m => {
            const key = m.dc_id
                ? `id_${m.dc_id}`
                : `${m.dc_board_code}_${m.dc_height}_${m.dc_width}_${m.dc_location}_${m.dc_note || ''}`;
            if (!seenCurDc.has(key)) {
                seenCurDc.add(key);
                dcMatches.push(m);
            }
        });
        let curDcRow = 2;

        if (dcMatches.length > 0) {
            dcMatches.forEach(m => {
                const row = wsDc.getRow(curDcRow);
                row.height = 20;

                // 1. Material
                const matName = getMaterialName({ order_supply_code: m.supply_code, supply_name: m.supply_name }) || m.supply_name || '—';
                row.getCell(1).value = matName;
                row.getCell(1).alignment = { horizontal: 'left', vertical: 'middle' };

                // 2. Texture: strictly 0 hoặc 2
                const gdVal = (m.grain_direction === 2 || m.grain_direction === '2' || m.grain_direction === 'Vân dọc' || m.grain_direction === 'Vân ngang') ? 2 : 0;
                row.getCell(2).value = gdVal;
                row.getCell(2).alignment = { horizontal: 'center', vertical: 'middle' };

                // 3. Height
                row.getCell(3).value = parseInt(m.dc_height) || 0;
                row.getCell(3).numFmt = '#,##0';
                row.getCell(3).alignment = { horizontal: 'right', vertical: 'middle' };

                // 4. Width
                row.getCell(4).value = parseInt(m.dc_width) || 0;
                row.getCell(4).numFmt = '#,##0';
                row.getCell(4).alignment = { horizontal: 'right', vertical: 'middle' };

                // 5. Amount
                row.getCell(5).value = parseInt(m.dc_quantity) || 1;
                row.getCell(5).numFmt = '#,##0';
                row.getCell(5).alignment = { horizontal: 'center', vertical: 'middle' };

                // 6. Note (chỉ chứa [Vị trí] để dễ nhận diện trong xưởng, không kèm chi tiết loại ván phía sau)
                const rawLoc = (m.dc_location && m.dc_location !== '—') ? m.dc_location.trim() : '';
                const noteVal = rawLoc
                    ? (rawLoc.startsWith('[') && rawLoc.endsWith(']') ? rawLoc : `[${rawLoc}]`)
                    : '';
                row.getCell(6).value = noteVal;
                row.getCell(6).alignment = { horizontal: 'left', vertical: 'middle' };

                for (let c = 1; c <= 6; c++) {
                    const cell = row.getCell(c);
                    cell.font = { name: 'Times New Roman', size: 11 };
                    cell.border = thinBorder;
                }

                curDcRow++;
            });
        }
    }

    const buf = await wb.xlsx.writeBuffer();
    const blob = new Blob([buf], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
    return blob;
}

/**
 * Export two nesting files for an acrylic order:
 *  - Nesting      : items where BOTH height >= 60 AND width >= 60
 *  - Nesting Phào : items where height < 60 OR width < 60
 * 
 * @param {Object} customData - Optional order data object. Defaults to window.orderExportData.
 * @param {boolean} returnBlobs - If true, returns Array of { fileName, blob }. Defaults to false.
 */
async function exportNestingFiles(customData = null, returnBlobs = false) {
    const orderData = customData || window.orderExportData;
    if (!orderData || !isSupportedNestingType(orderData.type)) {
        if (!customData) {
            alert('Chức năng xuất nesting chỉ dành cho đơn acrylic, minlate hoặc flywood.');
        }
        return returnBlobs ? [] : null;
    }

    const nestingSupplies = [];
    const phaoSupplies = [];
    const shortCust = getShortCustomerName(orderData, orderData.project_name);

    (orderData.supplies || []).forEach(supply => {
        const allItems = supply.items || [];
        const nestItems = allItems.filter(i => !isLaborItem(i) && (parseFloat(i.height) || 0) >= 60 && (parseFloat(i.width) || 0) >= 60);
        const phaoItems = allItems.filter(i => !isLaborItem(i) && (parseFloat(i.height) || 0) > 0 && (parseFloat(i.width) || 0) > 0 && ((parseFloat(i.height) || 0) < 60 || (parseFloat(i.width) || 0) < 60));

        if (nestItems.length) nestingSupplies.push({
            ...supply,
            order_code: orderData.order_code,
            customer_name: shortCust || orderData.customer_name,
            customer_short_name: shortCust,
            customer_company_name: orderData.customer_company_name,
            customer_code: orderData.customer_code,
            project_name: orderData.project_name || '',
            items: nestItems
        });
        if (phaoItems.length) phaoSupplies.push({
            ...supply,
            order_code: orderData.order_code,
            customer_name: shortCust || orderData.customer_name,
            customer_short_name: shortCust,
            customer_company_name: orderData.customer_company_name,
            customer_code: orderData.customer_code,
            project_name: orderData.project_name || '',
            items: phaoItems
        });
    });

    const code = orderData.order_code || 'DH';
    const nestingFilename = `Nesting-${code}.xlsx`;
    const phaoFilename = `Nesting-Phao-${code}.xlsx`;

    const nestingBlob = await generateNestingWorkbook(orderData, nestingSupplies, nestingFilename, true);
    const phaoBlob = await generateNestingWorkbook(orderData, phaoSupplies, phaoFilename, false);

    if (returnBlobs) {
        const files = [];
        if (nestingBlob) files.push({ fileName: nestingFilename, blob: nestingBlob });
        if (phaoBlob) files.push({ fileName: phaoFilename, blob: phaoBlob });
        return files;
    }

    if (nestingBlob) {
        saveAs(nestingBlob, nestingFilename);
    }
    if (phaoBlob) {
        saveAs(phaoBlob, phaoFilename);
    }
}

/**
 * Xuất 2 file Nesting gộp cho toàn bộ Lệnh sản xuất (gồm nhiều đơn hàng Acrylic ghép lại)
 */
async function exportManufactureNestingFiles(moCode, ordersData) {
    if (!ordersData || !ordersData.length) {
        alert('Lệnh sản xuất này không có đơn hàng nào phù hợp để xuất Nesting.');
        return;
    }

    const nestingSupplies = [];
    const phaoSupplies = [];

    ordersData.forEach(orderData => {
        if (!isSupportedNestingType(orderData.type) || !orderData.supplies) return;
        const shortCust = getShortCustomerName(orderData, orderData.project_name);
        orderData.supplies.forEach(supply => {
            const allItems = supply.items || [];
            // Gắn thông tin đơn hàng và khách hàng vào từng item/supply
            const enrichedItems = allItems.map(item => ({
                ...item,
                order_code: orderData.order_code,
                customer_name: shortCust || orderData.customer_name,
                customer_short_name: shortCust,
                customer_company_name: orderData.customer_company_name,
                customer_code: orderData.customer_code,
                project_name: orderData.project_name || ''
            }));

            const nestItems = enrichedItems.filter(i => !isLaborItem(i) && (parseFloat(i.height) || 0) >= 60 && (parseFloat(i.width) || 0) >= 60);
            const phaoItems = enrichedItems.filter(i => !isLaborItem(i) && (parseFloat(i.height) || 0) > 0 && (parseFloat(i.width) || 0) > 0 && ((parseFloat(i.height) || 0) < 60 || (parseFloat(i.width) || 0) < 60));

            if (nestItems.length) nestingSupplies.push({
                ...supply,
                order_code: orderData.order_code,
                customer_name: shortCust || orderData.customer_name,
                customer_short_name: shortCust,
                customer_company_name: orderData.customer_company_name,
                customer_code: orderData.customer_code,
                project_name: orderData.project_name || '',
                items: nestItems
            });
            if (phaoItems.length) phaoSupplies.push({
                ...supply,
                order_code: orderData.order_code,
                customer_name: shortCust || orderData.customer_name,
                customer_short_name: shortCust,
                customer_company_name: orderData.customer_company_name,
                customer_code: orderData.customer_code,
                project_name: orderData.project_name || '',
                items: phaoItems
            });
        });
    });

    if (nestingSupplies.length === 0 && phaoSupplies.length === 0) {
        alert('Không tìm thấy tấm nào trong các đơn hàng của lệnh này.');
        return;
    }

    const dummyOrder = Object.assign({}, ordersData[0] || {});
    // Tổng hợp dc_stock_matches từ toàn bộ các đơn hàng trong lệnh sản xuất
    const allDcMatches = [];
    const seenDcKeys = new Set();
    ordersData.forEach(od => {
        (od.dc_stock_matches || []).forEach(m => {
            const key = m.dc_id
                ? `id_${m.dc_id}`
                : `${m.dc_board_code}_${m.dc_height}_${m.dc_width}_${m.dc_location}_${m.dc_note || ''}`;
            if (!seenDcKeys.has(key)) {
                seenDcKeys.add(key);
                allDcMatches.push(m);
            }
        });
    });
    dummyOrder.dc_stock_matches = allDcMatches;

    const code = moCode || 'LSX';
    const nestingBlob = await generateNestingWorkbook(dummyOrder, nestingSupplies, `Nesting-${code}.xlsx`, true);
    const phaoBlob = await generateNestingWorkbook(dummyOrder, phaoSupplies, `Nesting-Phao-${code}.xlsx`, false);

    if (nestingBlob) {
        saveAs(nestingBlob, `Nesting-${code}.xlsx`);
    }
    if (phaoBlob) {
        saveAs(phaoBlob, `Nesting-Phao-${code}.xlsx`);
    }
}

/**
 * Xuất Nesting khi chọn nhiều đơn:
 *  - GỘP TOÀN BỘ tấm Nesting (>= 60x60) của TẤT CẢ các đơn vào 1 file Nesting duy nhất (hoặc theo mã đơn nếu chỉ chọn 1 đơn)
 *  - GỘP TOÀN BỘ tấm phào (< 60) của TẤT CẢ các đơn vào 1 file Nesting Phào duy nhất
 *  - Sheet Kho DC tổng hợp toàn bộ các đơn
 *
 * @param {Array} ordersData - Danh sách data các đơn hàng
 * @param {boolean} returnBlobs - Nếu true, trả về mảng các { fileName, blob }
 */
async function exportBulkNestingFiles(ordersData, returnBlobs = false) {
    if (!ordersData || !ordersData.length) {
        return returnBlobs ? [] : null;
    }

    const validOrders = ordersData.filter(o => isSupportedNestingType(o.type));
    if (!validOrders.length) {
        if (!returnBlobs) alert('Không có đơn hàng nào (Acrylic, Min-late, Flywood) trong các đơn đã chọn.');
        return returnBlobs ? [] : null;
    }

    const files = [];

    const allNestingSupplies = [];
    const allPhaoSupplies = [];
    const allDcMatches = [];
    const seenDcKeys = new Set();

    validOrders.forEach(orderData => {
        const shortCust = getShortCustomerName(orderData, orderData.project_name);
        // Thu thập Kho DC
        (orderData.dc_stock_matches || []).forEach(m => {
            const key = m.dc_id
                ? `id_${m.dc_id}`
                : `${m.dc_board_code}_${m.dc_height}_${m.dc_width}_${m.dc_location}_${m.dc_note || ''}`;
            if (!seenDcKeys.has(key)) {
                seenDcKeys.add(key);
                allDcMatches.push(m);
            }
        });

        // Thu thập vật tư và các tấm
        (orderData.supplies || []).forEach(supply => {
            const allItems = supply.items || [];
            // Gắn thông tin đơn hàng và khách hàng vào từng item
            const enrichedItems = allItems.map(item => ({
                ...item,
                order_code: orderData.order_code,
                customer_name: shortCust || orderData.customer_name,
                customer_short_name: shortCust,
                customer_company_name: orderData.customer_company_name,
                customer_code: orderData.customer_code,
                project_name: orderData.project_name || ''
            }));

            const nestItems = enrichedItems.filter(i => !isLaborItem(i) && (parseFloat(i.height) || 0) >= 60 && (parseFloat(i.width) || 0) >= 60);
            const phaoItems = enrichedItems.filter(i => !isLaborItem(i) && (parseFloat(i.height) || 0) > 0 && (parseFloat(i.width) || 0) > 0 && ((parseFloat(i.height) || 0) < 60 || (parseFloat(i.width) || 0) < 60));

            if (nestItems.length > 0) {
                allNestingSupplies.push({
                    ...supply,
                    order_code: orderData.order_code,
                    customer_name: shortCust || orderData.customer_name,
                    customer_short_name: shortCust,
                    customer_company_name: orderData.customer_company_name,
                    customer_code: orderData.customer_code,
                    project_name: orderData.project_name || '',
                    items: nestItems
                });
            }

            if (phaoItems.length > 0) {
                allPhaoSupplies.push({
                    ...supply,
                    order_code: orderData.order_code,
                    customer_name: shortCust || orderData.customer_name,
                    customer_short_name: shortCust,
                    customer_company_name: orderData.customer_company_name,
                    customer_code: orderData.customer_code,
                    project_name: orderData.project_name || '',
                    items: phaoItems
                });
            }
        });
    });

    // Gom các nhóm vật tư cùng tên/mã vật liệu lại với nhau để khi xuất Excel ra cùng 1 block vật liệu
    const groupSuppliesByMaterial = (suppliesList) => {
        const grouped = [];
        const map = new Map();
        suppliesList.forEach(s => {
            const matName = getMaterialName(s);
            const key = (matName || 'VatTu').toLowerCase();
            if (!map.has(key)) {
                const cloned = { ...s, items: [...s.items] };
                map.set(key, cloned);
                grouped.push(cloned);
            } else {
                map.get(key).items.push(...s.items);
            }
        });
        return grouped;
    };

    const finalNestingSupplies = groupSuppliesByMaterial(allNestingSupplies);
    const finalPhaoSupplies = groupSuppliesByMaterial(allPhaoSupplies);

    // 1. Gộp TOÀN BỘ tấm Nesting chính (>= 60x60) của TẤT CẢ các đơn vào 1 file Nesting duy nhất
    if (finalNestingSupplies.length > 0) {
        const firstCust = validOrders.length === 1 ? getShortCustomerName(validOrders[0], validOrders[0].project_name) : 'Nhiều khách hàng';
        const dummyOrder = {
            order_code: validOrders.length === 1 ? (validOrders[0].order_code || 'DH') : 'GOP',
            customer_name: firstCust,
            customer_short_name: firstCust,
            customer_company_name: validOrders.length === 1 ? (validOrders[0].customer_company_name || '') : '',
            customer_code: validOrders.length === 1 ? (validOrders[0].customer_code || '') : '',
            project_name: validOrders.length === 1 ? (validOrders[0].project_name || '') : 'Nhiều công trình',
            dc_stock_matches: allDcMatches
        };

        let nestingFilename = '';
        if (validOrders.length === 1) {
            nestingFilename = `Nesting-${validOrders[0].order_code || 'DH'}.xlsx`;
        } else if (validOrders.length <= 3) {
            const codesStr = validOrders.map(o => o.order_code).filter(Boolean).join('_');
            nestingFilename = `Nesting-Gop-${codesStr}.xlsx`;
        } else {
            const firstCode = validOrders[0].order_code || 'DH';
            const lastCode = validOrders[validOrders.length - 1].order_code || 'DH';
            nestingFilename = `Nesting-Gop-${firstCode}_den_${lastCode}.xlsx`;
        }

        const nestingBlob = await generateNestingWorkbook(dummyOrder, finalNestingSupplies, nestingFilename);
        if (nestingBlob) {
            files.push({ fileName: nestingFilename, blob: nestingBlob });
        }
    }

    // 2. Gộp TOÀN BỘ tấm phào (< 60) của TẤT CẢ các đơn vào 1 file Nesting Phào duy nhất
    if (finalPhaoSupplies.length > 0) {
        const firstCust = validOrders.length === 1 ? getShortCustomerName(validOrders[0], validOrders[0].project_name) : 'Nhiều khách hàng';
        const dummyOrder = {
            order_code: validOrders.length === 1 ? (validOrders[0].order_code || 'DH') : 'GOP-PHAO',
            customer_name: firstCust,
            customer_short_name: firstCust,
            customer_company_name: validOrders.length === 1 ? (validOrders[0].customer_company_name || '') : '',
            customer_code: validOrders.length === 1 ? (validOrders[0].customer_code || '') : '',
            project_name: validOrders.length === 1 ? (validOrders[0].project_name || '') : 'Nhiều công trình',
            dc_stock_matches: [] // Bỏ DC ở file phào
        };

        let phaoFilename = '';
        if (validOrders.length === 1) {
            phaoFilename = `Nesting-Phao-${validOrders[0].order_code || 'DH'}.xlsx`;
        } else if (validOrders.length <= 3) {
            const codesStr = validOrders.map(o => o.order_code).filter(Boolean).join('_');
            phaoFilename = `Nesting-Phao-Gop-${codesStr}.xlsx`;
        } else {
            const firstCode = validOrders[0].order_code || 'DH';
            const lastCode = validOrders[validOrders.length - 1].order_code || 'DH';
            phaoFilename = `Nesting-Phao-Gop-${firstCode}_den_${lastCode}.xlsx`;
        }

        const phaoBlob = await generateNestingWorkbook(dummyOrder, finalPhaoSupplies, phaoFilename, false);
        if (phaoBlob) {
            files.push({ fileName: phaoFilename, blob: phaoBlob });
        }
    }

    if (returnBlobs) {
        return files;
    }

    for (const f of files) {
        saveAs(f.blob, f.fileName);
    }
    return files;
}

window.generateNestingWorkbook = generateNestingWorkbook;
window.exportNestingFiles = exportNestingFiles;
window.exportBulkNestingFiles = exportBulkNestingFiles;
window.exportManufactureNestingFiles = exportManufactureNestingFiles;

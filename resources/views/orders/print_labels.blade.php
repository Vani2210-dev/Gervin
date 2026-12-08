<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>In tem tấm - {{ $order->order_code }}</title>
    <style id="label-page-size-style">
        @page {
            size: 80mm 80mm;
            margin: 0;
        }
    </style>
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        html,
        body {
            background: #f1f5f9;
            color: #000000;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        /* ── Toolbar (hidden when printing) ── */
        .print-toolbar {
            position: sticky;
            top: 0;
            z-index: 100;
            background: #ffffff;
            border-bottom: 1px solid #cbd5e1;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.08);
            padding: 12px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 20px;
        }

        .print-toolbar__left {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .print-toolbar__title {
            font-size: 16px;
            font-weight: 800;
            color: #0f172a;
        }

        .print-toolbar__badge {
            font-size: 12px;
            font-weight: 700;
            padding: 3px 10px;
            border-radius: 9999px;
            background: #e0f2fe;
            color: #0369a1;
            border: 1px solid #bae6fd;
        }

        .print-toolbar__controls {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .toolbar-input,
        .toolbar-select {
            height: 34px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 0 10px;
            font-size: 12.5px;
            color: #0f172a;
            background: #ffffff;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            height: 34px;
            padding: 0 14px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            border: 1px solid transparent;
        }

        .btn-primary {
            background: #2563eb;
            color: #ffffff;
        }

        .btn-primary:hover {
            background: #1d4ed8;
        }

        .btn-light {
            background: #f8fafc;
            color: #334155;
            border-color: #cbd5e1;
        }

        .btn-light:hover {
            background: #e2e8f0;
        }

        /* ── Labels Canvas ── */
        .labels-grid {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 16px;
            padding: 0 16px 40px;
            max-width: 1280px;
            margin: 0 auto;
        }

        .label-wrapper {
            position: relative;
        }

        .label-single-print-btn {
            position: absolute;
            top: 6px;
            right: 6px;
            z-index: 10;
            font-size: 11px;
            font-weight: 700;
            padding: 3px 8px;
            border-radius: 6px;
            border: 1px solid #cbd5e1;
            background: rgba(255, 255, 255, 0.94);
            color: #0f172a;
            cursor: pointer;
            opacity: 0;
            transition: opacity 0.15s ease;
        }

        .label-wrapper:hover .label-single-print-btn {
            opacity: 1;
        }

        /* ── Label Card (Default 80mm x 80mm matching thermal sticker) ── */
        .label-card {
            width: 80mm;
            height: 80mm;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            padding: 3.2mm 3.5mm;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            font-family: "Times New Roman", Times, Georgia, serif;
            color: #000000;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.08);
        }

        body.size-100 .label-card {
            width: 100mm;
            height: 100mm;
            padding: 4.5mm 5mm;
        }

        .label-brand {
            text-align: center;
            font-size: 14px;
            font-style: italic;
            font-weight: 500;
            letter-spacing: 0.4px;
            line-height: 1.1;
            margin-bottom: 1.2mm;
        }

        body.size-100 .label-brand {
            font-size: 17px;
            margin-bottom: 1.8mm;
        }

        .label-meta {
            display: flex;
            flex-direction: column;
            gap: 0.7mm;
            font-size: 13px;
            line-height: 1.18;
        }

        body.size-100 .label-meta {
            font-size: 16px;
            gap: 1.1mm;
        }

        .label-row {
            display: flex;
            align-items: baseline;
            gap: 4px;
            min-width: 0;
        }

        .label-key {
            font-weight: 400;
            flex-shrink: 0;
            min-width: 28px;
        }

        .label-val {
            font-weight: 700;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .label-val--stt {
            font-size: 13px;
            letter-spacing: 0.1px;
        }

        body.size-100 .label-val--stt {
            font-size: 16px;
        }

        .label-metrics-row {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 6px;
            margin-top: 1mm;
            font-size: 13px;
            line-height: 1.15;
        }

        body.size-100 .label-metrics-row {
            font-size: 16px;
            margin-top: 1.4mm;
        }

        .label-metrics-left {
            display: flex;
            align-items: baseline;
            gap: 12px;
        }

        .label-bevel {
            font-weight: 700;
            font-style: italic;
            font-size: 15px;
            white-space: nowrap;
        }

        body.size-100 .label-bevel {
            font-size: 19px;
        }

        /* ── Bottom Split: Left specs/diagram/material | Right QR ── */
        .label-bottom {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 2.5mm;
            margin-top: 1mm;
            flex: 1;
            min-height: 0;
        }

        .label-bottom-left {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            height: 100%;
        }

        .label-dims {
            display: flex;
            flex-direction: column;
            gap: 0.6mm;
            font-size: 15px;
            line-height: 1.15;
        }

        body.size-100 .label-dims {
            font-size: 19px;
            gap: 1mm;
        }

        .label-dim-line {
            display: flex;
            align-items: baseline;
            gap: 4px;
        }

        .label-dim-key {
            font-weight: 400;
            min-width: 18px;
        }

        .label-dim-val {
            font-weight: 700;
            font-style: italic;
        }

        .label-diagram-wrap {
            display: flex;
            justify-content: flex-end;
            align-items: center;
            padding-right: 1mm;
            margin: 0.6mm 0;
        }

        .label-material {
            font-size: 12px;
            font-weight: 700;
            line-height: 1.18;
            word-break: break-word;
            overflow: hidden;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
        }

        body.size-100 .label-material {
            font-size: 15px;
        }

        .label-qr-box {
            width: 28mm;
            height: 28mm;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        body.size-100 .label-qr-box {
            width: 35mm;
            height: 35mm;
        }

        .label-qr-box svg {
            width: 100%;
            height: 100%;
            display: block;
        }

        .empty-state {
            margin: 40px auto;
            background: #ffffff;
            border: 1px dashed #cbd5e1;
            border-radius: 12px;
            padding: 36px 24px;
            text-align: center;
            color: #64748b;
            max-width: 520px;
        }

        @media print {
            html,
            body {
                background: #ffffff !important;
                margin: 0 !important;
                padding: 0 !important;
            }

            .print-toolbar,
            .label-single-print-btn,
            .empty-state {
                display: none !important;
            }

            .labels-grid {
                display: block !important;
                padding: 0 !important;
                margin: 0 !important;
                max-width: none !important;
            }

            .label-wrapper {
                page-break-after: always !important;
                break-after: page !important;
                page-break-inside: avoid !important;
                break-inside: avoid !important;
                margin: 0 !important;
                padding: 0 !important;
            }

            .label-wrapper:last-child {
                page-break-after: auto !important;
                break-after: auto !important;
            }

            .label-wrapper.is-hidden-for-print,
            .label-wrapper.is-filtered-out {
                display: none !important;
            }

            .label-card {
                border: none !important;
                border-radius: 0 !important;
                box-shadow: none !important;
            }

            body.size-a4 .labels-grid {
                display: grid !important;
                grid-template-columns: repeat(2, 80mm) !important;
                gap: 6mm !important;
                justify-content: center !important;
                padding: 8mm !important;
            }

            body.size-a4 .label-wrapper {
                page-break-after: auto !important;
                break-after: auto !important;
            }

            body.size-a4 .label-card {
                border: 1px dashed #94a3b8 !important;
            }
        }
    </style>
</head>
<body class="size-80">
    <div class="print-toolbar">
        <div class="print-toolbar__left">
            <a href="{{ route('orders.show', $order) }}" class="btn btn-light">← Chi tiết đơn</a>
            <div class="print-toolbar__title">Danh sách tem đơn {{ $order->order_code ?: ('#' . $order->id) }}</div>
            <span class="print-toolbar__badge"><span id="visibleLabelCount">{{ count($labels) }}</span> / {{ count($labels) }} tem</span>
        </div>
        <div class="print-toolbar__controls">
            <select id="supplyFilterSelect" class="toolbar-select" onchange="applyLabelFilters()">
                <option value="">Tất cả vật tư</option>
                @foreach($supplyFilters as $sKey => $sLabel)
                    <option value="{{ $sKey }}">{{ $sLabel }}</option>
                @endforeach
            </select>
            <input type="text" id="labelSearchInput" class="toolbar-input" placeholder="Tìm mã tấm (STT)..." oninput="applyLabelFilters()">
            <select id="labelSizeSelect" class="toolbar-select" onchange="changeLabelSize(this.value)">
                <option value="80" selected>Khổ tem 80×80 mm</option>
                <option value="100">Khổ tem 100×100 mm</option>
                <option value="a4">Xếp lưới A4 (80×80 mm)</option>
            </select>
            <button type="button" class="btn btn-primary" onclick="printAllVisibleLabels()">In tất cả tem</button>
        </div>
    </div>

    @if(count($labels) === 0)
        <div class="empty-state">
            <p style="font-size: 15px; font-weight: 700; color: #0f172a; margin-bottom: 6px;">Đơn hàng chưa có danh sách tấm để in tem</p>
            <p style="font-size: 13px;">Vui lòng thêm vật tư và chi tiết kích thước vào đơn hàng trước khi in tem QR.</p>
        </div>
    @else
        <div class="labels-grid" id="labelsGrid">
            @foreach($labels as $idx => $lbl)
                <div class="label-wrapper" data-supply-key="{{ $lbl['supply_key'] }}" data-plate-code="{{ strtolower($lbl['plate_code']) }}">
                    <button type="button" class="label-single-print-btn" onclick="printSingleLabel(this)">In tem này</button>
                    <div class="label-card">
                        <div>
                            <div class="label-brand">GERVIN WOOD</div>
                            <div class="label-meta">
                                <div class="label-row">
                                    <span class="label-key">ĐH:</span>
                                    <span class="label-val">{{ $lbl['dh'] }}</span>
                                </div>
                                <div class="label-row">
                                    <span class="label-key">SP:</span>
                                    <span class="label-val">{{ $lbl['sp'] }}</span>
                                </div>
                                <div class="label-row">
                                    <span class="label-key">STT:</span>
                                    <span class="label-val label-val--stt">{{ $lbl['plate_code'] }}</span>
                                </div>
                                <div class="label-row">
                                    <span class="label-key">CT:</span>
                                    <span class="label-val">{{ $lbl['ct'] }}</span>
                                </div>
                            </div>

                            <div class="label-metrics-row">
                                <div class="label-metrics-left">
                                    <span>SL: &nbsp;<strong>{{ $lbl['sl'] }}</strong></span>
                                    <span>SĐC: <strong>{{ $lbl['sdc'] }}</strong></span>
                                </div>
                                @if(!empty($lbl['bevel_text']))
                                    <span class="label-bevel">{{ $lbl['bevel_text'] }}</span>
                                @endif
                            </div>
                        </div>

                        <div class="label-bottom">
                            <div class="label-bottom-left">
                                <div class="label-dims">
                                    <div class="label-dim-line">
                                        <span class="label-dim-key">R:</span>
                                        <span class="label-dim-val">{{ $lbl['width'] }}</span>
                                    </div>
                                    <div class="label-dim-line">
                                        <span class="label-dim-key">D:</span>
                                        <span class="label-dim-val">{{ $lbl['height'] }}</span>
                                    </div>
                                </div>

                                {{-- Hình minh họa cạnh dán / vát --}}
                                <div class="label-diagram-wrap">
                                    <svg width="86" height="32" viewBox="0 0 86 32" aria-hidden="true">
                                        <rect x="2" y="2" width="82" height="28" fill="#ffffff" stroke="#0f172a" stroke-width="0.9" stroke-dasharray="2.2,1.5" />
                                        {{-- Cạnh Dài 1 (trên) --}}
                                        @if($lbl['edge_l1'] !== '')
                                            <rect x="2" y="2" width="82" height="3.2" fill="{{ ($lbl['edge_l1'] === 'V' || $lbl['edge_l1'] === 'VAT MOI') ? '#0f172a' : 'none' }}" stroke="#0f172a" stroke-width="1.2" />
                                        @endif
                                        {{-- Cạnh Dài 2 (dưới) --}}
                                        @if($lbl['edge_l2'] !== '')
                                            <rect x="2" y="26.8" width="82" height="3.2" fill="{{ ($lbl['edge_l2'] === 'V' || $lbl['edge_l2'] === 'VAT MOI') ? '#0f172a' : 'none' }}" stroke="#0f172a" stroke-width="1.2" />
                                        @endif
                                        {{-- Cạnh Rộng 1 (trái) --}}
                                        @if($lbl['edge_w1'] !== '')
                                            <rect x="2" y="2" width="3.2" height="28" fill="{{ ($lbl['edge_w1'] === 'V' || $lbl['edge_w1'] === 'VAT MOI') ? '#0f172a' : 'none' }}" stroke="#0f172a" stroke-width="1.2" />
                                        @endif
                                        {{-- Cạnh Rộng 2 (phải) --}}
                                        @if($lbl['edge_w2'] !== '')
                                            <rect x="80.8" y="2" width="3.2" height="28" fill="{{ ($lbl['edge_w2'] === 'V' || $lbl['edge_w2'] === 'VAT MOI') ? '#0f172a' : 'none' }}" stroke="#0f172a" stroke-width="1.2" />
                                        @endif
                                        @if(!empty($lbl['bevel_text']))
                                            <rect x="34" y="2" width="24" height="15" fill="#0f172a" />
                                        @endif
                                    </svg>
                                </div>

                                <div class="label-material">{{ $lbl['material_name'] }}</div>
                            </div>

                            <div class="label-qr-box" title="{{ $lbl['plate_code'] }}">
                                {!! $lbl['qr_svg'] !!}
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <script>
        function changeLabelSize(sizeMode) {
            document.body.classList.remove('size-80', 'size-100', 'size-a4');
            document.body.classList.add('size-' + sizeMode);

            const styleEl = document.getElementById('label-page-size-style');
            if (!styleEl) return;
            if (sizeMode === '100') {
                styleEl.textContent = '@page { size: 100mm 100mm; margin: 0; }';
            } else if (sizeMode === 'a4') {
                styleEl.textContent = '@page { size: A4 portrait; margin: 6mm; }';
            } else {
                styleEl.textContent = '@page { size: 80mm 80mm; margin: 0; }';
            }
        }

        function applyLabelFilters() {
            const supplyVal = document.getElementById('supplyFilterSelect')?.value || '';
            const query = (document.getElementById('labelSearchInput')?.value || '').trim().toLowerCase();
            let visible = 0;

            document.querySelectorAll('#labelsGrid .label-wrapper').forEach(card => {
                const matchSupply = !supplyVal || card.dataset.supplyKey === supplyVal;
                const matchQuery = !query || (card.dataset.plateCode || '').includes(query);
                const show = matchSupply && matchQuery;
                card.style.display = show ? '' : 'none';
                card.classList.toggle('is-filtered-out', !show);
                if (show) visible++;
            });

            const countEl = document.getElementById('visibleLabelCount');
            if (countEl) countEl.textContent = String(visible);
        }

        function printAllVisibleLabels() {
            document.querySelectorAll('#labelsGrid .label-wrapper').forEach(card => {
                card.classList.remove('is-hidden-for-print');
            });
            window.print();
        }

        function printSingleLabel(btn) {
            const target = btn.closest('.label-wrapper');
            if (!target) return;
            document.querySelectorAll('#labelsGrid .label-wrapper').forEach(card => {
                card.classList.toggle('is-hidden-for-print', card !== target);
            });
            window.print();
        }

        window.addEventListener('afterprint', function() {
            document.querySelectorAll('#labelsGrid .label-wrapper').forEach(card => {
                card.classList.remove('is-hidden-for-print');
            });
        });
    </script>
</body>
</html>

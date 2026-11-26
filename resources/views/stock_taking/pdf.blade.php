<!DOCTYPE html>
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Stock Taking Report - {{ $session->session_no }}</title>
    <style>
        @page {
            margin: 20px 20px 25px 20px;
        }
        body {
            font-family: 'Helvetica', 'Arial', sans-serif;
            font-size: 8.5px;
            color: #1e293b;
            margin: 0;
            padding: 0;
            line-height: 1.3;
        }
        .header-table {
            width: 100%;
            border-bottom: 2px solid #4f46e5;
            padding-bottom: 6px;
            margin-bottom: 8px;
        }
        .company-name {
            font-size: 16px;
            font-weight: bold;
            color: #312e81;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .report-title {
            font-size: 13px;
            font-weight: bold;
            color: #0f172a;
            text-transform: uppercase;
            text-align: right;
        }
        .sub-text {
            font-size: 8px;
            color: #64748b;
        }
        .meta-table {
            width: 100%;
            margin-bottom: 8px;
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            border-collapse: collapse;
        }
        .meta-table td {
            padding: 4px 6px;
            font-size: 8.5px;
            border: 1px solid #e2e8f0;
        }
        .meta-label {
            font-weight: bold;
            color: #475569;
            width: 110px;
            background-color: #f1f5f9;
        }
        .meta-val {
            color: #0f172a;
            font-weight: 600;
        }
        .section-header {
            font-size: 10.5px;
            font-weight: bold;
            color: #0f172a;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            margin: 8px 0 4px 0;
            padding-bottom: 4px;
            border-bottom: 2px solid #4f46e5;
        }
        .data-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 4px;
        }
        .data-table th {
            background-color: #334155;
            color: #ffffff;
            font-weight: bold;
            font-size: 7.5px;
            padding: 4px 3px;
            text-align: center;
            border: 1px solid #1e293b;
            text-transform: uppercase;
        }
        .data-table td {
            border: 1px solid #cbd5e1;
            padding: 3px 4px;
            font-size: 7.5px;
            color: #1e293b;
        }
        .data-table tr:nth-child(even) td {
            background-color: #f8fafc;
        }
        .data-table tr.row-excess td {
            background-color: #fffbeb;
        }
        .data-table tr.row-shortage td {
            background-color: #fef2f2;
        }
        .total-row td {
            background-color: #e2e8f0 !important;
            font-weight: bold;
            font-size: 8px;
            border-top: 2px solid #64748b;
        }
        .badge {
            display: inline-block;
            padding: 1px 3px;
            font-size: 7px;
            font-weight: bold;
            border-radius: 3px;
            text-transform: uppercase;
        }
        .badge-completed { background-color: #dcfce7; color: #15803d; }
        .badge-excess { background-color: #fef3c7; color: #b45309; }
        .badge-shortage { background-color: #fee2e2; color: #b91c1c; }
        .text-danger { color: #dc2626 !important; }
        .text-warning { color: #d97706 !important; }
        .text-success { color: #16a34a !important; }
        .text-primary { color: #4f46e5 !important; }
        .text-center { text-align: center; }
        .text-end { text-align: right; }
        .signatures-table {
            width: 100%;
            margin-top: 25px;
            page-break-inside: avoid;
        }
        .signature-box {
            text-align: center;
            width: 30%;
            padding-top: 6px;
            border-top: 1.5px dashed #64748b;
            font-size: 8px;
            font-weight: bold;
            color: #1e293b;
            line-height: 1.4;
        }
    </style>
</head>
<body>
    @php
        $stats = $state['stats'] ?? [];
        $rows = $state['rows'] ?? [];
    @endphp

    <table class="header-table">
        <tr>
            <td style="width: 55%; vertical-align: top;">
                <div class="company-name">{{ $setting->name ?? 'NACHIAS' }}</div>
                <div class="sub-text">{{ $setting->address ?? '' }} {{ $setting->city?->city_name ?? '' }}</div>
                <div class="sub-text">Phone: {{ $setting->phone ?? '-' }} | Email: {{ $setting->email ?? '-' }}</div>
            </td>
            <td style="width: 45%; vertical-align: top; text-align: right;">
                <div class="report-title">Finished Goods Stock Taking Report</div>
                <div class="sub-text">Session Ref: <strong>{{ $session->session_no }}</strong></div>
                <div class="sub-text">Generated On: <strong>{{ date('d-m-Y h:i A') }}</strong></div>
            </td>
        </tr>
    </table>

    <table class="meta-table">
        <tr>
            <td class="meta-label">Brand Name:</td>
            <td class="meta-val" style="width: 25%;">{{ $session->brand?->brand_name ?? '-' }}</td>
            <td class="meta-label">Warehouse:</td>
            <td class="meta-val" style="width: 25%;">{{ $session->warehouse?->warehouse_name ?? 'All Warehouses' }}</td>
            <td class="meta-label">Status:</td>
            <td class="meta-val" style="width: 25%;">
                @if($session->status === 'Completed')
                    <span style="color: #16a34a; font-weight: bold;">Finalized (Stock Updated)</span>
                @else
                    <span style="color: #4f46e5; font-weight: bold;">In Progress</span>
                @endif
            </td>
        </tr>
        <tr>
            <td class="meta-label">Store / Section:</td>
            <td class="meta-val">{{ $session->storeType?->store_type_name ?? 'All Stores' }}</td>
            <td class="meta-label">Count Date:</td>
            <td class="meta-val">{{ $session->started_at ? $session->started_at->format('d-m-Y h:i A') : '-' }}</td>
            <td class="meta-label">Counted By:</td>
            <td class="meta-val">{{ $session->starter?->name ?? '-' }}</td>
        </tr>
        @if($session->completed_at)
        <tr>
            <td class="meta-label">Finalized Date:</td>
            <td class="meta-val">{{ $session->completed_at->format('d-m-Y h:i A') }}</td>
            <td class="meta-label">Finalized By:</td>
            <td class="meta-val" colspan="3">{{ $session->completer?->name ?? '-' }}</td>
        </tr>
        @endif
    </table>

    @php
        $displayRows = $rows;
        $truncatedNotice = false;
        if (count($rows) > 100) {
            $displayRows = array_slice($rows, 0, 100);
            $truncatedNotice = true;
        }
    @endphp

    <div class="section-header">
        Detailed SKU-by-SKU Discrepancy Breakdown
        @if($truncatedNotice)
            <span style="font-size: 7.5px; font-weight: normal; color: #dc2626; text-transform: none; float: right;">
                (Showing first 100 items. For all {{ number_format(count($rows)) }} items, download Excel Export)
            </span>
        @endif
    </div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 20px;">#</th>
                <th style="text-align: left;">Item Name / Style</th>
                <th style="text-align: left; width: 65px;">Art No</th>
                <th style="width: 85px;">SKU / Barcode</th>
                <th style="width: 25px;">Size</th>
                <th style="width: 30px;">Sleeve</th>
                <th style="width: 40px; text-align: right;">Rate (Rs.)</th>
                <th style="width: 35px; text-align: right;">System</th>
                <th style="width: 35px; text-align: right;">Open</th>
                <th style="width: 40px; text-align: right;">Scanned</th>
                <th style="width: 35px; text-align: right;">Shortage</th>
                <th style="width: 35px; text-align: right;">Excess</th>
                <th style="width: 55px;">Status</th>
                <th style="width: 80px;">Location</th>
            </tr>
        </thead>
        <tbody>
            @php
                $tSys = 0; $tOpen = 0; $tScan = 0; $tShort = 0; $tExc = 0;
            @endphp
            @forelse($displayRows as $idx => $entry)
                @php
                    $item = $entry['model'];
                    $calc = $entry['calc'];
                    $sys = floatval($calc['system_qty'] ?? 0);
                    $open = floatval($calc['open_qty'] ?? 0);
                    $scan = floatval($calc['scanned_qty'] ?? 0);
                    $shortage = floatval($calc['shortage_qty'] ?? 0);
                    $excess = floatval($calc['excess_qty'] ?? 0);

                    $tSys += $sys;
                    $tOpen += $open;
                    $tScan += $scan;
                    $tShort += $shortage;
                    $tExc += $excess;

                    $locDisplay = \App\Http\Controllers\FgStockTakingController::resolveItemLocationDisplay($item, $scannedLocMap, $calc);

                    $rowClass = '';
                    if ($excess > 0.001) {
                        $rowClass = 'row-excess';
                    } elseif ($shortage > 0.001) {
                        $rowClass = 'row-shortage';
                    }

                    $masterBarcode = \App\Http\Controllers\FgStockTakingController::resolveMasterBarcode($item->art_no, $item->size, $item->sleeve_type, (int) $session->brand_id) ?: $item->sku;
                @endphp
                <tr class="{{ $rowClass }}">
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td>{{ $item->finished_item_code ?: ($item->style_name ?: '-') }}</td>
                    <td><strong>{{ $item->art_no ?: '-' }}</strong></td>
                    <td class="text-center font-monospace">
                        <strong>{{ $masterBarcode }}</strong>
                    </td>
                    <td class="text-center">{{ $item->size ?: '-' }}</td>
                    <td class="text-center">{{ $item->sleeve_type ?: '-' }}</td>
                    <td class="text-end">{{ number_format(floatval($item->rate), 2) }}</td>
                    <td class="text-end fw-bold">{{ number_format($sys, 0) }}</td>
                    <td class="text-end text-primary">{{ $open > 0 ? ('+' . number_format($open, 0)) : '0' }}</td>
                    <td class="text-end fw-bold">{{ number_format($scan, 0) }}</td>
                    <td class="text-end text-danger fw-bold">{{ $shortage > 0 ? ('-' . number_format($shortage, 0)) : '0' }}</td>
                    <td class="text-end text-warning fw-bold">{{ $excess > 0 ? ('+' . number_format($excess, 0)) : '0' }}</td>
                    <td class="text-center">
                        @if($calc['status'] === 'completed')
                            <span class="badge badge-completed">Matched</span>
                        @elseif($calc['status'] === 'excess')
                            <span class="badge badge-excess">Excess</span>
                        @else
                            <span class="badge badge-shortage">Shortage</span>
                        @endif
                    </td>
                    <td class="text-center">{{ $locDisplay }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="14" class="text-center" style="padding: 15px; color: #64748b;">No items recorded in this stock taking session.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr class="total-row">
                <td colspan="7" class="text-end">TOTAL ({{ count($rows) }} SKUs):</td>
                <td class="text-end">{{ number_format($tSys, 0) }}</td>
                <td class="text-end text-primary">{{ number_format($tOpen, 0) }}</td>
                <td class="text-end">{{ number_format($tScan, 0) }}</td>
                <td class="text-end text-danger">{{ number_format($tShort, 0) }}</td>
                <td class="text-end text-warning">{{ number_format($tExc, 0) }}</td>
                <td colspan="2"></td>
            </tr>
        </tfoot>
    </table>

    <!-- Official Signatures Table -->
    <table class="signatures-table">
        <tr>
            <td style="width: 5%;"></td>
            <td class="signature-box">
                Counted By<br>
                <span style="font-weight: normal; color: #64748b;">{{ $session->starter?->name ?? 'Physical Counter' }}</span><br>
                <span style="font-size: 7px; color: #94a3b8;">Signature & Date</span>
            </td>
            <td style="width: 10%;"></td>
            <td class="signature-box">
                Verified By (Store In-Charge)<br>
                <span style="font-weight: normal; color: #64748b;">{{ $session->completer?->name ?? 'Store Head' }}</span><br>
                <span style="font-size: 7px; color: #94a3b8;">Signature & Date</span>
            </td>
            <td style="width: 10%;"></td>
            <td class="signature-box">
                Approved By<br>
                <span style="font-weight: normal; color: #64748b;">Managing Director / GM</span><br>
                <span style="font-size: 7px; color: #94a3b8;">Signature & Date</span>
            </td>
            <td style="width: 5%;"></td>
        </tr>
    </table>
</body>
</html>

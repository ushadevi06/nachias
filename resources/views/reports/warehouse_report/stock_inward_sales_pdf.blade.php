<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Stock Inward &amp; Sales Report</title>
    <style>
        @page {
            margin: 16px 18px 30px 18px;
        }
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 9.5px;
            color: #1e293b;
            margin: 0;
            padding: 0;
        }
        .report-banner {
            background-color: #6a1b9a;
            color: #ffffff;
            border-radius: 10px;
            padding: 10px 16px;
            margin-bottom: 10px;
            border-bottom: 3px solid #4a126b;
        }
        .banner-table {
            width: 100%;
            border-collapse: collapse;
        }
        .banner-table td {
            vertical-align: middle;
        }
        .logo-box {
            display: inline-block;
            background-color: #ffffff;
            padding: 4px 8px;
            border-radius: 6px;
        }
        .logo-box img {
            max-height: 34px;
            max-width: 120px;
            display: block;
        }
        .report-title {
            font-size: 15.5px;
            font-weight: bold;
            letter-spacing: 0.7px;
            margin: 0 0 3px 0;
            text-transform: uppercase;
            text-align: center;
        }
        .report-subtitle {
            font-size: 9px;
            color: #f3e8ff;
            margin: 0;
            letter-spacing: 0.3px;
            text-align: center;
        }
        .banner-company {
            text-align: right;
            font-size: 9px;
            color: #f3e8ff;
            line-height: 1.4;
        }
        .banner-company strong {
            color: #ffffff;
            font-size: 10px;
            text-transform: uppercase;
        }
        .meta-bar {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            background-color: #faf5ff;
            border: 1px solid #e9d5ff;
        }
        .meta-bar td {
            padding: 5px 10px;
            font-size: 8.5px;
            color: #3b0764;
            border-right: 1px solid #e9d5ff;
        }
        .meta-bar td:last-child {
            border-right: none;
            text-align: right;
            color: #6b7280;
        }
        .meta-label {
            font-weight: bold;
            color: #6a1b9a;
        }
        .kpi-grid {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px 0;
            margin: 0 -6px 10px -6px;
        }
        .kpi-card {
            width: 20%;
            background-color: #ffffff;
            border: 1px solid #e9d5ff;
            border-top: 3px solid #6a1b9a;
            border-radius: 6px;
            padding: 6px 8px;
            text-align: center;
        }
        .kpi-label {
            font-size: 7.5px;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #6b7280;
            font-weight: bold;
            margin-bottom: 3px;
        }
        .kpi-value {
            font-size: 13px;
            font-weight: bold;
            color: #4a126b;
        }
        .kpi-value.kpi-inward {
            color: #15803d;
        }
        .kpi-value.kpi-sales {
            color: #6a1b9a;
        }
        .kpi-value.kpi-return {
            color: #b45309;
        }
        .report-table {
            width: 100%;
            border-collapse: collapse;
        }
        .report-table thead {
            display: table-header-group;
        }
        .report-table tr {
            page-break-inside: avoid;
        }
        .report-table th.th-main {
            background-color: #6a1b9a;
            color: #ffffff;
            font-weight: bold;
            font-size: 9px;
            text-transform: uppercase;
            padding: 8px 6px;
            border: 1px solid #53137a;
            text-align: center;
            vertical-align: middle;
        }
        .report-table th.th-sub {
            background-color: #f3e8ff;
            color: #4a126b;
            font-weight: bold;
            font-size: 8.5px;
            text-transform: uppercase;
            padding: 5px 5px;
            border: 1px solid #d8b4fe;
            text-align: center;
            vertical-align: middle;
        }
        .report-table tbody td {
            padding: 5px 6px;
            border: 1px solid #d8b4fe;
            font-size: 9px;
            text-align: center;
            vertical-align: top;
            color: #1e293b;
        }
        .style-line {
            font-size: 6.8px;
            color: #64748b;
            line-height: 1.25;
            font-weight: normal;
            white-space: nowrap;
        }
        .report-table tbody tr:nth-child(odd) {
            background-color: #ffffff;
        }
        .report-table tbody tr:nth-child(even) {
            background-color: #faf5ff;
        }
        .report-table tbody td.brand-cell {
            text-align: left;
            font-weight: bold;
            color: #4a126b;
            padding-left: 10px;
        }
        .report-table tbody td.num-strong {
            font-weight: bold;
            color: #0f172a;
        }
        .qty-inward {
            color: #15803d;
            font-weight: bold;
        }
        .qty-sales {
            color: #6a1b9a;
            font-weight: bold;
        }
        .qty-return {
            color: #b45309;
            font-weight: bold;
        }
        .report-table tfoot td {
            background-color: #f3e8ff;
            color: #4a126b;
            font-weight: bold;
            font-size: 10px;
            padding: 7px 7px;
            border: 1px solid #c084fc;
            border-top: 2px solid #6a1b9a;
            text-align: center;
            vertical-align: middle;
        }
        .report-table tfoot td.total-label {
            text-align: left;
            padding-left: 10px;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }
        .empty-row {
            text-align: center;
            padding: 18px !important;
            color: #64748b !important;
            font-style: italic;
        }
        .insights-box {
            margin-top: 10px;
            background-color: #faf5ff;
            border: 1px solid #e9d5ff;
            border-left: 4px solid #6a1b9a;
            border-radius: 4px;
            padding: 7px 11px;
            font-size: 8.5px;
            color: #334155;
            line-height: 1.5;
            page-break-inside: avoid;
        }
        .insights-title {
            font-weight: bold;
            color: #6a1b9a;
            text-transform: uppercase;
            font-size: 8.5px;
            letter-spacing: 0.4px;
            margin-bottom: 2px;
        }
        .insights-highlight {
            font-weight: bold;
            color: #4a126b;
        }
        .signature-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 56px;
            page-break-inside: avoid;
        }
        .signature-table td {
            width: 33.33%;
            text-align: center;
            padding: 0 24px;
            vertical-align: bottom;
        }
        .signature-line {
            border-top: 1px solid #94a3b8;
            padding-top: 4px;
            font-size: 8.5px;
            font-weight: bold;
            color: #475569;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        .page-footer {
            position: fixed;
            bottom: -18px;
            left: 0;
            right: 0;
            font-size: 8px;
            color: #6b7280;
            border-top: 1px solid #e9d5ff;
            padding-top: 4px;
        }
        .page-footer-table {
            width: 100%;
            border-collapse: collapse;
        }
        .page-number:after {
            content: "Page " counter(page);
        }
    </style>
</head>
<body>
@php
    $whCount = max(1, count($warehouses));
    $fromFormatted = !empty($meta['from_date']) ? date('d.m.Y', strtotime($meta['from_date'])) : '';
    $toFormatted = !empty($meta['to_date']) ? date('d.m.Y', strtotime($meta['to_date'])) : '';
    $dateLabel = ($fromFormatted && $toFormatted)
        ? ($fromFormatted === $toFormatted ? $fromFormatted : $fromFormatted . ' - ' . $toFormatted)
        : date('d.m.Y');
    $whLabels = count($warehouses) > 0
        ? implode(' & ', array_map(fn($w) => $w['label'], $warehouses))
        : 'All Warehouses';

    $totalInwardAll = array_sum($totals['inward_by_wh'] ?? []);
    $totalSalesAll = array_sum($totals['sales_by_wh'] ?? []);

    $logoPath = public_path('assets/images/jc_logo.png');
    $logoBase64 = '';
    if (file_exists($logoPath)) {
        $logoBase64 = 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath));
    }

    // Compute Top Moving Brands & Stock Concentration Insights
    $topSalesBrand = null;
    $topSalesQty = 0;
    $topInwardBrand = null;
    $topInwardQty = 0;
    $topClosingBrand = null;
    $topClosingQty = 0;

    foreach ($rows as $r) {
        $rowInward = array_sum($r['inward_by_wh'] ?? []);
        $rowSales = array_sum($r['sales_by_wh'] ?? []);
        $rowClosing = (float) ($r['net_closing'] ?? 0);

        if ($rowSales > $topSalesQty) {
            $topSalesQty = $rowSales;
            $topSalesBrand = $r['brand_name'];
        }
        if ($rowInward > $topInwardQty) {
            $topInwardQty = $rowInward;
            $topInwardBrand = $r['brand_name'];
        }
        if ($rowClosing > $topClosingQty) {
            $topClosingQty = $rowClosing;
            $topClosingBrand = $r['brand_name'];
        }
    }

    $totalNetClosing = (float) ($totals['net_closing'] ?? 0);
    $topClosingShare = ($totalNetClosing > 0 && $topClosingQty > 0)
        ? round(($topClosingQty / $totalNetClosing) * 100, 1)
        : 0;
@endphp

    <div class="page-footer">
        <table class="page-footer-table">
            <tr>
                <td style="text-align: left;">{{ env('WEBSITE_NAME', 'Nachias') }} &mdash; Warehouse Stock Inward &amp; Sales Summary</td>
                <td style="text-align: right;"><span class="page-number"></span></td>
            </tr>
        </table>
    </div>

    <div class="report-banner">
        <table class="banner-table">
            <tr>
                <td style="width: 20%; text-align: left;">
                    @if($logoBase64)
                        <div class="logo-box">
                            <img src="{{ $logoBase64 }}" alt="Logo">
                        </div>
                    @endif
                </td>
                <td style="width: 60%;">
                    <div class="report-title">STOCK INWARD &amp; SALES REPORT</div>
                    <div class="report-subtitle">{{ $dateLabel }} &nbsp;|&nbsp; {{ $whLabels }}</div>
                </td>
                <td style="width: 20%;" class="banner-company">
                    <strong>{{ env('WEBSITE_NAME', 'Nachias') }}</strong><br>
                    Warehouse MIS Report
                </td>
            </tr>
        </table>
    </div>

    <table class="meta-bar">
        <tr>
            <td><span class="meta-label">Brand:</span> {{ $meta['brand_name'] ?? 'All Brands' }}</td>
            <td><span class="meta-label">Warehouse:</span> {{ $meta['warehouse_name'] ?? 'All Warehouses' }}</td>
            <td><span class="meta-label">Store Type:</span> {{ $meta['store_type_name'] ?? 'All Store Types' }}</td>
            <td><span class="meta-label">Store Location:</span> {{ $meta['store_name'] ?? 'All Store Locations' }}</td>
            <td>Generated: {{ $generatedAt }}</td>
        </tr>
    </table>

    <table class="kpi-grid">
        <tr>
            <td class="kpi-card">
                <div class="kpi-label">Opening Stock</div>
                <div class="kpi-value">{{ number_format($totals['op_stock'] ?? 0, 0) }}</div>
            </td>
            <td class="kpi-card">
                <div class="kpi-label">Total Inward</div>
                <div class="kpi-value kpi-inward">{{ number_format($totalInwardAll, 0) }}</div>
            </td>
            <td class="kpi-card">
                <div class="kpi-label">Total Sales</div>
                <div class="kpi-value kpi-sales">{{ number_format($totalSalesAll, 0) }}</div>
            </td>
            <td class="kpi-card">
                <div class="kpi-label">Sales Return</div>
                <div class="kpi-value kpi-return">{{ number_format($totals['sales_return'] ?? 0, 0) }}</div>
            </td>
            <td class="kpi-card">
                <div class="kpi-label">Net Closing</div>
                <div class="kpi-value">{{ number_format($totals['net_closing'] ?? 0, 0) }}</div>
            </td>
        </tr>
    </table>

    <table class="report-table">
        <thead>
            <tr>
                <th rowspan="2" class="th-main" style="text-align: left; padding-left: 10px; width: 16%;">BRAND</th>
                <th rowspan="2" class="th-main">OP. STOCK</th>
                <th colspan="{{ $whCount }}" class="th-main">INWARD</th>
                <th colspan="{{ $whCount }}" class="th-main">SALES</th>
                <th rowspan="2" class="th-main">CLOSING</th>
                <th rowspan="2" class="th-main">SALES RETURN</th>
                <th rowspan="2" class="th-main">NET CLOSING</th>
                <th rowspan="2" class="th-main">NET TOTAL</th>
            </tr>
            <tr>
                @if(count($warehouses) > 0)
                    @foreach($warehouses as $wh)
                        <th class="th-sub">{{ $wh['label'] }}</th>
                    @endforeach
                    @foreach($warehouses as $wh)
                        <th class="th-sub">{{ $wh['label'] }}</th>
                    @endforeach
                @else
                    <th class="th-sub">-</th>
                    <th class="th-sub">-</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $row)
                <tr>
                    <td class="brand-cell">{{ $row['brand_name'] }}</td>
                    <td class="num-strong">
                        @if(($row['op_stock'] ?? 0) != 0)
                            <div>{{ number_format($row['op_stock'] ?? 0, 0) }}</div>
                            @foreach(($row['op_stock_styles'] ?? []) as $sName => $sQty)
                                <div class="style-line">{{ $sName }}: {{ number_format($sQty, 0) }}</div>
                            @endforeach
                        @else
                            0
                        @endif
                    </td>
                    @if(count($warehouses) > 0)
                        @foreach($warehouses as $wh)
                            @php
                                $inQty = $row['inward_by_wh'][$wh['id']] ?? 0;
                                $inStyles = $row['inward_styles_by_wh'][$wh['id']] ?? [];
                            @endphp
                            <td>
                                @if($inQty != 0)
                                    <div class="qty-inward">{{ number_format($inQty, 0) }}</div>
                                    @foreach($inStyles as $sName => $sQty)
                                        <div class="style-line">{{ $sName }}: {{ number_format($sQty, 0) }}</div>
                                    @endforeach
                                @endif
                            </td>
                        @endforeach
                        @foreach($warehouses as $wh)
                            @php
                                $saQty = $row['sales_by_wh'][$wh['id']] ?? 0;
                                $saStyles = $row['sales_styles_by_wh'][$wh['id']] ?? [];
                            @endphp
                            <td>
                                @if($saQty != 0)
                                    <div class="qty-sales">{{ number_format($saQty, 0) }}</div>
                                    @foreach($saStyles as $sName => $sQty)
                                        <div class="style-line">{{ $sName }}: {{ number_format($sQty, 0) }}</div>
                                    @endforeach
                                @endif
                            </td>
                        @endforeach
                    @else
                        <td></td>
                        <td></td>
                    @endif
                    <td class="num-strong">
                        @if(($row['closing'] ?? 0) != 0)
                            <div>{{ number_format($row['closing'] ?? 0, 0) }}</div>
                            @foreach(($row['closing_styles'] ?? []) as $sName => $sQty)
                                <div class="style-line">{{ $sName }}: {{ number_format($sQty, 0) }}</div>
                            @endforeach
                        @else
                            0
                        @endif
                    </td>
                    @php $retQty = $row['sales_return'] ?? 0; @endphp
                    <td>
                        @if($retQty != 0)
                            <div class="qty-return">{{ number_format($retQty, 0) }}</div>
                            @foreach(($row['sales_return_styles'] ?? []) as $sName => $sQty)
                                <div class="style-line">{{ $sName }}: {{ number_format($sQty, 0) }}</div>
                            @endforeach
                        @endif
                    </td>
                    <td class="num-strong">
                        @if(($row['net_closing'] ?? 0) != 0)
                            <div>{{ number_format($row['net_closing'] ?? 0, 0) }}</div>
                            @foreach(($row['net_closing_styles'] ?? []) as $sName => $sQty)
                                <div class="style-line">{{ $sName }}: {{ number_format($sQty, 0) }}</div>
                            @endforeach
                        @else
                            0
                        @endif
                    </td>
                    <td class="num-strong" style="text-align: right; white-space: nowrap;">
                        @if(($row['net_total'] ?? 0) != 0)
                            Rs. {{ number_format($row['net_total'] ?? 0, 2) }}
                        @else
                            0.00
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="{{ 6 + ($whCount * 2) }}" class="empty-row">No stock inward or sales records found for the selected filters.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td class="total-label">TOTAL</td>
                <td>{{ number_format($totals['op_stock'] ?? 0, 0) }}</td>
                @if(count($warehouses) > 0)
                    @foreach($warehouses as $wh)
                        <td>{{ number_format($totals['inward_by_wh'][$wh['id']] ?? 0, 0) }}</td>
                    @endforeach
                    @foreach($warehouses as $wh)
                        <td>{{ number_format($totals['sales_by_wh'][$wh['id']] ?? 0, 0) }}</td>
                    @endforeach
                @else
                    <td>0</td>
                    <td>0</td>
                @endif
                <td>{{ number_format($totals['closing'] ?? 0, 0) }}</td>
                <td>{{ number_format($totals['sales_return'] ?? 0, 0) }}</td>
                <td>{{ number_format($totals['net_closing'] ?? 0, 0) }}</td>
                <td style="text-align: right; white-space: nowrap;">Rs. {{ number_format($totals['net_total'] ?? 0, 2) }}</td>
            </tr>
        </tfoot>
    </table>

    @if(count($rows) > 0)
        <div class="insights-box">
            <div class="insights-title">Top Moving Brands &amp; Stock Insights</div>
            <div>
                <strong>Top Selling Brand:</strong>
                @if($topSalesBrand)
                    <span class="insights-highlight">{{ $topSalesBrand }}</span> ({{ number_format($topSalesQty, 0) }} pcs)
                @else
                    <span class="insights-highlight">No sales recorded</span>
                @endif
                &nbsp;&nbsp;|&nbsp;&nbsp;
                <strong>Top Inward Brand:</strong>
                @if($topInwardBrand)
                    <span class="insights-highlight">{{ $topInwardBrand }}</span> ({{ number_format($topInwardQty, 0) }} pcs)
                @else
                    <span class="insights-highlight">No inward recorded</span>
                @endif
                &nbsp;&nbsp;|&nbsp;&nbsp;
                <strong>Highest Closing Stock:</strong>
                @if($topClosingBrand)
                    <span class="insights-highlight">{{ $topClosingBrand }}</span> ({{ number_format($topClosingQty, 0) }} pcs &mdash; {{ $topClosingShare }}% of total stock)
                @else
                    <span class="insights-highlight">-</span>
                @endif
            </div>
        </div>
    @endif

    <table class="signature-table">
        <tr>
            <td><div class="signature-line">Prepared By</div></td>
            <td><div class="signature-line">Checked By</div></td>
            <td><div class="signature-line">Approved By</div></td>
        </tr>
    </table>
</body>
</html>

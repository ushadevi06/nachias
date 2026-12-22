<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Fabric Stock Report</title>
    <style>
        @page {
            margin: 18px 20px;
        }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 9px;
            color: #1e293b;
            margin: 0;
            padding: 0;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            border-bottom: 2px solid #1e293b;
            padding-bottom: 6px;
        }
        .header-title {
            font-size: 14px;
            font-weight: bold;
            color: #0f172a;
            letter-spacing: 0.3px;
        }
        .header-sub {
            font-size: 8.5px;
            color: #475569;
            margin-top: 2px;
        }
        .header-meta {
            text-align: right;
            font-size: 8.5px;
            color: #334155;
            line-height: 1.45;
        }
        .report-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }
        .report-table th {
            background-color: #1e3a5f;
            color: #ffffff;
            font-weight: bold;
            font-size: 8px;
            padding: 6px 5px;
            border: 1px solid #cbd5e1;
            text-transform: uppercase;
        }
        .report-table td {
            padding: 5px;
            border: 1px solid #cbd5e1;
            vertical-align: top;
            font-size: 8.5px;
        }
        .report-table tbody tr:nth-child(even) {
            background-color: #f8fafc;
        }
        .report-table tfoot td {
            background-color: #1e3a5f;
            color: #ffffff;
            font-weight: bold;
            font-size: 8.5px;
            padding: 6px 5px;
            border: 1px solid #1e3a5f;
        }
        .text-center { text-align: center; }
        .text-end { text-align: right; }
        .text-start { text-align: left; }
        .fw-bold { font-weight: bold; }
        .text-success { color: #15803d; }
        .text-danger { color: #b91c1c; }
        .text-primary { color: #1d4ed8; }
        .opening-total {
            font-weight: bold;
            color: #0f172a;
        }
        .opening-style {
            font-size: 7.5px;
            color: #475569;
            line-height: 1.35;
        }
        .highlights-box {
            border: 1px solid #94a3b8;
            border-radius: 4px;
            padding: 8px 10px;
            background-color: #f8fafc;
            page-break-inside: avoid;
        }
        .highlights-title {
            font-size: 10px;
            font-weight: bold;
            color: #0f172a;
            margin-bottom: 5px;
        }
        .highlights-list {
            margin: 0;
            padding-left: 14px;
        }
        .highlights-list li {
            font-size: 8.5px;
            color: #334155;
            line-height: 1.5;
            margin-bottom: 2px;
        }
    </style>
</head>
<body>
    <table class="header-table">
        <tr>
            <td style="width: 65%; vertical-align: top;">
                <div class="header-title">NACHIAS | FABRIC STOCK REPORT</div>
                <div class="header-sub">{{ $meta['filter_summary'] }}</div>
            </td>
            <td style="width: 35%; vertical-align: top;" class="header-meta">
                <div><strong>As On Date:</strong> {{ $meta['as_on_date'] }}</div>
                <div><strong>Generated:</strong> {{ $meta['generated_at'] }}</div>
            </td>
        </tr>
    </table>

    <table class="report-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 3%;">#</th>
                <th class="text-start" style="width: 13%;">PRODUCT GROUP</th>
                <th class="text-center" style="width: 4%;">WIDTH</th>
                <th class="text-end" style="width: 13%;">OPENING METERS</th>
                <th class="text-end" style="width: 12%;">INWARD METERS</th>
                <th class="text-end" style="width: 12%;">OUTWARD METERS</th>
                <th class="text-end" style="width: 13%;">CLOSING METERS</th>
                <th class="text-end" style="width: 12%;">CLOSING VALUE (₹)</th>
                <th class="text-center" style="width: 8%;">AVERAGE</th>
                <th class="text-end" style="width: 10%;">AVERAGE SHIRTS</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $index => $row)
                <tr>
                    <td class="text-center">{{ $index + 1 }}</td>
                    <td class="text-start fw-bold">{{ $row['brand'] }}</td>
                    <td class="text-center">{{ $row['width'] }}</td>
                    <td class="text-end">
                        <div class="opening-total">{{ number_format((float) $row['opening'], 2) }}</div>
                        @if(!empty($row['opening_styles']))
                            @foreach($row['opening_styles'] as $styleName => $styleQty)
                                <div class="opening-style">{{ $styleName }}: {{ number_format((float) $styleQty, 2) }}</div>
                            @endforeach
                        @endif
                    </td>
                    <td class="text-end">
                        <div class="opening-total text-success">{{ number_format((float) $row['inward'], 2) }}</div>
                        @if(!empty($row['inward_styles']))
                            @foreach($row['inward_styles'] as $styleName => $styleQty)
                                <div class="opening-style">{{ $styleName }}: {{ number_format((float) $styleQty, 2) }}</div>
                            @endforeach
                        @endif
                    </td>
                    <td class="text-end">
                        <div class="opening-total text-danger">{{ number_format((float) $row['outward'], 2) }}</div>
                        @if(!empty($row['outward_styles']))
                            @foreach($row['outward_styles'] as $styleName => $styleQty)
                                <div class="opening-style">{{ $styleName }}: {{ number_format((float) $styleQty, 2) }}</div>
                            @endforeach
                        @endif
                    </td>
                    <td class="text-end">
                        <div class="opening-total fw-bold">{{ number_format((float) $row['closing'], 2) }}</div>
                        @if(!empty($row['closing_styles']))
                            @foreach($row['closing_styles'] as $styleName => $styleQty)
                                <div class="opening-style">{{ $styleName }}: {{ number_format((float) $styleQty, 2) }}</div>
                            @endforeach
                        @endif
                    </td>
                    <td class="text-end fw-bold text-primary">₹ {{ number_format((float) ($row['closing_value'] ?? 0), 2) }}</td>
                    <td class="text-center">{{ ($row['average'] ?? 0) > 0 ? number_format((float) $row['average'], 2) : '-' }}</td>
                    <td class="text-end fw-bold">{{ ($row['average'] ?? 0) > 0 ? number_format((float) ($row['avg_shirts'] ?? 0), 0) : '-' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" class="text-center">No stock data found.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3" class="text-end">TOTAL</td>
                <td class="text-end">{{ $totals['opening'] }}</td>
                <td class="text-end">{{ $totals['inward'] }}</td>
                <td class="text-end">{{ $totals['outward'] }}</td>
                <td class="text-end">{{ $totals['closing'] }}</td>
                <td class="text-end">{{ $totals['closing_value'] }}</td>
                <td class="text-center">-</td>
                <td class="text-end">{{ $totals['avg_shirts'] }}</td>
            </tr>
        </tfoot>
    </table>

    @if(!empty($highlights))
        <table style="width: 100%; border-collapse: separate; border-spacing: 8px 0; margin: 0 -8px; page-break-inside: avoid;">
            <tr>
                <td style="width: 52%; vertical-align: top; border: 1px solid #cbd5e1; border-radius: 4px; padding: 8px 10px; background-color: #ffffff;">
                    <div style="font-size: 9.5px; font-weight: bold; color: #0f172a; margin-bottom: 2px;">Closing Stock by Brand</div>
                    <div style="font-size: 7.5px; color: #64748b; margin-bottom: 6px;">58" Width (Blue) vs 36"/Other (Orange)</div>
                    @foreach(($highlights['chart'] ?? []) as $c)
                        <div style="margin-bottom: 4px;">
                            <table style="width: 100%; border-collapse: collapse; margin-bottom: 1px;">
                                <tr>
                                    <td style="font-size: 7.5px; font-weight: bold; color: #1e293b;">{{ $c['label'] }} <span style="font-weight: normal; color: #64748b;">({{ $c['share_pct'] }}%)</span></td>
                                    <td style="font-size: 7.5px; text-align: right; color: #1d4ed8; font-weight: bold;">{{ $c['closing_fmt'] }} <span style="font-weight: normal; color: #64748b;">({{ $c['value_fmt'] }})</span></td>
                                </tr>
                            </table>
                            <div style="width: 100%; height: 6px; background-color: #f1f5f9; border-radius: 3px;">
                                <div style="width: {{ $c['bar_pct'] }}%; height: 6px; background-color: {{ $c['width'] === '58' ? '#6366f1' : '#f59e0b' }}; border-radius: 3px;"></div>
                            </div>
                        </div>
                    @endforeach
                </td>
                <td style="width: 48%; vertical-align: top; border: 1px solid #94a3b8; border-radius: 4px; padding: 8px 10px; background-color: #f8fafc;">
                    <div class="highlights-title">Executive Key Highlights</div>
                    <ul class="highlights-list">
                        <li><strong>Top Stock Brand:</strong> <strong>{{ $highlights['top_stock']['label'] }}</strong> is #1 with <strong>{{ $highlights['top_stock']['value'] }}</strong> ({{ $highlights['top_stock']['sub'] }}).</li>
                        @if(!empty($highlights['lowest_stock']))
                            <li><strong>Lowest / Weakest Stock Brand:</strong> <strong>{{ $highlights['lowest_stock']['label'] }}</strong> has the lowest stock at <strong>{{ $highlights['lowest_stock']['value'] }}</strong> ({{ $highlights['lowest_stock']['value_amt'] }}; {{ $highlights['lowest_stock']['sub'] }}).</li>
                        @endif
                        <li><strong>Highest Stock Value:</strong> <strong>{{ $highlights['top_value']['label'] }}</strong> leads at <strong>{{ $highlights['top_value']['value'] }}</strong> ({{ $highlights['top_value']['sub'] }}).</li>
                        <li><strong>Shirt Capacity (Average Shirts):</strong> <strong>{{ $highlights['top_shirts']['label'] }}</strong> can yield <strong>{{ $highlights['top_shirts']['value'] }}</strong> ({{ $highlights['top_shirts']['sub'] }}).</li>
                        <li><strong>Stock Concentration:</strong> {{ $highlights['concentration'] }}</li>
                        @if($highlights['top_mover']['inward_label'] !== 'No inward' || $highlights['top_mover']['outward_label'] !== 'No outward')
                            <li><strong>Top Movers (Period):</strong> Inward: <strong>{{ $highlights['top_mover']['inward_label'] }}</strong> ({{ $highlights['top_mover']['inward_value'] }}) | Outward: <strong>{{ $highlights['top_mover']['outward_label'] }}</strong> ({{ $highlights['top_mover']['outward_value'] }}).</li>
                        @else
                            <li><strong>Width Share:</strong> {{ $highlights['width_split'] }}</li>
                        @endif
                    </ul>
                </td>
            </tr>
        </table>
    @endif
</body>
</html>

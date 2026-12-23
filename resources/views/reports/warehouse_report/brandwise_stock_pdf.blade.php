<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Brandwise Stock Report</title>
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
        .text-primary { color: #1d4ed8; }
        .stock-total {
            font-weight: bold;
            color: #0f172a;
        }
        .stock-style {
            font-size: 7.5px;
            color: #475569;
            line-height: 1.35;
        }
    </style>
</head>
<body>
    <table class="header-table">
        <tr>
            <td style="width: 65%; vertical-align: top;">
                <div class="header-title">NACHIAS | BRANDWISE STOCK REPORT</div>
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
                <th class="text-center" style="width: 5%;">#</th>
                <th class="text-start" style="width: 33%;">BRAND</th>
                <th class="text-end" style="width: 24%;">STOCK</th>
                <th class="text-center" style="width: 16%;">AVG STOCK DAYS</th>
                <th class="text-end" style="width: 22%;">STOCK VALUE (₹)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $index => $row)
                <tr>
                    <td class="text-center">{{ $index + 1 }}</td>
                    <td class="text-start fw-bold">{{ strtoupper($row['brand']) }}</td>
                    <td class="text-end">
                        <div class="stock-total">{{ number_format((float) $row['total_qty'], 0) }}</div>
                        @if(!empty($row['styles']))
                            @foreach($row['styles'] as $sb)
                                <div class="stock-style">{{ $sb['style'] }}: {{ number_format((float) $sb['qty'], 0) }}</div>
                            @endforeach
                        @endif
                    </td>
                    <td class="text-center">{{ $row['avg_days_label'] }}</td>
                    <td class="text-end fw-bold text-primary">₹ {{ number_format((float) $row['stock_value'], 2) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="text-center">No stock data found.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2" class="text-end">TOTAL</td>
                <td class="text-end">{{ $totals['total_qty'] }}</td>
                <td class="text-center">-</td>
                <td class="text-end">{{ $totals['stock_value'] }}</td>
            </tr>
        </tfoot>
    </table>
</body>
</html>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $meta['title'] ?? 'Accessories Stock Report' }}</title>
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
    </style>
</head>
<body>
    <table class="header-table">
        <tr>
            <td style="width: 65%; vertical-align: top;">
                <div class="header-title">NACHIAS | {{ $meta['title'] ?? 'ACCESSORIES STOCK REPORT' }}</div>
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
                <th class="text-center" style="width: 4%;">#</th>
                <th class="text-start" style="width: 30%;">BRAND NAME</th>
                <th class="text-end" style="width: 13%;">OPENING QTY</th>
                <th class="text-end" style="width: 12%;">INWARD QTY</th>
                <th class="text-end" style="width: 12%;">OUTWARD QTY</th>
                <th class="text-end" style="width: 13%;">CLOSING QTY</th>
                <th class="text-end" style="width: 16%;">CLOSING VALUE (₹)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $index => $row)
                <tr>
                    <td class="text-center">{{ $index + 1 }}</td>
                    <td class="text-start fw-bold">{{ strtoupper($row['brand']) }}</td>
                    <td class="text-end">{{ number_format((float) $row['opening'], 2) }}</td>
                    <td class="text-end text-success">{{ number_format((float) $row['inward'], 2) }}</td>
                    <td class="text-end text-danger">{{ number_format((float) $row['outward'], 2) }}</td>
                    <td class="text-end fw-bold">{{ number_format((float) $row['closing'], 2) }}</td>
                    <td class="text-end fw-bold text-primary">₹ {{ number_format((float) $row['closing_cost'], 2) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="text-center">No stock data found.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2" class="text-end">TOTAL</td>
                <td class="text-end">{{ $totals['opening'] }}</td>
                <td class="text-end">{{ $totals['inward'] }}</td>
                <td class="text-end">{{ $totals['outward'] }}</td>
                <td class="text-end">{{ $totals['closing'] }}</td>
                <td class="text-end">{{ $totals['closing_cost'] }}</td>
            </tr>
        </tfoot>
    </table>
</body>
</html>

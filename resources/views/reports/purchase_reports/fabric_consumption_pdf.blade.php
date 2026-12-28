<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Average Consumption Report</title>
    <style>
        @page {
            margin: 94px 16px 16px 16px;
        }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 8px;
            color: #1e293b;
            margin: 0;
            padding: 0;
        }
        .fixed-page-header {
            position: fixed;
            top: -80px;
            left: 0;
            right: 0;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 4px;
            border-bottom: 2px solid #1e3a5f;
        }
        .header-table td {
            padding-bottom: 4px;
            vertical-align: bottom;
        }
        .header-title {
            font-size: 12px;
            font-weight: bold;
            color: #0f172a;
        }
        .header-sub {
            font-size: 7.5px;
            color: #475569;
            margin-top: 1px;
        }
        .header-meta {
            text-align: right;
            font-size: 7.5px;
            color: #334155;
            line-height: 1.35;
        }
        .report-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin: 0;
        }
        .report-table th {
            background-color: #1e3a5f;
            color: #ffffff;
            font-weight: bold;
            font-size: 7px;
            padding: 5px 3px;
            border: 1px solid #cbd5e1;
            text-transform: uppercase;
        }
        .report-table td {
            padding: 4px 3px;
            border: 1px solid #cbd5e1;
            vertical-align: top;
            font-size: 7.5px;
        }
        .report-table tr.alt-row td {
            background-color: #f8fafc;
        }
        .report-table tfoot td {
            background-color: #1e3a5f;
            color: #ffffff;
            font-weight: bold;
            font-size: 7.5px;
            padding: 5px 3px;
            border: 1px solid #1e3a5f;
        }
        .text-center { text-align: center; }
        .text-end { text-align: right; }
        .text-start { text-align: left; }
        .fw-bold { font-weight: bold; }
    </style>
</head>
<body>
    @php
        $rowChunks = !empty($rows) ? array_chunk($rows, 45) : [];
        $totalChunks = count($rowChunks);
        $rowNumber = 0;
    @endphp

    <div class="fixed-page-header">
        <table class="header-table">
            <tr>
                <td style="width: 65%;">
                    <div class="header-title">AVERAGE CONSUMPTION REPORT — {{ strtoupper($meta['company_name'] ?? 'NACHIAS FASHION PRIVATE LIMITED') }}</div>
                    <div class="header-sub">{{ $meta['filter_summary'] ?? '' }}</div>
                </td>
                <td class="header-meta" style="width: 35%;">
                    <div><strong>Total Records:</strong> {{ count($rows) }}</div>
                    <div><strong>Generated:</strong> {{ $meta['generated_at'] ?? date('d-m-Y h:i A') }}</div>
                </td>
            </tr>
        </table>

        <table class="report-table">
            <thead>
                <tr>
                    <th class="text-center" style="width: 3%;">#</th>
                    <th class="text-center" style="width: 7%;">Job Card Date</th>
                    <th class="text-start" style="width: 8%;">Job Card No</th>
                    <th class="text-start" style="width: 8%;">Brand</th>
                    <th class="text-start" style="width: 6%;">Style</th>
                    <th class="text-end" style="width: 7%;">Fabric Used (Mtr)</th>
                    <th class="text-end" style="width: 6%;">Wastage (Mtr)</th>
                    <th class="text-end" style="width: 5%;">Total Qty</th>
                    <th class="text-end" style="width: 7%;">Issue Mtrs</th>
                    <th class="text-start" style="width: 8%;">Issue Plant</th>
                    <th class="text-end" style="width: 7%;">Avg Cons. (Mtr/Pc)</th>
                    <th class="text-end" style="width: 7%;">Fabric Cost/Pc</th>
                    <th class="text-end" style="width: 7%;">Accessories Cost/Pc</th>
                    <th class="text-end" style="width: 7%;">Dhoti Cost/Pc</th>
                    <th class="text-center" style="width: 7%;">Status</th>
                </tr>
            </thead>
        </table>
    </div>

    @if($totalChunks === 0)
        <table class="report-table">
            <tbody>
                <tr>
                    <td colspan="15" class="text-center" style="padding: 16px;">No consumption records found matching the selected filters.</td>
                </tr>
            </tbody>
        </table>
    @else
        @foreach($rowChunks as $chunkIndex => $chunk)
            <table class="report-table">
                <tbody>
                    @foreach($chunk as $idx => $row)
                        @php $rowNumber++; @endphp
                        <tr @if($idx % 2 === 1) class="alt-row" @endif>
                            <td class="text-center" style="width: 3%;">{{ $rowNumber }}</td>
                            <td class="text-center" style="width: 7%;">{{ !empty($row['date']) ? date('d-M-Y', strtotime($row['date'])) : '-' }}</td>
                            <td class="text-start fw-bold" style="width: 8%;">{{ $row['job_card_no'] ?? '-' }}</td>
                            <td class="text-start" style="width: 8%;">{{ $row['brand'] ?? '-' }}</td>
                            <td class="text-start" style="width: 6%;">{{ $row['style'] ?? '-' }}</td>
                            <td class="text-end" style="width: 7%;">{{ number_format((float) ($row['total_fabric'] ?? 0), 2) }}</td>
                            <td class="text-end" style="width: 6%;">{{ number_format((float) ($row['wastage'] ?? 0), 2) }}</td>
                            <td class="text-end" style="width: 5%;">{{ number_format((float) ($row['total_garments'] ?? 0)) }}</td>
                            <td class="text-end" style="width: 7%;">{{ number_format((float) ($row['issue_mtrs'] ?? 0), 2) }}</td>
                            <td class="text-start" style="width: 8%;">{{ $row['issue_plant'] ?? '-' }}</td>
                            <td class="text-end fw-bold" style="width: 7%;">{{ number_format((float) ($row['average'] ?? 0), 2) }}</td>
                            <td class="text-end" style="width: 7%;">{{ number_format((float) ($row['cost_per_pc'] ?? 0), 2) }}</td>
                            <td class="text-end" style="width: 7%;">{{ number_format((float) ($row['rm_cost_per_pc'] ?? 0), 2) }}</td>
                            <td class="text-end" style="width: 7%;">{{ number_format((float) ($row['dhoti_cost_per_pc'] ?? 0), 2) }}</td>
                            <td class="text-center" style="width: 7%;">{{ !empty($row['status']) ? ucfirst($row['status']) : '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
                @if($chunkIndex === $totalChunks - 1)
                    <tfoot>
                        <tr>
                            <td colspan="5" class="text-end" style="width: 32%;">TOTAL</td>
                            <td class="text-end" style="width: 7%;">{{ $totals['total_fabric'] ?? '0.00' }}</td>
                            <td class="text-end" style="width: 6%;">{{ $totals['total_wastage'] ?? '0.00' }}</td>
                            <td class="text-end" style="width: 5%;">{{ $totals['total_garments'] ?? '0' }}</td>
                            <td class="text-end" style="width: 7%;">{{ $totals['total_issue_mtrs'] ?? '0.00' }}</td>
                            <td colspan="6" style="width: 43%;"></td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        @endforeach
    @endif
</body>
</html>

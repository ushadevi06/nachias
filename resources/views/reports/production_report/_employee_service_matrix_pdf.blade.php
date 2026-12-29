<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }}</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 16px 18px;
        }
        * { box-sizing: border-box; }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 8.5px;
            color: #1e293b;
            margin: 0;
            padding: 0;
            background: #ffffff;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            border-bottom: 2px solid #1e293b;
        }
        .header-title {
            font-size: 14px;
            font-weight: bold;
            color: #0f172a;
            text-transform: uppercase;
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
        table.matrix-table {
            width: 100%;
            border-collapse: collapse;
        }
        table.matrix-table th {
            background-color: #1e3a5f;
            color: #ffffff;
            font-weight: bold;
            font-size: 8px;
            padding: 5px 4px;
            border: 1px solid #cbd5e1;
            text-transform: uppercase;
        }
        table.matrix-table td {
            padding: 4px 5px;
            border: 1px solid #cbd5e1;
            font-size: 8.5px;
        }
        table.matrix-table tbody tr:nth-child(even) {
            background-color: #f8fafc;
        }
        table.matrix-table tfoot td {
            background-color: #e2e8f0;
            font-weight: bold;
            color: #0f172a;
            border: 1px solid #cbd5e1;
        }
        .text-center { text-align: center; }
        .text-start { text-align: left; }
        .text-end { text-align: right; }
        .fw-bold { font-weight: bold; }
    </style>
</head>
<body>
    <table class="header-table">
        <tr>
            <td style="width: 68%; vertical-align: top; padding-bottom: 6px;">
                <div class="header-title">NACHIAS | {{ $title }}</div>
                <div class="header-sub">
                    Period:
                    @if(($meta['from_date'] ?? '') === ($meta['to_date'] ?? ''))
                        {{ $meta['from_date'] ?? '-' }}
                    @else
                        {{ $meta['from_date'] ?? '-' }} to {{ $meta['to_date'] ?? '-' }}
                    @endif
                    | Stage: {{ $meta['stage_name'] ?? 'ALL STAGES' }}
                    | Department: {{ $meta['department_name'] ?? 'ALL DEPARTMENTS' }}
                </div>
            </td>
            <td style="width: 32%; vertical-align: top; padding-bottom: 6px;" class="header-meta">
                <div><strong>Employees:</strong> {{ $meta['total_employees'] ?? 0 }} | <strong>Total Completed:</strong> {{ $meta['grand_total'] ?? 0 }}</div>
                <div><strong>Generated:</strong> {{ date('d-m-Y h:i A') }}</div>
            </td>
        </tr>
    </table>

    <table class="matrix-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 35px;">S.NO</th>
                <th class="text-start">EMPLOYEE</th>
                @foreach($columns as $col)
                    <th class="text-center">{{ $col['name'] ?? '' }}</th>
                @endforeach
                <th class="text-end">TOTAL</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $r)
                <tr>
                    <td class="text-center">{{ $r['s_no'] ?? '' }}</td>
                    <td class="text-start fw-bold">{{ $r['name'] ?? '' }}</td>
                    @foreach($columns as $col)
                        <td class="text-center">{{ $r['services'][$col['id']] ?? '' }}</td>
                    @endforeach
                    <td class="text-end fw-bold">{{ $r['row_total_fmt'] ?? '' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($columns) + 3 }}" class="text-center" style="padding: 14px;">No records found for selected filters.</td>
                </tr>
            @endforelse
        </tbody>
        @if(!empty($rows))
            <tfoot>
                <tr>
                    <td colspan="2" class="text-start">TOTAL</td>
                    @foreach($columns as $col)
                        <td class="text-center">{{ $totals['services'][$col['id']] ?? '0' }}</td>
                    @endforeach
                    <td class="text-end">{{ $totals['grand_total_fmt'] ?? '0' }}</td>
                </tr>
            </tfoot>
        @endif
    </table>
</body>
</html>

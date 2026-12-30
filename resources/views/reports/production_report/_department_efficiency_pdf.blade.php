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
            letter-spacing: 0.3px;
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
        table.report-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        table.report-table th {
            background-color: #1e3a5f;
            color: #ffffff;
            font-weight: bold;
            font-size: 8px;
            padding: 6px 5px;
            border: 1px solid #cbd5e1;
            text-transform: uppercase;
        }
        table.report-table td {
            padding: 5px;
            border: 1px solid #cbd5e1;
            vertical-align: middle;
            font-size: 8.5px;
        }
        table.report-table tr {
            page-break-inside: avoid;
        }
        table.report-table tbody tr:nth-child(even) {
            background-color: #f8fafc;
        }
        table.report-table tfoot td {
            background-color: #e2e8f0;
            font-weight: bold;
            color: #0f172a;
            border: 1px solid #cbd5e1;
            padding: 6px 5px;
            font-size: 8.5px;
        }
        .text-center { text-align: center; }
        .text-start { text-align: left; }
        .text-end { text-align: right; }
        .fw-bold { font-weight: bold; }
        .text-success { color: #15803d; }
        .text-danger { color: #b91c1c; }
        .text-primary { color: #1d4ed8; }
        .text-muted { color: #64748b; }
    </style>
</head>
<body>
    @php
        $cleanCell = function ($val) {
            return trim(html_entity_decode(strip_tags((string) ($val ?? '')), ENT_QUOTES, 'UTF-8'));
        };
    @endphp

    <table class="header-table">
        <tr>
            <td style="width: 65%; vertical-align: top; padding-bottom: 6px;">
                <div class="header-title">NACHIAS | {{ $title }}</div>
                <div class="header-sub">
                    Period:
                    @if(!empty($filters['from_date']) && !empty($filters['to_date']))
                        @if($filters['from_date'] === $filters['to_date'])
                            {{ $filters['from_date'] }}
                        @else
                            {{ $filters['from_date'] }} to {{ $filters['to_date'] }}
                        @endif
                    @elseif(!empty($filters['from_date']))
                        From {{ $filters['from_date'] }}
                    @elseif(!empty($filters['to_date']))
                        Up to {{ $filters['to_date'] }}
                    @else
                        Current Month
                    @endif
                    | Unit: {{ $unitName ?: 'ALL UNITS' }}
                    | Working Days: {{ $meta['working_days'] ?? '-' }}
                </div>
            </td>
            <td style="width: 35%; vertical-align: top; padding-bottom: 6px;" class="header-meta">
                <div><strong>Overall Efficiency:</strong> {{ $meta['overall_efficiency'] ?? '0%' }} | <strong>Total Actual:</strong> {{ $meta['total_actual'] ?? '0 Pcs' }}</div>
                <div><strong>Generated:</strong> {{ date('d-m-Y h:i A') }}</div>
            </td>
        </tr>
    </table>

    <table class="report-table">
        <thead>
            <tr>
                <th class="text-start">Operation / Department</th>
                <th class="text-end">Target</th>
                <th class="text-end">Cost</th>
                <th class="text-center">Working Days</th>
                <th class="text-end">Target Total</th>
                <th class="text-end">Plan</th>
                <th class="text-end">Actual</th>
                <th class="text-end">Pending</th>
                <th class="text-center">Efficiency</th>
                <th class="text-end">Per Day</th>
                <th class="text-end">Actual Cost</th>
                <th class="text-end">Diff</th>
                <th class="text-center">Loss / Profit</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $r)
                @php
                    $operation = $cleanCell($r['operation'] ?? '');
                    $target = $cleanCell($r['target'] ?? '-');
                    $cost = $cleanCell($r['cost'] ?? '-');
                    $workingDays = $cleanCell($r['working_days'] ?? '-');
                    $targetTotal = $cleanCell($r['target_total'] ?? '-');
                    $plan = $cleanCell($r['plan'] ?? '0');
                    $actual = $cleanCell($r['actual'] ?? '0');
                    $pending = $cleanCell($r['pending'] ?? '-');
                    $efficiency = $cleanCell($r['efficiency'] ?? '-');
                    $perDay = $cleanCell($r['per_day'] ?? '-');
                    $actualCost = $cleanCell($r['actual_cost'] ?? '-');
                    $diff = $cleanCell($r['diff'] ?? '-');
                    $lossProfit = $cleanCell($r['loss_profit'] ?? '-');

                    $pendingNeg = str_starts_with($pending, '-');
                    $diffNeg = str_starts_with($diff, '-');
                @endphp
                <tr>
                    <td class="text-start fw-bold">{{ $operation }}</td>
                    <td class="text-end">{{ $target }}</td>
                    <td class="text-end">{{ $cost }}</td>
                    <td class="text-center">{{ $workingDays }}</td>
                    <td class="text-end">{{ $targetTotal }}</td>
                    <td class="text-end text-primary fw-bold">{{ $plan }}</td>
                    <td class="text-end text-success fw-bold">{{ $actual }}</td>
                    <td class="text-end fw-bold {{ $pending === '-' ? 'text-muted' : ($pendingNeg ? 'text-danger' : 'text-success') }}">{{ $pending }}</td>
                    <td class="text-center fw-bold">{{ $efficiency }}</td>
                    <td class="text-end">{{ $perDay }}</td>
                    <td class="text-end">{{ $actualCost }}</td>
                    <td class="text-end fw-bold {{ $diff === '-' ? 'text-muted' : ($diffNeg ? 'text-danger' : 'text-success') }}">{{ $diff }}</td>
                    <td class="text-center fw-bold {{ $lossProfit === 'Loss' ? 'text-danger' : ($lossProfit === 'Profit' ? 'text-success' : 'text-muted') }}">{{ $lossProfit }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="13" class="text-center text-muted" style="padding: 12px;">No records found for selected filters.</td>
                </tr>
            @endforelse
        </tbody>
        @if(!empty($rows))
            <tfoot>
                <tr>
                    <td class="text-start">TOTAL</td>
                    <td class="text-end">{{ $meta['total_target'] ?? '-' }}</td>
                    <td class="text-end">{{ $meta['total_cost'] ?? '-' }}</td>
                    <td class="text-center">{{ $meta['working_days'] ?? '-' }}</td>
                    <td class="text-end">{{ $meta['total_target_total'] ?? '-' }}</td>
                    <td class="text-end text-primary">{{ $meta['total_plan'] ?? '-' }}</td>
                    <td class="text-end text-success">{{ $meta['total_actual'] ?? '-' }}</td>
                    <td class="text-end">{{ $meta['total_pending'] ?? '-' }}</td>
                    <td class="text-center">{{ $meta['overall_efficiency'] ?? '-' }}</td>
                    <td class="text-end">-</td>
                    <td class="text-end">{{ $meta['total_actual_cost'] ?? '-' }}</td>
                    <td class="text-end">{{ $meta['total_diff'] ?? '-' }}</td>
                    <td class="text-center">{{ $meta['total_loss_profit'] ?? '-' }}</td>
                </tr>
            </tfoot>
        @endif
    </table>
</body>
</html>

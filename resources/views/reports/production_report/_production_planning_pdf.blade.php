<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 18px 20px;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 9px;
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
            padding-bottom: 6px;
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

        .kpi-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            font-size: 8px;
        }

        .kpi-table td {
            border: 1px solid #cbd5e1;
            padding: 5px 6px;
            text-align: center;
            background-color: #f8fafc;
            width: 14.28%;
        }

        .kpi-label {
            display: block;
            font-size: 7px;
            color: #475569;
            text-transform: uppercase;
            margin-bottom: 2px;
        }

        .kpi-value {
            font-size: 10px;
            font-weight: bold;
            color: #0f172a;
        }

        table.report-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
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
            word-wrap: break-word;
        }

        table.report-table tr {
            page-break-inside: avoid;
        }

        table.report-table tbody tr.item-row:nth-child(even) {
            background-color: #f8fafc;
        }

        table.report-table tbody tr.group-header-row td {
            background-color: #e2e8f0;
            font-weight: bold;
            color: #0f172a;
        }

        table.report-table tbody tr.group-total-row td {
            background-color: #f1f5f9;
            font-weight: bold;
            color: #0f172a;
        }

        table.report-table tfoot td {
            background-color: #1e3a5f;
            color: #ffffff;
            font-weight: bold;
            font-size: 8.5px;
            padding: 6px 5px;
            border: 1px solid #1e3a5f;
        }

        .text-center { text-align: center; }
        .text-start { text-align: left; }
        .text-end { text-align: right; }
        .fw-bold { font-weight: bold; }
        .text-primary { color: #1d4ed8; }
        .text-success { color: #15803d; }
        .text-danger { color: #b91c1c; }
    </style>
</head>
<body>
    <table class="header-table">
        <tr>
            <td style="width: 65%; vertical-align: top;">
                <div class="header-title">NACHIAS | {{ $title }}</div>
                <div class="header-sub">
                    Period:
                    @if(($meta['from_date'] ?? '') === ($meta['to_date'] ?? ''))
                        {{ $meta['from_date'] ?? '-' }}
                    @else
                        {{ $meta['from_date'] ?? '-' }} to {{ $meta['to_date'] ?? '-' }}
                    @endif
                    | Stage: {{ $meta['stage_name'] ?? 'CUTTING' }}
                    @if(!empty($filters['search']))
                        | Search: {{ $filters['search'] }}
                    @endif
                </div>
            </td>
            <td style="width: 35%; vertical-align: top;" class="header-meta">
                <div><strong>Date:</strong> {{ ($meta['from_date'] ?? '') === ($meta['to_date'] ?? '') ? ($meta['from_date'] ?? '-') : (($meta['from_date'] ?? '-') . ' to ' . ($meta['to_date'] ?? '-')) }}</div>
                <div><strong>Generated:</strong> {{ date('d-m-Y h:i A') }}</div>
            </td>
        </tr>
    </table>

    <table class="kpi-table">
        <tr>
            <td>
                <span class="kpi-label">Total Employees</span>
                <span class="kpi-value text-primary">{{ $meta['total_employees'] ?? 0 }}</span>
            </td>
            <td>
                <span class="kpi-label">Working Hours</span>
                <span class="kpi-value">{{ $meta['total_hours'] ?? '0.0' }}</span>
            </td>
            <td>
                <span class="kpi-label">Plan Qty</span>
                <span class="kpi-value">{{ $meta['total_plan'] ?? 0 }}</span>
            </td>
            <td>
                <span class="kpi-label">Issue Qty</span>
                <span class="kpi-value">{{ $meta['total_issue'] ?? 0 }}</span>
            </td>
            <td>
                <span class="kpi-label">Finish Qty</span>
                <span class="kpi-value text-success">{{ $meta['total_finish'] ?? 0 }}</span>
            </td>
            <td>
                <span class="kpi-label">Pending Qty</span>
                <span class="kpi-value text-danger">{{ $meta['total_pending'] ?? 0 }}</span>
            </td>
            <td>
                <span class="kpi-label">Target Qty</span>
                <span class="kpi-value">{{ $meta['total_target'] ?? '-' }}</span>
                @if(!empty($meta['target_status_key']) && $meta['target_status_key'] !== 'none')
                    <div style="font-size: 7px; font-weight: bold;" class="{{ $meta['target_status_key'] === 'achieved' ? 'text-success' : 'text-danger' }}">
                        {{ $meta['target_status'] }} ({{ $meta['target_pct'] }}%)
                    </div>
                @endif
            </td>
        </tr>
    </table>

    <table class="report-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 13%;">C.NO</th>
                <th class="text-center" style="width: 15%;">BRAND</th>
                <th class="text-center" style="width: 16%;">STYLE</th>
                <th class="text-center" style="width: 9%;">QTY</th>
                <th class="text-end" style="width: 8%;">HRS</th>
                <th class="text-end" style="width: 13%;">ISSUE</th>
                <th class="text-end" style="width: 13%;">FINISH</th>
                <th class="text-end" style="width: 13%;">PENDING</th>
            </tr>
        </thead>
        <tbody>
            @forelse($groups as $g)
                @php
                    $empGroups = !empty($g['employees'])
                        ? $g['employees']
                        : [['employee' => $g['employee'] ?? '', 'items' => $g['items'] ?? [], 'total_finish_fmt' => $g['total_finish_fmt'] ?? '0']];
                @endphp
                <tr class="group-header-row">
                    <td colspan="2"></td>
                    <td colspan="2" class="text-start">
                        {{ $g['work'] ?? '' }}
                        @if(!empty($g['work_target_label']))
                            <span style="font-weight: normal; font-size: 7.5px; color: #475569;">{{ $g['work_target_label'] }}</span>
                        @endif
                    </td>
                    <td colspan="4" class="text-start text-primary">{{ count($empGroups) === 1 ? ($g['employee'] ?? '') : '' }}</td>
                </tr>
                @foreach($empGroups as $eg)
                    @if(count($empGroups) > 1)
                        <tr class="group-total-row">
                            <td colspan="4"></td>
                            <td colspan="4" class="text-start text-primary">{{ $eg['employee'] ?? '' }}</td>
                        </tr>
                    @endif
                    @foreach(($eg['items'] ?? []) as $item)
                        <tr class="item-row">
                            <td class="text-center fw-bold">{{ $item['cut_no'] ?? '' }}</td>
                            <td class="text-center">{{ $item['brand'] ?? '-' }}</td>
                            <td class="text-center">{{ $item['style'] ?? '-' }}</td>
                            <td class="text-center">{{ $item['qty'] ?? '-' }}</td>
                            <td class="text-end">{{ $item['hrs'] ?? '0.0' }}</td>
                            <td class="text-end">{{ $item['issue'] ?? '0' }}</td>
                            <td class="text-end text-success fw-bold">{{ $item['finish'] ?? '0' }}</td>
                            <td class="text-end text-danger">{{ $item['pending'] ?? '0' }}</td>
                        </tr>
                    @endforeach
                    <tr class="group-total-row">
                        <td colspan="4" class="text-end" style="font-weight: normal; font-size: 7.5px; color: #475569;">
                            @if(($eg['target'] ?? 0) > 0)
                                Target: <strong>{{ $eg['target_fmt'] }}</strong> |
                                <span class="{{ ($eg['target_status_key'] ?? '') === 'achieved' ? 'text-success' : 'text-danger' }} fw-bold">
                                    {{ $eg['target_status'] }} ({{ $eg['target_pct'] }}%)
                                </span>
                            @endif
                        </td>
                        <td class="text-end fw-bold">{{ $eg['total_hours_fmt'] ?? '' }}</td>
                        <td></td>
                        <td class="text-end fw-bold">{{ $eg['total_finish_fmt'] ?? '0' }}</td>
                        <td></td>
                    </tr>
                @endforeach
                @if(count($empGroups) > 1)
                    <tr class="group-header-row">
                        <td colspan="5" class="text-end" style="font-weight: normal; font-size: 7.5px; color: #334155;">
                            @if(($g['target'] ?? 0) > 0)
                                Target: <strong>{{ $g['target_fmt'] }}</strong> |
                                <span class="{{ ($g['target_status_key'] ?? '') === 'achieved' ? 'text-success' : 'text-danger' }} fw-bold">
                                    {{ $g['target_status'] }} ({{ $g['target_pct'] }}%)
                                </span>
                            @endif
                        </td>
                        <td class="text-end fw-bold">{{ $g['work'] ?? '' }} TOTAL</td>
                        <td class="text-end fw-bold">{{ $g['total_finish_fmt'] ?? '0' }}</td>
                        <td></td>
                    </tr>
                @endif
            @empty
                <tr>
                    <td colspan="8" class="text-center" style="padding: 16px;">No records found for selected filters.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    @if(!empty($groups))
        @php
            $sumHrs = 0;
            $sumIssue = 0;
            $sumFinish = 0;
            $sumFinishTargeted = 0;
            $sumPending = 0;
            $sumTarget = 0;
        @endphp
        <div style="font-size: 10px; font-weight: bold; color: #0f172a; margin: 10px 0 4px 0; text-transform: uppercase;">Service Summary</div>
        <table class="report-table" style="margin-bottom: 0;">
            <thead>
                <tr>
                    <th class="text-start" style="width: 22%;">SERVICE</th>
                    <th class="text-center" style="width: 9%;">EMPLOYEES</th>
                    <th class="text-end" style="width: 9%;">HRS</th>
                    <th class="text-end" style="width: 12%;">ISSUE</th>
                    <th class="text-end" style="width: 12%;">FINISH</th>
                    <th class="text-end" style="width: 11%;">PENDING</th>
                    <th class="text-end" style="width: 11%;">TARGET</th>
                    <th class="text-center" style="width: 14%;">STATUS</th>
                </tr>
            </thead>
            <tbody>
                @foreach($groups as $g)
                    @php
                        $empCount = !empty($g['employees']) ? count($g['employees']) : 1;
                        $sumHrs += (float) ($g['service_hours'] ?? 0);
                        $sumIssue += (float) ($g['total_issue'] ?? 0);
                        $sumFinish += (float) ($g['total_finish'] ?? 0);
                        if ((float) ($g['target'] ?? 0) > 0) {
                            $sumFinishTargeted += (float) ($g['total_finish'] ?? 0);
                        }
                        $sumPending += (float) ($g['total_pending'] ?? 0);
                        $sumTarget += (float) ($g['target'] ?? 0);
                        $gStatusKey = $g['target_status_key'] ?? 'none';
                        $gStatusClass = $gStatusKey === 'achieved' ? 'text-success' : ($gStatusKey === 'below' ? 'text-danger' : '');
                        $gStatusText = ($g['target'] ?? 0) > 0 ? (($g['target_status'] ?? '') . ' (' . (!empty($g['target_diff_fmt']) && $g['target_diff_fmt'] !== '-' ? $g['target_diff_fmt'] . ' | ' : '') . ($g['target_pct'] ?? 0) . '%)') : 'No Target';
                    @endphp
                    <tr class="item-row">
                        <td class="text-start fw-bold">
                            {{ $g['work'] ?? '' }}
                            @if(!empty($g['work_target_label']))
                                <span style="font-weight: normal; font-size: 7.5px; color: #475569;">{{ $g['work_target_label'] }}</span>
                            @endif
                        </td>
                        <td class="text-center">{{ $empCount }}</td>
                        <td class="text-end">{{ $g['service_hours_fmt'] ?? number_format((float) ($g['service_hours'] ?? 0), 1) }}</td>
                        <td class="text-end">{{ $g['total_issue_fmt'] ?? '0' }}</td>
                        <td class="text-end text-success fw-bold">{{ $g['total_finish_fmt'] ?? '0' }}</td>
                        <td class="text-end text-danger">{{ $g['total_pending_fmt'] ?? '0' }}</td>
                        <td class="text-end fw-bold">{{ $g['target_fmt'] ?? '-' }}</td>
                        <td class="text-center fw-bold {{ $gStatusClass }}">{{ $gStatusText }}</td>
                    </tr>
                @endforeach
                @php
                    $ovStatusText = 'No Target';
                    $ovStatusClass = '';
                    if ($sumTarget > 0) {
                        $ovPct = round(($sumFinishTargeted / $sumTarget) * 100, 1);
                        $ovDiff = $sumFinishTargeted - $sumTarget;
                        $ovDiffFmt = ($ovDiff > 0 ? '+' : '') . number_format($ovDiff, 0);
                        $ovAchieved = $sumFinishTargeted >= $sumTarget;
                        $ovStatusText = ($ovAchieved ? 'Achieved' : 'Below Target') . ' (' . $ovDiffFmt . ' | ' . $ovPct . '%)';
                        $ovStatusClass = $ovAchieved ? 'text-success' : 'text-danger';
                    }
                @endphp
                <tr class="group-header-row">
                    <td class="text-start">TOTAL</td>
                    <td class="text-center">-</td>
                    <td class="text-end">{{ number_format($sumHrs, 1) }}</td>
                    <td class="text-end">{{ number_format($sumIssue, 0) }}</td>
                    <td class="text-end text-success">{{ number_format($sumFinish, 0) }}</td>
                    <td class="text-end text-danger">{{ number_format($sumPending, 0) }}</td>
                    <td class="text-end">{{ $sumTarget > 0 ? number_format($sumTarget, 0) : '-' }}</td>
                    <td class="text-center {{ $ovStatusClass }}">{{ $ovStatusText }}</td>
                </tr>
            </tbody>
        </table>
    @endif
</body>
</html>

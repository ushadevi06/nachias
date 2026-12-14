<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Brandwise Finalized Stock Report</title>
    <style>
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 10px;
            color: #1e293b;
            margin: 0;
            padding: 12px 16px;
        }
        .header {
            border-bottom: 2px solid #5a5fe0;
            padding-bottom: 8px;
            margin-bottom: 10px;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
        }
        .title {
            font-size: 15px;
            font-weight: bold;
            color: #1e293b;
            margin: 0 0 2px 0;
        }
        .subtitle {
            font-size: 9.5px;
            color: #64748b;
            margin: 0;
        }
        .meta {
            text-align: right;
            font-size: 9px;
            color: #475569;
            line-height: 1.4;
        }
        .filters {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 4px;
            padding: 6px 10px;
            margin-bottom: 10px;
            font-size: 9px;
            color: #334155;
        }
        .filters span {
            margin-right: 14px;
        }
        .kpi-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px 0;
            margin: 0 -6px 10px -6px;
        }
        .kpi-card {
            border: 1px solid #e2e8f0;
            border-radius: 4px;
            padding: 6px 8px;
            background: #ffffff;
            width: 16.66%;
        }
        .kpi-label {
            font-size: 8.5px;
            color: #64748b;
            margin-bottom: 2px;
        }
        .kpi-val {
            font-size: 12px;
            font-weight: bold;
            color: #0f172a;
        }
        .data-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }
        .data-table th {
            background-color: #f1f5f9;
            color: #334155;
            font-weight: bold;
            font-size: 9px;
            padding: 6px 6px;
            border: 1px solid #cbd5e1;
            text-transform: uppercase;
        }
        .data-table td {
            padding: 5px 6px;
            border: 1px solid #e2e8f0;
            font-size: 9.5px;
        }
        .data-table tfoot th {
            background-color: #eef2ff;
            font-weight: bold;
            font-size: 9.5px;
            padding: 6px;
            border: 1px solid #cbd5e1;
        }
        .text-end { text-align: right; }
        .text-center { text-align: center; }
        .text-start { text-align: left; }
        .text-success { color: #16a34a; }
        .text-danger { color: #dc2626; }
        .text-primary { color: #4f46e5; }
        .text-info { color: #0284c7; }
        .text-warning { color: #d97706; }
        .text-muted { color: #64748b; }
        .fw-bold { font-weight: bold; }
        .badge {
            display: inline-block;
            padding: 1px 5px;
            font-size: 8px;
            font-weight: bold;
            border-radius: 3px;
        }
        .bg-label-warning {
            background-color: #fef3c7;
            color: #b45309;
        }
        .bg-label-danger {
            background-color: #fee2e2;
            color: #b91c1c;
        }
        .me-1 { margin-right: 4px; }
        .bottom-grid {
            width: 100%;
            border-collapse: collapse;
            page-break-inside: avoid;
        }
        .bottom-col-chart {
            width: 56%;
            vertical-align: top;
            padding-right: 8px;
        }
        .bottom-col-insights {
            width: 44%;
            vertical-align: top;
            padding-left: 4px;
        }
        .chart-box {
            border: 1px solid #cbd5e1;
            background: #ffffff;
            border-radius: 4px;
            padding: 8px 10px;
            page-break-inside: avoid;
        }
        .chart-header-table {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 5px;
            margin-bottom: 8px;
        }
        .chart-title {
            font-size: 10.5px;
            font-weight: bold;
            color: #1e293b;
        }
        .chart-subtitle {
            font-size: 8px;
            color: #64748b;
        }
        .chart-legend {
            text-align: right;
            font-size: 8px;
            color: #334155;
        }
        .legend-dot {
            display: inline-block;
            width: 8px;
            height: 8px;
            border-radius: 2px;
            margin-right: 3px;
            vertical-align: middle;
        }
        .bar-row {
            margin-bottom: 7px;
        }
        .bar-label-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 2px;
        }
        .bar-label-left {
            font-size: 8.5px;
            font-weight: bold;
            color: #1e293b;
        }
        .bar-label-right {
            text-align: right;
            font-size: 8px;
            color: #64748b;
        }
        .bar-track-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            background-color: #f1f5f9;
        }
        .bar-track-table td {
            height: 11px;
            padding: 0;
            border: none;
        }
        .insights-box {
            border: 1px solid #cbd5e1;
            border-left: 4px solid #5a5fe0;
            background: #f8fafc;
            border-radius: 4px;
            padding: 8px 12px;
            page-break-inside: avoid;
        }
        .insights-title {
            font-size: 11px;
            font-weight: bold;
            color: #1e293b;
            margin: 0 0 6px 0;
        }
        .insights-list {
            margin: 0;
            padding-left: 16px;
            font-size: 9.5px;
            line-height: 1.5;
        }
        .insights-list li {
            margin-bottom: 3px;
        }
        .management-decision {
            margin-top: 8px;
            padding-top: 6px;
            border-top: 1px solid #cbd5e1;
            font-size: 9.5px;
            line-height: 1.45;
            color: #0f172a;
        }
    </style>
</head>
<body>
    <div class="header">
        <table class="header-table">
            <tr>
                <td>
                    <div class="title">NACHIAS | BRAND-WISE FINALIZED STOCK REPORT</div>
                    <div class="subtitle">System Stock vs Physical Scanned, Excess, Shortage, Difference &amp; Final Stock</div>
                </td>
                <td class="meta">
                    <div><strong>Generated:</strong> {{ $generatedAt }}</div>
                    <div><strong>Mode:</strong> {{ $filters['session_mode'] }}</div>
                </td>
            </tr>
        </table>
    </div>

    <div class="filters">
        <span><strong>Date Range:</strong> {{ $filters['date_range'] }}</span>
        <span><strong>Brand:</strong> {{ $filters['brand'] }}</span>
        <span><strong>Warehouse:</strong> {{ $filters['warehouse'] }}</span>
        <span><strong>Store Location:</strong> {{ $filters['store'] }}</span>
    </div>

    @php
        $diff = (float) ($summary['difference_qty'] ?? 0);
        $diffSign = $diff > 0 ? '+' : '';
        $diffClass = $diff > 0 ? 'text-success' : ($diff < 0 ? 'text-danger' : '');
    @endphp

    <table class="kpi-table">
        <tr>
            <td class="kpi-card">
                <div class="kpi-label">System Stock</div>
                <div class="kpi-val">{{ number_format($summary['system_qty'] ?? 0) }}</div>
            </td>
            <td class="kpi-card">
                <div class="kpi-label">Scanned (Final)</div>
                <div class="kpi-val text-primary">{{ number_format($summary['scanned_qty'] ?? 0) }}</div>
            </td>
            <td class="kpi-card">
                <div class="kpi-label">Excess (+)</div>
                <div class="kpi-val text-success">+{{ number_format($summary['excess_qty'] ?? 0) }}</div>
            </td>
            <td class="kpi-card">
                <div class="kpi-label">Shortage (-)</div>
                <div class="kpi-val text-danger">-{{ number_format($summary['shortage_qty'] ?? 0) }}</div>
            </td>
            <td class="kpi-card">
                <div class="kpi-label">Net Difference</div>
                <div class="kpi-val {{ $diffClass }}">{{ $diffSign }}{{ number_format($diff) }}</div>
            </td>
            <td class="kpi-card">
                <div class="kpi-label">Accuracy %</div>
                <div class="kpi-val text-info">{{ $summary['accuracy_pct'] ?? 0 }}%</div>
            </td>
        </tr>
    </table>

    <table class="data-table">
        <thead>
            <tr>
                <th class="text-start">Brand</th>
                <th class="text-end">System Stock</th>
                <th class="text-end">Scanned</th>
                <th class="text-end text-success">Excess</th>
                <th class="text-end text-danger">Shortage</th>
                <th class="text-end">Difference</th>
                <th class="text-end text-primary">Final</th>
                <th class="text-center">Accuracy %</th>
                <th class="text-end text-warning">Old Stock (90+D)</th>
                <th class="text-end">Final Value</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $r)
                @php
                    $rDiff = (float) $r['difference_qty'];
                    $rDiffSign = $rDiff > 0 ? '+' : '';
                    $rDiffCls = $rDiff > 0 ? 'text-success' : ($rDiff < 0 ? 'text-danger' : 'text-muted');
                    $rOld90 = (float) ($r['old_90_qty'] ?? 0);
                    $rOld90Pct = (float) ($r['old_90_pct'] ?? 0);
                    $rOld90Badge = $rOld90Pct >= 50 ? 'bg-label-danger' : 'bg-label-warning';
                @endphp
                <tr>
                    <td>
                        <div class="fw-bold">{{ $r['brand'] }}</div>
                        <div class="text-muted" style="font-size: 8px;">{{ $r['session_count'] }} session(s) • Last: {{ $r['last_finalized_at'] }}</div>
                    </td>
                    <td class="text-end">{{ number_format($r['system_qty']) }}</td>
                    <td class="text-end fw-bold">{{ number_format($r['scanned_qty']) }}</td>
                    <td class="text-end text-success">{{ $r['excess_qty'] > 0 ? '+' . number_format($r['excess_qty']) : '0' }}</td>
                    <td class="text-end text-danger">{{ $r['shortage_qty'] > 0 ? '-' . number_format($r['shortage_qty']) : '0' }}</td>
                    <td class="text-end fw-bold {{ $rDiffCls }}">{{ $rDiffSign }}{{ number_format($rDiff) }}</td>
                    <td class="text-end fw-bold text-primary">{{ number_format($r['final_qty']) }}</td>
                    <td class="text-center fw-bold">{{ $r['accuracy_pct'] }}%</td>
                    <td class="text-end">
                        @if($rOld90 > 0)
                            <span class="badge {{ $rOld90Badge }}">{{ number_format($rOld90) }} ({{ $rOld90Pct }}%)</span>
                        @else
                            <span class="text-muted">0</span>
                        @endif
                    </td>
                    <td class="text-end">&#8377;{{ number_format($r['final_value'], 2) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" class="text-center text-muted">No finalized stock data found.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            @php
                $totOld90 = (float) ($summary['old_90_qty'] ?? 0);
                $totOld90Pct = (float) ($summary['old_90_pct'] ?? 0);
            @endphp
            <tr>
                <th class="text-start">TOTAL</th>
                <th class="text-end">{{ number_format($summary['system_qty'] ?? 0) }}</th>
                <th class="text-end">{{ number_format($summary['scanned_qty'] ?? 0) }}</th>
                <th class="text-end text-success">+{{ number_format($summary['excess_qty'] ?? 0) }}</th>
                <th class="text-end text-danger">-{{ number_format($summary['shortage_qty'] ?? 0) }}</th>
                <th class="text-end {{ $diffClass }}">{{ $diffSign }}{{ number_format($diff) }}</th>
                <th class="text-end text-primary">{{ number_format($summary['final_qty'] ?? 0) }}</th>
                <th class="text-center">{{ $summary['accuracy_pct'] ?? 0 }}%</th>
                <th class="text-end text-warning">
                    @if($totOld90 > 0)
                        {{ number_format($totOld90) }} <span class="text-muted">({{ $totOld90Pct }}%)</span>
                    @else
                        0
                    @endif
                </th>
                <th class="text-end">&#8377;{{ number_format($summary['final_value'] ?? 0, 2) }}</th>
            </tr>
        </tfoot>
    </table>

    @php
        $chartItems = $chart ?? [];
        $maxChartVal = 1;
        foreach ($chartItems as $ci) {
            $maxChartVal = max($maxChartVal, (float) ($ci['final_qty'] ?? 0), (float) ($ci['system_qty'] ?? 0));
        }
    @endphp

    <table class="bottom-grid">
        <tr>
            <td class="bottom-col-chart">
                <div class="chart-box">
                    <table class="chart-header-table">
                        <tr>
                            <td style="padding-bottom: 4px;">
                                <div class="chart-title">Finalized Stock by Brand</div>
                                <div class="chart-subtitle">Final (Physical) vs System Stock</div>
                            </td>
                            <td class="chart-legend" style="padding-bottom: 4px;">
                                <span style="margin-right: 8px;"><span class="legend-dot" style="background-color: #696cff;"></span>Fresh Stock</span>
                                <span><span class="legend-dot" style="background-color: #ff9f43;"></span>Old Stock (90+ Days)</span>
                            </td>
                        </tr>
                    </table>

                    @forelse($chartItems as $item)
                        @php
                            $cFinal = (float) ($item['final_qty'] ?? 0);
                            $cSys = (float) ($item['system_qty'] ?? 0);
                            $cOld90 = min($cFinal, (float) ($item['old_90_qty'] ?? 0));
                            $cFresh = max(0, $cFinal - $cOld90);
                            $cOld90PctLabel = (float) ($item['old_90_pct'] ?? 0);

                            $freshBarPct = round(min(100, ($cFresh / $maxChartVal) * 100), 2);
                            $oldBarPct = round(min(100 - $freshBarPct, ($cOld90 / $maxChartVal) * 100), 2);
                            $remBarPct = round(max(0, 100 - $freshBarPct - $oldBarPct), 2);
                        @endphp
                        <div class="bar-row">
                            <table class="bar-label-table">
                                <tr>
                                    <td class="bar-label-left">
                                        {{ $item['brand'] }}
                                        @if($cOld90 > 0)
                                            <span class="badge bg-label-warning" style="margin-left: 4px;">Old 90+d: {{ number_format($cOld90) }} ({{ $cOld90PctLabel }}%)</span>
                                        @endif
                                    </td>
                                    <td class="bar-label-right">
                                        Final: <strong class="text-primary">{{ number_format($cFinal) }}</strong> (Sys: {{ number_format($cSys) }})
                                    </td>
                                </tr>
                            </table>
                            <table class="bar-track-table">
                                <tr>
                                    @if($freshBarPct > 0)
                                        <td style="width: {{ $freshBarPct }}%; background-color: #696cff;"></td>
                                    @endif
                                    @if($oldBarPct > 0)
                                        <td style="width: {{ $oldBarPct }}%; background-color: #ff9f43;"></td>
                                    @endif
                                    @if($remBarPct > 0)
                                        <td style="width: {{ $remBarPct }}%; background-color: #f1f5f9;"></td>
                                    @endif
                                </tr>
                            </table>
                        </div>
                    @empty
                        <div class="text-center text-muted" style="padding: 12px 0;">No finalized brand stock data found.</div>
                    @endforelse
                </div>
            </td>
            <td class="bottom-col-insights">
                <div class="insights-box">
                    <div class="insights-title">Key findings – management attention required</div>
                    <ul class="insights-list">
                        @forelse($insights as $line)
                            <li>{!! $line !!}</li>
                        @empty
                            <li class="text-muted">No key findings available for the selected filters.</li>
                        @endforelse
                    </ul>
                    @if(!empty($managementDecision))
                        <div class="management-decision">
                            <strong>Management decision:</strong> {!! $managementDecision !!}
                        </div>
                    @endif
                </div>
            </td>
        </tr>
    </table>
</body>
</html>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Daily Sales MIS Report - {{ $mis['as_on_label'] }}</title>
    <style>
        @page {
            margin: 10px 14px;
        }
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 10.5px;
            color: #1e293b;
            margin: 0;
            padding: 0;
        }
        .header {
            border-bottom: 2px solid #5a5fe0;
            padding-bottom: 6px;
            margin-bottom: 8px;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
        }
        .title {
            font-size: 16px;
            font-weight: bold;
            color: #0f172a;
        }
        .subtitle {
            font-size: 10px;
            color: #64748b;
            margin-top: 2px;
        }
        .meta {
            text-align: right;
            font-size: 10px;
            color: #475569;
            line-height: 1.35;
        }
        .kpi-grid {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px 0;
            margin: 0 -6px 8px -6px;
        }
        .kpi-card {
            width: 33.33%;
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            padding: 7px 9px;
            vertical-align: top;
        }
        .kpi-today { background-color: #f3fdf5; border-left: 4px solid #16a34a; }
        .kpi-month { background-color: #f0f4fd; border-left: 4px solid #4f46e5; }
        .kpi-year  { background-color: #fefce8; border-left: 4px solid #d97706; }
        .kpi-top-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 4px;
        }
        .kpi-pill {
            display: inline-block;
            padding: 2px 6px;
            font-size: 9.5px;
            font-weight: bold;
            color: #ffffff;
            border-radius: 3px;
        }
        .pill-green { background-color: #16a34a; }
        .pill-indigo { background-color: #4f46e5; }
        .pill-amber { background-color: #d97706; }
        .kpi-period {
            text-align: right;
            font-size: 9.5px;
            font-weight: bold;
            color: #475569;
        }
        .kpi-main {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 3px;
            padding: 5px 7px;
            margin-bottom: 5px;
        }
        .kpi-main-label {
            font-size: 8.5px;
            color: #1e293b;
            text-transform: uppercase;
            font-weight: bold;
        }
        .kpi-main-qty {
            font-size: 14.5px;
            font-weight: bold;
            margin: 2px 0 1px 0;
        }
        .kpi-main-val {
            font-size: 14.5px;
            font-weight: bold;
            margin: 0 0 2px 0;
        }
        .kpi-sub-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 9.5px;
        }
        .kpi-mini-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 4px 0;
            margin: 0 -4px;
        }
        .kpi-mini-cell {
            width: 50%;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 3px;
            padding: 4px 6px;
        }
        .mini-lbl { font-size: 8.5px; font-weight: bold; color: #1e293b; }
        .mini-val { font-size: 11px; font-weight: bold; color: #0f172a; }
        .mini-qty { font-size: 10px; font-weight: bold; color: #334155; }

        .badge {
            display: inline-block;
            padding: 1px 4px;
            font-size: 8.5px;
            font-weight: bold;
            border-radius: 3px;
        }
        .badge-up { background-color: #dcfce7; color: #15803d; }
        .badge-down { background-color: #fee2e2; color: #b91c1c; }
        .badge-neutral { background-color: #e2e8f0; color: #334155; }

        .charts-grid {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
        }
        .chart-col-left {
            width: 52%;
            vertical-align: top;
            padding-right: 5px;
        }
        .chart-col-right {
            width: 48%;
            vertical-align: top;
            padding-left: 5px;
        }
        .box {
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            padding: 6px 8px;
            background: #ffffff;
        }
        .box-title {
            font-size: 11px;
            font-weight: bold;
            color: #0f172a;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 4px;
            margin-bottom: 6px;
        }
        .box-subtitle {
            font-size: 8.5px;
            font-weight: normal;
            color: #64748b;
            float: right;
        }

        /* Vertical 14-day bar chart */
        .vchart-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .vchart-bar-cell {
            height: 78px;
            vertical-align: bottom;
            text-align: center;
            padding: 0 2px;
            border-bottom: 1px solid #cbd5e1;
        }
        .vbar-val {
            font-size: 7.5px;
            color: #475569;
            margin-bottom: 2px;
        }
        .vbar {
            width: 72%;
            margin: 0 auto;
            background-color: #6366f1;
            border-radius: 2px 2px 0 0;
        }
        .vbar-today {
            background-color: #16a34a;
        }
        .vchart-lbl-cell {
            text-align: center;
            font-size: 8px;
            color: #475569;
            padding-top: 3px;
        }

        /* Horizontal brand bars */
        .hbar-row { margin-bottom: 4px; }
        .hbar-lbl-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 9px;
            margin-bottom: 1px;
        }
        .hbar-track {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            background-color: #f1f5f9;
        }
        .hbar-track td {
            height: 7px;
            padding: 0;
            border: none;
        }

        /* Bottom classic summary table + insights */
        .bottom-grid {
            width: 100%;
            border-collapse: collapse;
        }
        .bottom-left {
            width: 55%;
            vertical-align: top;
            padding-right: 5px;
        }
        .bottom-right {
            width: 45%;
            vertical-align: top;
            padding-left: 5px;
        }
        .summary-table {
            width: 100%;
            border-collapse: collapse;
        }
        .summary-table th {
            background-color: #f1f5f9;
            border: 1px solid #cbd5e1;
            padding: 4px 6px;
            font-size: 9.5px;
            text-transform: uppercase;
            color: #334155;
        }
        .summary-table td {
            border: 1px solid #cbd5e1;
            padding: 3.5px 6px;
            font-size: 10px;
        }
        .row-today { background-color: #f3fdf5; }
        .row-month { background-color: #f0f4fd; }
        .row-year  { background-color: #fefce8; }

        .insights-box {
            border: 1px solid #cbd5e1;
            border-left: 4px solid #5a5fe0;
            background-color: #f8fafc;
            border-radius: 4px;
            padding: 6px 9px;
        }
        .insights-list {
            margin: 0;
            padding-left: 14px;
            font-size: 9.5px;
            line-height: 1.4;
        }
        .insights-list li { margin-bottom: 3px; }

        .text-end { text-align: right; }
        .text-center { text-align: center; }
        .text-success { color: #16a34a; }
        .text-primary { color: #4f46e5; }
        .text-warning { color: #b45309; }
        .text-danger { color: #dc2626; }
        .text-muted { color: #334155; }
        .fw-bold { font-weight: bold; }
    </style>
</head>
<body>
    @php
        $t = $mis['today'];
        $m = $mis['month'];
        $y = $mis['year'];
        $tvY = $mis['today_vs_yesterday_pct'];
        $mvm = $mis['mtd_vs_prev_mtd_pct'];

        $trend = $mis['daily_trend'];
        $maxTrendVal = 1.0;
        foreach ($trend as $tr) {
            if ($tr['net_wot'] > $maxTrendVal) {
                $maxTrendVal = $tr['net_wot'];
            }
        }
    @endphp

    <div class="header">
        <table class="header-table">
            <tr>
                <td>
                    <div class="title">NACHIAS | DAILY SALES MIS REPORT</div>
                    <div class="subtitle">Sales, Returns &amp; Net Sales Summary (WOT — Without Tax) &bull; {{ $mis['fin_year_label'] }}</div>
                </td>
                <td class="meta">
                    <div><strong>As On Date:</strong> {{ $mis['as_on_label'] }}</div>
                    <div><strong>Generated:</strong> {{ $mis['generated_at'] }}</div>
                </td>
            </tr>
        </table>
    </div>

    <!-- 3 KPI Cards -->
    <table class="kpi-grid">
        <tr>
            <!-- TODAY -->
            <td class="kpi-card kpi-today">
                <table class="kpi-top-table">
                    <tr>
                        <td><span class="kpi-pill pill-green">TODAY SALES</span></td>
                        <td class="kpi-period">{{ $mis['as_on_label'] }}</td>
                    </tr>
                </table>
                <div class="kpi-main">
                    <div class="kpi-main-label">Net Sales (Sales - Returns)</div>
                    <table class="kpi-sub-table">
                        <tr>
                            <td>
                                <div class="kpi-main-qty text-success">{{ number_format($t['net_qty']) }} Items</div>
                            </td>
                            <td class="text-end" style="vertical-align: middle;">
                                @if($tvY !== null)
                                    <span class="badge {{ $tvY >= 0 ? 'badge-up' : 'badge-down' }}">
                                        {{ $tvY >= 0 ? '+' : '' }}{{ $tvY }}% vs Prev Day
                                    </span>
                                @else
                                    <span class="badge badge-neutral">WOT</span>
                                @endif
                            </td>
                        </tr>
                    </table>
                    <div class="kpi-main-val text-success">&#8377;{{ formatIndianCurrency($t['net_wot']) }}</div>
                </div>
                <table class="kpi-mini-table">
                    <tr>
                        <td class="kpi-mini-cell">
                            <div class="mini-lbl">Gross Sales</div>
                            <div class="mini-qty">{{ number_format($t['sales_qty']) }} Items</div>
                            <div class="mini-val">&#8377;{{ formatIndianCurrency($t['sales_wot']) }}</div>
                        </td>
                        <td class="kpi-mini-cell">
                            <div class="mini-lbl">Sales Return ({{ $t['return_pct'] }}%)</div>
                            <div class="mini-qty text-danger">{{ number_format($t['return_qty']) }} Items</div>
                            <div class="mini-val text-danger">&#8377;{{ formatIndianCurrency($t['return_wot']) }}</div>
                        </td>
                    </tr>
                </table>
            </td>

            <!-- MONTHLY -->
            <td class="kpi-card kpi-month">
                <table class="kpi-top-table">
                    <tr>
                        <td><span class="kpi-pill pill-indigo">MONTHLY SALES (MTD)</span></td>
                        <td class="kpi-period">{{ $mis['month_label'] }}</td>
                    </tr>
                </table>
                <div class="kpi-main">
                    <div class="kpi-main-label">Net Sales (Sales - Returns)</div>
                    <table class="kpi-sub-table">
                        <tr>
                            <td><div class="kpi-main-qty text-primary">{{ number_format($m['net_qty']) }} Items</div></td>
                            <td class="text-end" style="vertical-align: middle;">
                                @if($mvm !== null)
                                    <span class="badge {{ $mvm >= 0 ? 'badge-up' : 'badge-down' }}">
                                        {{ $mvm >= 0 ? '+' : '' }}{{ $mvm }}% vs Last MTD
                                    </span>
                                @else
                                    <span class="badge badge-neutral">WOT</span>
                                @endif
                            </td>
                        </tr>
                    </table>
                    <div class="kpi-main-val text-primary">&#8377;{{ formatIndianCurrency($m['net_wot']) }}</div>
                </div>
                <table class="kpi-mini-table">
                    <tr>
                        <td class="kpi-mini-cell">
                            <div class="mini-lbl">Gross Sales</div>
                            <div class="mini-qty">{{ number_format($m['sales_qty']) }} Items</div>
                            <div class="mini-val">&#8377;{{ formatIndianCurrency($m['sales_wot']) }}</div>
                        </td>
                        <td class="kpi-mini-cell">
                            <div class="mini-lbl">Sales Return ({{ $m['return_pct'] }}%)</div>
                            <div class="mini-qty text-danger">{{ number_format($m['return_qty']) }} Items</div>
                            <div class="mini-val text-danger">&#8377;{{ formatIndianCurrency($m['return_wot']) }}</div>
                        </td>
                    </tr>
                </table>
            </td>

            <!-- YEARLY -->
            <td class="kpi-card kpi-year">
                <table class="kpi-top-table">
                    <tr>
                        <td><span class="kpi-pill pill-amber">YEARLY SALES (YTD)</span></td>
                        <td class="kpi-period">{{ $mis['fin_year_label'] }}</td>
                    </tr>
                </table>
                <div class="kpi-main">
                    <div class="kpi-main-label">Net Sales (Sales - Returns)</div>
                    <table class="kpi-sub-table">
                        <tr>
                            <td><div class="kpi-main-qty text-warning">{{ number_format($y['net_qty']) }} Items</div></td>
                            <td class="text-end" style="vertical-align: middle;"><span class="badge badge-neutral">WOT</span></td>
                        </tr>
                    </table>
                    <div class="kpi-main-val text-warning">&#8377;{{ formatIndianCurrency($y['net_wot']) }}</div>
                    @if(($y['chrix_qty'] ?? 0) > 0)
                        <div style="font-size: 7.5px; color: #475569; margin-top: 2px; border-top: 1px solid #e2e8f0; padding-top: 2px;">
                            Incl. Chrix: <strong>+{{ number_format($y['chrix_qty']) }} Items</strong> | <strong>+&#8377;{{ formatIndianCurrency($y['chrix_wot']) }}</strong>
                        </div>
                    @endif
                </div>
                <table class="kpi-mini-table">
                    <tr>
                        <td class="kpi-mini-cell">
                            <div class="mini-lbl">Gross Sales</div>
                            <div class="mini-qty">{{ number_format($y['sales_qty']) }} Items</div>
                            <div class="mini-val">&#8377;{{ formatIndianCurrency($y['sales_wot']) }}</div>
                        </td>
                        <td class="kpi-mini-cell">
                            <div class="mini-lbl">Sales Return ({{ $y['return_pct'] }}%)</div>
                            <div class="mini-qty text-danger">{{ number_format($y['return_qty']) }} Items</div>
                            <div class="mini-val text-danger">&#8377;{{ formatIndianCurrency($y['return_wot']) }}</div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <!-- Charts Row -->
    <table class="charts-grid">
        <tr>
            <td class="chart-col-left">
                <div class="box">
                    <div class="box-title">
                        Last 14 Days Net Sales Trend (WOT)
                        <span class="box-subtitle">Green = As-On Date</span>
                    </div>
                    <table class="vchart-table">
                        <tr>
                            @foreach($trend as $tr)
                                @php
                                    $barH = $tr['net_wot'] > 0 ? max(4, round(($tr['net_wot'] / $maxTrendVal) * 62)) : 0;
                                    $shortVal = $tr['net_wot'] >= 100000
                                        ? round($tr['net_wot'] / 100000, 1) . 'L'
                                        : ($tr['net_wot'] >= 1000 ? round($tr['net_wot'] / 1000, 0) . 'K' : ($tr['net_wot'] > 0 ? round($tr['net_wot']) : '0'));
                                @endphp
                                <td class="vchart-bar-cell">
                                    <div class="vbar-val">{{ $shortVal }}</div>
                                    @if($barH > 0)
                                        <div class="vbar {{ $tr['is_as_on'] ? 'vbar-today' : '' }}" style="height: {{ $barH }}px;"></div>
                                    @else
                                        <div style="height: 1px; background: #e2e8f0; width: 70%; margin: 0 auto;"></div>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                        <tr>
                            @foreach($trend as $tr)
                                <td class="vchart-lbl-cell {{ $tr['is_as_on'] ? 'fw-bold text-success' : '' }}">{{ $tr['label'] }}</td>
                            @endforeach
                        </tr>
                    </table>
                </div>
            </td>

            <td class="chart-col-right">
                <div class="box">
                    <div class="box-title">
                        Top Brands Sales Share ({{ $mis['month_label'] }} MTD)
                        <span class="box-subtitle">Gross WOT &amp; % Share</span>
                    </div>
                    @forelse($mis['top_brands'] as $br)
                        @php
                            $fillW = min(100, max(2, round($br['share_pct'], 1)));
                            $remW = max(0, 100 - $fillW);
                        @endphp
                        <div class="hbar-row">
                            <table class="hbar-lbl-table">
                                <tr>
                                    <td class="fw-bold">{{ $br['brand'] }} <span class="text-muted">({{ $br['share_pct'] }}%)</span></td>
                                    <td class="text-end">
                                        @if(!empty($br['today_qty']) && $br['today_qty'] > 0)
                                            <span class="text-success fw-bold" style="font-size: 8.5px;">Today: {{ number_format($br['today_qty']) }} pcs (&#8377;{{ number_format($br['today_wot'], 0) }})</span>
                                            <span class="text-muted">|</span>
                                        @endif
                                        Monthly: {{ number_format($br['mtd_qty']) }} pcs <span style="color: #1e293b; font-weight: bold;">(&#8377;{{ number_format($br['mtd_wot'], 0) }})</span>
                                    </td>
                                </tr>
                            </table>
                            <table class="hbar-track">
                                <tr>
                                    <td style="width: {{ $fillW }}%; background-color: #6366f1;"></td>
                                    @if($remW > 0)
                                        <td style="width: {{ $remW }}%; background-color: #f1f5f9;"></td>
                                    @endif
                                </tr>
                            </table>
                        </div>
                    @empty
                        <div class="text-center text-muted" style="padding: 25px 0;">No brand sales data for this month.</div>
                    @endforelse
                </div>
            </td>
        </tr>
    </table>

    <!-- Bottom Row: Classic Table + Insights -->
    <table class="bottom-grid">
        <tr>
            <td class="bottom-left">
                <table class="summary-table">
                    <thead>
                        <tr>
                            <th style="text-align: left;">Detail</th>
                            <th class="text-end">Sales</th>
                            <th class="text-end">Sales Return</th>
                            <th class="text-end">Net Sales</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="row-today">
                            <td class="fw-bold">Today (Qty)</td>
                            <td class="text-end">{{ number_format($t['sales_qty']) }}</td>
                            <td class="text-end text-danger">{{ number_format($t['return_qty']) }}</td>
                            <td class="text-end fw-bold text-success">{{ number_format($t['net_qty']) }}</td>
                        </tr>
                        <tr class="row-today">
                            <td class="fw-bold">Today WOT (Value)</td>
                            <td class="text-end">&#8377;{{ number_format($t['sales_wot'], 2) }}</td>
                            <td class="text-end text-danger">&#8377;{{ number_format($t['return_wot'], 2) }}</td>
                            <td class="text-end fw-bold text-success">&#8377;{{ number_format($t['net_wot'], 2) }}</td>
                        </tr>
                        <tr class="row-month">
                            <td class="fw-bold">Monthly (Qty)</td>
                            <td class="text-end">{{ number_format($m['sales_qty']) }}</td>
                            <td class="text-end text-danger">{{ number_format($m['return_qty']) }}</td>
                            <td class="text-end fw-bold text-primary">{{ number_format($m['net_qty']) }}</td>
                        </tr>
                        <tr class="row-month">
                            <td class="fw-bold">Monthly WOT (Value)</td>
                            <td class="text-end">&#8377;{{ number_format($m['sales_wot'], 2) }}</td>
                            <td class="text-end text-danger">&#8377;{{ number_format($m['return_wot'], 2) }}</td>
                            <td class="text-end fw-bold text-primary">&#8377;{{ number_format($m['net_wot'], 2) }}</td>
                        </tr>
                        <tr class="row-year">
                            <td class="fw-bold">Year (Qty)</td>
                            <td class="text-end">{{ number_format($y['sales_qty']) }}</td>
                            <td class="text-end text-danger">{{ number_format($y['return_qty']) }}</td>
                            <td class="text-end fw-bold text-warning">{{ number_format($y['net_qty']) }}</td>
                        </tr>
                        <tr class="row-year">
                            <td class="fw-bold">Year WOT (Value)</td>
                            <td class="text-end">&#8377;{{ number_format($y['sales_wot'], 2) }}</td>
                            <td class="text-end text-danger">&#8377;{{ number_format($y['return_wot'], 2) }}</td>
                            <td class="text-end fw-bold text-warning">{{ number_format($y['net_wot'], 2) }}</td>
                        </tr>
                    </tbody>
                </table>
            </td>
            <td class="bottom-right">
                <div class="insights-box">
                    <div class="box-title" style="border-bottom-color: #cbd5e1; margin-bottom: 5px;">
                        Executive Key Highlights
                    </div>
                    <ul class="insights-list">
                        @foreach($mis['insights'] as $line)
                            <li>{!! $line !!}</li>
                        @endforeach
                    </ul>
                </div>
            </td>
        </tr>
    </table>
</body>
</html>

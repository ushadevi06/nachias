<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }}</title>
    <style>
        @page {
            size: A3 landscape;
            margin: 6mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: DejaVu Sans, Arial, sans-serif;
            font-size: 7.5px;
            color: #000000;
            margin: 0;
            padding: 0;
            background: #ffffff;
        }

        .report-header-banner {
            background-color: #eef2ff;
            border: 1px solid #94a3b8;
            padding: 7px 10px;
            text-align: center;
            margin-bottom: 6px;
        }

        .report-header-banner h2 {
            margin: 0;
            font-size: 12px;
            font-weight: bold;
            color: #000000;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }

        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 6px;
            font-size: 7.5px;
            color: #000000;
        }

        .meta-table td {
            padding: 2px 0;
        }

        table.wip-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 7px;
            margin-bottom: 12px;
        }

        table.wip-table th,
        table.wip-table td {
            border: 1px solid #475569;
            padding: 3px 2px;
            text-align: center;
            vertical-align: middle;
            word-wrap: break-word;
            color: #000000;
        }

        table.wip-table thead th {
            font-weight: bold;
            color: #000000;
        }

        table.wip-table tbody tr:nth-child(even) {
            background-color: #f8fafc;
        }

        table.wip-table tr {
            page-break-inside: avoid;
        }

        .bg-info-soft { background-color: #e0f2fe; }
        .bg-info-mid { background-color: #bae6fd; }
        .bg-svc { background-color: #fef08a; }
        .bg-timeline { background-color: #fed7aa; }
        .bg-store { background-color: #bbf7d0; }
        .bg-total { background-color: #e2e8f0; font-weight: bold; }

        .text-primary { color: #1e3a8a; font-weight: bold; }
        .text-success { color: #14532d; font-weight: bold; }
        .text-muted { color: #1f2937; }
        .fw-bold { font-weight: bold; color: #000000; }
        .text-left { text-align: left !important; }
        .text-right { text-align: right !important; }
        .nowrap { white-space: nowrap; }

        .tick-img {
            width: 10px;
            height: 10px;
            vertical-align: middle;
        }

        .section-title {
            font-size: 9px;
            font-weight: bold;
            color: #000000;
            margin: 10px 0 5px 0;
            text-transform: uppercase;
        }

        table.abstract-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 7.5px;
            page-break-inside: avoid;
        }

        table.abstract-table th,
        table.abstract-table td {
            border: 1px solid #475569;
            padding: 4px 6px;
            text-align: center;
            color: #000000;
        }

        table.abstract-table th {
            background-color: #cbd5e1;
            font-weight: bold;
            color: #000000;
        }

        .abstract-total-row td {
            background-color: #fef08a;
            font-weight: bold;
        }
    </style>
</head>
<body>
@php
    $tickSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="14" height="14"><path fill="none" stroke="#16a34a" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>';
    $tickDataUri = 'data:image/svg+xml;base64,' . base64_encode($tickSvg);
    $stageName = $meta['stage_name'] ?? 'CUTTING';
    $isCuttingStage = stripos($stageName, 'CUTTING') !== false;
    $totals = $meta['totals'] ?? [];
    $matrix = $meta['abstract_matrix'] ?? null;
@endphp

<div class="report-header-banner">
    <h2>{{ $title }}</h2>
</div>

<table class="meta-table">
    <tr>
        <td class="text-left">
            <strong>Stage:</strong> {{ $stageName }}
            @if(!empty($filters['from_date']) || !empty($filters['to_date']))
                &nbsp;|&nbsp; <strong>Period:</strong> {{ $filters['from_date'] ?: '-' }} to {{ $filters['to_date'] ?: '-' }}
            @endif
            @if(!empty($filters['search']))
                &nbsp;|&nbsp; <strong>Search:</strong> {{ $filters['search'] }}
            @endif
        </td>
        <td class="text-right">
            <strong>Total Records:</strong> {{ count($rows) }} &nbsp;|&nbsp; <strong>Generated:</strong> {{ date('d-m-Y h:i A') }}
        </td>
    </tr>
</table>

<table class="wip-table">
    <thead>
        <tr>
            <th class="bg-info-soft" style="width: 26px;">S.No</th>
            <th class="bg-info-soft nowrap" style="width: 58px;">Date</th>
            <th class="bg-info-soft" style="width: 82px;">CUT NO</th>
            @if($isCuttingStage)
                <th class="bg-info-soft" style="width: 48px;">UOM / MTRS</th>
                <th class="bg-info-soft" style="width: 44px;">EST QTY</th>
            @endif
            <th class="bg-info-soft" style="width: 88px;">STYLE</th>
            <th class="bg-info-soft" style="width: 38px;">SLEEVE (Full)</th>
            <th class="bg-info-soft" style="width: 38px;">SLEEVE (Half)</th>
            <th class="bg-info-mid" style="width: 54px;">TOTAL {{ strtoupper($stageName) }} QTY</th>
            <th class="bg-info-soft nowrap" style="width: 58px;">Delivery Date</th>
            @foreach($visibleServices as $svc)
                @php
                    $svcLabel = $svc['code'] ?: ($svc['name'] ?? ('SVC ' . $svc['id']));
                @endphp
                <th class="bg-svc" style="width: 36px;">{{ $svcLabel }}</th>
            @endforeach
            <th class="bg-timeline" style="width: 36px;">Days in WIP</th>
            <th class="bg-timeline nowrap" style="width: 60px;">{{ ucfirst(strtolower($stageName)) }} sent Date</th>
            <th class="bg-timeline" style="width: 36px;">Days taken</th>
            <th class="bg-store" style="width: 44px;">Store Stock</th>
            <th class="bg-timeline nowrap" style="width: 58px;">Outward Date</th>
            <th class="bg-timeline" style="width: 82px;">Outward Unit</th>
        </tr>
    </thead>
    <tbody>
        @forelse($rows as $row)
            <tr>
                <td>{{ $row['s_no'] ?? '' }}</td>
                <td class="nowrap">{{ $row['date'] ?? '-' }}</td>
                <td class="fw-bold">{{ trim(strip_tags(html_entity_decode($row['cut_no'] ?? '-'))) }}</td>
                @if($isCuttingStage)
                    <td>{{ $row['mtrs'] ?? '-' }}</td>
                    <td class="text-primary">{{ $row['est_qty'] ?? '-' }}</td>
                @endif
                <td>{{ trim(strip_tags(html_entity_decode($row['style'] ?? '-'))) }}</td>
                <td>{{ $row['fs_qty'] ?? '-' }}</td>
                <td>{{ $row['hs_qty'] ?? '-' }}</td>
                <td class="text-primary">{{ trim(strip_tags(html_entity_decode($row['total_cutting_qty'] ?? '-'))) }}</td>
                <td class="nowrap">{{ $row['delivery_date'] ?? '-' }}</td>
                @foreach($visibleServices as $svc)
                    @php
                        $rawVal = (string) ($row['svc_' . $svc['id']] ?? '-');
                        $isTick = strpos($rawVal, 'ri-check-line') !== false;
                        $isMuted = strpos($rawVal, 'text-muted') !== false;
                        $cleanVal = trim(strip_tags(html_entity_decode($rawVal)));
                    @endphp
                    <td style="width: 36px;">
                        @if($isTick)
                            <img src="{{ $tickDataUri }}" alt="Done" class="tick-img">
                        @elseif($isMuted)
                            <span class="text-muted">{{ $cleanVal }}</span>
                        @else
                            <span class="fw-bold">{{ $cleanVal }}</span>
                        @endif
                    </td>
                @endforeach
                <td class="fw-bold">{{ $row['days_in_wip'] ?? '-' }}</td>
                <td class="nowrap">{{ $row['cutting_sent_date'] ?? '-' }}</td>
                <td>{{ $row['days_taken'] ?? '-' }}</td>
                <td class="text-success">{{ $row['store_stock'] ?? '-' }}</td>
                <td class="nowrap">{{ $row['outward_date'] ?? '-' }}</td>
                <td>{{ trim(strip_tags(html_entity_decode($row['outward_unit'] ?? '-'))) ?: '-' }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="{{ ($isCuttingStage ? 16 : 14) + count($visibleServices) }}" class="text-muted" style="padding: 14px;">No records found</td>
            </tr>
        @endforelse
    </tbody>
    @if(!empty($rows))
        <tfoot>
            <tr class="bg-total">
                <td class="text-right">TOTAL</td>
                <td>-</td>
                <td>-</td>
                @if($isCuttingStage)
                    <td class="text-primary">{{ $totals['mtrs'] ?? '0' }}</td>
                    <td class="text-primary">{{ $totals['est_qty'] ?? '0' }}</td>
                @endif
                <td>-</td>
                <td>{{ $totals['fs_qty'] ?? '0' }}</td>
                <td>{{ $totals['hs_qty'] ?? '0' }}</td>
                <td class="text-primary">{{ $totals['total_cutting_qty'] ?? '0' }}</td>
                <td>-</td>
                @foreach($visibleServices as $svc)
                    <td>{{ $totals['services'][$svc['id']] ?? '-' }}</td>
                @endforeach
                <td>-</td>
                <td>-</td>
                <td>-</td>
                <td class="text-success">{{ $totals['store_stock'] ?? '0' }}</td>
                <td>-</td>
                <td>-</td>
            </tr>
        </tfoot>
    @endif
</table>

@if($matrix && !empty($matrix['columns']) && !empty($matrix['rows']))
    @php
        $matrixCols = $matrix['columns'];
        $matrixRows = $matrix['rows'];
    @endphp
    <div class="section-title">BRAND WISE, STYLE WISE WIP ABSTRACT SUMMARY</div>
    <table class="abstract-table">
        <thead>
            <tr>
                <th class="text-left">Brand</th>
                @foreach($matrixCols as $col)
                    <th>{{ $col }}</th>
                @endforeach
                <th>Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach($matrixRows as $brandName => $colVals)
                @if($brandName === 'TOTAL') @continue @endif
                <tr>
                    <td class="text-left fw-bold">{{ $brandName }}</td>
                    @foreach($matrixCols as $col)
                        @php $val = (float) ($colVals[$col] ?? 0); @endphp
                        <td>{{ $val > 0 ? number_format($val, 0) : '0' }}</td>
                    @endforeach
                    @php $bTotal = (float) ($colVals['TOTAL'] ?? 0); @endphp
                    <td class="fw-bold">{{ $bTotal > 0 ? number_format($bTotal, 0) : '0' }}</td>
                </tr>
            @endforeach
            @if(isset($matrixRows['TOTAL']))
                <tr class="abstract-total-row">
                    <td class="text-left">Total</td>
                    @foreach($matrixCols as $col)
                        @php $val = (float) ($matrixRows['TOTAL'][$col] ?? 0); @endphp
                        <td>{{ $val > 0 ? number_format($val, 0) : '0' }}</td>
                    @endforeach
                    @php $gTotal = (float) ($matrixRows['TOTAL']['TOTAL'] ?? 0); @endphp
                    <td>{{ $gTotal > 0 ? number_format($gTotal, 0) : '0' }}</td>
                </tr>
            @endif
        </tbody>
    </table>
@endif
</body>
</html>

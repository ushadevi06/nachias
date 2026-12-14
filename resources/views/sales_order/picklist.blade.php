<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Picklist - {{ $salesOrder->so_no }}</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 10mm 10mm 10mm 10mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'DejaVu Sans', Arial, Helvetica, sans-serif;
            font-size: 10px;
            color: #1e293b;
            margin: 0;
            padding: 0;
            background: #f1f5f9;
        }
        .page-wrapper {
            background: #ffffff;
            padding: 12px 14px;
            max-width: 1120px;
            margin: 10px auto;
            border: 1px solid #cbd5e1;
        }
        .no-print-bar {
            max-width: 1120px;
            margin: 10px auto 0 auto;
            display: flex;
            justify-content: flex-end;
            gap: 8px;
        }
        .btn-action {
            padding: 7px 14px;
            border: none;
            border-radius: 5px;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
        }
        .btn-print {
            background: #0f3d75;
            color: #ffffff;
        }
        .btn-pdf {
            background: #15803d;
            color: #ffffff;
        }
        .btn-back {
            background: #e2e8f0;
            color: #1e293b;
        }

        /* Header Banner */
        .header-table {
            width: 100%;
            border-collapse: collapse;
            background: #0a2e5c;
            color: #ffffff;
            border-radius: 6px;
            margin-bottom: 8px;
        }
        .header-table td {
            padding: 10px 14px;
            vertical-align: middle;
        }
        .company-name {
            font-size: 13px;
            font-weight: 800;
            letter-spacing: 0.4px;
        }
        .company-sub {
            font-size: 9px;
            color: #cbd5e1;
            margin-top: 2px;
        }
        .title-main {
            font-size: 17px;
            font-weight: 800;
            letter-spacing: 0.8px;
            text-align: center;
        }
        .title-sub {
            font-size: 9.5px;
            color: #dbeafe;
            text-align: center;
            margin-top: 2px;
        }
        .brand-right {
            text-align: right;
            font-size: 14px;
            font-weight: 800;
            letter-spacing: 0.6px;
        }
        .brand-sub {
            font-size: 8.5px;
            color: #cbd5e1;
        }

        /* Info Strip */
        .info-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px 0;
            margin: 0 -6px 8px -6px;
        }
        .info-card {
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 5px;
            padding: 6px 9px;
            vertical-align: top;
        }
        .info-card.packing {
            background: #ecfdf5;
            border-color: #86efac;
        }
        .info-label {
            font-size: 8.5px;
            color: #64748b;
            font-weight: 600;
        }
        .info-value {
            font-size: 11px;
            font-weight: 800;
            color: #0f172a;
            margin-top: 2px;
        }
        .info-card.packing .info-value {
            color: #166534;
        }

        /* KPI Row */
        .kpi-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px 0;
            margin: 0 -6px 10px -6px;
        }
        .kpi-card {
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 7px 10px;
            vertical-align: middle;
        }
        .kpi-order { background: #f8fafc; }
        .kpi-ready { background: #ecfdf5; border-color: #86efac; }
        .kpi-wip { background: #fefce8; border-color: #fde047; }
        .kpi-fabric { background: #eff6ff; border-color: #93c5fd; }
        .kpi-closed { background: #fef2f2; border-color: #fca5a5; }
        .kpi-boxes { background: #eff6ff; border-color: #93c5fd; }

        .kpi-title {
            font-size: 8.5px;
            font-weight: 700;
            color: #475569;
        }
        .kpi-num {
            font-size: 14px;
            font-weight: 800;
            color: #0f172a;
            margin-top: 2px;
        }
        .kpi-ready .kpi-num { color: #15803d; }
        .kpi-wip .kpi-num { color: #b45309; }
        .kpi-fabric .kpi-num { color: #0369a1; }
        .kpi-closed .kpi-num { color: #b91c1c; }
        .kpi-boxes .kpi-num { color: #1d4ed8; font-size: 12.5px; }
        .kpi-sub {
            font-size: 8px;
            color: #475569;
            margin-top: 1px;
        }

        /* Main layout */
        .main-layout {
            width: 100%;
            display: block;
        }
        .left-col {
            width: 100%;
            display: block;
        }
        .right-col {
            width: 100%;
            display: block;
            margin-bottom: 10px;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .bottom-cards-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 8px 0;
            margin: 0 -8px;
        }
        .bottom-cards-table > tbody > tr > td {
            vertical-align: top;
        }

        /* Brand Section */
        .brand-section {
            margin-bottom: 9px;
            border: 1px solid #cbd5e1;
            border-radius: 5px;
        }
        .brand-header {
            width: 100%;
            border-collapse: collapse;
            background: #0f3d75;
            color: #ffffff;
        }
        .brand-header td {
            padding: 5px 9px;
            font-size: 10.5px;
            font-weight: 700;
        }
        .brand-stats {
            text-align: right;
            font-size: 9px;
        }
        .pill {
            display: inline-block;
            padding: 2px 7px;
            border-radius: 10px;
            font-size: 8.5px;
            font-weight: 700;
            margin-left: 4px;
        }
        .pill-light { background: #e2e8f0; color: #0f172a; }
        .pill-ready { background: #dcfce7; color: #166534; }
        .pill-wip { background: #fef08a; color: #854d0e; }
        .pill-fabric { background: #e0f2fe; color: #0369a1; }
        .pill-closed { background: #fee2e2; color: #991b1b; }

        /* Items Table */
        .items-table {
            width: 100%;
            border-collapse: collapse;
        }
        .items-table th {
            background: #e2e8f0;
            color: #0f172a;
            font-size: 8.5px;
            font-weight: 700;
            padding: 4px 5px;
            border-bottom: 1px solid #cbd5e1;
            border-right: 1px solid #cbd5e1;
            text-align: center;
        }
        .items-table th.text-left { text-align: left; }
        .items-table td {
            padding: 4px 5px;
            font-size: 9px;
            border-bottom: 1px solid #e2e8f0;
            border-right: 1px solid #e2e8f0;
            text-align: center;
            vertical-align: middle;
        }
        .items-table td.text-left { text-align: left; }
        .items-table tr:last-child td { border-bottom: none; }
        .rack-cell {
            background: #fefce8;
            font-weight: 700;
            color: #0f172a;
        }
        .art-cell {
            font-weight: 700;
            color: #0f172a;
        }
        .qty-cell {
            font-weight: 800;
            color: #0f172a;
        }
        .status-badge {
            display: inline-block;
            padding: 2px 7px;
            border-radius: 4px;
            font-size: 8.5px;
            font-weight: 700;
        }
        .st-ready { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
        .st-wip { background: #fef08a; color: #854d0e; border: 1px solid #fde047; }
        .st-fabric { background: #e0f2fe; color: #0369a1; border: 1px solid #7dd3fc; }
        .st-closed { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }

        /* Side Cards */
        .side-card {
            border: 1px solid #cbd5e1;
            border-radius: 5px;
            margin-bottom: 9px;
            overflow: hidden;
            page-break-inside: avoid;
        }
        .side-header {
            background: #0f3d75;
            color: #ffffff;
            padding: 6px 9px;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.3px;
        }
        .summary-table {
            width: 100%;
            border-collapse: collapse;
        }
        .summary-table th {
            background: #f1f5f9;
            font-size: 8.5px;
            padding: 5px 6px;
            border-bottom: 1px solid #cbd5e1;
            text-align: right;
        }
        .summary-table th:first-child { text-align: left; }
        .summary-table td {
            font-size: 9px;
            padding: 5px 6px;
            border-bottom: 1px solid #e2e8f0;
            text-align: right;
            font-weight: 600;
        }
        .summary-table td:first-child {
            text-align: left;
            font-weight: 700;
        }
        .summary-table tr.total-row td {
            background: #0f3d75;
            color: #ffffff;
            font-weight: 800;
            border-bottom: none;
        }
        .col-ready { background: #f0fdf4; color: #166534; }
        .col-wip { background: #fefce8; color: #854d0e; }
        .col-fabric { background: #f0f9ff; color: #0369a1; }
        .col-closed { background: #fef2f2; color: #991b1b; }

        .inst-list {
            margin: 0;
            padding: 8px 10px 8px 20px;
            font-size: 9px;
            line-height: 1.45;
        }
        .inst-list li {
            margin-bottom: 4px;
        }

        .legend-table {
            width: 100%;
            border-collapse: collapse;
        }
        .legend-table td {
            padding: 5px 8px;
            font-size: 9px;
            border-bottom: 1px solid #f1f5f9;
        }
        .legend-table tr:last-child td { border-bottom: none; }

        @media print {
            body { background: #ffffff !important; }
            .no-print-bar { display: none !important; }
            .page-wrapper {
                border: none !important;
                margin: 0 !important;
                padding: 0 !important;
                max-width: 100% !important;
            }
            .brand-header {
                break-after: avoid;
                page-break-after: avoid;
            }
            .items-table thead {
                display: table-header-group;
            }
            .items-table tbody tr {
                break-inside: avoid;
                page-break-inside: avoid;
            }
        }
        @if(empty($is_print))
        body { background: #ffffff !important; }
        .page-wrapper {
            border: none !important;
            margin: 0 !important;
            padding: 0 !important;
            max-width: 100% !important;
        }
        @endif
    </style>
</head>
<body>
    @if(!empty($is_print))
        <div class="no-print-bar">
            <a href="{{ url('sales_orders/view/' . $salesOrder->id) }}" class="btn-action btn-back">Back to Order</a>
            <a href="{{ url('sales_orders/picklist-pdf/' . $salesOrder->id) }}" target="_blank" class="btn-action btn-pdf">Download PDF</a>
            <button type="button" onclick="window.print()" class="btn-action btn-print">Print Picklist</button>
        </div>
    @endif

    <div class="page-wrapper">
        <!-- Header Banner -->
        <table class="header-table">
            <tr>
                <td style="width: 28%;">
                    <div class="company-name">{{ strtoupper($setting->company_name ?? 'NACHIAS FASHION PVT. LTD.') }}</div>
                    @if(!empty($setting->city->city_name) || !empty($setting->state->state_name))
                        <div class="company-sub">{{ trim(($setting->city->city_name ?? '') . ' ' . ($setting->state->state_name ?? '')) }}</div>
                    @endif
                </td>
                <td style="width: 44%;">
                    <div class="title-main">{{ strtoupper($salesOrder->brand->brand_name ?? 'SALES ORDER') }} – PICKLIST</div>
                    <div class="title-sub">Sales Order Picking Sheet – Rackwise &amp; Brandwise</div>
                </td>
                <td style="width: 28%;">
                    <div class="brand-right">{{ strtoupper($salesOrder->brand->brand_name ?? 'PICKLIST') }}</div>
                    <div class="brand-right brand-sub">Generated: {{ now()->format('d-M-Y H:i') }}</div>
                </td>
            </tr>
        </table>

        <!-- Order Info Cards -->
        @php
            $customerName = $salesOrder->customer->name ?? 'N/A';
            $customerPlace = trim(($salesOrder->customer->city->city_name ?? '') . (!empty($salesOrder->customer->state->state_name) ? ' (' . $salesOrder->customer->state->state_name . ')' : ''));
            $packingPref = $salesOrder->apply_box_discount ? 'With Box' : ($salesOrder->order_type ?: 'Standard');
        @endphp
        <table class="info-table">
            <tr>
                <td class="info-card" style="width: 19%;">
                    <div class="info-label">Sales Order No.</div>
                    <div class="info-value">{{ $salesOrder->so_no }}</div>
                    @if(!empty($salesOrder->order_no))
                        <div class="info-label" style="margin-top: 2px;">OrderAxe: <strong style="color: #0f172a;">{{ $salesOrder->order_no }}</strong></div>
                    @endif
                </td>
                <td class="info-card" style="width: 29%;">
                    <div class="info-label">Customer</div>
                    <div class="info-value">{{ $customerName }}@if($customerPlace) – {{ $customerPlace }}@endif</div>
                </td>
                <td class="info-card" style="width: 17%;">
                    <div class="info-label">Order Date</div>
                    <div class="info-value">{{ $salesOrder->so_date ? $salesOrder->so_date->format('d-M-Y') : '-' }}</div>
                </td>
                <td class="info-card" style="width: 17%;">
                    <div class="info-label">Expected Delivery</div>
                    <div class="info-value">{{ $salesOrder->delivery_date ? $salesOrder->delivery_date->format('d-M-Y') : '-' }}</div>
                </td>
                <td class="info-card packing" style="width: 18%;">
                    <div class="info-label">Packing Preference</div>
                    <div class="info-value">{{ $packingPref }}</div>
                </td>
            </tr>
        </table>

        <!-- Summary KPI Row -->
        <table class="kpi-table">
            <tr>
                <td class="kpi-card kpi-order" style="width: 23%;">
                    <div class="kpi-title">Total Order Qty</div>
                    <div class="kpi-num">{{ number_format($totalOrderQty, 0) }} pcs</div>
                </td>
                <td class="kpi-card kpi-ready" style="width: 23%;">
                    <div class="kpi-title">Ready Qty</div>
                    <div class="kpi-num">{{ number_format($totalReadyQty, 0) }} pcs</div>
                </td>
                <td class="kpi-card kpi-wip" style="width: 26%;">
                    <div class="kpi-title">WIP Qty (Production)</div>
                    <div class="kpi-num">{{ number_format($totalWipQty, 0) }} pcs</div>
                </td>
                <td class="kpi-card kpi-boxes" style="width: 28%;">
                    <div class="kpi-title">No. of Boxes Needed (Est.)</div>
                    <div class="kpi-num">{{ $boxesNeeded }} Boxes</div>
                    <div class="kpi-sub">@ {{ $pcsPerBox }} pcs / Box (Ready Qty)</div>
                </td>
            </tr>
        </table>

        <!-- Main Body: 3-column Summary/Instructions followed by Full-width Brand/Rack Tables -->
        <div class="main-layout">
            <div class="right-col">
                <table class="bottom-cards-table">
                    <tr>
                        <td style="width: 34%;">
                            <!-- Brandwise Order Summary -->
                            <div class="side-card" style="margin-bottom: 0;">
                                <div class="side-header">ORDER SUMMARY (BRANDWISE)</div>
                                <table class="summary-table">
                                    <thead>
                                        <tr>
                                            <th>Brand</th>
                                            <th>Order</th>
                                            <th>Ready</th>
                                            <th>WIP</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($brandSummary as $bs)
                                            <tr>
                                                <td>{{ $bs['brand'] }}</td>
                                                <td>{{ number_format($bs['order_qty'], 0) }}</td>
                                                <td class="col-ready">{{ number_format($bs['ready_qty'], 0) }}</td>
                                                <td class="col-wip">{{ number_format($bs['wip_qty'], 0) }}</td>
                                            </tr>
                                        @endforeach
                                        <tr class="total-row">
                                            <td>Total</td>
                                            <td>{{ number_format($totalOrderQty, 0) }}</td>
                                            <td>{{ number_format($totalReadyQty, 0) }}</td>
                                            <td>{{ number_format($totalWipQty, 0) }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </td>
                        <td style="width: 40%;">
                            <!-- Picking Instructions -->
                            <div class="side-card" style="margin-bottom: 0;">
                                <div class="side-header">PICKING INSTRUCTIONS</div>
                                <ul class="inst-list">
                                    <li>
                                        Pick items rackwise as per <strong>"Store Location"</strong>
                                        @if(!empty($sampleRacks))
                                            (e.g., {{ implode(' -> ', $sampleRacks) }}).
                                        @endif
                                    </li>
                                    <li>Keep <strong>WIP</strong> items aside and inform Production for completion (<strong>{{ number_format($totalWipQty, 0) }} pcs</strong>).</li>
                                    <li><strong>Fabric</strong> items are not in production yet (<strong>{{ number_format($totalFabricQty ?? 0, 0) }} pcs</strong>).</li>
                                    <li>Verify and tick the picked quantity against each Art Number.</li>
                                    <li>After picking, hand over to Packing with box count (<strong>{{ $boxesNeeded }} Boxes</strong> @ {{ $pcsPerBox }} pcs/box).</li>
                                </ul>
                            </div>
                        </td>
                        <td style="width: 26%;">
                            <!-- Status Indicators -->
                            <div class="side-card" style="margin-bottom: 0;">
                                <div class="side-header">Status Indicators</div>
                                <table class="legend-table">
                                    <tr>
                                        <td style="width: 72px;"><span class="status-badge st-ready">Ready</span></td>
                                        <td>– Stock available in store (pick now)</td>
                                    </tr>
                                    <tr>
                                        <td><span class="status-badge st-wip">WIP</span></td>
                                        <td>– In Production / Work in Progress</td>
                                    </tr>
                                    <tr>
                                        <td><span class="status-badge st-fabric">Fabric</span></td>
                                        <td>– Not in production</td>
                                    </tr>
                                </table>
                            </div>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="left-col">
                    @php $sno = 1; @endphp
                    @forelse($brandGroups as $brandGroup)
                        <div class="brand-section">
                            <table class="brand-header">
                                <tr>
                                    <td>Brand : {{ $brandGroup['brand_name'] }}</td>
                                    <td class="brand-stats">
                                        <span class="pill pill-light">Total Qty : {{ number_format($brandGroup['total_qty'], 0) }} pcs</span>
                                        <span class="pill pill-ready">Ready : {{ number_format($brandGroup['ready_qty'], 0) }} pcs</span>
                                        @if($brandGroup['wip_qty'] > 0)
                                            <span class="pill pill-wip">WIP : {{ number_format($brandGroup['wip_qty'], 0) }} pcs</span>
                                        @endif
                                        @if(($brandGroup['fabric_qty'] ?? 0) > 0)
                                            <span class="pill pill-fabric">Fabric : {{ number_format($brandGroup['fabric_qty'], 0) }} pcs</span>
                                        @endif
                                    </td>
                                </tr>
                            </table>

                            <table class="items-table">
                                <thead>
                                    <tr>
                                        <th style="width: 30px;">S.No</th>
                                        <th class="text-left" style="width: 78px;">Art Number</th>
                                        <th class="text-left">Description</th>
                                        <th style="width: 85px;">Rack No.<br>(Store Location)</th>
                                        @foreach($sizes as $sz)
                                            <th style="width: 28px;">{{ $sz }}</th>
                                        @endforeach
                                        <th style="width: 38px;">Qty</th>
                                        <th style="width: 68px;">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($brandGroup['rows'] as $row)
                                        <tr>
                                            <td>{{ $sno++ }}</td>
                                            <td class="text-left art-cell">{{ $row['art_no'] }}</td>
                                            <td class="text-left">{{ $row['description'] }}</td>
                                            <td class="rack-cell">{{ (!empty($row['rack_no']) && !in_array($row['rack_no'], ['Production', 'Raw Material', 'Unassigned'], true)) ? $row['rack_no'] : '-' }}</td>
                                            @foreach($sizes as $sz)
                                                <td>
                                                    @if(!empty($row['sizes'][$sz]))
                                                        {{ number_format($row['sizes'][$sz], 0) }}
                                                    @else
                                                        -
                                                    @endif
                                                </td>
                                            @endforeach
                                            <td class="qty-cell">{{ number_format($row['qty'], 0) }}</td>
                                            <td>
                                                @if($row['status'] === 'Ready')
                                                    <span class="status-badge st-ready">Ready</span>
                                                @elseif($row['status'] === 'WIP')
                                                    <span class="status-badge st-wip">WIP</span>
                                                @elseif($row['status'] === 'Fabric')
                                                    <span class="status-badge st-fabric">Fabric</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @empty
                        <div class="brand-section" style="padding: 16px; text-align: center; color: #64748b;">
                            No items found in this Sales Order.
                        </div>
                    @endforelse
            </div>
        </div>
    </div>
</body>
</html>

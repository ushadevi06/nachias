<!DOCTYPE html>
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Stock Audit Summary - {{ $session->session_no }}</title>
    <style>
        @page {
            margin: 4mm 8mm 14mm 8mm;
        }
        body {
            font-family: 'montserrat', sans-serif;
            font-size: 8.5px;
            color: #1e293b;
            margin: 0;
            padding: 0;
            line-height: 1.25;
        }
/* .page-wrapper{
    max-width: 1400px;
    margin: auto;
    padding: 20px;
    border: 1px solid #6e6e6e;
} */
    </style>
</head>
<body>
    @php
        $stats = $state['stats'] ?? [];
        $rows = $state['rows'] ?? [];

        $initialSysQty = floatval($stats['total_snapshot_qty'] ?? $stats['total_system_qty'] ?? 0);
        $initialSysVal = floatval($stats['total_snapshot_value'] ?? $stats['total_system_value'] ?? 0);
        $openQty = floatval($stats['total_open_qty'] ?? 0);
        $openVal = floatval($stats['total_open_value'] ?? 0);
        $openSkus = (int) ($stats['open_skus'] ?? 0);
        $targetSysQty = floatval($stats['total_system_qty'] ?? 0);
        $targetSysVal = floatval($stats['total_system_value'] ?? 0);
        $scannedQty = floatval($stats['total_scanned_qty'] ?? 0);
        $scannedVal = floatval($stats['total_scanned_value'] ?? 0);
        $shortageQty = floatval($stats['shortage_qty'] ?? 0);
        $shortageVal = floatval($stats['shortage_value'] ?? 0);
        $shortageSkus = (int) ($stats['shortage_skus'] ?? 0);
        $excessQty = floatval($stats['excess_qty'] ?? 0);
        $excessVal = floatval($stats['excess_value'] ?? 0);
        $excessSkus = (int) ($stats['excess_skus'] ?? 0);
        $matchedSkus = (int) ($stats['matched_skus'] ?? 0);
        $totalSkus = (int) ($stats['total_skus'] ?? count($rows));
        $touchedSkus = (int) ($stats['touched_skus'] ?? 0);

        if ($targetSysQty <= 0 && ($initialSysQty + $openQty) > 0) {
            $targetSysQty = $initialSysQty + $openQty;
            $targetSysVal = $initialSysVal + $openVal;
        }

        $finalStockQty = $scannedQty;
        $finalStockVal = $scannedVal;
        $finalStockSkus = $touchedSkus;

        $countAccuracy = $targetSysQty > 0 ? round(($scannedQty / $targetSysQty) * 100, 1) : 100.0;
        if ($countAccuracy > 100.0) {
            $countAccuracy = 100.0;
        }

        $rackLocations = '';
        if (!empty($session->id)) {
            $rackLocations = \Illuminate\Support\Facades\DB::table('stock_taking_scan_logs as l')
                ->join('store_locations as sl', 'sl.id', '=', 'l.store_location_id')
                ->where('l.session_id', $session->id)
                ->whereNotNull('sl.store_location')
                ->distinct()
                ->pluck('sl.store_location')
                ->filter()
                ->take(4)
                ->implode(' / ');
        }
        if (empty($rackLocations)) {
            $rackLocations = $session->storeLocation?->store_location ?: 'All Racks';
        }

        $warehouseId = $session->warehouse_id;
        $brandId = $session->brand_id;
        $whQ = \Illuminate\Support\Facades\DB::table('stock_entry_items as sei')
            ->where('sei.stock_type', 'finished_goods')
            ->whereNull('sei.deleted_at');
        if ($warehouseId) $whQ->where('sei.warehouse_id', $warehouseId);
        if ($brandId) $whQ->where('sei.brand_id', $brandId);
        $totalWarehouseStock = (float) $whQ->sum(\Illuminate\Support\Facades\DB::raw('COALESCE(sei.qty_in, 0) - COALESCE(sei.qty_out, 0)'));
        if ($totalWarehouseStock <= 0) {
            $totalWarehouseStock = max($targetSysQty, $scannedQty);
        }

        $pctTotalTallied = $totalWarehouseStock > 0 ? min(100.0, round(($scannedQty / $totalWarehouseStock) * 100, 1)) : 100.0;
        $netRevenueImpact = $excessVal - $shortageVal;
        $auditorName = $session->completer?->name ?? ($session->starter?->name ?? 'Admin');
        $dashArray = round($pctTotalTallied, 1) . ' ' . max(0, round(100 - $pctTotalTallied, 1));

        if (!function_exists('stIconPath')) {
            function stIconPath($name) {
                $base = preg_replace('/\.(svg|png)$/i', '', $name);
                if (file_exists(public_path('assets/images/stock_taking/' . $base . '.png'))) {
                    return public_path('assets/images/stock_taking/' . $base . '.png');
                }
                return public_path('assets/images/stock_taking/' . $name);
            }
        }

        if (!function_exists('stSvgIcon')) {
            function stSvgIcon($innerSvg, $w = 24, $h = 24, $viewBox = '0 0 24 24') {
                $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $w . '" height="' . $h . '" viewBox="' . $viewBox . '">' . $innerSvg . '</svg>';
                return 'data:image/svg+xml;base64,' . base64_encode($svg);
            }
        }
    @endphp

    <!-- ========================================================================= -->
    <!-- EXECUTIVE 1-PAGE SUMMARY INFOGRAPHIC (CLIENT EXACT SPECIFICATION LAYOUT)  -->
    <!-- ========================================================================= -->
<div class="page-wrapper">
    <!-- Header Section -->
    <table style="width: 100%; border-bottom: 1px solid #e9e9e9; margin-bottom: 15px; padding-bottom: 10px;">
        <tr>
            <td style="width: 32%; vertical-align: middle;">
                <div style="font-size: 22px; font-weight: 700; color: #03348d; letter-spacing: -0.3px; line-height: 1.1;">{{ $setting->name ?? 'NACHIAS' }}</div>
                <div style="font-size: 14px; font-weight: 700; color: #03348d; letter-spacing: 0.5px; margin-top: 1px;">FASHION PVT. LTD.</div>
                <div style="font-size: 9px; font-weight: 700; color: #457bac; letter-spacing: 0.8px; margin-top: 2px;">QUALITY | INTEGRITY | GROWTH</div>
            </td>
            <td style="width: 46%; vertical-align: middle; text-align: center;">
                <div style="font-size: 20px; font-weight: 700; color: #03348d; text-transform: uppercase; letter-spacing: 0.3px; line-height: 1.0;">STOCK AUDIT & RECONCILIATION<br>SUMMARY REPORT</div>
                <div style="font-size: 10px; font-weight: 600; color: #03348d; letter-spacing: 0.5px; margin-top: 6px;">Accurate Stock | Transparent Process | Stronger Business</div>
            </td>
            <td style="width: 22%; vertical-align: middle; text-align: right;">
                <div style="font-size: 22px; font-weight: 700; color: #03348d; letter-spacing: -0.3px; line-height: 1.1;">CASINO<sup style="font-size: 9px;">&reg;</sup></div>
                <div style="font-size: 14px; font-weight: 700; color: #03348d; letter-spacing: 0.5px; margin-top: 1px;">no compromise</div>
            </td>
        </tr>
    </table>

    <!-- Metadata Cards Grid (Light Blue) -->
    <table style="width: 100%; background-color: #f1f8fe; border: 2px solid #d9e8ee; border-radius: 5px; margin-bottom: 20px; border-collapse: collapse;">
        <tr>
            <td style="padding: 4px 6px; border: 1px solid #dbeafe; width: 25%; vertical-align: top;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 16px; vertical-align: top; padding-right: 8px;">
                            <img src="{{ stIconPath('brand.png') }}" width="25" height="25" style="display: block;" />
                        </td>
                        <td style="vertical-align: top;">
                            <span style="font-size: 10px; color: #040a44;  line-height: 18px;">Brand Name:</span><br>
                            <strong style="font-size: 11px; color: #040a44;">{{ $session->brand?->brand_name ?? 'CASINO BRAVO CORE' }}</strong>
                        </td>
                    </tr>
                </table>
            </td>
            <td style="padding: 4px 6px; border: 1px solid #dbeafe; width: 25%; vertical-align: top;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 16px; vertical-align: top; padding-right: 3px;">
                            <img src="{{ stIconPath('warehouse.png') }}" width="25" height="25" style="display: block;" />
                        </td>
                        <td style="vertical-align: top;">
                            <span style="font-size: 7px; color: #64748b; font-weight: 700; text-transform: uppercase;">Warehouse:</span><br>
                            <strong style="font-size: 9.5px; color: #0f172a;">{{ $session->warehouse?->warehouse_name ?? 'KVL UNIT' }}</strong>
                        </td>
                    </tr>
                </table>
            </td>
            <td style="padding: 4px 6px; border: 1px solid #dbeafe; width: 25%; vertical-align: top;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 16px; vertical-align: top; padding-right: 3px;">
                            <img src="{{ stIconPath('all_warehouses.png') }}" width="13" height="13" style="display: block;" />
                        </td>
                        <td style="vertical-align: top;">
                            <span style="font-size: 7px; color: #64748b; font-weight: 700; text-transform: uppercase;">All Warehouses:</span><br>
                            <strong style="font-size: 9.5px; color: #0f172a;">{{ $session->warehouse?->warehouse_name ?? 'KVL' }}</strong>
                        </td>
                    </tr>
                </table>
            </td>
            <td style="padding: 4px 6px; border: 1px solid #dbeafe; width: 25%; vertical-align: top;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 16px; vertical-align: top; padding-right: 3px;">
                            <img src="{{ stIconPath('location.png') }}" width="13" height="13" style="display: block;" />
                        </td>
                        <td style="vertical-align: top;">
                            <span style="    font-size: 10px; color: #040a44; line-height: 18px;">Rack / Location:</span><br>
                            <strong style="    font-size: 11px;
    color: #040a44;">{{ $rackLocations }}</strong><br>
                            <span style="    font-size: 8px;
    color: #040a44;
    line-height: 18px;">(See rack details)</span>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
        <tr>
            <td style="padding: 4px 6px; border: 1px solid #dbeafe; vertical-align: top;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 16px; vertical-align: top; padding-right: 3px;">
                            <img src="{{ stIconPath('store_section.png') }}" width="13" height="13" style="display: block;" />
                        </td>
                        <td style="vertical-align: top;">
                            <span style="font-size: 7px; color: #64748b; font-weight: 700; text-transform: uppercase;">Store / Section:</span><br>
                            <strong style="font-size: 9.5px; color: #0f172a;">{{ $session->storeType?->store_type_name ?? 'FINISHED GOODS' }}</strong>
                        </td>
                    </tr>
                </table>
            </td>
            <td style="padding: 4px 6px; border: 1px solid #dbeafe; vertical-align: top;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 16px; vertical-align: top; padding-right: 3px;">
                            <img src="{{ stIconPath('count_date.png') }}" width="13" height="13" style="display: block;" />
                        </td>
                        <td style="vertical-align: top;">
                            <span style="font-size: 7px; color: #64748b; font-weight: 700; text-transform: uppercase;">Count Date:</span><br>
                            <strong style="font-size: 9.5px; color: #0f172a;">{{ $session->started_at ? $session->started_at->format('d-m-Y h:i A') : '-' }}</strong>
                        </td>
                    </tr>
                </table>
            </td>
            <td style="padding: 4px 6px; border: 1px solid #dbeafe; vertical-align: top;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 16px; vertical-align: top; padding-right: 3px;">
                            <img src="{{ stIconPath('user.png') }}" width="13" height="13" style="display: block;" />
                        </td>
                        <td style="vertical-align: top;">
                            <span style="font-size: 7px; color: #64748b; font-weight: 700; text-transform: uppercase;">Counted By:</span><br>
                            <strong style="font-size: 9.5px; color: #0f172a;">{{ $auditorName }}</strong>
                        </td>
                    </tr>
                </table>
            </td>
            <td style="padding: 4px 6px; border: 1px solid #bbf7d0; vertical-align: top; background-color: #f0fdf4;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 18px; vertical-align: top; padding-right: 3px;">
                            <img src="{{ stIconPath('status_checked.png') }}" width="16" height="16" style="display: block;" />
                        </td>
                        <td style="vertical-align: top;">
                            <span style=" font-size: 10px; color: #040a44; line-height: 18px">Status:</span><br>
                            <strong style="    font-size: 11px; color: #0b7e36;">{{ $session->status === 'Completed' ? 'Finalized' : 'In Progress' }}</strong><br>
                            <span style="    font-size: 8px;
    color: #0b7e36;
    line-height: 18px;">(Stock Updated)</span>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
        <tr>
            <td style="padding: 4px 6px; border: 1px solid #dbeafe; vertical-align: top;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 16px; vertical-align: top; padding-right: 3px;">
                            <img src="{{ stIconPath('finalized_date.png') }}" width="13" height="13" style="display: block;" />
                        </td>
                        <td style="vertical-align: top;">
                            <span style="font-size: 7px; color: #64748b; font-weight: 700; text-transform: uppercase;">Finalized Date:</span><br>
                            <strong style="font-size: 9.5px; color: #0f172a;">{{ $session->completed_at ? $session->completed_at->format('d-m-Y h:i A') : ($session->updated_at ? $session->updated_at->format('d-m-Y h:i A') : '-') }}</strong>
                        </td>
                    </tr>
                </table>
            </td>
            <td style="padding: 4px 6px; border: 1px solid #dbeafe; vertical-align: top;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 16px; vertical-align: top; padding-right: 3px;">
                            <img src="{{ stIconPath('user.png') }}" width="13" height="13" style="display: block;" />
                        </td>
                        <td style="vertical-align: top;">
                            <span style="font-size: 7px; color: #64748b; font-weight: 700; text-transform: uppercase;">Finalized By:</span><br>
                            <strong style="font-size: 9.5px; color: #0f172a;">{{ $session->completer?->name ?? $auditorName }}</strong>
                        </td>
                    </tr>
                </table>
            </td>
            <td colspan="2" style="padding: 4px 6px; border: 1px solid #dbeafe; vertical-align: top;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 16px; vertical-align: top; padding-right: 3px;">
                            <img src="{{ stIconPath('session_ref.png') }}" width="13" height="13" style="display: block;" />
                        </td>
                        <td style="vertical-align: top;">
                            <span style="font-size: 7px; color: #64748b; font-weight: 700; text-transform: uppercase;">Session Ref No:</span><br>
                            <strong style="font-size: 10.5px; color: #0a3768;">{{ $session->session_no }}</strong>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>


    <!-- Main Summary Table Header Bar -->
    <table style="width: 100%; border-collapse: collapse;     margin-bottom: 12px;">
        <tr>
            <td style="background-color: #013380; color: #ffffff; padding: 5px 10px; font-size: 12px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px;">
                <img src="{{ stIconPath('table_header.png') }}" width="13" height="13" style="vertical-align: middle; background: #01327a; padding: 9px; transform: scale(1.5); margin: 0 8px;" />
                STOCK VERIFICATION SUMMARY & FINAL ADJUSTMENTS
            </td>
        </tr>
    </table>

    <!-- Main Summary Table -->
    <table style="width: 100%; border-collapse: collapse; margin-bottom: 5px; border: 1.5px solid #3c638b;">
        <thead>
            <tr style="background-color: #022753; color: #ffffff;">
                <th style="width: 5%; font-size: 12px; padding: 4.5px 3px; text-align: center; border-right: 1px solid rgba(255,255,255,0.2);">S.No</th>
                <th style="width: 31%; font-size: 12px; padding: 4.5px 6px; text-align: left; border-right: 1px solid rgba(255,255,255,0.2);">PARTICULARS / DETAILS</th>
                <th style="width: 14%; font-size: 12px; padding: 4.5px 4px; text-align: center; border-right: 1px solid rgba(255,255,255,0.2);">TOTAL ITEMS (SKU)</th>
                <th style="width: 15%; font-size: 12px; padding: 4.5px 4px; text-align: center; border-right: 1px solid rgba(255,255,255,0.2);">QUANTITY (PCS)</th>
                <th style="width: 8%; font-size: 12px; padding: 4.5px 6px; text-align: center; border-right: 1px solid rgba(255,255,255,0.2);">VALUE (RS.)</th>
                <th style="width: 20%; font-size: 12px; padding: 4.5px 6px; text-align: center;">ACTION / REMARKS <br> (With Layman Explanation)</th>
            </tr>
        </thead>
        <tbody>
            <tr style="background-color: #fefefe; color: #000030;">
                <td style="text-align: center; font-weight: 700; font-size: 9.5px; padding: 4.5px 4px; border: 1px solid #cbd5e1;">1.</td>
                <td style="padding: 4.5px 6px; border: 1px solid #cbd5e1;">
                    <strong style="font-size: 12px;">System Stock (Before Count)</strong><br>
                    <span style="font-size: 8px; color: #64748b;">(Stock as per system/ERP)</span>
                </td>
                <td style="text-align: center; font-weight: 700; font-size: 12px; padding: 4.5px 4px; border: 1px solid #cbd5e1;">{{ number_format($totalSkus) }} SKUs</td>
                <td style="text-align: center; font-weight: 700; font-size: 12px; padding: 4.5px 4px; border: 1px solid #cbd5e1;">{{ number_format($initialSysQty, 0) }} pcs</td>
                <td style="text-align: right; font-weight: 700; font-size: 12px; padding: 4.5px 6px; border: 1px solid #cbd5e1;">Rs. {{ number_format($initialSysVal, 2) }}</td>
                <td style="font-size: 10px; color: #475569; padding: 4.5px 6px; border: 1px solid #cbd5e1; line-height: 1.25;">Initial stock in computer (as per last transaction).</td>
            </tr>
            <tr style="background-color:#e9f3fd;color: #1143e4;">
                <td style="text-align: center; font-weight: 700; font-size: 9.5px; padding: 4.5px 4px; border: 1px solid #cbd5e1; ">2.</td>
                <td style="padding: 4.5px 6px; border: 1px solid #cbd5e1;">
                    <strong style="font-size: 10.5px;">(+) Open Stock Added</strong><br>
                    <span style="font-size: 8px; color: #64748b;">(Not in system but found physically)</span>
                </td>
                <td style="text-align: center; font-weight: 700; font-size: 10.5px; padding: 4.5px 4px; border: 1px solid #cbd5e1;">{{ number_format($openSkus) }} SKUs</td>
                <td style="text-align: center; font-weight: 700; font-size: 10.5px; padding: 4.5px 4px; border: 1px solid #cbd5e1;">+ {{ number_format($openQty, 0) }} pcs</td>
                <td style="text-align: right; font-weight: 700; font-size: 10.5px; padding: 4.5px 6px; border: 1px solid #cbd5e1;">+ Rs. {{ number_format($openVal, 2) }}</td>
                <td style="font-size: 10px; padding: 4.5px 6px; border: 1px solid #cbd5e1; line-height: 1.25;">Found during stock taking (physical stock not updated in system). Potential inward issue.</td>
            </tr>
            <tr style="background-color: #fafbff;  color: #17154a">
                <td style="text-align: center; font-weight: 700; font-size: 9.5px; padding: 4.5px 4px; border: 1px solid #cbd5e1;">3.</td>
                <td style="padding: 4.5px 6px; border: 1px solid #cbd5e1;">
                    <strong style="font-size: 10.5px;">(=) Total Expected Stock</strong><br>
                    <span style="font-size: 8px; color: #64748b;">(System stock + Open stock)</span>
                </td>
                <td style="text-align: center; font-weight: 700; font-size: 10.5px; padding: 4.5px 4px; border: 1px solid #cbd5e1;">{{ number_format($totalSkus) }} SKUs</td>
                <td style="text-align: center; font-weight: 700; font-size: 10.5px; padding: 4.5px 4px; border: 1px solid #cbd5e1;">{{ number_format($targetSysQty, 0) }} pcs</td>
                <td style="text-align: right; font-weight: 700; font-size: 10.5px; padding: 4.5px 6px; border: 1px solid #cbd5e1;">Rs. {{ number_format($targetSysVal, 2) }}</td>
                <td style="font-size: 8.5px; color: #475569; padding: 4.5px 6px; border: 1px solid #cbd5e1; line-height: 1.25;">Theoretical stock as per system + open stock.</td>
            </tr>
            <tr style="background-color: #e8fdec">
                <td style="text-align: center; font-weight: 700; font-size: 9.5px; padding: 4.5px 4px; border: 1px solid #cbd5e1; color: #166534;">4.</td>
                <td style="padding: 4.5px 6px; border: 1px solid #cbd5e1;">
                    <strong style="font-size: 10.5px; color: #000317;">Physical Scanned Stock</strong><br>
                    <span style="font-size: 8px; color: #000317;">(Actual stock counted on racks)</span>
                </td>
                <td style="text-align: center; font-weight: 700; font-size: 10.5px; padding: 4.5px 4px; border: 1px solid #cbd5e1; color: #000317;">{{ number_format($touchedSkus) }} SKUs</td>
                <td style="text-align: center; font-weight: 700; font-size: 10.5px; padding: 4.5px 4px; border: 1px solid #cbd5e1; color: #000317;">{{ number_format($scannedQty, 0) }} pcs</td>
                <td style="text-align: right; font-weight: 700; font-size: 10.5px; padding: 4.5px 6px; border: 1px solid #cbd5e1; color: #000317;">Rs. {{ number_format($scannedVal, 2) }}</td>
                <td style="font-size: 8.5px; color: #000317; padding: 4.5px 6px; border: 1px solid #cbd5e1; line-height: 1.25;">Items physically scanned and verified on racks.</td>
            </tr>
            <tr style="background-color: #fdf0f0; color: #a00216;">
                <td style="text-align: center; font-weight: 700; font-size: 9.5px; padding: 4.5px 4px; border: 1px solid #cbd5e1;">5.</td>
                <td style="padding: 4.5px 6px; border: 1px solid #cbd5e1;">
                    <strong style="font-size: 10.5px">(-) Shortage (Missing / Lost Items)</strong><br>
                    <span style="font-size: 8px;">(Not found during count)</span>
                </td>
                <td style="text-align: center; font-weight: 700; font-size: 10.5px; padding: 4.5px 4px; border: 1px solid #cbd5e1;">{{ number_format($shortageSkus) }} SKUs</td>
                <td style="text-align: center; font-weight: 700; font-size: 10.5px; padding: 4.5px 4px; border: 1px solid #cbd5e1; ">- {{ number_format($shortageQty, 0) }} pcs</td>
                <td style="text-align: right; font-weight: 700; font-size: 10.5px; padding: 4.5px 6px; border: 1px solid #cbd5e1; ">- Rs. {{ number_format($shortageVal, 2) }}</td>
                <td style="font-size: 8.5px;   padding: 4.5px 6px; border: 1px solid #cbd5e1; line-height: 1.25;">Items not found in physical count. May be misplaced / missing.</td>
            </tr>
            <tr style="background-color: #fefbec; color: #020100;">
                <td style="text-align: center; font-weight: 700; font-size: 9.5px; padding: 4.5px 4px; border: 1px solid #cbd5e1;">6.</td>
                <td style="padding: 4.5px 6px; border: 1px solid #cbd5e1;">
                    <strong style="font-size: 10.5px; ">(+) Excess (Extra Found Items)</strong><br>
                    <span style="font-size: 8px; ">(Found more than system)</span>
                </td>
                <td style="text-align: center; font-weight: 700; font-size: 10.5px; padding: 4.5px 4px; border: 1px solid #cbd5e1;">{{ number_format($excessSkus) }} SKUs</td>
                <td style="text-align: center; font-weight: 700; font-size: 10.5px; padding: 4.5px 4px; border: 1px solid #cbd5e1; ">+ {{ number_format($excessQty, 0) }} pcs</td>
                <td style="text-align: right; font-weight: 700; font-size: 10.5px; padding: 4.5px 6px; border: 1px solid #cbd5e1; ">+ Rs. {{ number_format($excessVal, 2) }}</td>
                <td style="font-size: 10px;  padding: 4.5px 6px; border: 1px solid #cbd5e1; line-height: 1.25;">Extra items found during count. To be added in system.</td>
            </tr>
            <tr style="background-color: #e2fdee; color: #00000a;">
                <td style="text-align: center; font-weight: 800; font-size: 9.5px; padding: 4.5px 4px; border: 1px solid #cbd5e1;">7.</td>
                <td style="padding: 4.5px 6px; border: 1px solid #cbd5e1;">
                    <strong style="font-size: 10.5px; ">(=) Final Stock / Store Stock</strong><br>
                    <span style="font-size: 8px;  ">(After adjustments)</span>
                </td>
                <td style="text-align: center; font-weight: 800; font-size: 10.5px; padding: 4.5px 4px; border: 1px solid #cbd5e1;">{{ number_format($finalStockSkus) }} SKUs</td>
                <td style="text-align: center; font-weight: 800; font-size: 10.5px; padding: 4.5px 4px; border: 1px solid #cbd5e1;">{{ number_format($finalStockQty, 0) }} pcs</td>
                <td style="text-align: right; font-weight: 800; font-size: 10.5px; padding: 4.5px 6px; border: 1px solid #cbd5e1;">Rs. {{ number_format($finalStockVal, 2) }}</td>
                <td style="font-size: 10px; font-weight: 700; padding: 4.5px 6px; border: 1px solid #cbd5e1; line-height: 1.25;">Final stock in system after adjustments.</td>
            </tr>
        </tbody>
    </table>

    <!-- 6 Metrics KPI Cards Strip --> 
    <div style="display: grid; grid-template-columns: repeat(6, 1fr);   gap: 8px;  margin-top: 16px;  margin-bottom: 10px; width: 100%; border-bottom: 1px solid #e9e9e9; padding-bottom: 10px;">
        <!-- 1. Expected Stock -->
        <div style="background-color: #f7fbfe; border: 1.5px solid #ced6db; border-radius: 15px; text-align: center; padding: 12px 15px;">
            <div style="display: flex; align-items: start; justify-content: center; gap: 4px;">            
                <img src="{{ stIconPath('kpi_expected.png') }}" width="25" height="25" style="display: inline-block;" />
                <div>
                    <span style="font-size: 8px; font-weight: 800; color: #0a3768; text-transform: uppercase; letter-spacing: 0.2px;">EXPECTED STOCK</span>
                    <div style="font-size: 18px; font-weight: 900; color: #0a3768; margin: 2px 0;">{{ number_format($targetSysQty, 0) }}</div>
                    <div style="font-size: 8px; color: #64748b; font-weight: 500;">(Total SKUs: {{ $totalSkus }})</div>
                </div>
            </div>
        </div>

        <!-- 2. Total Scanned -->
        <div style="background-color: #f7fbfe; border: 1.5px solid #ced6db; border-radius: 15px; text-align: center; padding: 12px 15px;">
<div style="display: flex; align-items: start; justify-content: center; gap: 4px;">              
                <img src="{{ stIconPath('kpi_scanned.png') }}" width="25" height="25" style="display: inline-block;" />
<div>
                <span style="font-size: 8px; font-weight: 800; color: #0a3768; text-transform: uppercase; letter-spacing: 0.2px;">TOTAL SCANNED</span>
            <div style="font-size: 18px; font-weight: 900; color: #0284c7; margin: 2px 0;">{{ number_format($scannedQty, 0) }}</div>
            <div style="font-size: 8px; color: #64748b; font-weight: 500;">(Total SKUs: {{ $touchedSkus }})</div>
            </div>
            </div>
        </div>

        <!-- 3. Matched Items -->
        <div style="background-color: #f7fbfe; border: 1.5px solid #ced6db; border-radius: 15px; text-align: center; padding: 12px 15px;">
            <div style="display: flex; align-items: start; justify-content: center; gap: 4px;">            
                <img src="{{ stIconPath('kpi_matched.png') }}" width="25" height="25" style="display: inline-block;" />
                <div>
                    <span style="font-size: 8px; font-weight: 800; color: #0a3768; text-transform: uppercase; letter-spacing: 0.2px;">MATCHED ITEMS</span>
                    <div style="font-size: 18px; font-weight: 900; color: #16a34a; margin: 2px 0;">{{ number_format($matchedSkus) }}</div>
                    <div style="font-size: 8px; color: #64748b; font-weight: 500;">(100% Match)</div>
                </div>
            </div>
        </div>

        <!-- 4. Shortage (Pcs) -->
        <div style="background-color: #f7fbfe; border: 1.5px solid #ced6db; border-radius: 15px; text-align: center; padding: 12px 15px;">
            <div style="display: flex; align-items: start; justify-content: center; gap: 4px;">
                    <img src="{{ stIconPath('rev_shortage.png') }}" width="25" height="25" style="display: inline-block;" />
                <div>
                    <span style="font-size: 8px; font-weight: 800; color: #0a3768; text-transform: uppercase; letter-spacing: 0.2px;">SHORTAGE (PCS)</span>
                    <div style="font-size: 18px; font-weight: 900; color: #dc2626; margin: 2px 0;">{{ number_format($shortageQty, 0) }}</div>
                    <div style="font-size: 8px; color: #64748b; font-weight: 500;">({{ $shortageSkus }} SKUs)</div>
                </div>
            </div>
        </div>

        <!-- 5. Excess (Pcs) -->
        <div style="background-color: #f7fbfe; border: 1.5px solid #ced6db; border-radius: 15px; text-align: center; padding: 12px 15px;">
            <div style="display: flex; align-items: start; justify-content: center; gap: 4px;">             
                <img src="{{ stIconPath('kpi_excess.png') }}" width="25" height="25" style="display: inline-block;" />
            <div>
                <span style="font-size: 8px; font-weight: 800; color: #0a3768; text-transform: uppercase; letter-spacing: 0.2px;">EXCESS (PCS)</span>
            <div style="font-size: 18px; font-weight: 900; color: #d97706; margin: 2px 0;">{{ number_format($excessQty, 0) }}</div>
            <div style="font-size: 8px; color: #64748b; font-weight: 500;">({{ $excessSkus }} SKUs)</div>
            </div>
            </div>
        </div>

        <!-- 6. Count Accuracy -->
        <div style="background-color: #f7fbfe; border: 1.5px solid #ced6db; border-radius: 15px; text-align: center; padding: 12px 15px;">
                <div style="display: flex; align-items: start; justify-content: center; gap: 4px;">  
<img src="{{ stIconPath('kpi_accuracy.png') }}" width="25" height="25" style="display: inline-block;" />
            <div>
                <span style="font-size: 8px; font-weight: 800; color: #0a3768; text-transform: uppercase; letter-spacing: 0.2px;">COUNT ACCURACY</span>
            <div style="font-size: 18px; font-weight: 900; color: #0a3768; margin: 2px 0;">{{ number_format($countAccuracy, 1) }}%</div>
            <div style="font-size: 8px; color: #64748b; font-weight: 500;">({{ number_format($finalStockQty, 0) }} / {{ number_format($targetSysQty, 0) }})</div>
            </div>
        </div>
        </div>
    </div> 

    <!-- Two Bottom Side-by-Side Cards -->
    <table style="width: 100%; border-collapse: collapse; margin-bottom: 15px; padding-top: 10px;  ">
        <tr>
            <!-- Left: Scanned vs Actual Total Stock -->
            <td style="width: 49%; vertical-align: top;   background-color: #ffffff;">
                <div style="background-color: #013380; color: #ffffff; padding: 5px 10px; font-size: 12px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px;">
                    <img src="{{ stIconPath('scanned_vs_actual.png') }}" width="13" height="13" style="vertical-align: middle; background: #01327a; padding: 9px; transform: scale(1.5); margin: 0 8px;" />
                    SCANNED VS ACTUAL TOTAL STOCK
                </div>
                <table style="width: 100%; padding: 4.5px 8px; font-size: 8.5px; border-collapse: collapse; border: 1.5px solid #cedfef">
                    <tr>
                        <td style="width: 60%; vertical-align: middle; padding: 18px 15px 5px; border-right: 1px solid #d8e3ed; background: #f0f7fe">
                            <strong style="color: #000018; font-size: 11px;">Total Stock in Warehouse</strong><br>
                            <span style="font-size: 9px; color: #000018;">(as per system)</span>
                        </td>
                        <td style="width: 40%; text-align: right;padding: 10px 15px 5px; vertical-align: middle; font-size: 14px; font-weight: 900; color: #0e43cd;">
                            {{ number_format($totalWarehouseStock, 0) }} pcs
                        </td>
                    </tr>
                    <tr>
                        <td style="border-top: 1px dashed #cbd5e1; vertical-align: middle; padding: 10px 15px 5px;border-right: 1px solid #d8e3ed; background: #f0f7fe">
                            <strong style="color: #000018; font-size: 11px;">Stock Tallied in this Audit</strong><br>
                            <span style="font-size: 9px; color: #000018;">(Scanned & Verified)</span>
                        </td>
                        <td style="border-top: 1px dashed #cbd5e1; text-align: right; vertical-align: middle; font-size: 14px; font-weight: 900; color: #119239; padding: 10px 15px 5px;">
                            {{ number_format($scannedQty, 0) }} pcs
                        </td>
                    </tr>
                    <tr>
                        <td style="border-top: 1px dashed #cbd5e1; vertical-align: middle; padding: 10px 15px 5px;border-right: 1px solid #d8e3ed; background: #f0f7fe">
                            <strong style="color: #000018; font-size: 11px;">% of Total Stock Tallied</strong><br>
                            <span style="font-size: 9px; color: #000018;">Coverage of warehouse stock</span>
                        </td>
                        <td style="border-top: 1px dashed #cbd5e1; text-align: right; vertical-align: middle; padding: 10px 15px 5px;">
                            <img src="{{ stSvgIcon('<circle cx=\"18\" cy=\"18\" r=\"15.9155\" fill=\"#f8fafc\" stroke=\"#e2e8f0\" stroke-width=\"3.8\"/><circle cx=\"18\" cy=\"18\" r=\"15.9155\" fill=\"none\" stroke=\"#0d9488\" stroke-width=\"3.8\" stroke-dasharray=\"' . $dashArray . '\" stroke-dashoffset=\"25\" stroke-linecap=\"round\"/><text x=\"18\" y=\"21.5\" font-family=\"sans-serif\" font-size=\"10.5\" font-weight=\"900\" fill=\"#0f172a\" text-anchor=\"middle\">' . round($pctTotalTallied) . '%</text>', 58, 58, '0 0 36 36') }}" width="58" height="58" />

<div style="
    width: 110px;
    height: 110px;
    border-radius: 50%;
    background: conic-gradient(
        #079447 0% 50%,
        #073077 50% 55%,
        #B8D4E9 55% 100%
    );
    display: flex;
    align-items: center;
float: right;
    justify-content: center;
">
    <div style="
        width: 85px;
        height: 85px;
        background: #FFFFFF;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-family: Arial, sans-serif;
        font-size: 30px;
        font-weight: 700;
        color: #073077;
    ">
        55%
    </div>
</div>

                        </td>
                    </tr>
                </table>
            </td>

            <td style="width: 2%;"></td>

            <!-- Right: Financial Impact -->
            <td style="width: 49%; vertical-align: top;  background-color: #ffffff;">
                <div style="background-color: #013380; color: #ffffff; padding: 5px 10px; font-size: 12px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px;">
                    <img src="{{ stIconPath('financial_impact.png') }}" width="13" height="13" style="vertical-align: middle; background: #01327a; padding: 9px; transform: scale(1.5); margin: 0 8px;" />
                    FINANCIAL IMPACT
                </div>
                <table style="width: 100%;  padding: 4.5px 8px; font-size: 8.5px; border-collapse: collapse;  border: 1.5px solid #cedfef ">
                    <tr>
                        <td style="padding: 18px 15px 5px; color: #37383c; font-size: 11px;     border-right: 1px solid #d8e3ed;">Value of Shortage (Loss)</td>
                        <td style="padding: 18px 15px 5px; text-align: right; font-weight: 800; color: #dc2626; font-size: 14px;">Rs. {{ number_format($shortageVal, 2) }}</td>
                    </tr>
                    <tr>
                        <td style="padding: 10px 15px 5px; color: #37383c; font-size: 11px; border-top: 1px dashed #cbd5e1;     border-right: 1px solid #d8e3ed;">Value of Excess (Extra)</td>
                        <td style="padding: 10px 15px 5px; text-align: right; font-weight: 800; color: #16a34a; font-size: 14px; border-top: 1px dashed #cbd5e1;">+ Rs. {{ number_format($excessVal, 2) }}</td>
                    </tr>
                    <tr style="background:#e8fef1">
                        <td style="padding:10px 15px ; color: #37383c;    border-right: 1px solid #d8e3ed; font-size:11px; border-top: 1px dashed #cbd5e1;"><strong>Net Revenue Impact</strong></td>
                        <td style="padding: 10px 15px ; text-align: right; font-weight: 900; font-size: 14px; border-top: 1px dashed #cbd5e1; color: {{ $netRevenueImpact >= 0 ? '#16a34a' : '#dc2626' }};">
                            {{ $netRevenueImpact >= 0 ? '+ ' : '- ' }}Rs. {{ number_format(abs($netRevenueImpact), 2) }}
                        </td>
                    </tr>
                    <tr>
                        <td colspan="2" style="padding: 5.5px 10px 7px 10px; border-top: 1px solid #e2e8f0;">
                            <div style="background-color: {{ $netRevenueImpact >= 0 ? '#ebfdef' : '#fef2f2' }};   padding: 4px 6px; border-radius: 4px;">
                                @if($netRevenueImpact >= 0)
                                    <table style="width: 100%; border-collapse: collapse;">
                                        <tr>
                                            <td style="width: 18px; vertical-align: middle;">
                                                <img src="{{ stIconPath('status_checked.png') }}" width="15" height="15" style="display: block;" />
                                            </td>
                                            <td style="vertical-align: middle;">
                                                <strong style="color: #063416; font-weight: 600; font-size: 13px; text-transform: uppercase;">NO REVENUE LOSS</strong><br>
                                                <span style="font-size:11px; color: #00171a;">The excess items fully offset the shortage.</span>
                                            </td>
                                        </tr>
                                    </table>
                                @else
                                    <table style="width: 100%; border-collapse: collapse;">
                                        <tr>
                                            <td style="width: 18px; vertical-align: middle;">
                                                <img src="{{ stIconPath('rev_shortage.png') }}" width="15" height="15" style="display: block;" />
                                            </td>
                                            <td style="vertical-align: middle;">
                                                <strong style="color: #dc2626; font-size: 9px; text-transform: uppercase;">NET REVENUE DISCREPANCY</strong><br>
                                                <span style="font-size: 8px; color: #991b1b;">Shortage exceeds excess value by Rs. {{ number_format(abs($netRevenueImpact), 2) }}</span>
                                            </td>
                                        </tr>
                                    </table>
                                @endif
                            </div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <!-- Formula Box -->
    <table style="width: 100%; border: 1.5px solid #cedfef; border-collapse: collapse; margin-bottom: 5px;">
        <tr>
            <td style="background-color: #013380; color: #ffffff; padding: 5px 10px; font-size: 12px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px;">
                <img src="{{ stIconPath('formula.png') }}" width="12" height="12" style="vertical-align: middle; background: #01327a; padding: 9px; transform: scale(1.5); margin: 0 8px;" />
                FORMULA (For Reference)
            </td>
        </tr>
        <tr>
            <td style="background-color: #fafbff; padding: 4px 6px;">
                <table style="width: 100%; font-size: 8px; color: #475569; border-collapse: collapse;">
                    <tr>
                        <td style="width: 20%; border-right: 1px solid #c5d2de; padding: 14px 12px 10px; color: #566281; font-size: 10px">
                            <strong style="color: #000018; font-size: 11px;">Total Expected Stock</strong><br>= System Stock + Open Stock
                        </td>
                        <td style="width: 20%; border-right: 1px solid #c5d2de; padding: 14px 12px 10px; color: #566281; font-size: 10px">
                            <strong style="color: #000018; font-size: 11px;">Shortage Qty</strong><br>= Expected Stock - Scanned Stock (if less)
                        </td>
                        <td style="width: 20%; border-right: 1px solid #c5d2de; padding: 14px 12px 10px; color: #566281; font-size: 10px">
                            <strong style="color: #000018; font-size: 11px;">Excess Qty</strong><br>= Scanned Stock - Expected Stock (if more)
                        </td>
                        <td style="width: 20%; border-right: 1px solid #c5d2de; padding: 14px 12px 10px; color: #566281; font-size: 10px">
                            <strong style="color: #000018; font-size: 11px;">Final Stock</strong><br>= Scanned Stock + Excess - Shortage
                        </td>
                        <td style="width: 20%; padding: 14px 12px 10px; color: #566281; font-size: 10px">
                            <strong style="color: #000018; font-size: 11px;">Count Accuracy</strong><br>= (Final Stock / Expected Stock) x 100
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <!-- Fixed Bottom Footer Section -->
    <div style="position: relative; bottom: 0mm; left: 0px; right: 0px; width: 100%;">
        <table style="width: 70%; padding-top: 5px; margin: auto">
            <tr>
                <td style="width: 28%; vertical-align: middle; text-align: center;">
                    <img src="{{ stIconPath('footer_star.png') }}" width="26" height="26" style="vertical-align: middle; margin-right: 4px;" />
                    <span style="font-size: 25px;font-weight: bold;color: #0b2666;font-style: italic;">Thank You</span>
                </td>
                <td style="width: 28%; vertical-align: middle; text-align: center; border-left: 1.5px solid #cbd5e1; border-right: 1.5px solid #cbd5e1; padding: 0 6px;">
                    <strong style="font-size: 22.5px;font-weight: 800;color: #042174;">&ldquo;{{ $auditorName }}&rdquo;</strong><br>
                    <span style="font-size: 8px; color: #64748b; font-weight: 700;">For Stock Taking</span>
                </td>
                <td style="width: 44%; vertical-align: middle;   padding-left: 6px;">
                    <table style=" border-collapse: collapse;">
                        <tr>
                            <td style="vertical-align: middle; padding-right: 6px;">
                                <img src="{{ stIconPath('footer_target.png') }}" width="26" height="26" style="vertical-align: middle;" />
                            </td>
                            <td style="vertical-align: middle; text-align: left;">
                                <div style="font-size: 15px; color: #0f247f; font-weight: 700; line-height: 1.35;">
                                    <div style="white-space: nowrap;">Avoid these discrepancies and maintain</div>
                                    <div style="white-space: nowrap;">effective stock to achieve 100% accuracy.</div>
                                </div>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    </div>
    </div>
</body>
</html>

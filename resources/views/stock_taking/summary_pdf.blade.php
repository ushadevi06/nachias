<!DOCTYPE html>
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Stock Audit Summary - {{ $session->session_no }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 2mm 8mm 4mm 8mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'Helvetica', 'Arial', sans-serif;
            font-size: 10px;
            color: #1e293b;
            margin: 0;
            padding: 0;
            line-height: 1.2;
        }
        table {
            border-collapse: collapse;
        }
    </style>
</head>
<body>
    @php
        $stats = $state['stats'] ?? [];
        $rows = $state['rows'] ?? [];

        $initialSysQty = floatval($stats['total_snapshot_qty'] ?? $stats['total_system_qty'] ?? 0);
        $initialSysVal = floatval($stats['total_snapshot_value'] ?? $stats['total_system_value'] ?? 0);
        $movementQty = floatval($stats['total_movement_qty'] ?? 0);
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
        $pureScannedQty = max(0, round($scannedQty - $openQty, 0));

        $countAccuracy = $targetSysQty > 0 ? round(($scannedQty / $targetSysQty) * 100, 1) : 100.0;
        if ($countAccuracy > 100.0) {
            $countAccuracy = 100.0;
        }

        $rackLocations = '';
        if (!empty($session->id)) {
            $rackLocations = \Illuminate\Support\Facades\DB::table('stock_taking_scan_logs as l')->join('store_locations as sl', 'sl.id', '=', 'l.store_location_id')->where('l.session_id', $session->id)->whereNotNull('sl.store_location')->distinct()->pluck('sl.store_location')->filter()->take(4)->implode(' / ');
        }
        if (empty($rackLocations)) {
            $rackLocations = $session->storeLocation?->store_location ?: 'All Racks';
        }

        $warehouseId = $session->warehouse_id;
        $brandId = $session->brand_id;
        if (empty($session->store_location_id)) {
            $totalWarehouseStock = $targetSysQty;
        } else {
            $whQ = \Illuminate\Support\Facades\DB::table('stock_entry_items as sei')
                ->join('stock_entries as se', 'se.id', '=', 'sei.stock_entry_id')
                ->where('sei.stock_type', 'finished_goods')
                ->whereNull('sei.deleted_at')
                ->whereNull('se.deleted_at')
                ->where('se.status', 'Posted')
                ->where(function ($sq) {
                    $sq->whereNull('sei.store_type_id')->orWhereNotIn('sei.store_type_id', [6, 14]);
                });
            if ($warehouseId) $whQ->where('sei.warehouse_id', $warehouseId);
            if ($brandId) $whQ->where('sei.brand_id', $brandId);
            if (!empty($session->started_at)) {
                $whQ->where('se.created_at', '<=', $session->started_at);
            }
            $totalWarehouseStock = (float) $whQ->sum(\Illuminate\Support\Facades\DB::raw('COALESCE(sei.qty_in, 0) - COALESCE(sei.qty_out, 0)'));
        }
        $totalWarehouseStock = max($totalWarehouseStock, $targetSysQty);

        $pctTotalTallied = $totalWarehouseStock > 0 ? min(100.0, round(($scannedQty / $totalWarehouseStock) * 100, 1)) : 100.0;
        $stockDifference = round($targetSysQty - $scannedQty, 2);
        $whStockDifference = round($totalWarehouseStock - $scannedQty, 2);
        $brandNameUpper = strtoupper(trim((string) ($session->brand?->brand_name ?? '')));
        $isSidcoBrand = in_array($brandNameUpper, ['CASINO DHOTI SET', 'CASINO WHITE']);
        $displayWarehouse = $isSidcoBrand ? 'SIDCO KAPPALUR' : ($session->warehouse?->warehouse_name ?? 'KVL UNIT');
        $displayAllWarehouses = $isSidcoBrand ? 'SIDCO KAPPALUR' : ($session->warehouse?->warehouse_name ?? 'KVL');
        $netRevenueImpact = $excessVal - $shortageVal;
        $auditorName = $session->completer?->name ?? ($session->starter?->name ?? 'Admin');

        if (!function_exists('stIconPath')) {
            function stIconPath($name) {
                $base = preg_replace('/\.(svg|png)$/i', '', $name);
                $png = public_path('assets/images/stock_taking/' . $base . '.png');
                if (file_exists($png)) {
                    return 'data:image/png;base64,' . base64_encode(file_get_contents($png));
                }
                $svg = public_path('assets/images/stock_taking/' . $base . '.svg');
                if (file_exists($svg)) {
                    return 'data:image/svg+xml;base64,' . base64_encode(file_get_contents($svg));
                }
                $raw = public_path('assets/images/stock_taking/' . $name);
                if (file_exists($raw)) {
                    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                    $mime = ($ext === 'png') ? 'image/png' : (($ext === 'svg') ? 'image/svg+xml' : 'image/jpeg');
                    return 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($raw));
                }
                return '';
            }
        }
    @endphp

    <!-- Header Section -->
    <table style="width: 100%; border-bottom: 2px solid #002d72; margin-top: 0; margin-bottom: 12px; padding-top: 0; padding-bottom: 6px;">
        <tr>
            <td style="width: 28%; vertical-align: middle;">
                <div style="font-size: 19px; font-weight: 800; color: #002d72; letter-spacing: -0.3px; line-height: 1.1;">{{ $setting->name ?? 'NACHIAS' }}</div>
                <div style="font-size: 12.5px; font-weight: 700; color: #002d72; letter-spacing: 0.3px; margin-top: 1px;">FASHION PVT. LTD.</div>
                <div style="font-size: 8.5px; font-weight: 700; color: #457bac; letter-spacing: 0.8px; margin-top: 2px;">QUALITY | INTEGRITY | GROWTH</div>
            </td>
            <td style="width: 48%; vertical-align: middle; text-align: center;">
                <div style="font-size: 16px; font-weight: 800; color: #002d72; text-transform: uppercase; letter-spacing: 0.3px; line-height: 1.15;">STOCK AUDIT & RECONCILIATION<br>SUMMARY REPORT</div>
                <div style="font-size: 9.5px; font-weight: 600; color: #002d72; letter-spacing: 0.4px; margin-top: 3px;">Accurate Stock | Transparent Process | Stronger Business</div>
            </td>
            <td style="width: 24%; vertical-align: middle; text-align: right;">
                <div style="font-size: 20px; font-weight: 800; color: #002d72; letter-spacing: -0.3px; line-height: 1.1;">CASINO<sup style="font-size: 9px;">&reg;</sup></div>
                <div style="font-size: 11.5px; font-weight: 700; color: #002d72; letter-spacing: 0.5px; margin-top: 1px;">no compromise</div>
            </td>
        </tr>
    </table>

    <!-- Metadata Grid (4 Columns) -->
    <table style="width: 100%; background-color: #f1f8fe; border: 1.5px solid #c8dced; border-radius: 4px; margin-bottom: 11px; border-collapse: collapse;">
        <tr>
            <td style="padding: 5.5px 6px; border: 1px solid #dbeafe; width: 25%; vertical-align: middle;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 22px; vertical-align: middle; text-align: center; padding-right: 5px;">
                            <img src="{{ stIconPath('brand.png') }}" width="18" height="18" style="display: block; margin: auto;" />
                        </td>
                        <td style="vertical-align: middle;">
                            <span style="font-size: 8.5px; color: #64748b; font-weight: 600;">Brand Name:</span><br>
                            <strong style="font-size: 10.5px; color: #0f172a;">{{ $session->brand?->brand_name ?? 'CASINO BRAVO CORE' }}</strong>
                        </td>
                    </tr>
                </table>
            </td>
            <td style="padding: 5.5px 6px; border: 1px solid #dbeafe; width: 25%; vertical-align: middle;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 22px; vertical-align: middle; text-align: center; padding-right: 5px;">
                            <img src="{{ stIconPath('warehouse.png') }}" width="18" height="18" style="display: block; margin: auto;" />
                        </td>
                        <td style="vertical-align: middle;">
                            <span style="font-size: 8.5px; color: #64748b; font-weight: 600;">Warehouse:</span><br>
                            <strong style="font-size: 10.5px; color: #0f172a;">{{ $displayWarehouse }}</strong>
                        </td>
                    </tr>
                </table>
            </td>
            <td style="padding: 5.5px 6px; border: 1px solid #dbeafe; width: 25%; vertical-align: middle;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 22px; vertical-align: middle; text-align: center; padding-right: 5px;">
                            <img src="{{ stIconPath('all_warehouses.png') }}" width="18" height="18" style="display: block; margin: auto;" />
                        </td>
                        <td style="vertical-align: middle;">
                            <span style="font-size: 8.5px; color: #64748b; font-weight: 600;">All Warehouses:</span><br>
                            <strong style="font-size: 10.5px; color: #0f172a;">{{ $displayAllWarehouses }}</strong>
                        </td>
                    </tr>
                </table>
            </td>
            <td style="padding: 5.5px 6px; border: 1px solid #dbeafe; width: 25%; vertical-align: middle;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 22px; vertical-align: middle; text-align: center; padding-right: 5px;">
                            <img src="{{ stIconPath('location.png') }}" width="18" height="18" style="display: block; margin: auto;" />
                        </td>
                        <td style="vertical-align: middle;">
                            @php
                                $rackParts = array_values(array_filter(array_map('trim', explode('/', (string) $rackLocations))));
                                $firstRack = $rackParts[0] ?? (string) $rackLocations;
                                $displayRack = count($rackParts) > 1
                                    ? \Illuminate\Support\Str::limit($firstRack, 18, '...') . ' ...'
                                    : \Illuminate\Support\Str::limit($firstRack, 22, '...');
                            @endphp
                            <span style="font-size: 8.5px; color: #64748b; font-weight: 600;">Rack / Location:</span><br>
                            <strong style="font-size: 10.5px; color: #0f172a; white-space: nowrap;">{{ $displayRack }}</strong><br>
                            <a href="{{ url('fg_stock_taking?session_id=' . $session->id) }}" target="_blank" style="font-size: 7.5px; color: #0284c7; text-decoration: underline;">(See rack details)</a>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
        <tr>
            <td style="padding: 5.5px 6px; border: 1px solid #dbeafe; vertical-align: middle;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 22px; vertical-align: middle; text-align: center; padding-right: 5px;">
                            <img src="{{ stIconPath('store_section.png') }}" width="18" height="18" style="display: block; margin: auto;" />
                        </td>
                        <td style="vertical-align: middle;">
                            <span style="font-size: 8.5px; color: #64748b; font-weight: 600;">Store / Section:</span><br>
                            <strong style="font-size: 10.5px; color: #0f172a;">{{ $session->storeType?->store_type_name ?? 'FINISHED GOODS' }}</strong>
                        </td>
                    </tr>
                </table>
            </td>
            <td style="padding: 5.5px 6px; border: 1px solid #dbeafe; vertical-align: middle;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 22px; vertical-align: middle; text-align: center; padding-right: 5px;">
                            <img src="{{ stIconPath('count_date.png') }}" width="18" height="18" style="display: block; margin: auto;" />
                        </td>
                        <td style="vertical-align: middle;">
                            <span style="font-size: 8.5px; color: #64748b; font-weight: 600;">Count Date:</span><br>
                            <strong style="font-size: 10.5px; color: #0f172a;">{{ $session->started_at ? $session->started_at->format('d-m-Y h:i A') : '-' }}</strong>
                        </td>
                    </tr>
                </table>
            </td>
            <td style="padding: 5.5px 6px; border: 1px solid #dbeafe; vertical-align: middle;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 22px; vertical-align: middle; text-align: center; padding-right: 5px;">
                            <img src="{{ stIconPath('counted_by.png') }}" width="18" height="18" style="display: block; margin: auto;" />
                        </td>
                        <td style="vertical-align: middle;">
                            <span style="font-size: 8.5px; color: #64748b; font-weight: 600;">Counted By:</span><br>
                            <strong style="font-size: 10.5px; color: #0f172a;">{{ $auditorName }}</strong>
                        </td>
                    </tr>
                </table>
            </td>
            <td style="padding: 5.5px 6px; border: 1px solid #bbf7d0; vertical-align: middle; background-color: #f0fdf4;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 32px; vertical-align: middle; text-align: center; padding-right: 6px;">
                            <img src="{{ stIconPath('status_checked.png') }}" width="26" height="26" style="display: block; margin: auto;" />
                        </td>
                        <td style="vertical-align: middle;">
                            <div style="font-size: 8.5px; color: #15803d; font-weight: 700; line-height: 1.1;">Status:</div>
                            <div style="font-size: 14px; font-weight: 800; color: #15803d; line-height: 1.15; margin: 1px 0;">{{ $session->status === 'Completed' ? 'Finalized' : 'In Progress' }}</div>
                            <div style="font-size: 8.5px; color: #166534; font-weight: 500; line-height: 1.1;">(Stock Updated)</div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
        <tr>
            <td style="padding: 5.5px 6px; border: 1px solid #dbeafe; vertical-align: middle; width: 25%;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 22px; vertical-align: middle; text-align: center; padding-right: 5px;">
                            <img src="{{ stIconPath('finalized_date.png') }}" width="18" height="18" style="display: block; margin: auto;" />
                        </td>
                        <td style="vertical-align: middle;">
                            <span style="font-size: 8.5px; color: #64748b; font-weight: 600;">Finalized Date:</span><br>
                            <strong style="font-size: 10.5px; color: #0f172a;">{{ $session->completed_at ? $session->completed_at->format('d-m-Y h:i A') : ($session->updated_at ? $session->updated_at->format('d-m-Y h:i A') : '-') }}</strong>
                        </td>
                    </tr>
                </table>
            </td>
            <td style="padding: 5.5px 6px; border: 1px solid #dbeafe; vertical-align: middle; width: 25%;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 22px; vertical-align: middle; text-align: center; padding-right: 5px;">
                            <img src="{{ stIconPath('finalized_by.png') }}" width="18" height="18" style="display: block; margin: auto;" />
                        </td>
                        <td style="vertical-align: middle;">
                            <span style="font-size: 8.5px; color: #64748b; font-weight: 600;">Finalized By:</span><br>
                            <strong style="font-size: 10.5px; color: #0f172a;">{{ $session->completer?->name ?? $auditorName }}</strong>
                        </td>
                    </tr>
                </table>
            </td>
            <td style="padding: 5.5px 6px; border: 1px solid #dbeafe; vertical-align: middle; width: 25%;">&nbsp;</td>
            <td style="padding: 5.5px 6px; border: 1px solid #dbeafe; vertical-align: middle; width: 25%;">&nbsp;</td>
        </tr>
    </table>

    <!-- Main Summary Table Header Bar -->
    <table style="width: 100%; border-collapse: collapse; margin-bottom: 0px;">
        <tr>
            <td style="background-color: #002d72; color: #ffffff; padding: 6.5px 10px; font-size: 12px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.3px;">
                <img src="{{ stIconPath('table_header.png') }}" width="15" height="15" style="vertical-align: middle; margin-right: 6px;" />
                STOCK VERIFICATION SUMMARY & FINAL ADJUSTMENTS
            </td>
        </tr>
    </table>

    <!-- Main Summary Table -->
    <table style="width: 100%; border-collapse: collapse; margin-bottom: 12px; border: 1px solid #b8d0e5;">
        <thead>
            <tr style="background-color: #03234d; color: #ffffff;">
                <th style="width: 4%; font-size: 9.5px; padding: 6px 2px; text-align: center; border-right: 1px solid rgba(255,255,255,0.2);">S.No</th>
                <th style="width: 31%; font-size: 9.5px; padding: 6px 6px; text-align: left; border-right: 1px solid rgba(255,255,255,0.2);">PARTICULARS / DETAILS</th>
                <th style="width: 14%; font-size: 9.5px; padding: 6px 4px; text-align: center; border-right: 1px solid rgba(255,255,255,0.2);">TOTAL ITEMS (SKU)</th>
                <th style="width: 14%; font-size: 9.5px; padding: 6px 4px; text-align: center; border-right: 1px solid rgba(255,255,255,0.2);">QUANTITY (PCS)</th>
                <th style="width: 16%; font-size: 9.5px; padding: 6px 6px; text-align: right; border-right: 1px solid rgba(255,255,255,0.2);">VALUE (RS.)</th>
                <th style="width: 21%; font-size: 9.5px; padding: 6px 6px; text-align: center;">ACTION / REMARKS<br><span style="font-size: 8px; font-weight: normal;">(With Layman Explanation)</span></th>
            </tr>
        </thead>
        <tbody>
            <tr style="background-color: #ffffff;">
                <td style="text-align: center; font-weight: 700; font-size: 10px; padding: 7.5px 2px; border: 1px solid #d1e1ee;">1.</td>
                <td style="padding: 7.5px 6px; border: 1px solid #d1e1ee;">
                    <strong style="font-size: 10.5px; color: #0f172a;">System Stock (Before Count)</strong><br>
                    <span style="font-size: 8px; color: #64748b;">(Stock as per system/ERP)</span>
                </td>
                <td style="text-align: center; font-weight: 700; font-size: 10.5px; padding: 7.5px 4px; border: 1px solid #d1e1ee;">{{ number_format($totalSkus) }} SKUs</td>
                <td style="text-align: center; font-weight: 700; font-size: 10.5px; padding: 7.5px 4px; border: 1px solid #d1e1ee;">{{ number_format($initialSysQty, 0) }} pcs</td>
                <td style="text-align: right; font-weight: 700; font-size: 10.5px; padding: 7.5px 6px; border: 1px solid #d1e1ee;">Rs. {{ number_format($initialSysVal, 2) }}</td>
                <td style="font-size: 8.5px; color: #475569; padding: 7.5px 6px; border: 1px solid #d1e1ee; line-height: 1.25;">Initial stock in computer (as per last transaction).</td>
            </tr>
            <tr style="background-color: #eef6ff; color: #1d4ed8;">
                <td style="text-align: center; font-weight: 700; font-size: 10px; padding: 7.5px 2px; border: 1px solid #d1e1ee;">2.</td>
                <td style="padding: 7.5px 6px; border: 1px solid #d1e1ee;">
                    @if(!empty($isOpenStockAsScanned))
                        <strong style="font-size: 10.5px; color: #1d4ed8;">Open Stock (Used as Physical Count)</strong><br>
                        <span style="font-size: 8px; color: #64748b;">(Entered via Open Stock; not added to System Stock)</span>
                    @else
                        <strong style="font-size: 10.5px; color: #1d4ed8;">(+) Open Stock Added</strong><br>
                        <span style="font-size: 8px; color: #64748b;">(Not in system but found physically)</span>
                    @endif
                </td>
                <td style="text-align: center; font-weight: 700; font-size: 10.5px; padding: 7.5px 4px; border: 1px solid #d1e1ee;">{{ number_format($openSkus) }} SKUs</td>
                <td style="text-align: center; font-weight: 700; font-size: 10.5px; padding: 7.5px 4px; border: 1px solid #d1e1ee;">{{ !empty($isOpenStockAsScanned) ? '' : '+ ' }}{{ number_format($openQty, 0) }} pcs</td>
                <td style="text-align: right; font-weight: 700; font-size: 10.5px; padding: 7.5px 6px; border: 1px solid #d1e1ee;">{{ !empty($isOpenStockAsScanned) ? '' : '+ ' }}Rs. {{ number_format($openVal, 2) }}</td>
                <td style="font-size: 8.5px; color: #1e3a8a; padding: 7.5px 6px; border: 1px solid #d1e1ee; line-height: 1.25;">
                    @if(!empty($isOpenStockAsScanned))
                        {{ $pureScannedQty > 0.0001 ? 'Entered via Open Stock (without barcode scan); included in Physical Scanned Stock below.' : 'No barcode scans; full physical count entered via Open Stock and compared against System Stock.' }}
                    @else
                        Found during stock taking (physical stock not updated in system). Potential inward issue.
                    @endif
                </td>
            </tr>
            <tr style="background-color: #fafbff;">
                <td style="text-align: center; font-weight: 700; font-size: 10px; padding: 7.5px 2px; border: 1px solid #d1e1ee;">3.</td>
                <td style="padding: 7.5px 6px; border: 1px solid #d1e1ee;">
                    <strong style="font-size: 10.5px; color: #0f172a;">(=) Total Expected Stock</strong><br>
                    @if(abs($movementQty) > 0.0001)
                        <span style="font-size: 8px; color: #64748b;">(System {{ number_format($initialSysQty, 0) }} {{ $movementQty > 0 ? '+' : '-' }} {{ number_format(abs($movementQty), 0) }} pcs movement during audit)</span>
                    @elseif(!empty($isOpenStockAsScanned))
                        <span style="font-size: 8px; color: #64748b;">(System stock before count)</span>
                    @else
                        <span style="font-size: 8px; color: #64748b;">(System stock + Open stock)</span>
                    @endif
                </td>
                <td style="text-align: center; font-weight: 700; font-size: 10.5px; padding: 7.5px 4px; border: 1px solid #d1e1ee;">{{ number_format($totalSkus) }} SKUs</td>
                <td style="text-align: center; font-weight: 700; font-size: 10.5px; padding: 7.5px 4px; border: 1px solid #d1e1ee;">{{ number_format($targetSysQty, 0) }} pcs</td>
                <td style="text-align: right; font-weight: 700; font-size: 10.5px; padding: 7.5px 6px; border: 1px solid #d1e1ee;">Rs. {{ number_format($targetSysVal, 2) }}</td>
                <td style="font-size: 8.5px; color: #475569; padding: 7.5px 6px; border: 1px solid #d1e1ee; line-height: 1.25;">{{ !empty($isOpenStockAsScanned) ? 'System stock before count (excluding Open Stock).' : 'Theoretical stock as per system + open stock.' }}</td>
            </tr>
            <tr style="background-color: #f0fdf4; color: #15803d;">
                <td style="text-align: center; font-weight: 700; font-size: 10px; padding: 7.5px 2px; border: 1px solid #d1e1ee;">4.</td>
                <td style="padding: 7.5px 6px; border: 1px solid #d1e1ee;">
                    <strong style="font-size: 10.5px; color: #15803d;">Physical Scanned Stock</strong><br>
                    <span style="font-size: 8px; color: #64748b;">(Actual stock counted on racks)</span>
                </td>
                <td style="text-align: center; font-weight: 700; font-size: 10.5px; padding: 7.5px 4px; border: 1px solid #d1e1ee;">{{ number_format($touchedSkus) }} SKUs</td>
                <td style="text-align: center; font-weight: 700; font-size: 10.5px; padding: 7.5px 4px; border: 1px solid #d1e1ee;">
                    {{ number_format($scannedQty, 0) }} pcs
                    @if(!empty($isOpenStockAsScanned) && $openQty > 0.0001 && $pureScannedQty > 0.0001)
                        <br><span style="font-size: 9px; font-weight: 600; color: #166534;">({{ number_format($pureScannedQty, 0) }} Scanned + {{ number_format($openQty, 0) }} Open)</span>
                    @endif
                </td>
                <td style="text-align: right; font-weight: 700; font-size: 10.5px; padding: 7.5px 6px; border: 1px solid #d1e1ee;">Rs. {{ number_format($scannedVal, 2) }}</td>
                <td style="font-size: 8.5px; color: #166534; padding: 7.5px 6px; border: 1px solid #d1e1ee; line-height: 1.25;">Items physically scanned and verified on racks.</td>
            </tr>
            <tr style="background-color: #fef2f2; color: #b91c1c;">
                <td style="text-align: center; font-weight: 700; font-size: 10px; padding: 7.5px 2px; border: 1px solid #d1e1ee;">5.</td>
                <td style="padding: 7.5px 6px; border: 1px solid #d1e1ee;">
                    <strong style="font-size: 10.5px; color: #dc2626;">(-) Shortage (Missing / Lost Items)</strong><br>
                    <span style="font-size: 8px; color: #64748b;">(Not found during count)</span>
                </td>
                <td style="text-align: center; font-weight: 700; font-size: 10.5px; padding: 7.5px 4px; border: 1px solid #d1e1ee; color: #dc2626;">{{ number_format($shortageSkus) }} SKUs</td>
                <td style="text-align: center; font-weight: 700; font-size: 10.5px; padding: 7.5px 4px; border: 1px solid #d1e1ee; color: #dc2626;">- {{ number_format($shortageQty, 0) }} pcs</td>
                <td style="text-align: right; font-weight: 700; font-size: 10.5px; padding: 7.5px 6px; border: 1px solid #d1e1ee; color: #dc2626;">- Rs. {{ number_format($shortageVal, 2) }}</td>
                <td style="font-size: 8.5px; color: #991b1b; padding: 7.5px 6px; border: 1px solid #d1e1ee; line-height: 1.25;">Items not found in physical count. May be misplaced / missing.</td>
            </tr>
            <tr style="background-color: #fffbeb; color: #b45309;">
                <td style="text-align: center; font-weight: 700; font-size: 10px; padding: 7.5px 2px; border: 1px solid #d1e1ee;">6.</td>
                <td style="padding: 7.5px 6px; border: 1px solid #d1e1ee;">
                    <strong style="font-size: 10.5px; color: #d97706;">(+) Excess (Extra Found Items)</strong><br>
                    <span style="font-size: 8px; color: #64748b;">(Found more than system)</span>
                </td>
                <td style="text-align: center; font-weight: 700; font-size: 10.5px; padding: 7.5px 4px; border: 1px solid #d1e1ee; color: #d97706;">{{ number_format($excessSkus) }} SKUs</td>
                <td style="text-align: center; font-weight: 700; font-size: 10.5px; padding: 7.5px 4px; border: 1px solid #d1e1ee; color: #d97706;">+ {{ number_format($excessQty, 0) }} pcs</td>
                <td style="text-align: right; font-weight: 700; font-size: 10.5px; padding: 7.5px 6px; border: 1px solid #d1e1ee; color: #d97706;">+ Rs. {{ number_format($excessVal, 2) }}</td>
                <td style="font-size: 8.5px; color: #92400e; padding: 7.5px 6px; border: 1px solid #d1e1ee; line-height: 1.25;">Extra items found during count. To be added in system.</td>
            </tr>
            <tr style="background-color: #dcfce7; color: #166534;">
                <td style="text-align: center; font-weight: 800; font-size: 10px; padding: 7.5px 2px; border: 1px solid #d1e1ee;">7.</td>
                <td style="padding: 7.5px 6px; border: 1px solid #d1e1ee;">
                    <strong style="font-size: 10.5px; color: #166534;">(=) Final Stock / Store Stock</strong><br>
                    <span style="font-size: 8px; color: #15803d;">(After adjustments)</span>
                </td>
                <td style="text-align: center; font-weight: 800; font-size: 10.5px; padding: 7.5px 4px; border: 1px solid #d1e1ee;">{{ number_format($finalStockSkus) }} SKUs</td>
                <td style="text-align: center; font-weight: 800; font-size: 10.5px; padding: 7.5px 4px; border: 1px solid #d1e1ee;">{{ number_format($finalStockQty, 0) }} pcs</td>
                <td style="text-align: right; font-weight: 800; font-size: 10.5px; padding: 7.5px 6px; border: 1px solid #d1e1ee;">Rs. {{ number_format($finalStockVal, 2) }}</td>
                <td style="font-size: 8.5px; font-weight: 700; color: #14532d; padding: 7.5px 6px; border: 1px solid #d1e1ee; line-height: 1.25;">Final stock in system after adjustments.</td>
            </tr>
        </tbody>
    </table>

    <!-- 7 Metrics KPI Cards Strip (Left Icon & Right Text as per Reference) -->
    <table style="width: 100%; border-collapse: separate; border-spacing: 3px 0; margin-bottom: 12px;">
        <tr>
            <!-- 1. Expected Stock -->
            <td style="width: 14.285%; background-color: #f7fbfe; border: 1.5px solid #ced6db; border-radius: 6px; padding: 9px 3px; vertical-align: middle;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 19px; vertical-align: middle; text-align: center; padding-right: 3px;">
                            <img src="{{ stIconPath('kpi_expected.png') }}" width="18" height="18" style="display: block; margin: auto;" />
                        </td>
                        <td style="vertical-align: middle; text-align: left;">
                            <div style="font-size: 7px; font-weight: 800; color: #002d72; text-transform: uppercase; line-height: 1.1;">EXPECTED STOCK</div>
                            <div style="font-size: 14.5px; font-weight: 800; color: #002d72; line-height: 1.1; margin: 2px 0;">{{ number_format($targetSysQty, 0) }}</div>
                            <div style="font-size: 6.8px; color: #64748b; font-weight: 500; line-height: 1.1;">(Total SKUs: {{ $totalSkus }})</div>
                        </td>
                    </tr>
                </table>
            </td>

            <!-- 2. Total Scanned -->
            <td style="width: 14.285%; background-color: #f7fbfe; border: 1.5px solid #ced6db; border-radius: 6px; padding: 9px 3px; vertical-align: middle;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 19px; vertical-align: middle; text-align: center; padding-right: 3px;">
                            <img src="{{ stIconPath('kpi_scanned.png') }}" width="18" height="18" style="display: block; margin: auto;" />
                        </td>
                        <td style="vertical-align: middle; text-align: left;">
                            <div style="font-size: 7px; font-weight: 800; color: #002d72; text-transform: uppercase; line-height: 1.1;">TOTAL SCANNED</div>
                            <div style="font-size: 14.5px; font-weight: 800; color: #0284c7; line-height: 1.1; margin: 2px 0;">{{ number_format($scannedQty, 0) }}</div>
                            <div style="font-size: 6.8px; color: #64748b; font-weight: 500; line-height: 1.1;">@if(!empty($isOpenStockAsScanned) && $pureScannedQty > 0.0001)({{ number_format($pureScannedQty, 0) }} + {{ number_format($openQty, 0) }} Open)@elseif(!empty($isOpenStockAsScanned))({{ $touchedSkus }} SKUs | Open Stock)@else(Total SKUs: {{ $touchedSkus }})@endif</div>
                        </td>
                    </tr>
                </table>
            </td>

            <!-- 3. Difference of Stock -->
            <td style="width: 14.285%; background-color: #f7fbfe; border: 1.5px solid #ced6db; border-radius: 6px; padding: 9px 3px; vertical-align: middle;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 19px; vertical-align: middle; text-align: center; padding-right: 3px;">
                            <img src="{{ stIconPath($stockDifference < 0 ? 'kpi_excess.png' : 'kpi_shortage.png') }}" width="18" height="18" style="display: block; margin: auto;" />
                        </td>
                        <td style="vertical-align: middle; text-align: left;">
                            <div style="font-size: 7px; font-weight: 800; color: #002d72; text-transform: uppercase; line-height: 1.1;">DIFFERENCE OF STOCK</div>
                            <div style="font-size: 14.5px; font-weight: 800; color: {{ $stockDifference > 0 ? '#dc2626' : ($stockDifference < 0 ? '#d97706' : '#16a34a') }}; line-height: 1.1; margin: 2px 0;">{{ number_format(abs($stockDifference), 0) }}</div>
                            <div style="font-size: 6.8px; color: #64748b; font-weight: 500; line-height: 1.1;">({{ $stockDifference > 0 ? 'Shortage' : ($stockDifference < 0 ? 'Excess' : 'Matched') }})</div>
                        </td>
                    </tr>
                </table>
            </td>

            <!-- 4. Matched Items -->
            <td style="width: 14.285%; background-color: #f7fbfe; border: 1.5px solid #ced6db; border-radius: 6px; padding: 9px 3px; vertical-align: middle;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 19px; vertical-align: middle; text-align: center; padding-right: 3px;">
                            <img src="{{ stIconPath('kpi_matched.png') }}" width="18" height="18" style="display: block; margin: auto;" />
                        </td>
                        <td style="vertical-align: middle; text-align: left;">
                            <div style="font-size: 7px; font-weight: 800; color: #002d72; text-transform: uppercase; line-height: 1.1;">MATCHED ITEMS</div>
                            <div style="font-size: 14.5px; font-weight: 800; color: #16a34a; line-height: 1.1; margin: 2px 0;">{{ number_format($matchedSkus) }}</div>
                            <div style="font-size: 6.8px; color: #64748b; font-weight: 500; line-height: 1.1;">(100% Match)</div>
                        </td>
                    </tr>
                </table>
            </td>

            <!-- 5. Shortage (Pcs) -->
            <td style="width: 14.285%; background-color: #f7fbfe; border: 1.5px solid #ced6db; border-radius: 6px; padding: 9px 3px; vertical-align: middle;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 19px; vertical-align: middle; text-align: center; padding-right: 3px;">
                            <img src="{{ stIconPath('kpi_shortage.png') }}" width="18" height="18" style="display: block; margin: auto;" />
                        </td>
                        <td style="vertical-align: middle; text-align: left;">
                            <div style="font-size: 7px; font-weight: 800; color: #002d72; text-transform: uppercase; line-height: 1.1;">SHORTAGE (PCS)</div>
                            <div style="font-size: 14.5px; font-weight: 800; color: #dc2626; line-height: 1.1; margin: 2px 0;">{{ number_format($shortageQty, 0) }}</div>
                            <div style="font-size: 6.8px; color: #64748b; font-weight: 500; line-height: 1.1;">({{ $shortageSkus }} SKUs)</div>
                        </td>
                    </tr>
                </table>
            </td>

            <!-- 6. Excess (Pcs) -->
            <td style="width: 14.285%; background-color: #f7fbfe; border: 1.5px solid #ced6db; border-radius: 6px; padding: 9px 3px; vertical-align: middle;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 19px; vertical-align: middle; text-align: center; padding-right: 3px;">
                            <img src="{{ stIconPath('kpi_excess.png') }}" width="18" height="18" style="display: block; margin: auto;" />
                        </td>
                        <td style="vertical-align: middle; text-align: left;">
                            <div style="font-size: 7px; font-weight: 800; color: #002d72; text-transform: uppercase; line-height: 1.1;">EXCESS (PCS)</div>
                            <div style="font-size: 14.5px; font-weight: 800; color: #d97706; line-height: 1.1; margin: 2px 0;">{{ number_format($excessQty, 0) }}</div>
                            <div style="font-size: 6.8px; color: #64748b; font-weight: 500; line-height: 1.1;">({{ $excessSkus }} SKUs)</div>
                        </td>
                    </tr>
                </table>
            </td>

            <!-- 7. Count Accuracy -->
            <td style="width: 14.285%; background-color: #f7fbfe; border: 1.5px solid #ced6db; border-radius: 6px; padding: 9px 3px; vertical-align: middle;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 19px; vertical-align: middle; text-align: center; padding-right: 3px;">
                            <img src="{{ stIconPath('kpi_accuracy.png') }}" width="18" height="18" style="display: block; margin: auto;" />
                        </td>
                        <td style="vertical-align: middle; text-align: left;">
                            <div style="font-size: 7px; font-weight: 800; color: #002d72; text-transform: uppercase; line-height: 1.1;">COUNT ACCURACY</div>
                            <div style="font-size: 14.5px; font-weight: 800; color: #002d72; line-height: 1.1; margin: 2px 0;">{{ number_format($countAccuracy, 1) }}%</div>
                            <div style="font-size: 6.8px; color: #64748b; font-weight: 500; line-height: 1.1;">({{ number_format($finalStockQty, 0) }} / {{ number_format($targetSysQty, 0) }})</div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <!-- Two Bottom Side-by-Side Cards (49.5% + 1% + 49.5%) -->
    <table style="width: 100%; border-collapse: collapse; margin-bottom: 12px;">
        <tr>
            <!-- Left: Scanned vs Actual Total Stock -->
            <td style="width: 49.5%; vertical-align: top; background-color: #ffffff;">
                <div style="background-color: #002d72; color: #ffffff; padding: 6.5px 10px; font-size: 12px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.3px;">
                    <img src="{{ stIconPath('scanned_vs_actual.png') }}" width="14" height="14" style="vertical-align: middle; margin-right: 6px;" />
                    SCANNED VS ACTUAL TOTAL STOCK
                </div>
                <table style="width: 100%; font-size: 9.5px; border-collapse: collapse; border: 1.5px solid #cedfef;">
                    <tr>
                        <td style="width: 60%; vertical-align: middle; padding: 8.5px 10px; border-right: 1px solid #d8e3ed; background-color: #f8fafc;">
                            <strong style="color: #0f172a; font-size: 10.5px;">Total Stock in Warehouse</strong><br>
                            <span style="font-size: 8px; color: #64748b;">(as per system)</span>
                        </td>
                        <td style="width: 40%; text-align: right; padding: 8.5px 10px; vertical-align: middle; font-size: 14.5px; font-weight: 800; color: #0284c7;">
                            {{ number_format($totalWarehouseStock, 0) }} pcs
                        </td>
                    </tr>
                    <tr>
                        <td style="border-top: 1px dashed #cbd5e1; vertical-align: middle; padding: 8.5px 10px; border-right: 1px solid #d8e3ed; background-color: #f8fafc;">
                            <strong style="color: #0f172a; font-size: 10.5px;">Stock Tallied in this Audit</strong><br>
                            <span style="font-size: 8px; color: #64748b;">(Scanned & Verified)</span>
                        </td>
                        <td style="border-top: 1px dashed #cbd5e1; text-align: right; vertical-align: middle; font-size: 14.5px; font-weight: 800; color: #16a34a; padding: 8.5px 10px;">
                            {{ number_format($scannedQty, 0) }} pcs
                        </td>
                    </tr>
                    <tr>
                        <td style="border-top: 1px dashed #cbd5e1; vertical-align: middle; padding: 8.5px 10px; border-right: 1px solid #d8e3ed; background-color: #f8fafc;">
                            <strong style="color: #0f172a; font-size: 10.5px;">Stock Difference</strong><br>
                            <span style="font-size: 8px; color: #64748b;">({{ $whStockDifference >= 0 ? 'Warehouse - Tallied' : 'Excess Tallied' }})</span>
                        </td>
                        <td style="border-top: 1px dashed #cbd5e1; text-align: right; vertical-align: middle; font-size: 14.5px; font-weight: 800; color: {{ $whStockDifference > 0 ? '#dc2626' : '#16a34a' }}; padding: 8.5px 10px;">
                            {{ number_format(abs($whStockDifference), 0) }} pcs
                        </td>
                    </tr>
                    <tr>
                        <td style="border-top: 1px dashed #cbd5e1; vertical-align: middle; padding: 8.5px 10px; border-right: 1px solid #d8e3ed; background-color: #f8fafc;">
                            <strong style="color: #0f172a; font-size: 10.5px;">% of Total Stock Tallied</strong><br>
                            <span style="font-size: 8px; color: #64748b;">Coverage of warehouse stock</span>
                        </td>
                        <td style="border-top: 1px dashed #cbd5e1; text-align: right; vertical-align: middle; padding: 8.5px 10px;">
                            <span style="font-size: 17px; font-weight: 800; color: #0d9488;">
                                {{ number_format($pctTotalTallied, 1) }}%
                            </span>
                        </td>
                    </tr>
                </table>
            </td>

            <td style="width: 1%;"></td>

            <!-- Right: Financial Impact -->
            <td style="width: 49.5%; vertical-align: top; background-color: #ffffff;">
                <div style="background-color: #002d72; color: #ffffff; padding: 6.5px 10px; font-size: 12px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.3px;">
                    <img src="{{ stIconPath('financial_impact.png') }}" width="14" height="14" style="vertical-align: middle; margin-right: 6px;" />
                    FINANCIAL IMPACT
                </div>
                <table style="width: 100%; font-size: 9.5px; border-collapse: collapse; border: 1.5px solid #cedfef;">
                    <tr>
                        <td style="padding: 12.5px 10px; color: #37383c; font-size: 10.5px; border-right: 1px solid #d8e3ed;">Value of Shortage (Loss)</td>
                        <td style="padding: 12.5px 10px; text-align: right; font-weight: 800; color: #dc2626; font-size: 13.5px;">Rs. {{ number_format($shortageVal, 2) }}</td>
                    </tr>
                    <tr>
                        <td style="padding: 12.5px 10px; color: #37383c; font-size: 10.5px; border-top: 1px dashed #cbd5e1; border-right: 1px solid #d8e3ed;">Value of Excess (Extra)</td>
                        <td style="padding: 12.5px 10px; text-align: right; font-weight: 800; color: #16a34a; font-size: 13.5px; border-top: 1px dashed #cbd5e1;">+ Rs. {{ number_format($excessVal, 2) }}</td>
                    </tr>
                    <tr style="background-color: #f1f8fe;">
                        <td style="padding: 12.5px 10px; color: #002d72; border-right: 1px solid #d8e3ed; font-size: 10.5px; border-top: 1px dashed #cbd5e1;"><strong>Net Revenue Impact</strong></td>
                        <td style="padding: 12.5px 10px; text-align: right; font-weight: 900; font-size: 13.5px; border-top: 1px dashed #cbd5e1; color: {{ $netRevenueImpact >= 0 ? '#16a34a' : '#dc2626' }};">
                            {{ $netRevenueImpact >= 0 ? '+ ' : '- ' }}Rs. {{ number_format(abs($netRevenueImpact), 2) }}
                        </td>
                    </tr>
                    <tr>
                        <td colspan="2" style="padding: 5px 8px; border-top: 1px solid #e2e8f0;">
                            <div style="background-color: {{ $netRevenueImpact >= 0 ? '#ecfdf5' : '#fef2f2' }}; border: 1px solid {{ $netRevenueImpact >= 0 ? '#a7f3d0' : '#fecaca' }}; padding: 4px 7px; border-radius: 4px;">
                                @if($netRevenueImpact >= 0)
                                    <table style="width: 100%; border-collapse: collapse;">
                                        <tr>
                                            <td style="width: 18px; vertical-align: middle;">
                                                <img src="{{ stIconPath('no_revenue_loss.png') }}" width="15" height="15" style="display: block;" />
                                            </td>
                                            <td style="vertical-align: middle; padding-left: 4px;">
                                                <strong style="color: #166534; font-size: 9.5px; text-transform: uppercase;">NO REVENUE LOSS</strong><br>
                                                <span style="font-size: 8px; color: #14532d;">The excess items fully offset the shortage.</span>
                                            </td>
                                        </tr>
                                    </table>
                                @else
                                    <table style="width: 100%; border-collapse: collapse;">
                                        <tr>
                                            <td style="width: 18px; vertical-align: middle;">
                                                <img src="{{ stIconPath('kpi_shortage.png') }}" width="15" height="15" style="display: block;" />
                                            </td>
                                            <td style="vertical-align: middle; padding-left: 4px;">
                                                <strong style="color: #dc2626; font-size: 9.5px; text-transform: uppercase;">NET REVENUE DISCREPANCY</strong><br>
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
    <table style="width: 100%; border: 1.5px solid #cedfef; border-collapse: collapse; margin-bottom: 10px;">
        <tr>
            <td style="background-color: #002d72; color: #ffffff; padding: 6.5px 10px; font-size: 12px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.3px;">
                <img src="{{ stIconPath('formula.png') }}" width="14" height="14" style="vertical-align: middle; margin-right: 6px;" />
                FORMULA (For Reference)
            </td>
        </tr>
        <tr>
            <td style="background-color: #fafbff; padding: 8px 8px;">
                <table style="width: 100%; font-size: 8.5px; color: #475569; border-collapse: collapse;">
                    <tr>
                        <td style="width: 20%; border-right: 1px solid #c5d2de; padding: 5px 6px;">
                            <strong style="color: #0f172a; font-size: 9.5px;">Total Expected Stock</strong><br>= System Stock + Open Stock
                        </td>
                        <td style="width: 20%; border-right: 1px solid #c5d2de; padding: 5px 6px;">
                            <strong style="color: #0f172a; font-size: 9.5px;">Shortage Qty</strong><br>= Expected Stock - Scanned Stock (if less)
                        </td>
                        <td style="width: 20%; border-right: 1px solid #c5d2de; padding: 5px 6px;">
                            <strong style="color: #0f172a; font-size: 9.5px;">Excess Qty</strong><br>= Scanned Stock - Expected Stock (if more)
                        </td>
                        <td style="width: 20%; border-right: 1px solid #c5d2de; padding: 5px 6px;">
                            <strong style="color: #0f172a; font-size: 9.5px;">Final Stock</strong><br>= Scanned Stock + Excess - Shortage
                        </td>
                        <td style="width: 20%; padding: 5px 6px;">
                            <strong style="color: #0f172a; font-size: 9.5px;">Count Accuracy</strong><br>= (Final Stock / Expected Stock) x 100
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <!-- Footer Section -->
    <table style="width: 98%; margin: auto; padding-top: 6px;">
        <tr>
            <td style="width: 28%; vertical-align: middle; text-align: center;">
                <strong style="font-size: 10.5px; color: #1d4ed8;">(+) Open Stock Added</strong><br>
                <span style="font-size: 8px; color: #64748b;">(Not in system but found physically)</span>
            </td>
            <td style="width: 28%; vertical-align: middle; text-align: center; border-left: 1.5px solid #cbd5e1; border-right: 1.5px solid #cbd5e1; padding: 0 8px;">
                <strong style="font-size: 22px; font-weight: 800; color: #002d72;">&ldquo;{{ $auditorName }}&rdquo;</strong><br>
                <span style="font-size: 10px; color: #64748b; font-weight: 600;">For Stock Taking</span>
            </td>
            <td style="width: 44%; vertical-align: middle; padding-left: 10px;">
                <table style="border-collapse: collapse;">
                    <tr>
                        <td style="vertical-align: middle; padding-right: 6px;">
                            <img src="{{ stIconPath('footer_target.png') }}" width="26" height="26" style="vertical-align: middle;" />
                        </td>
                        <td style="vertical-align: middle; text-align: left;">
                            <div style="font-size: 12px; color: #002d72; font-weight: 700; line-height: 1.35;">
                                Avoid these discrepancies and maintain<br>effective stock to achieve 100% accuracy.
                            </div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <!-- Signatures Section (50% Prepared By, 50% Checked By) -->
    <table style="width: 100%; border-collapse: collapse; margin-top: 10px;">
        <tr>
            <td style="width: 50%; vertical-align: bottom; text-align: left; padding-left: 12px;">
                <div style="width: 200px;">
                    <div style="height: 25px;"></div>
                    <div style="border-top: 1.5px solid #002d72; padding-top: 4px; text-align: center;">
                        <strong style="font-size: 10.5px; color: #002d72; text-transform: uppercase; letter-spacing: 0.3px;">Prepared By</strong>
                    </div>
                </div>
            </td>
            <td style="width: 50%; vertical-align: bottom; text-align: right; padding-right: 12px;">
                <div style="width: 200px; margin-left: auto;">
                    <div style="height: 25px;"></div>
                    <div style="border-top: 1.5px solid #002d72; padding-top: 4px; text-align: center;">
                        <strong style="font-size: 10.5px; color: #002d72; text-transform: uppercase; letter-spacing: 0.3px;">Checked By</strong>
                    </div>
                </div>
            </td>
        </tr>
    </table>
</body>
</html>
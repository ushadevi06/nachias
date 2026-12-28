<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Work Order - {{ $jobCard->job_card_no }}</title>
    <style>
        body {
            font-family: 'Helvetica', sans-serif;
            font-size: 10px;
            color: #333;
            margin: 0;
            padding: 0;
        }
        .header {
            width: 100%;
            margin-bottom: 5px;
        }
        .company-name {
            font-size: 14px;
            font-weight: bold;
            margin: 0;
        }
        .title {
            text-align: center;
            font-size: 16px;
            font-weight: bold;
            margin: 5px 0;
        }
        .metadata-table {
            width: 100%;
            margin-bottom: 5px;
        }
        .metadata-table td {
            padding: 2px 0;
        }
        .label {
            font-weight: bold;
            width: 80px;
        }
        .value {
            border-bottom: none;
        }
        .section-header {
            background-color: #72a1e3;
            color: #fff;
            padding: 5px;
            font-weight: bold;
            text-transform: uppercase;
            margin-top: 10px;
        }
        .data-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 5px;
        }
        .data-table th {
            background-color: #f2f2f2;
            border: 1px solid #333;
            padding: 4px;
            text-align: center;
            font-weight: bold;
        }
        .data-table td {
            border: 1px solid #333;
            padding: 4px;
            text-align: center;
        }
        .text-end {
            text-align: right !important;
        }
        .footer-row {
            font-weight: bold;
            background-color: #f2f2f2;
        }
        .bg-matrix {
            background-color: #f9f9f9;
        }
    </style>
</head>
<body>
    <table class="metadata-table">
        <tr>
            <td class="label">Printed On:</td>
            <td>{{ now()->format('d/m/Y H:i') }}</td>
        </tr>
    </table>

    <div class="title">Job Card</div>

    <table class="metadata-table">
        <tr>
            <td class="label">Job Card No #</td>
            <td class="value">: {{ $jobCard->job_card_no }}</td>
            <td class="label" style="text-align: right;">Plant</td>
            <td class="value" style="text-align: left;">: {{ $jobCard->serviceProvider->name ?? 'Nachias Fashion Private Limited' }}</td>
        </tr>
        <tr>
            <td class="label">Job Card Date</td>
            <td class="value">: {{ $jobCard->job_card_date ? date('d/m/Y', strtotime($jobCard->job_card_date)) : '-' }}</td>
            <td></td>
            <td></td>
        </tr>
    </table>

    <div class="section-header">
        {{ ($jobCard->item && $jobCard->item->name) ? $jobCard->item->name : ($jobCard->brand->brand_name ?? 'JOB CARD DETAILS') }}
    </div>

    @php
        $hasFabric = $jobCard->fabricDetails->contains(function ($detail) use ($artCategoryMap) {
            return ($artCategoryMap[trim($detail->art_no)] ?? 1) == 1;
        });
        $isCanvas = false;
        if (!$hasFabric && $jobCard->brand && stripos($jobCard->brand->brand_name ?? '', 'CANVAS') !== false) {
            $isCanvas = true;
        }

        $defaultSizes = [];
        $sizes = $defaultSizes;
        if ($jobCard->sizeRatio && $jobCard->sizeRatio->size) {
            $sizes = array_values(array_filter(array_map('trim', explode(',', $jobCard->sizeRatio->size))));
        } else {
            $sizes = $jobCard->fabricDetails->pluck('quantities')->flatten()->pluck('size')->unique()->values()->toArray();
        }

        if (!empty($sizes)) {
            usort($sizes, function($a, $b) {
                if (is_numeric($a) && is_numeric($b)) {
                    return (float)$a <=> (float)$b;
                }
                return strnatcasecmp($a, $b);
            });
        }
    @endphp

    <table class="data-table">
        <thead>
            <tr>
                <th rowspan="2">Item</th>
                <th rowspan="2">Description</th>
                <th rowspan="2">Model</th>
                <th rowspan="2">UOM</th>
                <th rowspan="2">Art</th>
                <th colspan="{{ count($sizes) }}">Size</th>
                <th rowspan="2">Total</th>
            </tr>
            <tr>
                @foreach($sizes as $size)
                    <th>{{ $size }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @php
                $grandTotal = 0;
                $sizeTotals = array_fill_keys($sizes, 0);

                $fullSleeveRows = [];
                $halfSleeveRows = [];
                
                $receiptStoreName = strtolower($jobCard->receiptStore->store_type_name ?? '');
                $isFabricStore = str_contains($receiptStoreName, 'fabric');
                $isAccessoriesStore = str_contains($receiptStoreName, 'accessori');
                if ($isCanvas || $isAccessoriesStore) {
                    $storeUom = 'NOS';
                } elseif ($isFabricStore) {
                    $storeUom = 'MTR';
                } else {
                    $storeUom = 'PCS';
                }

                foreach($jobCard->fabricDetails as $detail) {
                    $trimmedArt = trim($detail->art_no ?? '');
                    if (!$isCanvas && ($artCategoryMap[$trimmedArt] ?? 1) != 1) {
                        continue;
                    }

                    $allPOItems = $jobCard->purchaseOrder?->items;
                    
                    if (!$allPOItems && $detail->art_no) {
                        $grnItem = \App\Models\GrnEntryItem::where('art_no', $detail->art_no)->whereHas('purchaseInvoiceItem.purchaseOrderItem')->first();
                        $allPOItems = $grnItem?->purchaseInvoiceItem?->purchaseOrderItem?->purchaseOrder?->items;
                    }

                    $matchingPOItem = $allPOItems ? (
                        $allPOItems->where('store_category_id', 1)->whereNotNull('style_id')->first() 
                        ?: $allPOItems->whereNotNull('style_id')->first() 
                        ?: $allPOItems->first()
                    ) : null;

                    $uom = $storeUom;
                    $styleObj = $jobCard->style;

                    if (!$styleObj) {
                        // Fallback for older Job Cards without style_id
                        // 1. Check actual issued stock entry item for this Job Card
                        $artTrimmed = trim($detail->art_no ?? '');
                        $issuedItem = $jobCard->issueItems?->first(function($ii) use ($detail, $artTrimmed) {
                            return ($ii->fabric_detail_id && $ii->fabric_detail_id == $detail->id)
                                || (trim($ii->art_no ?? '') !== '' && trim($ii->art_no ?? '') === $artTrimmed);
                        });
                        if (!$issuedItem && $jobCard->issueItems?->isNotEmpty()) {
                            $issuedItem = $jobCard->issueItems->first();
                        }
                        if ($issuedItem && $issuedItem->stock_entry_item_id) {
                            $sei = \App\Models\StockEntryItem::with('style')->find($issuedItem->stock_entry_item_id);
                            $styleObj = $sei?->style;
                        }

                        // 2. Fallback to latest StockEntryItem with this art_no
                        if (!$styleObj && $detail->art_no) {
                            $stockEntryItem = \App\Models\StockEntryItem::with('style')->where('art_no', $detail->art_no)->whereNotNull('style_id')->latest('id')->first();
                            $styleObj = $stockEntryItem?->style; 
                        }

                        // 3. Fallback to PO item style
                        if (!$styleObj) {
                            $styleObj = $matchingPOItem?->style ?? $allPOItems?->whereNotNull('style_id')->first()?->style;
                        }

                        // Convert STRIPED (STD) to CHECKED (CKD) because stripes are priced and categorized under CHECKED
                        if ($styleObj && (strtoupper(trim($styleObj->code ?? '')) === 'STD' || stripos($styleObj->style_name ?? '', 'STRIPED') !== false || ($styleObj->id ?? 0) == 4)) {
                            $checkedStyle = \App\Models\Style::where('code', 'CKD')->orWhere('style_name', 'CHECKED')->first();
                            if ($checkedStyle) {
                                $styleObj = $checkedStyle;
                            }
                        }
                    }

                    $styleCode = $styleObj?->code ?? '';
                    $styleName = $styleObj?->style_name ?? ($styleCode ?: '');

                    $brandCode = $jobCard->brand->code ?? '';
                    $brandName = $jobCard->brand->brand_name ?? '';
                    $artNo = $detail->art_no;
                    $displayStyle = $styleCode ?: $artNo;

                    $hasValue = function($prefix) use ($detail) {
                        return $detail->quantities->where('qty_' . $prefix, '>', 0)->count() > 0;
                    };

                    $getSizesArray = function($prefix) use ($detail, $sizes) {
                        $arr = [];
                        foreach($sizes as $s) {
                            $q = $detail->quantities->where('size', $s)->first();
                            $arr[$s] = $q ? ($q->{'qty_' . $prefix} ?? 0) : 0;
                        }
                        return $arr;
                    };

                    if ($isCanvas) {
                        $savedFgMap = null;
                        $rawFg = $detail->fg_art_no ?? '';
                        if (!empty($rawFg) && str_starts_with(trim($rawFg), '{')) {
                            $savedFgMap = json_decode($rawFg, true);
                        }

                        $baseDesc = !empty($detail->fg_art_no) ? $detail->fg_art_no : ($artMaterialMap[trim($detail->art_no ?? '')] ?? null);
                        if (!$baseDesc && $detail->art_no) {
                            $rm = \App\Models\RawMaterial::where('code', trim($detail->art_no))->first();
                            if ($rm) {
                                $baseDesc = $rm->name;
                            }
                        }
                        if (!$baseDesc) {
                            $baseDesc = $detail->item_name ?: $detail->art_no;
                        }

                        $sizesArr = $getSizesArray('fs');
                        if (array_sum($sizesArr) == 0) {
                            $sizesArr = [];
                            foreach($sizes as $s) {
                                $q = $detail->quantities->where('size', $s)->first();
                                $sizesArr[$s] = $q ? ($q->total_qty ?? 0) : 0;
                            }
                        }

                        foreach($sizes as $s) {
                            $szQty = $sizesArr[$s] ?? 0;
                            if ($szQty > 0) {
                                if ($savedFgMap && !empty($savedFgMap[$s])) {
                                    $szDesc = $savedFgMap[$s];
                                } else {
                                    $szDesc = $baseDesc;
                                    if (preg_match('/\b\d+(\s*SIZE)?\b/i', $baseDesc)) {
                                        $szDesc = preg_replace_callback('/\b\d+(\s*SIZE)?\b/i', function($m) use ($s) {
                                            return stripos($m[0], 'SIZE') !== false ? ($s . ' SIZE') : $s;
                                        }, $baseDesc);
                                    } else {
                                        $szDesc = trim($baseDesc . ' ' . $s . ' SIZE');
                                    }
                                }

                                $szItemNo = $detail->art_no;
                                $matchedRm = \App\Models\RawMaterial::where('name', $szDesc)->orWhere('name', 'like', '%' . $szDesc . '%')->first();
                                if ($matchedRm && !empty($matchedRm->code)) {
                                    $szItemNo = $matchedRm->code;
                                    $szDesc = $matchedRm->name;
                                }

                                $szArr = array_fill_keys($sizes, 0);
                                $szArr[$s] = $szQty;

                                $fullSleeveRows[] = [
                                    'item_no' => $szItemNo,
                                    'description' => $szDesc,
                                    'uom' => 'NOS',
                                    'art' => $szDesc,
                                    'sizes' => $szArr
                                ];
                            }
                        }
                    } else {
                        if ($hasValue('fs')) {
                            $fullSleeveRows[] = [
                                'item_no' => trim($brandCode . '-' . $displayStyle . '-F/S', '-'),
                                'description' => trim($brandName . ' ' . ($styleName ?: $styleCode) . ' F/S'),
                                'uom' => $uom,
                                'art' => $artNo,
                                'sizes' => $getSizesArray('fs')
                            ];
                        }

                        if ($hasValue('hs')) {
                            $halfSleeveRows[] = [
                                'item_no' => trim($brandCode . '-' . $displayStyle . '-H/S', '-'),
                                'description' => trim($brandName . ' ' . ($styleName ?: $styleCode) . ' H/S'),
                                'uom' => $uom,
                                'art' => $artNo,
                                'sizes' => $getSizesArray('hs')
                            ];
                        }
                    }
                }

                $allRows = array_merge($fullSleeveRows, $halfSleeveRows);
            @endphp
            @foreach($allRows as $row)
                @php
                    $rowTotal = array_sum($row['sizes']);
                    $grandTotal += $rowTotal;
                    foreach($sizes as $sizeKey) {
                        $sizeTotals[$sizeKey] += $row['sizes'][$sizeKey];
                    }
                @endphp
                <tr>
                    <td>{{ $row['item_no'] }}</td>
                    <td>{{ $row['description'] }}</td>
                    <td></td>
                    <td>{{ $row['uom'] }}</td>
                    <td>{{ $row['art'] }}</td>
                    @foreach($sizes as $sizeKey)
                        <td>{{ $row['sizes'][$sizeKey] > 0 ? (int)$row['sizes'][$sizeKey] : '' }}</td>
                    @endforeach
                    <td style="background-color: #d9e9ff; font-weight: bold;">{{ $rowTotal > 0 ? (int)$rowTotal : '' }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr class="footer-row" style="background-color: #d9e9ff;">
                <td colspan="5" style="text-align: center;">TOTAL</td>
                @foreach($sizes as $sizeKey)
                    <td>{{ $sizeTotals[$sizeKey] > 0 ? (int)$sizeTotals[$sizeKey] : '' }}</td>
                @endforeach
                <td style="font-weight: bold; font-size: 11px;">{{ $grandTotal > 0 ? (int)$grandTotal : '' }}</td>
            </tr>
        </tfoot>
    </table>
</body>
</html>

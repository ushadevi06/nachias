@extends('layouts.common')
@section('title', 'View Job Card Item - ' . env('WEBSITE_NAME'))
@section('content')

<div class="container-xxl section-padding">
    @php
        $isCanvas = false;
        if ($jobCard->brand && stripos($jobCard->brand->brand_name ?? '', 'CANVAS') !== false) {
            $isCanvas = true;
        }
        $isSample = (strtoupper(trim($jobCard->job_card_type ?? '')) === 'SAMPLE');
    @endphp
    <div class="row g-4">
        <div class="col-lg-12">
            <div class="d-flex flex-wrap justify-content-end align-items-center gap-2">
                <!-- Reports & PDFs Dropdown -->
                <div class="btn-group">
                    <button type="button" class="btn btn-primary dropdown-toggle fw-semibold shadow-sm" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="ri ri-file-list-3-line me-1"></i> Reports & PDFs
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow border-0 py-2">
                        @if(auth()->id() == 1 || auth()->user()->can('fabric-consumption-pdf job-card'))
                        <li>
                            <a class="dropdown-item py-2" href="{{ route('job_card_entries.fabric_consumption_pdf', $jobCard->id) }}" target="_blank">
                                <i class="ri ri-scissors-line me-2 text-primary"></i> Fabric Consumption
                            </a>
                        </li>
                        @endif  
                        @if(auth()->id() == 1 || auth()->user()->can('accessories-consumption-pdf job-card'))
                        <li>
                            <a class="dropdown-item py-2" href="{{ route('job_card_entries.accessories_consumption_pdf', $jobCard->id) }}" target="_blank">
                                <i class="ri ri-ink-bottle-line me-2 text-primary"></i> Accessories Consumption
                            </a>
                        </li>
                        @endif
                        @if(auth()->id() == 1 || auth()->user()->can('dhoti-consumption-pdf job-card') || auth()->user()->can('accessories-consumption-pdf job-card') || auth()->user()->can('fabric-consumption-pdf job-card'))
                        <li>
                            <a class="dropdown-item py-2" href="{{ route('job_card_entries.dhoti_consumption_pdf', $jobCard->id) }}" target="_blank">
                                <i class="ri ri-shirt-line me-2 text-primary"></i> Dhoti Consumption
                            </a>
                        </li>
                        @endif
                        
                        @if(auth()->id() == 1 || auth()->user()->can('work-order-pdf job-card'))
                        <li>
                            <a class="dropdown-item py-2" href="{{ route('job_card_entries.work_order_pdf', $jobCard->id) }}" target="_blank">
                                <i class="ri ri-file-text-line me-2 text-primary"></i> Work Order
                            </a>
                        </li>
                        @endif

                        @if(auth()->id() == 1 || auth()->user()->can('costing-analysis-pdf job-card'))
                        <li><hr class="dropdown-divider my-1"></li>
                        <li>
                            <a class="dropdown-item py-2" href="{{ route('job_card_entries.costing_analysis', $jobCard->id) }}" target="_blank">
                                <i class="ri ri-funds-line me-2 text-success"></i> Costing Analysis
                            </a>
                        </li>
                        @endif
                    </ul>
                </div>

                @if((auth()->id() == 1 || auth()->user()->can('issue-item job-card') || auth()->user()->can('edit job-card')) && !$isCanvas)
                <a href="{{ url('job_card_entries/additional-qty/' . $jobCard->id) }}" class="btn btn-warning fw-semibold position-relative">
                    <i class="ri ri-add-circle-line me-1"></i> Additional Qty
                    @if($jobCard->additional_qty > 0)
                    <span class="badge bg-danger text-white rounded-pill ms-1">+{{ number_format($jobCard->additional_qty, 0) }} pcs</span>
                    @endif
                </a>
                @endif

                <!-- Bulk Barcode Print Button (Opens Modal) -->
                <button type="button" class="btn btn-dark fw-semibold shadow-sm" data-bs-toggle="modal" data-bs-target="#bulkBarcodePrintModal" style="background: #2b2c40; border-color: #2b2c40;">
                    <i class="ri ri-printer-fill me-1 text-warning"></i> Bulk Print Barcodes
                </button>
                
                <a href="{{ url('job_card_entries') }}" class="btn btn-secondary"><i class="ri ri-arrow-left-line me-1"></i> Back to List</a>
            </div>

            <div class="mt-3 d-flex justify-content-end gap-3 flex-wrap">
                @php
                    $wipCost = $jobCard->operations->sum('total_cost');
                    $wipAvg = $jobCard->grand_total_qty > 0 ? $wipCost / $jobCard->grand_total_qty : 0;
                @endphp
                @if($wipCost > 0)
                <div class="badge bg-label-warning px-3 py-2 border border-warning">
                    <i class="ri-settings-4-line me-1"></i> <span class="fw-semibold">WIP Process Cost:</span> ₹{{ number_format($wipCost, 2) }} <span class="ms-1 small">(Avg: ₹{{ number_format($wipAvg, 2) }}/pc)</span>
                </div>
                @endif
                <div class="badge bg-label-info px-3 py-2 border border-info">
                    <i class="ri-t-shirt-line me-1"></i> <span class="fw-semibold">Total Qty:</span> {{ number_format($jobCard->grand_total_qty, 0) }}
                </div>
                @if($jobCard->additional_qty > 0)
                <div class="badge bg-label-warning px-3 py-2 border border-warning">
                    <i class="ri-add-line me-1"></i> <span class="fw-semibold">Added Extra Qty:</span> +{{ number_format($jobCard->additional_qty, 0) }} pcs
                </div>
                @endif
                @if(!$isCanvas)
                <div class="badge bg-label-primary px-3 py-2 border border-primary">
                    <i class="ri-t-shirt-2-line me-1"></i> <span class="fw-semibold">F/S Qty:</span> {{ number_format($jobCard->total_qty_fs, 0) }}
                </div>
                <div class="badge bg-label-success px-3 py-2 border border-success">
                    <i class="ri-shirt-line me-1"></i> <span class="fw-semibold">H/S Qty:</span> {{ number_format($jobCard->total_qty_hs, 0) }}
                </div>
                @endif
            </div>
        </div>

        <div class="col-lg-12">
            <div class="card">
                <div class="card-body">
                    <div class="card-header-box mb-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div class="d-flex align-items-center gap-2">
                            <h4 class="mb-0">Job Card Issue Item</h4>
                            @if($jobCard->additional_qty > 0)
                                <span class="badge bg-label-warning text-dark border border-warning fs-6 px-3 py-1">
                                    <i class="ri ri-add-circle-line me-1"></i> Additional Qty: +{{ number_format($jobCard->additional_qty, 0) }} pcs
                                </span>
                            @endif
                        </div>
                    </div>
                    <div class="row g-4">
                        <div class="col-md-6">
                            <div class="form-floating form-floating-outline">
                                <input type="text" class="form-control" id="job_card_no" value="{{ $jobCard->job_card_no }}" readonly>
                                <label for="job_card_no">Job Card Number *</label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-floating form-floating-outline">
                                <input type="text" class="form-control jc_date" id="jc_date" value="{{ $jobCard->job_card_date ? date('d-m-Y', strtotime($jobCard->job_card_date)) : '' }}" readonly>
                                <label for="jc_date">Job Card Date *</label>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-12">

            <div class="card">
                <div class="card-body">
                    @php
                        $totalIssueItems = 0;
                        foreach($jobCard->fabricDetails as $item) {
                            if (!empty($item->is_additional)) continue;
                            $fs = array_sum([$item->fs_36 ?? 0, $item->fs_38 ?? 0, $item->fs_40 ?? 0, $item->fs_42 ?? 0, $item->fs_44 ?? 0]);
                            $hs = array_sum([$item->hs_36 ?? 0, $item->hs_38 ?? 0, $item->hs_40 ?? 0, $item->hs_42 ?? 0, $item->hs_44 ?? 0, $item->hs_46 ?? 0]);
                            if($fs > 0) $totalIssueItems++;
                            if($hs > 0) $totalIssueItems++;
                            if($fs == 0 && $hs == 0) $totalIssueItems++;
                        }
                    @endphp
                    <div class="card-header-box mb-3 d-flex justify-content-between align-items-center bg-primary text-white p-2 rounded">
                        <h4 class="mb-0 text-white"><i class="ri-list-check-2 mr-2"></i> Issue Items</h4>
                        {{-- <div class="d-flex align-items-center gap-3">
                            <div class="badge bg-white text-primary px-3 py-2 rounded-pill">
                                <strong>F/S Shirt Price: ₹<span id="summary-price-fs">{{ number_format($jobCard->price_fs, 2) }}</span></strong>
                            </div>
                            <div class="badge bg-white text-primary px-3 py-2 rounded-pill">
                                <strong>H/S Shirt Price: ₹<span id="summary-price-hs">{{ number_format($jobCard->price_hs, 2) }}</span></strong>
                            </div>
                            <div class="small text-white">Records: {{ $totalIssueItems }} <i class="ri-search-line"></i></div>
                        </div> --}}
                    </div>

                    <ul class="nav nav-tabs mb-3" id="issueTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" id="main-consumption-tab" data-bs-toggle="tab" data-bs-target="#main-consumption-content" type="button" role="tab">
                                <i class="ri ri-scissors-2-line me-1"></i> Fabric
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="accessories-tab" data-bs-toggle="tab" data-bs-target="#accessories-content" type="button" role="tab">
                                <i class="ri ri-ink-bottle-line me-1"></i> Accessories
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="dhoti-tab" data-bs-toggle="tab" data-bs-target="#dhoti-content" type="button" role="tab">
                                <i class="ri ri-shirt-line me-1"></i> Dhoti
                            </button>
                        </li>
                    </ul>

                    <div class="tab-content" id="issueTabsContent">
                        {{-- @php
                            $fsMeterValue = $jobCard->sleeveMeters->where('sleeve_type', 'Full Sleeve')->first()->meter ?? 0;
                            $hsMeterValue = $jobCard->sleeveMeters->where('sleeve_type', 'Half Sleeve')->first()->meter ?? 0;
                            $fsDefaultIssueTotal = $fsMeterValue * $jobCard->total_qty_fs;
                            $hsDefaultIssueTotal = $hsMeterValue * $jobCard->total_qty_hs;
                        @endphp --}}
                        {{-- F/S Tab --}}
                        @php
                            $artDhotiMap = $artDhotiMap ?? [];
                            $mainItemGroups = [];
                            $accItems = [];
                            $dhotiItems = [];
                            foreach($jobCard->fabricDetails as $item) {
                                $trimmedArt = trim($item->art_no ?? '');
                                $catId = $artCategoryMap[$item->art_no] ?? ($artCategoryMap[$trimmedArt] ?? 1);
                                $isDhoti = ((int) $catId === 7) || !empty($artDhotiMap[$trimmedArt]) || !empty($artDhotiMap[$item->art_no]);
                                if ($isDhoti) {
                                    if (empty($item->is_additional)) {
                                        $dhotiItems[] = $item;
                                    }
                                } elseif ($catId == 1) {
                                    $artKey = trim($item->art_no);
                                    if (!isset($mainItemGroups[$artKey])) {
                                        $mainItemGroups[$artKey] = [
                                            'primaryItem' => $item,
                                            'items' => [],
                                            'total_mtr' => 0,
                                            'total_produced_qty' => 0,
                                            'has_additional' => false,
                                            'additional_batch_count' => 0,
                                            'all_quantities' => collect(),
                                        ];
                                    }
                                    if (empty($item->is_additional)) {
                                        $mainItemGroups[$artKey]['primaryItem'] = $item;
                                    } else {
                                        $mainItemGroups[$artKey]['has_additional'] = true;
                                        $mainItemGroups[$artKey]['additional_batch_count']++;
                                    }
                                    $mainItemGroups[$artKey]['items'][] = $item;
                                    $mainItemGroups[$artKey]['total_mtr'] += floatval($item->mtr);
                                    $mainItemGroups[$artKey]['total_produced_qty'] += $item->quantities->sum('total_qty');
                                    $mainItemGroups[$artKey]['all_quantities'] = $mainItemGroups[$artKey]['all_quantities']->concat($item->quantities);
                                } else {
                                    if (empty($item->is_additional)) {
                                        $accItems[] = $item;
                                    }
                                }
                            }
                        @endphp
                        <div class="tab-pane fade show active" id="main-consumption-content" role="tabpanel">
                            <div class="table-responsive">
                                <table class="table table-hover table-bordered table-sm align-middle text-nowrap" id="main-items-table">
                                    <thead class="bg-primary">
                                        <tr>
                                            <th>Action</th><th>Line#</th><th>Store</th><th>Location</th><th>FG Art No</th><th>Qty/UOM</th><th>UOM</th><th>Qty To Issue</th><th>Qty Wastage</th><th>Qty Used</th><th>Qty Adjusted</th><th>Produced Qty</th><th>Remaining Qty</th><th>Unit Price</th><th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @php $lineNum = 1; @endphp
                                        @if(count($mainItemGroups) > 0)
                                            @foreach($mainItemGroups as $artKey => $group)
                                            @php
                                                $item = $group['primaryItem'];
                                                $materialName = $artMaterialMap[$item->art_no] ?? $item->art_no;
                                                $locationName = $artLocationMap[$item->art_no] ?? '-';
                                                $poItem = $jobCard->purchaseOrder?->items?->where('art_no', $item->art_no)->first();
                                                $uomName = ($poItem && $poItem->uom) ? $poItem->uom->uom_code : (($poItem && $poItem->rawMaterial && $poItem->rawMaterial->uom) ? $poItem->rawMaterial->uom->uom_code : ($artUomMap[$item->art_no] ?? '-'));
                                                $total_qty = $group['total_produced_qty']; 
                                                $produced_qty = $total_qty; 
                                                $total_mtr = $group['total_mtr'];

                                                $savedItem = $issueItemMap[$item->id] ?? null;
                                                if (!$savedItem) {
                                                    foreach($group['items'] as $gi) {
                                                        if (isset($issueItemMap[$gi->id])) {
                                                            $savedItem = $issueItemMap[$gi->id];
                                                            break;
                                                        }
                                                    }
                                                }
                                                
                                                $allPOItems = $jobCard->purchaseOrder?->items;
                                                if (!$allPOItems && $item->art_no) {
                                                    $grnItem = \App\Models\GrnEntryItem::where('art_no', $item->art_no)->whereHas('purchaseInvoiceItem.purchaseOrderItem')->first();
                                                    $allPOItems = $grnItem?->purchaseInvoiceItem?->purchaseOrderItem?->purchaseOrder?->items;
                                                }
                                                $matchingPOItem = $allPOItems ? (
                                                    $allPOItems->where('store_category_id', 1)->whereNotNull('style_id')->first() 
                                                    ?: $allPOItems->whereNotNull('style_id')->first() 
                                                    ?: $allPOItems->first()
                                                ) : null;

                                                $styleObj = null;
                                                $artTrimmed = trim($item->art_no ?? '');
                                                $issuedItem = $jobCard->issueItems?->first(function($ii) use ($item, $artTrimmed) {
                                                    return ($ii->fabric_detail_id && $ii->fabric_detail_id == $item->id)
                                                        || (trim($ii->art_no ?? '') !== '' && trim($ii->art_no ?? '') === $artTrimmed);
                                                });
                                                if (!$issuedItem && $jobCard->issueItems?->isNotEmpty()) {
                                                    $issuedItem = $jobCard->issueItems->first();
                                                }
                                                if ($issuedItem && $issuedItem->stock_entry_item_id) {
                                                    $sei = \App\Models\StockEntryItem::with('style')->find($issuedItem->stock_entry_item_id);
                                                    $styleObj = $sei?->style;
                                                }
                                                if (!$styleObj && $item->art_no) {
                                                    $stockEntryItem = \App\Models\StockEntryItem::with('style')->where('art_no', $item->art_no)->whereNotNull('style_id')->latest('id')->first();
                                                    $styleObj = $stockEntryItem?->style; 
                                                }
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

                                                $styleCode = $styleObj?->code ?? '';
                                                $styleName = $styleObj?->style_name ?? ($styleCode ?: '');

                                                $brandCode = $jobCard->brand->code ?? '';
                                                $brandName = $jobCard->brand->brand_name ?? '';
                                                $artNo = $item->art_no;
                                                $displayStyle = $styleCode ?: $artNo;

                                                $hasFs = $group['all_quantities']->where('qty_fs', '>', 0)->count() > 0;
                                                $hasHs = $group['all_quantities']->where('qty_hs', '>', 0)->count() > 0;

                                                $displayItems = [];
                                                $displayDescriptions = [];

                                                if ($isCanvas) {
                                                    $displayItems[] = trim($brandCode . '-' . $displayStyle, '-');
                                                    $displayDescriptions[] = trim($brandName . ' ' . ($styleName ?: $styleCode));
                                                } else {
                                                    if ($hasFs) {
                                                        $displayItems[] = trim($brandCode . '-' . $displayStyle . '-F/S', '-');
                                                        $displayDescriptions[] = trim($brandName . ' ' . ($styleName ?: $styleCode) . ' F/S');
                                                    }
                                                    if ($hasHs) {
                                                        $displayItems[] = trim($brandCode . '-' . $displayStyle . '-H/S', '-');
                                                        $displayDescriptions[] = trim($brandName . ' ' . ($styleName ?: $styleCode) . ' H/S');
                                                    }
                                                }

                                                if (empty($displayItems)) {
                                                    $itemDisplayName = $brandCode ?: '-';
                                                    $itemDescription = $brandName ?: '-';
                                                    $itemDisplayNamePlain = $brandCode ?: '-';
                                                } else {
                                                    $itemDisplayName = implode('<br>', $displayItems);
                                                    $itemDescription = implode('<br>', $displayDescriptions);
                                                    $itemDisplayNamePlain = implode(' / ', $displayItems);
                                                }

                                                // Calculate Matrix Need
                                                $matrixNeed = 0;
                                                foreach ($group['items'] as $gi) {
                                                    if ($gi->layMarks && $gi->layMarks->count() > 0) {
                                                        $matrixNeed += $gi->layMarks->sum(function($lm) {
                                                            return floatval($lm->lay_mark_meter ?? 0) * floatval($lm->no_of_lay ?? 0);
                                                        });
                                                    } else {
                                                        $consMap = $gi->consumptions ? $gi->consumptions->keyBy('size') : collect();
                                                        foreach ($gi->quantities as $qty) {
                                                            $cons = $consMap[$qty->size] ?? null;
                                                            $fsC = $cons ? floatval($cons->fs_cons ?? 0) : 0;
                                                            $hsC = $cons ? floatval($cons->hs_cons ?? 0) : 0;
                                                            if ($fsC > 0 || $hsC > 0) {
                                                                $matrixNeed += (floatval($qty->qty_fs ?? 0) * $fsC) + (floatval($qty->qty_hs ?? 0) * $hsC);
                                                            }
                                                        }
                                                    }
                                                }

                                                $issue = $total_mtr > 0 ? $total_mtr : floatval($savedItem->qty_issue ?? 0);
                                                if ($savedItem && $savedItem->qty_used !== null && floatval($savedItem->qty_used) > 0) {
                                                    $used = floatval($savedItem->qty_used);
                                                } elseif ($matrixNeed > 0) {
                                                    $used = $matrixNeed;
                                                } else {
                                                    $used = floatval($savedItem->qty_used ?? 0);
                                                }
                                                $wastage = floatval($savedItem->qty_wastage ?? 0);
                                                $adjusted = floatval($savedItem->qty_adjusted ?? 0);
                                                $remaining = ($issue + $adjusted) - $used - $wastage;

                                                $displayFgArtNo = $item->art_no;
                                                if (!empty($item->fg_art_no)) {
                                                    if (str_starts_with(trim($item->fg_art_no), '{')) {
                                                        $decodedFg = json_decode($item->fg_art_no, true);
                                                        $sampleFg = is_array($decodedFg) ? reset($decodedFg) : null;
                                                        $displayFgArtNo = $sampleFg ? trim(preg_replace('/\s*\b\d+(\s*SIZE)?\b/i', '', $sampleFg)) : $item->art_no;
                                                    } else {
                                                        $displayFgArtNo = $item->fg_art_no;
                                                    }
                                                }
                                            @endphp
                                            <tr data-line="{{ $lineNum }}">
                                                <td>
                                                    @if(strtolower($jobCard->status ?? '') !== 'closed')
                                                    <button type="button" class="btn btn-sm btn-icon edit-item-btn text-primary" data-bs-toggle="modal" data-bs-target="#editItemModal"
                                                        data-store="{{ $jobCard->issueStore->store_type_name ?? '-' }}" 
                                                        data-item="{{ $itemDisplayNamePlain }}" 
                                                        data-art="{{ $displayFgArtNo }}" 
                                                        data-uom="{{ $uomName }}" 
                                                        data-qty-issue="{{ number_format($issue, 2, '.', '') }}" 
                                                        data-matrix-id="{{ $item->id }}" 
                                                        data-qty-adjusted="{{ $savedItem->qty_adjusted ?? '0.00' }}" 
                                                        data-qty-wastage="{{ $savedItem->qty_wastage ?? '0.00' }}" 
                                                        data-qty-used="{{ number_format($used, 2, '.', '') }}" 
                                                        data-calc-qty="{{ number_format($matrixNeed, 2, '.', '') }}"
                                                        data-bit="{{ $savedItem->bit ?? '0.00' }}" 
                                                        data-balance="{{ $savedItem->balance ?? '0.00' }}" 
                                                        data-average="{{ $savedItem->average ?? '0.00' }}" 
                                                        data-produced-qty="{{ $produced_qty }}" 
                                                        data-row-qty="{{ $total_qty }}" 
                                                        data-category="fabric"
                                                        title="Edit">
                                                        <i class="ri ri-edit-line"></i>
                                                    </button>
                                                    @endif
                                                    @if($savedItem && !empty($savedItem->barcode_no))
                                                        <a href="{{ route('job_card_entries.barcode_matrix', $savedItem->id) }}" class="btn btn-sm btn-icon text-success" title="Print Barcode" target="_blank">
                                                            <i class="ri ri-barcode-line"></i>
                                                        </a>
                                                    @else
                                                        <a href="#" class="btn btn-sm btn-icon print-barcode-btn text-success d-none" title="Print Barcode" target="_blank">
                                                            <i class="ri ri-barcode-line"></i>
                                                        </a>
                                                    @endif
                                                </td>
                                                <td>{{ $lineNum++ }}</td>
                                                <td>{{ $jobCard->issueStore->store_type_name ?? '-' }}</td>
                                                <td>{{ $locationName }}</td>
                                                <td class="fw-bold">
                                                    {{ $displayFgArtNo }}
                                                    @if($group['has_additional'])
                                                        <span class="badge bg-warning text-dark ms-1" style="font-size: 10px;" title="Includes Base + {{ $group['additional_batch_count'] }} Extra Batch(es)">+{{ $group['additional_batch_count'] }} Extra Batch</span>
                                                    @endif
                                                    @if($item->stockEntry)
                                                        <br><small class="text-info">{{ $item->stockEntry->stock_entry_no }}</small>
                                                    @endif
                                                </td>
                                                <td>1</td><td>{{ $uomName }}</td>
                                                <td><p class="mb-0 col-qty-issue text-end">{{ number_format($issue, 2, '.', '') }}</p></td>
                                                <td><p class="mb-0 col-qty-wastage text-end">{{ number_format($wastage, 2, '.', '') }}</p></td>
                                                <td><p class="mb-0 col-qty-used text-end">{{ number_format($used, 2, '.', '') }}</p></td>
                                                <td><p class="mb-0 col-qty-adjusted text-end">{{ number_format($adjusted, 2, '.', '') }}</p></td>
                                                <td><p class="mb-0 col-produced-qty text-end">{{ $produced_qty }}</p></td>
                                                <td><p class="mb-0 col-qty-remaining text-end text-success fw-bold">{{ number_format($remaining, 2, '.', '') }}</p></td>
                                                <td><p class="mb-0 col-unit-price text-end">{{ (isset($savedItem->unit_price) && $savedItem->unit_price > 0) ? number_format($savedItem->unit_price, 2, '.', '') : (isset($artPriceMap[$item->art_no]) ? number_format($artPriceMap[$item->art_no], 2, '.', '') : '0.00') }}</p></td>
                                                <td><span class="badge {{ ($savedItem && $savedItem->qty_used > 0) ? 'bg-label-success' : 'bg-label-info' }} status-badge">{{ ($savedItem && $savedItem->qty_used > 0) ? 'COMPLETED' : 'OPEN' }}</span></td>
                                            </tr>
                                            @endforeach
                                        @else
                                            <tr>
                                                <td colspan="15" class="text-center text-muted py-4 fw-medium">No items found</td>
                                            </tr>
                                        @endif
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div class="tab-pane fade" id="accessories-content" role="tabpanel">
                            <div class="table-responsive">
                                <table class="table table-hover table-bordered table-sm align-middle text-nowrap" id="acc-items-table">
                                    <thead class="bg-primary">
                                        <tr>
                                            <th>Action</th>
                                            <th>Line#</th>
                                            <th>Store</th>
                                            <th>Location</th>
                                            <th>Item</th>
                                            <th>FG Art No</th>
                                            <th>Qty/UOM</th>
                                            <th>UOM</th>
                                            <th>Qty to Issue</th>
                                            <th style="display:none;">Qty Wastage</th>
                                            <th>Qty Used</th>
                                            <th>Qty Adjusted</th>
                                            <th>Produced Qty</th>
                                            <th>Remaining Qty</th>
                                            <th>Unit Price</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @php $lineNumAcc = 1; @endphp
                                        @if(count($accItems) > 0)
                                            @foreach($accItems as $item)
                                            @php
                                                $rmId = $artRawMaterialIdMap[$item->art_no] ?? null;
                                                $std = $rmId ? ($standardConsumptions[$rmId] ?? null) : null;
                                                $fsCons = $std ? (float)$std->fs_qty : 0;
                                                $hsCons = $std ? (float)$std->hs_qty : 0;
                                                $calcQty = ($fsCons * $jobCard->total_qty_fs) + ($hsCons * $jobCard->total_qty_hs);
                                                
                                                $materialName = $artMaterialMap[$item->art_no] ?? $item->art_no;
                                                $locationName = $artLocationMap[$item->art_no] ?? '-';
                                                $poItem = $jobCard->purchaseOrder?->items?->where('art_no', $item->art_no)->first();
                                                $uomName = ($poItem && $poItem->uom) ? $poItem->uom->uom_code : (($poItem && $poItem->rawMaterial && $poItem->rawMaterial->uom) ? $poItem->rawMaterial->uom->uom_code : ($artUomMap[$item->art_no] ?? '-'));
                                                $savedItem = $issueItemMap[$item->id] ?? null;
                                                $unitPrice = (isset($savedItem->unit_price) && $savedItem->unit_price > 0) ? $savedItem->unit_price : ($artPriceMap[$item->art_no] ?? 0);

                                                $displayFgArtNoAcc = $item->art_no;
                                                if (!empty($item->fg_art_no)) {
                                                    if (str_starts_with(trim($item->fg_art_no), '{')) {
                                                        $decodedFg = json_decode($item->fg_art_no, true);
                                                        $sampleFg = is_array($decodedFg) ? reset($decodedFg) : null;
                                                        $displayFgArtNoAcc = $sampleFg ? trim(preg_replace('/\s*\b\d+(\s*SIZE)?\b/i', '', $sampleFg)) : $item->art_no;
                                                    } else {
                                                        $displayFgArtNoAcc = $item->fg_art_no;
                                                    }
                                                }
                                            @endphp
                                            <tr data-line="{{ $lineNumAcc }}">
                                                @php
                                                    $defaultQty = $savedItem->qty_issue ?? ($savedItem ? $savedItem->qty_used : (($item->mtr > 0) ? $item->mtr : $calcQty));
                                                @endphp
                                                <td>
                                                    @if(strtolower($jobCard->status ?? '') !== 'closed')
                                                    <button type="button" class="btn btn-sm btn-icon edit-item-btn text-primary" data-bs-toggle="modal" data-bs-target="#editItemModal"
                                                        data-store="{{ $jobCard->issueStore->store_type_name ?? '-' }}" 
                                                        data-item="{{ $materialName }}" 
                                                        data-art="{{ $displayFgArtNoAcc }}" 
                                                        data-uom="{{ $uomName }}" 
                                                        data-qty-issue="{{ $defaultQty }}" 
                                                        data-matrix-id="{{ $item->id }}" 
                                                        data-qty-adjusted="{{ $savedItem->qty_adjusted ?? '0.00' }}" 
                                                        data-qty-wastage="{{ $savedItem->qty_wastage ?? '0.00' }}" 
                                                        data-qty-used="{{ $savedItem->qty_used ?? $defaultQty }}" 
                                                        data-produced-qty="{{ $jobCard->grand_total_qty }}" 
                                                        data-unit-price="{{ number_format($unitPrice, 2, '.', '') }}"
                                                        data-std-fs="{{ $fsCons }}"
                                                        data-std-hs="{{ $hsCons }}"
                                                        data-calc-qty="{{ $calcQty }}"
                                                        data-category="accessory"
                                                        title="Edit">
                                                        <i class="ri ri-edit-line"></i>
                                                    </button>
                                                    @endif
                                                    {{-- Barcode Printing removed for Accessories as per user request --}}
                                                </td>
                                                <td>{{ $lineNumAcc++ }}</td>
                                                <td>{{ $jobCard->issueStore->store_type_name ?? '-' }}</td>
                                                <td>{{ $locationName }}</td>
                                                <td>
                                                    <div class="fw-bold text-dark">{{ $materialName }}</div>
                                                    @if($fsCons > 0 || $hsCons > 0)
                                                        <div class="small text-muted mt-1" style="font-size: 10px;">
                                                             <span class="badge bg-primary-subtle text-primary border-primary border px-1" style="font-size: 9px;">FS: {{ number_format($fsCons, 2) }}</span>
                                                            <span class="badge bg-success-subtle text-success border-success border px-1" style="font-size: 9px;">HS: {{ number_format($hsCons, 2) }}</span>
                                                        </div>
                                                    @endif
                                                </td>
                                                <td class="fw-bold">
                                                    {{ $displayFgArtNoAcc }}
                                                    @if($item->stockEntry)
                                                        <br><small class="text-info">{{ $item->stockEntry->stock_entry_no }}</small>
                                                    @endif
                                                </td>
                                                <td class="text-center text-primary fw-bold">{{ $item->mtr > 0 ? number_format($item->mtr, 2) : ($calcQty > 0 ? number_format($calcQty, 2) : '-') }}</td>
                                                <td>{{ $uomName }}</td>
                                                <td class="text-end col-qty-issue">{{ number_format($defaultQty, 2) }}</td>
                                                <td class="text-end col-qty-wastage" style="display:none;">{{ number_format($savedItem->qty_wastage ?? 0, 2) }}</td>
                                                <td class="text-center fw-bold col-qty-used">{{ $savedItem->qty_used ?? $defaultQty }}</td>
                                                <td class="text-end col-qty-adjusted">{{ number_format($savedItem->qty_adjusted ?? 0, 2) }}</td>
                                                <td class="text-end col-produced-qty">{{ number_format($jobCard->grand_total_qty, 2) }}</td>
                                                @php
                                                    $issueAcc = $defaultQty;
                                                    $usedAcc = $savedItem->qty_used ?? $defaultQty;
                                                    $wastageAcc = $savedItem->qty_wastage ?? 0;
                                                    $adjustedAcc = $savedItem->qty_adjusted ?? 0;
                                                    $remainingAcc = ($issueAcc + $adjustedAcc) - $usedAcc - $wastageAcc;
                                                @endphp
                                                <td class="text-end col-qty-remaining text-success fw-bold">{{ number_format($remainingAcc, 2, '.', '') }}</td>
                                                <td class="text-end col-unit-price">{{ number_format($unitPrice, 2) }}</td>
                                                <td><span class="badge {{ ($savedItem && $savedItem->qty_used > 0) ? 'bg-label-success' : 'bg-label-info' }} status-badge">{{ ($savedItem && $savedItem->qty_used > 0) ? 'COMPLETED' : 'OPEN' }}</span></td>
                                            </tr>
                                            @endforeach
                                        @else
                                            <tr>
                                                <td colspan="16" class="text-center text-muted py-4 fw-medium">No items found</td>
                                            </tr>
                                        @endif
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div class="tab-pane fade" id="dhoti-content" role="tabpanel">
                            <div class="table-responsive">
                                <table class="table table-hover table-bordered table-sm align-middle text-nowrap" id="dhoti-items-table">
                                    <thead class="bg-primary">
                                        <tr>
                                            <th>Action</th>
                                            <th>Line#</th>
                                            <th>Store</th>
                                            <th>Location</th>
                                            <th>Item</th>
                                            <th>FG Art No</th>
                                            <th>Qty/UOM</th>
                                            <th>UOM</th>
                                            <th>Qty to Issue</th>
                                            <th style="display:none;">Qty Wastage</th>
                                            <th>Qty Used</th>
                                            <th>Qty Adjusted</th>
                                            <th>Produced Qty</th>
                                            <th>Remaining Qty</th>
                                            <th>Unit Price</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @php $lineNumDhoti = 1; @endphp
                                        @if(count($dhotiItems) > 0)
                                            @foreach($dhotiItems as $item)
                                            @php
                                                $rmId = $artRawMaterialIdMap[$item->art_no] ?? null;
                                                $std = $rmId ? ($standardConsumptions[$rmId] ?? null) : null;
                                                $fsCons = $std ? (float)$std->fs_qty : 0;
                                                $hsCons = $std ? (float)$std->hs_qty : 0;
                                                $calcQty = ($fsCons * $jobCard->total_qty_fs) + ($hsCons * $jobCard->total_qty_hs);

                                                $materialName = $artMaterialMap[$item->art_no] ?? ($artMaterialMap[trim($item->art_no ?? '')] ?? $item->art_no);
                                                $locationName = $artLocationMap[$item->art_no] ?? '-';
                                                $poItem = $jobCard->purchaseOrder?->items?->where('art_no', $item->art_no)->first();
                                                $uomName = ($poItem && $poItem->uom) ? $poItem->uom->uom_code : (($poItem && $poItem->rawMaterial && $poItem->rawMaterial->uom) ? $poItem->rawMaterial->uom->uom_code : ($artUomMap[$item->art_no] ?? '-'));
                                                $savedItem = $issueItemMap[$item->id] ?? null;
                                                $unitPrice = (isset($savedItem->unit_price) && $savedItem->unit_price > 0) ? $savedItem->unit_price : ($artPriceMap[$item->art_no] ?? 0);

                                                $displayFgArtNoDhoti = $item->art_no;
                                                if (!empty($item->fg_art_no)) {
                                                    if (str_starts_with(trim($item->fg_art_no), '{')) {
                                                        $decodedFg = json_decode($item->fg_art_no, true);
                                                        $sampleFg = is_array($decodedFg) ? reset($decodedFg) : null;
                                                        $displayFgArtNoDhoti = $sampleFg ? trim(preg_replace('/\s*\b\d+(\s*SIZE)?\b/i', '', $sampleFg)) : $item->art_no;
                                                    } else {
                                                        $displayFgArtNoDhoti = $item->fg_art_no;
                                                    }
                                                }
                                                $defaultQtyDhoti = $savedItem->qty_issue ?? ($savedItem ? $savedItem->qty_used : (($item->mtr > 0) ? $item->mtr : $calcQty));
                                                $issueDhoti = $defaultQtyDhoti;
                                                $usedDhoti = $savedItem->qty_used ?? $defaultQtyDhoti;
                                                $wastageDhoti = $savedItem->qty_wastage ?? 0;
                                                $adjustedDhoti = $savedItem->qty_adjusted ?? 0;
                                                $remainingDhoti = ($issueDhoti + $adjustedDhoti) - $usedDhoti - $wastageDhoti;
                                            @endphp
                                            <tr data-line="{{ $lineNumDhoti }}">
                                                <td>
                                                    @if(strtolower($jobCard->status ?? '') !== 'closed')
                                                    <button type="button" class="btn btn-sm btn-icon edit-item-btn text-primary" data-bs-toggle="modal" data-bs-target="#editItemModal"
                                                        data-store="Dhoti Store"
                                                        data-item="{{ $materialName }}"
                                                        data-art="{{ $displayFgArtNoDhoti }}"
                                                        data-uom="{{ $uomName }}"
                                                        data-qty-issue="{{ $defaultQtyDhoti }}"
                                                        data-matrix-id="{{ $item->id }}"
                                                        data-qty-adjusted="{{ $savedItem->qty_adjusted ?? '0.00' }}"
                                                        data-qty-wastage="{{ $savedItem->qty_wastage ?? '0.00' }}"
                                                        data-qty-used="{{ $savedItem->qty_used ?? $defaultQtyDhoti }}"
                                                        data-produced-qty="{{ $jobCard->grand_total_qty }}"
                                                        data-unit-price="{{ number_format($unitPrice, 2, '.', '') }}"
                                                        data-std-fs="{{ $fsCons }}"
                                                        data-std-hs="{{ $hsCons }}"
                                                        data-calc-qty="{{ $calcQty }}"
                                                        data-category="dhoti"
                                                        title="Edit">
                                                        <i class="ri ri-edit-line"></i>
                                                    </button>
                                                    @endif
                                                </td>
                                                <td>{{ $lineNumDhoti++ }}</td>
                                                <td>Dhoti Store</td>
                                                <td>{{ $locationName }}</td>
                                                <td>
                                                    <div class="fw-bold text-dark">{{ $materialName }}</div>
                                                    @if($fsCons > 0 || $hsCons > 0)
                                                        <div class="small text-muted mt-1" style="font-size: 10px;">
                                                            <span class="badge bg-primary-subtle text-primary border-primary border px-1" style="font-size: 9px;">FS: {{ number_format($fsCons, 2) }}</span>
                                                            <span class="badge bg-success-subtle text-success border-success border px-1" style="font-size: 9px;">HS: {{ number_format($hsCons, 2) }}</span>
                                                        </div>
                                                    @endif
                                                </td>
                                                <td class="fw-bold">
                                                    {{ $displayFgArtNoDhoti }}
                                                    @if($item->stockEntry)
                                                        <br><small class="text-info">{{ $item->stockEntry->stock_entry_no }}</small>
                                                    @endif
                                                </td>
                                                <td class="text-center text-primary fw-bold">{{ $item->mtr > 0 ? number_format($item->mtr, 2) : ($calcQty > 0 ? number_format($calcQty, 2) : '-') }}</td>
                                                <td>{{ $uomName }}</td>
                                                <td class="text-end col-qty-issue">{{ number_format($defaultQtyDhoti, 2) }}</td>
                                                <td class="text-end col-qty-wastage" style="display:none;">{{ number_format($wastageDhoti, 2) }}</td>
                                                <td class="text-center fw-bold col-qty-used">{{ $usedDhoti }}</td>
                                                <td class="text-end col-qty-adjusted">{{ number_format($adjustedDhoti, 2) }}</td>
                                                <td class="text-end col-produced-qty">{{ number_format($jobCard->grand_total_qty, 2) }}</td>
                                                <td class="text-end col-qty-remaining text-success fw-bold">{{ number_format($remainingDhoti, 2, '.', '') }}</td>
                                                <td class="text-end col-unit-price">{{ number_format($unitPrice, 2) }}</td>
                                                <td><span class="badge {{ ($savedItem && $savedItem->qty_used > 0) ? 'bg-label-success' : 'bg-label-info' }} status-badge">{{ ($savedItem && $savedItem->qty_used > 0) ? 'COMPLETED' : 'OPEN' }}</span></td>
                                            </tr>
                                            @endforeach
                                        @else
                                            <tr>
                                                <td colspan="16" class="text-center text-muted py-4 fw-medium">No items found</td>
                                            </tr>
                                        @endif
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<!-- Edit Item Modal -->
<div class="modal fade" id="editItemModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-primary text-white py-3">
                <h5 class="modal-title text-white d-flex align-items-center">
                    <i class="ri ri-edit-circle-line me-2 fs-4"></i> Edit Item Details
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <form id="editItemForm">
                    <input type="hidden" id="modal_row_index">
                    <div class="row g-4 mb-4">
                        <div class="col-md-6">
                            <div class="form-floating form-floating-outline">
                                <input type="text" id="modal_store" class="form-control" readonly placeholder="Store">
                                <label for="modal_store">Store</label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-floating form-floating-outline">
                                <input type="text" id="modal_item" class="form-control" readonly placeholder="Item">
                                <label for="modal_item">Item</label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-floating form-floating-outline">
                                <input type="text" id="modal_art" class="form-control" readonly placeholder="FG Art No">
                                <label for="modal_art">FG Art No</label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-floating form-floating-outline">
                                <input type="text" id="modal_uom" class="form-control" readonly placeholder="UOM">
                                <label for="modal_uom">UOM</label>
                            </div>
                        </div>
                    </div>

                    <div class="p-4 rounded-3 border">
                        <h6 class="mb-4 text-primary fw-bold d-flex align-items-center">
                            <i class="ri ri-calculator-line me-2 fs-5"></i> Issue Quantities & Wastage Calculation
                        </h6>
                        <div class="row g-4">
                            <div class="col-md-3">
                                <div class="form-floating form-floating-outline mb-3">
                                    <input type="number" step="0.01" id="modal_qty_issue" class="form-control bg-white fw-bold" readonly>
                                    <label>Issued</label>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-floating form-floating-outline mb-3">
                                    <input type="number" step="0.01" id="modal_qty_used" class="form-control border-primary" placeholder="Used" min="0">
                                    <label>Used</label>
                                </div>
                            </div>
                            <div class="col-md-3" id="modal_wastage_wrapper">
                                <div class="form-floating form-floating-outline">
                                    <input type="number" step="0.01" id="modal_qty_wastage" class="form-control fw-bold text-danger" placeholder="Wastage" min="0" {{ $isSample ? '' : 'required' }}>
                                    <label>Wastage {{ $isSample ? '' : '*' }}</label>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-floating form-floating-outline">
                                    <input type="number" step="0.01" id="modal_qty_remaining" class="form-control bg-light fw-bold text-success" readonly placeholder="Remaining">
                                    <label>Remaining Stock</label>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-floating form-floating-outline mb-3">
                                    <input type="number" step="0.01" id="modal_qty_adjusted" class="form-control border-primary" placeholder="Adjusted">
                                    <label>Adjusted</label>
                                </div>
                            </div>
                            <div class="col-md-3" id="modal_std_info_wrapper" style="display: none;">
                                <div class="p-2 bg-light rounded border">
                                    <small class="text-muted d-block">Standard Cons.</small>
                                    <span class="fw-bold" id="modal_std_display">-</span>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-floating form-floating-outline">
                                    <input type="number" id="modal_produced_qty" class="form-control bg-light fw-bold" readonly>
                                    <label>Produced Qty</label>
                                </div>
                                <input type="hidden" id="modal_unit_price">
                                <input type="hidden" id="modal_total_cost">
                                <input type="hidden" id="modal_cost_per_pc">
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer border-top p-3">
                <button type="button" class="btn btn-primary px-4" id="updateItemData">
                    <i class="ri ri-checkbox-circle-line me-1"></i> Update Data
                </button>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                    <i class="ri ri-close-line me-1"></i> Close
                </button>
            </div>
        </div>
    </div>
</div>

<style>
    swal2-container {
        z-index: 99999 !important;
    }
</style>
<script>
$(document).ready(function() {
    let currentRow;
    const fsMeter = {{ $jobCard->sleeveMeters->where('sleeve_type', 'Full Sleeve')->first()->meter ?? 0 }};
    const hsMeter = {{ $jobCard->sleeveMeters->where('sleeve_type', 'Half Sleeve')->first()->meter ?? 0 }};
    
    $(document).on('click', '.edit-item-btn', function() {
        const button = $(this);
        currentRow = button.closest('tr');

        const store = button.attr('data-store') || '';
        const item = button.attr('data-item') || '';
        const art = button.attr('data-art') || '';
        const uom = button.attr('data-uom') || '';
        const qtyIssue = parseFloat(button.attr('data-qty-issue')) || 0;
        const rowQty = parseFloat(button.attr('data-row-qty')) || 1;
        const matrixId = button.attr('data-matrix-id');
        
        const fsCons = parseFloat(button.attr('data-std-fs')) || 0;
        const hsCons = parseFloat(button.attr('data-std-hs')) || 0;
        const calcQty = parseFloat(button.attr('data-calc-qty')) || 0;

        $('#modal_row_index').val(matrixId); 
        
        const category = button.attr('data-category') || 'fabric';
        if (category === 'accessory' || category === 'dhoti') {
            $('#modal_wastage_wrapper').hide();
            $('#modal_qty_wastage').val('0.00');
        } else {
            $('#modal_wastage_wrapper').show();
        }

        if (calcQty > 0) {
            $('#modal_std_info_wrapper').show();
            if (category === 'fabric') {
                $('#modal_std_display').html(`Matrix Need: ${calcQty.toFixed(2)} MTR`);
            } else {
                $('#modal_std_display').html(`FS: ${fsCons.toFixed(4)} | HS: ${hsCons.toFixed(4)} <br> Calc: ${calcQty.toFixed(2)}`);
            }
        } else {
            $('#modal_std_info_wrapper').hide();
        }
        
        const qtyAdjusted = button.attr('data-qty-adjusted') || currentRow.find('.col-qty-adjusted').text() || '0.00';
        const qtyWastage = button.attr('data-qty-wastage') || currentRow.find('.col-qty-wastage').text() || '0.00';
        let qtyUsed = button.attr('data-qty-used') || currentRow.find('.col-qty-used').text() || '0.00';
        if ((!parseFloat(qtyUsed) || parseFloat(qtyUsed) === 0) && calcQty > 0) {
            qtyUsed = calcQty;
        }
        const producedQty = button.attr('data-produced-qty') || currentRow.find('.col-produced-qty').text() || '0.00';

        $('#modal_store').val(store);
        $('#modal_item').val(item);
        $('#modal_art').val(art);
        $('#modal_uom').val(uom);
        $('#modal_qty_issue').val(parseFloat(qtyIssue).toFixed(2));
        
        $('#modal_qty_adjusted').val(parseFloat(qtyAdjusted).toFixed(2));
        $('#modal_qty_wastage').val(parseFloat(qtyWastage) > 0 ? parseFloat(qtyWastage).toFixed(2) : '');
        $('#modal_qty_used').val(parseFloat(qtyUsed).toFixed(2));
        $('#modal_produced_qty').val(parseFloat(producedQty).toFixed(2));
        
        const unitPrice = button.attr('data-unit-price') || currentRow.find('.col-unit-price').text() || '0.00';
        $('#modal_unit_price').val(unitPrice);

        calculateAll();
        $('#editItemModal').modal('show');
    });

    function calculateAll(source = 'all') {
        const qtyIssue = parseFloat($('#modal_qty_issue').val()) || 0;
        const qtyAdjusted = parseFloat($('#modal_qty_adjusted').val()) || 0;
        const totalIssuedGlobal = qtyIssue + qtyAdjusted;
        const producedQty = parseFloat($('#modal_produced_qty').val()) || 1;
        let qtyUsed = parseFloat($('#modal_qty_used').val()) || 0;

        const wastage = parseFloat($('#modal_qty_wastage').val()) || 0;
        const remaining = totalIssuedGlobal - qtyUsed - wastage;
        $('#modal_qty_remaining').val(remaining.toFixed(2));

        const unitPrice = parseFloat($('#modal_unit_price').val()) || 0;
        const totalCost = totalIssuedGlobal * unitPrice;
        $('#modal_total_cost').val(totalCost.toFixed(2));

        const costPerPc = producedQty > 0 ? (totalCost / producedQty) : 0;
        $('#modal_cost_per_pc').val(costPerPc.toFixed(2));

        const matrixId = $('#modal_row_index').val();
        const $btn = $('.edit-item-btn').filter(function() { return $(this).attr('data-matrix-id') == matrixId; });
        const calcQty = parseFloat($btn.attr('data-calc-qty')) || 0;
        
        $('#std-cons-warning').remove();
        $('#qty-issued-warning').remove();
        $('#modal-ajax-error').remove();

        if (qtyUsed > qtyIssue) {
            $('#modal_qty_used').addClass('is-invalid');
            $('#modal_qty_used').after(`<div id="qty-issued-warning" class="invalid-feedback d-block" style="font-size: 10px; font-weight: bold;">limit exceds</div>`);
        }

        if (calcQty > 0) {
            if (qtyUsed > (calcQty + 0.001)) {
                $('#modal_qty_used').addClass('is-invalid');
                $('#modal_qty_used').after(`<div id="std-cons-warning" class="invalid-feedback d-block" style="font-size: 10px; font-weight: bold;">Exceeds standard requirement (${calcQty.toFixed(2)}). The remaining will save into remaining stock.</div>`);
            } else if ((qtyUsed + qtyAdjusted) < (calcQty - 0.001)) {
                const shortage = calcQty - (qtyUsed + qtyAdjusted);
                $('#modal_qty_used').after(`<div id="std-cons-warning" class="text-warning d-block" style="font-size: 10px; font-weight: bold;"><i class="ri-error-warning-line"></i> Shortage: ${shortage.toFixed(2)} units below plan.</div>`);
            }
        }
    }

    $('#modal_qty_used, #modal_qty_issue, #modal_qty_adjusted, #modal_qty_wastage, #modal_unit_price').on('input', function() {
        if ($(this).attr('id') === 'modal_qty_wastage' && $(this).val().trim() !== '' && parseFloat($(this).val()) > 0) {
            $('#modal_qty_wastage').removeClass('is-invalid');
            $('#qty-wastage-required-warning').remove();
        }
        if ($(this).attr('id') === 'modal_qty_used' && $(this).val().trim() !== '' && parseFloat($(this).val()) > 0) {
            $('#modal_qty_used').removeClass('is-invalid');
            $('#qty-used-required-warning').remove();
        }
        calculateAll();
    });

    $('#updateItemData').on('click', function() {
        $('#modal-ajax-error').remove();
        if (currentRow) {
            const matrixId = $('#modal_row_index').val();
            const adj = $('#modal_qty_adjusted').val();
            const was = $('#modal_qty_wastage').val();
            const use = $('#modal_qty_used').val();
            const pro = $('#modal_produced_qty').val();

            $('#modal_qty_used, #modal_qty_wastage').removeClass('is-invalid');
            $('#qty-used-required-warning, #qty-wastage-required-warning').remove();

            if (use.trim() === '' || parseFloat(use) <= 0) {
                $('#modal_qty_used').addClass('is-invalid');
                $('#modal_qty_used').after(`<div id="qty-used-required-warning" class="invalid-feedback d-block" style="font-size: 10px; font-weight: bold;">Qty used is required</div>`);
                return false;
            }

            const isSampleJobCard = {{ $isSample ? 'true' : 'false' }};
            const $btnRef = $('.edit-item-btn').filter(function() { return $(this).attr('data-matrix-id') == matrixId; });
            const itemCategory = $btnRef.attr('data-category') || 'fabric';
            if (!isSampleJobCard && itemCategory !== 'accessory' && itemCategory !== 'dhoti' && $('#modal_wastage_wrapper').is(':visible')) {
                if (was === null || was === undefined || was.trim() === '' || isNaN(parseFloat(was)) || parseFloat(was) <= 0) {
                    $('#modal_qty_wastage').addClass('is-invalid');
                    $('#modal_qty_wastage').after(`<div id="qty-wastage-required-warning" class="invalid-feedback d-block" style="font-size: 10px; font-weight: bold;">This field is required</div>`);
                    $('#modal_qty_wastage').focus();
                    return false;
                }
            }

            const qtyIssue = parseFloat($('#modal_qty_issue').val()) || 0;
            const qtyAdjustedVal = parseFloat(adj) || 0;
            const wastageVal = parseFloat(was) || 0;
            if ((parseFloat(use) + wastageVal) > (qtyIssue + qtyAdjustedVal)) {
                $('#modal_qty_used').addClass('is-invalid');
                if ($('#qty-issued-warning').length === 0) {
                    $('#modal_qty_used').after(`<div id="qty-issued-warning" class="invalid-feedback d-block" style="font-size: 10px; font-weight: bold;">limit exceeds</div>`);
                }
                Swal.fire({
                    icon: 'warning',
                    title: 'Limit Exceeded',
                    text: 'Total (Used + Wastage) quantity cannot be greater than issued + adjusted quantity.',
                    confirmButtonColor: '#6200ee'
                });
                return false;
            }

            const calcQty = parseFloat($btnRef.attr('data-calc-qty')) || 0;

            if (calcQty > 0 && parseFloat(use) > (calcQty + 0.001)) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Requirement Exceeded',
                    html: `Used quantity (<b>${use}</b>) exceeds the standard requirement (<b>${calcQty.toFixed(2)}</b>).<br><br>Please enter <b>${calcQty.toFixed(2)}</b> in <b>Used</b> and the remaining will save into remaining stock.`,
                    confirmButtonColor: '#6200ee'
                });
                return false;
            }

            /* const totalRecorded = parseFloat(use) + parseFloat(adj);
            if (calcQty > 0 && totalRecorded < (calcQty - 0.001)) {
                const deficit = (calcQty - totalRecorded).toFixed(2);
                Swal.fire({
                    icon: 'question',
                    title: 'Shortage Detected',
                    html: `You are <b>${deficit}</b> units below the plan.<br><br>Would you like to automatically move this to the <b>Adjusted</b> field and save?`,
                    showCancelButton: true,
                    confirmButtonText: 'Yes, Fix & Save',
                    cancelButtonText: 'No, I\'ll fix it',
                    confirmButtonColor: '#6200ee',
                    cancelButtonColor: '#757575'
                }).then((result) => {
                    if (result.isConfirmed) {
                        const newAdj = (parseFloat(adj) + parseFloat(deficit)).toFixed(2);
                        $('#modal_qty_adjusted').val(newAdj);
                        calculateAll();
                        $('#updateItemData').click();
                    }
                });
                return false;
            } */
            
            let formData = {};
            formData['_token'] = '{{ csrf_token() }}';
            formData['items'] = {};
            formData['items'][matrixId] = {
                'qty_issue': $('#modal_qty_issue').val(),
                'qty_adjusted': adj,
                'qty_wastage': (was && was.trim() !== '') ? was : '0.00',
                'qty_used': use,
                'balance': $('#modal_qty_remaining').val(),
                'produced_qty': pro,
                'unit_price': $('#modal_unit_price').val(),
                'total_cost': $('#modal_total_cost').val(),
                'is_manual_price': 0
            };

            const btn = $(this);
            const originalText = btn.html();
            btn.prop('disabled', true).html('<i class="ri ri-loader-4-line ri-spin me-1"></i> Saving...');

            $.ajax({
                url: "{{ route('job_card_entries.issue_items', $jobCard->id) }}",
                type: 'POST',
                data: formData,
                success: function(response) {
                    if(response.success) {
                        currentRow.find('.col-qty-issue').text((parseFloat($('#modal_qty_issue').val()) || 0).toFixed(2));
                        currentRow.find('.col-qty-adjusted').text((parseFloat(adj) || 0).toFixed(2));
                        currentRow.find('.col-qty-wastage').text((parseFloat(was) || 0).toFixed(2));
                        currentRow.find('.col-qty-used').text((parseFloat(use) || 0).toFixed(2));
                        currentRow.find('.col-produced-qty').text(pro);
                        
                        const issue_val = parseFloat($('#modal_qty_issue').val()) || 0;
                        const adj_val = parseFloat(adj) || 0;
                        const use_val = parseFloat(use) || 0;
                        const was_val = parseFloat(was) || 0;
                        const rem_val = (issue_val + adj_val) - use_val - was_val;
                        currentRow.find('.col-qty-remaining').text(rem_val.toFixed(2));

                        if (response.updated_items && response.updated_items[matrixId]) {
                            var itemData = response.updated_items[matrixId];
                            currentRow.find('.col-unit-price').text(parseFloat(itemData.unit_price).toFixed(2));
                            // currentRow.find('.col-total-cost').text(parseFloat(itemData.total_cost).toFixed(2));
                            // currentRow.find('.col-cost-per-pc').text(parseFloat(itemData.cost_per_pc).toFixed(2));
                            currentRow.find('.status-badge').removeClass('bg-label-info').addClass('bg-label-success').text('COMPLETED');
                            
                            if (itemData.id) {
                                 const printUrl = "{{ url('job_card_entries/barcode-matrix') }}/" + itemData.id;
                                 currentRow.find('.print-barcode-btn').attr('href', printUrl).removeClass('d-none');
                             }

                            if (response.total_price !== undefined) {
                                $('#summary-price-fs').text(parseFloat(response.total_price).toLocaleString(undefined, {minimumFractionDigits: 2}));
                            }

                          $('#editItemModal').modal('hide');
                        }

                        const editBtn = currentRow.find('.edit-item-btn');
                        editBtn.attr('data-qty-adjusted', adj);
                        editBtn.attr('data-qty-wastage', (was && was.trim() !== '') ? was : '0.00');
                        editBtn.attr('data-qty-used', use);
                        editBtn.attr('data-produced-qty', pro);

                        $('.edit-item-btn').each(function() {
                            const btn = $(this);
                            if (btn.attr('data-matrix-id') == matrixId) {
                                btn.attr('data-other-usage', use);
                            }
                        });

                        currentRow.addClass('table-success');
                        setTimeout(() => currentRow.removeClass('table-success'), 1000);

                        Swal.fire({
                            icon: 'success',
                            title: 'Success',
                            text: response.message || 'Item updated successfully',
                            timer: 2000,
                            showConfirmButton: false
                        });
                    } else {
                        if (response.error_type === 'missing_prices' && response.missing_prices && response.missing_prices.length > 0) {
                            let messageHtml = '';
                            response.missing_prices.forEach(function(missing) {
                                let sizeDetails = missing.size ? ` - <span class="badge bg-danger">Missing Size: ${missing.size}</span>` : '';
                                messageHtml += `<li class="mb-2"><b>${missing.item_name}</b> (Code: ${missing.finished_item_code}, Art: ${missing.art_no})${sizeDetails}</li>`;
                            });
                            $('#modalMissingPricesList').html(messageHtml);
                            $('#editItemModal').modal('hide');
                            
                            setTimeout(function() {
                                $('#missingPricesModal').modal('show');
                            }, 500);
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: 'Error',
                                text: response.message || 'Failed to update item',
                                confirmButtonColor: '#d33'
                            });
                        }
                    }
                },
                error: function(xhr) {
                    let errorMessage = 'An unexpected error occurred.';
                    
                    if (xhr.responseJSON && xhr.responseJSON.message) {
                        errorMessage = xhr.responseJSON.message;
                    } else if (xhr.statusText) {
                        errorMessage = xhr.statusText;
                    }
                    
                    $('#modal-ajax-error').remove();
                    $('#modal_qty_used').addClass('is-invalid');
                    $('#modal_qty_used').closest('.form-floating').after(`<div id="modal-ajax-error" class="text-danger mt-1 small fw-bold"><i class="ri ri-error-warning-line me-1"></i>${errorMessage}</div>`);
                },
                complete: function() {
                    btn.prop('disabled', false).html(originalText);
                }
            });
        }
    });
     $(document).on('keypress', '#modal_qty_used, #modal_qty_wastage, #modal_qty_adjusted', function (e) {
        if (e.which === 45 || e.which === 43) {
            e.preventDefault();
        }
    });

    $(document).on('click', '.batch-print-link', function(e) {
        e.preventDefault();
        const mode = $('input[name="modal_batch_qty_mode"]:checked').val() || 'matrix_qty';
        const baseUrl = $(this).attr('data-base-url');
        if (baseUrl) {
            window.open(baseUrl + '&qty_mode=' + encodeURIComponent(mode), '_blank');
        }
    });

});
</script>

<!-- Missing Prices Modal -->
<div class="modal fade" id="missingPricesModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-danger p-3">
                <h5 class="modal-title text-white"><i class="ri ri-error-warning-line me-1"></i> Attention: Missing Pricing</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <p class="mb-3">The following items generated by this Job Card do not have their pricing set up in the <b>Item Prices</b> master. Please add them.</p>
                <ul class="mb-0" id="modalMissingPricesList">
                </ul>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Bulk Barcode Print Modal -->
<div class="modal fade" id="bulkBarcodePrintModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-dark text-white p-3" style="background: #2b2c40 !important;">
                <h5 class="modal-title text-white mb-0">
                    <i class="ri ri-printer-fill me-2 text-warning"></i> Bulk Barcode Printing by Size & Sleeve
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 bg-light-subtle">
                <div class="alert alert-info border-info border-dashed py-2 px-3 mb-3 d-flex align-items-center">
                    <i class="ri ri-information-line fs-4 me-2"></i>
                    <div class="small">
                        Click on any <strong>Size & Sleeve</strong> card below to print all matching Art Numbers of that size in a continuous thermal roll / sheet (one after another).
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-3 p-2 px-3 bg-white rounded border">
                    <span class="fw-bold text-dark small"><i class="ri ri-file-copy-line me-1 text-primary"></i> Label Copies Mode:</span>
                    <div class="d-flex gap-3">
                        <div class="form-check form-check-inline mb-0">
                            <input class="form-check-input" type="radio" name="modal_batch_qty_mode" id="qty_mode_matrix" value="matrix_qty" checked>
                            <label class="form-check-label small fw-semibold text-dark" for="qty_mode_matrix">Exact Matrix Qty (All Pieces)</label>
                        </div>
                        <div class="form-check form-check-inline mb-0">
                            <input class="form-check-input" type="radio" name="modal_batch_qty_mode" id="qty_mode_single" value="single">
                            <label class="form-check-label small fw-semibold text-dark" for="qty_mode_single">1 Label Per Art No (Sample / Catalog)</label>
                        </div>
                    </div>
                </div>

                <!-- Nav Tabs for Formats -->
                <ul class="nav nav-pills nav-fill mb-4" id="bulkPrintTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active fw-bold py-2 border" id="tab-square-btn" data-bs-toggle="pill" data-bs-target="#tab-square" type="button" role="tab">
                            <i class="ri ri-layout-grid-line me-1 text-warning"></i> 45x45 Sticker
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link fw-bold py-2 border" id="tab-tag-btn" data-bs-toggle="pill" data-bs-target="#tab-tag" type="button" role="tab">
                            <i class="ri ri-price-tag-3-line me-1 text-primary"></i> Price Tag (45x85)
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link fw-bold py-2 border" id="tab-sticker-btn" data-bs-toggle="pill" data-bs-target="#tab-sticker" type="button" role="tab">
                            <i class="ri ri-sticky-note-line me-1 text-info"></i> Price Sticker (50x70)
                        </button>
                    </li>
                </ul>

                <div class="tab-content" id="bulkPrintTabContent">
                    <!-- Tab 1: Square 45x45 -->
                    <div class="tab-pane fade show active" id="tab-square" role="tabpanel">
                        <h6 class="fw-bold text-dark mb-3"><i class="ri ri-arrow-right-circle-line me-1 text-warning"></i> Select Size & Sleeve to Print 45x45 Stickers:</h6>
                        <div class="row g-3">
                            @forelse($sizeSleeveOptions ?? [] as $opt)
                                <div class="col-md-6 col-lg-4">
                                    <a href="#" 
                                       data-base-url="{{ route('job_card_entries.batch_print_label', $jobCard->id) }}?size={{ urlencode($opt['size']) }}&sleeve={{ urlencode($opt['sleeve']) }}&format=square" 
                                       class="btn btn-outline-warning w-100 text-start p-3 bg-white shadow-sm border d-flex justify-content-between align-items-center batch-print-link">
                                        <div>
                                            <div class="fw-bold text-dark fs-6">{{ $opt['label'] }}</div>
                                            <small class="text-muted">{{ $opt['sleeve'] == 'F/S' ? 'Full Sleeve' : 'Half Sleeve' }}</small>
                                        </div>
                                        <div class="text-end">
                                            <span class="badge bg-warning text-dark fw-bold d-block mb-1">{{ $opt['art_count'] }} Arts</span>
                                            <small class="text-muted" style="font-size: 11px;">{{ number_format($opt['total_qty'], 0) }} pcs</small>
                                        </div>
                                    </a>
                                </div>
                            @empty
                                <div class="col-12 text-center text-muted py-4">No matrix sizes found for this Job Card.</div>
                            @endforelse
                        </div>
                    </div>

                    <!-- Tab 2: Tag -->
                    <div class="tab-pane fade" id="tab-tag" role="tabpanel">
                        <h6 class="fw-bold text-dark mb-3"><i class="ri ri-arrow-right-circle-line me-1 text-primary"></i> Select Size & Sleeve to Print Price Tags:</h6>
                        <div class="row g-3">
                            @forelse($sizeSleeveOptions ?? [] as $opt)
                                <div class="col-md-6 col-lg-4">
                                    <a href="#" 
                                       data-base-url="{{ route('job_card_entries.batch_print_label', $jobCard->id) }}?size={{ urlencode($opt['size']) }}&sleeve={{ urlencode($opt['sleeve']) }}&format=tag" 
                                       class="btn btn-outline-primary w-100 text-start p-3 bg-white shadow-sm border d-flex justify-content-between align-items-center batch-print-link">
                                        <div>
                                            <div class="fw-bold text-dark fs-6">{{ $opt['label'] }}</div>
                                            <small class="text-muted">{{ $opt['sleeve'] == 'F/S' ? 'Full Sleeve' : 'Half Sleeve' }}</small>
                                        </div>
                                        <div class="text-end">
                                            <span class="badge bg-primary text-white fw-bold d-block mb-1">{{ $opt['art_count'] }} Arts</span>
                                            <small class="text-muted" style="font-size: 11px;">{{ number_format($opt['total_qty'], 0) }} pcs</small>
                                        </div>
                                    </a>
                                </div>
                            @empty
                                <div class="col-12 text-center text-muted py-4">No matrix sizes found for this Job Card.</div>
                            @endforelse
                        </div>
                    </div>

                    <!-- Tab 3: Sticker -->
                    <div class="tab-pane fade" id="tab-sticker" role="tabpanel">
                        <h6 class="fw-bold text-dark mb-3"><i class="ri ri-arrow-right-circle-line me-1 text-info"></i> Select Size & Sleeve to Print Price Stickers:</h6>
                        <div class="row g-3">
                            @forelse($sizeSleeveOptions ?? [] as $opt)
                                <div class="col-md-6 col-lg-4">
                                    <a href="#" 
                                       data-base-url="{{ route('job_card_entries.batch_print_label', $jobCard->id) }}?size={{ urlencode($opt['size']) }}&sleeve={{ urlencode($opt['sleeve']) }}&format=sticker" 
                                       class="btn btn-outline-info w-100 text-start p-3 bg-white shadow-sm border d-flex justify-content-between align-items-center batch-print-link">
                                        <div>
                                            <div class="fw-bold text-dark fs-6">{{ $opt['label'] }}</div>
                                            <small class="text-muted">{{ $opt['sleeve'] == 'F/S' ? 'Full Sleeve' : 'Half Sleeve' }}</small>
                                        </div>
                                        <div class="text-end">
                                            <span class="badge bg-info text-white fw-bold d-block mb-1">{{ $opt['art_count'] }} Arts</span>
                                            <small class="text-muted" style="font-size: 11px;">{{ number_format($opt['total_qty'], 0) }} pcs</small>
                                        </div>
                                    </a>
                                </div>
                            @empty
                                <div class="col-12 text-center text-muted py-4">No matrix sizes found for this Job Card.</div>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-white">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

@endsection

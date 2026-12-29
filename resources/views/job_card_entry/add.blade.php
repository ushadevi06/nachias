@extends('layouts.common')
@section('title', ($jobCard ? 'Edit Job Card' : 'Add Job Card') . ' - ' . env('WEBSITE_NAME'))
@use('App\Models\StockEntry')
@section('content')

    @php
        $matrixRows = old('article_matrix', $jobCard ? $jobCard->fabricDetails->filter(fn($f) => empty($f->is_additional))->values()->toArray() : []);
        $matrixItems = old('matrix_items', $jobCard ? $jobCard->cuttingSizeRatios->toArray() : []);

        $dynamicSizes = [];
        foreach ($matrixItems as $item) {
            if (!empty($item['size'])) {
                $dynamicSizes[] = $item['size'];
            }
        }

        $sizes = !empty($dynamicSizes) ? array_values(array_unique($dynamicSizes)) : ['36', '38', '40', '42', '44'];
        sort($sizes, SORT_NUMERIC);
        $ratios = [];
        foreach ($sizes as $s) {
            $found = false;
            foreach ($matrixItems as $item) {
                if (($item['size'] ?? '') == $s) {
                    $ratios[] = $item['ratio'] ?? '';
                    $found = true;
                    break;
                }
            }
            if (!$found)
                $ratios[] = '';
        }

        $fabrics = old('fabrics', $jobCard ? $jobCard->fabricDetails->filter(fn($f) => empty($f->is_additional))->values()->toArray() : []);

        $activeFs = [];
        $activeHs = [];
        foreach ($matrixItems as $item) {
            $s = $item['size'] ?? '';
            if ($s) {
                if ((float) ($item['qty_fs'] ?? 0) > 0)
                    $activeFs[] = $s;
                if ((float) ($item['qty_hs'] ?? 0) > 0)
                    $activeHs[] = $s;
            }
        }

        $activeFs = array_values(array_unique($activeFs));
        sort($activeFs, SORT_NUMERIC);
        $activeHs = array_values(array_unique($activeHs));
        sort($activeHs, SORT_NUMERIC);

        $processGroupName = strtoupper(old('process_group_display', $jobCard && $jobCard->processGroup ? $jobCard->processGroup->name : ''));
        $hasFS = empty($processGroupName) || str_contains($processGroupName, 'F/S') || str_contains($processGroupName, 'FULL');
        $hasHS = empty($processGroupName) || str_contains($processGroupName, 'H/S') || str_contains($processGroupName, 'HALF');

        $showMatrix = $jobCard || !empty(old('article_matrix')) || !empty($activeFs) || !empty($activeHs);
        $hasPo = $jobCard || !empty(old('purchase_order_id'));

        $existingImages = $jobCard ? $jobCard->images : collect();
        $grnImageMap = $grnImageMap ?? [];
    @endphp
    <div class="container-xxl section-padding">
        <div class="row">
            <div class="col-lg-12">
                <form action="{{ url('job_card_entries/add/' . ($jobCard ? $jobCard->id : '')) }}" method="POST" class="common-form" id="job-card-form" enctype="multipart/form-data" autocomplete="off">
                    @csrf
                    <div class="col-lg-12">
                        @include('flash_messages')
                    </div>
                    <div class="card mb-4">
                        <div class="card-body">
                            <div class="card-header-box">
                                <h4>{{ $jobCard ? 'Edit' : 'Add' }} Job Card Entry</h4>
                            </div>
                            <div class="row g-4">   
                                <div class="col-md-6 col-xl-4">
                                    <div class="form-floating form-floating-outline">
                                        <select id="brand" name="brand_id" class="form-select select2" data-placeholder="Select Brand">
                                            <option value="">Select Brand</option>
                                            @foreach($brands as $brand)
                                                <option value="{{ $brand->id }}" {{ (old('brand_id', $jobCard ? $jobCard->brand_id : '') == $brand->id) ? 'selected' : '' }}>{{ $brand->brand_name }} ({{ $brand->code }})</option>
                                            @endforeach
                                        </select>
                                        <label for="brand">Brand * </label>
                                    </div>
                                    @error('brand_id') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                                <div class="col-md-6 col-xl-4">
                                    <div class="form-floating form-floating-outline">
                                        <input type="text" class="form-control" id="job_card_no" placeholder="Enter Job Card Number" name="job_card_no" value="{{ old('job_card_no', $jobCard ? $jobCard->job_card_no : '') }}">
                                        <label for="job_card_no">Job Card Number * </label>
                                    </div>
                                    @error('job_card_no') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                                <div class="col-md-6 col-xl-4" style="position: relative;">
                                    <div class="input-group">
                                        <div class="form-floating form-floating-outline" style="position: relative;">
                                            <input type="text" id="stock_entry_search" class="form-control" style="padding-right: 68px;" placeholder="Type Stock Entry No or Material Name" autocomplete="off" {{ (isset($isFgConverted) && $isFgConverted) ? 'readonly' : '' }}>
                                            <label for="stock_entry_search">Type Stock Entry No or Material Name *</label>
                                            <button type="button" id="stock-count-toggle" class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1 position-absolute top-50 end-0 translate-middle-y me-2 py-1 px-2" style="z-index: 5; font-size: 11px; border-radius: 20px;" title="View / Remove Selected Stock Entries">
                                                <i class="ri ri-stack-line" style="font-size: 13px;"></i>
                                                <span id="stock-selected-count" class="fw-bold">0</span>
                                            </button>
                                        </div>
                                    </div>
                                    <div id="stock-entry-popover" class="card shadow-lg border" style="display: none; position: absolute; left: 12px; right: 12px; top: calc(100% + 4px); z-index: 1055; border-radius: 10px;">
                                        <div class="card-header py-2 px-3 d-flex align-items-center justify-content-between bg-light" style="border-radius: 10px 10px 0 0;">
                                            <span class="small fw-bold text-primary">Selected Stock Entries (<span id="stock-popover-count">0</span>)</span>
                                            <button type="button" class="btn-close" id="stock-popover-close" style="font-size: 10px;" aria-label="Close"></button>
                                        </div>
                                        <div class="card-body p-2" style="max-height: 260px; overflow-y: auto;">
                                            <div id="stock-entry-tags" class="d-flex flex-column gap-1"></div>
                                        </div>
                                    </div>
                                    <div id="fabric-validation-error" class="text-danger small fw-bold mt-2" style="display: none;"></div>
                                    <div id="stock-entry-hidden-inputs">
                                        @php
                                            $rawOldStockEntryIds = old('stock_entry_ids', $jobCard ? $jobCard->stock_entry_ids : []);

                                            if (is_string($rawOldStockEntryIds)) {
                                                $decoded = json_decode($rawOldStockEntryIds, true);
                                                $oldStockEntryIds = is_array($decoded) ? $decoded : [];
                                            } else {
                                                $oldStockEntryIds = is_array($rawOldStockEntryIds) ? $rawOldStockEntryIds : [];
                                            }
                                        @endphp
                                        @if(!empty($oldStockEntryIds))
                                            @foreach($oldStockEntryIds as $seId)
                                                <input type="hidden" name="stock_entry_ids[]" value="{{ $seId }}">
                                            @endforeach
                                        @endif
                                    </div>
                                    @error('stock_entry_ids') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                                @php
                                    $initialEntries = [];
                                    if (!empty($oldStockEntryIds)) {
                                        $rawIds = $oldStockEntryIds;
                                        $seIds = [];
                                        $filters = [];
                                        foreach ($rawIds as $combinedId) {
                                            if (is_string($combinedId) && strpos($combinedId, '::') !== false) {
                                                list($seId, $target) = explode('::', $combinedId, 2);
                                                $seIds[] = $seId;
                                                if (strpos($target, '|') !== false) {
                                                    list($type, $val) = explode('|', $target, 2);
                                                    $filters[$seId][] = ['type' => $type, 'val' => $val, 'combined' => $combinedId];
                                                }
                                            } else {
                                                $seIds[] = $combinedId;
                                            }
                                        }

                                        if (!empty($seIds)) {
                                            $issuedQtys = [];
                                            if ($jobCard) {
                                                $issuedQtys = \App\Models\JobCardIssueItem::where('job_card_entry_id', $jobCard->id)->with('fabricDetail')->get()
                                                    ->groupBy(function ($item) {
                                                        return $item->fabricDetail->art_no ?? '';
                                                    })->map(function ($items) {
                                                        return $items->sum('qty_issue');
                                                    })->toArray();
                                            }

                                            $stockEntries = StockEntry::with('stockEntryItems.rawMaterial', 'stockEntryItems.uom')->whereIn('id', array_unique($seIds))->get();
                                            $allSeiIds = $stockEntries->flatMap(fn($se) => $se->stockEntryItems->pluck('id'))->all();
                                            $priorShortages = \App\Services\FabricStockAdjustmentService::getPriorShortagesByStockItemIds($allSeiIds);

                                            foreach ($stockEntries as $se) {
                                                if (!isset($filters[$se->id])) {
                                                    $names = [];
                                                    $qtys = [];
                                                    $artNos = [];
                                                    $addedIssuedForArt = [];
                                                    foreach ($se->stockEntryItems as $item) {
                                                        if ($item->art_no && !in_array($item->art_no, $artNos)) {
                                                            $artNos[] = $item->art_no;
                                                        }
                                                        $name = 'Unknown';
                                                        if ($item->raw_material_id && $item->rawMaterial) {
                                                            $name = $item->rawMaterial->name;
                                                        } elseif ($item->item_id && $item->item) {
                                                            $name = $item->item->name;
                                                        } elseif ($item->art_no) {
                                                            $name = $item->art_no;
                                                        }

                                                        if (!in_array($name, $names)) {
                                                            $names[] = $name;
                                                        }
                                                        $uom = $item->uom->uom_code ?? '';
                                                        $shortage = (float) ($priorShortages[$item->id] ?? 0.0);
                                                        $netQty = max(0, (float) $item->qty_in - (float) ($item->qty_out ?? 0) - $shortage);
                                                        $artKey = $item->art_no ?? '';
                                                        if ($artKey !== '' && !isset($addedIssuedForArt[$artKey])) {
                                                            $netQty += (float) ($issuedQtys[$artKey] ?? 0);
                                                            $addedIssuedForArt[$artKey] = true;
                                                        }

                                                        if (!isset($qtys[$uom])) {
                                                            $qtys[$uom] = 0;
                                                        }
                                                        $qtys[$uom] += $netQty;
                                                    }
                                                    $nameStr = implode(', ', $names);
                                                    $artNoStr = implode(', ', $artNos);
                                                    $qtyStrs = [];
                                                    foreach ($qtys as $uom => $qty) {
                                                        $qtyStrs[] = round($qty, 3) . ' ' . $uom;
                                                    }
                                                    $initialEntries[] = [
                                                        'id' => $se->id,
                                                        'text' => $se->stock_entry_no . ($artNoStr ? ' | ' . $artNoStr : '') . ' | ' . $nameStr . ' | Qty: ' . implode(', ', $qtyStrs),
                                                    ];
                                                } else {
                                                    $addedCombos = [];
                                                    foreach ($filters[$se->id] as $f) {
                                                        if (in_array($f['combined'], $addedCombos))
                                                            continue;

                                                        $name = 'Unknown';
                                                        $artNo = '';
                                                        $uom = '';
                                                        $netQty = 0;
                                                        $addedIssuedForArt = [];
                                                        foreach ($se->stockEntryItems as $item) {
                                                            $match = false;
                                                            if ($f['type'] === 'rm' && $item->raw_material_id == $f['val']) {
                                                                $name = $item->rawMaterial->name ?? 'Unknown';
                                                                $artNo = $item->art_no;
                                                                $match = true;
                                                            }
                                                            if ($f['type'] === 'item' && $item->item_id == $f['val']) {
                                                                $name = $item->item->name ?? 'Unknown';
                                                                $artNo = $item->art_no;
                                                                $match = true;
                                                            }
                                                            if ($f['type'] === 'art' && $item->art_no == $f['val']) {
                                                                $name = $item->rawMaterial->name ?? ($item->item->name ?? $item->art_no);
                                                                $artNo = $item->art_no;
                                                                $match = true;
                                                            }

                                                            if ($match) {
                                                                $uom = $item->uom->uom_code ?? '';
                                                                $shortage = (float) ($priorShortages[$item->id] ?? 0.0);
                                                                $netQty += max(0, (float) $item->qty_in - (float) ($item->qty_out ?? 0) - $shortage);
                                                                $artKey = $item->art_no ?? '';
                                                                if ($artKey !== '' && !isset($addedIssuedForArt[$artKey])) {
                                                                    $netQty += (float) ($issuedQtys[$artKey] ?? 0);
                                                                    $addedIssuedForArt[$artKey] = true;
                                                                }
                                                            }
                                                        }
                                                        $initialEntries[] = [
                                                            'id' => $f['combined'],
                                                            'text' => $se->stock_entry_no . ($artNo ? ' | ' . $artNo : '') . ' | ' . $name . ' | Qty: ' . round($netQty, 3) . ' ' . $uom
                                                        ];
                                                        $addedCombos[] = $f['combined'];
                                                    }
                                                }
                                            }
                                        }
                                    }
                                @endphp
                                <script>
                                    window._initialStockEntries = @json($initialEntries);
                                </script>
                                <input type="hidden" name="purchase_order_id" value="{{ old('purchase_order_id', $jobCard ? $jobCard->purchase_order_id : '') }}">
                                <input type="hidden" name="fabric_type_id" id="fabric_type_id" value="{{ old('fabric_type_id', $jobCard ? $jobCard->fabric_type_id : '') }}">
                                <input type="hidden" name="sleeve_instances" id="sleeve_instances_json" value="{{ old('sleeve_instances', ($jobCard && $jobCard->sleeve_instances) ? json_encode($jobCard->sleeve_instances) : '[]') }}">
                                <div class="col-md-6 col-xl-4">
                                    <div class="form-floating form-floating-outline">
                                        <select id="plant" name="service_provider_id" class="form-select select2" data-placeholder="Select Plant">
                                            <option value="">Select Plant</option>
                                            @foreach($plants as $plant)
                                                <option value="{{ $plant->id }}" {{ (old('service_provider_id', $jobCard ? $jobCard->service_provider_id : '') == $plant->id) ? 'selected' : '' }}>
                                                    {{ $plant->name }} ({{ $plant->code }})
                                                </option>
                                            @endforeach
                                        </select>
                                        <label for="plant">Plant *</label>
                                    </div>
                                    @error('service_provider_id') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                                <div class="col-md-6 col-xl-4">
                                    <div class="form-floating form-floating-outline">
                                        <select id="issue_store" name="issue_store_id" class="form-select select2" data-placeholder="Select Issue Store">
                                            <option value="">Select Issue Store</option>
                                            @foreach($storeTypes as $st)
                                                <option value="{{ $st->id }}" {{ (old('issue_store_id', $jobCard ? $jobCard->issue_store_id : '') == $st->id) ? 'selected' : '' }}>
                                                    {{ $st->store_type_name }}
                                                </option>
                                            @endforeach
                                        </select>
                                        <label for="issue_store">Issue Store *</label>
                                    </div>
                                    @error('issue_store_id') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                                <div class="col-md-6 col-xl-4">
                                    <label class="mb-2">Washing</label>
                                    <div class="d-flex gap-3">
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="washing" id="washing_yes" value="Yes" {{ (old('washing', $jobCard ? $jobCard->washing : '') == 'Yes') ? 'checked' : '' }}>
                                            <label class="form-check-label" for="washing_yes">Yes</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="washing" id="washing_no" value="No" {{ (old('washing', $jobCard ? $jobCard->washing : 'No') == 'No') ? 'checked' : '' }}>
                                            <label class="form-check-label" for="washing_no">No</label>
                                        </div>
                                    </div>
                                    @error('washing') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                                <div class="col-md-6 col-xl-4">
                                    <div class="form-floating form-floating-outline">
                                        <input type="text" class="form-control" id="jc_issue_date" placeholder="Enter Issue Date" name="issue_date" value="{{ $jobCard && $jobCard->job_card_date ? date('d-m-Y', strtotime($jobCard->job_card_date)) : date('d-m-Y') }}" readonly style="background-color: #f8f9fa; cursor: not-allowed;" />
                                        <label for="jc_issue_date">Issue Date * </label>
                                    </div>
                                    @error('issue_date') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                                <div class="col-md-6 col-xl-4">
                                    <div class="form-floating form-floating-outline">
                                        <input type="text" class="form-control form-control delivery_date" placeholder="Enter Delivery Date" name="delivery_date" value="{{ old('delivery_date', $jobCard ? date('d-m-Y', strtotime($jobCard->delivery_date)) : '') }}" />
                                        <label for="delivery_date">Delivery Date * </label>
                                    </div>
                                    @error('delivery_date') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                                <div class="col-md-6 col-xl-4">
                                    <div class="form-floating form-floating-outline">
                                        <input type="text" class="form-control" id="no_of_days_display" placeholder="No of Days" readonly value="{{ old('no_of_days', $jobCard ? $jobCard->no_of_days : '') }}">
                                        <input type="hidden" name="no_of_days" id="no_of_days" value="{{ old('no_of_days', $jobCard ? $jobCard->no_of_days : '') }}">
                                        <label for="no_of_days_display">No of Days (Auto)</label>
                                    </div>
                                </div>
                                <div class="col-md-6 col-xl-4">
                                    <div class="form-floating form-floating-outline">
                                        <select class="form-select select2 text-center" id="width" name="width" data-placeholder="Select Width">
                                            <option value="">Select Width</option>
                                            @foreach($fabricSizes as $fs)
                                                <option value="{{ $fs->id }}" {{ old('width', $jobCard ? $jobCard->width : '') == $fs->id ? 'selected' : '' }}>{{ $fs->width }}</option>
                                            @endforeach
                                        </select>
                                        <label for="width">Width *</label>
                                    </div>
                                    @error('width') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                                <input type="hidden" id="total_qty_fs" name="total_qty_fs" value="{{ old('total_qty_fs', $jobCard ? $jobCard->total_qty_fs : '') }}">
                                <input type="hidden" id="total_qty_hs" name="total_qty_hs" value="{{ old('total_qty_hs', $jobCard ? $jobCard->total_qty_hs : '') }}">
                                <div class="col-md-6 col-xl-4">
                                    <div class="form-floating form-floating-outline">
                                        <select id="season" name="season_id" class="form-select select2" data-placeholder="Select Season Code">
                                            <option value="">Select Season Code</option>
                                            @foreach($seasons as $season)
                                                <option value="{{ $season->id }}" {{ (old('season_id', $jobCard ? $jobCard->season_id : '') == $season->id) ? 'selected' : '' }}>{{ $season->name }}({{ $season->season_code }})
                                                </option>
                                            @endforeach
                                        </select>
                                        <label for="season">Season Code *</label>
                                    </div>
                                    @error('season_id') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                                <div class="col-md-6 col-xl-4">
                                    <div class="form-floating form-floating-outline">
                                        <select id="receipt_store_id" name="receipt_store_id" class="form-select select2" data-placeholder="Select Receipt Store">
                                            <option value="">Select Receipt Store</option>
                                            @foreach($storeTypes as $st)
                                                <option value="{{ $st->id }}" {{ (old('receipt_store_id', $jobCard ? $jobCard->receipt_store_id : '') == $st->id) ? 'selected' : '' }}>{{ $st->store_type_name }}</option>
                                            @endforeach
                                        </select>
                                        <label for="receipt_store_id">Receipt Store *</label>
                                    </div>
                                    @error('receipt_store_id') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                                <div class="col-md-6 col-xl-4">
                                    <div class="input-group">
                                        <div class="form-floating form-floating-outline" data-bs-toggle="modal" data-bs-target="#processGroupModal" style="cursor: pointer;">
                                            <input type="text" id="process_group_display" name="process_group_display" class="form-control" placeholder="Select Process Group" readonly value="{{ old('process_group_display', $jobCard && $jobCard->processGroup ? $jobCard->processGroup->name : '') }}" style="cursor: pointer;">
                                            <input type="hidden" id="process_group_id" name="process_group_id" value="{{ old('process_group_id', $jobCard ? $jobCard->process_group_id : '') }}">
                                            <label for="process_group_display">Process Group *</label>
                                        </div>
                                        <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#processGroupModal" id="processGroupBtn">
                                            <i class="ri ri-search-line"></i>
                                        </button>
                                    </div>
                                    @error('process_group_id') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                                <div class="col-md-6 col-xl-4">
                                    <div class="form-floating form-floating-outline">
                                        <select class="select2 form-select" id="style_id" name="style_id" data-placeholder="Select Style" {{ $isRestrictedEdit ? 'disabled' : '' }}>
                                            <option value="">Select Style</option>
                                            @foreach($styles ?? [] as $style)
                                                <option value="{{ $style->id }}" {{ old('style_id', $jobCard ? $jobCard->style_id : '') == $style->id ? 'selected' : '' }}>{{ $style->style_name }}</option>
                                            @endforeach
                                        </select>
                                        <label for="style_id">Style *</label>
                                    </div>
                                    @error('style_id') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                                <div class="col-md-6 col-xl-4">
                                    <div class="form-floating form-floating-outline">
                                        <input type="text" class="form-control" id="reference_no" placeholder="Enter Reference No" name="reference_no" value="{{ old('reference_no', $jobCard ? $jobCard->reference_no : '') }}" readonly>
                                        <label for="reference_no">Reference No * </label>
                                    </div>
                                    @error('reference_no') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                                <div class="col-md-6 col-xl-4">
                                    <div class="form-floating form-floating-outline">
                                        <select id="job_card_type" name="job_card_type" class="form-select select2"
                                            data-placeholder="Select Job Card Type">
                                            <option value="">Select Job Card Type</option>
                                            @foreach(['Regular', 'Urgent', 'Sample', 'Special Order'] as $type)
                                                <option value="{{ $type }}" {{ (old('job_card_type', $jobCard ? $jobCard->job_card_type : 'Regular') == $type) ? 'selected' : '' }}>{{ $type }}</option>
                                            @endforeach
                                        </select>
                                        <label for="job_card_type">Job Card Type *</label>
                                    </div>
                                    @error('job_card_type') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                                <div class="col-md-6 col-xl-4">
                                    <div class="form-floating form-floating-outline">
                                        @php
                                            $rawJcStatus = old('status', $jobCard ? $jobCard->status : '');
                                            $normJcStatusLower = strtolower(trim((string) $rawJcStatus));
                                            if (str_contains($normJcStatusLower, 'hold')) {
                                                $selectedJcStatus = 'Production Hold';
                                            } elseif (str_contains($normJcStatusLower, 'complet')) {
                                                $selectedJcStatus = 'Production Completed';
                                            } elseif (str_contains($normJcStatusLower, 'progress')) {
                                                $selectedJcStatus = 'Production In Progress';
                                            } else {
                                                $selectedJcStatus = $rawJcStatus;
                                            }
                                        @endphp
                                        <select id="status" name="status" class="form-select select2" data-placeholder="Select Status">
                                            <option value="">Select Status</option>
                                            <option value="Production Hold" {{ ($selectedJcStatus == 'Production Hold') ? 'selected' : '' }}>Production Hold</option>
                                            <option value="Production In Progress" {{ ($selectedJcStatus == 'Production In Progress') ? 'selected' : '' }}>Production In Progress</option>
                                            <option value="Production Completed" {{ ($selectedJcStatus == 'Production Completed') ? 'selected' : '' }}>Production Completed</option>
                                        </select>
                                        <label for="status">Status *</label>
                                    </div>
                                    <script>
                                        document.addEventListener('DOMContentLoaded', function() {
                                            setTimeout(() => {
                                                if ($('#status').hasClass('select2-hidden-accessible')) {
                                                    $('#status').val('{{ $selectedJcStatus }}').trigger('change');
                                                }
                                            }, 500);
                                        });
                                    </script>
                                    @error('status') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                                <div class="col-md-6 col-xl-4">
                                    <div class="form-floating form-floating-outline">
                                        <textarea id="remarks" name="remarks" class="form-control" placeholder="Enter Remarks">{{ old('remarks', $jobCard ? $jobCard->remarks : '') }}</textarea>
                                        <label for="remarks">Remarks</label>
                                    </div>
                                    @error('remarks') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                                <div class="col-md-6 col-xl-4">
                                    <div class="form-floating form-floating-outline text-black">
                                        <input type="file" class="form-control" id="attachment" name="attachment" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx,.csv">
                                        @if($jobCard && $jobCard->attachment)
                                            <div class="mt-2 d-flex align-items-center gap-2">
                                                <a href="{{ url($jobCard->attachment) }}" target="_blank" class="btn btn-sm btn-outline-primary">
                                                    <i class="ri ri-attachment-line me-1"></i> View Attachment
                                                </a>
                                            </div>
                                        @endif
                                        <label for="formFile" class="form-label">Reference Document</label>
                                        <small class="text-muted d-block mt-1">Max file size: 5MB. Supported formats: JPG, PNG, JPEG, WEBP, PDF, DOC, DOCX, XLS, XLSX</small>
                                        @error('attachment') <span class="text-danger">{{ $message }}</span> @enderror
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="card mb-4" id="item-details-card">
                        <div class="card-body">
                            <div class="card-header-box mb-3 d-flex justify-content-between align-items-center">
                                <h4 class="mb-0">Item Details</h4>
                            </div>
                            <div id="item-details-table-wrapper" class="table-responsive d-none">
                                <h6 class="text-primary mt-2">Fabric</h6>
                                <table class="table table-bordered table-sm align-middle mb-4" id="item-details-fabric-table">
                                    <thead class="bg-primary">
                                        <tr>
                                            <th class="text-center" style="width: 50px;">S.No</th>
                                            <th>Raw Material Name</th>
                                            <th class="text-center" style="width: 150px;">Total Quantity</th>
                                            <th class="text-center" style="width: 180px;">Quantity Issued</th>
                                            <th class="text-center" style="width: 150px;">Quantity Remaining</th>
                                        </tr>
                                    </thead>
                                    <tbody id="item-details-fabric-tbody">
                                    </tbody>
                                </table>

                                <h6 class="text-primary mt-2">Accessories</h6>
                                <table class="table table-bordered table-sm align-middle" id="item-details-accessories-table">
                                    <thead class="bg-primary">
                                        <tr>
                                            <th class="text-center" style="width: 50px;">S.No</th>
                                            <th>Raw Material Name</th>
                                            <th class="text-center" style="width: 150px;">Total Quantity</th>
                                            <th class="text-center" style="width: 180px;">Quantity Issued</th>
                                            <th class="text-center" style="width: 150px;">Quantity Remaining</th>
                                            <th class="text-center" style="width: 120px;">Date</th>
                                        </tr>
                                    </thead>
                                    <tbody id="item-details-accessories-tbody">
                                    </tbody>
                                </table>

                                <h6 class="text-primary mt-2">Dhoti</h6>
                                <table class="table table-bordered table-sm align-middle" id="item-details-dhoti-table">
                                    <thead class="bg-primary">
                                        <tr>
                                            <th class="text-center" style="width: 50px;">S.No</th>
                                            <th>Raw Material Name</th>
                                            <th class="text-center" style="width: 150px;">Total Quantity</th>
                                            <th class="text-center" style="width: 180px;">Quantity Issued</th>
                                            <th class="text-center" style="width: 150px;">Quantity Remaining</th>
                                            <th class="text-center" style="width: 120px;">Date</th>
                                        </tr>
                                    </thead>
                                    <tbody id="item-details-dhoti-tbody">
                                    </tbody>
                                </table>
                            </div>
                            <div id="no-materials-msg" class="text-center py-4 bg-light rounded text-muted">
                                <i class="ri-information-line fs-3 d-block mb-2 text-primary"></i>
                                <span id="no-material-text">Please select a Stock Entry Number to fetch material details.</span>
                            </div>
                        </div>
                    </div>
                    <div class="card mb-4">
                        <div class="card-body">
                            <div class="card-header-box">
                                <h4>Tailoring Specification</h4>
                            </div>
                            <div class="row g-4">
                                <div class="col-md-6 col-xl-4">
                                    <div class="form-floating form-floating-outline">
                                        <select id="fit" name="fit_id" class="form-select select2" data-placeholder="Select Fit">
                                            <option value="">Select Fit</option>
                                            @foreach($fits as $fit)
                                                <option value="{{ $fit->id }}" {{ (old('fit_id', $jobCard ? $jobCard->fit_id : '') == $fit->id) ? 'selected' : '' }}>{{ $fit->fit_name }}
                                                </option>
                                            @endforeach
                                        </select>
                                        <label for="fit">Fit</label>
                                    </div>
                                    @error('fit_id') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                                <div class="col-md-6 col-xl-4">
                                    <div class="form-floating form-floating-outline">
                                        <select id="patti_type" name="patti_type_id" class="form-select select2" data-placeholder="Select Patti Type">
                                            <option value="">Select Patti Type</option>
                                            @foreach($pattiTypes as $type)
                                                <option value="{{ $type->id }}" {{ (old('patti_type_id', $jobCard ? $jobCard->patti_type_id : '') == $type->id) ? 'selected' : '' }}>{{ $type->patti_type_name }}</option>
                                            @endforeach
                                        </select>
                                        <label for="patti_type">Patti Type</label>
                                    </div>
                                    @error('patti_type_id') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                                <div class="col-md-6 col-xl-4">
                                    <div class="form-floating form-floating-outline">
                                        <select id="collar_type" name="collar_type_id" class="form-select select2" data-placeholder="Select Collar Type">
                                            <option value="">Select Collar Type</option>
                                            @foreach($collarTypes as $type)
                                                <option value="{{ $type->id }}" {{ (old('collar_type_id', $jobCard ? $jobCard->collar_type_id : '') == $type->id) ? 'selected' : '' }}>{{ $type->collar_type_name }}</option>
                                            @endforeach
                                        </select>
                                        <label for="collar_type">Collar Type</label>
                                    </div>
                                    @error('collar_type_id') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                                <div class="col-md-6 col-xl-4">
                                    <div class="form-floating form-floating-outline">
                                        <select id="cuff_type" name="cuff_type_id" class="form-select select2" data-placeholder="Select Cuff Type">
                                            <option value="">Select Cuff Type</option>
                                            @foreach($cuffTypes as $type)
                                                <option value="{{ $type->id }}" {{ (old('cuff_type_id', $jobCard ? $jobCard->cuff_type_id : '') == $type->id) ? 'selected' : '' }}>{{ $type->cuff_type_name }}</option>
                                            @endforeach
                                        </select>
                                        <label for="cuff_type">Cuff Type</label>
                                    </div>
                                    @error('cuff_type_id') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                                <div class="col-md-6 col-xl-4">
                                    <div class="form-floating form-floating-outline">
                                        <select id="pocket_type" name="pocket_type_id" class="form-select select2" data-placeholder="Select Pocket Type">
                                            <option value="">Select Pocket Type</option>
                                            @foreach($pocketTypes as $type)
                                                <option value="{{ $type->id }}" {{ (old('pocket_type_id', $jobCard ? $jobCard->pocket_type_id : '') == $type->id) ? 'selected' : '' }}>{{ $type->pocket_type_name }}</option>
                                            @endforeach
                                        </select>
                                        <label for="pocket_type">Pocket Type</label>
                                    </div>
                                    @error('pocket_type_id') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                                <div class="col-md-6 col-xl-4">
                                    <div class="form-floating form-floating-outline">
                                        <select id="bottom_cut" name="bottom_cut_id" class="form-select select2" data-placeholder="Select Bottom Cut">
                                            <option value="">Select Bottom Cut</option>
                                            @foreach($bottomCuts as $type)
                                                <option value="{{ $type->id }}" {{ (old('bottom_cut_id', $jobCard ? $jobCard->bottom_cut_id : '') == $type->id) ? 'selected' : '' }}>{{ $type->bottom_cut_name }}</option>
                                            @endforeach
                                        </select>
                                        <label for="bottom_cut">Bottom Cut</label>
                                    </div>
                                    @error('bottom_cut_id') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="card mb-4">
                        <div class="card-body">
                            <div class="card-header-box d-flex justify-content-between align-items-center">
                                <h4>Production Stages</h4>
                                <button type="button" class="btn btn-sm btn-outline-primary" id="add-stage-row">
                                    <i class="ri ri-add-line"></i> Add Stage
                                </button>
                            </div>

                            <div class="table-responsive">
                                <table class="table" id="production-stages-table">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Stage *</th>
                                            <th>Issue Unit (Plant) *</th>
                                            <th>Rate *</th>
                                            <th>Issue Date *</th>
                                            <th>Deadline Date *</th>
                                            <th>Inward Date</th>
                                            <th>Outward Date</th>
                                            <th>Remarks</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @php
                                            $existingStages = old('production_stages', $jobCard ? $jobCard->operations->toArray() : []);
                                        @endphp
                                        @if(!empty($existingStages))
                                            @foreach($existingStages as $index => $stage)
                                                @php
                                                    $currentStageId = $stage['stage_id'] ?? $stage['operation_stage_id'] ?? null;
                                                    $taskData = $stageTaskStatus[$currentStageId] ?? null;
                                                    $hasTask = !empty($taskData);
                                                    $issueDateVal = !empty($stage['issue_date']) ? (preg_match('/^\d{4}-\d{2}-\d{2}/', $stage['issue_date']) ? date('d-m-Y', strtotime($stage['issue_date'])) : $stage['issue_date']) : (!empty($stage['assigned_date']) ? date('d-m-Y', strtotime($stage['assigned_date'])) : '');
                                                    $deadlineDateVal = !empty($stage['deadline_date']) ? (preg_match('/^\d{4}-\d{2}-\d{2}/', $stage['deadline_date']) ? date('d-m-Y', strtotime($stage['deadline_date'])) : $stage['deadline_date']) : '';
                                                    $inwardDateVal = !empty($stage['inward_date']) ? (preg_match('/^\d{4}-\d{2}-\d{2}/', $stage['inward_date']) ? date('d-m-Y', strtotime($stage['inward_date'])) : $stage['inward_date']) : '';
                                                    $outwardDateVal = !empty($stage['outward_date']) ? (preg_match('/^\d{4}-\d{2}-\d{2}/', $stage['outward_date']) ? date('d-m-Y', strtotime($stage['outward_date'])) : $stage['outward_date']) : '';
                                                @endphp
                                                <tr class="stage-row {{ $hasTask ? 'stage-row-locked' : '' }}">
                                                    <td>
                                                        @if($hasTask)
                                                            <input type="hidden" name="production_stages[{{ $index }}][stage_id]" value="{{ $currentStageId }}">
                                                            <select class="form-select select2 stage-select" disabled data-locked="true" style="background-color: #e9ecef; cursor: not-allowed; pointer-events: none; font-size: 12.5px; height: 38px;">
                                                                <option value="">Select Stage</option>
                                                                @foreach($operationStages as $os)
                                                                    <option value="{{ $os->id }}" data-cost="{{ $os->cost }}" {{ $currentStageId == $os->id ? 'selected' : '' }}>{{ $os->operation_stage_name }}</option>
                                                                @endforeach
                                                            </select>
                                                        @else
                                                            <select name="production_stages[{{ $index }}][stage_id]" class="form-select select2 stage-select" data-placeholder="Select Stage" style="font-size: 12.5px; height: 38px;">
                                                                <option value="">Select Stage</option>
                                                                @foreach($operationStages as $os)
                                                                    <option value="{{ $os->id }}" data-cost="{{ $os->cost }}" {{ ($stage['stage_id'] ?? $stage['operation_stage_id'] ?? '') == $os->id ? 'selected' : '' }}>{{ $os->operation_stage_name }}</option>
                                                                @endforeach
                                                            </select>
                                                        @endif
                                                        @error('production_stages.' . $index . '.stage_id') <span class="text-danger small">{{ $message }}</span> @enderror
                                                    </td>
                                                    <td>
                                                        @if($hasTask)
                                                            <input type="hidden" name="production_stages[{{ $index }}][service_provider_id]" value="{{ $stage['service_provider_id'] ?? '' }}">
                                                            <select class="form-select select2 provider-select" disabled data-locked="true" style="background-color: #e9ecef; cursor: not-allowed; pointer-events: none; font-size: 12.5px; height: 38px;">
                                                                <option value="">Select Unit</option>
                                                                @foreach($plants as $p)
                                                                    <option value="{{ $p->id }}" {{ ($stage['service_provider_id'] ?? '') == $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                                                                @endforeach
                                                            </select>
                                                        @else
                                                            <select name="production_stages[{{ $index }}][service_provider_id]" class="form-select select2 provider-select" data-placeholder="Select Unit" style="font-size: 12.5px; height: 38px;">
                                                                <option value="">Select Unit</option>
                                                                @foreach($plants as $p)
                                                                    <option value="{{ $p->id }}" {{ ($stage['service_provider_id'] ?? '') == $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                                                                @endforeach
                                                            </select>
                                                        @endif
                                                        @error('production_stages.' . $index . '.service_provider_id') <span class="text-danger small">{{ $message }}</span> @enderror
                                                    </td>
                                                    <td>
                                                        <input type="number" name="production_stages[{{ $index }}][rate]" class="form-control stage-rate bg-light" value="{{ $stage['rate'] ?? '' }}" step="0.01" min="0" placeholder="0.00" readonly tabindex="-1" style="font-size: 12.5px; height: 38px;">
                                                        @error('production_stages.' . $index . '.rate') <span class="text-danger small">{{ $message }}</span> @enderror
                                                    </td>
                                                    <td>
                                                        <input type="text" name="production_stages[{{ $index }}][issue_date]" class="form-control {{ $hasTask ? 'bg-light' : 'issue-date' }}" value="{{ $issueDateVal }}" placeholder="Enter Issue Date" {{ $hasTask ? 'readonly data-locked=true style=background-color:#e9ecef;cursor:not-allowed;pointer-events:none;font-size:12.5px;height:38px; tabindex=-1' : 'style=font-size:12.5px;height:38px;' }}>
                                                        @error('production_stages.' . $index . '.issue_date') <span class="text-danger small">{{ $message }}</span> @enderror
                                                    </td>
                                                    <td>
                                                        <input type="text" name="production_stages[{{ $index }}][deadline_date]" class="form-control {{ $hasTask ? 'bg-light' : 'deadline-date' }}" value="{{ $deadlineDateVal }}" placeholder="Enter Deadline Date" {{ $hasTask ? 'readonly data-locked=true style=background-color:#e9ecef;cursor:not-allowed;pointer-events:none;font-size:12.5px;height:38px; tabindex=-1' : 'style=font-size:12.5px;height:38px;' }}>
                                                        @error('production_stages.' . $index . '.deadline_date') <span class="text-danger small">{{ $message }}</span> @enderror
                                                    </td>
                                                    <td>
                                                        <input type="text" name="production_stages[{{ $index }}][inward_date]" class="form-control inward-date" value="{{ $inwardDateVal }}" placeholder="Enter Inward Date" style="font-size: 12.5px; height: 38px; min-width: 115px;">
                                                        @error('production_stages.' . $index . '.inward_date') <span class="text-danger small">{{ $message }}</span> @enderror
                                                    </td>
                                                    <td>
                                                        <input type="text" name="production_stages[{{ $index }}][outward_date]" class="form-control outward-date" value="{{ $outwardDateVal }}" placeholder="Enter Outward Date" style="font-size: 12.5px; height: 38px; min-width: 115px;">
                                                        @error('production_stages.' . $index . '.outward_date') <span class="text-danger small">{{ $message }}</span> @enderror
                                                    </td>
                                                    <td>
                                                        <textarea name="production_stages[{{ $index }}][remarks]" class="form-control" placeholder="Enter Remarks" {{ $hasTask ? 'readonly data-locked=true style=background-color:#e9ecef;cursor:not-allowed;font-size:12.5px;' : 'style=font-size:12.5px;' }}>{{ $stage['remarks'] ?? '' }}</textarea>
                                                    </td>
                                                    <td>
                                                        @if(!$hasTask)
                                                            <button type="button" class="btn btn-sm btn-danger remove-stage-row"><i class="ri ri-delete-bin-line"></i></button>
                                                        @endif
                                                        @if($jobCard && (auth()->id() == 1 || auth()->user()->can('assign-task job-card')))
                                                        @php
                                                            $taskStatus = $taskData['status'] ?? null;
                                                            $taskNo = $taskData['task_no'] ?? null;
                                                            $previousStage = $existingStages[$index - 1] ?? null;
                                                            $previousStageId = $previousStage['stage_id'] ?? $previousStage['operation_stage_id'] ?? null;
                                                            if ($index > 0) {
                                                                $previousTaskAssigned = !empty($stageTaskStatus[$previousStageId]);
                                                            } else {
                                                                $previousTaskAssigned = true;
                                                            }
                                                            $canAssignCurrentStage = $hasIssuedItems && $previousTaskAssigned && !$hasTask;
                                                            $buttonText = $hasTask ? 'Assigned Task (Task: ' . $taskNo . ')' : 'Assign Task';

                                                            if (!$hasIssuedItems && !$hasTask) {
                                                                $buttonTitle = 'Materials not yet issued';
                                                            } elseif (!$previousTaskAssigned) {
                                                                $buttonTitle = 'Previous stage task not assigned';
                                                            } elseif ($hasTask) {
                                                                $buttonTitle = "Task already assigned (Status: $taskStatus)";
                                                            } else {
                                                                $buttonTitle = 'Assign Task';
                                                            }
                                                        @endphp
                                                        <button type="button" class="btn btn-sm btn-outline-primary assign-task-btn ms-1" title="{{ $buttonTitle }}" {{ !$canAssignCurrentStage ? 'disabled' : '' }}><i class="ri ri-task-line"></i> {{ $buttonText }}</button>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        @else
                                            <tr class="stage-row">
                                                <td>
                                                    <select name="production_stages[0][stage_id]" class="form-select select2 stage-select" data-placeholder="Select Stage">
                                                        <option value="">Select Stage</option>
                                                        @foreach($operationStages as $os)
                                                            <option value="{{ $os->id }}" data-cost="{{ $os->cost }}">{{ $os->operation_stage_name }}</option>
                                                        @endforeach
                                                    </select>
                                                    @error('production_stages.0.stage_id') <span class="text-danger small">{{ $message }}</span> @enderror
                                                </td>
                                                <td>
                                                    <select name="production_stages[0][service_provider_id]" class="form-select select2 provider-select" data-placeholder="Select Unit">
                                                        <option value="">Select Unit</option>
                                                        @foreach($plants as $p)
                                                            <option value="{{ $p->id }}">{{ $p->name }}</option>
                                                        @endforeach
                                                    </select>
                                                    @error('production_stages.0.service_provider_id') <span class="text-danger small">{{ $message }}</span> @enderror
                                                </td>
                                                <td>
                                                    <input type="number" name="production_stages[0][rate]" class="form-control stage-rate bg-light" value="" step="0.01" min="0" placeholder="0.00" readonly tabindex="-1">
                                                    @error('production_stages.0.rate') <span class="text-danger small">{{ $message }}</span> @enderror
                                                </td>
                                                <td>
                                                    <input type="text" name="production_stages[0][issue_date]" class="form-control issue-date" value="" placeholder="Enter Issue Date">
                                                    @error('production_stages.0.issue_date') <span class="text-danger small">{{ $message }}</span> @enderror
                                                </td>
                                                <td>
                                                    <input type="text" name="production_stages[0][deadline_date]" class="form-control deadline-date" value="" placeholder="Enter Deadline Date">
                                                    @error('production_stages.0.deadline_date') <span class="text-danger small">{{ $message }}</span> @enderror
                                                </td>
                                                <td>
                                                    <input type="text" name="production_stages[0][inward_date]" class="form-control inward-date" value="" placeholder="Enter Inward Date" style="min-width: 115px;">
                                                    @error('production_stages.0.inward_date') <span class="text-danger small">{{ $message }}</span> @enderror
                                                </td>
                                                <td>
                                                    <input type="text" name="production_stages[0][outward_date]" class="form-control outward-date" value="" placeholder="Enter Outward Date" style="min-width: 115px;">
                                                    @error('production_stages.0.outward_date') <span class="text-danger small">{{ $message }}</span> @enderror
                                                </td>
                                                <td>
                                                    <textarea name="production_stages[0][remarks]" class="form-control" placeholder="Enter Remarks"></textarea>
                                                    @error('production_stages.0.remarks') <span class="text-danger small">{{ $message }}</span> @enderror
                                                </td>
                                                <td>
                                                    <button type="button" class="btn btn-sm btn-danger remove-stage-row"><i class="ri ri-delete-bin-line"></i></button>
                                                </td>
                                            </tr>
                                        @endif
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <div class="card mb-4">
                        <div class="card-body">
                            <div class="card-header-box">
                                <h4>Cutting Size Ratio</h4>
                            </div>
                            <div class="row g-4 mb-3">
                                <div class="col-md-6 col-xl-4">
                                    <div id="sleeve-instance-manager" class="p-3 border rounded shadow-sm">
                                        <label class="d-block mb-2 fw-bold text-primary">Sleeve Configuration</label>
                                        <div class="d-flex gap-2 mb-3">
                                            <button type="button" class="btn btn-sm btn-outline-primary shadow-sm hover-lift" id="add-fs-instance">
                                                <i class="ri ri-add-line me-1"></i>  ADD F/S
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline-info shadow-sm hover-lift" id="add-hs-instance">
                                                <i class="ri ri-add-line me-1"></i>  ADD H/S
                                            </button>
                                        </div>

                                        <div id="sleeve-instance-list" class="d-flex flex-wrap gap-2"></div>

                                        <div id="no-sleeve-msg" class="text-muted small mt-2">
                                            <i class="ri ri-information-line me-1"></i> No sleeves added yet.
                                        </div>
                                    </div>
                                    @error('sleeve_instances') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                                <div class="col-md-6 col-xl-8">
                                    <div id="size-selector-container" class="p-3 border rounded shadow-sm">
                                        <label class="d-block mb-2 fw-bold text-primary">Select Sizes</label>
                                        <div class="d-flex flex-wrap gap-2" id="size-selector">
                                            @foreach(['36','38','40','42','44','46','48','50'] as $sz)
                                                <label class="btn btn-sm btn-outline-primary size-toggle-btn {{ in_array($sz, $sizes) ? 'active' : '' }}" style="cursor: pointer;">
                                                    <input type="checkbox" class="size-checkbox d-none" value="{{ $sz }}" {{ in_array($sz, $sizes) ? 'checked' : '' }}> {{ $sz }}
                                                </label>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="table-responsive" id="cutting-size-table-wrapper" style="{{ ($jobCard && $jobCard->size_ratio_id) ? '' : 'display:none;' }}">
                                <table class="table table-bordered text-center align-middle" id="cutting-size-table">
                                    <thead>
                                        <tr>
                                            <th rowspan="2" class="align-middle">SIZE</th>
                                            <th colspan="{{ count($sizes) }}" class="ratio-header">CUTTING SIZE RATIO</th>
                                        </tr>
                                        <tr class="size-header-row">
                                            @foreach($sizes as $s)
                                                <th class="dynamic-size-head">{{ $s }}</th>
                                            @endforeach
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @php
                                            $fsInfoLabel = str_contains($processGroupName, 'OTHERS') ? 'QTY - F/S' : 'SIZE';
                                            $sizeRatioDisplay = old('matrix_items_info.fs', $jobCard ? $jobCard->size_ratio_display : '');
                                            $sizeStr = $sizeRatioDisplay ? explode(' - ', $sizeRatioDisplay)[0] : '';
                                        @endphp

                                        {{-- QTY - F/S ROW --}}
                                        <tr class="qty-fs-row">
                                            <td><strong>QTY - F/S</strong></td>
                                            @foreach($sizes as $idx => $s)
                                                @php
                                                    $val = '';
                                                    foreach ($matrixItems as $item) {
                                                        if (($item['size'] ?? '') == $s) {
                                                            $val = $item['qty_fs'] ?? '';
                                                            break;
                                                        }
                                                    }
                                                @endphp
                                                <td>
                                                    <input type="number" name="matrix_items[{{ $idx }}][qty_fs]" class="form-control form-control-sm text-center fw-bold qty-direct-input fs-summary-{{ $s }}" data-type="fs" data-size="{{ $s }}" value="{{ $val ? (int) $val : '' }}" {{ (isset($isFgConverted) && $isFgConverted) ? 'readonly' : '' }}>
                                                    <input type="hidden" name="matrix_items[{{ $idx }}][size]" value="{{ $s }}">
                                                    <input type="hidden" name="matrix_items[{{ $idx }}][article_no]" value="{{ old("matrix_items.$idx.article_no", $jobCard ? $jobCard->article_no : '') }}">
                                                </td>
                                            @endforeach
                                            <td class=""></td><td class=""></td>
                                            <td><input type="text" name="mark_lay[fs][size]" class="form-control form-control-sm text-center" value="{{ old('mark_lay.fs.size', $jobCard ? $jobCard->mark_lay_fs_size : '') }}"></td>
                                            <td><input type="text" name="mark_lay[fs][mark]" class="form-control form-control-sm text-center" value="{{ old('mark_lay.fs.mark', $jobCard ? $jobCard->mark_lay_fs_mark : '') }}"></td>
                                        </tr>

                                        {{-- INFO ROW (F/S) --}}
                                        <tr class="qty-fs-info-row">
                                            <td><strong>{{ $fsInfoLabel }}</strong></td>
                                            <td colspan="{{ count($sizes) }}">
                                                <input type="text" id="size_ratio_display" name="matrix_items_info[fs]" class="form-control form-control-sm text-center text-muted" value="{{ $sizeStr }}">
                                            </td>
                                            <td class=""></td><td class=""></td><td></td><td></td>
                                        </tr>

                                        {{-- QTY - H/S ROW --}}
                                        <tr class="qty-hs-row">
                                            <td><strong>QTY - H/S</strong></td>
                                            @foreach($sizes as $idx => $s)
                                                @php
                                                $val = '';
                                                foreach ($matrixItems as $item) {
                                                    if (($item['size'] ?? '') == $s) {
                                                        $val = $item['qty_hs'] ?? '';
                                                        break;
                                                    }
                                                }
                                                @endphp
                                                <td>
                                                    <input type="number" name="matrix_items[{{ $idx }}][qty_hs]" class="form-control form-control-sm text-center fw-bold qty-direct-input hs-summary-{{ $s }}" data-type="hs" data-size="{{ $s }}" value="{{ $val ? (int) $val : '' }}" {{ (isset($isFgConverted) && $isFgConverted) ? 'readonly' : '' }}>
                                                </td>
                                            @endforeach
                                            <td class=""></td><td class=""></td>
                                            <td><input type="text" name="mark_lay[hs][size]" class="form-control form-control-sm text-center" value="{{ old('mark_lay.hs.size', $jobCard ? $jobCard->mark_lay_hs_size : '') }}"></td>
                                            <td><input type="text" name="mark_lay[hs][mark]" class="form-control form-control-sm text-center" value="{{ old('mark_lay.hs.mark', $jobCard ? $jobCard->mark_lay_hs_mark : '') }}"></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            {{-- <div class="text-end mt-3" id="trigger-sync-wrapper" style="{{ ($jobCard && $jobCard->size_ratio_id) ? '' : 'display:none;' }}">
                                <button type="button" class="btn btn-primary" id="trigger-sync">
                                    <i class="ri ri-play-circle-line me-1"></i> GO
                                </button>
                            </div> --}} 
                        </div>
                    </div>

                    <div class="card mb-4 {{ $hasPo ? '' : 'd-none' }}" id="fabric-details-card">
                        <div class="card-body">
                            <div class="card-header-box d-flex justify-content-between align-items-center flex-wrap gap-2 pb-2">
                                <div>
                                    <h4 class="mb-0" id="fabric-details-heading">Fabric Details</h4>
                                    <div id="fabric-details-error" class="text-danger small fw-bold mb-2" style="display: none;"></div>
                                    @error('fabric_details') <div class="text-danger small fw-bold mb-2 backend-error">{{ $message }}</div> @enderror
                                </div>
                                <div class="d-flex align-items-center gap-2" style="max-width: 380px;">
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text bg-light"><i class="ri ri-search-line"></i></span>
                                        <input type="text" id="fabric-details-search" class="form-control" placeholder="Search Art No (e.g. CF21422-1)...">
                                        <button class="btn btn-outline-secondary" type="button" id="clear-fabric-search" title="Clear search"><i class="ri-close-line"></i></button>
                                    </div>
                                    <span class="badge bg-label-primary text-nowrap" id="fabric-search-badge" style="display: none; font-size: 11px;"></span>
                                </div>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-bordered text-center align-middle" id="fabric-details-table">
                                    <thead id="fabric-details-head">
                                        @if(session('error'))
                                            <div class="alert alert-warning alert-dismissible fade show">
                                                {{ session('error') }}
                                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                            </div>
                                        @endif
                                        @if(!empty($fabrics))
                                            <tr>
                                                @foreach($fabrics as $index => $fabric)
                                                    <th colspan="2" class="bg-light">
                                                        <div class="p-2">
                                                            <label class="small text-primary fw-bold">Image</label>
                                                            <div class="d-flex flex-wrap gap-2 mb-2">
                                                                @foreach($existingImages as $img)
                                                                    @if($img->art_no == ($fabric['art_no'] ?? ''))
                                                                        <div class="position-relative" style="width: 80px; height: 80px;">
                                                                            <img src="{{ url('/') }}/{{ $img->image }}" class="img-thumbnail" style="width: 100%; height: 100%; object-fit: cover;">
                                                                            <button type="button" class="btn btn-danger btn-sm position-absolute top-0 end-0" style="padding: 2px 6px; font-size: 10px;" onclick="deleteImage({{ $img->id }})">
                                                                                <i class="ri ri-close-line"></i>
                                                                            </button>
                                                                        </div>
                                                                    @endif
                                                                @endforeach
                                                                @php
                                                                    $trimmedArtNo = trim((string) ($fabric['art_no'] ?? ''));
                                                                    $grnImage = $grnImageMap[$trimmedArtNo] ?? null;
                                                                @endphp
                                                                @if($grnImage)
                                                                    <div class="d-flex flex-column align-items-center justify-content-center mx-auto" style="width: 80px;">
                                                                        <img src="{{ $grnImage['url'] }}" class="img-thumbnail" style="width: 80px; height: 80px; object-fit: cover;">
                                                                    </div>
                                                                @endif
                                                            </div>
                                                            <input type="file" class="form-control form-control-sm" name="fabric_images[{{ $index }}][]" multiple accept="image/*">
                                                            <small class="text-muted d-block mt-1">Max file size: 2MB. Supported formats: JPG, PNG, JPEG, WEBP, PDF, DOC, DOCX</small>
                                                        </div>
                                                    </th>
                                                @endforeach
                                            </tr>
                                        @endif
                                    </thead>
                                    <tbody id="fabric-details-body">
                                        @if(!empty($fabrics))
                                            <tr>
                                                @foreach($fabrics as $index => $fabric)
                                                    <td class="fw-bold">ART NO</td>
                                                    <td><input type="text" name="fabrics[{{ $index }}][art_no]" class="form-control form-control-sm text-center" value="{{ $fabric['art_no'] ?? '' }}" readonly></td>
                                                @endforeach
                                            </tr>
                                            <tr>
                                                @foreach($fabrics as $index => $fabric)
                                                    <td class="fw-bold">WIDTH</td>
                                                    <td><input type="text" name="fabrics[{{ $index }}][width]" class="form-control form-control-sm text-center" value="{{ $fabric['width'] ?? '' }}"></td>
                                                @endforeach
                                            </tr>
                                            <tr>
                                                @foreach($fabrics as $index => $fabric)
                                                    <td class="fw-bold">ISSUED METERS</td>
                                                    <td><input type="text" name="fabrics[{{ $index }}][mtr]" class="form-control form-control-sm text-center mtr-input" data-art="{{ $fabric['art_no'] ?? '' }}" value="{{ $fabric['mtr'] ?? '' }}" readonly></td>
                                                @endforeach
                                            </tr>
                                            @php
                                                $isCanvasJobCard = false;
                                                if (isset($jobCard) && $jobCard->brand && stripos($jobCard->brand->brand_name ?? '', 'CANVAS') !== false) {
                                                    $isCanvasJobCard = true;
                                                }
                                            @endphp
                                            <tr class="in-out-row" style="{{ $isCanvasJobCard ? 'display: none;' : '' }}">
                                                @foreach($fabrics as $index => $fabric)
                                                    <td class="fw-bold">IN/OUT</td>
                                                    <td>
                                                        <select name="fabrics[{{ $index }}][in_out]" class="form-select form-select-sm text-center in-out-input" data-art="{{ $fabric['art_no'] ?? '' }}">
                                                            <option value="NO" {{ strtoupper($fabric['in_out'] ?? 'NO') === 'NO' ? 'selected' : '' }}>NO</option>
                                                            <option value="YES" {{ strtoupper($fabric['in_out'] ?? '') === 'YES' ? 'selected' : '' }}>YES</option>
                                                            <option value="IN" {{ strtoupper($fabric['in_out'] ?? '') === 'IN' ? 'selected' : '' }}>IN</option>
                                                            <option value="OUT" {{ strtoupper($fabric['in_out'] ?? '') === 'OUT' ? 'selected' : '' }}>OUT</option>
                                                        </select>
                                                    </td>
                                                @endforeach
                                            </tr>

                                            <tr class="n-patti-row" style="{{ $isCanvasJobCard ? 'display: none;' : '' }}">
                                                @foreach($fabrics as $index => $fabric)
                                                    <td class="fw-bold">N.PATTI</td>
                                                    <td><input type="text" name="fabrics[{{ $index }}][n_patti]" class="form-control form-control-sm text-center n-patti-input" data-art="{{ $fabric['art_no'] ?? '' }}" value="{{ $fabric['n_patti'] ?? 'WHITE' }}"></td>
                                                @endforeach
                                            </tr>
                                        @endif
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="card mb-4 d-none" id="article-matrix-card">
                        <div class="card-body">
                            <div class="card-header-box mb-3 border-bottom pb-2 align-items-center">
                                <h4 class="mb-0">Article Quantity Matrix</h4>
                                <div id="article-matrix-error" class="text-danger small fw-bold mb-2" style="display: none;"></div>
                                @error('article_matrix') <div class="text-danger small fw-bold mb-2 backend-error">{{ $message }}</div> @enderror
                            </div>
                            <div class="table-responsive mt-3">
                                <table class="table table-bordered text-center align-middle mb-0 shadow-sm" id="article-qty-matrix">
                                    <thead class="table-light text-uppercase small fw-bold"></thead>
                                    <tbody id="article-qty-matrix-body"></tbody>
                                    <tfoot class="table-light"></tfoot>
                                </table>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-12 text-end mt-5">
                        <button type="submit" class="btn btn-primary">Submit</button>
                        <a href="{{ url('job_card_entries') }}" class="btn btn-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <div class="modal fade" id="processGroupModal" tabindex="-1" aria-labelledby="processGroupModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-primary">
                    <h5 class="modal-title text-white" id="processGroupModalLabel">Select Process Group</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <table class="table table-bordered align-middle text-center" id="processGroupTable">
                        <thead class="table-light">
                            <tr>
                                <th>Select</th>
                                <th>Code</th>
                                <th>Description</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($processGroups as $pg)
                            <tr>
                                <td><input type="radio" name="process_option" value="{{ $pg->id }}" data-name="{{ $pg->name }}" {{ ($jobCard && $jobCard->process_group_id == $pg->id) ? 'checked' : '' }}></td>
                                <td>{{ explode(' - ', $pg->name)[0] }}</td>
                                <td>{{ count(explode(' - ', $pg->name)) > 1 ? explode(' - ', $pg->name)[1] : $pg->name }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="confirmProcessGroup">Select</button>
                </div>
            </div>
        </div>
    </div>
    <div class="modal fade" id="stockValidationErrorModal" data-bs-backdrop="static" tabindex="-1" aria-labelledby="stockValidationErrorModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0 shadow-2xl" style="border-radius: 24px; overflow: hidden; background: #ffffff;">
                <div class="modal-header border-0 py-4 px-5" style="background: linear-gradient(135deg, #1a1a1a 0%, #3e1a1a 100%); position: relative;">
                    <div style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; background: radial-gradient(circle at 20% 50%, rgba(255, 82, 82, 0.15), transparent); pointer-events: none;"></div>
                    <div class="d-flex align-items-center">
                        <div class="rounded-circle d-flex align-items-center justify-content-center me-3" style="width: 48px; height: 48px; background: rgba(255, 82, 82, 0.2); border: 1px solid rgba(255, 82, 82, 0.4); box-shadow: 0 0 15px rgba(255, 82, 82, 0.3);">
                            <i class="ri ri-error-warning-fill text-danger fs-3"></i>
                        </div>
                        <div>
                            <h4 class="modal-title text-white fw-bolder mb-0" id="stockValidationErrorModalLabel" style="letter-spacing: -0.5px;">Stock Discrepancy Detected</h4>
                            <p class="text-white-50 mb-0 small fw-medium">Some materials in your matrix exceed current warehouse stock.</p>
                        </div>
                    </div>
                    <button type="button" class="btn-close btn-close-white opacity-75" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body p-0">
                    <div class="px-5 pt-4 pb-2">
                        <div class="table-responsive rounded-4" style="border: 1px solid #f0f0f0; box-shadow: 0 4px 12px rgba(0,0,0,0.03);">
                            <table class="table table-hover align-middle mb-0" id="stockErrorTable">
                                <thead style="background: #fafafa; border-bottom: 2px solid #f0f0f0;">
                                    <tr>
                                        <th class="py-3 px-4 text-secondary small fw-bold text-uppercase" style="letter-spacing: 1px;">Article & Description</th>
                                        <th class="py-3 text-center text-secondary small fw-bold text-uppercase" style="letter-spacing: 1px;">Required</th>
                                        <th class="py-3 text-center text-secondary small fw-bold text-uppercase" style="letter-spacing: 1px;">Available</th>
                                        <th class="py-3 text-center text-secondary small fw-bold text-uppercase" style="letter-spacing: 1px;">Shortage</th>

                                    </tr>
                                </thead>
                                <tbody class="fw-semibold">
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-0 px-5 pb-5 pt-0 d-flex justify-content-end gap-3">
                    <button type="button" class="btn btn-link text-secondary text-decoration-none fw-bold px-4 hover-lift" data-bs-dismiss="modal" style="font-size: 0.9rem;">
                        CANCEL
                    </button>

                    <button type="button" class="btn px-4 py-2 fw-bolder d-flex align-items-center justify-content-center gap-2" id="btn-recheck-stock" style="background: #fff; color: #6200ee; border: 1px solid #6200ee; border-radius: 12px; transition: all 0.2s; min-width: 150px;">
                        <i class="ri ri-refresh-line fs-5"></i>
                        RE-CHECK STOCK
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- All Selected Stock Entries Modal -->
    <div class="modal fade" id="allStockEntriesModal" tabindex="-1" aria-labelledby="allStockEntriesModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content shadow">
                <div class="modal-header bg-primary py-3">
                    <h5 class="modal-title text-white mb-0" id="allStockEntriesModalLabel">
                        <i class="ri-list-check me-1"></i> Selected Stock Entries (<span id="modal-total-entries-badge">0</span>)
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-3">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div class="input-group input-group-sm" style="max-width: 350px;">
                            <span class="input-group-text bg-light"><i class="ri ri-search-line"></i></span>
                            <input type="text" id="modal-stock-entry-search" class="form-control" placeholder="Search by Stock No, Art No, or Material...">
                        </div>
                        <span class="badge bg-label-primary px-3 py-2" id="modal-filtered-info" style="font-size: 11px;">10 per page</span>
                    </div>

                    <div class="table-responsive border rounded" style="min-height: 280px;">
                        <table class="table table-sm table-hover align-middle mb-0" id="modal-stock-entries-table">
                            <thead class="table-light">
                                <tr class="text-center" style="font-size: 12px;">
                                    <th style="width: 50px;">#</th>
                                    <th style="width: 140px;">Stock Entry No</th>
                                    <th style="width: 140px;">Art No</th>
                                    <th>Material Name</th>
                                    <th style="width: 130px;">Qty</th>
                                    <th style="width: 70px;">Action</th>
                                </tr>
                            </thead>
                            <tbody id="modal-stock-entries-tbody" style="font-size: 12px;">
                            </tbody>
                        </table>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mt-3">
                        <div class="small text-muted" id="modal-pagination-summary">Showing 0 to 0 of 0 entries</div>
                        <nav>
                            <ul class="pagination pagination-sm mb-0" id="modal-pagination-list"></ul>
                        </nav>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

<style>
    .size-toggle-btn {
        border: 1px solid #dee2e6 !important;
        background-color: #f8f9fa !important;
        color: #495057 !important;
        transition: all 0.2s ease-in-out;
        font-weight: 500;
    }
    .size-toggle-btn.active {
        background-color: #6a1b9a !important;
        border-color: #6a1b9a !important;
        color: #ffffff !important;
        box-shadow: 0 4px 6px rgba(98, 0, 238, 0.2) !important;
    }
    .size-toggle-btn:hover {
        background-color: #e9ecef !important;
        border-color: #ced4da !important;
        color: #212529 !important;
    }
    .size-toggle-btn.active:hover {
        background-color: #5000d6 !important;
        border-color: #5000d6 !important;
        color: #ffffff !important;
    }

    /* Fix for Select2 multi-select wrapping */
    .select2-container .select2-selection--multiple .select2-selection__rendered {
        display: flex !important;
        flex-wrap: wrap !important;
        justify-content: flex-start !important;
        align-items: center !important;
        gap: 4px !important;
        padding: 4px !important;
    }
    .select2-container .select2-selection--multiple .select2-selection__choice {
        float: none !important;
        margin: 0 !important;
        display: inline-flex !important;
        align-items: center !important;
    }
    .select2-container .select2-selection--multiple .select2-search.select2-search--inline {
        float: none !important;
        margin: 0 !important;
        display: inline-block !important;
        flex-grow: 1;
    }

    .canvas-material-select + .select2-container .select2-selection--single {
        height: 28px !important;
        font-size: 11px !important;
        display: flex !important;
        align-items: center !important;
        border-color: #ced4da;
    }
    .canvas-material-select + .select2-container .select2-selection--single .select2-selection__rendered {
        line-height: 26px !important;
        padding-left: 6px !important;
        padding-right: 18px !important;
        text-align: center;
        font-weight: 500;
        font-size: 11px;
    }
    .canvas-material-select + .select2-container .select2-selection--single .select2-selection__arrow {
        height: 26px !important;
    }

    .extra-small { font-size: 0.65rem; }
    .hover-lift:hover { transform: translateY(-2px); color: #333 !important; }
    .hover-glow:hover { box-shadow: 0 8px 25px rgba(98, 0, 238, 0.4) !important; transform: translateY(-1px); opacity: 0.95; }
    #stockErrorTable tbody tr { transition: all 0.2s; border-bottom: 1px solid #f8f9fa; }
    #stockErrorTable tbody tr:hover { background-color: #fbfbfb; }
    .stock-badge { padding: 4px 10px; border-radius: 8px; font-size: 0.85rem; }

    #fabric-details-table td {
        white-space: nowrap;
    }
    #fabric-details-table td.fw-bold {
        min-width: 100px;
        background-color: #f8f9fa;
    }
    .assign-task-btn:disabled {
        opacity: 0.5;
        cursor: not-allowed;
        background-color: #e9ecef;
        border-color: #dee2e6;
        color: #6c757d;
    }
    #stock_entry_search[readonly], #generate-matrix-btn:disabled {
        background-color: #ccc !important;
    }
    #fabric-details-table td:not(.fw-bold) {
        min-width: 200px;
    }
    #cutting-size-table td:not(.fw-bold),
    #article-qty-matrix-1 td:not(.fw-bold),
    #article-qty-matrix-2 td:not(.fw-bold) {
        min-width: 100px;
    }
    #cutting-size-table input:not([type="checkbox"]),
    #article-qty-matrix-1 input,
    #article-qty-matrix-2 input {
        width: 100% !important;
    }
    #cutting-size-table input.sleeve-empty-toggle {
        width: 2.2em !important;
        height: 1.15em !important;
        margin-left: 0 !important;
        flex-shrink: 0;
    }
    #cutting-size-table input.empty-size-checkbox {
        width: 20px !important;
        height: 20px !important;
        margin: 0 !important;
    }
</style>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://code.jquery.com/ui/1.13.2/jquery-ui.min.js"></script>

<script>
    $(document).ready(function() {
        $(document).on('keydown keypress', '.no-of-lay-input, .qty-direct-input, .qty-input', function(e) {
            if (e.key === '.' || e.key === ',' || e.which === 190 || e.which === 110 || e.which === 188 || (e.type === 'keypress' && e.which === 46)) {
                e.preventDefault();
                return false;
            }
        });

        $(document).on('input paste', '.no-of-lay-input, .qty-direct-input, .qty-input', function() {
            var val = String($(this).val() || '');
            if (/[^\d]/.test(val)) {
                $(this).val(val.replace(/\D/g, ''));
            }
        });

        $(document).on('keydown keypress', 'input[type="number"], .stage-rate, .qty-input, .mtr-input, .lay-mark-table input[type="number"], .qty-direct-input, #cutting-size-table input[type="number"], #article-qty-matrix input[type="number"], #production-stages-table input[type="number"]', function(e) {
            if ($(this).hasClass('fg-art-input') || $(this).attr('type') === 'text') return;
            if (e.key === '-' || e.key === '+' || e.key === 'e' || e.key === 'E' || e.which === 45 || e.which === 43 || e.which === 189 || e.which === 109 || e.which === 107 || e.which === 187) {
                e.preventDefault();
                return false;
            }
            if (e.which === 40 || e.key === 'ArrowDown') {
                var val = parseFloat($(this).val()) || 0;
                if (val <= 0) {
                    $(this).val(0);
                    $(this).trigger('change');
                    e.preventDefault();
                    return false;
                }
            }
        });

        $(document).on('input paste', 'input[type="number"], .stage-rate, .qty-input, .mtr-input, .lay-mark-table input[type="number"], .qty-direct-input, #cutting-size-table input[type="number"], #article-qty-matrix input[type="number"], #production-stages-table input[type="number"]', function() {
            if ($(this).hasClass('fg-art-input') || $(this).attr('type') === 'text') return;
            var el = this;
            setTimeout(function() {
                var val = $(el).val();
                if (val !== '' && (parseFloat(val) < 0 || String(val).indexOf('-') !== -1 || String(val).indexOf('+') !== -1)) {
                    var cleaned = String(val).replace(/[-+]/g, '');
                    $(el).val(cleaned ? (parseFloat(cleaned) >= 0 ? cleaned : '0') : '0');
                    $(el).trigger('change');
                }
            }, 0);
        });

        const rawOldMatrix = @json(array_values(old('article_matrix', [])));
        const oldMatrix = rawOldMatrix;
        const rawExistingMatrix = @json($jobCard && $jobCard->fabricDetails ? $jobCard->fabricDetails->filter(fn($f) => empty($f->is_additional))->values() : []);
        const existingMatrix = rawExistingMatrix;
        const validationErrors = @json($errors->toArray());

        const rawOldFabrics = @json(array_values(old('fabrics', [])));
        const oldFabrics = rawOldFabrics;

        const hasTasks = @json($hasTasks);
        const hasIssuedItems = @json($hasIssuedItems ?? false);
        const isFgConverted = @json($isFgConverted ?? false);
        const isJobCardCompleted = @json($jobCard ? str_contains(strtolower($jobCard->status ?? ''), 'complet') : false);
        const existingImages = @json($jobCard && $jobCard->images ? $jobCard->images : []);
        const grnImageMap = @json($grnImageMap ?? []);
        const matrixItems = @json(array_values(old('matrix_items', $jobCard && $jobCard->cuttingSizeRatios ? $jobCard->cuttingSizeRatios->toArray() : [])));
        const isEditMode = {{ $jobCard ? 'true' : 'false' }};
        let globalActiveSizes = { fs: @json($activeFs), hs: @json($activeHs) };
        let isSyncing = false;
        window._isMatrixManuallyEdited = (isEditMode && existingMatrix && existingMatrix.length > 0);
        let currentArtNumbers = [];
        const phpFabrics = @json(array_values($fabrics));
        if (oldFabrics && Object.keys(oldFabrics).length > 0) {
            const uniqueArts = [...new Set(Object.values(oldFabrics).map(f => f.art_no))];
            currentArtNumbers = uniqueArts.filter(Boolean);
        } else if (phpFabrics && phpFabrics.length > 0) {
            currentArtNumbers = [...new Set(phpFabrics.map(f => f.art_no))];
        }
        const articleUoms = @json(collect($fabrics)->pluck('uom_code', 'art_no')) || {};
        const canvasRawMaterials = @json($canvasRawMaterials ?? []);
        const rawMaterialMap = @json(\App\Models\RawMaterial::pluck('name', 'code')->toArray());
        let currentArtData = (@json(array_values($fabrics)) || []).map(f => {
            const rName = f.art_name || (rawMaterialMap && rawMaterialMap[String(f.art_no).trim()] ? rawMaterialMap[String(f.art_no).trim()] : f.art_no);
            return {
                art_no: f.art_no,
                mtr: parseFloat(f.stock_total_qty) || parseFloat(f.mtr) || 0,
                already_issued: parseFloat(f.mtr) || 0,
                saved_stock_total_qty: f.stock_total_qty || null,
                saved_mtr: f.mtr || null,
                art_name: rName,
                grn_image: f.grn_image || (grnImageMap[String(f.art_no || '').trim()] ? grnImageMap[String(f.art_no || '').trim()].image : null),
                grn_image_url: f.grn_image ? `{{ url('uploads/grn_items') }}/${f.grn_image}` : (grnImageMap[String(f.art_no || '').trim()] ? grnImageMap[String(f.art_no || '').trim()].url : null)
            };
        });

        let currentSizes = @json($sizes);
        let currentRatios = @json($ratios);
        let currentProcessGroupId = '{{ old("process_group_id", $jobCard ? $jobCard->process_group_id : "") }}';
        let currentProcessGroup = '{{ old("process_group_display", $jobCard && $jobCard->processGroup ? $jobCard->processGroup->name : "") }}';
        let addedStages = [];
        let fsMeterValue = '{{ old("fs_meter", $jobCard ? ($jobCard->sleeveMeters->where("sleeve_type", "Full Sleeve")->first()->meter ?? "") : "") }}';
        let hsMeterValue = '{{ old("hs_meter", $jobCard ? ($jobCard->sleeveMeters->where("sleeve_type", "Half Sleeve")->first()->meter ?? "") : "") }}';


        let sleeveValues = {};
        function isCanvasMode() {
            // Check if there is any Fabric (store_category_id == 1) in selected items
            let hasFabric = false;
            if (typeof currentArtData !== 'undefined' && currentArtData && currentArtData.length > 0) {
                hasFabric = currentArtData.some(d => (d.store_category_id == 1) || ((d.art_name || d.name || '').toUpperCase().includes('FABRIC')));
            }

            // If Fabric is present, this is a regular garment/fabric job card, NEVER canvas mode
            if (hasFabric) return false;

            let selectedBrandText = ($('#brand option:selected').text() || '').toUpperCase().trim();
            if (selectedBrandText.includes('CANVAS')) return true;
            if (typeof currentArtData !== 'undefined' && currentArtData && currentArtData.length > 0) {
                if (currentArtData.some(d => ((d.art_name || d.name || d.art_no || '') + '').toUpperCase().includes('CANVAS'))) {
                    return true;
                }
            }
            if (typeof currentArtNumbers !== 'undefined' && currentArtNumbers && currentArtNumbers.length > 0) {
                if (currentArtNumbers.some(a => (a + '').toUpperCase().includes('CANVAS'))) {
                    return true;
                }
            }
            return false;
        }

        function captureSleeveValues() {
            $('.qty-direct-input').each(function() {
                const instId = $(this).data('instance');
                const size = $(this).data('size');
                const val = $(this).val();
                if (instId && size) {
                    if (!sleeveValues[instId]) sleeveValues[instId] = {};
                    sleeveValues[instId][size] = val;
                }
            });
            sleeveInstances.forEach(inst => {
                if (inst.is_empty) {
                    const checkedSizes = [];
                    $(`.empty-size-checkbox[data-instance="${inst.id}"]:checked`).each(function() {
                        checkedSizes.push(String($(this).data('size')));
                    });
                    inst.empty_sizes = checkedSizes;
                    if (sleeveValues[inst.id]) {
                        Object.keys(sleeveValues[inst.id]).forEach(k => {
                            sleeveValues[inst.id][k] = '';
                        });
                    }
                }
            });
        }
        
        
        let sleeveInstances = []; 
        let rawSleeveJson = $('#sleeve_instances_json').val();
        try {
            if (rawSleeveJson && rawSleeveJson !== 'null') {
                let parsedJson = JSON.parse(rawSleeveJson);
                if (parsedJson && parsedJson.instances) {
                    sleeveInstances = parsedJson.instances;
                    sleeveValues = parsedJson.values || {};
                }
            }
        } catch (e) {
            console.error('Error parsing sleeve instances', e);
        }

        if (sleeveInstances.length === 0 && matrixItems && matrixItems.length > 0) {
            let hasFs = matrixItems.some(i => (parseFloat(i.qty_fs) || 0) > 0);
            let hasHs = matrixItems.some(i => (parseFloat(i.qty_hs) || 0) > 0);
            if (hasFs) {
                const id = Date.now() + Math.random();
                sleeveInstances.push({ id: id, type: 'fs' });
                matrixItems.forEach(i => {
                    if (!sleeveValues[id]) sleeveValues[id] = {};
                    sleeveValues[id][i.size] = i.qty_fs;
                });
            }
            if (hasHs) {
                const id = Date.now() + Math.random();
                sleeveInstances.push({ id: id, type: 'hs' });
                matrixItems.forEach(i => {
                    if (!sleeveValues[id]) sleeveValues[id] = {};
                    sleeveValues[id][i.size] = i.qty_hs;
                });
            }
        }

        function syncReferenceNo() {
            const jobCardNo = $('#job_card_no').val();
            if(jobCardNo) {
                $('#reference_no').val(jobCardNo);
            }
        }
        $('#job_card_no').on('input', function() {
            $('#reference_no').val($(this).val());
        });
        if(!$('#reference_no').val()) {
            syncReferenceNo();
        }
    
        function calculateNoOfDays() {
            const issueVal = $('input[name="issue_date"]').val();
            const deliveryVal = $('input[name="delivery_date"]').val();

            const resetNoOfDays = () => {
                $('#no_of_days_display').val('');
                $('#no_of_days').val('');
            };

            if (!issueVal || !deliveryVal) {
                resetNoOfDays();
                return;
            }

            const parseDMY = (str) => {
                const parts = str.split('-');
                if (parts.length !== 3) {
                    return null;
                }

                const date = new Date(parts[2], parts[1] - 1, parts[0]);
                return Number.isNaN(date.getTime()) ? null : date;
            };

            const issueDate = parseDMY(issueVal);
            const deliveryDate = parseDMY(deliveryVal);

            if (!issueDate || !deliveryDate || deliveryDate < issueDate) {
                resetNoOfDays();
                return;
            }

            const diff = Math.round((deliveryDate - issueDate) / (1000 * 60 * 60 * 24));
            $('#no_of_days_display').val(diff);
            $('#no_of_days').val(diff);
        }

        $('input[name="issue_date"]').on('change input', function() {
            calculateNoOfDays();
            const issueVal = $(this).val();
            const deliveryInput = document.querySelector('input[name="delivery_date"]');
            if (issueVal && deliveryInput && deliveryInput._flatpickr) {
                const parseDMY = (str) => {
                    const parts = str.split('-');
                    if (parts.length !== 3) return null;
                    const date = new Date(parts[2], parts[1] - 1, parts[0]);
                    return Number.isNaN(date.getTime()) ? null : date;
                };
                const minDate = parseDMY(issueVal);
                if(minDate) {
                    deliveryInput._flatpickr.set('minDate', minDate);
                }
            }
        });

        $('input[name="delivery_date"]').on('change input', calculateNoOfDays);
        calculateNoOfDays();

        setTimeout(() => {
            $('input[name="issue_date"]').trigger('change');
        }, 100);

        function performStockCheck(isRecheck = false) {
            const form = $('form.common-form');
            if (form.attr('data-skip-validation') === 'true') return true;

            let isValid = true;
            let errors = [];
            let discrepancies = [];

            const artDataMap = {};

            $('tr.cat1-row, tr.cat2-row').each(function() {
                const artRaw = $(this).data('art');
                if (!artRaw) return;
                const art = String(artRaw).trim();

                if (!artDataMap[art]) {
                    artDataMap[art] = { 
                        default_fs_cons: 0, default_hs_cons: 0, size_wise_cons: {}, 
                        issued: 0, is_mtr: false,
                        cat_id: $(this).hasClass('cat2-row') ? 2 : 1
                    };

                    const $mtrInput = $(`.mtr-input[data-art="${art}"], .mtr-input[data-art="${artRaw}"]`);
                    if ($mtrInput.length) artDataMap[art].issued = parseFloat($mtrInput.val()) || 0;
                }
            });

            $('.pcs-cons-input, .mtr-input, .size-cons-input, .sleeve-qty-input').each(function() {
                const artRaw = $(this).data('art');
                if (!artRaw) return;
                const art = String(artRaw).trim();
                const val = parseFloat($(this).val()) || 0;
                const name = $(this).attr('name');
                const isFs = (name || "").includes('fs_qty') || (name || "").includes('fs_cons');
                const isSizeWise = $(this).hasClass('size-cons-input');
                const size = $(this).data('size'); 

                if (!artDataMap[art]) {
                    artDataMap[art] = { 
                        default_fs_cons: 0, default_hs_cons: 0, size_wise_cons: {}, 
                        issued: 0, is_mtr: false
                    };
                }

                if (isSizeWise) {
                    if (!artDataMap[art].size_wise_cons[size]) artDataMap[art].size_wise_cons[size] = { fs: 0, hs: 0 };
                    if (isFs) artDataMap[art].size_wise_cons[size].fs = val;
                    else artDataMap[art].size_wise_cons[size].hs = val;
                } else {
                    if (isFs) artDataMap[art].default_fs_cons = val;
                    else artDataMap[art].default_hs_cons = val;
                }
            });

            if (currentArtData && currentArtData.length) {                
                const clean = (s) => String(s || "").replace(/[^a-z0-9]/gi, '').toLowerCase();

                for (const art in artDataMap) {
                    const matchArt = String(art).trim().toLowerCase();
                    const fuzzyArt = clean(art);

                    let d = currentArtData.find(item => clean(item.art_no) === fuzzyArt);

                    if (d) {
                        const newStock = parseFloat(d.mtr) || 0;
                        const alreadyIssued = parseFloat(d.already_issued) || 0;
                        const totalAvailable = (d.total_available !== undefined && d.total_available !== null)
                            ? (parseFloat(d.total_available) || 0)
                            : (newStock + alreadyIssued);

                        artDataMap[art].issued = newStock;
                        artDataMap[art].total_available = totalAvailable;
                        if (d.store_category_id) artDataMap[art].cat_id = d.store_category_id;
                        if (d.raw_material_id) artDataMap[art].mat_id = d.raw_material_id;
                        if (d.grn_no) artDataMap[art].grn_no = d.grn_no;
                        if (d.uom_code) artDataMap[art].is_mtr = (String(d.uom_code).trim().toUpperCase() === 'MTR');
                        artDataMap[art].already_issued = alreadyIssued;

                        const $itemUsed = $(`.item-used-input`).filter(function() {
                            return clean($(this).data('art')) === fuzzyArt;
                        });

                        if ($itemUsed.length) {
                            const $row = $itemUsed.closest('tr');
                            $row.find('.item-total-qty').text(totalAvailable.toFixed(2));
                            $row.find('.total-qty-hidden').val(totalAvailable.toFixed(2));
                            $itemUsed.trigger('input'); 
                        }
                    }
                }
            }

            for (const art in artDataMap) {
                const data = artDataMap[art];
                let matrixTotal = 0;
                let enteredUsed = 0;
                let calcDetails = "";
                const $matrixRow = $('tr.cat1-row, tr.cat2-row').filter(function() { 
                    const rowArt = String($(this).data('art') || "").trim();
                    return rowArt === art;
                });

                if ($matrixRow.length > 0) {
                    enteredUsed = parseFloat($(`.used-qty-hidden[data-art="${art}"]`).val()) || 0;
                    matrixTotal = parseFloat($matrixRow.find('.qty-input').val()) || parseFloat($matrixRow.find('.row-total').val()) || 0;
                    const catId = data.cat_id;

                    if (catId == 1 || isCanvasMode()) { 
                        let lmRequired = 0;
                        const $lmTable = $(`.lay-mark-table[data-art="${art}"]`);
                        if ($lmTable.length) {
                            $lmTable.find('tbody tr.lay-mark-row').each(function() {
                                const mkMeter = parseFloat($(this).find('input[name$="[meter]"]').val()) || 0;
                                const mkLay = parseFloat($(this).find('input[name$="[no_of_lay]"]').val()) || 0;
                                lmRequired += (mkMeter * mkLay);
                            });
                        }

                        if (lmRequired > 0) {
                            matrixTotal = lmRequired;
                            calcDetails = `Calculated from Lay Marks: ${lmRequired.toFixed(2)}`;
                        } else {
                            matrixTotal = enteredUsed; 
                            calcDetails = `Manual Entry (Quantity Issued - Fabric): ${enteredUsed}`;
                        }
                    }
                } else {
                    enteredUsed = parseFloat($(`.item-used-input[data-art="${art}"]`).val()) || 0;
                    const artInfo = currentArtData ? currentArtData.find(d => String(d.art_no).trim() == String(art).trim()) : null;

                    if (artInfo) {
                        let fsCons = parseFloat($(`.pcs-cons-input[data-art="${art}"][name*="[fs_cons]"]`).val());
                        let hsCons = parseFloat($(`.pcs-cons-input[data-art="${art}"][name*="[hs_cons]"]`).val());

                        if (isNaN(fsCons)) fsCons = parseFloat(artInfo.fs_cons) || 0;
                        if (isNaN(hsCons)) hsCons = parseFloat(artInfo.hs_cons) || 0;

                        const tFS = parseFloat($('#total_qty_fs').val()) || 0;
                        const tHS = parseFloat($('#total_qty_hs').val()) || 0;

                        matrixTotal = (tFS * fsCons) + (tHS * hsCons);
                        calcDetails = `Auto-Calculated (${tFS} F/S × ${fsCons} + ${tHS} H/S × ${hsCons}): ${matrixTotal.toFixed(2)}`;
                    } else {
                        matrixTotal = enteredUsed;
                        calcDetails = `Manual Entry: ${enteredUsed}`;
                    }
                }

                const finalMatrixTotal = Math.round(matrixTotal * 1000) / 1000;
                const finalEnteredUsed = Math.round(enteredUsed * 1000) / 1000;
                const finalIssued = Math.round(data.issued * 1000) / 1000;

                if (finalMatrixTotal > finalEnteredUsed) {
                    isValid = false;
                    const $itemUsedInput = $(`.item-used-input[data-art="${art}"]`);
                    const diff = Math.round((finalMatrixTotal - finalEnteredUsed)*100)/100;
                    $itemUsedInput.parent().find('.dynamic-stock-error-container').html(`<i class="ri ri-alert-line me-1"></i>Shortage: ${diff} (Need: ${finalMatrixTotal})`);

                    const $matrixRow = $('tr.cat1-row, tr.cat2-row').filter(function() { 
                        return String($(this).data('art') || "").trim() === String(art).trim();
                    });
                    if ($matrixRow.length) {
                        $matrixRow.find('.row-total').parent().find('.dynamic-stock-error-container').html(`<i class="ri ri-alert-line me-1"></i>Shortage: ${diff}`);
                    }
                }

                const availableForCheck = (data.total_available !== undefined && data.total_available !== null)
                    ? data.total_available
                    : finalIssued;
                if ((finalMatrixTotal - availableForCheck) >= 0.01) {
                    errors.push({
                        art: art, required: finalMatrixTotal, issued: finalIssued, 
                        total_available: availableForCheck,
                        calc: calcDetails,
                        cat: data.cat_id || '', mat_id: data.mat_id || '', grn_no: data.grn_no || '',
                        already_issued: data.already_issued || 0
                    });
                }
            }

            if (errors.length > 0) {
                isValid = false; 
                console.log("Stock Validation Failed (Modal Required)", errors);
                const $tbody = $('#stockErrorTable tbody').empty();
                errors.forEach(err => {
                    const artInfo = currentArtData.find(item => String(item.art_no).trim() === String(err.art).trim());
                    discrepancies.push({
                        art: err.art,
                        name: artInfo ? artInfo.art_name : 'Raw Material/Fabric',
                        needed: err.required,
                        issued: err.issued,
                        total_available: err.total_available,
                        gap: err.required - err.total_available,
                        calc: err.calc,
                        cat: err.cat_id || '',
                        mat: err.mat_id || '',
                        grn: err.grn_no || '',
                        already_issued: err.already_issued || 0
                    });
                });
            }

            if (discrepancies.length > 0) {
                console.group("Stock Discrepancies Detected");
                console.table(discrepancies);
                console.groupEnd();

                const $tbody = $('#stockErrorTable tbody').empty();

                discrepancies.forEach(err => {
                    const searchUrl = `{{ url('stock_entries') }}?material_category=${err.cat}&material=${err.mat}&grn_no=${err.grn}&art_no=${encodeURIComponent(err.art)}`;
                    const shortageFormatted = parseFloat(err.gap).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });

                    $tbody.append(`
                        <tr class="align-middle border-bottom">
                            <td class="py-4 px-4 text-start">
                                <div class="d-flex flex-column text-start">
                                    <a href="${searchUrl}" target="_blank" class="text-primary fw-bolder fs-5 text-decoration-underline d-inline-flex align-items-center gap-1">
                                        ${err.art}
                                        <i class="ri ri-external-link-line small"></i>
                                    </a>
                                    <span class="extra-small text-secondary fw-bold text-uppercase">${err.name}</span>
                                    ${err.already_issued > 0 ? `<span class="extra-small text-success mt-1" style="font-size: 10px;"><i class="ri ri-check-double-line me-1"></i>Already Issued: ${err.already_issued}</span>` : ''}
                                    <span class="extra-small text-muted mt-1" style="font-size: 10px;">
                                        <i class="ri ri-information-line me-1"></i>Click Art No to view stock entries
                                    </span>
                                </div>
                            </td>
                            <td class="text-center py-4">
                                <div class="d-inline-flex flex-column">
                                    <span class="text-dark fw-bolder fs-5">${parseFloat(err.needed).toLocaleString()}</span>
                                    <span class="extra-small text-secondary fw-bold opacity-50 text-uppercase">Needed</span>
                                </div>
                            </td>
                            <td class="text-center py-4">
                                <div class="d-inline-flex flex-column">
                                    <span class="text-success fw-bolder fs-5">${parseFloat(err.total_available ?? err.issued).toLocaleString()}</span>
                                    <span class="extra-small text-success fw-bold opacity-50 text-uppercase">In Stock</span>
                                </div>
                            </td>
                            <td class="text-center py-4">
                                <div class="d-inline-flex flex-column">
                                    <span class="text-danger fw-bolder fs-5 shadow-sm px-2 rounded" style="background: rgba(255, 82, 82, 0.1);">${shortageFormatted}</span>
                                    <span class="extra-small text-danger fw-bold opacity-75 text-uppercase">Gap</span>
                                </div>
                            </td>
                        </tr>
                    `);
                });

                if (!isRecheck) {
                    new bootstrap.Modal(document.getElementById('stockValidationErrorModal')).show();
                }
                return false;
            } else {
                if (isRecheck) {
                    const modalEl = document.getElementById('stockValidationErrorModal');
                    const modalInstance = bootstrap.Modal.getOrCreateInstance(modalEl);
                    modalInstance.hide();

                    Swal.fire({
                        icon: 'success',
                        title: 'Stock Updated!',
                        text: 'Everything matches! Saving your Job Card automatically...',
                        timer: 2000,
                        showConfirmButton: false,
                        toast: true
                    }).then(() => {
                        $('form.common-form').attr('data-skip-validation', 'true');
                        $('form.common-form')[0].submit();
                    });
                }
                return true;
            }
        }

        function fetchFreshStockData() {
            return new Promise((resolve, reject) => {
                const poId = $('#purchase_order').val() || $('#purchase_order_id').val();
                const jobCardId = '{{ $jobCard ? $jobCard->id : "" }}';

                let selectedEntries = [];
                $('#stock-entry-hidden-inputs input[name="stock_entry_ids[]"]').each(function() {
                    selectedEntries.push($(this).val());
                });

                let url = '';
                let ajaxData = {};
                let requestType = 'GET';

                if (selectedEntries.length > 0) {
                    url = '{{ url("job_card_entries/get-stock-entry-details") }}';
                    ajaxData = { ids: selectedEntries, job_card_id: jobCardId, _token: '{{ csrf_token() }}' };
                    requestType = 'POST';
                } else if (poId) {
                    url = `{{ url('job_card_entries/check-stock') }}/${poId}`;
                    ajaxData = { job_card_id: jobCardId };
                } else {
                    resolve({ art_data: currentArtData || [] });
                    return;
                }

                $.ajax({
                    url: url,
                    type: requestType,
                    data: ajaxData,
                    cache: false, 
                    success: function(data) {
                        if (!data || !data.art_data) {
                            reject('Invalid data structure: ' + JSON.stringify(data));
                        } else {
                            resolve(data);
                        }
                    },
                    error: function(xhr) {
                        reject(`AJAX Error: ${xhr.status} - ${xhr.responseText}`);
                    }
                });
            });
        }

        $('form.common-form').on('submit', function(e) {
            if ($(this).attr('data-skip-validation') === 'true') return;

            e.preventDefault(); 
            $('.text-danger.small.fw-bold, .backend-error, .lay-mark-error').hide();
            $('.lay-mark-row .is-invalid').removeClass('is-invalid');

            if (!isJobCardCompleted && !isCanvasMode() && Array.isArray(currentArtData) && currentArtData.length > 0) {
                const hasFabricItem = currentArtData.some(function(d) {
                    const isDhotiItem = !!(d.is_dhoti || d.store_category_id == 7);
                    return !isDhotiItem && (d.store_category_id == 1);
                });
                if (!hasFabricItem) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Validation Error',
                        text: 'Please select at least one Fabric to proceed.',
                        confirmButtonColor: '#6200ee'
                    });
                    return false;
                }
            }

            let hasLayMarkError = false;
            $('.lay-mark-row').each(function() {
                const $row = $(this);
                
                // Validate Sizes
                const $sizesInput = $row.find('.sizes-input');
                if ($sizesInput.length) {
                    const sizesVal = $sizesInput.val();
                    if (!sizesVal || sizesVal.length === 0) {
                        $sizesInput.siblings('.lay-mark-error').show();
                        hasLayMarkError = true;
                    }
                }
                
                // Validate Sleeve
                const $sleeveInput = $row.find('.sleeve-input');
                if ($sleeveInput.length) {
                    if (!$sleeveInput.val()) {
                        $sleeveInput.addClass('is-invalid');
                        $sleeveInput.siblings('.lay-mark-error').show();
                        hasLayMarkError = true;
                    }
                }
                
                // Validate Meter
                const $meterInput = $row.find('.meter-input');
                if ($meterInput.length) {
                    const meterVal = parseFloat($meterInput.val());
                    if (isNaN(meterVal) || meterVal <= 0) {
                        $meterInput.addClass('is-invalid');
                        $meterInput.siblings('.lay-mark-error').show();
                        hasLayMarkError = true;
                    }
                }
                
                // Validate No Of Lay
                const $noOfLayInput = $row.find('.no-of-lay-input');
                if ($noOfLayInput.length) {
                    const layVal = parseFloat($noOfLayInput.val());
                    if (isNaN(layVal) || layVal <= 0) {
                        $noOfLayInput.addClass('is-invalid');
                        $noOfLayInput.siblings('.lay-mark-error').show();
                        hasLayMarkError = true;
                    }
                }
            });

            if (hasLayMarkError) {
                // Focus on the first error element
                $('.lay-mark-error:visible').first().closest('td').find('input, select').focus();
                return false;
            }

            const grandTotal = $('#article-qty-matrix-grand-total').text().trim();
            const total = parseFloat(grandTotal) || 0;

            @if($jobCard && $hasTasks && !$isFgConverted)
            const lockedTargetQty = parseFloat("{{ (float)($jobCard->grand_total_qty ?? 0) - (float)($jobCard->additional_qty ?? 0) }}") || 0;
            if (Math.abs(total - lockedTargetQty) > 0.01) {
                const diffVal = Math.round((total - lockedTargetQty) * 100) / 100;
                const diffMsg = diffVal > 0 ? `+${diffVal} Pcs Excess` : `${Math.abs(diffVal)} Pcs Shortage`;
                Swal.fire({
                    icon: 'error',
                    title: 'Total Quantity Mismatch',
                    html: `<div class="text-start">` +
                          `<p>Tasks have already been assigned for this Job Card.</p>` +
                          `<div class="p-2 border rounded bg-light mb-3">` +
                          `<div><b>Locked Target Quantity:</b> <span class="badge bg-primary fs-6">${lockedTargetQty} Pcs</span></div>` +
                          `<div class="mt-2"><b>Current Matrix Total:</b> <span class="badge bg-danger fs-6">${total} Pcs</span> (${diffMsg})</div>` +
                          `</div>` +
                          `<p class="text-danger mb-0">Total cutting quantity cannot be increased or decreased while tasks are assigned. The total sum must equal exactly <b>${lockedTargetQty} Pcs</b> before submitting.</p>` +
                          `</div>`,
                    confirmButtonText: 'Understand & Adjust'
                });
                return false;
            }
            @endif

            let missingFabricArtNos = [];
            $('.art-no-input').each(function() {
                const artNo = $(this).val();
                let rowQty = 0;
                $(`.sleeve-qty-input[data-art="${artNo}"]:not(.size-cons-input)`).each(function() {
                    rowQty += parseFloat($(this).val()) || 0;
                });
                if (rowQty <= 0) {
                    missingFabricArtNos.push(artNo);
                }
            });

            const $form = $(this);
            const $btn = $form.find('[type="submit"]');
            const originalHtml = $btn.html();

            const poId = $('#purchase_order').val() || $('#purchase_order_id').val();

            $btn.prop('disabled', true).html('<i class="ri ri-loader-4-line ri-spin"></i> Checking Stock...');

            fetchFreshStockData()
                .then(data => {
                    currentArtData = data.art_data;

                    const isValid = performStockCheck(false); 

                    if (isValid) {
                        $form.attr('data-skip-validation', 'true');
                        $form[0].submit(); 
                    } else {
                        $btn.prop('disabled', false).html(originalHtml);
                    }
                })
                .catch(err => {
                    console.warn('Stock fetch skipped or failed, submitting without validation:', err);
                    $form.attr('data-skip-validation', 'true');
                    $form[0].submit();
                });
        });

        $('#btn-recheck-stock').on('click', function() {
            const $btn = $(this);
            const originalHtml = $btn.html();
            $btn.prop('disabled', true).html('<i class="ri ri-loader-4-line ri-spin fs-5"></i> SYNCING...');
            fetchFreshStockData()
                .then(data => {
                    currentArtData = data.art_data;
                    const allClear = performStockCheck(true);
                    if (!allClear) {
                        $btn.prop('disabled', false).html(originalHtml);
                    }
                })
                .catch(err => {
                    alert('Failed to sync: ' + err);
                    $btn.prop('disabled', false).html(originalHtml);
                });
        });

        (function () {
            const $input       = $('#stock_entry_search');
            const $suggestions = $('#stock-entry-suggestions');
            const $tags        = $('#stock-entry-tags');
            const $hiddenWrap  = $('#stock-entry-hidden-inputs');
            const searchUrl    = '{{ url("job_card_entries/search-stock-entries") }}';
            const detailsUrl   = '{{ url("job_card_entries/get-stock-entry-details") }}';

            let selectedIds = [];
            let selectedEntries = [];
            let removedIds = [];
            let searchTimer = null;

            function syncSelectedIdsFromDom() {
                selectedIds = [];
                $hiddenWrap.find('input[name="stock_entry_ids[]"]').each(function () {
                    const v = String($(this).val());
                    if (v && !selectedIds.includes(v)) selectedIds.push(v);
                });
            }

            function renderStockTags() {
                const total = selectedEntries.length;
                $('#stock-selected-count').text(total);
                $('#stock-popover-count').text(total);

                $tags.empty();
                if (total === 0) {
                    $tags.append('<div class="text-center text-muted small py-2">No stock entries selected.</div>');
                    return;
                }

                selectedEntries.forEach(entry => {
                    const removeButton = isFgConverted
                        ? ''
                        : `<button type="button" class="btn btn-sm btn-icon btn-outline-danger flex-shrink-0" style="width: 24px; height: 24px; padding: 0;" data-remove="${entry.id}" title="Remove"><i class="ri ri-close-line" style="font-size: 14px;"></i></button>`;
                    const $item = $(`
                        <div class="d-flex align-items-center justify-content-between gap-2 px-2 py-1 border rounded bg-white" data-id="${entry.id}">
                            <span class="small fw-medium text-dark" style="font-size: 11.5px; line-height: 1.3; word-break: break-word;">${entry.text}</span>
                            ${removeButton}
                        </div>`);
                    $tags.append($item);
                });
            }

            $(document).on('click', '#stock-count-toggle', function (e) {
                e.preventDefault();
                e.stopPropagation();
                renderStockTags();
                $('#stock-entry-popover').toggle();
            });

            $(document).on('click', '#stock-popover-close', function (e) {
                e.preventDefault();
                e.stopPropagation();
                $('#stock-entry-popover').hide();
            });

            $(document).on('click', function (e) {
                if (!$(e.target).closest('#stock-entry-popover, #stock-count-toggle').length) {
                    $('#stock-entry-popover').hide();
                }
            });

            function addTag(id, text) {
                id = String(id);
                removedIds = removedIds.filter(x => x !== id);
                if (selectedIds.includes(id)) return;
                selectedIds.push(id);
                if (!selectedEntries.some(e => String(e.id) === id)) {
                    selectedEntries.push({ id: id, text: text });
                }
                $hiddenWrap.append(`<input type="hidden" name="stock_entry_ids[]" value="${id}">`);

                renderStockTags();
                refreshMatrixFromIds();
            }

            function removeTag(id) {
                id = String(id);
                selectedIds = selectedIds.filter(x => x !== id);
                selectedEntries = selectedEntries.filter(x => String(x.id) !== id);
                if (!removedIds.includes(id)) {
                    removedIds.push(id);
                }
                $hiddenWrap.find(`input[value="${id}"]`).remove();
                renderStockTags();
                refreshMatrixFromIds();
            }


            function refreshMatrixFromIds() {
                if (selectedIds.length === 0) {
                    $('#fabric-validation-error').hide();
                    $('#fabric-details-card').addClass('d-none');
                    $('#item-details-table-wrapper').addClass('d-none');
                    $('#no-materials-msg').removeClass('d-none');
                    $('#article-matrix-card').addClass('d-none');
                    return;
                }

                const jobCardId = '{{ $jobCard ? $jobCard->id : "" }}';
                
                // Force a clean POST request in the body so it NEVER uses a URL
                fetch(detailsUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ ids: selectedIds, removed_ids: removedIds, job_card_id: jobCardId })
                })
                .then(response => response.json())
                .then(data => {
                    currentArtNumbers = data.art_numbers;
                    currentArtData    = data.art_data;

                    let hasFabric = false;
                    let hasDhoti = false;
                    let hasCanvasMaterial = false;
                    if (data.art_data) {
                        data.art_data.forEach(d => { 
                            articleUoms[d.art_no] = d.uom_code; 
                            if (d.is_dhoti || d.store_category_id == 7) {
                                hasDhoti = true;
                            } else if (d.store_category_id == 1) {
                                hasFabric = true;
                                if (d.fabric_type_id && !$('#fabric_type_id').val()) {
                                    $('#fabric_type_id').val(d.fabric_type_id);
                                }
                            }
                            let name = ((d.art_name || d.name || d.art_no || '') + '').toUpperCase();
                            if (name.includes('CANVAS') || (d.art_no && d.art_no.toUpperCase().startsWith('AS-'))) {
                                hasCanvasMaterial = true;
                            }
                        });
                    }

                    if (!hasFabric && hasCanvasMaterial && !$('#brand').val()) {
                        $('#brand option').each(function() {
                            if ($(this).text().toUpperCase().includes('CANVAS')) {
                                $('#brand').val($(this).val()).trigger('change');
                            }
                        });
                    }

                    let isCanvas = isCanvasMode();

                    if (!isJobCardCompleted && !hasFabric && !isCanvas) {
                        $('#fabric-validation-error').hide();
                        Swal.fire({
                            icon: 'error',
                            title: 'Validation Error',
                            text: 'Please select at least one Fabric to proceed.',
                            confirmButtonColor: '#6200ee'
                        });
                        $('#fabric-details-card').addClass('d-none');
                        $('#article-matrix-card').addClass('d-none');
                        return;
                    }

                    $('#fabric-validation-error').hide();

                    $('#fabric-details-card').removeClass('d-none');
                    renderFabricDetails();
                    if (typeof renderItemDetailsTable === "function") {
                        renderItemDetailsTable(currentArtData);
                    }

                    if (typeof globalActiveSizes !== 'undefined') {
                        renderArticleQtyMatrix(data.art_numbers, globalActiveSizes.fs || [], globalActiveSizes.hs || []);
                    } else {
                        renderArticleQtyMatrix(data.art_numbers);
                    }

                    renderCuttingSizeTable(currentSizes, currentRatios);
                    if (typeof syncMatrixWithMasterTable === 'function') {
                        syncMatrixWithMasterTable(false);
                    }
                    if (typeof calculateMatrixFromLayMarks === 'function') {
                        calculateMatrixFromLayMarks();
                    }
                    updateQuantityRowVisibility();

                });
            }

            var $ac = $input.autocomplete({
                disabled: isFgConverted,
                source: function (request, response) {
                    $.get(searchUrl, { q: request.term, brand_id: $('#brand').val() }, function (data) {
                        const mappedResults = data.results.map(function(item) {
                            const isDisabled = selectedIds.includes(String(item.id));
                            return {
                                label: item.text,
                                value: item.text, 
                                id: item.id,      
                                se_no: item.se_no,
                                art_no: item.art_no,
                                name: item.name,
                                qty: item.qty,
                                disabled: isDisabled
                            };
                        });
                        response(mappedResults);
                    });
                },
                minLength: 1, 
                select: function (event, ui) {
                    event.preventDefault(); 
                    if (ui.item.disabled) return false;
                    addTag(ui.item.id, ui.item.label);
                    $input.val(''); 
                    return false;
                },
                focus: function(event, ui) {
                    event.preventDefault(); 
                    return false;
                }
            });

            var acInstance = $ac.data("ui-autocomplete") || $ac.data("autocomplete");
            if (acInstance) {
                acInstance._renderItem = function(ul, item) {
                    const disabledStyle = item.disabled ? 'opacity: 0.5; cursor: not-allowed; pointer-events: none;' : 'cursor: pointer; transition: background-color 0.2s;';
                    const disabledBadge = item.disabled ? '<span class="badge bg-secondary ms-2" style="font-size: 9px;">Selected</span>' : '';
                    
                    return $("<li>")
                        .append(`
                            <div class="d-flex justify-content-between align-items-center p-2 border autocomplete-custom-item mb-2 mx-2 rounded" style="${disabledStyle} box-shadow: 0 1px 2px rgba(0,0,0,0.02); background: #fff;">
                                <div>
                                    <div class="fw-bold text-primary mb-1" style="font-size: 13px;">${item.name} <span class="text-secondary ml-1">[${item.art_no}]</span>${disabledBadge}</div>
                                    <div class="small text-muted" style="font-size: 11px;"><i class="ri-hashtag"></i> ${item.se_no}</div>
                                </div>
                                <div class="badge bg-success-subtle text-success px-2 py-1" style="font-size: 11px;">
                                    ${item.qty}
                                </div>
                            </div>
                        `).appendTo(ul);
                };
            }

            $tags.on('click', '[data-remove]', function (e) {
                e.stopPropagation();
                removeTag($(this).data('remove'));
            });

            syncSelectedIdsFromDom();
            if (selectedIds.length > 0) {
                $('#generate-matrix-btn').prop('disabled', false);
            }
            if (window._initialStockEntries && window._initialStockEntries.length > 0) {
                window._initialStockEntries.forEach(function (entry) {
                    const idStr = String(entry.id);
                    if (!selectedIds.includes(idStr)) {
                        selectedIds.push(idStr);
                    }
                    if (!selectedEntries.some(e => String(e.id) === idStr)) {
                        selectedEntries.push({ id: idStr, text: entry.text });
                    }
                });
                renderStockTags();
            }

            let modalCurrentPage = 1;
            const modalPageSize = 10;
            let modalSearchQuery = '';

            function parseEntryText(text) {
                const parts = (text || '').split('|').map(p => p.trim());
                if (parts.length >= 4) {
                    return {
                        se_no: parts[0] || '-',
                        art_no: parts[1] || '-',
                        name: parts[2] || '-',
                        qty: parts[3] ? parts[3].replace(/^Qty:\s*/i, '') : '-'
                    };
                } else if (parts.length === 3) {
                    return {
                        se_no: parts[0] || '-',
                        art_no: '-',
                        name: parts[1] || '-',
                        qty: parts[2] ? parts[2].replace(/^Qty:\s*/i, '') : '-'
                    };
                } else if (parts.length === 2) {
                    return {
                        se_no: parts[0] || '-',
                        art_no: '-',
                        name: parts[1] || '-',
                        qty: '-'
                    };
                }
                return {
                    se_no: text || '-',
                    art_no: '-',
                    name: '-',
                    qty: '-'
                };
            }

            function renderModalTable() {
                const $tbody = $('#modal-stock-entries-tbody');
                const $pagination = $('#modal-pagination-list');
                const $summary = $('#modal-pagination-summary');
                const $badge = $('#modal-total-entries-badge');
                
                $badge.text(selectedEntries.length);

                let filtered = selectedEntries;
                if (modalSearchQuery.trim() !== '') {
                    const q = modalSearchQuery.toLowerCase();
                    filtered = selectedEntries.filter(e => (e.text || '').toLowerCase().includes(q));
                }

                const totalItems = filtered.length;
                const totalPages = Math.ceil(totalItems / modalPageSize) || 1;
                if (modalCurrentPage > totalPages) modalCurrentPage = totalPages;
                if (modalCurrentPage < 1) modalCurrentPage = 1;

                const startIdx = (modalCurrentPage - 1) * modalPageSize;
                const pageItems = filtered.slice(startIdx, startIdx + modalPageSize);

                $tbody.empty();
                if (pageItems.length === 0) {
                    $tbody.append('<tr><td colspan="6" class="text-center text-muted py-4">No matching stock entries found.</td></tr>');
                } else {
                    pageItems.forEach((entry, idx) => {
                        const parsed = parseEntryText(entry.text);
                        const rowNo = startIdx + idx + 1;
                        const removeBtn = isFgConverted ? '' : `<button type="button" class="btn btn-outline-danger btn-sm p-1 rounded-circle modal-remove-btn" data-remove="${entry.id}" title="Remove" style="width:26px;height:26px;line-height:1;"><i class="ri ri-delete-bin-line" style="font-size:13px;"></i></button>`;
                        
                        $tbody.append(`
                            <tr>
                                <td class="text-center fw-bold text-muted">${rowNo}</td>
                                <td class="text-center fw-bold text-primary">${parsed.se_no}</td>
                                <td class="text-center fw-semibold">${parsed.art_no}</td>
                                <td>${parsed.name}</td>
                                <td class="text-center"><span class="badge bg-success-subtle text-success px-2 py-1 font-monospace">${parsed.qty}</span></td>
                                <td class="text-center">${removeBtn}</td>
                            </tr>
                        `);
                    });
                }

                const endIdx = Math.min(startIdx + modalPageSize, totalItems);
                $summary.text(totalItems > 0 ? `Showing ${startIdx + 1} to ${endIdx} of ${totalItems} entries` : 'Showing 0 entries');

                $pagination.empty();
                if (totalPages > 1) {
                    $pagination.append(`
                        <li class="page-item ${modalCurrentPage === 1 ? 'disabled' : ''}">
                            <a class="page-link py-1 px-2 modal-page-link" href="#" data-page="${modalCurrentPage - 1}">Prev</a>
                        </li>
                    `);

                    let startPage = Math.max(1, modalCurrentPage - 2);
                    let endPage = Math.min(totalPages, modalCurrentPage + 2);
                    if (startPage > 1) {
                        $pagination.append(`<li class="page-item"><a class="page-link py-1 px-2 modal-page-link" href="#" data-page="1">1</a></li>`);
                        if (startPage > 2) $pagination.append(`<li class="page-item disabled"><span class="page-link py-1 px-2">...</span></li>`);
                    }

                    for (let p = startPage; p <= endPage; p++) {
                        $pagination.append(`
                            <li class="page-item ${p === modalCurrentPage ? 'active' : ''}">
                                <a class="page-link py-1 px-2 modal-page-link" href="#" data-page="${p}">${p}</a>
                            </li>
                        `);
                    }

                    if (endPage < totalPages) {
                        if (endPage < totalPages - 1) $pagination.append(`<li class="page-item disabled"><span class="page-link py-1 px-2">...</span></li>`);
                        $pagination.append(`<li class="page-item"><a class="page-link py-1 px-2 modal-page-link" href="#" data-page="${totalPages}">${totalPages}</a></li>`);
                    }

                    $pagination.append(`
                        <li class="page-item ${modalCurrentPage === totalPages ? 'disabled' : ''}">
                            <a class="page-link py-1 px-2 modal-page-link" href="#" data-page="${modalCurrentPage + 1}">Next</a>
                        </li>
                    `);
                }
            }

            $(document).on('click', '#btn-open-stock-modal', function() {
                modalCurrentPage = 1;
                modalSearchQuery = '';
                $('#modal-stock-entry-search').val('');
                renderModalTable();
                $('#allStockEntriesModal').modal('show');
            });

            $(document).on('input', '#modal-stock-entry-search', function() {
                modalSearchQuery = $(this).val();
                modalCurrentPage = 1;
                renderModalTable();
            });

            $(document).on('click', '.modal-page-link', function(e) {
                e.preventDefault();
                const page = parseInt($(this).data('page'));
                if (page && page !== modalCurrentPage) {
                    modalCurrentPage = page;
                    renderModalTable();
                }
            });

            $(document).on('click', '.modal-remove-btn', function() {
                const id = $(this).data('remove');
                removeTag(id);
                renderModalTable();
            });

            if (selectedIds.length > 0) {
                const jobCardId = '{{ $jobCard ? $jobCard->id : "" }}';
                
                fetch(detailsUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ ids: selectedIds, removed_ids: removedIds, job_card_id: jobCardId })
                })
                .then(response => response.json())
                .then(data => {
                    currentArtNumbers = data.art_numbers;
                    currentArtData    = data.art_data;
                    applyCanvasLogic();

                    if (typeof renderItemDetailsTable === "function") {
                        renderItemDetailsTable(currentArtData);
                    }

                    const isRestoredFromOld = (oldFabrics && Object.keys(oldFabrics).length > 0);

                    if (isRestoredFromOld) {
                        renderFabricDetails();
                        renderArticleQtyMatrix(currentArtNumbers, globalActiveSizes.fs, globalActiveSizes.hs);
                        calculateMatrixFromLayMarks();
                        updateQuantityRowVisibility();
                        calculateMatrixTotals(true);
                        if (typeof renderItemDetailsTable === "function") {
                            renderItemDetailsTable(currentArtData);
                        }
                        renderCuttingSizeTable(currentSizes, currentRatios);
                    } else if (window._initialStockEntries && window._initialStockEntries.length > 0) {
                        renderFabricDetails();
                        renderArticleQtyMatrix(currentArtNumbers, globalActiveSizes.fs, globalActiveSizes.hs);
                        calculateMatrixFromLayMarks();
                        updateQuantityRowVisibility();
                        calculateMatrixTotals(true);
                        renderCuttingSizeTable(currentSizes, currentRatios);
                    } else {
                        if (!isEditMode && $('#fabric-details-body tr').length === 0) {
                            $('#fabric-details-card').removeClass('d-none');
                            renderFabricDetails();
                            renderCuttingSizeTable(currentSizes, currentRatios);
                            updateQuantityRowVisibility();
                        } else {
                            renderFabricDetails(); 
                            renderCuttingSizeTable(currentSizes, currentRatios); 
                            syncMatrixWithMasterTable(false);
                            renderArticleQtyMatrix(currentArtNumbers, globalActiveSizes.fs, globalActiveSizes.hs);
                            calculateMatrixFromLayMarks();
                            updateQuantityRowVisibility();
                        }
                    }
                });
            }
        })();

        const initialPoId = $('#purchase_order').val();
        if (initialPoId) {
            $.get(`{{ url('job_card_entries/get-po-details') }}/${initialPoId}`, function(data) {
                currentArtNumbers = data.art_numbers;
                currentArtData = data.art_data;
                applyCanvasLogic();

                if (!isEditMode && $('#fabric-details-body tr').length === 0) {
                    $('#fabric-details-card').removeClass('d-none');
                    renderFabricDetails();
                    if (typeof renderItemDetailsTable === "function") {
                        renderItemDetailsTable(currentArtData);
                    }
                    renderCuttingSizeTable(currentSizes, currentRatios);
                    renderArticleQtyMatrix(currentArtNumbers, globalActiveSizes.fs, globalActiveSizes.hs);
                    calculateMatrixFromLayMarks();
                    updateQuantityRowVisibility();
                } else {
                    renderFabricDetails(); 
                    if (typeof renderItemDetailsTable === "function") {
                        renderItemDetailsTable(currentArtData);
                    }
                    renderCuttingSizeTable(currentSizes, currentRatios); 
                    syncMatrixWithMasterTable(!(isEditMode && existingMatrix && existingMatrix.length > 0));
                    renderArticleQtyMatrix(currentArtNumbers, globalActiveSizes.fs, globalActiveSizes.hs);
                    calculateMatrixFromLayMarks();
                    updateQuantityRowVisibility();
                }
            });
        }

        function getBestCanvasMaterial(size, baseMatVal, savedSpecificVal) {
            if (savedSpecificVal && typeof canvasRawMaterials !== 'undefined' && canvasRawMaterials.some(rm => (rm.name || '').toUpperCase().trim() === String(savedSpecificVal).toUpperCase().trim())) {
                return savedSpecificVal;
            }
            if (typeof canvasRawMaterials === 'undefined' || !canvasRawMaterials.length) {
                return savedSpecificVal || baseMatVal || '';
            }
            const cleanSize = String(size).trim().toUpperCase();
            
            let basePrefix = '';
            if (baseMatVal) {
                basePrefix = String(baseMatVal).replace(/\b(\d+)\s*(SIZE)?\b/gi, '').replace(/[-_]/g, ' ').replace(/\s+/g, ' ').trim().toUpperCase();
            }
            
            // 1. If baseMatVal has a size-specific variant matching this size (e.g. TAILOR FIT COLLAR DOUBLE CANVAS -> ... 36 SIZE)
            if (basePrefix && basePrefix.length > 2) {
                const words = basePrefix.split(' ').filter(w => w.length > 2);
                let match = canvasRawMaterials.find(rm => {
                    const nm = (rm.name || '').toUpperCase();
                    const hasPrefix = nm.includes(basePrefix) || (words.length > 0 && words.every(w => nm.includes(w)));
                    const hasSize = new RegExp(`(^|\\s|-|_)${cleanSize}(\\s|SIZE|$|-)`, 'i').test(nm);
                    return hasPrefix && hasSize;
                });
                if (match) return match.name;
            }
            
            // 2. If baseMatVal itself exists in canvasRawMaterials (e.g. "8450 BOTTOM COLLAR CANVAS"), preserve it
            if (baseMatVal && canvasRawMaterials.some(rm => (rm.name || '').toUpperCase().trim() === String(baseMatVal).toUpperCase().trim())) {
                return baseMatVal;
            }

            return savedSpecificVal || baseMatVal || '';
        }

        function renderArticleQtyMatrix(artNumbers, activeFsSizes = [], activeHsSizes = []) {
            activeFsSizes = [...new Set(activeFsSizes)];
            activeHsSizes = [...new Set(activeHsSizes)];
            const $table = $('#article-qty-matrix');
            const $thead = $table.find('thead');
            const $tbody = $('#article-qty-matrix-body');
            const $tfoot = $table.find('tfoot');

            const capturedMatrix = {};
            $tbody.find('tr').each(function() {
                const art = String($(this).data('art') || "").trim();
                const size = String($(this).data('size') || "").trim();
                if (art) {
                    if (!capturedMatrix[art]) capturedMatrix[art] = {};
                    if (size) {
                        const fgVal = $(this).find('.fg-art-input').val();
                        if (fgVal !== undefined && fgVal !== 'null' && fgVal !== null) {
                            capturedMatrix[art]['fg_art_no_' + size] = fgVal;
                        }
                        const matVal = $(this).find('.canvas-material-select').val();
                        if (matVal !== undefined && matVal !== 'null' && matVal !== null) {
                            capturedMatrix[art]['material_name_' + size] = matVal;
                        }
                    } else {
                        const fgVal = $(this).find('.fg-art-input').val();
                        if (fgVal !== undefined && fgVal !== 'null' && fgVal !== null) {
                            capturedMatrix[art]['fg_art_no'] = fgVal;
                        }
                        const matVal = $(this).find('.canvas-material-select').val();
                        if (matVal !== undefined && matVal !== 'null' && matVal !== null) {
                            capturedMatrix[art]['material_name'] = matVal;
                        }
                    }
                    $(this).find('.qty-input').each(function() {
                        const col = $(this).data('col');
                        if (col) {
                            capturedMatrix[art][col.replace('-', '_')] = $(this).val();
                        }
                    });
                }
            });

            $thead.empty();
            $tbody.empty();
            $tfoot.empty();

            if (!artNumbers || artNumbers.length === 0) return;

            let isCanvas = isCanvasMode();

            if (isCanvas) {
                const headHtml = `
                    <tr class="text-center bg-light">
                        <th class="align-middle text-center py-2" style="width: 15%;">ART NO</th>
                        <th class="align-middle text-center py-2" style="width: 10%;">SIZE</th>
                        <th class="align-middle text-center py-2" style="width: 15%;">QTY (PCS)</th>
                        <th class="align-middle text-center py-2" style="width: 35%;">CANVAS MATERIAL</th>
                        <th class="align-middle text-center py-2" style="width: 25%;">FG ART NO / RECEIPT STYLE NAME</th>
                    </tr>`;
                $thead.append(headHtml);

                const sizesToRender = activeFsSizes.length > 0 ? activeFsSizes : currentSizes;

                artNumbers.forEach((art, index) => {
                    art = String(art).trim();
                    const normalizedArt = String(art).replace(/\s+/g, '').split('|')[0];
                const existingRow = isEditMode && existingMatrix.length > 0
                    ? ((existingMatrix[index] && String(existingMatrix[index].art_no).replace(/\s+/g, '').split('|')[0] == normalizedArt)
                        ? existingMatrix[index]
                        : existingMatrix.find(r => String(r.art_no).replace(/\s+/g, '').split('|')[0] == normalizedArt))
                    : null;
                    let oldRow = (oldMatrix && oldMatrix.length > 0) ? Object.values(oldMatrix).find(r => String(r.art_no).split('|')[0].trim() == String(art).split('|')[0].trim()) : null;

                    let uom = (articleUoms[art] || 'PCS').toUpperCase();
                    let artName = '';
                    let catId = 1;
                    let actualArt = art;

                    if (currentArtData && currentArtData.length > 0) {
                        const d = currentArtData.find(d => String(d.art_no).trim() == String(art).trim());
                        if (d) {
                            artName = d.art_name || '';
                            uom = (d.uom_code || uom).toUpperCase();
                            catId = d.store_category_id || 1;
                            if (d.actual_art_no) actualArt = d.actual_art_no;
                        }
                    }

                    let resolvedArtName = artName || (typeof rawMaterialMap !== 'undefined' && rawMaterialMap[String(art).trim()] ? rawMaterialMap[String(art).trim()] : '');

                    const isLocked = isFgConverted;
                    const isTaskReadOnly = isLocked ? 'readonly tabindex="-1"' : '';
                    const readonlyAttr = isTaskReadOnly;

                    let savedSizeMap = null;
                    if (existingRow && existingRow.fg_art_no) {
                        try {
                            if (String(existingRow.fg_art_no).trim().startsWith('{')) {
                                savedSizeMap = JSON.parse(existingRow.fg_art_no);
                            }
                        } catch(e) {}
                    }

                    let defaultBaseMat = (capturedMatrix[art] && (capturedMatrix[art].fg_art_no || capturedMatrix[art].material_name)) || (oldRow && (oldRow.fg_art_no || oldRow.material_name)) || (existingRow && existingRow.fg_art_no && !savedSizeMap && existingRow.fg_art_no !== actualArt ? existingRow.fg_art_no : null) || resolvedArtName || actualArt || art;

                    const findMatchingCanvasMaterial = function(baseStr, targetSize) {
                        if (!baseStr || typeof canvasRawMaterials === 'undefined' || !canvasRawMaterials.length) return null;
                        const baseClean = String(baseStr).trim();
                        
                        // 1. Direct match with target size replacement
                        const replaced = baseClean.replace(/\b\d+(\s*SIZE)?\b/i, function(match) {
                            return match.toUpperCase().includes('SIZE') ? `${targetSize} SIZE` : targetSize;
                        });

                        let match = canvasRawMaterials.find(rm => (rm.name || '').toUpperCase().trim() === replaced.toUpperCase().trim() || (rm.code || '').toUpperCase().trim() === replaced.toUpperCase().trim());
                        if (match) return match.name || match.code;

                        // 2. Try with ' SIZE' suffix
                        const withSize = replaced.replace(new RegExp(`\\b${targetSize}\\b`, 'i'), `${targetSize} SIZE`);
                        match = canvasRawMaterials.find(rm => (rm.name || '').toUpperCase().trim() === withSize.toUpperCase().trim() || (rm.code || '').toUpperCase().trim() === withSize.toUpperCase().trim());
                        if (match) return match.name || match.code;

                        // 3. Match tokens
                        const cleanTokens = baseClean.replace(/\b\d+(\s*SIZE)?\b/gi, '').trim().split(/\s+/).filter(t => t.length > 2);
                        if (cleanTokens.length > 0) {
                            match = canvasRawMaterials.find(rm => {
                                const rmName = (rm.name || '').toUpperCase();
                                const hasAllTokens = cleanTokens.every(t => rmName.includes(t.toUpperCase()));
                                const hasSize = new RegExp(`\\b${targetSize}(\\s*SIZE)?\\b`, 'i').test(rmName);
                                return hasAllTokens && hasSize;
                            });
                            if (match) return match.name || match.code;
                        }

                        return null;
                    };

                    sizesToRender.forEach((s) => {
                        let fsVal = '';
                        const key = `fs_${s}`;
                        if (capturedMatrix[art] && capturedMatrix[art][key] !== undefined) {
                            fsVal = capturedMatrix[art][key];
                        } else if (oldRow && oldRow[key] !== undefined) {
                            fsVal = oldRow[key];
                        } else if (existingRow && existingRow.quantities) {
                            const q = existingRow.quantities.find(q => String(q.size) === String(s));
                            fsVal = (q && q.qty_fs != null) ? parseFloat(q.qty_fs) : '';
                        } else {
                            const $direct = $(`.qty-direct-input[data-type="fs"][data-size="${s}"]`);
                            if ($direct.length && $direct.val()) {
                                fsVal = $direct.val();
                            }
                        }

                        let savedMatForSize = (savedSizeMap && savedSizeMap[s]) || (capturedMatrix[art] && (capturedMatrix[art]['material_name_' + s] || capturedMatrix[art]['material_name'])) || (oldRow && (oldRow['material_name_' + s] || oldRow['material_name'])) || '';
                        
                        let chosenMatName = '';
                        if (savedMatForSize && typeof canvasRawMaterials !== 'undefined' && canvasRawMaterials.some(rm => (rm.name || '').toUpperCase().trim() === String(savedMatForSize).toUpperCase().trim())) {
                            chosenMatName = savedMatForSize;
                        }

                        // Auto-detect matching canvas material for this size from base name if not explicitly saved
                        if (!chosenMatName && defaultBaseMat) {
                            const autoMatch = findMatchingCanvasMaterial(defaultBaseMat, s);
                            if (autoMatch) {
                                chosenMatName = autoMatch;
                            }
                        }

                        let optHtml = `<option value="">-- Select Material --</option>`;
                        if (typeof canvasRawMaterials !== 'undefined' && canvasRawMaterials.length > 0) {
                            canvasRawMaterials.forEach(rm => {
                                let rmName = rm.name || rm.code || '';
                                let isSelected = (chosenMatName && rmName.toUpperCase().trim() === String(chosenMatName).toUpperCase().trim());
                                optHtml += `<option value="${rmName}" data-code="${rm.code || ''}" data-id="${rm.id}" ${isSelected ? 'selected' : ''}>${rmName}</option>`;
                            });
                        }

                        let curFgArtNo = (savedSizeMap && savedSizeMap[s]) || (capturedMatrix[art] && (capturedMatrix[art]['fg_art_no_' + s] || capturedMatrix[art]['fg_art_no'])) || (oldRow && (oldRow['fg_art_no_' + s] || oldRow['fg_art_no'])) || (existingRow && existingRow.fg_art_no && !savedSizeMap && existingRow.fg_art_no !== actualArt ? existingRow.fg_art_no : null) || chosenMatName || resolvedArtName || defaultBaseMat || actualArt || art;

                        // Make sure FG Art No for this specific size reflects the size-matched name
                        if (savedSizeMap && savedSizeMap[s]) {
                            curFgArtNo = savedSizeMap[s];
                        } else if (chosenMatName) {
                            curFgArtNo = chosenMatName;
                        } else if (defaultBaseMat && typeof defaultBaseMat === 'string') {
                            const sizeMatchedFg = findMatchingCanvasMaterial(defaultBaseMat, s);
                            if (sizeMatchedFg) {
                                curFgArtNo = sizeMatchedFg;
                            } else if (/\b\d+(\s*SIZE)?\b/i.test(defaultBaseMat)) {
                                curFgArtNo = defaultBaseMat.replace(/\b\d+(\s*SIZE)?\b/i, function(match) {
                                    return match.toUpperCase().includes('SIZE') ? `${s} SIZE` : s;
                                });
                            }
                        }

                        let rowHtml = `
                            <tr class="cat1-row canvas-portrait-row" data-uom="${uom}" data-art="${art}" data-size="${s}" data-category="${catId}" data-index="${index}">
                                <td class="text-center align-middle">
                                    <span class="fw-bold small">${actualArt}</span>
                                    <input type="hidden" name="article_matrix[${index}][art_no]" value="${art}">
                                </td>
                                <td class="text-center align-middle">
                                    <span class="badge bg-primary fs-6 px-3 py-1">${s}</span>
                                </td>
                                <td class="text-center align-middle">
                                    <input type="number" step="1" min="0" name="article_matrix[${index}][fs_${s}]" class="form-control form-control-sm qty-input text-center fw-bold" data-col="fs-${s}" data-art="${art}" data-size="${s}" value="${fsVal}" ${readonlyAttr} placeholder="0">
                                </td>
                                <td class="align-middle">
                                    <select name="article_matrix[${index}][size_materials][${s}]" class="form-select form-select-sm canvas-material-select" data-index="${index}" data-art="${art}" data-size="${s}" style="width: 100%;" ${isFgConverted ? 'disabled' : ''}>
                                        ${optHtml}
                                    </select>
                                    ${isFgConverted ? `<input type="hidden" name="article_matrix[${index}][size_materials][${s}]" value="${chosenMatName}">` : ''}
                                </td>
                                <td class="align-middle">
                                    <div class="input-group input-group-sm">
                                        <input type="text" name="article_matrix[${index}][size_fg_art_nos][${s}]" class="form-control form-control-sm text-center fw-semibold fg-art-input ${isFgConverted ? 'bg-light' : ''}" data-size="${s}" placeholder="FG Art No" value="${curFgArtNo}" ${isFgConverted ? 'readonly tabindex="-1"' : ''} title="${isFgConverted ? 'Locked: Already Converted to FG' : 'Finished Good Art No / Receipt Style'}">
                                        ${isFgConverted ? `<span class="input-group-text bg-light text-muted px-2" title="Locked: Already Converted to FG"><i class="ri ri-lock-2-line"></i></span>` : ''}
                                    </div>
                                </td>
                            </tr>`;
                        $tbody.append(rowHtml);
                    });

                    $tbody.append(`
                        <tr style="display:none;">
                            <td colspan="5">
                                <input type="hidden" name="article_matrix[${index}][fg_art_no]" id="canvas_main_fg_${index}" value="${defaultBaseMat}">
                                <input type="hidden" name="article_matrix[${index}][material_name]" id="canvas_main_material_${index}" value="${defaultBaseMat}">
                            </td>
                        </tr>
                    `);
                });

                const footHtml = `
                    <tr>
                        <td colspan="2" class="fw-bold text-center small py-2">CUTTING TOTAL (PCS)</td>
                        <td><div id="article-qty-matrix-grand-total" class="grand-total text-center fw-bold py-1 border rounded small" style="min-height: 30px;">0</div></td>
                        <td colspan="2"></td>
                    </tr>`;
                $tfoot.append(footHtml);

                if ($tbody.find('.canvas-material-select').length > 0) {
                    $tbody.find('.canvas-material-select').select2({
                        width: '100%',
                        placeholder: '-- Select Material --'
                    }).on('change select2:select', function(e, fromCascade) {
                        if (fromCascade) return;
                        const selectedVal = $(this).val();
                        const curSize = String($(this).data('size') || '').trim();
                        const $row = $(this).closest('tr');
                        const $fgInput = $row.find('.fg-art-input');
                        const rowIdx = $row.data('index');
                        if (selectedVal) {
                            $fgInput.val(selectedVal);
                            $(`#canvas_main_fg_${rowIdx}`).val(selectedVal);
                            $(`#canvas_main_material_${rowIdx}`).val(selectedVal);
                        } else {
                            const art = $row.data('art') || '';
                            $fgInput.val(art);
                        }

                        // Pre-select matching materials for all remaining sizes automatically!
                        if (selectedVal && curSize) {
                            $tbody.find('.canvas-portrait-row').each(function() {
                                const otherSize = String($(this).data('size') || '').trim();
                                if (otherSize && otherSize !== curSize) {
                                    const $otherSelect = $(this).find('.canvas-material-select');
                                    const matchedVal = findMatchingCanvasMaterial(selectedVal, otherSize);
                                    if (matchedVal) {
                                        $otherSelect.val(matchedVal).trigger('change', [true]);
                                        $(this).find('.fg-art-input').val(matchedVal);
                                    }
                                }
                            });
                        }
                    });
                }

                calculateMatrixTotals(true);
                return;
            }

            const headHtml = `
                <tr>
                    <th rowspan="2" class="align-middle" style="min-width: 170px;">ART NO / FG ART NO</th>
                    ${activeFsSizes.length > 0 ? `<th colspan="${activeFsSizes.length}">F/S</th>` : ''}
                    ${activeHsSizes.length > 0 ? `<th colspan="${activeHsSizes.length}">H/S</th>` : ''}
                    <th rowspan="2" class="align-middle">TOTAL</th>
                </tr>
                <tr class="size-headers">
                    ${activeFsSizes.map(s => `<th class="mat-fs-head">${s}</th>`).join('')}
                    ${activeHsSizes.map(s => `<th class="mat-hs-head">${s}</th>`).join('')}
                </tr>`;
            $thead.append(headHtml);

            artNumbers.forEach((art, index) => {
                art = String(art).trim();
                const normalizedArt = String(art).replace(/\s+/g, '').split('|')[0];
                const existingRow = isEditMode && existingMatrix.length > 0
                    ? ((existingMatrix[index] && String(existingMatrix[index].art_no).replace(/\s+/g, '').split('|')[0] == normalizedArt)
                        ? existingMatrix[index]
                        : existingMatrix.find(r => String(r.art_no).replace(/\s+/g, '').split('|')[0] == normalizedArt))
                    : null;

                let oldRow = null;
                if (oldMatrix && oldMatrix.length > 0) {
                    oldRow = Object.values(oldMatrix).find(r => String(r.art_no).split('|')[0].trim() == String(art).split('|')[0].trim());
                }

                let uom = (articleUoms[art] || 'PCS').toUpperCase();
                let artName = '';
                let catId = 1;
                let actualArt = art;

                if (currentArtData && currentArtData.length > 0) {
                    const d = currentArtData.find(d => String(d.art_no).trim() == String(art).trim());
                    if (d) {
                        artName = d.art_name || '';
                        uom = (d.uom_code || uom).toUpperCase();
                        catId = d.store_category_id || 1;
                        if (d.actual_art_no) actualArt = d.actual_art_no;
                    }
                }

                let artWidth = '';
                const $liveWidthInput = $(`input[name="fabrics[${index}][width]"]`);
                const oldF = (oldFabrics && Object.keys(oldFabrics).length > 0) 
                    ? Object.values(oldFabrics).find(f => String(f.art_no).split('|')[0].trim() == String(art).split('|')[0].trim()) 
                    : null;

                if ($liveWidthInput.length && $liveWidthInput.val()) {
                    artWidth = $liveWidthInput.val();
                } else if (oldF && oldF.width) {
                    artWidth = oldF.width;
                } else if (existingRow && existingRow.width) {
                    artWidth = existingRow.width;
                }
                const widthDisplay = artWidth ? artWidth : '-';

                const matchedArt = (currentArtData && currentArtData.length > 0)
                    ? currentArtData.find(d => String(d.art_no).trim() == String(art).trim())
                    : null;
                const isDhoti = !!(matchedArt && (matchedArt.is_dhoti || matchedArt.store_category_id == 7));
                const isFabric = !isDhoti && (catId == 1);
                if (!isFabric && !isCanvas) return;

                let hasAutoCons = false;
                if (matchedArt && !isFabric && (matchedArt.fs_cons != null || matchedArt.hs_cons != null)) {
                    hasAutoCons = true;
                }

                const isLocked = isFgConverted;
                const isTaskReadOnly = isLocked ? 'readonly tabindex="-1"' : '';
                const readonlyAttr = (!isFabric && !hasAutoCons && !isCanvas) ? '' : ((isFabric || isCanvas) ? isTaskReadOnly : 'readonly tabindex="-1"');
                const rowClass = (isFabric || isCanvas) ? 'cat1-row' : (hasAutoCons ? 'cat2-row-auto' : 'cat2-row-manual');
                const styleAttr = (isFabric || hasAutoCons || isCanvas) ? '' : 'style="display: none;"';

                let fgArtNo = '';
                if (capturedMatrix[art] && capturedMatrix[art].fg_art_no !== undefined && capturedMatrix[art].fg_art_no !== null && capturedMatrix[art].fg_art_no !== 'null' && String(capturedMatrix[art].fg_art_no).trim() !== '') {
                    fgArtNo = capturedMatrix[art].fg_art_no;
                } else if (oldRow && oldRow.fg_art_no !== undefined && oldRow.fg_art_no !== null && oldRow.fg_art_no !== 'null' && String(oldRow.fg_art_no).trim() !== '') {
                    fgArtNo = oldRow.fg_art_no;
                } else if (existingRow && existingRow.fg_art_no && existingRow.fg_art_no !== 'null' && String(existingRow.fg_art_no).trim() !== '') {
                    fgArtNo = existingRow.fg_art_no;
                }

                if (!fgArtNo || fgArtNo === 'null' || fgArtNo === null || String(fgArtNo).trim() === '') {
                    fgArtNo = actualArt || art;
                }

                let materialNameHtml = `<div class="small text-muted text-center mb-1" style="font-size: 10px; line-height: 1.1;">${artName}</div>`;

                let rowHtml = `<tr class="${rowClass}" data-uom="${uom}" data-art="${art}" data-category="${catId}" data-is-dhoti="${isDhoti ? '1' : '0'}" data-index="${index}" ${styleAttr}>
                                <td style="min-width: 170px;">
                                    <div class="border rounded p-1 mb-1 text-center fw-bold small bg-light">${actualArt}</div>
                                    <input type="hidden" name="article_matrix[${index}][art_no]" value="${art}">
                                    ${materialNameHtml}
                                    <div class="mt-1">
                                        <div class="input-group input-group-sm">
                                            <input type="text" name="article_matrix[${index}][fg_art_no]" class="form-control form-control-sm text-center fw-semibold fg-art-input ${isFgConverted ? 'bg-light' : ''}" placeholder="FG Art No" value="${fgArtNo}" ${isFgConverted ? 'readonly tabindex="-1"' : ''} title="${isFgConverted ? 'Locked: Already Converted to FG' : 'Finished Good Art No / Receipt Style'}">
                                            ${isFgConverted ? `<span class="input-group-text bg-light text-muted px-2" title="Locked: Already Converted to FG"><i class="ri ri-lock-2-line"></i></span>` : ''}
                                        </div>
                                    </div>
                                </td>`;

                activeFsSizes.forEach(s => {
                    let fsVal = '';
                    const key = `fs_${s}`;
                    if (capturedMatrix[art] && capturedMatrix[art][key] !== undefined) {
                        fsVal = capturedMatrix[art][key];
                    } else if (oldRow && oldRow[key] !== undefined) {
                        fsVal = oldRow[key];
                    } else if (existingRow && existingRow.quantities) {
                        const q = existingRow.quantities.find(q => String(q.size) === String(s));
                        fsVal = (q && q.qty_fs != null) ? parseFloat(q.qty_fs) : '';
                    }
                    const isEmptySize = isSizeMarkedEmpty('fs', s) && !(parseFloat(fsVal) > 0);
                    if (isEmptySize) fsVal = '';
                    const cellPlaceholder = isEmptySize ? '' : '0';
                    rowHtml += `<td><input type="number" step="1" min="0" name="article_matrix[${index}][fs_${s}]" class="form-control form-control-sm qty-input text-center" data-col="fs-${s}" data-art="${art}" value="${fsVal}" ${readonlyAttr} placeholder="${cellPlaceholder}"></td>`;
                });

                activeHsSizes.forEach(s => {
                    let hsVal = '';
                    const key = `hs_${s}`;
                    if (capturedMatrix[art] && capturedMatrix[art][key] !== undefined) {
                        hsVal = capturedMatrix[art][key];
                    } else if (oldRow && oldRow[key] !== undefined) {
                        hsVal = oldRow[key];
                    } else if (existingRow && existingRow.quantities) {
                        const q = existingRow.quantities.find(q => String(q.size) === String(s));
                        hsVal = (q && q.qty_hs != null) ? parseFloat(q.qty_hs) : '';
                    }
                    const isEmptySize = isSizeMarkedEmpty('hs', s) && !(parseFloat(hsVal) > 0);
                    if (isEmptySize) hsVal = '';
                    const cellPlaceholder = isEmptySize ? '' : '0';
                    rowHtml += `<td><input type="number" step="1" min="0" name="article_matrix[${index}][hs_${s}]" class="form-control form-control-sm qty-input text-center" data-col="hs-${s}" data-art="${art}" value="${hsVal}" ${readonlyAttr} placeholder="${cellPlaceholder}"></td>`;
                });

                rowHtml += `<td><input type="text" class="form-control form-control-sm row-total text-center fw-bold" readonly tabindex="-1"></td></tr>`;
                $tbody.append(rowHtml);
            });

            const footHtml = `
                <tr>
                    <td class="fw-bold text-center small">CUTTING TOTAL (PCS)</td>
                    ${activeFsSizes.map(s => `<td><div class="col-total text-center fw-bold small py-1 border rounded" data-col="fs-${s}" style="min-height: 30px;"></div></td>`).join('')}
                    ${activeHsSizes.map(s => `<td><div class="col-total text-center fw-bold small py-1 border rounded" data-col="hs-${s}" style="min-height: 30px;"></div></td>`).join('')}
                    <td><div id="article-qty-matrix-grand-total" class="grand-total text-center fw-bold py-1 border rounded small" style="min-height: 30px;"></div></td>
                </tr>`;
            $tfoot.append(footHtml);

            calculateMatrixTotals(true);
        }

        function syncMasterFromMatrix() {
            if (isCanvasMode() || isSyncing) return;
            isSyncing = true;
            try {
                const colSums = { fs: {}, hs: {} };
                $('#article-qty-matrix-body tr.cat1-row').each(function() {
                    $(this).find('.qty-input').each(function() {
                        const col = $(this).data('col') || '';
                        const val = parseFloat($(this).val()) || 0;
                        if (col.startsWith('fs-')) {
                            const sz = col.slice(3);
                            colSums.fs[sz] = (colSums.fs[sz] || 0) + val;
                        } else if (col.startsWith('hs-')) {
                            const sz = col.slice(3);
                            colSums.hs[sz] = (colSums.hs[sz] || 0) + val;
                        }
                    });
                });

                currentSizes.forEach((size, idx) => {
                    ['fs', 'hs'].forEach(type => {
                        const total = colSums[type][size] || 0;
                        const $inputs = $(`.qty-direct-input[data-type="${type}"][data-size="${size}"]`);
                        if ($inputs.length === 1) {
                            $inputs.val(total > 0 ? total : '');
                        } else if ($inputs.length > 1) {
                            $inputs.first().val(total > 0 ? total : '');
                            $inputs.slice(1).val('');
                        }
                    });
                    const totalFs = colSums.fs[size] || 0;
                    const totalHs = colSums.hs[size] || 0;
                    $(`#hidden-matrix-items-container input[name="matrix_items[${idx}][qty_fs]"]`).val(totalFs > 0 ? totalFs : '');
                    $(`#hidden-matrix-items-container input[name="matrix_items[${idx}][qty_hs]"]`).val(totalHs > 0 ? totalHs : '');
                });
                updateSleeveJson();
            } finally {
                isSyncing = false;
            }
        }

        $(document).on('input', '.qty-input', function() {
            if (isSyncing) return;
            const $el = $(this);
            const $row = $el.closest('tr');
            if ($row.closest('table').is('#article-qty-matrix')) {
                window._isMatrixManuallyEdited = true;
                calculateMatrixTotals();
                syncMasterFromMatrix();
            }
        });

        $(document).on('change select2:select', '.canvas-material-select', function() {
            const selectedMatName = $(this).val();
            const $row = $(this).closest('tr');
            const changedSize = $(this).data('size');
            const $fgInput = $row.find('.fg-art-input');
            if ($fgInput.length && selectedMatName) {
                $fgInput.val(selectedMatName);
            }

            const index = $(this).data('index');
            if (index !== undefined && selectedMatName) {
                $(`#canvas_main_material_${index}`).val(selectedMatName);
                $(`#canvas_main_fg_${index}`).val(selectedMatName);
            }

            if (selectedMatName && changedSize && typeof canvasRawMaterials !== 'undefined') {
                const newPrefix = selectedMatName.replace(new RegExp(`(^|\\s|-|_)${changedSize}(\\s|SIZE|$|-)`, 'i'), '').replace(/\s*(SIZE)?$/i, '').trim().toUpperCase();
                if (newPrefix && newPrefix.length > 2) {
                    $('.canvas-material-select').each(function() {
                        const otherSize = $(this).data('size');
                        if (otherSize && String(otherSize) !== String(changedSize)) {
                            const otherVal = $(this).val();
                            const matchingRm = canvasRawMaterials.find(rm => {
                                const nm = (rm.name || '').toUpperCase();
                                return (nm.includes(newPrefix) || newPrefix.split(' ').every(w => w.length > 2 ? nm.includes(w) : true)) && new RegExp(`(^|\\s|-|_)${otherSize}(\\s|SIZE|$|-)`, 'i').test(nm);
                            });
                            if (matchingRm && otherVal !== matchingRm.name) {
                                $(this).val(matchingRm.name).trigger('change.select2');
                                const $otherRow = $(this).closest('tr');
                                $otherRow.find('.fg-art-input').val(matchingRm.name);
                            }
                        }
                    });
                }
            }
        });

        function calculateMatrixTotals(force = false) {
            if (isSyncing && !force) return;
            let wasSyncing = isSyncing;
            isSyncing = true;

            try {
                let isCanvas = isCanvasMode();

                if (isCanvas) {
                    let grandTotal = 0;
                    $('#article-qty-matrix-body tr.canvas-portrait-row').each(function() {
                        const $row = $(this);
                        const val = parseFloat($row.find('.qty-input').val()) || 0;
                        grandTotal += val;
                    });

                    $('#article-qty-matrix-grand-total').text(grandTotal > 0 ? (grandTotal % 1 === 0 ? grandTotal : grandTotal.toFixed(2)) : '0');
                    $('#total_qty_fs').val(grandTotal > 0 ? Math.round(grandTotal) : '');
                    $('#total_qty_hs').val('');
                    $('.total-summary-fs').text(grandTotal > 0 ? Math.round(grandTotal) : '0');
                    $('.total-summary-hs').text('0');

                    $('.requirement-display').each(function() {
                        const art = $(this).data('art');
                        let lmRequired = 0;
                        const $lmTable = $(`.lay-mark-table[data-art="${art}"]`);
                        if ($lmTable.length) {
                            $lmTable.find('tbody tr.lay-mark-row').each(function() {
                                const mkMeter = parseFloat($(this).find('input[name$="[meter]"]').val()) || 0;
                                const mkLay = parseFloat($(this).find('input[name$="[no_of_lay]"]').val()) || 0;
                                lmRequired += (mkMeter * mkLay);
                            });
                        }
                        $(this).find('.req-val').text(lmRequired > 0 ? lmRequired.toFixed(2) : '-');
                    });

                    return;
                }

                const cat1ColSums = {};
                $('#article-qty-matrix-body tr.cat1-row').each(function() {
                    const $row = $(this);
                    let rowTotal = 0;
                    let rowFS = 0;
                    let rowHS = 0;
                    const index = $row.index();

                    $row.find('.qty-input').each(function() {
                        const col = $(this).data('col');
                        const val = parseFloat($(this).val()) || 0;
                        const rowCatId = $row.data('category');
                        const rowIsDhoti = ($row.data('is-dhoti') == 1);

                        if ((rowCatId == 1 && !rowIsDhoti) || isCanvas) {
                            cat1ColSums[col] = (cat1ColSums[col] || 0) + val;
                        }

                        if (col.startsWith('fs')) rowFS += val;
                        else if (col.startsWith('hs')) rowHS += val;
                        rowTotal += val;
                    });
                    $row.find('.row-total').val(rowTotal > 0 ? (rowTotal % 1 === 0 ? rowTotal : rowTotal.toFixed(2)) : '-');

                    $(`input[name="fabrics[${index}][fs_qty]"]`).val(rowFS > 0 ? rowFS : '');
                    $(`input[name="fabrics[${index}][hs_qty]"]`).val(rowHS > 0 ? rowHS : '');
                });

                $('#article-qty-matrix-body tr.cat2-row-auto').each(function() {
                    const $row = $(this);
                    const art = $row.data('art');
                    let rowTotal = 0;

                    $row.find('.qty-input').each(function() {
                        const col = $(this).data('col') || '';
                        const type = col.startsWith('fs') ? 'fs' : 'hs';
                        const size = col.replace(`${type}-`, '');

                        const fabricQty = cat1ColSums[col] || 0;
                        const cons = getConsumptionValue(art, type, size);
                        const calculatedVal = fabricQty * cons;

                        $(this).val(calculatedVal > 0 ? (calculatedVal % 1 === 0 ? calculatedVal : calculatedVal.toFixed(2)) : '');
                        rowTotal += calculatedVal;
                    });
                    $row.find('.row-total').val(rowTotal > 0 ? (rowTotal % 1 === 0 ? rowTotal : rowTotal.toFixed(2)) : '-');
                });

                if (currentArtData && currentArtData.length > 0) {
                    renderItemDetailsTable(currentArtData);
                }

                let globalFS = 0;
                let globalHS = 0;
                $('#article-qty-matrix-body tr.cat1-row').each(function() {
                    $(this).find('.qty-input').each(function() {
                        const col = $(this).data('col') || '';
                        const val = parseFloat($(this).val()) || 0;
                        if (col.startsWith('fs')) globalFS += val;
                        else if (col.startsWith('hs')) globalHS += val;
                    });
                });
                $('#total_qty_fs').val(globalFS);
                $('#total_qty_hs').val(globalHS);

                const $table = $('#article-qty-matrix');
                let totalFS = 0;
                let totalHS = 0;
                let grandTotal = 0;

                $table.find('.col-total').each(function() {
                    const col = $(this).data('col');
                    let sum = 0;
                    sum = cat1ColSums[col] || 0;

                    $(this).text(sum > 0 ? (sum % 1 === 0 ? sum : sum.toFixed(2)) : '0'); 

                    if (col.startsWith('fs')) totalFS += sum;
                    else if (col.startsWith('hs')) totalHS += sum;
                    grandTotal += sum;
                });

                $('#article-qty-matrix-grand-total').text(grandTotal > 0 ? (grandTotal % 1 === 0 ? grandTotal : grandTotal.toFixed(2)) : '0');

                $('#total_qty_fs').val(totalFS > 0 ? Math.round(totalFS) : '');
                $('#total_qty_hs').val(totalHS > 0 ? Math.round(totalHS) : '');
                $('.total-summary-fs').text(totalFS > 0 ? Math.round(totalFS) : '0');
                $('.total-summary-hs').text(totalHS > 0 ? Math.round(totalHS) : '0');

                // Sync top summary table (.qty-direct-input) and hidden matrix items with column sums
                if (!isEditMode && !window._isEditingMasterQty) {
                    for (const col in cat1ColSums) {
                        const parts = col.split('-');
                        if (parts.length >= 2) {
                            const type = parts[0];
                            const size = parts[1];
                            const sumVal = cat1ColSums[col] || 0;
                            const $master = $(`.qty-direct-input[data-type="${type}"][data-size="${size}"]`);
                            if ($master.length) {
                                $master.val(sumVal > 0 ? (sumVal % 1 === 0 ? sumVal : sumVal.toFixed(2)) : '');
                            }
                        }
                    }

                    $('#hidden-matrix-items-container').remove();
                    if (currentSizes && currentSizes.length > 0) {
                        let hiddenInputsHtml = `<div id="hidden-matrix-items-container" style="display:none;">`;
                        currentSizes.forEach((size, idx) => {
                            let totalFs = cat1ColSums[`fs-${size}`] || 0;
                            let totalHs = cat1ColSums[`hs-${size}`] || 0;
                            let ratioVal = currentRatios[idx] || '';
                            hiddenInputsHtml += `<input type="hidden" name="matrix_items[${idx}][size]" value="${size}">`;
                            hiddenInputsHtml += `<input type="hidden" name="matrix_items[${idx}][qty_fs]" value="${totalFs > 0 ? totalFs : ''}">`;
                            hiddenInputsHtml += `<input type="hidden" name="matrix_items[${idx}][qty_hs]" value="${totalHs > 0 ? totalHs : ''}">`;
                            hiddenInputsHtml += `<input type="hidden" name="matrix_items[${idx}][ratio]" value="${ratioVal}">`;
                        });
                        hiddenInputsHtml += `</div>`;
                        $('#cutting-size-table').after(hiddenInputsHtml);
                    }
                }

                $('.requirement-display').each(function() {
                    const art = $(this).data('art');
                    const artInfo = currentArtData ? currentArtData.find(d => String(d.art_no).trim() == String(art).trim()) : null;
                    const catId = artInfo ? (artInfo.store_category_id || 0) : 0;

                    let lmRequired = 0;
                    const $lmTable = $(`.lay-mark-table[data-art="${art}"]`);
                    if ($lmTable.length) {
                        $lmTable.find('tbody tr.lay-mark-row').each(function() {
                            const mkMeter = parseFloat($(this).find('input[name$="[meter]"]').val()) || 0;
                            const mkLay = parseFloat($(this).find('input[name$="[no_of_lay]"]').val()) || 0;
                            lmRequired += (mkMeter * mkLay);
                        });
                    }
                    let requirementText = '-';
                    if (catId == 1 || isCanvasMode()) { 
                        requirementText = lmRequired > 0 ? lmRequired.toFixed(2) : '-';
                    } else {
                        const fsCons = parseFloat($(`.pcs-cons-input[data-art="${art}"][name*="[fs_cons]"]`).val()) || 0;
                        const hsCons = parseFloat($(`.pcs-cons-input[data-art="${art}"][name*="[hs_cons]"]`).val()) || 0;
                        const tFS = parseFloat($('#total_qty_fs').val()) || 0;
                        const tHS = parseFloat($('#total_qty_hs').val()) || 0;
                        const accReq = (tFS * fsCons) + (tHS * hsCons);
                        requirementText = accReq > 0 ? accReq.toFixed(2) : '-';
                    }

                    $(this).find('.req-val').text(requirementText);
                });

            } finally {
                if (!wasSyncing) isSyncing = false;
            }
        }

        function getArtNumbers() {
            const artNos = [];
            $('#fabric-details-body input[name*="[art_no]"]').each(function() {
                const val = $(this).val();
                if (val && !artNos.includes(val)) {
                    artNos.push(val);
                }
            });
            return artNos;
        }

        if ($('#article-qty-matrix-body tr').length > 0) {
            calculateMatrixTotals();
        }

        if (currentArtNumbers && currentArtNumbers.length > 0) {
            $('#fabric-details-card').removeClass('d-none');
            renderFabricDetails();
            if (typeof renderItemDetailsTable === "function") {
                renderItemDetailsTable(currentArtData);
            }
        }

        renderSleeveInstanceList();
        renderCuttingSizeTable(currentSizes, currentRatios);
        syncMatrixWithMasterTable(!(isEditMode && existingMatrix && existingMatrix.length > 0));
        updateQuantityRowVisibility();

        if (sleeveInstances && sleeveInstances.length > 0) {
            $('#article-matrix-card').removeClass('d-none');
        }

        $('#processGroupTable tbody tr').on('click', function() {
            $(this).find('input[type="radio"]').prop('checked', true);
        });

        $('#confirmProcessGroup').click(function() {
            const selected = $('input[name="process_option"]:checked');
            if (selected.length) {
                currentProcessGroupId = selected.val();
                currentProcessGroup = selected.data('name');
                $('#process_group_display').val(currentProcessGroup);
                $('#process_group_id').val(currentProcessGroupId);
                renderCuttingSizeTable(currentSizes, currentRatios);
                updateQuantityRowVisibility();
                syncMatrixWithMasterTable(false);
                $('.qty-input').first().trigger('input'); 
                bootstrap.Modal.getInstance(document.getElementById('processGroupModal')).hide();
            }
        });

        $('#add-fs-instance').on('click', function() { addSleeveInstance('fs'); });
        $('#add-hs-instance').on('click', function() { addSleeveInstance('hs'); });

        $(document).on('change', '.size-checkbox', function() {
            let isCanvas = isCanvasMode();

            if (isCanvas && sleeveInstances.length === 0) {
                sleeveInstances.push({ id: 1, type: 'fs' });
                updateSleeveJson();
            }

            if (!isCanvas && sleeveInstances.length === 0) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Sleeve Configuration Required',
                    text: 'Please add a sleeve configuration (F/S or H/S) first.',
                    confirmButtonColor: '#6200ee'
                });
                $(this).prop('checked', false);
                $(this).closest('label').removeClass('active');
                return;
            }

            const size = $(this).val();
            const checked = $(this).is(':checked');
            
            $(this).closest('label').toggleClass('active', checked);

            if (checked) {
                if (!currentSizes.includes(size)) {
                    currentSizes.push(size);
                }
            } else {
                currentSizes = currentSizes.filter(s => s !== size);
            }

            currentSizes.sort((a, b) => {
                const numA = parseFloat(a);
                const numB = parseFloat(b);
                if (!isNaN(numA) && !isNaN(numB)) return numA - numB;
                return String(a).localeCompare(String(b));
            });

            renderCuttingSizeTable(currentSizes, currentRatios);
            syncMatrixWithMasterTable(true);
        });

        function addSleeveInstance(type) {
            captureSleeveValues();
            const id = Date.now() + Math.random();

            sleeveValues[id] = {};
            currentSizes.forEach(size => {
                sleeveValues[id][size] = '';
            });

            sleeveInstances.push({ id, type });
            updateSleeveJson();
            renderSleeveInstanceList();
            renderCuttingSizeTable(currentSizes, currentRatios);
            syncMatrixWithMasterTable(true);
            updateQuantityRowVisibility();
        }

        function updateSleeveJson() {
            captureSleeveValues();
            const payload = {
                instances: sleeveInstances,
                values: sleeveValues
            };
            $('#sleeve_instances_json').val(JSON.stringify(payload));
        }

        $(document).on('click', '.remove-sleeve-instance', function() {
            captureSleeveValues();
            const id = $(this).data('instance-id');
            sleeveInstances = sleeveInstances.filter(i => i.id != id);
            if (sleeveValues[id]) delete sleeveValues[id];
            const seenTypes = new Set();
            sleeveInstances.forEach(inst => {
                if (!seenTypes.has(inst.type)) {
                    seenTypes.add(inst.type);
                    if (inst.is_empty) {
                        inst.is_empty = false;
                        inst.empty_sizes = [];
                    }
                }
            });
            updateSleeveJson();
            renderSleeveInstanceList();
            renderCuttingSizeTable(currentSizes, currentRatios);
            syncMatrixWithMasterTable(true);
            updateQuantityRowVisibility();
        });
        
         $(document).on('change', '.sleeve-empty-toggle', function() {
            captureSleeveValues();
            const instanceId = $(this).data('instance');
            const isChecked = $(this).is(':checked');
            const inst = sleeveInstances.find(i => i.id == instanceId);
            if (inst) {
                inst.is_empty = isChecked;
                if (isChecked) {
                    if (!Array.isArray(inst.empty_sizes)) inst.empty_sizes = [];
                    if (sleeveValues[instanceId]) {
                        Object.keys(sleeveValues[instanceId]).forEach(k => {
                            sleeveValues[instanceId][k] = '';
                        });
                    }
                } else {
                    inst.empty_sizes = [];
                }
            }
            updateSleeveJson();
            renderCuttingSizeTable(currentSizes, currentRatios);
            syncMatrixWithMasterTable(true);
        });

        function isSizeMarkedEmpty(type, size) {
            return sleeveInstances.some(inst =>
                inst.type === type &&
                !!inst.is_empty &&
                Array.isArray(inst.empty_sizes) &&
                inst.empty_sizes.map(String).includes(String(size))
            );
        }

        $(document).on('change', '.empty-size-checkbox', function() {
            updateSleeveJson();
            syncMatrixWithMasterTable(true);
        });

        function updateLayMarkSleeveOptions() {
            let wasSyncing = isSyncing;
            isSyncing = true;
            try {
                let hasFS = sleeveInstances.some(i => i.type === 'fs');
                let hasHS = sleeveInstances.some(i => i.type === 'hs');
                
                // If neither is present, fallback to F/S as default
                if (!hasFS && !hasHS) {
                    hasFS = true;
                }

                $('.sleeve-input').each(function() {
                    let currentVal = $(this).val();
                    $(this).empty();
                    if(hasFS) $(this).append('<option value="F/S">F/S</option>');
                    if(hasHS) $(this).append('<option value="H/S">H/S</option>');
                    
                    if(currentVal && $(this).find(`option[value="${currentVal}"]`).length) {
                        $(this).val(currentVal);
                    } else {
                        $(this).trigger('change');
                    }
                });
            } finally {
                isSyncing = wasSyncing;
            }
        }

        function renderSleeveInstanceList() {
            let isCanvas = isCanvasMode();

            if (isCanvas && sleeveInstances.length === 0) {
                sleeveInstances.push({ id: 1, type: 'fs' });
                updateSleeveJson();
            }

            updateLayMarkSleeveOptions();
            const $list = $('#sleeve-instance-list');
            const $msg = $('#no-sleeve-msg');
            $list.empty();

            if (sleeveInstances.length === 0 && !isCanvas) {
                $msg.show();
                $('#cutting-size-table-wrapper').hide();
                $('#trigger-sync-wrapper').hide();
                $('#article-matrix-card').addClass('d-none');
                return;
            }

            $msg.hide();
            $('#cutting-size-table-wrapper').show();
            $('#trigger-sync-wrapper').show();
            $('#article-matrix-card').removeClass('d-none');

            sleeveInstances.forEach((inst, idx) => {
                const label = inst.type === 'fs' ? 'F/S row' : 'H/S row';
                const colorClass = inst.type === 'fs' ? 'bg-primary' : 'bg-info';
                const badge = $(`
                    <span class="badge ${colorClass} d-inline-flex align-items-center gap-1 px-2 py-1 fs-6">
                        ${label} ${idx + 1}
                        <i class="ri ri-close-line ms-1 cursor-pointer remove-sleeve-instance" data-instance-id="${inst.id}" title="Remove"></i>
                    </span>
                `);
                $list.append(badge);
            });
        }

        renderCuttingSizeTable(currentSizes, currentRatios);
        function renderArtImagesHtml(art) {
            let html = '<div class="d-flex flex-wrap gap-2 mb-2">';
            let hasImage = false;
            const trimmedArt = String(art || '').trim();

            if (existingImages.length > 0) {
                existingImages.forEach(img => {
                    if (String(img.art_no || '').trim() === trimmedArt) {
                        hasImage = true;
                        html += `
                            <div class="position-relative" style="width: 80px; height: 80px;">
                                <img src="{{ url('/') }}/${img.image}" class="img-thumbnail" style="width: 100%; height: 100%; object-fit: cover;">
                                <button type="button" class="btn btn-danger btn-sm position-absolute top-0 end-0" style="padding: 2px 6px; font-size: 10px;" onclick="deleteImage(${img.id})">
                                    <i class="ri ri-close-line"></i>
                                </button>
                            </div>`;
                    }
                });
            }

            let grnImageUrl = null;
            let grnImageName = null;
            if (currentArtData && currentArtData.length > 0) {
                const artInfo = currentArtData.find(d => String(d.art_no || '').trim() === trimmedArt);
                if (artInfo && artInfo.grn_image_url) {
                    grnImageUrl = artInfo.grn_image_url;
                }
                if (artInfo && artInfo.grn_image) {
                    grnImageName = artInfo.grn_image;
                }
            }

            if (!grnImageUrl && grnImageMap[trimmedArt] && grnImageMap[trimmedArt].url) {
                grnImageUrl = grnImageMap[trimmedArt].url;
            }

            if (!grnImageName && grnImageMap[trimmedArt] && grnImageMap[trimmedArt].image) {
                grnImageName = grnImageMap[trimmedArt].image;
            }

            if (grnImageUrl) {
                hasImage = true;
                html += `
                    <div class="d-flex flex-column align-items-center justify-content-center mx-auto" style="width: 80px;">
                        <img src="${grnImageUrl}" class="img-thumbnail" style="width: 80px; height: 80px; object-fit: cover;">
                        <small class="d-block text-muted mt-1">GRN Image</small>
                    </div>`;
            }

            html += '</div>';
            return hasImage ? html : '';
        }

        function renderFabricDetails() {
            const $tbody = $('#fabric-details-body');
            const $thead = $('#fabric-details-head');

            const captured = { mtr: {}, width: {}, in_out: {}, n_patti: {}, consumptions: {}, layMarks: {} };
            $tbody.find('.mtr-input').each(function() {
                const art = $(this).data('art');
                if (art) captured.mtr[art] = $(this).val();
            });
            $tbody.find('.width-input').each(function() {
                const art = $(this).data('art');
                if (art) captured.width[art] = $(this).val();
            });
            $tbody.find('.in-out-input').each(function() {
                const art = $(this).data('art');
                if (art) captured.in_out[art] = $(this).val();
            });
            $tbody.find('.n-patti-input').each(function() {
                const art = $(this).data('art');
                if (art) captured.n_patti[art] = $(this).val();
            });

            $tbody.find('.size-cons-input').each(function() {
                const art = $(this).data('art');
                const size = String($(this).data('size'));
                const type = $(this).data('type'); 
                if (art && size) {
                    if (!captured.consumptions[art]) captured.consumptions[art] = {};
                    if (!captured.consumptions[art][size]) captured.consumptions[art][size] = {};
                    captured.consumptions[art][size][type] = $(this).val();
                }
            });

            $tbody.find('.lay-mark-table').each(function() {
                const art = $(this).data('art');
                if (art) {
                    const marks = [];
                    $(this).find('tbody tr.lay-mark-row').each(function() {
                        marks.push({
                            sizes: $(this).find('.select2-size-multi').val() || [],
                            sleeve_type: $(this).find('[name*="[sleeve]"]').val() || 'F/S',
                            lay_mark_meter: $(this).find('input[name*="[meter]"]').val(),
                            no_of_lay: $(this).find('input[name*="[no_of_lay]"]').val()
                        });
                    });
                    if (marks.length > 0) captured.layMarks[art] = marks;
                }
            });

            $thead.empty();
            $tbody.empty();

            if (!currentArtNumbers.length) return;
            let headHtml = '<tr>';
            let artRow = '<tr>';
            let widthRow = '<tr>';
            let mtrRow = '<tr>';
            let inOutRow = '<tr class="in-out-row">';
            let nPattiRow = '<tr class="n-patti-row">';
            let sleeveQtyRow = '<tr>';

            let isCanvas = isCanvasMode();

            currentArtNumbers.forEach((art, originalIndex) => {
                let currentArtIndex = (currentArtData && currentArtData.length > 0) 
                    ? currentArtData.findIndex(d => String(d.art_no || '').trim() === String(art || '').trim()) 
                    : -1;
                let index = currentArtIndex !== -1 ? currentArtIndex : originalIndex;
                let uom = '';
                let catId = 0;
                let artName = '';
                let actualArt = art;

                let sizes = [];
                if (typeof globalActiveSizes !== 'undefined' && ((globalActiveSizes.fs && globalActiveSizes.fs.length) || (globalActiveSizes.hs && globalActiveSizes.hs.length))) {
                    sizes = [...new Set([...(globalActiveSizes.fs || []), ...(globalActiveSizes.hs || [])])].sort((a,b) => parseFloat(a)-parseFloat(b) || String(a).localeCompare(String(b)));
                } else if (typeof currentSizes !== 'undefined') {
                    sizes = currentSizes;
                }
                if (sizes.length === 0 && typeof currentSizes !== 'undefined' && currentSizes.length > 0) {
                    sizes = currentSizes;
                }
                if (currentArtData && currentArtData.length > 0) {
                    const d = currentArtData.find(d => d.art_no == art);
                    if (d) {
                        uom = d.uom_code || '';
                        catId = d.store_category_id || 0;
                        artName = d.art_name || '';
                        if (d.actual_art_no) actualArt = d.actual_art_no;
                    }
                }

                const matchedFabricArt = (currentArtData && currentArtData.length > 0)
                    ? currentArtData.find(d => d.art_no == art)
                    : null;
                const isDhoti = !!(matchedFabricArt && (matchedFabricArt.is_dhoti || matchedFabricArt.store_category_id == 7));
                const isAllowed = isCanvas ? true : (catId == 1 && !isDhoti);
                const currentArtInfo = currentArtData.find(d => String(d.art_no || '').replace(/\s+/g, '') === String(art || '').replace(/\s+/g, ''));
                const grnImageKey = Object.keys(grnImageMap).find(k => String(k).replace(/\s+/g, '') === String(art || '').replace(/\s+/g, ''));
                const grnImageName = currentArtInfo?.grn_image || (grnImageKey ? grnImageMap[grnImageKey].image : '');
                if (!isAllowed) {
                    let extraHtml = `
                        <input type="hidden" name="fabrics[${index}][store_category_id]" value="${catId}">
                        <input type="hidden" name="fabrics[${index}][art_no]" value="${art}">
                        <input type="hidden" name="fabrics[${index}][stock_entry_id]" value="${currentArtInfo?.stock_entry_id || ''}">
                        <input type="hidden" class="mtr-input" data-art="${art}" value="${captured.mtr[art] || ''}">
                        <input type="hidden" name="fabrics[${index}][total_qty]" class="total-qty-hidden" data-art="${art}" value="">
                        <input type="hidden" name="fabrics[${index}][grn_image]" value="${grnImageName || ''}">
                    `;
                    $tbody.append(`<tr style="display:none;"><td>${extraHtml}</td></tr>`);
                    return; 
                }

                // let existingImagesHtml = '';
                // if (isEditMode && existingImages.length > 0) {
                //     existingImagesHtml = '<div class="d-flex flex-wrap gap-2 mb-2">';
                //     existingImages.forEach(img => {
                //         if (img.art_no == art) {
                //             existingImagesHtml += `
                //                 <div class="position-relative" style="width: 80px; height: 80px;">
                //                     <img src="{{ url('/') }}/${img.image}" class="img-thumbnail" style="width: 100%; height: 100%; object-fit: cover;">
                //                     <button type="button" class="btn btn-danger btn-sm position-absolute top-0 end-0" style="padding: 2px 6px; font-size: 10px;" onclick="deleteImage(${img.id})">
                //                         <i class="ri ri-close-line"></i>
                //                     </button>
                //                 </div>`;
                //         }
                //     });
                //     existingImagesHtml += '</div>';
                // }
                const existingImagesHtml = renderArtImagesHtml(art);
                const artKey = String(art || '').trim();
                const actualArtKey = String(actualArt || '').trim();

                headHtml += `<th colspan="2" class="bg-light fabric-col-cell fabric-head-col" data-art="${artKey}" data-actual-art="${actualArtKey}">
                                <div class="p-2">
                                    <label class="small text-primary fw-bold">Image</label>
                                    ${existingImagesHtml}
                                    <input type="file" class="form-control form-control-sm" name="fabric_images[${index}][]" multiple accept="image/*">
                                    <input type="hidden" name="fabrics[${index}][store_category_id]" value="${catId}">
                                    <input type="hidden" name="fabrics[${index}][fs_qty]" value="">
                                    <input type="hidden" name="fabrics[${index}][hs_qty]" value="">
                                    <input type="hidden" name="fabrics[${index}][total_qty]" class="total-qty-hidden" data-art="${art}" value="">
                                    <input type="hidden" name="fabrics[${index}][used_qty]" class="used-qty-hidden" data-art="${art}" value="">
                                    <input type="hidden" name="fabrics[${index}][remaining_qty]" class="remaining-qty-hidden" data-art="${art}" value="">
                                    <input type="hidden" name="fabrics[${index}][grn_image]" value="${grnImageName || ''}">
                                </div>
                            </th>`;
                            artRow += `<td class="fw-bold fabric-col-cell" data-art="${artKey}" data-actual-art="${actualArtKey}">ART NO</td><td class="fabric-col-cell" data-art="${artKey}" data-actual-art="${actualArtKey}">
                                <input type="hidden" name="fabrics[${index}][art_no]" value="${art}">
                                <input type="hidden" name="fabrics[${index}][stock_entry_id]" value="${currentArtInfo?.stock_entry_id || ''}">
                                <input type="text" class="form-control form-control-sm text-center art-no-input" value="${actualArt}" readonly>
                            </td>`;

                let oldF = null;
                if (oldFabrics && Object.keys(oldFabrics).length > 0) {
                    oldF = Object.values(oldFabrics).find(f => String(f.art_no).replace(/\s+/g, '').split('|')[0] == String(art).replace(/\s+/g, '').split('|')[0]);
                }

                let m = null;
                if (existingMatrix && existingMatrix.length > 0) {
                    m = existingMatrix.find(m => String(m.art_no).replace(/\s+/g, '').split('|')[0] == String(art).replace(/\s+/g, '').split('|')[0]);
                }

                let d = null;
                if (currentArtData && currentArtData.length > 0) {
                    d = currentArtData.find(d => String(d.art_no).replace(/\s+/g, '') == String(art).replace(/\s+/g, ''));
                }

                let vWidth = captured.width[art] || (oldF ? oldF.width : '') || (m ? m.width : '') || (d ? d.width : '') || $('#width').val() || '';
                let vMtr = captured.mtr[art] || (oldF ? (oldF.used_qty !== undefined ? oldF.used_qty : oldF.mtr) : '') || (m ? (m.used_qty !== undefined && m.used_qty !== null ? m.used_qty : m.mtr) : '') || '';
                let vInOut = captured.in_out[art] || (oldF ? oldF.in_out : '') || (m ? m.in_out : '') || 'NO';
                let vNPatti = captured.n_patti[art] || (oldF ? oldF.n_patti : '') || (m ? m.n_patti : '') || 'WHITE';

                if (vMtr !== '' && vMtr !== undefined && vMtr !== null) {
                } else if (d) {
                        let totalQty;
                        if (isEditMode && d.saved_stock_total_qty) {
                            totalQty = parseFloat(d.saved_stock_total_qty);
                        } else {
                            totalQty = parseFloat(d.total_available) || 0;
                        }
                        let fallbackMtr = '';
                        if (isEditMode && d.saved_mtr !== null && d.saved_mtr !== undefined) {
                            fallbackMtr = parseFloat(d.saved_mtr).toFixed(2);
                        }
                        if (!fallbackMtr) {
                            fallbackMtr = totalQty.toFixed(2);
                        }
                        vMtr = (d.already_issued !== undefined && d.already_issued !== null && parseFloat(d.already_issued) > 0) 
                            ? d.already_issued 
                            : fallbackMtr;
                }

                const isTaskReadOnly = isFgConverted ? 'readonly' : '';
                let widthOptions = '<option value="">Select</option>';
                @foreach($fabricSizes as $fs)
                    widthOptions += `<option value="{{ $fs->id }}" ${vWidth == '{{ $fs->id }}' ? 'selected' : ''}>{{ $fs->width }}</option>`;
                @endforeach
                widthRow += `<td class="fw-bold fabric-col-cell" data-art="${artKey}" data-actual-art="${actualArtKey}">WIDTH</td><td class="fabric-col-cell" data-art="${artKey}" data-actual-art="${actualArtKey}"><select name="fabrics[${index}][width]" class="form-select form-select-sm width-input text-center" data-art="${art}" ${isTaskReadOnly}>${widthOptions}</select></td>`;

                /*if (sizes.length > 0) {
                    setTimeout(() => renderConsumptionTable(art, globalActiveSizes, []), 100);
                } */

                mtrRow += `<td class="fw-bold fabric-col-cell" data-art="${artKey}" data-actual-art="${actualArtKey}">ISSUED METERS</td>
                    <td class="fabric-col-cell" data-art="${artKey}" data-actual-art="${actualArtKey}">
                        <div class="input-group input-group-sm">
                            <input type="text" name="fabrics[${index}][mtr]" class="form-control form-control-sm text-center mtr-input" data-art="${art}" value="${vMtr}" readonly>
                            <button type="button" class="btn btn-outline-primary sync-mtr-btn" data-art="${art}" title="Sync from Matrix"><i class="ri ri-refresh-line"></i></button>
                        </div>
                        <div class="mt-1 small text-muted requirement-display" data-art="${art}" style="font-size: 10px;">
                            Matrix Need: <span class="req-val">-</span> MTR
                        </div>
                        ${validationErrors[`fabrics.${index}.mtr`] ? `<div class="text-danger small mt-1" style="font-size: 11px;">${validationErrors[`fabrics.${index}.mtr`][0]}</div>` : ''}
                    </td>`;
                let inOutOptions = `
                    <option value="NO" ${String(vInOut).toUpperCase() === 'NO' ? 'selected' : ''}>NO</option>
                    <option value="YES" ${String(vInOut).toUpperCase() === 'YES' ? 'selected' : ''}>YES</option>
                    <option value="IN" ${String(vInOut).toUpperCase() === 'IN' ? 'selected' : ''}>IN</option>
                    <option value="OUT" ${String(vInOut).toUpperCase() === 'OUT' ? 'selected' : ''}>OUT</option>
                `;
                inOutRow += `<td class="fw-bold fabric-col-cell" data-art="${artKey}" data-actual-art="${actualArtKey}">IN/OUT</td><td class="fabric-col-cell" data-art="${artKey}" data-actual-art="${actualArtKey}"><select name="fabrics[${index}][in_out]" class="form-select form-select-sm text-center in-out-input" data-art="${art}" ${isFgConverted ? 'disabled' : ''}>${inOutOptions}</select></td>`;
                nPattiRow += `<td class="fw-bold fabric-col-cell" data-art="${artKey}" data-actual-art="${actualArtKey}">N.PATTI</td><td class="fabric-col-cell" data-art="${artKey}" data-actual-art="${actualArtKey}"><input type="text" name="fabrics[${index}][n_patti]" class="form-control form-control-sm text-center n-patti-input" data-art="${art}" value="${vNPatti}" ${isTaskReadOnly}></td>`;



                let sizeTableHtml = '';
                if (sizes.length > 0) {
                    if (catId == 1 || isCanvas) {
                        sizeTableHtml = `<table class="table table-bordered table-sm mb-0 mt-1 lay-mark-table" id="lay-mark-table-art-${index}" data-art="${art}" style="font-size: 11px;">
                            <thead class="bg-light">
                                <tr class="text-center">
                                    <th style="width: 8%;">MARK</th>
                                    <th style="width: 32%;">SIZE</th>
                                    ${isCanvas ? '' : '<th style="width: 15%;">SLEEVE</th>'}
                                    <th style="width: 20%;">LAY MARK METER</th>
                                    <th style="width: 15%;">No.of Lay</th>
                                    <th style="width: 10%;"><i class="ri ri-settings-4-line"></i></th>
                                </tr>
                            </thead>
                            <tbody>`;
                        let savedLayMarks = captured.layMarks[art] || [];

                        if (savedLayMarks.length === 0 && oldF && oldF.lay_marks) {
                            const rawOld = oldF.lay_marks;
                            const oldEntries = Array.isArray(rawOld) ? rawOld : Object.values(rawOld);
                            savedLayMarks = oldEntries.map(e => ({
                                sizes: e.sizes || [],
                                sleeve_type: e.sleeve || e.sleeve_type || 'F/S',
                                lay_mark_meter: e.meter || e.lay_mark_meter || null,
                                no_of_lay: e.no_of_lay || null
                            }));
                        } else if (isEditMode && existingMatrix.length > 0) {
                            const m = existingMatrix.find(m => String(m.art_no).replace(/\s+/g, '').split('|')[0] == String(art).replace(/\s+/g, '').split('|')[0]);
                            if (m && m.lay_marks && m.lay_marks.length > 0) {
                                savedLayMarks = m.lay_marks;
                            } else if (m && m.consumptions && m.consumptions.length > 0) {
                                const fsRows = m.consumptions.filter(c => parseFloat(c.fs_cons) > 0);
                                const hsRows = m.consumptions.filter(c => parseFloat(c.hs_cons) > 0);

                                if (fsRows.length > 0) {
                                    savedLayMarks.push({
                                        sizes: fsRows.map(c => String(c.size)),
                                        sleeve_type: 'F/S',
                                        lay_mark_meter: null,
                                        no_of_lay: null
                                    });
                                }
                                if (hsRows.length > 0) {
                                    savedLayMarks.push({
                                        sizes: hsRows.map(c => String(c.size)),
                                        sleeve_type: 'H/S',
                                        lay_mark_meter: null,
                                        no_of_lay: null
                                    });
                                }
                            }
                        }

                        if (savedLayMarks.length === 0 && index > 0 && currentArtNumbers.length > 0) {
                            const firstArt = currentArtNumbers[0];
                            const firstArtMarks = captured.layMarks[firstArt];
                            if (firstArtMarks && firstArtMarks.length > 0) {
                                savedLayMarks = JSON.parse(JSON.stringify(firstArtMarks));
                            }
                        }

                        const rowsToRender = savedLayMarks.length > 0 ? savedLayMarks : [{ sizes: [], sleeve_type: 'F/S', lay_mark_meter: null, no_of_lay: null }];

                        rowsToRender.forEach((lm, lmIndex) => {
                            const savedSizes = lm.sizes ? (Array.isArray(lm.sizes) ? lm.sizes : JSON.parse(lm.sizes)) : [];
                            const savedSleeve = lm.sleeve_type || 'F/S';
                            const savedMeter = (lm.lay_mark_meter !== null && lm.lay_mark_meter !== undefined) ? lm.lay_mark_meter : '';
                            const savedNoOfLay = (lm.no_of_lay !== null && lm.no_of_lay !== undefined && lm.no_of_lay !== '')
                                ? (Number(lm.no_of_lay) === parseInt(lm.no_of_lay, 10) ? parseInt(lm.no_of_lay, 10) : lm.no_of_lay)
                                : '';

                            sizeTableHtml += `
                                <tr class="lay-mark-row">
                                    <td class="text-center align-middle fw-bold mark-no">${lmIndex + 1}</td>
                                    <td>
                                        <select class="form-select form-select-sm select2-size-multi sizes-input" multiple="multiple" name="fabrics[${index}][lay_marks][${lmIndex}][sizes][]" style="width: 100%;">
                                            ${sizes.map(sz => `<option value="${sz}" ${savedSizes.includes(String(sz)) ? 'selected' : ''}>${sz}</option>`).join('')}
                                        </select>
                                        <div class="text-danger small mt-1 lay-mark-error" style="display:none; text-align: left; font-weight: 500;">This field is required</div>
                                    </td>
                                    ${isCanvas ? `<input type="hidden" name="fabrics[${index}][lay_marks][${lmIndex}][sleeve]" value="F/S">` : `
                                    <td>
                                        <select class="form-select form-select-sm sleeve-input" name="fabrics[${index}][lay_marks][${lmIndex}][sleeve]">
                                            <option value="F/S" ${savedSleeve === 'F/S' ? 'selected' : ''}>F/S</option>
                                            <option value="H/S" ${savedSleeve === 'H/S' ? 'selected' : ''}>H/S</option>
                                        </select>
                                        <div class="text-danger small mt-1 lay-mark-error" style="display:none; text-align: left; font-weight: 500;">This field is required</div>
                                    </td>`}
                                    <td style="padding: 10px; vertical-align: top;">
                                        <div style="display:flex; flex-direction:column; justify-content:center; align-items:center; height:100%;">
                                            <input type="number" step="0.01" min="0.01" class="form-control form-control-sm text-center meter-input" name="fabrics[${index}][lay_marks][${lmIndex}][meter]" placeholder="0.00" value="${savedMeter}" ${isTaskReadOnly}>
                                            <div class="text-danger small mt-1 lay-mark-error" style="display:none; text-align: left; width: 100%; font-weight: 500;">This field is required</div>
                                        </div>
                                    </td>
                                    <td style="padding: 10px; vertical-align: top;">
                                        <div style="display:flex; flex-direction:column; justify-content:center; align-items:center; height:100%;">
                                            <input type="number" step="1" min="1" class="form-control form-control-sm text-center no-of-lay-input" name="fabrics[${index}][lay_marks][${lmIndex}][no_of_lay]" placeholder="0" value="${savedNoOfLay}" ${isTaskReadOnly}>
                                            <div class="text-danger small mt-1 lay-mark-error" style="display:none; text-align: left; width: 100%; font-weight: 500;">This field is required</div>
                                        </div>
                                    </td>
                                    <td class="text-center align-middle">
                                        <button type="button" class="btn btn-sm btn-icon btn-danger remove-lay-mark" ${isTaskReadOnly ? 'disabled' : ''}><i class="ri ri-delete-bin-line"></i></button>
                                    </td>
                                </tr>
                            `;
                        });

                        sizeTableHtml += `</tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="6" class="text-center p-1">
                                        <button type="button" class="btn btn-sm btn-primary add-lay-mark-btn" data-index="${index}" data-sizes='${JSON.stringify(sizes)}' ${isTaskReadOnly ? 'disabled' : ''}><i class="ri ri-add-line"></i> Add Row</button>
                                    </td>
                                </tr>
                            </tfoot>
                        </table>`;
                    } else {
                            sizeTableHtml = `<table class="table table-bordered table-sm mb-0 mt-1 accessory-cons-table" data-art="${art}" style="font-size: 11px;">
                            <thead class="bg-light"><tr><th>Size</th><th>F/S Cons</th><th>H/S Cons</th></tr></thead>
                            <tbody>`;

                        sizes.forEach(sz => {
                            let vSzFs = '';
                            let vSzHs = '';

                            if (captured.consumptions[art] && captured.consumptions[art][sz]) {
                                vSzFs = captured.consumptions[art][sz]['fs'] || '';
                                vSzHs = captured.consumptions[art][sz]['hs'] || '';
                            } else if (oldF && oldF['consumptions'] && oldF['consumptions'][sz]) {
                                vSzFs = oldF['consumptions'][sz]['fs_cons'] || '';
                                vSzHs = oldF['consumptions'][sz]['hs_cons'] || '';
                            }

                            if (!vSzFs && isEditMode && existingMatrix && existingMatrix.length > 0) {
                                const m = existingMatrix.find(m => String(m.art_no).replace(/\s+/g, '').split('|')[0] == String(art).replace(/\s+/g, '').split('|')[0]);
                                if (m && m.consumptions) {
                                    const c = m.consumptions.find(c => String(c.size) === String(sz));
                                    if (c) {
                                        vSzFs = c.fs_cons || '';
                                        vSzHs = c.hs_cons || '';
                                    }
                                }
                            }

                            if (vSzFs !== '' && !isNaN(vSzFs)) vSzFs = parseFloat(vSzFs).toFixed(2);
                            if (vSzHs !== '' && !isNaN(vSzHs)) vSzHs = parseFloat(vSzHs).toFixed(2);

                            sizeTableHtml += `<tr>
                                <td>${sz}</td>
                                <td><input type="number" step="0.01" name="fabrics[${index}][consumptions][${sz}][fs_cons]" class="form-control form-control-sm text-center p-0 sleeve-qty-input size-cons-input" data-art="${art}" data-size="${sz}" data-type="fs" data-uom="${uom}" data-category="${catId}" value="${vSzFs}" ${isTaskReadOnly}></td>
                                <td><input type="number" step="0.01" name="fabrics[${index}][consumptions][${sz}][hs_cons]" class="form-control form-control-sm text-center p-0 sleeve-qty-input size-cons-input" data-art="${art}" data-size="${sz}" data-type="hs" data-uom="${uom}" data-category="${catId}" value="${vSzHs}" ${isTaskReadOnly}></td>
                            </tr>`;
                        });
                        sizeTableHtml += `</tbody></table>`;
                    }
                } else {
                    sizeTableHtml = `<div class="small text-muted p-1">Generate matrix first to see sizes</div>`;
                }

                sleeveQtyRow += `<td class="fw-bold bg-light fabric-col-cell" data-art="${artKey}" data-actual-art="${actualArtKey}" style="vertical-align: middle;">CONSUMPTION<br><span class="badge bg-secondary uom-label" data-art="${art}">${uom}</span></td>
                    <td class="p-0 fabric-col-cell" data-art="${artKey}" data-actual-art="${actualArtKey}">${sizeTableHtml}</td>`;


            });

            $('#fabric-details-heading').text('Fabric Details');

            $thead.append(headHtml + '</tr>');
            $tbody.append(artRow + '</tr>');
            $tbody.append(widthRow + '</tr>');
            $tbody.append(mtrRow + '</tr>');
            if (!isCanvas) {
                $tbody.append(inOutRow + '</tr>');
                $tbody.append(nPattiRow + '</tr>');
            }
            $tbody.append(sleeveQtyRow + '</tr>');
            if ($('.select2-size-multi').length <= 15) {
                $('.select2-size-multi').select2({ placeholder: 'Select sizes', allowClear: true });
            } else {
                $('.select2-size-multi').slice(0, 10).select2({ placeholder: 'Select sizes', allowClear: true });
                $(document).on('focus click mouseenter', '.select2-size-multi:not(.select2-hidden-accessible)', function() {
                    $(this).select2({ placeholder: 'Select sizes', allowClear: true });
                });
            }
            if (typeof updateLayMarkSleeveOptions === 'function') updateLayMarkSleeveOptions();
            if (typeof applyFabricSearchFilter === 'function') applyFabricSearchFilter();
        }

        function applyFabricSearchFilter() {
            const q = ($('#fabric-details-search').val() || '').toLowerCase().trim();
            const $headCols = $('.fabric-head-col');
            const totalCols = $headCols.length;

            if (!q) {
                $('.fabric-col-cell').show();
                $('#fabric-search-badge').hide();
                return;
            }

            let matchedCount = 0;
            $headCols.each(function() {
                const art = String($(this).data('art') || '').toLowerCase();
                const actualArt = String($(this).data('actual-art') || '').toLowerCase();
                const artAttr = $(this).attr('data-art');
                const matches = art.includes(q) || actualArt.includes(q);

                if (matches) {
                    matchedCount++;
                    $(`.fabric-col-cell[data-art="${artAttr}"]`).show();
                } else {
                    $(`.fabric-col-cell[data-art="${artAttr}"]`).hide();
                }
            });

            $('#fabric-search-badge')
                .show()
                .text(`${matchedCount} of ${totalCols} Shown`);
        }

        $(document).on('input', '#fabric-details-search', function() {
            applyFabricSearchFilter();
        });

        $(document).on('click', '#clear-fabric-search', function() {
            $('#fabric-details-search').val('');
            applyFabricSearchFilter();
        });

        $(document).on('click', '.add-lay-mark-btn', function() {
            const index = $(this).data('index');

            if (index === 0) {
                $('.add-lay-mark-btn').each(function() {
                    if ($(this).data('index') !== 0) {
                        addLayMarkRow($(this).data('index'));
                    }
                });
            }

            addLayMarkRow(index);
        });

        function addLayMarkRow(index) {
            const $btn = $(`.add-lay-mark-btn[data-index="${index}"]`);
            const sizes = $btn.data('sizes');
            const $table = $('#lay-mark-table-art-' + index + ' tbody');
            if (!$table.length) return;
            const rowCount = $table.find('tr.lay-mark-row').length;
            const newIndex = rowCount;
            
            let isCanvas = isCanvasMode();


            let rowHtml = `
                <tr class="lay-mark-row">
                    <td class="text-center align-middle fw-bold mark-no">${newIndex + 1}</td>
                    <td>
                        <select class="form-select form-select-sm select2-size-multi sizes-input" multiple="multiple" name="fabrics[${index}][lay_marks][${newIndex}][sizes][]" style="width: 100%;">
                            ${sizes.map(sz => `<option value="${sz}">${sz}</option>`).join('')}
                        </select>
                        <div class="text-danger small mt-1 lay-mark-error" style="display:none; text-align: left; font-weight: 500;">This field is required</div>
                    </td>
                    ${isCanvas ? `<input type="hidden" name="fabrics[${index}][lay_marks][${newIndex}][sleeve]" value="F/S">` : `
                    <td>
                        <select class="form-select form-select-sm sleeve-input" name="fabrics[${index}][lay_marks][${newIndex}][sleeve]">
                            <option value="F/S">F/S</option>
                            <option value="H/S">H/S</option>
                        </select>
                        <div class="text-danger small mt-1 lay-mark-error" style="display:none; text-align: left; font-weight: 500;">This field is required</div>
                    </td>`}
                    <td style="padding: 10px; vertical-align: top;">
                        <div style="display:flex; flex-direction:column; justify-content:center; align-items:center; height:100%;">
                            <input type="number" step="0.01" min="0.01" class="form-control form-control-sm text-center meter-input" name="fabrics[${index}][lay_marks][${newIndex}][meter]" placeholder="0.00">
                            <div class="text-danger small mt-1 lay-mark-error" style="display:none; text-align: left; width: 100%; font-weight: 500;">This field is required</div>
                        </div>
                    </td>
                    <td style="padding: 10px; vertical-align: top;">
                        <div style="display:flex; flex-direction:column; justify-content:center; align-items:center; height:100%;">
                            <input type="number" step="1" min="1" class="form-control form-control-sm text-center no-of-lay-input" name="fabrics[${index}][lay_marks][${newIndex}][no_of_lay]" placeholder="0">
                            <div class="text-danger small mt-1 lay-mark-error" style="display:none; text-align: left; width: 100%; font-weight: 500;">This field is required</div>
                        </div>
                    </td>
                    <td class="text-center align-middle">
                        <button type="button" class="btn btn-sm btn-icon btn-danger remove-lay-mark"><i class="ri ri-delete-bin-line"></i></button>
                    </td>
                </tr>
            `;
            $table.append(rowHtml);
            $table.find('tr:last-child .select2-size-multi').select2({ placeholder: 'Select sizes', allowClear: true });
            updateLayMarkRowNumbers($table);
            if (typeof updateLayMarkSleeveOptions === 'function') updateLayMarkSleeveOptions();
            window._isMatrixManuallyEdited = false;
            if (!isCanvasMode()) {
                calculateMatrixFromLayMarks();
            } else {
                calculateMatrixTotals();
            }
        }

        $(document).on('click', '.remove-lay-mark', function() {
            const $row = $(this).closest('tr');
            const $table = $row.closest('tbody');
            const rowIndex = $row.index();
            const $containerTable = $(this).closest('.lay-mark-table');
            const $firstTable = $('.lay-mark-table').first();

            if ($firstTable.length && $containerTable[0] === $firstTable[0]) {
                $('.lay-mark-table').each(function() {
                    if (this !== $firstTable[0]) {
                        $(this).find('tbody tr').eq(rowIndex).remove();
                        updateLayMarkRowNumbers($(this).find('tbody'));
                    }
                });
            }

            if ($table.find('tr.lay-mark-row').length > 1) {
                $row.remove();
                updateLayMarkRowNumbers($table);
                window._isMatrixManuallyEdited = false;
                if (!isCanvasMode()) {
                    calculateMatrixFromLayMarks();
                } else {
                    calculateMatrixTotals();
                }
            }
        });

        $(document).on('input change select2:select select2:unselect', '.lay-mark-table input, .lay-mark-table select', function() {
            if (isSyncing) return;
            const $el = $(this);
            const $firstTable = $('.lay-mark-table').first();
            if (!$firstTable.length || !$el.closest('.lay-mark-table').is($firstTable)) {
                return;
            }

            isSyncing = true;
            try {
                const $row = $el.closest('tr');
                const rowIndex = $row.index();
                const name = $el.attr('name');
                if (!name) return;

                const suffix = name.replace(/^fabrics\[\d+\]\[lay_marks\]\[\d+\]/, '');

                $('.lay-mark-table').each(function() {
                    if (this === $firstTable[0]) return;
                    const fabricIndex = $(this).find('.add-lay-mark-btn').data('index');

                    const targetName = `fabrics[${fabricIndex}][lay_marks][${rowIndex}]${suffix}`;
                    const $target = $(`[name="${targetName}"]`);

                    if ($target.length) {
                        if ($el.hasClass('select2-size-multi') && $el.is('select')) {
                            const val = $el.val();
                            $target.val(val).trigger('change.select2');
                        } else {
                            $target.val($el.val());
                        }
                    }
                });
            } finally {
                isSyncing = false;
            }

            window._isMatrixManuallyEdited = false;
            if (!isCanvasMode()) {
                calculateMatrixFromLayMarks();
            } else {
                calculateMatrixTotals();
            }
        });

        function updateLayMarkRowNumbers($table) {
            $table.find('tr.lay-mark-row').each(function(i) {
                $(this).find('.mark-no').text(i + 1);

                const selectAttr = $(this).find('.select2-size-multi').attr('name');
                if (selectAttr) {
                    $(this).find('.select2-size-multi').attr('name', selectAttr.replace(/\[lay_marks\]\[\d+\]/, `[lay_marks][${i}]`));
                }

                const sleeveAttr = $(this).find('[name$="[sleeve]"]').attr('name');
                if (sleeveAttr) {
                    $(this).find('[name$="[sleeve]"]').attr('name', sleeveAttr.replace(/\[lay_marks\]\[\d+\]/, `[lay_marks][${i}]`));
                }

                const meterAttr = $(this).find('input[name$="[meter]"]').attr('name');
                if (meterAttr) {
                    $(this).find('input[name$="[meter]"]').attr('name', meterAttr.replace(/\[lay_marks\]\[\d+\]/, `[lay_marks][${i}]`));
                }

                const layAttr = $(this).find('input[name$="[no_of_lay]"]').attr('name');
                if (layAttr) {
                    $(this).find('input[name$="[no_of_lay]"]').attr('name', layAttr.replace(/\[lay_marks\]\[\d+\]/, `[lay_marks][${i}]`));
                }
            });
        }

        if (currentArtNumbers.length > 0) {
            $('#fabric-details-card').removeClass('d-none');
            renderFabricDetails();
            if (typeof renderItemDetailsTable === "function") {
                renderItemDetailsTable(currentArtData);
            }
        }

        if (oldMatrix && Object.keys(oldMatrix).length > 0) {
            syncMatrixWithMasterTable(false);
        }

        function renderCuttingSizeTable(sizes, ratios) {
            const $table = $('#cutting-size-table');
            const $sizeHeaderRow = $table.find('.size-header-row');

            $table.find('.ratio-header').attr('colspan', sizes.length);
            $sizeHeaderRow.find('th').not('.extra-col-1, .extra-col-2').remove();

            let sizeHeadersHtml = '';
            sizes.forEach(s => sizeHeadersHtml += `<th class="dynamic-size-head">${s}</th>`);
            $sizeHeaderRow.prepend(sizeHeadersHtml);

            const $tbody = $table.find('tbody');
            $tbody.empty();

            const selectedRatioDisplay = $('#size_ratio_display').val() || '';
            const sizeStr = selectedRatioDisplay ? selectedRatioDisplay.split(' - ')[0] : '';

            let isCanvas = isCanvasMode();

            if (isCanvas && sleeveInstances.length === 0) {
                sleeveInstances.push({ id: 1, type: 'fs' });
                updateSleeveJson();
            }

           const addTypeRows = (type, label, isVisible, showInfo = true, infoLabel = 'SIZE', instanceId = null, instObj = null, isRepeatOfType = false) => {
                const style = isVisible ? '' : 'display:none;';
                const canToggleEmpty = !isCanvas && isRepeatOfType;
                const isEmptyMode = canToggleEmpty && instObj && !!instObj.is_empty;
                const selectedEmptySizes = (isEmptyMode && Array.isArray(instObj.empty_sizes)) ? instObj.empty_sizes.map(String) : [];
                let rowLabel = isCanvas ? 'QUANTITY' : label;
                 let toggleHtml = canToggleEmpty ? `
                    <div class="form-check form-switch d-flex align-items-center justify-content-center gap-2 mt-1 mb-0 ps-0">
                        <input class="form-check-input sleeve-empty-toggle cursor-pointer m-0" type="checkbox" role="switch" id="empty-toggle-${instanceId}" data-instance="${instanceId}" ${isEmptyMode ? 'checked' : ''}>
                        <label class="form-check-label small text-muted cursor-pointer" for="empty-toggle-${instanceId}">Empty</label>
                    </div>` : '';
                let vRow = `<tr class="qty-${type}-row" style="${style}"><td><strong>${rowLabel}</strong>${toggleHtml}</td>`;
                sizes.forEach((s, idx) => {
                     if (isEmptyMode) {
                        const isChecked = selectedEmptySizes.includes(String(s));
                        vRow += `<td>
                            <div class="d-flex justify-content-center align-items-center">
                                <input type="checkbox" class="form-check-input empty-size-checkbox cursor-pointer" data-type="${type}" data-size="${s}" data-instance="${instanceId}" ${isChecked ? 'checked' : ''}>
                            </div>
                        </td>`;
                        return;
                    }

                    let savedVal = '';
                    if (matrixItems.length > 0) {
                        const savedRecord = matrixItems.find(r => String(r.size) === String(s));
                        if (savedRecord) {
                            const fsVal = savedRecord.qty_fs != null ? savedRecord.qty_fs : '';
                            const hsVal = savedRecord.qty_hs != null ? savedRecord.qty_hs : '';
                            savedVal = type === 'fs' ? fsVal : hsVal;
                        }
                    }
                    const ratioVal = (ratios[idx] && !savedVal) ? ratios[idx] : '';
                    let finalVal = savedVal || ratioVal;

                    if (sleeveValues[instanceId] && sleeveValues[instanceId][s] !== undefined) {
                        finalVal = sleeveValues[instanceId][s];
                    }

                    vRow += `<td>
                        <input type="number" step="1" min="0" class="form-control form-control-sm text-center fw-bold qty-direct-input dummy-input-${type}-summary-${s}" data-type="${type}" data-size="${s}" data-instance="${instanceId}" value="${finalVal}" placeholder="-">
                    </td>`;
                });

                vRow += `</tr>`;
                $tbody.append(vRow);

                if (showInfo) {
                    let iRow = `<tr class="qty-${type}-info-row" style="${style}"><td><strong>${infoLabel}</strong></td>`;
                    iRow += `<td colspan="${sizes.length}"><input type="text" class="form-control form-control-sm text-center text-muted" value="${infoLabel === 'SIZE' ? sizeStr : ''}"></td>`;
                    iRow += `</tr>`;
                    $tbody.append(iRow);
                }
            };

            const seenTypes = new Set();
            sleeveInstances.forEach((inst) => {
                const isRepeatOfType = seenTypes.has(inst.type);
                seenTypes.add(inst.type);
                const label = inst.type === 'fs' ? 'QTY - F/S' : 'QTY - H/S';
                addTypeRows(inst.type, label, true, false, 'SIZE', inst.id, inst, isRepeatOfType);
            });

            syncSummaryToHeader(); 
        }

        function updateQuantityRowVisibility() {
            const hasFS = sleeveInstances.some(i => i.type === 'fs');
            const hasHS = sleeveInstances.some(i => i.type === 'hs');
            $('#total_qty_fs').closest('.col-md-6').toggle(hasFS);
            $('#total_qty_hs').closest('.col-md-6').toggle(hasHS);
        }


        $('#production_stage_select').on('change', function() {
            const stageId = $(this).val();
            const stageName = $(this).find(':selected').data('name');
            if (!stageId) return;

            if (addedStages.includes(stageId)) {
                $(this).val('').trigger('change');
                return;
            }

            addedStages.push(stageId);
            const index = addedStages.length - 1;
            const empOptions = `@foreach($employees as $emp)<option value="{{ $emp->id }}">{{ $emp->name }}( {{ $emp->emp_id }} )</option>@endforeach`;

            const rowHtml = `
                <tr data-stage="${stageId}">
                    <td><input type="text" class="form-control form-control-sm" value="${stageName}" readonly><input type="hidden" name="stages[${index}][stage_id]" value="${stageId}"></td>
                    <td><input type="text" class="form-control form-control-sm dynamic-stage-date" name="stages[${index}][issue_date]" placeholder="Date"></td>
                    <td><select class="form-select form-select-sm select2-dynamic" name="stages[${index}][employee_id]"><option value="">Select Employee</option>${empOptions}</select></td>
                    <td><input type="text" class="form-control form-control-sm" name="stages[${index}][received_by]" placeholder="Received By"></td>
                    <td class="text-center"><button type="button" class="btn btn-sm btn-danger remove-stage"><i class="ri ri-delete-bin-line"></i></button></td>
                </tr>`;

            $('#production_stages_body').append(rowHtml);
            $('.select2-dynamic').last().select2();
            $('.dynamic-stage-date').last().flatpickr(flatpickrConfig);
            $(this).val('').trigger('change');
        });

        $('#production_stages_body').on('click', '.remove-stage', function() {
            const row = $(this).closest('tr');
            addedStages = addedStages.filter(id => id != row.data('stage'));
            row.remove();
        });

        function syncSummaryToHeader() {
            calculateMatrixTotals();
        }

        $(document).on('input change', 'input, select, textarea', function() {
            const $el = $(this);
            $el.removeClass('is-invalid');
            $el.closest('.col-md-6, .col-xl-4, .col-lg-4, .form-group').find('.text-danger.small').fadeOut(function() {
                $(this).remove();
            });
        });

        function showFieldError(selector, message) {
            const $el = $(selector);
            if (!$el.length) return;
            $el.addClass('is-invalid');
            const $container = $el.closest('.col-md-6, .col-xl-4, .col-lg-4, .form-group');
            $container.find('.text-danger.small').remove();
            $container.append(`<div class="text-danger small mt-1">${message}</div>`);
            $('html, body').animate({
                scrollTop: $el.offset().top - 150
            }, 500);
        }
        
        $(document).on('input', '.qty-direct-input', function() {
            var raw = $(this).val();
            if (raw !== '' && (parseFloat(raw) < 0 || String(raw).indexOf('-') !== -1)) {
                $(this).val(0);
            }
            if (isSyncing) return;
            window._isMatrixManuallyEdited = true;
            window._isEditingMasterQty = true;
            try {
                updateSleeveJson();
                syncMatrixWithMasterTable(true);
            } finally {
                window._isEditingMasterQty = false;
            }
        });
        

        function syncMatrixWithMasterTable(populateValues = true, reRenderFabric = true, targetType = null, targetSize = null) {
            if (isSyncing) return { fs: [], hs: [] };
            isSyncing = true;
            let activeFsSizes = [];
            let activeHsSizes = [];
            try {
                let hasFS = sleeveInstances.some(i => i.type === 'fs');
                let hasHS = sleeveInstances.some(i => i.type === 'hs');

                $('.lay-mark-table').each(function() {
                    $(this).find('tbody tr.lay-mark-row').each(function() {
                        const sleeve = $(this).find('[name$="[sleeve]"]').val() || 'F/S';
                        const noOfLay = parseFloat($(this).find('input[name*="[no_of_lay]"]').val()) || 0;
                        if (noOfLay > 0) {
                            if (sleeve === 'F/S') hasFS = true;
                            if (sleeve === 'H/S') hasHS = true;
                        }
                    });
                });

                if (hasFS) activeFsSizes = [...currentSizes];
                if (hasHS) activeHsSizes = [...currentSizes];

                $('#hidden-matrix-items-container').remove();
                let hiddenInputsHtml = `<div id="hidden-matrix-items-container" style="display:none;">`;

                currentSizes.forEach((size, idx) => {
                    let totalFs = 0;
                    let totalHs = 0;
                    $(`.qty-direct-input[data-type="fs"][data-size="${size}"]`).each(function() {
                        totalFs += parseFloat($(this).val()) || 0;
                    });
                    $(`.qty-direct-input[data-type="hs"][data-size="${size}"]`).each(function() {
                        totalHs += parseFloat($(this).val()) || 0;
                    });

                    let ratioVal = currentRatios[idx] || '';

                    hiddenInputsHtml += `<input type="hidden" name="matrix_items[${idx}][size]" value="${size}">`;
                    hiddenInputsHtml += `<input type="hidden" name="matrix_items[${idx}][qty_fs]" value="${totalFs > 0 ? totalFs : ''}">`;
                    hiddenInputsHtml += `<input type="hidden" name="matrix_items[${idx}][qty_hs]" value="${totalHs > 0 ? totalHs : ''}">`;
                    hiddenInputsHtml += `<input type="hidden" name="matrix_items[${idx}][ratio]" value="${ratioVal}">`;
                });

                hiddenInputsHtml += `</div>`;
                $('#cutting-size-table').after(hiddenInputsHtml);

                const sizesChanged = JSON.stringify(globalActiveSizes.fs) !== JSON.stringify(activeFsSizes) || JSON.stringify(globalActiveSizes.hs) !== JSON.stringify(activeHsSizes);

                const artNumbers = getArtNumbers();

                if (artNumbers.length > 0 && (activeFsSizes.length > 0 || activeHsSizes.length > 0)) {
                    if (sizesChanged) {
                        renderArticleQtyMatrix(artNumbers, activeFsSizes, activeHsSizes);
                    }
                    $('#article-matrix-card').removeClass('d-none');

                    if (populateValues) {
                        let isCanvas = isCanvasMode();
                        currentSizes.forEach(size => {
                            ['fs', 'hs'].forEach(type => {
                                let totalVal = 0;
                                $(`.qty-direct-input[data-type="${type}"][data-size="${size}"]`).each(function() {
                                    totalVal += parseFloat($(this).val()) || 0;
                                });
                                const isEmptySize = isSizeMarkedEmpty(type, size) && totalVal <= 0;

                                $('table[id^="article-qty-matrix"] tbody tr .qty-input').filter(function() {
                                    return $(this).data('col') === `${type}-${size}`;
                                }).each(function() {
                                    if (isEmptySize && !(parseFloat($(this).val()) > 0)) {
                                        $(this).val('').attr('placeholder', '');
                                        return;
                                    }
                                    $(this).attr('placeholder', '0');
                                    const $row = $(this).closest('tr');
                                    const catId = $row.data('category');
                                    if ((catId != 1 && !$row.hasClass('cat1-row')) || isCanvas) {
                                        const uom = ($row.attr('data-uom') || '').toUpperCase();
                                        let finalCalc = totalVal > 0 ? (uom === 'PCS' ? Math.round(totalVal).toString() : totalVal.toString()) : '';

                                        if ($(this).val() != finalCalc) {
                                            $(this).val(finalCalc);
                                        }
                                    }
                                });
                            });
                        });
                        if (!isCanvas && !targetType && !window._isMatrixManuallyEdited) {
                            calculateMatrixFromLayMarks();
                        }
                    }
                    calculateMatrixTotals(true);
                } else {
                    if (artNumbers.length > 0 && sizesChanged) {
                        renderArticleQtyMatrix(artNumbers, [], []);
                    }
                }

                if (reRenderFabric && sizesChanged) {
                    globalActiveSizes = { fs: activeFsSizes, hs: activeHsSizes };
                    renderFabricDetails();
                    if (typeof renderItemDetailsTable === "function") {
                        renderItemDetailsTable(currentArtData);
                    }
                } else {
                    globalActiveSizes = { fs: activeFsSizes, hs: activeHsSizes };
                }
            } finally {
                if (typeof applyCanvasLogic === 'function') {
                    applyCanvasLogic();
                }
                isSyncing = false;
            }

            return { fs: activeFsSizes, hs: activeHsSizes };
        }

        function calculateMatrixFromLayMarks() {
            if (isCanvasMode() || window._isMatrixManuallyEdited) return;
            const matrixData = {};
            let needsSync = false;
            $('.lay-mark-table').each(function() {
                $(this).find('tbody tr.lay-mark-row').each(function() {
                    const sleeve = $(this).find('[name$="[sleeve]"]').val() || 'F/S';
                    const noOfLay = parseFloat($(this).find('input[name*="[no_of_lay]"]').val()) || 0;
                    if (noOfLay > 0) {
                        const type = sleeve.toLowerCase().replace('/', '');
                        if (type === 'fs' && (!globalActiveSizes.fs || !globalActiveSizes.fs.length)) needsSync = true;
                        if (type === 'hs' && (!globalActiveSizes.hs || !globalActiveSizes.hs.length)) needsSync = true;
                    }
                });
            });

            if (needsSync) {
                syncMatrixWithMasterTable(true);
                return; 
            }

            $('.lay-mark-table').each(function() {
                const fabricIndex = $(this).find('.add-lay-mark-btn').data('index');
                if (fabricIndex === undefined) return;

                let hasValidMarks = false;
                $(this).find('tbody tr.lay-mark-row').each(function() {
                    const sizes = $(this).find('.select2-size-multi').val() || [];
                    const noOfLay = parseFloat($(this).find('input[name*="[no_of_lay]"]').val()) || 0;
                    if (sizes.length > 0 && noOfLay > 0) hasValidMarks = true;
                });

                if (hasValidMarks) {
                    const fabricArt = String($(this).data('art') || "").split('|')[0].trim();
                    $(`#article-qty-matrix-body tr[data-index="${fabricIndex}"] .qty-input`).val('');
                    if (fabricArt) {
                        $(`tr.cat1-row`).filter(function() {
                            return String($(this).data('art') || "").split('|')[0].trim() === fabricArt;
                        }).find('.qty-input').val('');
                    }

                    if (!matrixData[fabricIndex]) matrixData[fabricIndex] = { fs: {}, hs: {} };
                    $(this).find('tbody tr.lay-mark-row').each(function() {
                        const sizes = $(this).find('.select2-size-multi').val() || [];
                        const sleeve = $(this).find('[name$="[sleeve]"]').val() || 'F/S';
                        const noOfLay = parseFloat($(this).find('input[name*="[no_of_lay]"]').val()) || 0;

                        if (sleeve && noOfLay > 0) {
                            const type = sleeve.toLowerCase().replace('/', '');
                            sizes.forEach(sz => {
                                matrixData[fabricIndex][type][sz] = (matrixData[fabricIndex][type][sz] || 0) + noOfLay;
                            });
                        }
                    });
                }
            });

            for (const fIndex in matrixData) {
                const $btn = $(`.add-lay-mark-btn[data-index="${fIndex}"]`);
                const fabricArt = $btn.length ? String($btn.closest('.lay-mark-table').data('art') || "").split('|')[0].trim() : '';

                for (const type in matrixData[fIndex]) {
                    for (const size in matrixData[fIndex][type]) {
                        const val = matrixData[fIndex][type][size];
                        const col = `${type}-${size}`;
                        let $input = $(`#article-qty-matrix-body tr[data-index="${fIndex}"] .qty-input[data-col="${col}"]`);
                        if (!$input.length && fabricArt) {
                            $input = $(`.qty-input`).filter(function() {
                                return String($(this).data('art') || "").split('|')[0].trim() === fabricArt && $(this).data('col') === col;
                            });
                        }

                        if ($input.length) {
                            $input.val(val > 0 ? val : '');
                        }
                    }
                }
            }

            const masterTotals = { fs: {}, hs: {} };
            for (const fIndex in matrixData) {
                ['fs', 'hs'].forEach(type => {
                    if (!matrixData[fIndex][type]) return;
                    for (const sz in matrixData[fIndex][type]) {
                        masterTotals[type][sz] = (masterTotals[type][sz] || 0) + (matrixData[fIndex][type][sz] || 0);
                    }
                });
            }

            if (Object.keys(matrixData).length > 0) {
                currentSizes.forEach((size, idx) => {
                    ['fs', 'hs'].forEach(type => {
                        const val = masterTotals[type][size] || 0;
                        const $inputs = $(`.qty-direct-input[data-type="${type}"][data-size="${size}"]`);
                        if ($inputs.length === 1) {
                            $inputs.val(val > 0 ? val : '');
                        } else if ($inputs.length > 1) {
                            $inputs.first().val(val > 0 ? val : '');
                            $inputs.slice(1).val('');
                        }
                    });
                    const totalFs = masterTotals.fs[size] || 0;
                    const totalHs = masterTotals.hs[size] || 0;
                    $(`#hidden-matrix-items-container input[name="matrix_items[${idx}][qty_fs]"]`).val(totalFs > 0 ? totalFs : '');
                    $(`#hidden-matrix-items-container input[name="matrix_items[${idx}][qty_hs]"]`).val(totalHs > 0 ? totalHs : '');
                });
                updateSleeveJson();
            }

            calculateMatrixTotals();
        }

        $(document).on('input', 'input[name*="[no_of_lay]"], input[name*="[meter]"], .lay-mark-table input', function() {
            if (isSyncing) return;
            window._isMatrixManuallyEdited = false;
            if (!isCanvasMode()) {
                calculateMatrixFromLayMarks();
                return;
            }
            calculateMatrixTotals();
        });

        $(document).on('change select2:select select2:unselect', '.select2-size-multi, [name*="[sleeve]"]', function() {
            if (isSyncing) return;
            window._isMatrixManuallyEdited = false;
            if (!isCanvasMode()) {
                calculateMatrixFromLayMarks();
                return;
            }
            calculateMatrixTotals();
        });

        function getConsumptionValue(art, type, size) {
            const $sizeWise = $(`.size-cons-input[data-art="${art}"][data-size="${size}"][data-type="${type}"]`);
            if ($sizeWise.length) {
                const val = parseFloat($sizeWise.val());
                if (!isNaN(val)) return val;
                return 0;
            }
            return 0; 
        }

        $(document).on('input', '.size-cons-input', function() {
            calculateMatrixTotals();
        });

        if ($('.size-cons-input').length > 0) {
            calculateMatrixTotals();
        }


        $(document).on('input', '.sleeve-qty-input', function() {
            syncMatrixWithMasterTable(false, false);
        });


        $('#trigger-sync').on('click', function() {
            const result = syncMatrixWithMasterTable(false);

            if (result.fs.length === 0 && result.hs.length === 0) {
                alert('Please enter at least one quantity in the Master Table (Cutting Size Ratio).');
                return;
            }

            $('html, body').animate({
                scrollTop: $("#article-qty-matrix").offset().top - 100
            }, 500);
        });

        const oldStages = @json(old('stages', []));
        if (oldStages.length) {
            const $stageBody = $('#production_stages_body');
            const empOptions = `@foreach($employees as $emp)<option value="{{ $emp->id }}">{{ $emp->name }}</option>@endforeach`;

            oldStages.forEach((stage, index) => {
                const stageId = stage.stage_id;
                let stageName = '';
                $('#production_stage_select option').each(function() {
                    if ($(this).val() == stageId) {
                        stageName = $(this).data('name');
                    }
                });

                if (stageId && !addedStages.includes(stageId)) {
                    addedStages.push(stageId);
                    const rowHtml = `
                        <tr data-stage="${stageId}">
                            <td><input type="text" class="form-control form-control-sm" value="${stageName}" readonly><input type="hidden" name="stages[${index}][stage_id]" value="${stageId}"></td>
                            <td><input type="text" class="form-control form-control-sm dynamic-stage-date" name="stages[${index}][issue_date]" placeholder="Date" value="${stage.issue_date || ''}"></td>
                            <td><select class="form-select form-select-sm select2-dynamic" name="stages[${index}][employee_id]"><option value="">Select Employee</option>${empOptions}</select></td>
                            <td><input type="text" class="form-control form-control-sm" name="stages[${index}][received_by]" placeholder="Received By" value="${stage.received_by || ''}"></td>
                            <td class="text-center"><button type="button" class="btn btn-sm btn-danger remove-stage"><i class="ri ri-delete-bin-line"></i></button></td>
                        </tr>`;
                    $stageBody.append(rowHtml);

                    const $lastRow = $stageBody.find('tr').last();
                    if (stage.employee_id) {
                        $lastRow.find('select').val(stage.employee_id);
                    }
                }
            });
            $('.select2-dynamic').select2();
            $('.dynamic-stage-date').flatpickr(flatpickrConfig);
        }

        if (oldMatrix && Object.keys(oldMatrix).length > 0) {
            renderCuttingSizeTable(currentSizes, currentRatios);
        }

        window.deleteImage = function(imageId) {
            if (!confirm('Are you sure you want to delete this image?')) return;
            $.ajax({
                url: `{{ url('job_card_entries/delete-image') }}/${imageId}`,
                type: 'DELETE',
                data: {
                    _token: '{{ csrf_token() }}'
                },
                success: function(response) {
                    if (response.success) {
                        const index = existingImages.findIndex(img => img.id === imageId);
                        if (index > -1) {
                            existingImages.splice(index, 1);
                        }
                        renderFabricDetails();
                        if (typeof renderItemDetailsTable === "function") {
                            renderItemDetailsTable(currentArtData);
                        }
                    }
                },
                error: function(xhr) {
                    alert('Error deleting image');
                }
            });
        };

        $('#cutting_issue_unit').on('change', function() {
            const plantId = $(this).val();
            const $masterSelect = $('#cutting_master');
            $masterSelect.empty().append('<option value="">Select Cutting Master</option>');
            if (plantId) {
                $.ajax({
                    url: `{{ url('get-employees-by-plant') }}/${plantId}?department_id=1`,
                    type: 'GET',
                    success: function(response) {
                        if (response.success && response.employees) {
                            response.employees.forEach(function(emp) {
                                $masterSelect.append(`<option value="${emp.id}">${emp.name}</option>`);
                            });
                            $masterSelect.trigger('change');
                        }
                    },
                    error: function() {
                        console.error('Error fetching employees');
                    }
                });
            }
        });

        let stageRowIndex = {{ !empty($existingStages) ? count($existingStages) : 1 }};
        $('#add-stage-row').on('click', function() {
            let newRow = `
            <tr class="stage-row">
                <td>
                    <select name="production_stages[${stageRowIndex}][stage_id]" class="form-select select2 stage-select" data-placeholder="Select Stage">
                        <option value="">Select Stage</option>
                        @foreach($operationStages as $os)
                            <option value="{{ $os->id }}" data-cost="{{ $os->cost }}">{{ $os->operation_stage_name }}</option>
                        @endforeach
                    </select>
                </td>
                <td>
                    <select name="production_stages[${stageRowIndex}][service_provider_id]" class="form-select select2 provider-select" data-placeholder="Select Unit">
                        <option value="">Select Unit</option>
                        @foreach($plants as $p)
                            <option value="{{ $p->id }}">{{ $p->name }}</option>
                        @endforeach
                    </select>
                </td>
                <td>
                    <input type="number" name="production_stages[${stageRowIndex}][rate]" class="form-control stage-rate bg-light" value="" step="0.01" min="0" placeholder="0.00" readonly tabindex="-1">
                </td>
                <td>
                    <input type="text" name="production_stages[${stageRowIndex}][issue_date]" class="form-control issue-date" value="" placeholder="Enter Issue Date">
                </td>
                <td>
                    <input type="text" name="production_stages[${stageRowIndex}][deadline_date]" class="form-control deadline-date" value="" placeholder="Enter Deadline Date">
                </td>
                <td>
                    <input type="text" name="production_stages[${stageRowIndex}][inward_date]" class="form-control inward-date" value="" placeholder="Enter Inward Date" style="min-width: 115px;">
                </td>
                <td>
                    <input type="text" name="production_stages[${stageRowIndex}][outward_date]" class="form-control outward-date" value="" placeholder="Enter Outward Date" style="min-width: 115px;">
                </td>
                <td>
                    <textarea name="production_stages[${stageRowIndex}][remarks]" class="form-control" placeholder="Enter Remarks"></textarea>
                </td>
                <td>
                    <button type="button" class="btn btn-sm btn-danger remove-stage-row"><i class="ri ri-delete-bin-line"></i></button>
                </td>
            </tr>`;
            $('#production-stages-table tbody').append(newRow);

            $('#production-stages-table tbody tr:last .select2').each(function() {
                $(this).select2({
                    dropdownParent: $(this).parent(),
                    placeholder: $(this).data('placeholder'),
                    width: '100%'
                });
            });

            const config = typeof flatpickrConfig !== 'undefined' ? flatpickrConfig : { dateFormat: 'd-m-Y', allowInput: true };
            $('#production-stages-table tbody tr:last .issue-date, #production-stages-table tbody tr:last .deadline-date, #production-stages-table tbody tr:last .inward-date, #production-stages-table tbody tr:last .outward-date').flatpickr(config);

            if (typeof updateProviderSelectOptions === 'function') updateProviderSelectOptions();
            stageRowIndex++;
        });

        function updateProviderSelectOptions() {
            let selectedCombinations = [];
            $('#production-stages-table tbody tr').each(function() {
                let stageId = $(this).find('.stage-select').val();
                let providerId = $(this).find('.provider-select').val();
                if(stageId && providerId) {
                    selectedCombinations.push({ stageId: stageId, providerId: providerId, row: this });
                }
            });

            $('#production-stages-table tbody tr').each(function() {
                let currentRow = this;
                let currentStageId = $(this).find('.stage-select').val();
                let $providerSelect = $(this).find('.provider-select');
                if ($providerSelect.is(':disabled') || $providerSelect.attr('data-locked') === 'true') {
                    return; // Skip locked rows
                }
                let currentProviderId = $providerSelect.val();

                $providerSelect.find('option').each(function() {
                    let optionValue = $(this).val();
                    if(!optionValue) return;

                    let isUsedElsewhere = selectedCombinations.some(comb => 
                        comb.row !== currentRow && 
                        comb.stageId === currentStageId && 
                        comb.providerId === optionValue
                    );

                    if(isUsedElsewhere) {
                        $(this).prop('disabled', true);
                    } else {
                        $(this).prop('disabled', false);
                    }
                });

                if ($providerSelect.hasClass('select2-hidden-accessible')) {
                    $providerSelect.select2('destroy').select2({
                        dropdownParent: $providerSelect.parent(),
                        placeholder: $providerSelect.data('placeholder'),
                        width: '100%'
                    });
                }
            });
        }

        $(document).on('change', '.stage-select', function() {
            const $row = $(this).closest('tr');
            const selectedOption = $(this).find('option:selected');
            const cost = selectedOption.data('cost');
            if (cost !== undefined && cost !== '') {
                $row.find('.stage-rate').val(parseFloat(cost).toFixed(2));
            }

            $row.find('.issue-date').trigger('change');
            updateProviderSelectOptions();
        });

        $(document).on('change', '.provider-select', function() {
            updateProviderSelectOptions();
        });

        $(document).on('click', '.remove-stage-row', function() {
            if ($('#production-stages-table tbody tr').length > 1) {
                $(this).closest('tr').remove();
                updateProviderSelectOptions();
            } else {
                alert('At least one row is required.');
            }
        });
        
        // Initial call
        setTimeout(updateProviderSelectOptions, 500);

        const operationStagesData = @json($operationStages->keyBy('id'));

        $(document).on('change', '.issue-date', function(e) {
            let $row = $(this).closest('tr');
            let stageId = $row.find('.stage-select').val();
            let issueDateStr = $(this).val();
            let $deadlineInput = $row.find('.deadline-date');

            if (issueDateStr) {
                let parts = issueDateStr.split('-');
                if (parts.length === 3 && $deadlineInput.length && $deadlineInput[0]._flatpickr) {
                    let issueDateObjForMin = new Date(parts[2], parts[1] - 1, parts[0]);
                    if (!Number.isNaN(issueDateObjForMin.getTime())) {
                        $deadlineInput[0]._flatpickr.set('minDate', issueDateObjForMin);
                    }
                }
            }

            if (stageId && issueDateStr) {
                let stageData = operationStagesData[stageId];
                if (stageData && stageData.working_days) {
                    let parts = issueDateStr.split('-');
                    if (parts.length === 3) {
                        let issueDateObj = new Date(parts[2], parts[1] - 1, parts[0]);
                        issueDateObj.setDate(issueDateObj.getDate() + parseInt(stageData.working_days));

                        let d = String(issueDateObj.getDate()).padStart(2, '0');
                        let m = String(issueDateObj.getMonth() + 1).padStart(2, '0');
                        let y = issueDateObj.getFullYear();

                        let deadlineDateStr = d + '-' + m + '-' + y;
                        $deadlineInput.val(deadlineDateStr);
                        if ($deadlineInput[0]._flatpickr) {
                            $deadlineInput[0]._flatpickr.setDate(deadlineDateStr, true);
                        }
                    }
                }
            }
        });

        $('.stage-select, .issue-date').each(function() {
            if ($(this).val() && !$(this).hasClass('issue-date')) {
                $(this).trigger('change');
            }
        });

        if (typeof flatpickr !== 'undefined') {
            const stageIoConfig = typeof flatpickrConfig !== 'undefined' ? flatpickrConfig : { dateFormat: 'd-m-Y', allowInput: true };
            $('#production-stages-table .inward-date, #production-stages-table .outward-date').each(function() {
                if (!this._flatpickr) {
                    $(this).flatpickr(stageIoConfig);
                }
            });
        }

        
        $(document).on('click', '.assign-task-btn', function() {
            let $row = $(this).closest('tr');
            let stageId = $row.find('.stage-select').val();
            let jobCardId = '{{ $jobCard ? $jobCard->id : "" }}';

            if (!stageId) {
                alert('Please select a Stage before assigning.');
                return;
            }

            let baseUrl = '{{ route("task_management.add") }}';
            let params = new URLSearchParams({
                job_card_id: jobCardId,
                stage_id: stageId
            });
            window.open(baseUrl + '?' + params.toString(), '_blank');
        });

        function renderItemDetailsTable(artData) {
            const $wrapper = $('#item-details-table-wrapper');
            const $fabricTbody = $('#item-details-fabric-tbody');
            const $accTbody = $('#item-details-accessories-tbody');
            const $dhotiTbody = $('#item-details-dhoti-tbody');
            const $msg = $('#no-materials-msg');
            const currentManualUsed = {};
            $wrapper.find('.item-used-input').each(function() {
                const art = $(this).data('art');
                const val = parseFloat($(this).val() || 0).toFixed(2);
                const currentTotal = parseFloat($(this).closest('tr').find('.stock-total-qty-hidden').val() || 0).toFixed(2);
                
                if (art && val !== currentTotal) {
                    currentManualUsed[art] = $(this).val();
                }
            });

            const currentManualDates = {};
            $wrapper.find('.item-stock-date').each(function() {
                const art = $(this).data('art');
                const val = ($(this).val() || '').trim();
                if (art && val) {
                    currentManualDates[art] = val;
                }
            });

            $fabricTbody.empty();
            $accTbody.empty();
            $dhotiTbody.empty();

            if (!artData || artData.length === 0) {
                $wrapper.addClass('d-none');
                $msg.removeClass('d-none');
                $('#no-material-text').text('No materials found for selected Stock Entry Number.');
                return;
            }

            $wrapper.removeClass('d-none');
            $msg.addClass('d-none');

            let fabricIndex = 0;
            let accIndex = 0;
            let dhotiIndex = 0;

            artData.forEach((item, index) => {
                let totalQty;
                if (isEditMode && item.saved_stock_total_qty) {
                    totalQty = parseFloat(item.saved_stock_total_qty);
                } else {
                    totalQty = parseFloat(item.total_available) || 0;
                }
                const artNo = item.art_no;
                const categoryId = item.store_category_id || 2; 

                let oldVal = '';
                let oldDateVal = '';
                if (oldFabrics && oldFabrics.length > 0) {
                    const oldF = Object.values(oldFabrics).find(f => String(f.art_no).replace(/\s+/g, '').split('|')[0] == String(artNo).replace(/\s+/g, '').split('|')[0]);
                    if (oldF && oldF.mtr !== undefined && oldF.mtr !== '') {
                        oldVal = oldF.mtr;
                    }
                    if (oldF && oldF.stock_date) {
                        oldDateVal = String(oldF.stock_date);
                    }
                }

                const isDhoti = !!item.is_dhoti || categoryId == 7;
                const isFabric = !isDhoti && (categoryId == 1);

                let stockDateStr = '';
                if (isDhoti || !isFabric) {
                    stockDateStr = currentManualDates[artNo] || oldDateVal || (isEditMode && item.saved_stock_date ? item.saved_stock_date : '') || '{{ date('d-m-Y') }}';
                }

                if ((isDhoti || !isFabric) && Array.isArray(item.stock_batches) && item.stock_batches.length > 0 && !(isEditMode && item.saved_stock_total_qty)) {
                    const dateParts = stockDateStr.split('-');
                    if (dateParts.length === 3) {
                        const targetYmd = `${dateParts[2]}-${dateParts[1]}-${dateParts[0]}`;
                        let batchAvail = 0;
                        item.stock_batches.forEach(b => {
                            if (!b.stock_date || b.stock_date <= targetYmd) {
                                batchAvail += (parseFloat(b.available) || 0);
                            }
                        });
                        totalQty = batchAvail + (parseFloat(item.already_issued) || 0);
                    }
                }

                let usedStr = '';

                if (currentManualUsed[artNo] !== undefined &&
                    currentManualUsed[artNo] !== null &&
                    currentManualUsed[artNo] !== '') {
                    usedStr = currentManualUsed[artNo];
                }

                if (!usedStr && oldVal !== '') {
                    usedStr = String(oldVal);
                }

                if (!usedStr && isEditMode &&
                    item.saved_mtr !== null && item.saved_mtr !== undefined) {
                    usedStr = parseFloat(item.saved_mtr).toFixed(2);
                }

                if (!usedStr) {
                    usedStr = totalQty.toFixed(2);
                }

                const used = parseFloat(usedStr) || 0;
                let remaining = totalQty - used;
                if (Math.abs(remaining) < 0.001) remaining = 0;

                $(`.total-qty-hidden[data-art="${artNo}"]`).val(totalQty.toFixed(2));
                $(`.used-qty-hidden[data-art="${artNo}"]`).val(used.toFixed(2));
                $(`.remaining-qty-hidden[data-art="${artNo}"]`).val(remaining.toFixed(2));

                if (item.fs_cons != null || item.hs_cons != null) {
                    const fsCons = parseFloat(item.fs_cons) || 0;
                    const hsCons = parseFloat(item.hs_cons) || 0;
                    const tFS = parseFloat($('#total_qty_fs').val()) || 0;
                    const tHS = parseFloat($('#total_qty_hs').val()) || 0;

                    const calculated = (tFS * fsCons) + (tHS * hsCons);

                    if (currentManualUsed[artNo] === undefined && oldVal === '') {
                        if (isEditMode && item.saved_mtr !== null && item.saved_mtr !== undefined) {
                        } else {
                            if (calculated > 0) {
                                usedStr = calculated.toFixed(2);
                            }
                        }
                    }
                }
                const sNo = isDhoti ? ++dhotiIndex : (isFabric ? ++fabricIndex : ++accIndex);
                const batchesJson = JSON.stringify(item.stock_batches || []).replace(/'/g, '&#39;');
                const alreadyIssuedVal = parseFloat(item.already_issued) || 0;

                const row = `
                    <tr data-art="${artNo}" data-batches='${batchesJson}' data-already-issued="${alreadyIssuedVal}">
                        <td class="text-center">${sNo}</td>
                        <td class="fw-bold">
                            ${item.art_name || ''} <br> 
                            <small class="text-muted">${item.actual_art_no || artNo}</small>
                            ${item.stock_entry_nos ? `<br><small class="text-info">${item.stock_entry_nos}</small>` : ''}
                        </td>
                        <td class="text-center item-total-qty">${totalQty.toFixed(2)}</td>
                        <td>
                            <input type="hidden" name="fabrics[${index}][art_no]" value="${artNo}">
                            <input type="hidden" name="fabrics[${index}][stock_entry_id]" value="${item.stock_entry_id || ''}">
                            <input type="hidden" name="fabrics[${index}][store_category_id]" value="${categoryId}">
                            <input type="hidden" name="fabrics[${index}][stock_total_qty]" class="stock-total-qty-hidden" data-art="${artNo}" value="${totalQty.toFixed(2)}">
                            <div class="input-group input-group-sm">
                                <input type="number" step="0.01" class="form-control text-center fw-bold item-used-input" name="fabrics[${index}][mtr]" data-art="${artNo}" value="${usedStr}">
                                <span class="input-group-text">${item.uom_code || 'MTR'}</span>
                            </div>
                            ${validationErrors[`fabrics.${index}.mtr`] ? `<div class="text-danger small mt-1" style="font-size: 11px;">${validationErrors[`fabrics.${index}.mtr`][0]}</div>` : ''}
                        </td>
                        <td class="text-center item-remaining-qty fw-bold ${remaining < -0.001 ? 'text-danger' : 'text-success'}">${remaining.toFixed(2)}</td>
                        ${(isDhoti || !isFabric) ? `
                        <td class="text-center">
                            <input type="text" class="form-control form-control-sm text-center fw-semibold item-stock-date bg-light" name="fabrics[${index}][stock_date]" data-art="${artNo}" value="${stockDateStr}" placeholder="DD-MM-YYYY" style="min-width: 105px; pointer-events: none; cursor: not-allowed;" readonly>
                            ${validationErrors[`fabrics.${index}.stock_date`] ? `<div class="text-danger small mt-1" style="font-size: 11px;">${validationErrors[`fabrics.${index}.stock_date`][0]}</div>` : ''}
                        </td>` : ''}
                    </tr>
                `;

                if (isDhoti) {
                    $dhotiTbody.append(row);
                } else if (isFabric) {
                    $fabricTbody.append(row);
                } else {
                    $accTbody.append(row);
                }

                const $hiddenMtr = $(`.mtr-input[data-art="${artNo}"]`);
                if ($hiddenMtr.length && $hiddenMtr.attr('type') === 'hidden') {
                    $hiddenMtr.val(usedStr);
                }
            });

            if (fabricIndex === 0) {
                $fabricTbody.append(`<tr><td colspan="5" class="text-center text-muted">No Fabric Items</td></tr>`);
            }
            if (accIndex === 0) {
                $accTbody.append(`<tr><td colspan="6" class="text-center text-muted">No Accessories Items</td></tr>`);
            }
            if (dhotiIndex === 0) {
                $dhotiTbody.append(`<tr><td colspan="6" class="text-center text-muted">No Dhoti Items</td></tr>`);
            }
        }

        $(document).on('change', '.item-stock-date', function() {
            const $input = $(this);
            const $row = $input.closest('tr');
            const artNo = $input.data('art');
            const dateStr = ($input.val() || '').trim();
            const parts = dateStr.split('-');
            if (parts.length !== 3) return;

            const targetYmd = `${parts[2]}-${parts[1]}-${parts[0]}`;
            const batches = $row.data('batches') || [];
            const alreadyIssued = parseFloat($row.data('already-issued')) || 0;

            if (Array.isArray(batches) && batches.length > 0) {
                let batchAvail = 0;
                batches.forEach(b => {
                    if (!b.stock_date || b.stock_date <= targetYmd) {
                        batchAvail += (parseFloat(b.available) || 0);
                    }
                });
                const newTotal = batchAvail + alreadyIssued;
                $row.find('.item-total-qty').text(newTotal.toFixed(2));
                $row.find('.stock-total-qty-hidden').val(newTotal.toFixed(2));
                $(`.total-qty-hidden[data-art="${artNo}"]`).val(newTotal.toFixed(2));
                $row.find('.item-used-input').trigger('input');
            }
        });

        $(document).on('input', '.item-used-input', function() {
            const $input = $(this);
            const $row = $input.closest('tr');
            const artNo = $input.data('art');
            const total = parseFloat($row.find('.item-total-qty').text()) || 0;
            const used = parseFloat($input.val()) || 0;
            let remaining = total - used;
            if (Math.abs(remaining) < 0.001) remaining = 0;

            const $remainingCell = $row.find('.item-remaining-qty');
            $remainingCell.text(remaining.toFixed(2));

            if (remaining < -0.001) {
                $remainingCell.removeClass('text-success').addClass('text-danger');
                $input.addClass('border-danger');
                if (!$row.find('.qty-error-msg').length) {
                    $input.parent().after('<small class="text-danger qty-error-msg d-block mt-1" style="font-size: 10px;">Used Qty cannot exceed Total Qty</small>');
                }
            } else {
                $remainingCell.removeClass('text-danger').addClass('text-success');
                $input.removeClass('border-danger');
                $row.find('.qty-error-msg').remove();
            }

            $(`.mtr-input[data-art="${artNo}"]`).val(used.toFixed(2)).trigger('change');
            $(`.used-qty-hidden[data-art="${artNo}"]`).val(used.toFixed(2));
            $(`.remaining-qty-hidden[data-art="${artNo}"]`).val(remaining.toFixed(2));
        });

        $(document).on('click', '.sync-mtr-btn', function() {
            const art = $(this).data('art');
            const reqVal = parseFloat($(`.requirement-display[data-art="${art}"] .req-val`).text());
            if (!isNaN(reqVal) && reqVal > 0) {
                $(`.mtr-input[data-art="${art}"]`).val(reqVal.toFixed(2)).trigger('input');
            }
        });

        $(document).on('input', '.mtr-input', function() {
            const $input = $(this);
            const artNo = $input.data('art');
            const val = parseFloat($input.val()) || 0;

            const $itemInput = $(`.item-used-input[data-art="${artNo}"]`);
            if ($itemInput.length && parseFloat($itemInput.val()) !== val) {
                $itemInput.val(val.toFixed(2)).trigger('input');
            }
        });

        function applyCanvasLogic() {
            let isCanvas = isCanvasMode();
            
            if (isCanvas) {
                $('.in-out-row, .n-patti-row').hide();
                // Auto-fill Issue Store and Receipt Store to Accessories Store
                let $accIssueOption = $('#issue_store option').filter(function() {
                    let txt = $(this).text().toUpperCase().trim();
                    return txt.includes('ACCESSORIES') || txt.includes('ACCESSORY');
                });
                if ($accIssueOption.length > 0) {
                    let currentVal = $('#issue_store').val();
                    let currentText = ($('#issue_store option:selected').text() || '').toUpperCase();
                    if (!currentVal || (!currentText.includes('ACCESSORIES') && !currentText.includes('ACCESSORY'))) {
                        $('#issue_store').val($accIssueOption.first().val()).trigger('change');
                    }
                }

                let $accReceiptOption = $('#receipt_store_id option').filter(function() {
                    let txt = $(this).text().toUpperCase().trim();
                    return txt.includes('ACCESSORIES') || txt.includes('ACCESSORY');
                });
                if ($accReceiptOption.length > 0) {
                    let currentVal = $('#receipt_store_id').val();
                    let currentText = ($('#receipt_store_id option:selected').text() || '').toUpperCase();
                    if (!currentVal || (!currentText.includes('ACCESSORIES') && !currentText.includes('ACCESSORY'))) {
                        $('#receipt_store_id').val($accReceiptOption.first().val()).trigger('change');
                    }
                }

                // Production Stages
                $('#production-stages-table tbody tr').each(function() {
                    let $row = $(this);
                    let stageText = $row.find('.stage-select option:selected').text().toUpperCase();
                    if(stageText && stageText.trim() !== '' && !stageText.includes('CUTTING')) {
                        $row.remove();
                    }
                });
                
                if($('#production-stages-table tbody tr').length === 0 && typeof window.addStageRow === 'function') {
                    window.addStageRow();
                    setTimeout(() => {
                        let $lastRow = $('#production-stages-table tbody tr').last();
                        let $stageSelect = $lastRow.find('.stage-select');
                        $stageSelect.find('option').filter(function() {
                            return $(this).text().toUpperCase().includes('CUTTING');
                        }).prop('selected', true).trigger('change');
                    }, 200);
                } else if ($('#production-stages-table tbody tr').length === 0) {
                     $('#add-stage-row').click();
                     setTimeout(() => {
                        let $lastRow = $('#production-stages-table tbody tr').last();
                        let $stageSelect = $lastRow.find('.stage-select');
                        $stageSelect.find('option').filter(function() {
                            return $(this).text().toUpperCase().includes('CUTTING');
                        }).prop('selected', true).trigger('change');
                    }, 200);
                }
                
                $('#add-stage-row').hide();
                
                $('#cutting-size-table tr.qty-hs-row').hide();
                $('#cutting-size-table tr.qty-fs-row td:first').html('<strong>QUANTITY</strong>');
                $('select[name="sleeve_types[]"]').closest('.col-md-6').hide();
                
                $('#sleeve-instance-manager').hide();
                let needsRender = false;
                if (typeof sleeveInstances !== 'undefined' && sleeveInstances.length === 0) {
                     sleeveInstances.push({ id: 1, type: 'fs' });
                     updateSleeveJson();
                     needsRender = true;
                }
                if (typeof renderSleeveInstanceList === 'function') renderSleeveInstanceList();
                if (needsRender && typeof renderCuttingSizeTable === 'function') {
                    renderCuttingSizeTable(currentSizes, currentRatios);
                }
                $('#cutting-size-table tr.qty-fs-row td:first').html('<strong>QUANTITY</strong>');
                $('#cutting-size-table-wrapper').show();
                
                $('#production-stages-table thead th').each(function() {
                    $(this).html($(this).html().replace(' *', ''));
                });
            } else {
                $('.in-out-row, .n-patti-row').show();
                $('#add-stage-row').show();
                $('#cutting-size-table tr.qty-hs-row').show();
                $('#cutting-size-table tr.qty-fs-row td:first').html('<strong>QTY - F/S</strong>');
                $('#process_group_display').closest('.col-md-6').show();
                $('select[name="sleeve_types[]"]').closest('.col-md-6').show();
                $('#sleeve-instance-manager').show();
                
                $('#production-stages-table thead th').each(function() {
                    let text = $(this).text().trim();
                    if (['STAGE', 'ISSUE UNIT (PLANT)', 'RATE', 'ISSUE DATE', 'DEADLINE DATE'].includes(text) && !text.includes('*')) {
                        $(this).html(text + ' *');
                    }
                });
            }
        }
        
        $(document).on('change', '#brand, #brand_id', function() {
            applyCanvasLogic();
            if (typeof renderFabricDetails === 'function') {
                renderFabricDetails();
            }
            renderCuttingSizeTable(currentSizes, currentRatios);
            syncMatrixWithMasterTable(true);
        });

        $('#purchase_order_id, #service_provider_id, #fit_id, #patti_type_id, #collar_type_id, #cuff_type_id, #pocket_type_id, #bottom_cut_id, #season_id').on('change', function() {
            // debouncedUpdateItemName();
        });

        $(document).on('change', '#width', function() {
            let commonWidth = $(this).val();
            $('.width-input').val(commonWidth).trigger('change');
        });

        // debouncedUpdateItemName();
        applyCanvasLogic();
        
        setTimeout(applyCanvasLogic, 500);
        $(document).on('keypress', '.stage-rate, #production-stages-table input[type="number"], .qty-input, .mtr-input, .lay-mark-table input[type="number"]', function (e) {
            if (e.which === 45 || e.which === 43) {
                e.preventDefault();
            }
        });
        $(document).on('input paste keyup change', '.stage-rate, #production-stages-table input[type="number"], .qty-input, .mtr-input, .lay-mark-table input[type="number"]', function () {
            var val = $(this).val();
            if (val !== '' && (parseFloat(val) < 0 || String(val).indexOf('-') !== -1)) {
                $(this).val(0);
            }
        });
        $(document).on('keydown', '.stage-rate, #production-stages-table input[type="number"], .qty-input, .mtr-input, .lay-mark-table input[type="number"]', function (e) {
            if (e.which === 40) { 
                var val = parseFloat($(this).val()) || 0;
                if (val <= 0) {
                    $(this).val(0);
                    e.preventDefault();
                }
            }
        });

        @if(isset($isRestrictedEdit) && $isRestrictedEdit)

        setTimeout(() => {
            var assignTaskStates = [];
            $('.assign-task-btn').each(function() {
                assignTaskStates.push($(this).is(':disabled'));
            });

            $('form#job-card-form').find('input, select, textarea, button').prop('disabled', true);
            $('form#job-card-form').find('input[type="file"]').prop('disabled', true);
            $('form#job-card-form').find('input[type="hidden"]').prop('disabled', false);
            
            $('#production-stages-table').find('input, select, textarea, button').prop('disabled', false);
            $('#production-stages-table-wrapper').find('input, select, textarea, button').prop('disabled', false);
            
            $('#job-card-form button[type="submit"]').prop('disabled', false);
            $('#add-stage-row').prop('disabled', false);
            
            $('.assign-task-btn').each(function(index) {
                $(this).prop('disabled', assignTaskStates[index]);
            });
            
            $('#fetch-fabric-btn, #add-size, #add-fabric-btn, #add-sleeve-btn, .sync-mtr-btn').hide();
            $('.btn-danger:not(#production-stages-table .btn-danger)').hide();
            $('.remove-row:not(#production-stages-table .remove-row)').hide();
            
            $('select').not('#production-stages-table select').each(function() {
                if ($(this).data('select2')) {
                    $(this).prop('disabled', true);
                }
            });
        }, 800);
        @endif
    });
</script>

<style>
    input::-webkit-outer-spin-button,
    input::-webkit-inner-spin-button {
        -webkit-appearance: none;
        margin: 0;
    }
    input[type=number] {
        -moz-appearance: textfield;
    }

    .ui-autocomplete {
        max-height: 250px;
        overflow-y: auto;
        overflow-x: hidden;
        z-index: 1050;
        box-shadow: 0 4px 15px rgba(0,0,0,0.1) !important;
        border: 1px solid #dee2e6 !important;
        border-radius: 6px !important;
        background: white !important;
        padding: 8px 0 !important;
    }

    .ui-menu-item {
        margin: 0 !important;
        padding: 0 !important;
    }

    .ui-menu-item .ui-menu-item-wrapper {
        padding: 0 !important;
        border: none !important;
    }

    .ui-menu-item .ui-menu-item-wrapper.ui-state-active {
        background: transparent !important;
        color: inherit !important;
        border: none !important;
    }

    .autocomplete-custom-item {
        background: #ffffff !important;
        border: 1px solid #e0e0e0 !important;
    }

    .ui-state-active .autocomplete-custom-item, .autocomplete-custom-item:hover {
        background-color: #f0f2f5 !important;
        border-color: #c0c0c0 !important;
    }
</style>
@endsection

<style>
#production-stages-table th {
    font-size: 11.5px !important;
    letter-spacing: 0.5px;
}

#production-stages-table select,
#production-stages-table .form-select,
#production-stages-table input,
#production-stages-table .form-control,
#production-stages-table textarea {
    font-size: 12.5px !important;
    font-weight: 400 !important;
}

#production-stages-table select.form-select {
    padding: 0.375rem 1.75rem 0.375rem 0.75rem !important;
    height: 38px !important;
    font-size: 12.5px !important;
}

#production-stages-table input.form-control {
    padding: 0.375rem 0.75rem !important;
    height: 38px !important;
    font-size: 12.5px !important;
}

#production-stages-table textarea.form-control {
    font-size: 12.5px !important;
}

.stage-row-locked input[readonly],
.stage-row-locked select[disabled],
.stage-row-locked textarea[readonly] {
    background-color: #e9ecef !important;
    cursor: not-allowed !important;
    font-size: 12.5px !important;
    color: #495057 !important;
}
</style>

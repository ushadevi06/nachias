@extends('layouts.common')
@section('title', ($invoice ? 'Edit' : 'Add') . ' Sales Invoice - ' . env('WEBSITE_NAME'))
@section('styles')
<style>
    input[type="number"]::-webkit-outer-spin-button,
    input[type="number"]::-webkit-inner-spin-button {
        -webkit-appearance: none;
        margin: 0;
    }
    input[type="number"] {
        -moz-appearance: textfield;
    }
    .ui-autocomplete {
        z-index: 10000 !important;
        max-height: 320px;
        overflow-y: auto;
        overflow-x: hidden;
        border-radius: 6px !important;
        box-shadow: 0 4px 18px rgba(0, 0, 0, 0.1) !important;
        border: 1px solid #d9d8e3 !important;
        padding: 4px !important;
        background: #ffffff !important;
    }
    .ui-autocomplete::-webkit-scrollbar {
        width: 6px;
    }
    .ui-autocomplete::-webkit-scrollbar-track {
        background: #f8f9fa;
    }
    .ui-autocomplete::-webkit-scrollbar-thumb {
        background: #d0d2de;
        border-radius: 4px;
    }
    .ui-menu-item {
        list-style: none;
        margin: 2px 0;
    }
    .ui-menu-item .ui-menu-item-wrapper {
        padding: 7px 12px !important;
        font-size: 13.5px;
        font-weight: 500;
        color: #5d596c !important;
        border-radius: 6px !important;
        transition: none;
        cursor: pointer;
        display: block;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        border: none !important;
    }
    .open-order-search-item .search-item-balance {
        top: auto !important;
        bottom: 4px !important;
        right: 12px !important;
        transform: none !important;
        padding: 2px 8px !important;
        font-size: 0.78em !important;
        line-height: 1.2;
    }
    .ui-menu-item .ui-menu-item-wrapper.ui-state-active,
    .ui-menu-item .ui-menu-item-wrapper:hover {
        background-color: #7367f0 !important;
        color: #ffffff !important;
        margin: 0 !important;
        border: none !important;
    }
</style>
@endsection
@section('content')
    <div class="container-xxl section-padding">
        <div class="row">
            <div class="col-lg-12">
                <div class="col-lg-12">
                    @include('flash_messages')

                    @php
                        $isInvoiceLocked = isset($invoice) && $invoice->is_locked_for_edit;
                        $isBooked = isset($invoice) && $invoice->is_booked;
                    @endphp

                    @if ($isInvoiceLocked)
                        <div class="alert alert-warning py-3 px-3 d-flex align-items-center mb-3 shadow-sm border-warning" role="alert" style="border-left: 5px solid #ff9f43 !important;">
                            <i class="ri-lock-2-line fs-3 me-3 text-warning"></i>
                            <div>
                                @if ($invoice->einvoice_status === 'generated')
                                    <h6 class="alert-heading mb-1 text-dark fw-bold">E-Invoice Generated (Locked in Readonly Mode)</h6>
                                    <div class="small text-muted">This invoice has an active E-Invoice (IRN) and is locked in readonly mode.</div>
                                @elseif ($isBooked)
                                    <h6 class="alert-heading mb-1 text-dark fw-bold">LR Booked / Out for Delivery (Locked in Readonly Mode)</h6>
                                    <div class="small text-muted">Transport LR (<strong>{{ $invoice->lr_no ?: 'Booked' }}</strong>) has already been recorded and dispatch notification sent. This invoice is locked in readonly mode and cannot be edited.</div>
                                @else
                                    <h6 class="alert-heading mb-1 text-dark fw-bold">Dispatched (Locked in Readonly Mode)</h6>
                                    <div class="small text-muted">This invoice has already been dispatched and is locked in readonly mode.</div>
                                @endif
                            </div>
                        </div>
                    @endif

                    @if (session('stock_alert'))
                        <div class="alert alert-danger alert-dismissible py-2 px-3 d-flex align-items-center mb-3 shadow-sm border-danger"
                            role="alert">
                            <i class="ri-error-warning-line fs-4 me-3 text-danger"></i>
                            <div>
                                <strong class="text-danger">Stock Alert:</strong> {{ session('stock_alert') }}
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    @endif
                </div>
                <form action="{{ isset($invoice) ? url('sales_invoices/add/' . $invoice->id) : url('sales_invoices/add') }}"
                    method="POST" class="common-form" enctype="multipart/form-data" novalidate>
                    @csrf
                    <div id="top-pdf-fields-container"></div>
                    <div class="card mb-4">
                        <div class="card-body">
                            <div class="card-header-box">
                                <h4>{{ $invoice ? 'Edit' : 'Add' }} Sales Invoice</h4>
                            </div>
                            <div class="row g-4">
                                @php
                                    $rawOldStoreIds = old('store_ids');
                                    if (is_array($rawOldStoreIds) && !empty($rawOldStoreIds)) {
                                        $selectedStoreIds = array_values(array_unique(array_filter(array_map('intval', $rawOldStoreIds))));
                                    } elseif (old('store_id')) {
                                        $selectedStoreIds = [(int) old('store_id')];
                                    } elseif (isset($invoice)) {
                                        $selectedStoreIds = $invoice->effective_store_ids ?: [3];
                                    } else {
                                        $selectedStoreIds = [3];
                                    }
                                    $primaryStoreId = $selectedStoreIds[0] ?? 3;
                                    $initialStoreGroup = \App\Models\SalesInvoice::isRawMaterialOrScrapStore($primaryStoreId) ? 'rm' : 'fg';
                                @endphp
                                <div class="col-md-6 col-xl-4" id="store_container">
                                    <div class="d-flex align-items-center justify-content-between mb-1">
                                        <span class="small fw-semibold text-muted">Store Category</span>
                                        <div class="btn-group btn-group-sm" role="group" aria-label="Store Category">
                                            <input type="radio" class="btn-check" name="store_category_group" id="store_group_fg" value="fg" {{ $initialStoreGroup === 'fg' ? 'checked' : '' }} autocomplete="off">
                                            <label class="btn btn-outline-primary py-0 px-2" for="store_group_fg" style="font-size: 11px;">Finished Goods</label>
                                            <input type="radio" class="btn-check" name="store_category_group" id="store_group_rm" value="rm" {{ $initialStoreGroup === 'rm' ? 'checked' : '' }} autocomplete="off">
                                            <label class="btn btn-outline-info py-0 px-2" for="store_group_rm" style="font-size: 11px;">Raw Material / Scrap</label>
                                        </div>
                                    </div>
                                    <input type="hidden" name="store_id" id="primary_store_id" value="{{ $primaryStoreId }}">
                                    <div class="form-floating form-floating-outline">
                                        <select id="store_id" name="store_ids[]" class="select2 form-select @error('store_ids') is-invalid @enderror @error('store_id') is-invalid @enderror"
                                            multiple data-placeholder="Select Store(s)">
                                            @foreach ($stores as $store)
                                                @php
                                                    $isRmOpt = \App\Models\SalesInvoice::isRawMaterialOrScrapStore($store);
                                                    $optGroup = $isRmOpt ? 'rm' : 'fg';
                                                    $isOptSelected = in_array((int)$store->id, $selectedStoreIds, true);
                                                @endphp
                                                <option value="{{ $store->id }}"
                                                    data-group="{{ $optGroup }}"
                                                    {{ $isOptSelected ? 'selected' : '' }}>
                                                    {{ $store->store_type_name }}</option>
                                            @endforeach
                                        </select>
                                        <label for="store_id">Store(s) <span class="text-danger">*</span></label>
                                        @error('store_ids')
                                            <div class="text-danger small mt-1">{{ $message }}</div>
                                        @enderror
                                        @error('store_id')
                                            <div class="text-danger small mt-1">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                                <div class="col-md-6 col-xl-3">
                                    <div class="form-floating form-floating-outline">
                                        <input type="text"
                                            class="form-control form-control @error('inv_date') is-invalid @enderror"
                                            id="inv_date" name="inv_date" placeholder="Enter Invoice Date"
                                            value="{{ old('inv_date', isset($invoice) ? $invoice->inv_date->format('d-m-Y') : date('d-m-Y')) }}"
                                            readonly style="background-color: #f8f9fa;" />
                                        <label for="inv_date">Invoice Date <span class="text-danger">*</span> </label>
                                        @error('inv_date')
                                            <div class="text-danger small mt-1">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                                <div class="col-md-6 col-xl-3">
                                    <div class="form-floating form-floating-outline">
                                        <input type="text"
                                            class="form-control flatpickr-date @error('tran_doc_date') is-invalid @enderror"
                                            id="tran_doc_date" name="tran_doc_date" placeholder="Enter Dispatched Date"
                                            value="{{ old('tran_doc_date', isset($invoice) && $invoice->tran_doc_date ? \Carbon\Carbon::parse($invoice->tran_doc_date)->format('d-m-Y') : date('d-m-Y')) }}" />
                                        <label for="tran_doc_date">Dispatched Date <span class="text-danger">*</span></label>
                                        @error('tran_doc_date')
                                            <div class="text-danger small mt-1">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                                <div class="col-md-6 col-xl-3">
                                    <div class="form-floating form-floating-outline">
                                        <input type="text" class="form-control @error('inv_no') is-invalid @enderror"
                                            id="inv_no" placeholder="Enter Invoice No" name="inv_no"
                                            value="{{ old('inv_no', isset($invoice) ? $invoice->inv_no : '') }}" readonly>
                                        <input type="hidden" name="is_manual_inv_no" id="is_manual_inv_no"
                                            value="{{ old('is_manual_inv_no', '0') }}">
                                        <label for="inv_no">Invoice No. <span class="text-danger">*</span> </label>
                                        @error('inv_no')
                                            <div class="text-danger small mt-1">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                                <div class="col-md-6 col-xl-4" id="customer_container">
                                    <div class="form-floating form-floating-outline position-relative">
                                        @php
                                            $initialCustomerName = '';
                                            $initialCustomerId = old('customer_id', isset($invoice) ? $invoice->customer_id : '');
                                            if ($initialCustomerId) {
                                                $initCust = (isset($invoice) && $invoice->customer && $invoice->customer->id == $initialCustomerId)
                                                    ? $invoice->customer
                                                    : \App\Models\Customer::with('city')->find($initialCustomerId);
                                                if ($initCust) {
                                                    $cityName = $initCust->city->city_name ?? ($initCust->place->place_name ?? '');
                                                    $codeStr = $initCust->code ? " ({$initCust->code})" : "";
                                                    $locationStr = $cityName ? " - {$cityName}" : "";
                                                    $initialCustomerName = "{$initCust->name}{$codeStr}{$locationStr}";
                                                }
                                            }
                                        @endphp
                                        <input type="text"
                                            id="customer_search"
                                            class="form-control @error('customer_id') is-invalid @enderror"
                                            placeholder="Type Customer Name, Code, City..."
                                            value="{{ $initialCustomerName }}"
                                            autocomplete="off"
                                            style="padding-right: 38px;"
                                            {{ $isInvoiceLocked ? 'readonly' : '' }}>
                                        
                                        <input type="hidden" name="customer_id" id="customer_id" value="{{ $initialCustomerId }}">
                                        <label for="customer_search">Customer <span class="text-danger">*</span></label>
                                        
                                        @if (!$isInvoiceLocked)
                                            <button type="button" id="clear_customer_btn" class="btn p-0 text-muted position-absolute d-flex align-items-center justify-content-center" style="right: 10px; top: 50%; transform: translateY(-50%); border: none; background: transparent; width: 26px; height: 26px; z-index: 5; cursor: pointer; {{ empty($initialCustomerId) ? 'display: none;' : '' }}" title="Clear Customer">
                                                <i class="ri ri-close-circle-fill text-secondary fs-5" style="font-size: 20px; transition: color 0.2s;"></i>
                                            </button>
                                        @endif
                                        
                                        @error('customer_id')
                                            <div class="text-danger small mt-1">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                                <div class="col-md-6 col-xl-4" id="brand_container">
                                    <div class="form-floating form-floating-outline">
                                        <select id="brand_id" name="brand_id"
                                            class="select2 form-select @error('brand_id') is-invalid @enderror"
                                            data-placeholder="Select Brand"
                                            {{ isset($invoice) ? 'disabled' : '' }}>
                                            <option value="">Select Brand</option>
                                            @foreach ($brands as $brand)
                                                <option value="{{ $brand->id }}"
                                                    {{ old('brand_id', isset($invoice) ? $invoice->brand_id : '') == $brand->id ? 'selected' : '' }}>
                                                    {{ $brand->brand_name }} ({{ $brand->code }})</option>
                                            @endforeach
                                        </select>
                                        @if (isset($invoice))
                                            <input type="hidden" name="brand_id" value="{{ $invoice->brand_id }}">
                                        @endif
                                        <label for="brand_id">Brand <span class="text-danger" id="brand_required_star">*</span></label>
                                        @error('brand_id')
                                            <div class="text-danger small mt-1">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                                <div class="col-md-6 col-xl-4" id="so_container">
                                    <div class="form-floating form-floating-outline">
                                        <select id="so_ids" name="so_ids[]"
                                            class="select2 form-select @error('so_ids') is-invalid @enderror" multiple
                                            data-placeholder="Select Sales Orders"
                                            {{ $isInvoiceLocked ? 'disabled' : '' }}>
                                            @foreach ($saleOrders as $so)
                                                <option value="{{ $so->id }}"
                                                    {{ is_array(old('so_ids', isset($invoice) && $invoice->so_ids ? (json_decode($invoice->so_ids, true) ?: []) : [])) && in_array($so->id, old('so_ids', isset($invoice) && $invoice->so_ids ? (json_decode($invoice->so_ids, true) ?: []) : [])) ? 'selected' : '' }}>
                                                    {{ $so->so_no }}</option>
                                            @endforeach
                                        </select>
                                        @if ($isInvoiceLocked)
                                            @foreach (old('so_ids', isset($invoice) && $invoice->so_ids ? (json_decode($invoice->so_ids, true) ?: []) : []) as $soId)
                                                <input type="hidden" name="so_ids[]" value="{{ $soId }}">
                                            @endforeach
                                        @endif
                                        <label for="so_ids">Sales Order <span class="text-danger" id="so_required_star">*</span></label>
                                        @error('so_ids')
                                            <div class="text-danger small mt-1">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                                <div class="col-md-6 col-xl-4">
                                    <div class="form-floating form-floating-outline">
                                        <textarea class="form-control @error('delivery_address') is-invalid @enderror" id="address" name="delivery_address" placeholder="Enter Delivery Address" readonly>{{ old('delivery_address', isset($invoice) ? $invoice->delivery_address : '') }}</textarea>
                                        <label for="address">Delivery Address <span class="text-danger">*</span></label>
                                        @error('delivery_address')
                                            <div class="text-danger small mt-1">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                                <div class="col-md-6 col-xl-4">
                                    <div class="form-floating form-floating-outline">
                                        <textarea class="form-control" id="remarks" name="remarks" placeholder="Enter Remarks">{{ old('remarks', isset($invoice) ? $invoice->remarks : '') }}</textarea>
                                        <label for="remarks">Remarks</label>
                                    </div>
                                </div>
                                <div class="col-md-6 col-xl-4" id="agent_container" style="{{ \App\Models\SalesInvoice::isRawMaterialOrScrapStore(old('store_id', isset($invoice) ? $invoice->store_id : 3)) ? 'display: none;' : '' }}">
                                    <div class="form-floating form-floating-outline">
                                        <select id="agent_id" name="agent_id" class="select2 form-select"
                                            data-placeholder="Select Sales Executive">
                                            <option value="">Select Sales Executive</option>
                                            @foreach ($sales_agent as $agent)
                                                <option value="{{ $agent->id }}"
                                                    {{ old('agent_id', isset($invoice) ? $invoice->agent_id : '') == $agent->id ? 'selected' : '' }}>
                                                    {{ $agent->name }}({{ $agent->code }})</option>
                                            @endforeach
                                        </select>
                                        <label for="agent_id">Sales Executive</label>
                                    </div>
                                </div>
                                <div class="col-md-6 col-xl-4">
                                    <div class="form-floating form-floating-outline">
                                        <input type="number" min="0" step="1"
                                            class="form-control @error('no_of_box') is-invalid @enderror" id="no_of_box"
                                            name="no_of_box" placeholder="No Of Box"
                                            value="{{ old('no_of_box', isset($invoice) ? $invoice->no_of_box : '1') }}">
                                        <label for="no_of_box">No of Box</label>
                                        @error('no_of_box')
                                            <div class="text-danger small mt-1">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                                <div class="col-md-6 col-xl-4" id="hsn_container">
                                    <div class="form-floating form-floating-outline">
                                        <input type="text" class="form-control @error('hsn_sac') is-invalid @enderror"
                                            id="hsn_sac" name="hsn_sac" placeholder="HSN Code"
                                            value="{{ old('hsn_sac', isset($invoice) ? $invoice->hsn_sac : '62053000') }}">
                                        <label for="hsn_sac">HSN Code <span class="text-danger">*</span></label>
                                        @error('hsn_sac')
                                            <div class="text-danger small mt-1">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="card mb-4">
                        <div class="card-body">
                            <div class="card-header-box d-flex justify-content-between align-items-center">
                                <div>
                                    <h5>Item Details *</h5>
                                    @error('items')
                                        <div class="text-danger small mb-2">{{ $message }}</div>
                                    @enderror
                                </div>
                                @if (!$isInvoiceLocked)
                                    <button type="button" class="btn btn-primary btn-sm" id="btn_toggle_open_order">
                                        <i class="ri ri-add-line"></i> Add Open Order Items
                                    </button>
                                @endif
                            </div>

                            <div class="row mb-4" id="store_stock_search_section" style="display: none;">
                                <div class="col-md-7">
                                    <div class="form-floating form-floating-outline position-relative">
                                        <input type="text" id="store_stock_search_input" class="form-control border-primary"
                                            placeholder="Type raw material name or art no to search..." autocomplete="off"
                                            style="border-width: 2px;">
                                        <label for="store_stock_search_input" class="text-primary fw-bold">
                                            <i class="ri ri-search-line me-1"></i> Search Store Stock Items
                                        </label>
                                    </div>
                                    <small class="text-muted ps-1"><i class="ri ri-information-line"></i> Type stock item name or Art No. to search and select from the autocomplete list.</small>
                                </div>
                                <div class="col-md-5 d-flex justify-content-end align-items-center">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="fw-medium">Total Qty:</span>
                                        <span class="fw-bold" id="rm_item_details_total_qty">0.00</span>
                                    </div>
                                </div>
                            </div>

                            @if (!$isInvoiceLocked)
                                <div class="row mb-4" id="barcode_scan_section">
                                    <div class="col-md-6 text-center">
                                        <div class="input-group mb-2 mx-auto">
                                            <div class="form-floating form-floating-outline flex-grow-1">
                                                <input type="text" id="barcode_scanner"
                                                    class="form-control border-primary" placeholder="Scan Barcode"
                                                    autocomplete="off"
                                                    style="border-width: 2px; border-right: none; border-top-right-radius: 0; border-bottom-right-radius: 0;">
                                                <label for="barcode_scanner" class="text-primary fw-bold">SCAN
                                                    BARCODE</label>
                                            </div>
                                            <button class="btn btn-outline-primary px-4" type="button"
                                                id="btn_camera_scan"
                                                style="border-width: 2px; border-left: none; border-top-left-radius: 0; border-bottom-left-radius: 0;">
                                                <i class="ri ri-camera-line me-1"></i> CAMERA
                                            </button>
                                        </div>
                                        <div id="reader" class="rounded overflow-hidden mb-3 mx-auto" style="display: none; width: 100%; border: 1px solid #00bcd4;"></div>
                                        <div id="scan_alert" class="alert alert-danger mt-3 mx-auto" style="display: none; max-width: 500px; text-align: left;">
                                            <span id="scan_msg"></span>
                                        </div>
                                    </div>
                                    <div class="col-md-6 d-flex justify-content-end align-items-center">
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="fw-medium">Total Qty:</span>
                                            <span class="fw-bold" id="item_details_total_qty">0.00</span>
                                        </div>
                                    </div>
                                </div>
                            @endif

                            <div class="table-responsive">
                                <div class="art-no-filter-row art-no-filter-row--items mt-3 mb-2" id="art_no_filter_container">
                                    <div class="form-floating form-floating-outline art-no-filter-row--open-orders-items">
                                        <input type="text" id="art_no_filter" class="form-control art-no-filter-input" placeholder="Search by Art No or Size">
                                        <label for="art_no_filter">Search By Art No / Size</label>
                                    </div>
                                </div>
                                <table class="table">
                                    <thead id="fg_table_header">
                                        <tr>
                                            <th style="width: 5%;">S.No.</th>
                                            <th style="width: 20%;">Stock Item</th>
                                            <th style="width: 10%;">Color</th>
                                            <th style="width: 10%;">Art No</th>
                                            <th style="width: 8%;">UOM</th>
                                            <th style="width: 8%;">Size</th>
                                            <th style="width: 8%;">Quantity *</th>
                                            <th style="width: 10%;">MRP</th>
                                            <th style="width: 10%;">Price *</th>
                                            <th style="width: 12%;">Amount *</th>
                                            <th style="width: 5%;">Action</th>
                                        </tr>
                                    </thead>
                                    <thead id="rm_table_header" style="display: none;">
                                        <tr>
                                            <th style="width: 5%;">S.No.</th>
                                            <th style="width: 22%;">Stock Item</th>
                                            <th class="rm-style-col" style="width: 12%;">Style</th>
                                            <th class="rm-art-col" style="width: 12%;">Art No</th>
                                            <th style="width: 8%;">UOM</th>
                                            <th style="width: 10%;">HSN Code *</th>
                                            <th style="width: 10%;">Quantity *</th>
                                            <th style="width: 10%;">Price *</th>
                                            <th style="width: 10%;">Amount *</th>
                                            <th style="width: 5%;">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody id="item-rows">
                                        @php
                                            $isCurrentRawMaterialStore = ($initialStoreGroup === 'rm');
                                            $items = old('items');
                                            if (!$items && isset($invoice)) {
                                                $items = $invoice->items
                                                    ->map(function ($item) use ($invoice) {
                                                        $brandName = '';
                                                        $itemName = '';
                                                        $sleeveType = $item->sleeve_type;

                                                        if ($item->item) {
                                                             if ($item->item->brand) {
                                                                $brandName = $item->item->brand->brand_name;
                                                            } elseif ($item->brandCategory) {
                                                                $brandName = $item->brandCategory->name;
                                                            }

                                                            if ($item->item->style) {
                                                                $itemName = $item->item->style->style_name;
                                                            } else {
                                                                $itemName = $item->item->name;
                                                            }
                                                        } elseif ($item->stockEntryItem) {
                                                            if ($item->stockEntryItem->rawMaterial) {
                                                                $itemName = $item->stockEntryItem->rawMaterial->name;
                                                                $brandName = $item->stockEntryItem->rawMaterial->name;
                                                            } elseif ($item->stockEntryItem->item) {
                                                                $seItem = $item->stockEntryItem->item;
                                                                if ($seItem->brand) {
                                                                    $brandName = $seItem->brand->brand_name;
                                                                } elseif ($seItem->brandCategory) {
                                                                    $brandName = $seItem->brandCategory->name;
                                                                }

                                                                if ($seItem->style) {
                                                                    $itemName = $seItem->style->style_name;
                                                                } else {
                                                                    $itemName = $seItem->name;
                                                                }
                                                            } else {
                                                                $brandName = $item->stockEntryItem->finished_item_code;
                                                            }

                                                            if (empty($sleeveType)) {
                                                                $sleeveType = $item->stockEntryItem->sleeve_type;
                                                            }
                                                        }

                                                        if (empty($brandName) && !empty($item->sku)) {
                                                            $seItemBySku = \App\Models\StockEntryItem::where(
                                                                'sku',
                                                                $item->sku,
                                                            )->first();
                                                            if ($seItemBySku) {
                                                                if ($seItemBySku->item && $seItemBySku->item->brand) {
                                                                    $brandName = $seItemBySku->item->brand->brand_name;
                                                                } elseif (
                                                                    $seItemBySku->item &&
                                                                    $seItemBySku->item->brandCategory
                                                                ) {
                                                                    $brandName =
                                                                        $seItemBySku->item->brandCategory->name;
                                                                } else {
                                                                    $brandName = $seItemBySku->finished_item_code;
                                                                }
                                                                if (empty($sleeveType)) {
                                                                    $sleeveType = $seItemBySku->sleeve_type;
                                                                }
                                                            }
                                                        }
                                                        if (empty($brandName) && $item->brandCategory) {
                                                            $brandName = $item->brandCategory->name;
                                                        }
                                                        if (empty($itemName) && !empty($item->art_no)) {
                                                            $itemName = $item->art_no;
                                                        }

                                                        $maxQty = null;
                                                        $soIds = [];
                                                        if (!empty($invoice->so_ids)) {
                                                            $soIds = is_array($invoice->so_ids)
                                                                ? $invoice->so_ids
                                                                : json_decode($invoice->so_ids, true);
                                                        }
                                                        if (empty($soIds) && isset($invoice->so_id)) {
                                                            $soIds = [$invoice->so_id];
                                                        }
                                                        if (!empty($soIds)) {
                                                            $maxQty = \App\Models\SalesOrderItem::whereIn(
                                                                'sale_order_id',
                                                                $soIds,
                                                            )
                                                                ->where(function ($q) use ($item) {
                                                                    if ($item->stock_entry_item_id) {
                                                                        $q->where(
                                                                            'stock_entry_item_id',
                                                                            $item->stock_entry_item_id,
                                                                        );
                                                                    }
                                                                    if ($item->sku) {
                                                                        $q->orWhere('sku', $item->sku);
                                                                    }
                                                                    if (
                                                                        empty($item->stock_entry_item_id) &&
                                                                        empty($item->sku)
                                                                    ) {
                                                                        $q->where('art_no', $item->art_no);
                                                                    }
                                                                })
                                                                ->sum('qty');
                                                        }

                                                        $stockQty = 0;
                                                        if (isset($item->sku) && $item->sku) {
                                                            $mainSkuCandidates = array_filter([$item->sku]);
                                                            if (\Illuminate\Support\Facades\Schema::hasTable('barcode_aliases')) {
                                                                $aliasOld = \Illuminate\Support\Facades\DB::table('barcode_aliases')->where('new_barcode', $item->sku)->pluck('old_barcode')->toArray();
                                                                $aliasNew = \Illuminate\Support\Facades\DB::table('barcode_aliases')->where('old_barcode', $item->sku)->pluck('new_barcode')->toArray();
                                                                $mainSkuCandidates = array_unique(array_merge($mainSkuCandidates, $aliasOld, $aliasNew));
                                                            }
                                                            $stockQtyQuery = \Illuminate\Support\Facades\DB::table(
                                                                'stock_entry_items',
                                                            )
                                                                ->where(function ($q) use ($item, $mainSkuCandidates) {
                                                                    $q->whereIn('sku', $mainSkuCandidates)->orWhereIn('barcode', $mainSkuCandidates);
                                                                    if (!empty($item->art_no) && !empty($item->size)) {
                                                                        $q->orWhere(function($sub) use ($item) {
                                                                            $sub->where('art_no', $item->art_no)->where('size', $item->size);
                                                                        });
                                                                    }
                                                                })
                                                                ->where('stock_type', 'finished_goods')
                                                                ->whereNull('deleted_at');
                                                            if (isset($item->art_no) && $item->art_no) {
                                                                $stockQtyQuery->where('art_no', $item->art_no);
                                                            }
                                                            if (isset($item->size) && $item->size) {
                                                                $stockQtyQuery->where('size', $item->size);
                                                            }
                                                            if (!empty($sleeveType)) {
                                                                $slvUpper = strtoupper(trim($sleeveType));
                                                                if ($slvUpper === 'FS' || $slvUpper === 'F/S' || $slvUpper === 'FULL') {
                                                                    $stockQtyQuery->whereIn('sleeve_type', ['FULL', 'Full', 'F/S', 'Fs', 'Full Sleeve', 'F/S Sleeve', 'FS']);
                                                                } elseif ($slvUpper === 'HS' || $slvUpper === 'H/S' || $slvUpper === 'HALF') {
                                                                    $stockQtyQuery->whereIn('sleeve_type', ['HALF', 'Half', 'H/S', 'Hs', 'Half Sleeve', 'H/S Sleeve', 'HS']);
                                                                } else {
                                                                    $stockQtyQuery->where('sleeve_type', $sleeveType);
                                                                }
                                                            }
                                                            $stockQty =
                                                                $stockQtyQuery->sum(
                                                                    \Illuminate\Support\Facades\DB::raw(
                                                                        'qty_in - COALESCE(qty_out, 0)',
                                                                    ),
                                                                ) ?? 0;
                                                        } elseif (
                                                            isset($item->stock_entry_item_id) &&
                                                            $item->stock_entry_item_id
                                                        ) {
                                                            $stockQty =
                                                                \Illuminate\Support\Facades\DB::table(
                                                                    'stock_entry_items',
                                                                )
                                                                    ->where('id', $item->stock_entry_item_id)
                                                                    ->whereNull('deleted_at')
                                                                    ->value(
                                                                        \Illuminate\Support\Facades\DB::raw(
                                                                            'qty_in - COALESCE(qty_out, 0)',
                                                                        ),
                                                                    ) ?? 0;
                                                        }

                                                        $stockQty += (float) ($item->quantity ?? 0);

                                                        $rowStyleId = null;
                                                        $rowStyleName = '';
                                                        $rowSeItem = $item->stockEntryItem;
                                                        if (!$rowSeItem && !empty($item->stock_entry_item_id)) {
                                                            $rowSeItem = \App\Models\StockEntryItem::with(['style', 'rawMaterial', 'uom'])->find($item->stock_entry_item_id);
                                                        }
                                                        if ($rowSeItem) {
                                                            $rowStyleId = $rowSeItem->style_id;
                                                            if ($rowSeItem->style) {
                                                                $rowStyleName = $rowSeItem->style->style_name;
                                                            }
                                                        }
                                                        if (empty($rowStyleName) && $item->item && $item->item->style) {
                                                            $rowStyleId = $item->item->style_id;
                                                            $rowStyleName = $item->item->style->style_name;
                                                        }
                                                        if (empty($rowStyleName) && !empty($item->art_no)) {
                                                            $matchedSe = \App\Models\StockEntryItem::where('art_no', $item->art_no)->whereNotNull('style_id')->with('style')->first();
                                                            if ($matchedSe && $matchedSe->style) {
                                                                $rowStyleId = $matchedSe->style_id;
                                                                $rowStyleName = $matchedSe->style->style_name;
                                                            }
                                                        }

                                                        return [
                                                            'brand_id' => $item->brand_id ?? null,
                                                            'brand_name' => $brandName ?: '',
                                                            'item_id' => $item->item_id ?? null,
                                                            'item_name' => $itemName ?: '',
                                                            'sleeve_type' => $sleeveType ?: '',
                                                            'color_id' => $item->color_id ?? null,
                                                            'color_name' =>
                                                                $item->api_color ??
                                                                ($item->color ? $item->color->color_name : ''),
                                                            'api_color' => $item->api_color ?? null,
                                                            'size' => $item->size ?? null,
                                                            'size_name' => $item->sizeRatio
                                                                ? $item->sizeRatio->size
                                                                : $item->size ?? '',
                                                            'art_no' => $item->art_no ?? null,
                                                            'style_id' => $rowStyleId,
                                                            'style_name' => $rowStyleName,
                                                            'hsn_sac' => $item->hsn_sac ?? null,
                                                            'uom_id' => $item->uom_id ?? null,
                                                            'uom_code' => ($item->uom ? ($item->uom->uom_code ?: $item->uom->uom_name) : (($item->stockEntryItem && $item->stockEntryItem->uom) ? ($item->stockEntryItem->uom->uom_code ?: $item->stockEntryItem->uom->uom_name) : 'PCS')),
                                                            'quantity' => $item->quantity ?? 0,
                                                            'max_qty' => $maxQty,
                                                            'stock_qty' => (float) $stockQty,
                                                            'rate' => $item->rate ?? 0,
                                                            'mrp' => $item->mrp ?? 0,
                                                            'amount' => $item->amount ?? 0,
                                                            'sku' => $item->sku ?? null,
                                                            'finished_item_code' => $item->stockEntryItem?->finished_item_code ?? ($rowSeItem?->finished_item_code ?? ($item->finished_item_code ?? '')),
                                                            'stock_entry_item_id' => $item->stock_entry_item_id ?? null,
                                                            'store_id' => $item->store_id ?? null,
                                                            'picklist_rack' => $item->picklist_rack ?? null,
                                                            'picked_rack' => $item->picked_rack ?? null,
                                                            'stock_allocations' => $item->stock_allocations ?? null,
                                                            'rack_mismatch_reason' => $item->rack_mismatch_reason ?? null,
                                                            'expected_size' => $item->expected_size ?? null,
                                                            'size_mismatch_reason' => $item->size_mismatch_reason ?? null,
                                                            'is_extra' => $item->is_extra ?? 0,
                                                            'is_open_order' =>
                                                                isset($invoice) &&
                                                                $invoice->salesOrder &&
                                                                $invoice->salesOrder->order_type == 'Open'
                                                                    ? 1
                                                                    : 0,
                                                            'id' => $item->id ?? null,
                                                        ];
                                                    })
                                                    ->toArray();
                                            }
                                        @endphp
                                        @php
                                            $mainItems = [];
                                            $openOrderItems = [];
                                            if ($items) {
                                                foreach ($items as $index => $row) {
                                                    $rowObj = (object) $row;

                                                    if (empty($rowObj->style_name)) {
                                                        if (!empty($rowObj->style_id)) {
                                                            $dbStyle = \App\Models\Style::find($rowObj->style_id);
                                                            if ($dbStyle) {
                                                                $rowObj->style_name = $dbStyle->style_name;
                                                            }
                                                        }
                                                        if (empty($rowObj->style_name) && !empty($rowObj->stock_entry_item_id)) {
                                                            $stockItem = \App\Models\StockEntryItem::with('style')->find($rowObj->stock_entry_item_id);
                                                            if ($stockItem && $stockItem->style) {
                                                                $rowObj->style_name = $stockItem->style->style_name;
                                                                $rowObj->style_id = $stockItem->style_id;
                                                            }
                                                        }
                                                        if (empty($rowObj->style_name) && !empty($rowObj->art_no)) {
                                                            $matchedSe = \App\Models\StockEntryItem::where('art_no', $rowObj->art_no)->whereNotNull('style_id')->with('style')->first();
                                                            if ($matchedSe && $matchedSe->style) {
                                                                $rowObj->style_name = $matchedSe->style->style_name;
                                                                $rowObj->style_id = $matchedSe->style_id;
                                                            }
                                                        }
                                                    }

                                                    if (isset($rowObj->is_extra) && $rowObj->is_extra == 1) {
                                                        if (
                                                            empty($rowObj->brand_name) &&
                                                            !empty($rowObj->stock_entry_item_id)
                                                        ) {
                                                            $stockItem = \App\Models\StockEntryItem::with([
                                                                'brand',
                                                                'item',
                                                                'color',
                                                            ])->find($rowObj->stock_entry_item_id);
                                                            if ($stockItem) {
                                                                $rowObj->finished_item_code =
                                                                    $stockItem->finished_item_code ?? '';
                                                                $rowObj->brand_name =
                                                                    $stockItem->brand->brand_name ??
                                                                    ($stockItem->item->brand->brand_name ?? '');
                                                                $rowObj->item_name = $stockItem->item->name ?? '';
                                                                $rowObj->sleeve_type = $stockItem->sleeve_type ?? '';
                                                                $rowObj->sku = $stockItem->sku ?? '';
                                                                $rowObj->api_color = $stockItem->api_color ?? '';
                                                                $rowObj->color_name =
                                                                    $stockItem->color->color_name ?? '';
                                                                $rowObj->art_no = $stockItem->art_no ?? '';
                                                                $rowObj->size_name =
                                                                    $rowObj->size ?? ($stockItem->size ?? '');
                                                            }
                                                        }
                                                    }

                                                        $rowBrandId = !empty($rowObj->brand_id) && is_numeric($rowObj->brand_id) ? (int)$rowObj->brand_id : null;
                                                        $masterSku = \App\Http\Controllers\FgStockTakingController::resolveMasterBarcode(
                                                            $rowObj->art_no ?? null,
                                                            (string)($rowObj->size_name ?? $rowObj->size ?? ''),
                                                            $rowObj->sleeve_type ?? null,
                                                            $rowBrandId
                                                        );
                                                        if (!empty($masterSku)) {
                                                            $rowObj->sku = $masterSku;
                                                        }

                                                        $isExtraRow = isset($rowObj->is_extra) && $rowObj->is_extra == 1;
                                                        if ($isExtraRow || !$isCurrentRawMaterialStore) {
                                                            // Calculate unified true stock per selected store
                                                            $openArtNo = $rowObj->art_no ?? null;
                                                            $openSize = $rowObj->size_name ?? ($rowObj->size ?? null);
                                                            $openSleeve = $rowObj->sleeve_type ?? null;
                                                            $openSku = $rowObj->sku ?? null;

                                                            $openSkuCandidates = array_filter([$openSku]);
                                                            if (\Illuminate\Support\Facades\Schema::hasTable('barcode_aliases') && !empty($openSku)) {
                                                                $aliasOld = \Illuminate\Support\Facades\DB::table('barcode_aliases')->where('new_barcode', $openSku)->pluck('old_barcode')->toArray();
                                                                $aliasNew = \Illuminate\Support\Facades\DB::table('barcode_aliases')->where('old_barcode', $openSku)->pluck('new_barcode')->toArray();
                                                                $openSkuCandidates = array_unique(array_merge($openSkuCandidates, $aliasOld, $aliasNew));
                                                            }

                                                            $openStockQuery = \Illuminate\Support\Facades\DB::table('stock_entry_items')
                                                                ->where('stock_entry_items.stock_type', 'finished_goods')
                                                                ->whereNull('stock_entry_items.deleted_at');

                                                            if (!empty($openSku)) {
                                                                $openStockQuery->where(function($q) use ($openSkuCandidates, $openArtNo, $openSize) {
                                                                    $q->whereIn('sku', $openSkuCandidates)->orWhereIn('barcode', $openSkuCandidates);
                                                                    if (!empty($openArtNo) && !empty($openSize)) {
                                                                        $q->orWhere(function($sub) use ($openArtNo, $openSize) {
                                                                            $sub->where('art_no', $openArtNo)->where('size', $openSize);
                                                                        });
                                                                    }
                                                                });
                                                            } elseif (!empty($openArtNo)) {
                                                                $openStockQuery->where('art_no', $openArtNo);
                                                            }

                                                            if (!empty($openSize)) {
                                                                $openStockQuery->where('size', $openSize);
                                                            }
                                                            if (!empty($openArtNo)) {
                                                                $openStockQuery->where('art_no', $openArtNo);
                                                            }
                                                            if (!empty($openSleeve)) {
                                                                $slvUpper = strtoupper(trim($openSleeve));
                                                                if ($slvUpper === 'FS' || $slvUpper === 'F/S' || $slvUpper === 'FULL') {
                                                                    $openStockQuery->whereIn('sleeve_type', ['FULL', 'Full', 'F/S', 'Fs', 'Full Sleeve', 'F/S Sleeve', 'FS']);
                                                                } elseif ($slvUpper === 'HS' || $slvUpper === 'H/S' || $slvUpper === 'HALF') {
                                                                    $openStockQuery->whereIn('sleeve_type', ['HALF', 'Half', 'H/S', 'Hs', 'Half Sleeve', 'H/S Sleeve', 'HS']);
                                                                } else {
                                                                    $openStockQuery->where('sleeve_type', $openSleeve);
                                                                }
                                                            }

                                                            $rackBaseQuery = clone $openStockQuery;
                                                            $storeRows = $openStockQuery
                                                                ->select('store_type_id', \Illuminate\Support\Facades\DB::raw('SUM(qty_in - COALESCE(qty_out, 0)) as bal'))
                                                                ->groupBy('store_type_id')
                                                                ->get();
                                                            $rowStoreStock = [];
                                                            foreach ($selectedStoreIds as $sid) {
                                                                $rowStoreStock[(string)$sid] = 0.0;
                                                            }
                                                            foreach ($storeRows as $sr) {
                                                                $sidKey = $sr->store_type_id ? (string)$sr->store_type_id : '3';
                                                                $rowStoreStock[$sidKey] = ($rowStoreStock[$sidKey] ?? 0.0) + (float)$sr->bal;
                                                            }
                                                            $rowStoreId = !empty($rowObj->store_id) ? (int)$rowObj->store_id : (int)($selectedStoreIds[0] ?? 3);
                                                            if (isset($invoice) && $invoice->invoice_status !== 'Cancelled') {
                                                                $rowStoreStock[(string)$rowStoreId] = ($rowStoreStock[(string)$rowStoreId] ?? 0.0) + (float)($rowObj->quantity ?? 0);
                                                            }
                                                            $rowObj->store_stock = $rowStoreStock;
                                                            $rowObj->stock_qty = $rowStoreStock[(string)$rowStoreId] ?? 0.0;

                                                            if (!$isExtraRow) {
                                                                $rackStockQuery = $rackBaseQuery
                                                                    ->leftJoin('store_locations', 'stock_entry_items.store_location_id', '=', 'store_locations.id');
                                                                if (!empty($selectedStoreIds)) {
                                                                    $rackStockQuery->where(function ($sq) use ($selectedStoreIds) {
                                                                        $sq->whereIn('stock_entry_items.store_type_id', $selectedStoreIds);
                                                                        if (in_array(3, $selectedStoreIds, true)) {
                                                                            $sq->orWhereNull('stock_entry_items.store_type_id');
                                                                        }
                                                                    });
                                                                }
                                                                $rackRows = $rackStockQuery
                                                                    ->orderByRaw("CASE WHEN store_locations.store_location IS NULL OR store_locations.store_location = '' THEN 1 ELSE 0 END")
                                                                    ->orderBy('store_locations.store_location', 'asc')
                                                                    ->orderBy('stock_entry_items.id', 'asc')
                                                                    ->selectRaw("COALESCE(NULLIF(TRIM(store_locations.store_location), ''), 'Unassigned') as rack_name, (stock_entry_items.qty_in - COALESCE(stock_entry_items.qty_out, 0)) as bal")
                                                                    ->get();
                                                                $rowRackStock = [];
                                                                foreach ($rackRows as $rr) {
                                                                    $rk = (string) $rr->rack_name;
                                                                    $rowRackStock[$rk] = ($rowRackStock[$rk] ?? 0.0) + (float) $rr->bal;
                                                                }
                                                                $rowRackStock = array_filter($rowRackStock, fn($bal) => $bal > 0);
                                                                uksort($rowRackStock, function ($rkA, $rkB) use ($rowRackStock) {
                                                                    $aUn = ($rkA === 'Unassigned') ? 1 : 0;
                                                                    $bUn = ($rkB === 'Unassigned') ? 1 : 0;
                                                                    if ($aUn !== $bUn) {
                                                                        return $aUn <=> $bUn;
                                                                    }
                                                                    $qtyCmp = ($rowRackStock[$rkB] ?? 0.0) <=> ($rowRackStock[$rkA] ?? 0.0);
                                                                    if ($qtyCmp !== 0) {
                                                                        return $qtyCmp;
                                                                    }
                                                                    return strnatcasecmp($rkA, $rkB);
                                                                });
                                                                $rowObj->rack_stock = $rowRackStock;

                                                                if (empty($rowObj->picklist_rack) && empty($rowObj->picked_rack)) {
                                                                    $allocIds = [];
                                                                    if (!empty($rowObj->stock_allocations) && is_array($rowObj->stock_allocations)) {
                                                                        foreach ($rowObj->stock_allocations as $alloc) {
                                                                            if (!empty($alloc['stock_entry_item_id'])) {
                                                                                $allocIds[] = (int) $alloc['stock_entry_item_id'];
                                                                            }
                                                                        }
                                                                    }
                                                                    if (empty($allocIds) && !empty($rowObj->stock_entry_item_id)) {
                                                                        $allocIds[] = (int) $rowObj->stock_entry_item_id;
                                                                    }
                                                                    if (!empty($allocIds)) {
                                                                        $resolvedRacks = \Illuminate\Support\Facades\DB::table('stock_entry_items as sei')
                                                                            ->leftJoin('store_locations as sl', 'sei.store_location_id', '=', 'sl.id')
                                                                            ->whereIn('sei.id', array_values(array_unique($allocIds)))
                                                                            ->whereNotNull('sl.store_location')
                                                                            ->where('sl.store_location', '!=', '')
                                                                            ->pluck('sl.store_location')
                                                                            ->map(fn($r) => trim((string) $r))
                                                                            ->unique()
                                                                            ->values()
                                                                            ->toArray();
                                                                        if (!empty($resolvedRacks)) {
                                                                            $rowObj->picklist_rack = implode(', ', $resolvedRacks);
                                                                            $rowObj->picked_rack = implode(', ', $resolvedRacks);
                                                                        }
                                                                    }
                                                                }

                                                                $rawPicked = $rowObj->picked_rack ?? ($rowObj->picklist_rack ?? '');
                                                                $activeRacks = is_array($rawPicked)
                                                                    ? array_values(array_filter(array_map('trim', $rawPicked)))
                                                                    : array_values(array_filter(array_map('trim', explode(',', (string)$rawPicked))));
                                                                if (!isset($invoice) && !empty($activeRacks)) {
                                                                    $sumRackStock = 0.0;
                                                                    foreach ($activeRacks as $ar) {
                                                                        $sumRackStock += (float)($rowRackStock[$ar] ?? 0.0);
                                                                    }
                                                                    $rowObj->stock_qty = $sumRackStock;
                                                                }
                                                            }
                                                        }

                                                        if ($isExtraRow) {
                                                            $openOrderItems[$index] = $rowObj;
                                                        } else {
                                                            $mainItems[$index] = $rowObj;
                                                        }
                                                }
                                            }
                                        @endphp
                                        @if ($mainItems)
                                            @foreach ($mainItems as $index => $row)
                                                @php $row = (object) $row; @endphp
                                                @if ($isCurrentRawMaterialStore)
                                                    <tr class="item-row rm-item-row">
                                                        <td class="s-no text-center">{{ $loop->iteration }}</td>
                                                        <td>
                                                            <div class="fw-bold text-dark">{{ $row->item_name ?: ($row->brand_name ?: 'Raw Material') }}</div>
                                                            <input type="hidden" class="invoice-item-db-id" name="items[{{ $index }}][id]" value="{{ $row->id ?? '' }}">
                                                            <input type="hidden" name="items[{{ $index }}][stock_entry_item_id]" class="stock-entry-item-id" value="{{ $row->stock_entry_item_id ?? '' }}">
                                                            <select name="items[{{ $index }}][store_id]" class="form-select form-select-sm mt-1 item-store-select" data-store-stock='@json($row->store_stock ?? [])' style="{{ count($selectedStoreIds) > 1 ? '' : 'display:none;' }}">
                                                                @foreach ($stores as $stOpt)
                                                                    @if (in_array((int)$stOpt->id, $selectedStoreIds, true))
                                                                        @php
                                                                            $optStock = isset($row->store_stock[(string)$stOpt->id]) ? (float)$row->store_stock[(string)$stOpt->id] : null;
                                                                        @endphp
                                                                        <option value="{{ $stOpt->id }}" @if($optStock !== null) data-stock="{{ $optStock }}" @endif {{ ((int)($row->store_id ?? ($selectedStoreIds[0] ?? 3)) === (int)$stOpt->id) ? 'selected' : '' }}>{{ $stOpt->store_type_name }}{{ $optStock !== null ? ' (' . $optStock . ')' : '' }}</option>
                                                                    @endif
                                                                @endforeach
                                                            </select>
                                                            <input type="hidden" name="items[{{ $index }}][item_name]" class="item-name" value="{{ $row->item_name ?? '' }}">
                                                            <input type="hidden" name="items[{{ $index }}][brand_name]" class="brand-name" value="{{ $row->brand_name ?? '' }}">
                                                            <input type="hidden" name="items[{{ $index }}][stock_qty]" class="stock-qty" value="{{ $row->stock_qty ?? '' }}">
                                                        </td>
                                                        <td class="rm-style-col" style="{{ in_array(1, $selectedStoreIds, true) ? '' : 'display: none;' }}">
                                                            <span class="style-text">{{ $row->style_name ?? '-' }}</span>
                                                            <input type="hidden" name="items[{{ $index }}][style_id]" class="style-id" value="{{ $row->style_id ?? '' }}">
                                                            <input type="hidden" name="items[{{ $index }}][style_name]" class="style-name" value="{{ $row->style_name ?? '' }}">
                                                        </td>
                                                        <td class="rm-art-col" style="{{ \App\Models\SalesInvoice::isScrapStore($primaryStoreId) && count($selectedStoreIds) === 1 ? 'display: none;' : '' }}">
                                                            <span class="art-no-text">{{ $row->art_no ?? '-' }}</span>
                                                            <input type="hidden" name="items[{{ $index }}][art_no]" class="art-no" value="{{ $row->art_no ?? '' }}">
                                                        </td>
                                                        <td>
                                                            <span class="uom-text">{{ $row->uom_code ?? 'PCS' }}</span>
                                                            <input type="hidden" name="items[{{ $index }}][uom_id]" class="uom-id" value="{{ $row->uom_id ?? '' }}">
                                                            <input type="hidden" name="items[{{ $index }}][uom_code]" class="uom-code" value="{{ $row->uom_code ?? '' }}">
                                                        </td>
                                                        <td>
                                                            <div class="form-floating form-floating-outline">
                                                                <input type="text" class="form-control hsn-sac @error('items.' . $index . '.hsn_sac') is-invalid @enderror" name="items[{{ $index }}][hsn_sac]" value="{{ old('items.' . $index . '.hsn_sac', $row->hsn_sac ?? '') }}" placeholder="HSN Code" {{ $isInvoiceLocked ? 'readonly' : '' }}>
                                                                <label>HSN Code *</label>
                                                            </div>
                                                            @error('items.' . $index . '.hsn_sac')
                                                                <div class="text-danger small mt-1">{{ $message }}</div>
                                                            @enderror
                                                        </td>
                                                        <td>
                                                            <div class="form-floating form-floating-outline">
                                                                <input type="number" min="0.01" step="any" class="form-control qty @error('items.' . $index . '.quantity') is-invalid @enderror" name="items[{{ $index }}][quantity]" value="{{ old('items.' . $index . '.quantity', $row->quantity ?? '') }}" data-original-qty="{{ $row->quantity ?? 0 }}" data-stock="{{ $row->stock_qty ?? '' }}" placeholder="Qty" {{ $isInvoiceLocked ? 'readonly' : '' }}>
                                                                <label>Qty *</label>
                                                            </div>
                                                            @error('items.' . $index . '.quantity')
                                                                <div class="text-danger small mt-1">{{ $message }}</div>
                                                            @enderror
                                                            <div class="qty-error text-danger small" style="display:none;"></div>
                                                            @if (isset($row->stock_qty) && $row->stock_qty !== '')
                                                                <small class="text-muted d-block" style="font-weight: 500;">Stock: {{ max(0, $row->stock_qty) }}</small>
                                                            @endif
                                                        </td>
                                                        <td>
                                                            <div class="form-floating form-floating-outline">
                                                                <input type="number" min="0.01" step="any" class="form-control rate" name="items[{{ $index }}][rate]" value="{{ $row->rate ?? '' }}" placeholder="Price" {{ $isInvoiceLocked ? 'readonly' : '' }}>
                                                                <label>Price *</label>
                                                            </div>
                                                        </td>
                                                        <td>
                                                            <div class="form-floating form-floating-outline">
                                                                <input type="text" class="form-control amount" name="items[{{ $index }}][amount]" value="{{ $row->amount ?? '' }}" placeholder="Amount" readonly>
                                                                <label>Amount *</label>
                                                            </div>
                                                        </td>
                                                        <td>
                                                            @if ($isInvoiceLocked)
                                                                <span class="text-muted">-</span>
                                                            @else
                                                                <button type="button" class="btn btn-sm btn-danger remove-item"><i class="ri ri-delete-bin-line"></i></button>
                                                            @endif
                                                        </td>
                                                    </tr>
                                                @else
                                                    <tr class="item-row">
                                                        <td class="s-no text-center">{{ $loop->iteration }}</td>
                                                        <td>
                                                            <div class="fw-bold text-dark">{{ $row->brand_name ?? '' }}</div>
                                                            @if (!empty($row->item_name) && $row->item_name !== ($row->brand_name ?? ''))
                                                                <div class="small text-muted">{{ $row->item_name }}
                                                                    ({{ $row->sleeve_type ?? '' }})</div>
                                                            @endif
                                                            @if (!empty($row->sku))
                                                                <div class="small text-primary">Barcode: {{ $row->sku }}
                                                                </div>
                                                            @endif
                                                            <input type="hidden" class="invoice-item-db-id" name="items[{{ $index }}][id]" value="{{ $row->id ?? '' }}">
                                                            <input type="hidden" name="items[{{ $index }}][brand_id]" class="brand-id" value="{{ $row->brand_id ?? '' }}">
                                                            <input type="hidden" name="items[{{ $index }}][brand_name]" class="brand-name" value="{{ $row->brand_name ?? '' }}">
                                                            <input type="hidden" name="items[{{ $index }}][item_id]" class="item-id" value="{{ $row->item_id ?? '' }}">
                                                            <input type="hidden" name="items[{{ $index }}][item_name]" class="item-name" value="{{ $row->item_name ?? '' }}">
                                                            <input type="hidden" name="items[{{ $index }}][sleeve_type]" class="sleeve-type" value="{{ $row->sleeve_type ?? '' }}">
                                                            <input type="hidden" name="items[{{ $index }}][sku]" class="sku" value="{{ $row->sku ?? '' }}">
                                                            <input type="hidden" name="items[{{ $index }}][stock_entry_item_id]" class="stock-entry-item-id" value="{{ $row->stock_entry_item_id ?? '' }}">
                                                            <select name="items[{{ $index }}][store_id]" class="form-select form-select-sm mt-1 item-store-select" data-store-stock='@json($row->store_stock ?? [])' style="{{ count($selectedStoreIds) > 1 ? '' : 'display:none;' }}">
                                                                @foreach ($stores as $stOpt)
                                                                    @if (in_array((int)$stOpt->id, $selectedStoreIds, true))
                                                                        @php
                                                                            $optStock = isset($row->store_stock[(string)$stOpt->id]) ? (float)$row->store_stock[(string)$stOpt->id] : null;
                                                                        @endphp
                                                                        <option value="{{ $stOpt->id }}" @if($optStock !== null) data-stock="{{ $optStock }}" @endif {{ ((int)($row->store_id ?? ($selectedStoreIds[0] ?? 3)) === (int)$stOpt->id) ? 'selected' : '' }}>{{ $stOpt->store_type_name }}{{ $optStock !== null ? ' (' . $optStock . ')' : '' }}</option>
                                                                    @endif
                                                                @endforeach
                                                            </select>
                                                            <input type="hidden" name="items[{{ $index }}][max_qty]" class="max-qty" value="{{ $row->max_qty ?? '' }}">
                                                            <input type="hidden" name="items[{{ $index }}][stock_qty]" class="stock-qty" value="{{ $row->stock_qty ?? '' }}">
                                                            @if (!$isInvoiceLocked && (!empty($row->picklist_rack) || !empty($row->picked_rack) || !empty($row->rack_stock)))
                                                                @php
                                                                    $rowRackStock = is_array($row->rack_stock ?? null) ? $row->rack_stock : [];
                                                                    $rowAvailRacks = array_keys($rowRackStock);
                                                                    $rowPicklistRack = trim((string)($row->picklist_rack ?? ''));
                                                                    $rowPicklistRacks = array_values(array_filter(array_map('trim', explode(',', $rowPicklistRack))));
                                                                    $rawRowPicked = $row->picked_rack ?? $rowPicklistRacks;
                                                                    $rowPickedRacks = is_array($rawRowPicked)
                                                                        ? array_values(array_filter(array_map('trim', $rawRowPicked)))
                                                                        : array_values(array_filter(array_map('trim', explode(',', (string)$rawRowPicked))));
                                                                    foreach ($rowPicklistRacks as $rplr) {
                                                                        if ($rplr !== '' && !in_array($rplr, $rowAvailRacks, true)) {
                                                                            array_unshift($rowAvailRacks, $rplr);
                                                                        }
                                                                    }
                                                                    foreach ($rowPickedRacks as $rpr) {
                                                                        if ($rpr !== '' && !in_array($rpr, $rowAvailRacks, true)) {
                                                                            $rowAvailRacks[] = $rpr;
                                                                        }
                                                                    }
                                                                    $rackMismatch = !empty($rowPicklistRacks) && !empty($rowPickedRacks) && collect($rowPickedRacks)->contains(function ($rk) use ($rowPicklistRacks) {
                                                                        return !collect($rowPicklistRacks)->contains(fn($pr) => strcasecmp($rk, $pr) === 0);
                                                                    });
                                                                @endphp
                                                                <div class="mt-1 rack-picker-box">
                                                                    <div class="small text-muted">Picklist Rack: <strong class="text-dark">{{ $rowPicklistRack ?: '-' }}</strong></div>
                                                                    <input type="hidden" name="items[{{ $index }}][picklist_rack]" class="picklist-rack-input" value="{{ $rowPicklistRack }}">
                                                                    <select name="items[{{ $index }}][picked_rack][]" class="form-select form-select-sm mt-1 picked-rack-select select2-rack" multiple="multiple" data-rack-stock='@json($rowRackStock)' style="width: 100%; font-size: 0.78rem;">
                                                                        @foreach ($rowAvailRacks as $rk)
                                                                            @php $rkQty = isset($rowRackStock[$rk]) ? (float)$rowRackStock[$rk] : null; @endphp
                                                                            <option value="{{ $rk }}" {{ in_array($rk, $rowPickedRacks, true) ? 'selected' : '' }}>{{ $rk }}{{ $rkQty !== null ? ' (' . $rkQty . ')' : '' }}</option>
                                                                        @endforeach
                                                                    </select>
                                                                    <div class="rack-reason-wrapper mt-1" style="{{ $rackMismatch ? '' : 'display:none;' }}">
                                                                        <input type="text" name="items[{{ $index }}][rack_mismatch_reason]" class="form-control form-control-sm {{ $errors->has("items.{$index}.rack_mismatch_reason") ? 'is-invalid border-danger' : 'border-warning' }} rack-reason-input" value="{{ $row->rack_mismatch_reason ?? '' }}" placeholder="Reason for extra/different rack *" {{ $rackMismatch ? 'required' : '' }}>
                                                                        <div class="rack-reason-error text-danger small mt-1" style="{{ $errors->has("items.{$index}.rack_mismatch_reason") ? '' : 'display:none;' }}">{{ $errors->first("items.{$index}.rack_mismatch_reason") ?: 'Please Enter a reason' }}</div>
                                                                    </div>
                                                                </div>
                                                            @else
                                                                <input type="hidden" name="items[{{ $index }}][picklist_rack]" class="picklist-rack-input" value="{{ $row->picklist_rack ?? '' }}">
                                                                <input type="hidden" name="items[{{ $index }}][picked_rack]" value="{{ $row->picked_rack ?? '' }}">
                                                                <input type="hidden" name="items[{{ $index }}][rack_mismatch_reason]" value="{{ $row->rack_mismatch_reason ?? '' }}">
                                                                @if(!empty($row->picklist_rack) || !empty($row->picked_rack))
                                                                    <div class="small text-muted mt-1">Rack: <strong>{{ $row->picked_rack ?: $row->picklist_rack }}</strong>@if(!empty($row->rack_mismatch_reason)) <span class="text-danger">({{ $row->rack_mismatch_reason }})</span>@endif</div>
                                                                @endif
                                                            @endif
                                                            <input type="hidden" name="items[{{ $index }}][expected_size]" class="expected-size-input" value="{{ $row->expected_size ?? '' }}">
                                                            <input type="hidden" name="items[{{ $index }}][size_mismatch_reason]" value="{{ $row->size_mismatch_reason ?? '' }}">
                                                            <input type="hidden" name="items[{{ $index }}][is_extra]" class="is-extra" value="{{ (!empty($row->is_extra) && empty($row->picklist_rack) && empty($row->picked_rack)) ? 1 : 0 }}">
                                                            @if(!empty($row->size_mismatch_reason))
                                                                <div class="small text-danger">Size Reason: {{ $row->size_mismatch_reason }}</div>
                                                            @endif
                                                        </td>
                                                        <td>
                                                            <span class="color-text">{{ !empty($row->api_color) ? $row->api_color : (!empty($row->color_name) ? $row->color_name : '-') }}</span>
                                                            <input type="hidden" name="items[{{ $index }}][color_id]" class="color-id" value="{{ $row->color_id ?? '' }}">
                                                            <input type="hidden" name="items[{{ $index }}][api_color]" class="api-color" value="{{ $row->api_color ?? '' }}">
                                                            <input type="hidden" name="items[{{ $index }}][color_name]" class="color-name" value="{{ $row->color_name ?? '' }}">
                                                        </td>
                                                        <td>
                                                            <span class="art-no-text">{{ $row->art_no ?? '' }}</span>
                                                            <input type="hidden" name="items[{{ $index }}][art_no]" class="art-no" value="{{ $row->art_no ?? '' }}">
                                                        </td>
                                                        <td>
                                                            <span class="uom-text">{{ $row->uom_code ?? '' }}</span>
                                                            <input type="hidden" name="items[{{ $index }}][uom_id]" class="uom-id" value="{{ $row->uom_id ?? '' }}">
                                                            <input type="hidden" name="items[{{ $index }}][uom_code]" class="uom-code" value="{{ $row->uom_code ?? '' }}">
                                                        </td>
                                                        <td>
                                                            <span class="size-text">{{ $row->size_name ?? '' }}</span>
                                                            <input type="hidden" name="items[{{ $index }}][size]" class="size-id" value="{{ $row->size ?? '' }}">
                                                            <input type="hidden" name="items[{{ $index }}][size_name]" class="size-name" value="{{ $row->size_name ?? '' }}">
                                                        </td>
                                                        <td>
                                                            <div class="form-floating form-floating-outline">
                                                                <input type="number" min="0" step="any" class="form-control qty" name="items[{{ $index }}][quantity]" value="{{ $row->quantity ?? '' }}" data-original-qty="{{ $row->quantity ?? 0 }}" data-max="{{ isset($row->is_open_order) && $row->is_open_order == 1 ? '' : $row->max_qty ?? '' }}" data-stock="{{ $row->stock_qty ?? '' }}" max="{{ isset($row->is_open_order) && $row->is_open_order == 1 ? '' : $row->max_qty ?? '' }}" placeholder="Qty" {{ $isInvoiceLocked ? 'readonly' : '' }}>
                                                                <label>Qty *</label>
                                                            </div>
                                                            <div class="qty-error text-danger small" style="display:none;">
                                                            </div>
                                                            @error("items.$index.quantity")
                                                                <div class="text-danger small mt-1">{{ $message }}</div>
                                                            @enderror
                                                            @if (isset($row->max_qty) && $row->max_qty !== '' && (!isset($row->is_open_order) || $row->is_open_order != 1))
                                                                <small class="text-info d-block">Ordered: {{ $row->max_qty }}</small>
                                                            @endif
                                                            @if (isset($row->stock_qty) && $row->stock_qty !== '')
                                                                <small class="stock-qty-label {{ max(0, $row->stock_qty) < ($row->max_qty ?? 0) ? 'text-danger' : 'text-muted' }} d-block" style="font-weight: 500;">Stock: <span class="stock-qty-val">{{ max(0, $row->stock_qty) }}</span></small>
                                                            @endif
                                                        </td>
                                                        <td>
                                                            <div class="form-floating form-floating-outline">
                                                                <input type="number" min="0" step="any" class="form-control mrp" name="items[{{ $index }}][mrp]" value="{{ $row->mrp ?? '' }}" placeholder="MRP" readonly>
                                                                <label>MRP</label>
                                                            </div>
                                                        </td>
                                                        <td>
                                                            <div class="form-floating form-floating-outline">
                                                                <input type="number" min="0" step="any" class="form-control rate" name="items[{{ $index }}][rate]" value="{{ $row->rate ?? '' }}" placeholder="Price" readonly>
                                                                <label>Price *</label>
                                                            </div>
                                                            @error("items.$index.rate")
                                                                <div class="text-danger small mt-1">{{ $message }}</div>
                                                            @enderror
                                                        </td>
                                                        <td>
                                                            <div class="form-floating form-floating-outline">
                                                                <input type="text" class="form-control amount" name="items[{{ $index }}][amount]" value="{{ $row->amount ?? '' }}" placeholder="Amount" readonly>
                                                                <label>Amount *</label>
                                                            </div>
                                                        </td>
                                                        <td>
                                                            @if ($isInvoiceLocked)
                                                                <span class="text-muted">-</span>
                                                            @else
                                                                <button type="button" class="btn btn-sm btn-danger remove-item"><i class="ri ri-delete-bin-line"></i></button>
                                                            @endif
                                                        </td>
                                                    </tr>
                                                @endif
                                            @endforeach
                                        @else
                                            <tr class="item-row">
                                                <td colspan="11" class="text-center">No items found</td>
                                            </tr>
                                        @endif
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="card mb-4" id="open_order_section"
                        style="display: {{ !empty($openOrderItems) ? 'block' : 'none' }}; border-left: 3px solid #00bcd4;">
                        <div class="card-header">
                            <h5 class="mb-0 text-primary">Open Order Item Details</h5>
                        </div>
                        <div class="card-body">
                            @if (!$isInvoiceLocked)
                                <div class="row mb-4">
                                    <div class="col-md-6 text-center">
                                        <div class="input-group mb-2 mx-auto">
                                            <div class="form-floating form-floating-outline flex-grow-1">
                                                <input type="text" id="open_order_barcode_scanner" class="form-control border-primary" placeholder="Scan Barcode" autocomplete="off" style="border-width: 2px; border-right: none; border-top-right-radius: 0; border-bottom-right-radius: 0;">
                                                <label for="open_order_barcode_scanner" class="text-primary fw-bold">SCAN BARCODE</label>
                                            </div>
                                            <button class="btn btn-outline-primary px-4" type="button" id="btn_open_order_camera_scan" style="border-width: 2px; border-top-left-radius: 0; border-bottom-left-radius: 0;">
                                                <i class="ri ri-camera-line me-1"></i> CAMERA
                                            </button>
                                        </div>
                                        <div id="open_order_reader" class="rounded overflow-hidden mb-3 mx-auto" style="display: none; width: 100%; border: 1px solid #00bcd4;"></div>
                                        <div id="open_order_scan_alert" class="alert alert-danger mt-3 mx-auto"
                                            style="display: none; max-width: 500px; text-align: left;">
                                            <span id="open_order_scan_msg"></span>
                                        </div>
                                    </div>
                                    <div class="col-md-6 d-flex justify-content-between align-items-center gap-3 flex-wrap">
                                        <small class="text-muted mb-0">Tip: Scan a barcode or type item code to quickly add it
                                            to the open order.</small>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="fw-medium">Total Qty:</span>
                                            <span class="fw-bold" id="open_order_total_qty">0.00</span>
                                        </div>
                                    </div>
                                </div>
                            @endif
                            <div class="table-responsive text-nowrap">
                                <div class="art-no-filter-row art-no-filter-row--open-orders mt-3 mb-2">
                                    <div class="form-floating form-floating-outline">
                                        <input type="text" id="open_order_art_no_filter"
                                            class="form-control art-no-filter-input" placeholder="Search by Art No or Size">
                                        <label for="open_order_art_no_filter">Search By Art No / Size</label>
                                    </div>
                                </div>
                                <table class="table table-bordered align-middle" id="open-order-item-rows">
                                    <thead class="table-light">
                                        <tr>
                                            <th style="min-width: 250px;">Stock Item *</th>
                                            <th style="min-width: 200px;">SKU</th>
                                            <th style="min-width: 150px;">Color</th>
                                            <th style="min-width: 100px;">Sleeve</th>
                                            <th style="min-width: 150px;">Art No *</th>
                                            <th style="min-width: 100px;">UOM *</th>
                                            <th style="min-width: 120px;">Size *</th>
                                            <th style="min-width: 120px;">Quantity *</th>
                                            <th style="min-width: 160px;">MRP</th>
                                            <th style="min-width: 120px;">Selling Price *</th>
                                            <th style="min-width: 120px;">Amount</th>
                                            <th style="min-width: 50px;">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @if (!empty($openOrderItems))
                                            @foreach ($openOrderItems as $index => $row)
                                                @php
                                                    $displayName = !empty($row->finished_item_code)
                                                        ? $row->finished_item_code
                                                        : (!empty($row->brand_name)
                                                            ? $row->brand_name
                                                            : (!empty($row->item_name)
                                                                ? $row->item_name
                                                                : ($row->sku ?? '')));
                                                @endphp
                                                <tr class="item-row">
                                                    <td>
                                                        <div class="form-floating form-floating-outline">
                                                            <input type="text" class="form-control" value="{{ $displayName }}" readonly tabindex="-1">
                                                            <label>Stock Item*</label>
                                                        </div>
                                                        <input type="hidden" class="invoice-item-db-id" name="items[{{ $index }}][id]" value="{{ $row->id ?? '' }}">
                                                        <input type="hidden" name="items[{{ $index }}][stock_entry_item_id]" class="stock-entry-item-id" value="{{ $row->stock_entry_item_id ?? '' }}">
                                                        <select name="items[{{ $index }}][store_id]" class="form-select form-select-sm mt-1 item-store-select" style="{{ count($selectedStoreIds) > 1 ? '' : 'display:none;' }}">
                                                            @foreach ($stores as $stOpt)
                                                                @if (in_array((int)$stOpt->id, $selectedStoreIds, true))
                                                                    @php
                                                                        $optStock = isset($row->store_stock[(string)$stOpt->id]) ? (float)$row->store_stock[(string)$stOpt->id] : null;
                                                                    @endphp
                                                                    <option value="{{ $stOpt->id }}" @if($optStock !== null) data-stock="{{ $optStock }}" @endif {{ ((int)($row->store_id ?? ($selectedStoreIds[0] ?? 3)) === (int)$stOpt->id) ? 'selected' : '' }}>{{ $stOpt->store_type_name }}{{ $optStock !== null ? ' (' . $optStock . ')' : '' }}</option>
                                                                @endif
                                                            @endforeach
                                                        </select>
                                                        <input type="hidden" name="items[{{ $index }}][item_id]" value="{{ $row->item_id ?? '' }}">
                                                        <input type="hidden" name="items[{{ $index }}][brand_cat_id]" value="{{ $row->brand_cat_id ?? '' }}">
                                                        <input type="hidden" name="items[{{ $index }}][is_extra]" value="1">
                                                        <input type="hidden" name="items[{{ $index }}][hsn_sac]" class="hsn-sac" value="{{ $row->hsn_sac ?? old('hsn_sac', '62053000') }}">
                                                    </td>
                                                    <td>
                                                        <div class="form-floating form-floating-outline">
                                                            <input type="text" name="items[{{ $index }}][sku]" class="form-control sku-input" value="{{ $row->sku ?? '' }}" readonly tabindex="-1">
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <div class="form-floating form-floating-outline">
                                                            <input type="text" name="items[{{ $index }}][api_color]" class="form-control" value="{{ !empty($row->api_color) ? $row->api_color : $row->color_name ?? '' }}">
                                                            <input type="hidden" name="items[{{ $index }}][color_id]" class="color-id-input" value="{{ $row->color_id ?? '' }}">
                                                            <input type="hidden" name="items[{{ $index }}][color_name]" value="{{ $row->color_name ?? '' }}">
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <div class="form-floating form-floating-outline">
                                                            <input type="text" name="items[{{ $index }}][sleeve_type]" class="form-control" value="{{ $row->sleeve_type ?? '' }}" readonly tabindex="-1">
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <div class="form-floating form-floating-outline">
                                                            <input type="text" name="items[{{ $index }}][art_no]" class="form-control art-no-input" value="{{ $row->art_no ?? '' }}" readonly tabindex="-1">
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <div class="form-floating form-floating-outline">
                                                            <input type="text" class="form-control" value="{{ !empty($row->uom_code) ? $row->uom_code : 'PCS' }}" readonly tabindex="-1">
                                                            <input type="hidden" name="items[{{ $index }}][uom_id]" value="{{ !empty($row->uom_id) ? $row->uom_id : 'PCS' }}">
                                                            <input type="hidden" name="items[{{ $index }}][uom_code]" value="{{ !empty($row->uom_code) ? $row->uom_code : 'PCS' }}">
                                                            <label>UOM</label>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <div class="form-floating form-floating-outline">
                                                            <input type="text" name="items[{{ $index }}][size_name]" class="form-control size-input" value="{{ $row->size_name ?? '' }}" readonly tabindex="-1">
                                                            <input type="hidden" name="items[{{ $index }}][size]" value="{{ $row->size_name ?? '' }}">
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <div class="form-floating form-floating-outline">
                                                            <input type="number" name="items[{{ $index }}][quantity]" class="form-control qty-input open-qty @error('items.'.$index.'.quantity') is-invalid @enderror" value="{{ old('items.'.$index.'.quantity', $row->quantity ?? '') }}" data-original-qty="{{ $row->quantity ?? 0 }}" min="0">
                                                        </div>
                                                        @error('items.'.$index.'.quantity')
                                                            <div class="text-danger small mt-1">{{ $message }}</div>
                                                        @enderror
                                                        <div class="stock-info-wrapper mt-1">
                                                            <small class="stock-label text-muted">Stock: <span class="available-stock-display">{{ number_format(max(0, $row->stock_qty ?? 0), 2) }}</span></small>
                                                            <div class="text-danger small stock-error-msg" style="display: none; font-weight: 500;">Exceeds stock!</div>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <div class="form-floating form-floating-outline">
                                                            <input type="number" name="items[{{ $index }}][mrp]" class="form-control mrp-input" value="{{ $row->mrp ?? '' }}" min="0" readonly>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <div class="form-floating form-floating-outline">
                                                            <input type="number" name="items[{{ $index }}][rate]" class="form-control rate-input open-rate" value="{{ $row->rate ?? '' }}" step="0.01" min="0" readonly>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <div class="form-floating form-floating-outline">
                                                            <input type="text" name="items[{{ $index }}][amount]" class="form-control amount-input amount open-amount" value="{{ $row->amount ?? '' }}" readonly tabindex="-1">
                                                        </div>
                                                    </td>
                                                    <td>
                                                        @if ($isInvoiceLocked)
                                                            <span class="text-muted">-</span>
                                                        @else
                                                            <button type="button" class="btn btn-danger btn-sm open_delete_row"><i class="ri ri-delete-bin-line"></i></button>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        @endif
                                    </tbody>
                                </table>
                                <input type="hidden" id="openOrderItemIndex" value="0">
                            </div>
                        </div>
                    </div>
                    <!-- End Open Order Items Section -->
                    <div class="row g-4">
                        <!-- Invoice Details Card -->
                        <div class="col-md-12 col-lg-6">
                            <div class="card">
                                <div class="card-body">
                                    <div class="card-header-box">
                                        <h5>Invoice Details</h5>
                                    </div>
                                    <div class="row g-4">
                                        <div class="col-md-6">
                                            <div class="form-floating form-floating-outline">
                                                @php
                                                    $currentInvStatus = old('invoice_status');
                                                    if (empty($currentInvStatus)) {
                                                        $currentInvStatus = isset($invoice) && !empty($invoice->invoice_status) ? $invoice->invoice_status : 'Draft';
                                                    }
                                                @endphp
                                                <select name="invoice_status" id="invoice_status"
                                                    class="form-select select2 @error('invoice_status') is-invalid @enderror"
                                                    data-placeholder="Select Invoice Status">
                                                    <option value="">Select Invoice Status</option>
                                                    <option value="Draft" {{ $currentInvStatus == 'Draft' ? 'selected' : '' }}>Draft</option>
                                                    <option value="Unpaid/Credit" {{ $currentInvStatus == 'Unpaid/Credit' ? 'selected' : '' }}>Unpaid/Credit</option>
                                                    <option value="Paid" {{ $currentInvStatus == 'Paid' ? 'selected' : '' }}>Paid</option>
                                                    <option value="Partially Paid" {{ $currentInvStatus == 'Partially Paid' ? 'selected' : '' }}>Partially Paid</option>
                                                    <option value="Cancelled" {{ $currentInvStatus == 'Cancelled' ? 'selected' : '' }}>Cancelled</option>
                                                </select>
                                                <label for="invoice_status">Invoice Status <span class="text-danger">*</span></label>
                                                @error('invoice_status')
                                                    <div class="text-danger small mt-1">{{ $message }}</div>
                                                @enderror
                                            </div>
                                        </div>

                                        <div class="col-md-6">
                                            <div class="form-floating form-floating-outline">
                                                <select name="payment_mode" id="payment_mode"
                                                    class="form-select select2 @error('payment_mode') is-invalid @enderror"
                                                    data-placeholder="Select Payment Mode">
                                                    <option value="">Select Payment Mode</option>
                                                    <option value="Cash" {{ old('payment_mode', isset($invoice) ? $invoice->payment_mode : '') == 'Cash' ? 'selected' : '' }}>Cash</option>
                                                    <option value="Bank (Cheque)" {{ old('payment_mode', isset($invoice) ? $invoice->payment_mode : '') == 'Bank (Cheque)' ? 'selected' : '' }}>Bank (Cheque)</option>
                                                    <option value="Online (UPI)" {{ old('payment_mode', isset($invoice) ? $invoice->payment_mode : '') == 'Online (UPI)' ? 'selected' : '' }}>Online (UPI)</option>
                                                </select>
                                                <label for="payment_mode">Payment Mode</label>
                                                @error('payment_mode')
                                                    <div class="text-danger small mt-1">{{ $message }}</div>
                                                @enderror
                                            </div>
                                        </div>

                                        <!-- Cheque / UPI field -->
                                        <div class="col-md-12" id="extra_field" style="display:none;">
                                            <div class="form-floating form-floating-outline">
                                                <input type="text" class="form-control" name="extra_input" id="extra_input" placeholder="Enter Cheque / UPI No" value="{{ old('extra_input', isset($invoice) ? $invoice->extra_input : '') }}">
                                                <label id="extra_label">Cheque / UPI No</label>
                                            </div>
                                        </div>

                                        <div class="col-md-6">
                                            <div class="form-floating form-floating-outline">
                                                <input type="text" class="form-control due_date" id="due_date" name="due_date" value="{{ old('due_date', isset($invoice) ? ($invoice->due_date ? $invoice->due_date->format('d-m-Y') : '') : date('d-m-Y')) }}">
                                                <label for="due_date">Due Date</label>
                                            </div>
                                        </div>

                                        <div class="col-md-6">
                                            <div class="form-floating form-floating-outline mb-4">
                                                <input type="number" step="any" min="0" class="form-control" id="other_charges" name="other_charges" placeholder="Courier Charge" value="{{ old('other_charges', isset($invoice) ? number_format($invoice->other_charges, 2, '.', '') : '0.00') }}">
                                                <label for="other_charges">Courier Charge</label>
                                            </div>
                                        </div>

                                        <div class="col-md-12">
                                            <div class="form-floating form-floating-outline">
                                                <textarea class="form-control" id="notes" name="notes" placeholder="Additional Notes">{{ old('notes', isset($invoice) ? $invoice->notes : '') }}</textarea>
                                                <label for="notes">Additional Notes</label>
                                            </div>
                                        </div>

                                        <div class="col-md-12">
                                            <div class="form-floating form-floating-outline">
                                                <input type="file" class="form-control" id="signature_file" name="signature_file" accept=".jpg, .jpeg, .png">
                                                <label for="signature_file">Authorized Signature / Stamp Upload</label>
                                                @if (isset($invoice) && $invoice->signature_file)
                                                    @php
                                                        $sigExt = pathinfo(
                                                            $invoice->signature_file,
                                                            PATHINFO_EXTENSION,
                                                        );
                                                        $isSigImage = in_array(strtolower($sigExt), [
                                                            'jpg',
                                                            'jpeg',
                                                            'png',
                                                        ]);
                                                        $sigUrl = asset(
                                                            'uploads/sales_invoices/signatures/' .
                                                                $invoice->signature_file,
                                                        );
                                                    @endphp
                                                    <div class="mt-2 p-1 border rounded d-inline-flex align-items-center bg-light shadow-sm">
                                                        @if ($isSigImage)
                                                            <img src="{{ $sigUrl }}" class="rounded cursor-pointer view-image" data-image="{{ $sigUrl }}" width="45" height="45" style="object-fit: cover;" alt="Signature">
                                                        @else
                                                            <a href="{{ $sigUrl }}" target="_blank" class="text-decoration-none d-flex align-items-center px-2">
                                                                @if (strtolower($sigExt) == 'pdf')
                                                                    <i class="ri ri-file-pdf-2-line text-danger fs-3"></i>
                                                                @else
                                                                    <i class="ri ri-file-text-line text-primary fs-3"></i>
                                                                @endif
                                                            </a>
                                                        @endif
                                                    </div>
                                                @endif
                                                <small class="text-muted d-block mt-1">Max file size: 2MB. Supported
                                                    formats: JPG, PNG, JPEG</small>
                                            </div>
                                        </div>

                                        <div class="col-md-12">
                                            <div class="form-floating form-floating-outline">
                                                <input type="file" class="form-control" id="attachment_file" name="attachment_file" accept = ".pdf, .doc, .docx, .jpg, .jpeg, .png">
                                                <label for="attachment_file">Attachments</label>
                                                @if (isset($invoice) && $invoice->attachment_file)
                                                    @php
                                                        $attExt = pathinfo(
                                                            $invoice->attachment_file,
                                                            PATHINFO_EXTENSION,
                                                        );
                                                        $isAttImage = in_array(strtolower($attExt), [
                                                            'jpg',
                                                            'jpeg',
                                                            'png',
                                                        ]);
                                                        $attUrl = asset(
                                                            'uploads/sales_invoices/attachments/' .
                                                                $invoice->attachment_file,
                                                        );
                                                    @endphp
                                                    <div class="mt-2 p-1 border rounded d-inline-flex align-items-center bg-light shadow-sm">
                                                        @if ($isAttImage)
                                                            <img src="{{ $attUrl }}" class="rounded cursor-pointer view-image" data-image="{{ $attUrl }}" width="45" height="45" style="object-fit: cover;" alt="Attachment">
                                                        @else
                                                            <a href="{{ $attUrl }}" target="_blank" class="text-decoration-none d-flex align-items-center px-2">
                                                                @if (strtolower($attExt) == 'pdf')
                                                                    <i class="ri ri-file-pdf-2-line text-danger fs-3"></i>
                                                                @else
                                                                    <i class="ri ri-file-text-line text-primary fs-3"></i>
                                                                @endif
                                                            </a>
                                                        @endif
                                                    </div>
                                                @endif
                                                <small class="text-muted d-block mt-1">Max file size: 2MB. Supported
                                                    formats: JPG, PNG, JPEG, WEBP, PDF, DOC, DOCX</small>
                                            </div>
                                        </div>
                                        <!-- Show Fields in Customer Invoice PDF -->
                                        <div class="border-top pt-5 mt-5">
                                            <h6 class="fw-bold mb-2">Show in Customer Invoice PDF</h6>
                                            <div class="row">
                                                @php
                                                    $selected_fields = old(
                                                        'show_fields',
                                                        isset($invoice->show_fields)
                                                            ? $invoice->show_fields
                                                            : [
                                                                'amount',
                                                                'discount',
                                                                'tax',
                                                                'subtotal',
                                                                'grandtotal',
                                                                'mrp',
                                                                'price',
                                                            ],
                                                    );
                                                @endphp
                                                <div class="col-md-6 col-lg-4">
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="checkbox" id="show_amount"
                                                            name="show_fields[]" value="amount"
                                                            {{ in_array('amount', $selected_fields) ? 'checked' : '' }}>
                                                        <label class="form-check-label" for="show_amount">Show
                                                            Amount</label>
                                                    </div>
                                                </div>
                                                <div class="col-md-6 col-lg-4">
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="checkbox" id="show_discount" name="show_fields[]" value="discount" {{ in_array('discount', $selected_fields) ? 'checked' : '' }}>
                                                        <label class="form-check-label" for="show_discount">Show Discount</label>
                                                    </div>
                                                </div>
                                                <div class="col-md-6 col-lg-4">
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="checkbox" id="show_tax" name="show_fields[]" value="tax" {{ in_array('tax', $selected_fields) ? 'checked' : '' }}>
                                                        <label class="form-check-label" for="show_tax">Show Tax (GST/IGST)</label>
                                                    </div>
                                                </div>

                                                <div class="col-md-6 col-lg-4 mt-2">
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="checkbox" id="show_subtotal" name="show_fields[]" value="subtotal" {{ in_array('subtotal', $selected_fields) ? 'checked' : '' }}>
                                                        <label class="form-check-label" for="show_subtotal">Show Sub Total</label>
                                                    </div>
                                                </div>

                                                <div class="col-md-6 col-lg-4 mt-2">
                                                    <div class="form-check">    
                                                        <input class="form-check-input" type="checkbox" id="show_grandtotal" name="show_fields[]" value="grandtotal" {{ in_array('grandtotal', $selected_fields) ? 'checked' : '' }}>
                                                        <label class="form-check-label" for="show_grandtotal">Show Grand Total</label>
                                                    </div>
                                                </div>

                                                <div class="col-md-6 col-lg-4 mt-2" id="show_mrp_container" style="{{ \App\Models\SalesInvoice::isRawMaterialOrScrapStore(old('store_id', isset($invoice) ? $invoice->store_id : 3)) ? 'display: none;' : '' }}">
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="checkbox" id="show_mrp" name="show_fields[]" value="mrp" {{ in_array('mrp', $selected_fields) ? 'checked' : '' }}>
                                                        <label class="form-check-label" for="show_mrp">Show MRP</label>
                                                    </div>
                                                </div>

                                                <div class="col-md-6 col-lg-4 mt-2">
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="checkbox" id="show_price" name="show_fields[]" value="price" {{ in_array('price', $selected_fields) ? 'checked' : '' }}>
                                                        <label class="form-check-label" for="show_price">Show Price</label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Show Fields in Delivery Order PDF -->
                                        <div class="border-top pt-5 mt-5" id="delivery_order_show_fields_section" style="{{ \App\Models\SalesInvoice::isRawMaterialOrScrapStore(old('store_id', isset($invoice) ? $invoice->store_id : 3)) ? 'display: none;' : '' }}">
                                            <h6 class="fw-bold mb-2">Show in Delivery Order PDF</h6>
                                            <div class="row">
                                                @php
                                                    $selected_delivery_fields = old(
                                                        'delivery_show_fields',
                                                        isset($invoice->delivery_show_fields)
                                                            ? $invoice->delivery_show_fields
                                                            : ['mrp', 'price', 'art_no'],
                                                    );
                                                @endphp
                                                <div class="col-md-6 col-lg-4 mt-2">
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="checkbox" id="delivery_show_mrp" name="delivery_show_fields[]" value="mrp" {{ in_array('mrp', $selected_delivery_fields) ? 'checked' : '' }}>
                                                        <label class="form-check-label" for="delivery_show_mrp">Show Retail Price (MRP)</label>
                                                    </div>
                                                </div>

                                                <div class="col-md-6 col-lg-4 mt-2">
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="checkbox" id="delivery_show_price" name="delivery_show_fields[]" value="price" {{ in_array('price', $selected_delivery_fields) ? 'checked' : '' }}>
                                                        <label class="form-check-label" for="delivery_show_price">Show Unit Price</label>
                                                    </div>
                                                </div>

                                                <div class="col-md-6 col-lg-4 mt-2">
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="checkbox" id="delivery_show_art_no" name="delivery_show_fields[]" value="art_no" {{ in_array('art_no', $selected_delivery_fields) ? 'checked' : '' }}>
                                                        <label class="form-check-label" for="delivery_show_art_no">Show Art No</label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-12 col-lg-6">
                            <div class="card h-100">
                                <div class="card-body">
                                    <div class="card-header-box mb-4">
                                        <h5 class="mb-0">Invoice Summary</h5>
                                    </div>
                                    <div class="summary-box px-2">
                                        <div class="d-flex justify-content-between align-items-center mb-5">
                                            <span class="text-secondary fw-medium">Total Quantity:</span>
                                            <span class="fw-bold mb-0" id="total_qty_val">{{ old('total_qty', isset($invoice) && isset($invoice->items) ? number_format($invoice->items->sum('quantity'), 2, '.', '') : '0.00') }}</span>
                                            <input type="hidden" name="total_qty" id="total_qty" value="{{ old('total_qty', isset($invoice) && isset($invoice->items) ? number_format($invoice->items->sum('quantity'), 2, '.', '') : '0.00') }}">
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center mb-5">
                                            <span class="text-secondary fw-medium">Sub total:</span>
                                            <span class="fw-bold mb-0" id="sub_total_val">{{ old('sub_total', isset($invoice) ? number_format($invoice->sub_total, 2, '.', '') : '0.00') }}</span>
                                            <input type="hidden" name="sub_total" id="sub_total" value="{{ old('sub_total', isset($invoice) ? number_format($invoice->sub_total, 2, '.', '') : '0.00') }}">
                                        </div>
                                        <div class="d-flex justify-content-between align-items-start mb-3">
                                            <div class="d-flex flex-column">
                                                <div class="d-flex align-items-center">
                                                    <span class="text-secondary fw-medium me-2">Sales Discount (%):</span>
                                                    <input type="number" step="any" min="0" class="form-control form-control-sm text-end @error('sales_discount') is-invalid @enderror" style="width: 80px;" name="sales_discount" id="sales_discount" value="{{ old('sales_discount', isset($invoice) ? number_format($invoice->sales_discount > 0 ? $invoice->sales_discount : $invoice->discount_percent, 2, '.', '') : '0.00') }}">
                                                </div>
                                                @error('sales_discount')
                                                    <div class="text-danger small mt-1">{{ $message }}</div>
                                                @enderror
                                            </div>
                                            <span class="fw-bold" id="sales_discount_amount_val">
                                                ₹0.00
                                            </span>
                                        </div>
                                        <div
                                            class="d-flex justify-content-between align-items-center mb-3 pb-3 border-bottom">
                                            <div class="d-flex flex-column">
                                                <div class="d-flex align-items-center">
                                                    <span class="text-secondary fw-medium me-2">Box Discount (₹/pc):</span>
                                                    <input type="number" step="any" min="0" class="form-control form-control-sm text-end" style="width: 80px;" name="box_discount_amount" id="box_discount_amount" value="{{ old('box_discount_amount', isset($invoice) ? number_format($invoice->box_discount_amount, 2, '.', '') : '0.00') }}">
                                                </div>
                                                @error('box_discount_amount')
                                                    <div class="text-danger small mt-1">{{ $message }}</div>
                                                @enderror
                                            </div>
                                            <span class="fw-bold mb-0" id="box_discount_amount_val">₹0.00</span>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center mb-3">
                                            <span class="text-secondary fw-medium">Total Discount Amount:</span>
                                            <span class="fw-bold mb-0 text-danger" id="discount_val">₹0.00</span>
                                            <input type="hidden" name="discount" id="discount"
                                                value="{{ old('discount', isset($invoice) ? number_format($invoice->discount, 2, '.', '') : '0.00') }}">
                                            <input type="hidden" name="discount_percent" id="discount_percent"
                                                value="{{ old('discount_percent', isset($invoice) ? number_format($invoice->discount_percent, 2, '.', '') : '0.00') }}">
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center mb-3">
                                            <span class="text-secondary fw-medium">Courier Charge:</span>
                                            <span class="fw-bold mb-0"
                                                id="other_charges_val">₹{{ old('other_charges', isset($invoice) ? number_format($invoice->other_charges, 2, '.', '') : '0.00') }}</span>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center mb-3"
                                            style="display: none !important;">
                                            <span class="text-secondary fw-medium">Pre-GST Charges:</span>
                                            <span class="fw-bold mb-0"
                                                id="pre_gst_charges_val">{{ old('pre_gst_charges', isset($invoice) ? number_format($invoice->pre_gst_charges, 2, '.', '') : '0.00') }}</span>
                                            <input type="hidden" name="pre_gst_charges" id="pre_gst_charges"
                                                value="{{ old('pre_gst_charges', isset($invoice) ? number_format($invoice->pre_gst_charges, 2, '.', '') : '0.00') }}">
                                        </div>
                                        <div id="negative_net_warning" class="alert alert-warning text-dark d-none mt-3"
                                            style="font-size: 12px; padding: 10px;">
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center mb-4">
                                            <span class="text-secondary fw-medium">Net Amount (Before Tax):</span>
                                            <span class="fw-bold h5 mb-0"
                                                id="total_val">{{ old('total', isset($invoice) ? number_format($invoice->total, 2, '.', '') : '0.00') }}</span>
                                            <input type="hidden" name="total" id="total"
                                                value="{{ old('total', isset($invoice) ? number_format($invoice->total, 2, '.', '') : '0.00') }}">
                                        </div>
                                        {{-- <div class="d-flex justify-content-between align-items-center mb-5">
                                        <span class="text-secondary fw-medium">Commission Amount:</span>
                                        <span class="fw-bold" id="commission_amount_val">{{ old('commission_amount', isset($invoice) ? number_format($invoice->commission_amount, 2, '.', '') : '0.00') }}</span>
                                        <input type="hidden" name="commission_amount" id="commission_amount" value="{{ old('commission_amount', isset($invoice) ? number_format($invoice->commission_amount, 2, '.', '') : '0.00') }}">
                                    </div> --}}
                                        @php
                                            $custStateId = isset($invoice) && $invoice->customer ? $invoice->customer->state_id : null;
                                            $compStateId = $setting->state_id ?? 1;
                                            $isInvoiceOtherState = ($custStateId && $compStateId) ? ($custStateId != $compStateId) : (isset($invoice) && $invoice->other_state);
                                        @endphp
                                        <div class="mb-4 pt-2 border-top">
                                            <label class="text-secondary fw-medium mb-2 d-block">Other State?</label>
                                            <div class="d-flex gap-4">
                                                <div class="form-check">
                                                    <input class="form-check-input" type="radio" name="other_state"
                                                        id="other_state_yes" value="yes"
                                                        {{ old('other_state', $isInvoiceOtherState ? 'yes' : 'no') == 'yes' ? 'checked' : '' }}
                                                        onclick="return false;">
                                                    <label class="form-check-label" for="other_state_yes">Yes</label>
                                                </div>
                                                <div class="form-check">
                                                    <input class="form-check-input" type="radio" name="other_state"
                                                        id="other_state_no" value="no"
                                                        {{ old('other_state', $isInvoiceOtherState ? 'yes' : 'no') == 'no' ? 'checked' : '' }}
                                                        onclick="return false;">
                                                    <label class="form-check-label" for="other_state_no">No</label>
                                                </div>
                                            </div>
                                        </div>
                                        <div id="igst_section" style="display:none;">
                                            <div class="row g-2 align-items-center mb-3">
                                                <div class="col-4"><span class="text-secondary fw-medium">IGST</span>
                                                </div>
                                                <div class="col-8 d-flex align-items-center">
                                                    <div class="input-group input-group-sm ms-auto" style="width: 140px;">
                                                        <input type="number" min="0" step="any"
                                                            name="igst_percent" id="igst_percent"
                                                            class="form-control text-end"
                                                            value="{{ old('igst_percent', isset($invoice) ? number_format($invoice->igst_percent, 2, '.', '') : '0.00') }}"
                                                            readonly>
                                                        <span class="input-group-text bg-white">%</span>
                                                    </div>
                                                    <span class="fw-bold ms-3" style="text-align: right;"
                                                        id="igst_val">{{ old('igst', isset($invoice) ? number_format($invoice->igst, 2, '.', '') : '0.00') }}</span>
                                                    <input type="hidden" name="igst" id="igst"
                                                        value="{{ old('igst', isset($invoice) ? number_format($invoice->igst, 2, '.', '') : '0.00') }}">
                                                </div>
                                                <span
                                                    class="text-danger text-end mt-1 small">{{ $errors->first('igst_percent') ?: $errors->first('igst_amount') }}</span>
                                            </div>
                                        </div>
                                        <div id="cgst_sgst_section">
                                            <div class="row g-2 align-items-center mb-2">
                                                <div class="col-4"><span class="text-secondary fw-medium">CGST</span>
                                                </div>
                                                <div class="col-8 d-flex align-items-center">
                                                    <div class="input-group input-group-sm ms-auto" style="width: 140px;">
                                                        <input type="number" min="0" step="any"
                                                            name="cgst_percent" id="cgst_percent"
                                                            class="form-control text-end"
                                                            value="{{ old('cgst_percent', isset($invoice) ? number_format($invoice->cgst_percent, 2, '.', '') : '0.00') }}"
                                                            readonly>
                                                        <span class="input-group-text bg-white">%</span>
                                                    </div>
                                                    <span class="fw-bold ms-3" style="text-align: right;"
                                                        id="cgst_val">{{ old('cgst', isset($invoice) ? number_format($invoice->cgst, 2, '.', '') : '0.00') }}</span>
                                                    <input type="hidden" name="cgst" id="cgst"
                                                        value="{{ old('cgst', isset($invoice) ? number_format($invoice->cgst, 2, '.', '') : '0.00') }}">
                                                </div>
                                                <span
                                                    class="text-danger text-end mt-1 small">{{ $errors->first('cgst_percent') ?: $errors->first('cgst_amount') }}</span>
                                            </div>
                                            <div class="row g-2 align-items-center mb-3">
                                                <div class="col-4"><span class="text-secondary fw-medium">SGST</span>
                                                </div>
                                                <div class="col-8 d-flex align-items-center">
                                                    <div class="input-group input-group-sm ms-auto" style="width: 140px;">
                                                        <input type="number" min="0" step="any"
                                                            name="sgst_percent" id="sgst_percent"
                                                            class="form-control text-end"
                                                            value="{{ old('sgst_percent', isset($invoice) ? number_format($invoice->sgst_percent, 2, '.', '') : '0.00') }}"
                                                            readonly>
                                                        <span class="input-group-text bg-white">%</span>
                                                    </div>
                                                    <span class="fw-bold ms-3" style="text-align: right;"
                                                        id="sgst_val">{{ old('sgst', isset($invoice) ? number_format($invoice->sgst, 2, '.', '') : '0.00') }}</span>
                                                    <input type="hidden" name="sgst" id="sgst"
                                                        value="{{ old('sgst', isset($invoice) ? number_format($invoice->sgst, 2, '.', '') : '0.00') }}">
                                                </div>
                                                <span
                                                    class="text-danger text-end mt-1 small">{{ $errors->first('sgst_percent') ?: $errors->first('sgst_amount') }}</span>
                                            </div>
                                        </div>
                                        <div
                                            class="d-flex justify-content-between align-items-center py-2 border-top border-bottom mb-3">
                                            <span class="text-secondary fw-medium">Tax Amount:</span>
                                            <span class="fw-bold"
                                                id="tax_amount_val">{{ old('tax_amount', isset($invoice) ? number_format($invoice->tax_amount, 2, '.', '') : '0.00') }}</span>
                                            <input type="hidden" name="tax_amount" id="tax_amount"
                                                value="{{ old('tax_amount', isset($invoice) ? number_format($invoice->tax_amount, 2, '.', '') : '0.00') }}">
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center mb-3"
                                            style="display: none !important;">
                                            <span class="text-secondary fw-medium">Post GST charges:</span>
                                            <span class="fw-bold mb-0"
                                                id="post_gst_charges_val">{{ old('post_gst_charges', isset($invoice) ? number_format($invoice->post_gst_charges, 2, '.', '') : '0.00') }}</span>
                                            <input type="hidden" name="post_gst_charges" id="post_gst_charges"
                                                value="{{ old('post_gst_charges', isset($invoice) ? number_format($invoice->post_gst_charges, 2, '.', '') : '0.00') }}">
                                        </div>
                                        <div class="row g-2 align-items-center mb-1 pb-1">
                                            <div class="col-4"><span class="text-secondary fw-medium">Total Before Round
                                                    Off:</span></div>
                                            <div class="col-8 d-flex align-items-center justify-content-end">
                                                <input type="text" id="total_before_round_off"
                                                    class="form-control-plaintext form-control-sm text-end fw-bold"
                                                    style="width: 100px;" value="0.00" readonly>
                                            </div>
                                        </div>
                                        <div class="row g-2 align-items-center mb-3 pb-3 border-bottom">
                                            <div class="col-4"><span class="text-secondary fw-medium">Round Off:</span>
                                            </div>
                                            <div class="col-8 d-flex align-items-center justify-content-end">
                                                <div class="d-flex gap-3 me-3">
                                                    <input type="hidden" name="round_off_type" id="round_off_type"
                                                        value="{{ old('round_off_type', isset($invoice) ? $invoice->round_off_type : 'Add') }}">
                                                </div>
                                                <input type="text" id="round_off_display"
                                                    class="form-control-plaintext form-control-sm text-end fw-bold"
                                                    style="width: 100px;" value="0.00" readonly>
                                                <input type="hidden" name="round_off" id="round_off"
                                                    value="{{ old('round_off', isset($invoice) ? number_format($invoice->round_off, 2, '.', '') : '0.00') }}">
                                            </div>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center mb-4">
                                            <span class="fw-bold mb-0">Grand Total:</span>
                                            <span class="fw-bold mb-0 text-primary"
                                                id="grand_total_val">{{ old('grand_total', isset($invoice) ? number_format($invoice->grand_total, 2, '.', '') : '0.00') }}</span>
                                            <input type="hidden" name="grand_total" id="grand_total"
                                                value="{{ old('grand_total', isset($invoice) ? number_format($invoice->grand_total, 2, '.', '') : '0.00') }}">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="card mb-4 mt-4">
                            <div class="card-body">
                                <div class="card-header-box">
                                    <h5>Transport & E-Way Bill Details</h5>
                                </div>
                                <div class="row g-4">
                                    <div class="col-md-6 col-xl-3">
                                        <div class="form-floating form-floating-outline">
                                            <select name="transport_mode" id="transport_mode" class="form-select select2"
                                                data-placeholder="Select Transport Mode">
                                                <option value="">Select Transport Mode</option>
                                                @foreach ($transportModes as $mode)
                                                    <option value="{{ $mode->id }}"
                                                        {{ old('transport_mode', isset($invoice) ? $invoice->transport_mode : '') == $mode->id ? 'selected' : '' }}>
                                                        {{ $mode->name }}</option>
                                                @endforeach
                                            </select>
                                            <label for="transport_mode">Transport Mode</label>
                                        </div>
                                    </div>
                                    <div class="col-md-6 col-xl-3">
                                        <div class="form-floating form-floating-outline">
                                            <input type="text" class="form-control" id="transporter_name"
                                                name="transporter_name" placeholder="Transporter Name"
                                                value="{{ old('transporter_name', isset($invoice) ? $invoice->transporter_name : '') }}">
                                            <label for="transporter_name">Transporter Name</label>
                                        </div>
                                    </div>
                                    <div class="col-md-6 col-xl-3">
                                        <div class="form-floating form-floating-outline">
                                            <input type="text"
                                                class="form-control @error('transporter_id') is-invalid @enderror"
                                                id="transporter_id" name="transporter_id" placeholder="Transporter GSTIN"
                                                value="{{ old('transporter_id', isset($invoice) ? $invoice->transporter_id : '') }}">
                                            <label for="transporter_id">Transporter GSTIN / ID</label>
                                            @error('transporter_id')
                                                <div class="text-danger small mt-1">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                    <div class="col-md-6 col-xl-3">
                                        <div class="form-floating form-floating-outline">
                                            <input type="text"
                                                class="form-control @error('vehicle_no') is-invalid @enderror"
                                                id="vehicle_no" name="vehicle_no" placeholder="Vehicle No"
                                                value="{{ old('vehicle_no', isset($invoice) ? $invoice->vehicle_no : '') }}">
                                            <label for="vehicle_no">Vehicle No</label>
                                            @error('vehicle_no')
                                                <div class="text-danger small mt-1">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                    <div class="col-md-6 col-xl-3">
                                        <div class="form-floating form-floating-outline">
                                            <select name="veh_type" id="veh_type" class="form-select select2">
                                                <option value="R"
                                                    {{ old('veh_type', isset($invoice) ? $invoice->veh_type : 'R') == 'R' ? 'selected' : '' }}>
                                                    Regular</option>
                                                <option value="O"
                                                    {{ old('veh_type', isset($invoice) ? $invoice->veh_type : '') == 'O' ? 'selected' : '' }}>
                                                    ODC (Over Dimensional Cargo)</option>
                                            </select>
                                            <label for="veh_type">Vehicle Type</label>
                                        </div>
                                    </div>
                                    <div class="col-md-6 col-xl-3">
                                        <div class="form-floating form-floating-outline">
                                            <style>
                                                /* Hide spinners for number input */
                                                input[type=number].no-spinners::-webkit-inner-spin-button,
                                                input[type=number].no-spinners::-webkit-outer-spin-button {
                                                    -webkit-appearance: none;
                                                    margin: 0;
                                                }

                                                input[type=number].no-spinners {
                                                    -moz-appearance: textfield;
                                                }
                                            </style>
                                            <input type="number" step="any" class="form-control no-spinners"
                                                id="transport_distance" name="transport_distance"
                                                placeholder="Distance (in km)"
                                                value="{{ old('transport_distance', isset($invoice) ? $invoice->transport_distance : '') }}"
                                                onkeydown="if(event.key==='ArrowUp' || event.key==='ArrowDown') event.preventDefault();">
                                            <label for="transport_distance">Distance (in km)</label>
                                        </div>
                                    </div>
                                    <div class="col-md-6 col-xl-3">
                                        <div class="form-floating form-floating-outline">
                                            <input type="text"
                                                class="form-control bg-light @error('tran_doc_no') is-invalid @enderror"
                                                id="tran_doc_no" name="tran_doc_no"
                                                placeholder="Auto-updated from Transport Booking"
                                                value="{{ old('tran_doc_no', isset($invoice) ? ($invoice->tran_doc_no ?: $invoice->lr_no) : '') }}"
                                                readonly
                                                style="cursor: not-allowed; background-color: #f8f9fa;">
                                            <label for="tran_doc_no">Transport Doc No / LR No</label>
                                            @error('tran_doc_no')
                                                <div class="text-danger small mt-1">{{ $message }}</div>
                                            @enderror
                                        </div>
                                        <small class="text-muted d-block mt-1">
                                            <i class="ri-information-line me-1"></i>Auto-updated from Transport Booking
                                        </small>
                                    </div>
                                    <div class="col-md-6 col-xl-3">
                                        <div class="form-floating form-floating-outline">
                                            <input type="text" class="form-control bg-light" id="bottom_tran_doc_date"
                                                placeholder="Auto-filled from Dispatched Date"
                                                value="{{ old('tran_doc_date', isset($invoice) && $invoice->tran_doc_date ? \Carbon\Carbon::parse($invoice->tran_doc_date)->format('d-m-Y') : date('d-m-Y')) }}"
                                                readonly
                                                style="cursor: not-allowed; background-color: #f8f9fa;">
                                            <label for="bottom_tran_doc_date">Transport Doc Date</label>
                                        </div>
                                        <small class="text-muted d-block mt-1">
                                            <i class="ri-check-line text-success me-1"></i>Auto-filled from Dispatched Date
                                        </small>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="text-end mt-4">
                            <button type="submit" class="btn btn-primary">Submit</button>
                            <a href="{{ url('sales_invoices') }}" class="btn btn-secondary">Cancel</a>
                        </div>
                </form>
            </div>
        </div>
    </div>
    
    <style>
        .art-no-filter-row {
            display: flex;
            justify-content: flex-end;
            margin-bottom: 1rem;
        }

        .art-no-filter-input {
            width: 280px;
        }

        @media (max-width: 767.98px) {
            .art-no-filter-input {
                max-width: 100%;
            }
        }

    </style>
    <script src="https://code.jquery.com/ui/1.13.2/jquery-ui.min.js"></script>
    <script src="https://unpkg.com/html5-qrcode" type="text/javascript"></script>
    <script>
        window.barcodeAliases = @json($barcodeAliases ?? []);
        function updateColorFromArtNo($row) {
            let artNo = $row.find('input[name$="[art_no]"]').val();
            if (!artNo) {
                artNo = $row.find('.art-no-text').text();
            }
            if (!artNo) {
                artNo = $row.find('.art-no').val();
            }
            artNo = String(artNo || '').trim();

            let color = 'A';
            if (artNo) {
                let parts = artNo.split('-');
                if (parts.length > 1) {
                    color = parts[parts.length - 1];
                }
            }

            let $colorSpan = $row.find('.color-text');
            if ($colorSpan.length) $colorSpan.text(color);

            let $colorInput = $row.find('input[name$="[api_color]"], .api-color');
            if ($colorInput.length) {
                $colorInput.val(color);
                $colorInput.prop('readonly', true).attr('tabindex', '-1');
            }

            let $colorName = $row.find('input[name$="[color_name]"], .color-name');
            if ($colorName.length) $colorName.val(color);
        }

        $(document).ready(function() {
            if ($.fn.flatpickr) {
                $('#tran_doc_date').flatpickr({
                    dateFormat: 'd-m-Y',
                    allowInput: true,
                    onChange: function(selectedDates, dateStr) {
                        $('#bottom_tran_doc_date').val(dateStr);
                    }
                });
            }
            $('#tran_doc_date').on('change input', function() {
                $('#bottom_tran_doc_date').val($(this).val());
            });
            if ($('#tran_doc_date').val()) {
                $('#bottom_tran_doc_date').val($('#tran_doc_date').val());
            }

            $('.item-row').each(function() {
                updateColorFromArtNo($(this));
            });
            setTimeout(function() {
                if ($.fn.select2 && $('#item-rows .select2-rack').length) {
                    $('#item-rows .select2-rack').each(function() {
                        var $rackSel = $(this);
                        if ($rackSel.hasClass('select2-hidden-accessible')) {
                            $rackSel.select2('destroy');
                        }
                        $rackSel.select2({
                            width: '100%',
                            placeholder: 'Select Rack',
                            closeOnSelect: false,
                            dropdownParent: $('body')
                        });
                    });
                }
            }, 50);
            let $firstError = $('.is-invalid, .text-danger:visible, .alert-danger:visible').first();
            if ($firstError.length) {
                $('html, body').animate({
                    scrollTop: $firstError.offset().top - 120
                }, 400);
                $firstError.focus();
            }
            const observer = new MutationObserver(function(mutations) {
                mutations.forEach(function(mutation) {
                    if (mutation.addedNodes && mutation.addedNodes.length > 0) {
                        $(mutation.addedNodes).each(function() {
                            if (typeof $(this).hasClass === 'function' && $(this).hasClass(
                                    'item-row')) {
                                updateColorFromArtNo($(this));
                            }
                        });
                    }
                });
            });

            if (document.getElementById('item-rows')) {
                observer.observe(document.getElementById('item-rows'), {
                    childList: true,
                    subtree: true
                });
            }
            if (document.getElementById('open-order-item-rows')) {
                observer.observe(document.getElementById('open-order-item-rows'), {
                    childList: true,
                    subtree: true
                });
            }
            $('.select2').select2({
                width: '100%',
                dropdownParent: $('body')
            });
            var preselectedCustomer = $('#customer_id').val();
            var rawSoIds = @json(old('so_ids', isset($invoice) && $invoice->so_ids ? (json_decode($invoice->so_ids, true) ?: []) : []));
            var preselectedSoIds = Array.isArray(rawSoIds) ? rawSoIds.map(String) : (rawSoIds ? [String(rawSoIds)] : []);

            window.loadCustomerSalesOrders = function(keepSelected = false) {
                var customerId = $('#customer_id').val();
                var brandId = $('#brand_id').val();
                var storeId = window.getSelectedStoreIds().join(',');
                var soSelect = $('#so_ids');

                if (!customerId) {
                    soSelect.empty().val(null).trigger('change.select2');
                    window.availableSOItems = [];
            if (window.isEditMode && $('#so_id').val() && $('#so_id').val().length > 0) {
                $.ajax({
                    url: "{{ url('sales_invoices/get-multiple-sale-orders-details') }}",
                    type: "POST",
                    data: {
                        _token: "{{ csrf_token() }}",
                        so_ids: $('#so_id').val(),
                        store_id: $('#store_id').val(),
                        store_ids: ($('#store_ids').val() || [])
                    },
                    success: function(res) {
                        if (res && res.success && Array.isArray(res.items)) {
                            window.availableSOItems = res.items;
                        }
                    }
                });
            }
                    return;
                }

                var currentVal = soSelect.val();
                var currentSelected = keepSelected
                    ? ((Array.isArray(currentVal) && currentVal.length > 0) ? currentVal.map(String) : preselectedSoIds)
                    : [];

                $.ajax({
                    url: "{{ url('sales_invoices/get-customer-sales-orders') }}",
                    type: "GET",
                    data: {
                        customer_id: customerId,
                        brand_id: brandId,
                        store_id: storeId,
                        invoice_id: "{{ isset($invoice) ? $invoice->id : '' }}"
                    },
                    success: function(response) {
                        if (response.success) {
                            soSelect.empty();
                            if (response.customer_transport_name) {
                                $('#transporter_name').val(response.customer_transport_name);
                            }
                            var validSelected = [];
                            $.each(response.data, function(index, so) {
                                var isSel = currentSelected.includes(so.id.toString());
                                if (isSel) validSelected.push(so.id.toString());
                                soSelect.append(new Option(
                                    so.so_no + ' (Pending: ' + so.pending_qty + ')',
                                    so.id,
                                    isSel,
                                    isSel
                                ));
                            });
                            @if((isset($invoice) || old('so_ids')) && isset($saleOrders))
                                @foreach($saleOrders as $existingSo)
                                    if (!soSelect.find('option[value="{{ $existingSo->id }}"]').length) {
                                        var isSel = currentSelected.includes("{{ $existingSo->id }}");
                                        if (isSel) {
                                            validSelected.push("{{ $existingSo->id }}");
                                            soSelect.append(new Option("{{ $existingSo->so_no }}", "{{ $existingSo->id }}", true, true));
                                        }
                                    }
                                @endforeach
                            @endif
                            soSelect.val(validSelected).trigger('change.select2');
                        }
                    }
                });
            };

            if (preselectedCustomer) {
                window.loadCustomerSalesOrders(true);

                if (preselectedSoIds.length > 0) {
                    $.ajax({
                        url: "{{ url('sales_invoices/get-multiple-sale-orders-details') }}",
                        type: "POST",
                        data: {
                            so_ids: preselectedSoIds,
                            store_id: $('#store_id').val(),
                            store_ids: ($('#store_ids').val() || []),
                            _token: "{{ csrf_token() }}"
                        },
                        success: function(data) {
                            if (data.success) {
                                window.availableSOItems = data.items;
                            }
                        }
                    });
                }
            }
            let initialCustStateId = $('#customer_id').find(':selected').data('state-id');
            let initialCompStateId = "{{ $setting->state_id ?? $web_settings->state_id ?? 1 }}";

            if (initialCustStateId && initialCompStateId) {
                if (initialCustStateId == initialCompStateId) {
                    $('#other_state_no').prop('checked', true);
                    $('#igst_section').hide();
                    $('#cgst_sgst_section').show();
                    $('#cgst_percent').val("{{ $setting->cgst ?? $web_settings->cgst ?? 2.5 }}");
                    $('#sgst_percent').val("{{ $setting->sgst ?? $web_settings->sgst ?? 2.5 }}");
                    $('#igst_percent').val(0);
                } else {
                    $('#other_state_yes').prop('checked', true);
                    $('#igst_section').show();
                    $('#cgst_sgst_section').hide();
                    $('#igst_percent').val("{{ $setting->igst ?? $web_settings->igst ?? 5.0 }}");
                    $('#cgst_percent').val(0);
                    $('#sgst_percent').val(0);
                }
            } else {
                if ($('input[name="other_state"]:checked').val() == 'yes') {
                    $('#igst_section').show();
                    $('#cgst_sgst_section').hide();
                } else {
                    $('#igst_section').hide();
                    $('#cgst_sgst_section').show();
                }
            }

            if ({{ isset($invoice) || old('items') ? 'true' : 'false' }}) {
                calculateTotals();
            }


            $('#customer_id').on('change', function() {
                if (typeof window.loadCustomerSalesOrders === 'function') {
                    window.loadCustomerSalesOrders(false);
                }
            });

            $('#so_ids').on('change', function() {
                var soIds = $(this).val();
                if (soIds && soIds.length > 0) {
                    $.ajax({
                        url: "{{ url('sales_invoices/get-multiple-sale-orders-details') }}",
                        type: "POST",
                        data: {
                            so_ids: soIds,
                            _token: "{{ csrf_token() }}"
                        },
                        success: function(data) {
                            if (data.success) {
                                if (window.getSelectedStoreIds().length === 0 && data.store_id) {
                                    $('#store_id').val([String(data.store_id)]).trigger('change');
                                }
                                if (!$('#agent_id').val()) $('#agent_id').val(data.agent_id)
                                    .trigger('change');
                                if (!$('#commission_percent').val()) $('#commission_percent')
                                    .val(data.commission_percent);
                                if (!$('#address').val()) $('#address').val(data
                                    .shipping_address);
                                if (!$('#transporter_name').val()) $('#transporter_name').val(
                                    data.transporter_name);
                                if (data.transport_gst_no && !$('#transporter_id').val()) {
                                    $('#transporter_id').val(data.transport_gst_no);
                                }
                                if (data.transport_mode_id) {
                                    $('#transport_mode').val(data.transport_mode_id).trigger(
                                        'change');
                                } else {
                                    $('#transport_mode').val('').trigger('change');
                                }
                                let customerStateId = $('#customer_id').find(':selected').data('state-id');
                                let companyStateId = "{{ $setting->state_id ?? $web_settings->state_id ?? 1 }}";
                                let isCustOtherState = (customerStateId && companyStateId) ? (customerStateId != companyStateId) : (data.other_state == 'yes');

                                if (isCustOtherState) {
                                    $('#other_state_yes').prop('checked', true);
                                    $('#igst_section').show();
                                    $('#cgst_sgst_section').hide();
                                    $('#igst_percent').val("{{ $setting->igst ?? $web_settings->igst ?? 5.0 }}");
                                    $('#cgst_percent').val(0);
                                    $('#sgst_percent').val(0);
                                } else {
                                    $('#other_state_no').prop('checked', true);
                                    $('#igst_section').hide();
                                    $('#cgst_sgst_section').show();
                                    $('#cgst_percent').val("{{ $setting->cgst ?? $web_settings->cgst ?? 2.5 }}");
                                    $('#sgst_percent').val("{{ $setting->sgst ?? $web_settings->sgst ?? 2.5 }}");
                                    $('#igst_percent').val(0);
                                }

                                if (!$('#discount_percent').val() || $('#discount_percent')
                                    .val() == '0.00') {
                                    $('#discount_percent').val(data.discount_percent || 0);
                                }
                                if (data.sales_discount !== undefined) {
                                    $('#sales_discount_val').text(parseFloat(data
                                        .sales_discount).toFixed(2) + '%');
                                    $('#sales_discount').val(parseFloat(data.sales_discount)
                                        .toFixed(2));
                                }
                                if (data.pre_gst_charges !== undefined) {
                                    $('#pre_gst_charges_val').text(parseFloat(data
                                        .pre_gst_charges).toFixed(2));
                                    $('#pre_gst_charges').val(parseFloat(data.pre_gst_charges)
                                        .toFixed(2));
                                }
                                if (data.courier_charge !== undefined) {
                                    $('#other_charges_val').text('₹' + parseFloat(data.courier_charge).toFixed(2));
                                    $('#other_charges').val(parseFloat(data.courier_charge)
                                        .toFixed(2));
                                }
                                if (data.post_gst_charges !== undefined) {
                                    $('#post_gst_charges_val').text(parseFloat(data
                                        .post_gst_charges).toFixed(2));
                                    $('#post_gst_charges').val(parseFloat(data.post_gst_charges)
                                        .toFixed(2));
                                }
                                if (data.box_discount_amount !== undefined) {
                                    $('#box_discount_amount_val').text('₹' + parseFloat(data
                                        .box_discount_amount).toFixed(2));
                                    $('#box_discount_amount').val(parseFloat(data
                                        .box_discount_amount).toFixed(2));
                                }
                                if (data.igst_percent !== undefined && data.igst_percent !== null) $('#igst_percent').val(data.igst_percent);
                                if (data.cgst_percent !== undefined && data.cgst_percent !== null) $('#cgst_percent').val(data.cgst_percent);
                                if (data.sgst_percent !== undefined && data.sgst_percent !== null) $('#sgst_percent').val(data.sgst_percent);

                                window.availableSOItems = data.items;
                                if (window.isEditMode !== true) {}
                                $('#barcode_scanner').focus();
                                calculateTotals();
                            }
                        }
                    });
                } else {
                    window.availableSOItems = [];
            if (window.isEditMode && $('#so_id').val() && $('#so_id').val().length > 0) {
                $.ajax({
                    url: "{{ url('sales_invoices/get-multiple-sale-orders-details') }}",
                    type: "POST",
                    data: {
                        _token: "{{ csrf_token() }}",
                        so_ids: $('#so_id').val(),
                        store_id: $('#store_id').val(),
                        store_ids: ($('#store_ids').val() || [])
                    },
                    success: function(res) {
                        if (res && res.success && Array.isArray(res.items)) {
                            window.availableSOItems = res.items;
                        }
                    }
                });
            }
                }
            });

            window.isEditMode = {{ isset($invoice) ? 'true' : 'false' }};
            window.einvoiceStatus = "{{ isset($invoice) ? $invoice->einvoice_status : '' }}";
            window.isDispatched =
                "{{ isset($invoice) && $invoice->delivery_status === 'Dispatched' ? 'true' : 'false' }}";
            window.isBooked = "{{ $isBooked ? 'true' : 'false' }}";
            window.isInvoiceLocked = {{ $isInvoiceLocked ? 'true' : 'false' }};
            window.availableSOItems = [];
            if (window.isEditMode && $('#so_id').val() && $('#so_id').val().length > 0) {
                $.ajax({
                    url: "{{ url('sales_invoices/get-multiple-sale-orders-details') }}",
                    type: "POST",
                    data: {
                        _token: "{{ csrf_token() }}",
                        so_ids: $('#so_id').val(),
                        store_id: $('#store_id').val(),
                        store_ids: ($('#store_ids').val() || [])
                    },
                    success: function(res) {
                        if (res && res.success && Array.isArray(res.items)) {
                            window.availableSOItems = res.items;
                        }
                    }
                });
            }

            function getRowArtNo($row) {
                return String(
                    $row.find('.art-no').val() ||
                    $row.find('.art-no-input').val() ||
                    $row.find('input[name*="[art_no]"]').val() ||
                    $row.find('.art-no-text').text() ||
                    ''
                ).trim().toLowerCase();
            }

            function getRowSize($row) {
                return String(
                    $row.find('.size-id').val() ||
                    $row.find('.size-name').val() ||
                    $row.find('.size-input').val() ||
                    $row.find('input[name*="[size_name]"]').val() ||
                    $row.find('input[name*="[size]"]').val() ||
                    $row.find('.size-text').text() ||
                    ''
                ).trim().toLowerCase();
            }

            function getRowSku($row) {
                return String(
                    $row.find('.sku-input').val() ||
                    $row.find('.sku-text').text() ||
                    $row.find('input[name*="[sku]"]').val() ||
                    ''
                ).trim().toLowerCase();
            }

            function toggleFilterEmptyRow($tbody, visibleCount, colspan, isFiltering) {
                let $emptyRow = $tbody.find('.art-no-filter-empty-row');
                if (isFiltering && visibleCount === 0) {
                    if (!$emptyRow.length) {
                        $tbody.append(
                            `<tr class="art-no-filter-empty-row"><td colspan="${colspan}" class="text-center text-muted py-3">No matching items found</td></tr>`
                        );
                    }
                } else {
                    $emptyRow.remove();
                }
            }

            function applyArtNoFilter() {
                let term = ($('#art_no_filter').val() || '').trim().toLowerCase();
                let isFiltering = term.length > 0;

                let $itemRows = $('#item-rows .item-row');
                let itemVisibleCount = 0;
                $itemRows.each(function() {
                    let $row = $(this);
                    let matches = !isFiltering || getRowArtNo($row).includes(term) || getRowSize($row).includes(term) || getRowSku($row).includes(term);
                    $row.toggle(matches);
                    if (matches) {
                        itemVisibleCount++;
                    }
                });
                toggleFilterEmptyRow($('#item-rows tbody').length ? $('#item-rows tbody') : $('#item-rows'), itemVisibleCount, 11, isFiltering);
            }

            function applyOpenOrderArtNoFilter() {
                let term = ($('#open_order_art_no_filter').val() || '').trim().toLowerCase();
                let isFiltering = term.length > 0;

                let $openOrderBody = $('#open-order-item-rows tbody').length ? $('#open-order-item-rows tbody') : $('#open-order-item-rows');
                let $openRows = $openOrderBody.find('.item-row');
                let openVisibleCount = 0;
                $openRows.each(function() {
                    let $row = $(this);
                    let matches = !isFiltering || getRowArtNo($row).includes(term) || getRowSize($row).includes(term) || getRowSku($row).includes(term);
                    $row.toggle(matches);
                    if (matches) {
                        openVisibleCount++;
                    }
                });
                toggleFilterEmptyRow($openOrderBody, openVisibleCount, 12, isFiltering);
            }
            window.applyOpenOrderArtNoFilter = applyOpenOrderArtNoFilter;

            function addInvoiceItem(matchedItem, qty = null, maxQty = null) {
                if (window.isInvoiceLocked) {
                    return;
                }
                // if (window.isInvoiceLocked || window.einvoiceStatus === 'generated' || window.isDispatched === 'true') {
                //     return;
                // }
                if (maxQty === null && matchedItem.qty) {
                    maxQty = matchedItem.qty;
                }
                if (qty === null) {
                    qty = matchedItem.qty ? matchedItem.qty : 1;
                }

                var isMissingPrice = (matchedItem.is_price_from_master === false || matchedItem.price_converted_from_mrp);
                var itemMrp = parseFloat(matchedItem.mrp || 0);
                var itemRate = parseFloat(matchedItem.rate || 0);

                if (itemRate <= 0 && itemMrp > 0) {
                    itemRate = Math.round(itemMrp / 1.5);
                }

                if (isMissingPrice) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Item Price Missing',
                        text: `Art No '${matchedItem.art_no || ''}' does not exist in Item Prices table. Please add this Art No in Item Prices first.`,
                    });
                    $('#barcode_scanner').val('').focus();
                    return;
                }

                var existingRow = null;
                $('#item-rows .item-row').each(function() {
                    if ($(this).find('.sku').val() == (matchedItem.sku || '') &&
                        $(this).find('.art-no').val() == (matchedItem.art_no || '') &&
                        $(this).find('.size-id').val() == (matchedItem.size_id || '') &&
                        $(this).find('.sleeve-type').val() == (matchedItem.sleeve || matchedItem
                            .sleeve_type || '')) {
                        existingRow = $(this);
                    }
                });

                if (existingRow) {
                    var qtyInput = existingRow.find('.qty');
                    var currentQty = parseFloat(qtyInput.val()) || 0;
                    var maxVal = parseFloat(qtyInput.attr('data-max')) || 999999;

                    if (currentQty + 1 > maxVal) {
                        Swal.fire({
                            icon: 'warning',
                            title: 'Limit Exceeded',
                            text: 'Cannot add more. Quantity already matches the pending ordered quantity.',
                            timer: 2000,
                            showConfirmButton: false
                        });
                        return;
                    }

                    var newQty = currentQty + 1;
                    qtyInput.val(newQty).trigger('input');
                } else {
                    var index = $('#item-rows .item-row').length;
                    if (index === 1 && $('#item-rows .item-row td').attr('colspan')) {
                        $('#item-rows').empty();
                        index = 0;
                    }

                    var rowSku = matchedItem.sku || '';
                    if (window.barcodeAliases && window.barcodeAliases[rowSku]) {
                        rowSku = window.barcodeAliases[rowSku];
                    }

                    var picklistRack = matchedItem.picklist_rack || '';
                    var picklistRacks = picklistRack.split(',').map(function(s) { return s.trim(); }).filter(Boolean);
                    var availRacks = Array.isArray(matchedItem.available_racks) ? matchedItem.available_racks : [];
                    var rackStockMap = (matchedItem.rack_stock && typeof matchedItem.rack_stock === 'object') ? matchedItem.rack_stock : {};
                    var initialStockQty = picklistRacks.length > 0
                        ? picklistRacks.reduce(function(sum, rk) { return sum + (parseFloat(rackStockMap[rk] ?? 0) || 0); }, 0)
                        : matchedItem.stock_qty;
                    var rackHtml = '';
                    var stockedRacks = availRacks.filter(function(rk) {
                        var inPicklist = picklistRacks.some(function(pr) { return pr.toLowerCase() === rk.toLowerCase(); });
                        return (parseFloat(rackStockMap[rk] ?? 0) || 0) > 0 || inPicklist;
                    });
                    if (picklistRacks.length > 0 || stockedRacks.length > 0) {
                        var rackOpts = stockedRacks.map(function(rk) {
                            var sel = picklistRacks.some(function(pr) { return pr.toLowerCase() === rk.toLowerCase(); }) ? 'selected' : '';
                            var rkQty = rackStockMap[rk] !== undefined ? ` (${rackStockMap[rk]})` : '';
                            return `<option value="${rk}" ${sel}>${rk}${rkQty}</option>`;
                        }).join('');
                        rackHtml = `
                            <div class="mt-1 rack-picker-box">
                                <div class="small text-muted">Picklist Rack: <strong class="text-dark">${picklistRack || '-'}</strong></div>
                                <input type="hidden" name="items[${index}][picklist_rack]" class="picklist-rack-input" value="${picklistRack}">
                                <select name="items[${index}][picked_rack][]" class="form-select form-select-sm mt-1 picked-rack-select select2-rack" multiple="multiple" data-rack-stock='${JSON.stringify(rackStockMap)}' style="width: 100%; font-size: 0.78rem;">
                                    ${rackOpts}
                                </select>
                                <div class="rack-reason-wrapper mt-1" style="display:none;">
                                    <input type="text" name="items[${index}][rack_mismatch_reason]" class="form-control form-control-sm border-warning rack-reason-input" placeholder="Reason for extra/different rack *">
                                    <div class="rack-reason-error text-danger small mt-1" style="display:none;">Please Enter a reason</div>
                                </div>
                            </div>`;
                    }

                    var expectedSize = String(matchedItem.expected_size || matchedItem.size_name || matchedItem.size_id || '');
                    var sizeHtml = `
                        <span class="size-text">${expectedSize}</span>
                        <input type="hidden" name="items[${index}][expected_size]" class="expected-size-input" value="${expectedSize}">
                        <input type="hidden" name="items[${index}][size]" class="size-id" value="${matchedItem.size_id || expectedSize}">
                        <input type="hidden" name="items[${index}][size_name]" class="size-name" value="${expectedSize}">`;
                    var html = `
                    <tr class="item-row">
                    <td class="s-no text-center">${index + 1}</td>
                    <td>
                        <div class="fw-bold text-dark">${matchedItem.brand_name || ''}</div>
                        ${(matchedItem.item_name && matchedItem.item_name !== matchedItem.brand_name) ? `<div class="small text-muted">${matchedItem.item_name} (${matchedItem.sleeve || ''})</div>` : ''}
                        ${rowSku ? `<div class="small text-primary">Barcode: ${rowSku}</div>` : ''}
                        ${rackHtml}
                        <input type="hidden" name="items[${index}][brand_id]" class="brand-id" value="${matchedItem.brand_id}">
                        <input type="hidden" name="items[${index}][brand_name]" class="brand-name" value="${matchedItem.brand_name || ''}">
                        <input type="hidden" name="items[${index}][item_id]" class="item-id" value="${matchedItem.item_id || ''}">
                        <input type="hidden" name="items[${index}][item_name]" class="item-name" value="${matchedItem.item_name || ''}">
                        <input type="hidden" name="items[${index}][sleeve_type]" class="sleeve-type" value="${matchedItem.sleeve || ''}">
                        <input type="hidden" name="items[${index}][sku]" class="sku" value="${rowSku}">
                        <input type="hidden" name="items[${index}][old_sku]" class="old-sku" value="${matchedItem.old_sku || matchedItem.sku || ''}">
                        <input type="hidden" name="items[${index}][stock_entry_item_id]" class="stock-entry-item-id" value="${matchedItem.stock_entry_item_id || ''}">
                        ${window.buildItemStoreSelectHtml(`items[${index}][store_id]`, matchedItem.store_id || '', matchedItem.store_stock || null)}
                        <input type="hidden" name="items[${index}][is_extra]" class="is-extra" value="${matchedItem.is_extra || ''}">
                        <input type="hidden" name="items[${index}][hsn_sac]" class="hsn-sac" value="${matchedItem.hsn_sac || $('#hsn_sac').val() || '62053000'}">
                    </td>
                    <td>
                        <span class="color-text">${matchedItem.api_color || matchedItem.color_name || '-'}</span>
                        <input type="hidden" name="items[${index}][color_id]" class="color-id" value="${matchedItem.color_id || ''}">
                        <input type="hidden" name="items[${index}][api_color]" class="api-color" value="${matchedItem.api_color || ''}">
                        <input type="hidden" name="items[${index}][color_name]" class="color-name" value="${matchedItem.color_name || ''}">
                    </td>
                    <td>
                        <span class="art-no-text">${matchedItem.art_no || ''}</span>
                        <input type="hidden" name="items[${index}][art_no]" class="art-no" value="${matchedItem.art_no || ''}">
                    </td>
                    <td>
                        <span class="uom-text">${matchedItem.uom_code}</span>
                        <input type="hidden" name="items[${index}][uom_id]" class="uom-id" value="${matchedItem.uom_id}">
                        <input type="hidden" name="items[${index}][uom_code]" class="uom-code" value="${matchedItem.uom_code}">
                    </td>
                    <td>
                        ${sizeHtml}
                    </td>
                    <td>
                        <div class="form-floating form-floating-outline">
                            <input type="number" step="any" class="form-control qty" name="items[${index}][quantity]" value="${qty}" data-max="${matchedItem.is_open_order == 1 ? '' : (maxQty || '')}" data-stock="${initialStockQty !== undefined ? initialStockQty : ''}" max="${matchedItem.is_open_order == 1 ? '' : (maxQty || '')}">
                            <input type="hidden" name="items[${index}][so_max_qty]" value="${matchedItem.is_open_order == 1 ? '' : (maxQty || '')}">
                            <label>Qty *</label>
                        </div>
                        <div class="qty-error text-danger small" style="display:none;"></div>
                        ${(maxQty && matchedItem.is_open_order != 1) ? `<small class="text-info d-block">Ordered: ${maxQty}</small>` : ''}
                        ${initialStockQty !== undefined ? `<small class="stock-qty-label ${initialStockQty < (maxQty || Infinity) ? 'text-danger' : 'text-muted'} d-block" style="font-weight: 500;">Stock: <span class="stock-qty-val">${initialStockQty}</span></small>` : ''}
                    </td>
                    <td>
                        <div class="form-floating form-floating-outline">
                            <input type="number" step="any" class="form-control mrp" name="items[${index}][mrp]" value="${itemMrp}" readonly>
                            <label>MRP</label>
                        </div>
                    </td>
                    <td>
                        <div class="form-floating form-floating-outline">
                            <input type="number" step="any" class="form-control rate" name="items[${index}][rate]" value="${itemRate}" readonly>
                            <label>Price *</label>
                        </div>
                    </td>
                    <td>
                        <div class="form-floating form-floating-outline">
                            <input type="text" class="form-control amount" name="items[${index}][amount]" value="${(qty * itemRate).toFixed(2)}" readonly>
                            <label>Amount *</label>
                        </div>
                    </td>
                    <td>
                        <button type="button" class="btn btn-sm btn-danger remove-item"><i class="ri ri-delete-bin-line"></i></button>
                    </td>
                </tr>`;
                    $('#item-rows').append(html);
                    $('#item-rows .item-row:last .select2-rack').select2({
                        width: '100%',
                        placeholder: 'Select Rack',
                        closeOnSelect: false,
                        dropdownParent: $('body')
                    });
                    updateSerialNumbers();
                    calculateTotals();
                    applyArtNoFilter();
                }
            }

            $('#art_no_filter').on('input', function() {
                applyArtNoFilter();
            });

            $('#open_order_art_no_filter').on('input', function() {
                if (typeof window.applyOpenOrderArtNoFilter === 'function') {
                window.applyOpenOrderArtNoFilter();
            } else if (typeof applyOpenOrderArtNoFilter === 'function') {
                applyOpenOrderArtNoFilter();
            }
            });

            function parseRackList(rackStr) {
                return String(rackStr || '').split(',').map(function(s) { return s.trim(); }).filter(Boolean);
            }

            function hasRackMismatch(expectedRackStr, selectedRacks) {
                var expectedList = parseRackList(expectedRackStr).map(function(s) { return s.toLowerCase(); });
                if (expectedList.length === 0 || !Array.isArray(selectedRacks) || selectedRacks.length === 0) {
                    return false;
                }
                return selectedRacks.some(function(rk) {
                    return expectedList.indexOf(String(rk).trim().toLowerCase()) === -1;
                });
            }

            $(document).on('change', '.picked-rack-select', function() {
                var $sel = $(this);
                var $box = $sel.closest('.rack-picker-box');
                var $row = $sel.closest('tr');
                var expectedRack = ($box.find('.picklist-rack-input').val() || '').trim();
                var rawVal = $sel.val();
                var selectedRacks = Array.isArray(rawVal)
                    ? rawVal.map(function(v) { return String(v).trim(); }).filter(Boolean)
                    : (rawVal ? [String(rawVal).trim()] : []);
                var $reasonWrap = $box.find('.rack-reason-wrapper');
                var $reasonInput = $box.find('.rack-reason-input');

                var hasExtraOrDiff = hasRackMismatch(expectedRack, selectedRacks);

                if (hasExtraOrDiff) {
                    $reasonWrap.show();
                    $reasonInput.prop('required', true);
                } else {
                    $reasonWrap.hide();
                    $reasonInput.prop('required', false).removeClass('is-invalid border-danger').addClass('border-warning').val('');
                    $reasonWrap.find('.rack-reason-error').hide();
                }

                var rawRackStock = $sel.attr('data-rack-stock');
                if (rawRackStock) {
                    try {
                        var rackStockMap = JSON.parse(rawRackStock) || {};
                        var rackStock = selectedRacks.reduce(function(sum, rk) {
                            return sum + (parseFloat(rackStockMap[rk] ?? 0) || 0);
                        }, 0);
                        var formattedStock = Number.isInteger(rackStock) ? String(rackStock) : rackStock.toFixed(2).replace(/\.?0+$/, '');
                        var $qtyInput = $row.find('.qty');
                        $qtyInput.attr('data-stock', rackStock);
                        $row.find('.stock-qty-val').text(formattedStock);
                        var maxQty = parseFloat($qtyInput.attr('data-max')) || Infinity;
                        $row.find('.stock-qty-label')
                            .toggleClass('text-danger', rackStock < maxQty)
                            .toggleClass('text-muted', rackStock >= maxQty);
                    } catch (e) {}
                }
            });

            $(document).on('input', '.rack-reason-input', function() {
                if ($(this).val().trim() !== '') {
                    $(this).removeClass('is-invalid border-danger').addClass('border-warning');
                    $(this).closest('.rack-reason-wrapper').find('.rack-reason-error').hide();
                }
            });

            $(document).on('change', '.picked-size-select', function() {
                var $box = $(this).closest('.size-picker-box');
                var expectedSize = ($box.find('.expected-size-input').val() || '').trim();
                var selectedSize = ($(this).val() || '').trim();
                $box.find('.size-id').val(selectedSize);
                $box.find('.size-name').val(selectedSize);

                var $reasonWrap = $box.find('.size-reason-wrapper');
                var $reasonInput = $box.find('.size-reason-input');
                if (expectedSize !== '' && selectedSize !== '' && selectedSize.toLowerCase() !== expectedSize.toLowerCase()) {
                    $reasonWrap.show();
                    $reasonInput.prop('required', true).focus();
                } else {
                    $reasonWrap.hide();
                    $reasonInput.prop('required', false).val('');
                }
            });

            $(document).on('wheel', 'input[type="number"]', function() {
                $(this).blur();
            });

            $(document).on('input change', '#item-rows .qty', function() {
                var maxAttr = $(this).attr('data-max');
                if (maxAttr !== undefined && maxAttr !== '') {
                    var maxVal = parseFloat(maxAttr);
                    var curVal = parseFloat($(this).val()) || 0;
                    var $err = $(this).closest('td').find('.qty-error');
                    if (!isNaN(maxVal) && curVal > maxVal) {
                        $(this).val(maxVal);
                        $err.text('Cannot exceed Picklist qty (' + maxVal + ')').show();
                    } else {
                        $err.hide().text('');
                    }
                }
            });

            $(document).on('click', '.open_delete_row', function() {
                setTimeout(function() {
                    applyArtNoFilter();
                    if (typeof window.applyOpenOrderArtNoFilter === 'function') {
                window.applyOpenOrderArtNoFilter();
            } else if (typeof applyOpenOrderArtNoFilter === 'function') {
                applyOpenOrderArtNoFilter();
            }
                }, 0);
            });

            applyArtNoFilter();
            if (typeof window.applyOpenOrderArtNoFilter === 'function') {
                window.applyOpenOrderArtNoFilter();
            } else if (typeof applyOpenOrderArtNoFilter === 'function') {
                applyOpenOrderArtNoFilter();
            }

            if ($('#barcode_scanner').length) {
                $('#barcode_scanner').autocomplete({
                    source: function(request, response) {
                        if (!window.availableSOItems || window.availableSOItems.length === 0) {
                            response([]);
                            return;
                        }
                        var term = request.term;
                        if (term.includes('|')) {
                            term = term.split('|')[0].trim();
                        }
                        term = term.toLowerCase();
                        var termUpper = term.toUpperCase();
                        var aliasForTerm = (window.barcodeAliases && window.barcodeAliases[termUpper]) ? window.barcodeAliases[termUpper].toLowerCase() : '';
                        var matches = window.availableSOItems.filter(function(item) {
                            var itemSku = (item.sku || '').toLowerCase();
                            var itemOldSku = (item.old_sku || '').toLowerCase();
                            return (itemSku && itemSku.includes(term)) ||
                                (itemOldSku && itemOldSku.includes(term)) ||
                                (aliasForTerm && (itemSku.includes(aliasForTerm) || itemOldSku.includes(aliasForTerm))) ||
                                (item.art_no && String(item.art_no).toLowerCase().includes(
                                    term)) ||
                                (item.item_code && String(item.item_code).toLowerCase()
                                    .includes(term)) ||
                                (item.item_name && String(item.item_name).toLowerCase()
                                    .includes(term)) ||
                                (item.brand_name && String(item.brand_name).toLowerCase()
                                    .includes(term));
                        });

                        var formatted = matches.map(function(item) {
                            var label = '';
                            if (item.brand_name && item.item_name && item.brand_name !== item
                                .item_name) {
                                label = item.brand_name + ' - ' + item.item_name;
                            } else {
                                label = item.brand_name || item.item_name || '';
                            }
                            if (item.sleeve) label += ' (' + item.sleeve + ')';
                            if (item.sku) label += ' | SKU: ' + item.sku;
                            if (item.size_name || item.size_id) label += ' | Size: ' + (item
                                .size_name || item.size_id);

                            return {
                                label: label,
                                value: item.sku || item.art_no || '',
                                itemData: item
                            };
                        });
                        formatted = formatted.slice(0, 20);

                        if (request.term && formatted.length === 0) {
                            response([{
                                label: 'Barcode not found',
                                value: '',
                                noResult: true
                            }]);
                            return;
                        }

                        response(formatted);
                    },
                    minLength: 1,
                    focus: function(event, ui) {
                        event.preventDefault();
                        return false;
                    },
                    select: function(event, ui) {
                        event.preventDefault();
                        if (ui.item && ui.item.noResult) {
                            return false;
                        }
                        if (ui.item && ui.item.disabled) {
                            return false;
                        }

                        addInvoiceItem(ui.item.itemData);
                        $('#barcode_scanner').val('');
                        if ($('#barcode_scanner').data('ui-autocomplete')) {
                            $('#barcode_scanner').autocomplete('close');
                        }
                        setTimeout(function() {
                            $('#barcode_scanner').val('').focus();
                        }, 300);
                        event.preventDefault();
                        return false;
                    }
                }).autocomplete("instance")._renderItem = function(ul, item) {
                    if (item.noResult) {
                        return $("<li>")
                            .append(
                                `<div class="ui-menu-item-wrapper text-danger fw-bold">Barcode not found</div>`)
                            .appendTo(ul);
                    }

                    var it = item.itemData;
                    var skuInfo = it.sku ? ` | SKU: ${it.sku}` : '';
                    var sizeInfo = it.size_name ? ` | Size: ${it.size_name}` : (it.size_id ?
                        ` | Size: ${it.size_id}` : '');

                    let stockQty = parseFloat(it.stock_qty) || 0;
                    let outOfStock = stockQty <= 0;
                    let stockHtml = outOfStock ?
                        `<span class="search-item-balance text-center text-danger fw-bold">SO Qty: ${parseFloat(it.qty).toFixed(2)}<br>OUT OF STOCK</span>` :
                        `<span class="search-item-balance text-center">SO Qty: ${parseFloat(it.qty).toFixed(2)}<br>Stock: ${stockQty.toFixed(2)}</span>`;

                    let $li = $("<li>")
                        .append(`<div class="ui-menu-item-wrapper">
                    <span class="search-item-title">${item.label}</span>
                    ${stockHtml}
                    <div class="search-item-info">
                        Art No: ${it.art_no || '-'} ${skuInfo} | Price: ₹${parseFloat(it.rate || it.mrp || 0).toFixed(2)}
                    </div>
                </div>`);

                    if (outOfStock) {
                        $li.addClass('ui-state-disabled');
                        $li.css('opacity', '0.6');
                        item.disabled = true;
                    }

                    return $li.appendTo(ul);
                };
            }

            $('#barcode_scanner').on('keypress', function(e) {
                if (e.which == 13) {
                    e.preventDefault();
                    var barcode = $(this).val().trim();
                    if (!barcode) return;

                    if (barcode.includes('|')) {
                        barcode = barcode.split('|')[0].trim();
                    }

                    if (!window.availableSOItems || window.availableSOItems.length === 0) {
                        Swal.fire({
                            icon: 'warning',
                            title: 'No Items',
                            text: 'Please select a Sales Order first, or no items exist in the selected Sales Order.',
                        });
                        $(this).focus();
                        return;
                    }

                    var searchBarcode = barcode.toLowerCase();
                    var searchUpper = barcode.toUpperCase();
                    var aliasForBarcode = (window.barcodeAliases && window.barcodeAliases[searchUpper]) ? window.barcodeAliases[searchUpper].toLowerCase() : '';
                    var matchedItem = window.availableSOItems.find(function(item) {
                        var itemSku = String(item.sku || '').toLowerCase();
                        var itemOldSku = String(item.old_sku || '').toLowerCase();
                        return (itemSku && itemSku === searchBarcode) ||
                            (itemOldSku && itemOldSku === searchBarcode) ||
                            (aliasForBarcode && (itemSku === aliasForBarcode || itemOldSku === aliasForBarcode)) ||
                            (item.art_no && String(item.art_no).toLowerCase() === searchBarcode) ||
                            (item.item_code && String(item.item_code).toLowerCase() === searchBarcode);
                    });

                    let $this = $(this);
                    if (matchedItem) {
                        addInvoiceItem(matchedItem);
                        $this.val('');
                        if ($this.data('ui-autocomplete')) {
                            $this.autocomplete('close');
                        }
                        setTimeout(function() {
                            $this.val('').focus();
                        }, 300);
                    } else {
                        Swal.fire({
                            icon: 'error',
                            title: 'Item Not Found',
                            text: 'Item not found in selected Sales Orders',
                            timer: 2000,
                            showConfirmButton: false
                        });
                        setTimeout(function() {
                            $this.focus();
                        }, 100);
                    }

                    if ($(this).data('ui-autocomplete')) {
                        $(this).autocomplete('close');
                    }
                }
            });

            function updateSerialNumbers() {
                $('#item-rows .item-row').each(function(index) {
                    $(this).find('.s-no').text(index + 1);
                    $(this).find('input, select, textarea').each(function() {
                        let name = $(this).attr('name');
                        if (name) {
                            let newName = name.replace(/items\[\d+\]/, 'items[' + index + ']');
                            $(this).attr('name', newName);
                        }
                    });
                });
            }

            function updateOpenOrderIndices() {
                $('#open-order-item-rows tbody .item-row').each(function(index) {
                    $(this).find('input, select, textarea').each(function() {
                        let name = $(this).attr('name');
                        if (name) {
                            let newName = name.replace(/items\[(open_\d+|\d+)\]/, 'items[open_' +
                                index + ']');
                            $(this).attr('name', newName);
                        }
                    });
                });
                $('#openOrderItemIndex').val($('#open-order-item-rows tbody .item-row').length);
            }

            window.updateSerialNumbers = updateSerialNumbers;
            window.updateOpenOrderIndices = updateOpenOrderIndices;
            window.calculateTotals = calculateTotals;

            updateOpenOrderIndices();
            calculateTotals();
            if (window.isInvoiceLocked) {
                return;
            }

            $(document).on('click', '.remove-item', function(e) {
                e.preventDefault();
                if (window.isInvoiceLocked || window.einvoiceStatus === 'generated' || window.isDispatched === 'true') {
                    return;
                }
                $(this).closest('tr.item-row, tr').remove();
                if (typeof window.updateSerialNumbers === 'function') {
                    window.updateSerialNumbers();
                } else if (typeof updateSerialNumbers === 'function') {
                    updateSerialNumbers();
                }
                if ($('#item-rows .item-row').length === 0) {
                    let storeIds = window.getSelectedStoreIds();
                    let isRM = $('input[name="store_category_group"]:checked').val() === 'rm';
                    let hasFabric = storeIds.includes('1');
                    let cols = isRM ? (hasFabric ? 10 : 9) : 10;
                    $('#item-rows').html(
                        `<tr class="item-row"><td colspan="${cols}" class="text-center">No items found</td></tr>`
                    );
                }
                if (typeof window.calculateTotals === 'function') {
                    window.calculateTotals();
                } else if (typeof calculateTotals === 'function') {
                    calculateTotals();
                }
                setTimeout(function() {
                    if (typeof applyArtNoFilter === 'function') applyArtNoFilter();
                    if (typeof applyOpenOrderArtNoFilter === 'function') applyOpenOrderArtNoFilter();
                }, 0);
            });

            if ($('#customer_search').length) {
                $('#customer_search').autocomplete({
                    source: function(request, response) {
                        $.ajax({
                            url: "{{ url('ajax/search_customers') }}",
                            dataType: 'json',
                            data: {
                                q: request.term
                            },
                            success: function(data) {
                                if (data.results && data.results.length > 0) {
                                    response(data.results.map(function(item) {
                                        return {
                                            label: item.text,
                                            value: item.text,
                                            customer: item
                                        };
                                    }));
                                } else {
                                    response([{
                                        label: 'No customer found',
                                        value: '',
                                        noResult: true
                                    }]);
                                }
                            },
                            error: function() {
                                response([]);
                            }
                        });
                    },
                    minLength: 1,
                    focus: function(event, ui) {
                        event.preventDefault();
                    },
                    select: function(event, ui) {
                        event.preventDefault();
                        if (ui.item && ui.item.noResult) {
                            return false;
                        }

                        var data = ui.item.customer;
                        $('#customer_id').val(data.id).trigger('change');
                        $('#customer_search').val(data.text);
                        $('#clear_customer_btn').show();

                        if (data.transport_name) {
                            $('#transporter_name').val(data.transport_name);
                        }

                        if (data.address) {
                            $('#address').val(data.address).prop('readonly', true);
                        } else {
                            $.ajax({
                                url: "{{ url('get-customer-details') }}/" + data.id,
                                type: "GET",
                                beforeSend: function() {
                                    $('#address').attr('placeholder', 'Fetching delivery address...').val('').prop('readonly', true);
                                },
                                success: function(res) {
                                    if (res.success && res.address) {
                                        $('#address').val(res.address).prop('readonly', true);
                                    } else {
                                        $('#address').attr('placeholder', 'Enter Delivery Address').val('').prop('readonly', false);
                                    }
                                    if (res.success && res.customer && res.customer.transport_name) {
                                        $('#transporter_name').val(res.customer.transport_name);
                                    }
                                },
                                error: function() {
                                    $('#address').attr('placeholder', 'Enter Delivery Address').val('').prop('readonly', false);
                                }
                            });
                        }

                        var salesDiscount = (data.sales_discount !== undefined) ? parseFloat(data.sales_discount) : 0;
                        $('#sales_discount').val(parseFloat(salesDiscount).toFixed(2));

                        var customerStateId = data.state_id;
                        var companyStateId = "{{ $setting->state_id ?? $web_settings->state_id ?? 1 }}";

                        if (customerStateId && companyStateId) {
                            if (customerStateId == companyStateId) {
                                $('#other_state_no').prop('checked', true).trigger('change');
                                $('#cgst_percent').val("{{ $setting->cgst ?? $web_settings->cgst ?? 2.5 }}");
                                $('#sgst_percent').val("{{ $setting->sgst ?? $web_settings->sgst ?? 2.5 }}");
                                $('#igst_percent').val(0);
                            } else {
                                $('#other_state_yes').prop('checked', true).trigger('change');
                                $('#igst_percent').val("{{ $setting->igst ?? $web_settings->igst ?? 5.0 }}");
                                $('#cgst_percent').val(0);
                                $('#sgst_percent').val(0);
                            }
                        }

                        var customerPincode = data.pincode;
                        var companyPincode = "{{ $setting->zip_code ?? $web_settings->zip_code ?? '' }}";

                        if (!customerPincode) {
                            Swal.fire({
                                icon: 'error',
                                title: 'Danger',
                                text: 'Customer zipcode is empty.'
                            });
                        }

                        if (customerPincode && companyPincode) {
                            $.ajax({
                                url: "{{ url('sales_invoices/calculate-distance') }}",
                                type: "GET",
                                data: {
                                    from_pincode: companyPincode,
                                    to_pincode: customerPincode
                                },
                                beforeSend: function() {
                                    $('#transport_distance').attr('placeholder', 'Calculating...');
                                },
                                success: function(res) {
                                    if (res.success && res.distance) {
                                        $('#transport_distance').val(Math.round(res.distance)).prop('readonly', true);
                                    } else {
                                        $('#transport_distance').prop('readonly', false).attr('placeholder', 'Distance (in km)');
                                    }
                                },
                                error: function() {
                                    $('#transport_distance').removeAttr('readonly').attr('placeholder', 'Distance (in km)');
                                }
                            });
                        } else {
                            $('#transport_distance').removeAttr('readonly').val('');
                        }

                        calculateTotals();
                        return false;
                    }
                }).autocomplete("instance")._renderItem = function(ul, item) {
                    if (item.noResult) {
                        return $("<li>")
                            .append(`<div class="ui-menu-item-wrapper text-muted" style="font-size:13px;">No results found</div>`)
                            .appendTo(ul);
                    }

                    return $("<li>")
                        .append(`<div class="ui-menu-item-wrapper">${item.label}</div>`)
                        .appendTo(ul);
                };

                $('#customer_search').on('input', function() {
                    if (!$(this).val().trim()) {
                        $('#customer_id').val('').trigger('change');
                        $('#address').val('').prop('readonly', true);
                        $('#sales_discount').val('0.00');
                        $('#transport_distance').val('');
                        $('#transporter_name').val('');
                        $('#clear_customer_btn').hide();
                        calculateTotals();
                    }
                });

                $('#clear_customer_btn').on('click', function() {
                    $('#customer_search').val('').focus();
                    $('#customer_id').val('').trigger('change');
                    $('#address').val('').prop('readonly', true);
                    $('#sales_discount').val('0.00');
                    $('#transport_distance').val('');
                    $('#transporter_name').val('');
                    $(this).hide();
                    calculateTotals();
                });
            }

            function calculateTotals() {
                var subTotal = 0;
                $('.amount, .open-amount').each(function() {
                    subTotal += parseFloat($(this).val()) || 0;
                });
                $('#sub_total_val').text(subTotal.toFixed(2));
                $('#sub_total').val(subTotal.toFixed(2));

                var itemDetailsTotalQty = 0;
                $('.qty').each(function() {
                    itemDetailsTotalQty += parseFloat($(this).val()) || 0;
                });

                var openOrderTotalQty = 0;
                $('.open-qty').each(function() {
                    openOrderTotalQty += parseFloat($(this).val()) || 0;
                });

                $('#item_details_total_qty').text(itemDetailsTotalQty.toFixed(2));
                $('#rm_item_details_total_qty').text(itemDetailsTotalQty.toFixed(2));
                $('#open_order_total_qty').text(openOrderTotalQty.toFixed(2));

                var totalQty = itemDetailsTotalQty + openOrderTotalQty;
                $('#total_qty_val').text(totalQty.toFixed(2));
                $('#total_qty').val(totalQty.toFixed(2));

                var salesDiscPercent = parseFloat($('#sales_discount').val()) || 0;
                var boxDiscountPerPc = parseFloat($('#box_discount_amount').val()) || 0;

                var salesDiscountValue = (subTotal * salesDiscPercent) / 100;
                var boxDiscountValue = totalQty * boxDiscountPerPc;
                var discount = salesDiscountValue + boxDiscountValue;

                $('#sales_discount_amount_val').text('₹' + salesDiscountValue.toFixed(2));
                $('#box_discount_amount_val').text('₹' + boxDiscountValue.toFixed(2));
                $('#discount_val').text('- ₹' + discount.toFixed(2));
                $('#discount').val(discount.toFixed(2));

                var otherCharges = parseFloat($('#other_charges').val()) || 0;
                $('#other_charges_val').text('₹' + otherCharges.toFixed(2));

                var total = (subTotal - discount) + otherCharges;

                if (total <= 0 && (subTotal > 0 || otherCharges > 0) && discount > 0) {
                    let warningText = '';
                    if (total < 0) {
                        warningText = 'Net Amount is negative (₹' + total.toFixed(2) + '). Discount (₹' + discount
                            .toFixed(2) + ') exceeds Sub Total + Courier Charge. Showing 0.00.';
                        $('#total_val').addClass('text-danger fw-bold');
                        $('button[type="submit"]').prop('disabled', true);
                    } else {
                        warningText = 'Net Amount is 0.00. Discount (₹' + discount.toFixed(2) +
                            ') equals Sub Total + Courier Charge. Tax and Grand Total will be 0.00.';
                        $('#total_val').removeClass('text-danger fw-bold');
                        $('button[type="submit"]').prop('disabled', false);
                    }
                    $('#negative_net_warning').text(warningText).removeClass('d-none');
                    total = 0;
                } else {
                    $('#negative_net_warning').addClass('d-none');
                    $('#total_val').removeClass('text-danger fw-bold');
                    $('button[type="submit"]').prop('disabled', false);
                }

                $('#total_val').text(total.toFixed(2));
                $('#total').val(total.toFixed(2));

                var commPercent = parseFloat($('#commission_percent').val()) || 0;
                var commissionAmount = (subTotal * commPercent) / 100;
                $('#commission_amount_val').text(commissionAmount.toFixed(2));
                $('#commission_amount').val(commissionAmount.toFixed(2));

                var otherState = $('input[name="other_state"]:checked').val();
                var taxAmount = 0;
                var igst = 0,
                    cgst = 0,
                    sgst = 0;

                if (otherState == 'yes') {
                    var igstPercent = parseFloat($('#igst_percent').val()) || 0;
                    igst = parseFloat((total * (igstPercent / 100)).toFixed(2));
                    taxAmount = igst;
                    $('#igst_val').text(igst.toFixed(2));
                    $('#igst').val(igst.toFixed(2));
                    $('#igst_section').show();
                    $('#cgst_sgst_section').hide();
                } else {
                    var cgstP = parseFloat($('#cgst_percent').val()) || 0;
                    var sgstP = parseFloat($('#sgst_percent').val()) || 0;
                    cgst = parseFloat((total * (cgstP / 100)).toFixed(2));
                    sgst = parseFloat((total * (sgstP / 100)).toFixed(2));
                    taxAmount = parseFloat((cgst + sgst).toFixed(2));
                    $('#cgst_val').text(cgst.toFixed(2));
                    $('#cgst').val(cgst.toFixed(2));
                    $('#sgst_val').text(sgst.toFixed(2));
                    $('#sgst').val(sgst.toFixed(2));
                    $('#igst_section').hide();
                    $('#cgst_sgst_section').show();
                }

                $('#tax_amount_val').text(taxAmount.toFixed(2));
                $('#tax_amount').val(taxAmount.toFixed(2));

                var totalBeforeRoundOff = total + taxAmount;
                $('#total_before_round_off').val(totalBeforeRoundOff.toFixed(2));

                var nearestWhole = Math.round(totalBeforeRoundOff);
                var roundOffAmount = Math.abs(nearestWhole - totalBeforeRoundOff);
                var roundOffType = (nearestWhole >= totalBeforeRoundOff) ? 'Add' : 'Less';

                roundOffAmount = parseFloat(roundOffAmount.toFixed(2));

                $('#round_off_type').val(roundOffAmount > 0 ? roundOffType : 'Add');
                $('#round_off').val(roundOffAmount.toFixed(2));

                var displayStr = (roundOffAmount > 0) ? (roundOffType === 'Add' ? '+' : '-') + roundOffAmount
                    .toFixed(2) : '0.00';
                $('#round_off_display').val(displayStr);

                var grandTotal = nearestWhole;

                $('#grand_total_val').text(grandTotal.toFixed(2));
                $('#grand_total').val(grandTotal.toFixed(2));
            }
            $(document).on('keypress',
                '.item-quantity, .item-rate, #charge_amount, #other_charges, .qty, .rate, .mrp, .mrp-input, #sales_discount, #box_discount_amount, #received_amount, #cgst_percent, #sgst_percent, #igst_percent, #no_of_box, .open-qty, .qty-input, .item-qty-input, .open-rate, .rate-input, .item-rate-input',
                function(e) {
                    if (e.which === 45 || e.which === 43) {
                        e.preventDefault();
                    }
                });

            $(document).on('keydown',
                '#other_charges, .item-quantity, .item-rate, #charge_amount, .qty, .rate, .mrp, .mrp-input, #sales_discount, #box_discount_amount, #received_amount, #cgst_percent, #sgst_percent, #igst_percent, #no_of_box',
                function(e) {
                    if (e.key === '-' || e.key === '+' || e.key === 'e' || e.key === 'E' || e.which === 45 || e
                        .which === 43 || e.which === 189 || e.which === 109 || e.which === 107 || e.which ===
                        187) {
                        e.preventDefault();
                        return false;
                    }
                    if (e.which === 40 || e.key === 'ArrowDown') {
                        var val = parseFloat($(this).val()) || 0;
                        if (val <= 0) {
                            $(this).val('0.00');
                            $(this).trigger('input');
                            e.preventDefault();
                            return false;
                        }
                    }
                });

            $(document).on('input paste',
                '#other_charges, .item-quantity, .item-rate, #charge_amount, .qty, .rate, .mrp, .mrp-input, #sales_discount, #box_discount_amount, #received_amount,  #cgst_percent, #sgst_percent, #igst_percent, #no_of_box',
                function() {
                    var el = this;
                    setTimeout(function() {
                        var val = $(el).val();
                        if (val !== '' && (parseFloat(val) < 0 || String(val).indexOf('-') !== -1 ||
                                String(val).indexOf('+') !== -1)) {
                            var cleaned = String(val).replace(/[-+]/g, '');
                            $(el).val(cleaned ? (parseFloat(cleaned) >= 0 ? cleaned : '0.00') : '0.00');
                            calculateTotals();
                        }
                    }, 0);
                });

            window.calculateTotals = calculateTotals;

            $(document).on('input',
                '#sales_discount, #box_discount_amount, #discount_percent, #commission_percent, #igst_percent, #cgst_percent, #sgst_percent, #other_charges, #received_amount',
                function() {
                    calculateTotals();
                });

            $(document).on('change', 'input[name="other_state"]', function() {
                calculateTotals();
            });

            $('#payment_mode').on('change', function() {
                var mode = $(this).val();
                if (mode == 'Bank (Cheque)') {
                    $('#extra_field').show();
                    $('#extra_label').text('Cheque Number');
                    $('#extra_input').attr('placeholder', 'Enter Cheque Number');
                } else if (mode == 'Online (UPI)') {
                    $('#extra_field').show();
                    $('#extra_label').text('UPI ID');
                    $('#extra_input').attr('placeholder', 'Enter UPI ID');
                } else {
                    $('#extra_field').hide();
                    $('#extra_input').val('');
                }
            });

            if ($('#payment_mode').val()) {
                $('#payment_mode').trigger('change');
            }

            $('input[name="other_state"]').on('change', function() {
                if ($(this).val() == 'yes') {
                    $('#igst_section').show();
                    $('#cgst_sgst_section').hide();
                    igstPercent = 18;
                    cgstPercent = 0;
                    sgstPercent = 0;
                } else {
                    $('#igst_section').hide();
                    $('#cgst_sgst_section').show();
                    igstPercent = 0;
                    cgstPercent = 9;
                    sgstPercent = 9;
                }
                calculateTotals();
            });

            $('#item-rows').on('input blur change', '.qty, .mrp, .rate', function() {
                var row = $(this).closest('.item-row');
                var qtyInput = row.find('.qty');
                var qtyValStr = (qtyInput.val() || '').trim();
                var qty = parseFloat(qtyValStr);
                var maxAttr = qtyInput.attr('data-max');
                var max = (maxAttr !== undefined && maxAttr !== '') ? parseFloat(maxAttr) : NaN;
                var stockAttr = qtyInput.attr('data-stock');
                var stock = (stockAttr !== undefined && stockAttr !== '') ? parseFloat(stockAttr) : NaN;
                var originalQty = parseFloat(qtyInput.attr('data-original-qty')) || 0;
                var maxAllowedStock = !isNaN(stock) ? Math.max(stock, originalQty) : NaN;
                var errorDiv = row.find('.qty-error');

                if (!isNaN(max) && qty > max) {
                    errorDiv.text('Exceeds ordered qty (' + max + ')').show();
                    qtyInput.addClass('is-invalid');
                } else if (!isNaN(maxAllowedStock) && qty > maxAllowedStock) {
                    errorDiv.text('Exceeds stock!').show();
                    qtyInput.addClass('is-invalid');
                } else {
                    errorDiv.hide().text('');
                    if (qty > 0) {
                        qtyInput.removeClass('is-invalid');
                        row.find('.text-danger').filter(function() { return $(this).text().trim() === 'This field is required'; }).hide();
                    }
                }

                var mrp = parseFloat(row.find('.mrp').val()) || 0;
                var rate = parseFloat(row.find('.rate').val()) || 0;
                var price = rate > 0 ? rate : mrp;
                var safeQty = (isNaN(qty) || qty <= 0) ? 0 : qty;
                row.find('.amount').val((safeQty * price).toFixed(2));
                calculateTotals();
            });

            $(document).on('input', '.hsn-sac, #hsn_sac', function() {
                var cleanVal = $(this).val().replace(/[^0-9]/g, '');
                if ($(this).val() !== cleanVal) {
                    $(this).val(cleanVal);
                }
            });

            $('#item-rows').on('input blur change', '.hsn-sac', function() {
                var val = ($(this).val() || '').trim();
                if (val !== '') {
                    $(this).removeClass('is-invalid');
                    $(this).closest('td').find('.text-danger').filter(function() { return $(this).text().trim() === 'This field is required'; }).hide();
                }
            });

            $('.common-form').on('submit', function(e) {
                // Guarantee all disabled select, input, textarea fields across the form are re-enabled for validation & submission
                $(this).find('select, input, textarea').prop('disabled', false).removeAttr('disabled');

                // Sync PDF checkboxes to top of form so PHP receives them BEFORE max_input_vars limit
                $('#top-pdf-fields-container').empty();
                $('input[name="show_fields[]"]:checked').each(function() {
                    $('<input>').attr({
                        type: 'hidden',
                        name: 'show_fields[]',
                        value: $(this).val()
                    }).appendTo('#top-pdf-fields-container');
                });
                $('input[name="delivery_show_fields[]"]:checked').each(function() {
                    $('<input>').attr({
                        type: 'hidden',
                        name: 'delivery_show_fields[]',
                        value: $(this).val()
                    }).appendTo('#top-pdf-fields-container');
                });
                let hasError = false;
                let isCancelled = ($('#invoice_status').val() === 'Cancelled');

                if (!isCancelled) {
                    // Validate regular items (stock & order limits)
                    $('#item-rows .item-row').each(function() {
                        var row = $(this);
                        var qtyInput = row.find('.qty');
                        if (qtyInput.length === 0) return;
                        var qtyValStr = (qtyInput.val() || '').trim();
                        var qty = parseFloat(qtyValStr);
                        var maxAttr = qtyInput.attr('data-max');
                        var max = (maxAttr !== undefined && maxAttr !== '') ? parseFloat(maxAttr) : NaN;
                        var stockAttr = qtyInput.attr('data-stock');
                        var stock = (stockAttr !== undefined && stockAttr !== '') ? parseFloat(
                            stockAttr) : NaN;
                        var originalQty = parseFloat(qtyInput.attr('data-original-qty')) || 0;
                        var maxAllowedStock = !isNaN(stock) ? Math.max(stock, originalQty) : NaN;
                        var errorDiv = row.find('.qty-error');

                        if (!isNaN(max) && qty > max) {
                            errorDiv.text('Exceeds ordered qty (' + max + ')').show();
                            qtyInput.addClass('is-invalid');
                            hasError = true;
                        } else if (!isNaN(maxAllowedStock) && qty > maxAllowedStock) {
                            errorDiv.text('Exceeds stock!').show();
                            qtyInput.addClass('is-invalid');
                            hasError = true;
                        }
                    });

                    // Validate open order items
                    $('#open-order-item-rows .item-row').each(function() {
                        var row = $(this);
                        var qtyInput = row.find('.open-qty');
                        if (qtyInput.length === 0) return;
                        var qty = parseFloat(qtyInput.val()) || 0;
                        var originalQty = parseFloat(qtyInput.attr('data-original-qty')) || 0;
                        var available = parseFloat(row.find('.available-stock-display').text()) || 0;
                        var maxAllowedStock = Math.max(available, originalQty);

                        if (qty > maxAllowedStock) {
                            qtyInput.addClass('is-invalid');
                            row.find('.stock-error-msg').show();
                            hasError = true;
                        } else {
                            qtyInput.removeClass('is-invalid');
                            row.find('.stock-error-msg').hide();
                        }
                    });

                    // Validate MRP and Price cannot be the same
                    if (!hasError) {
                        $('#item-rows .item-row, #open-order-item-rows .item-row').each(function() {
                            var row = $(this);
                            var mrpVal = parseFloat(row.find('.mrp, .mrp-input').val()) || 0;
                            var rateVal = parseFloat(row.find('.rate, .rate-input').val()) || 0;
                            var artNo = row.find('.art-no, .art-no-input').val() || row.find('.art-no-text').text().trim() || '-';

                            if (mrpVal > 0 && Math.abs(mrpVal - rateVal) < 0.001) {
                                hasError = true;
                                row.find('.rate, .rate-input').addClass('is-invalid');
                                row.find('.mrp, .mrp-input').addClass('is-invalid');
                                Swal.fire({
                                    icon: 'error',
                                    title: 'Invalid Price & MRP',
                                    text: `MRP and Price cannot be the same (Art No: ${artNo}).`,
                                });
                                return false;
                            }
                        });
                    }

                    // Validate Rack Mismatch Reason when picked rack differs from Picklist Rack
                    var $firstMissingRackReason = null;
                    $('#item-rows .item-row, #open-order-item-rows .item-row').each(function() {
                        var row = $(this);
                        var expectedRack = (row.find('.picklist-rack-input').val() || '').trim();
                        var rawPicked = row.find('.picked-rack-select').val();
                        var selectedRacks = Array.isArray(rawPicked)
                            ? rawPicked.map(function(v) { return String(v).trim(); }).filter(Boolean)
                            : (rawPicked ? [String(rawPicked).trim()] : []);
                        var hasExtraOrDiffRack = hasRackMismatch(expectedRack, selectedRacks);

                        if (hasExtraOrDiffRack) {
                            var $reasonInput = row.find('.rack-reason-input');
                            var $reasonErr = row.find('.rack-reason-error');
                            if ($reasonInput.length > 0 && ($reasonInput.val() || '').trim() === '') {
                                hasError = true;
                                $reasonInput.removeClass('border-warning').addClass('is-invalid border-danger');
                                $reasonErr.text('Please Enter a reason').show();
                                if (!$firstMissingRackReason) {
                                    $firstMissingRackReason = $reasonInput;
                                }
                            }
                        }
                    });
                    if ($firstMissingRackReason) {
                        $firstMissingRackReason.focus();
                    }
                }

                if (hasError) {
                    e.preventDefault();
                    return false;
                }
                if (!$(this).data('ready-to-submit')) {
                    e.preventDefault();
                    if ($('#invoice-preloader').length === 0) {
                        $('body').append(`
                        <div id="invoice-preloader" style="position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(255,255,255,0.7);z-index:9999;display:flex;flex-direction:column;justify-content:center;align-items:center;">
                            <div class="spinner-border text-primary" style="width: 3rem; height: 3rem;" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                            <h4 class="mt-3 text-primary">Calculating & Saving...</h4>
                        </div>
                    `);
                    } else {
                        $('#invoice-preloader').show();
                    }

                    if (typeof calculateTotals === 'function') {
                        calculateTotals();
                    }
                    var form = this;
                    setTimeout(function() {
                        $(form).data('ready-to-submit', true);
                        $(form).find('select, input, textarea').prop('disabled', false);
                        form.submit();
                    }, 500);
                }
            });

            $('#einvoice-generate').on('click', function() {
                var invoiceId = "{{ isset($invoice) ? $invoice->id : '' }}";
                if (!invoiceId) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Wait!',
                        text: 'Please save the invoice first to generate an E-Invoice.'
                    });
                    return;
                }

                Swal.fire({
                    title: 'Are you sure?',
                    text: "Do you want to generate an E-Invoice for this Sales Invoice?",
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#3085d6',
                    cancelButtonColor: '#d33',
                    confirmButtonText: 'Yes, generate it!'
                }).then((result) => {
                    if (result.isConfirmed) {
                        var btn = $(this);
                        btn.prop('disabled', true).text('Generating...');

                        Swal.fire({
                            title: 'Generating...',
                            text: 'Please wait while we generate the E-Invoice.',
                            allowOutsideClick: false,
                            didOpen: () => {
                                Swal.showLoading()
                            }
                        });

                        $.ajax({
                            url: "{{ url('sales_invoices/generate-einvoice') }}/" +
                                invoiceId,
                            type: "POST",
                            data: {
                                _token: "{{ csrf_token() }}"
                            },
                            success: function(response) {
                                if (response.success) {
                                    Swal.fire({
                                        icon: 'success',
                                        title: 'Success!',
                                        text: response.message,
                                        timer: 2000,
                                        showConfirmButton: false
                                    }).then(() => {
                                        location.reload();
                                    });
                                } else {
                                    Swal.fire('Error!', response.message, 'error');
                                    btn.prop('disabled', false).html(
                                        '<i class="ri ri-receipt-line"></i> Generate E-Invoice'
                                        );
                                }
                            },
                            error: function() {
                                Swal.fire('Error!',
                                    'An error occurred. Please try again.', 'error');
                                btn.prop('disabled', false).html(
                                    '<i class="ri ri-receipt-line"></i> Generate E-Invoice'
                                    );
                            }
                        });
                    }
                });
            });
        });

        let html5QrCode = null;
        let isCameraOpen = false;

        $('#btn_camera_scan').click(function() {
            if (isCameraOpen && html5QrCode) {
                html5QrCode.stop().then((ignore) => {
                    $('#reader').hide();
                    isCameraOpen = false;
                    $(this).html('<i class="ri ri-camera-line me-1"></i> CAMERA');
                    $('#barcode_scanner').focus();
                }).catch((err) => {
                    console.error("Failed to stop camera:", err);
                });
            } else {
                $('#reader').show();
                html5QrCode = new Html5Qrcode("reader");

                html5QrCode.start({
                        facingMode: "environment"
                    }, {
                        fps: 10,
                        qrbox: {
                            width: 250,
                            height: 100
                        },
                        aspectRatio: 1.0
                    },
                    (decodedText, decodedResult) => {
                        let cleanedText = decodedText;
                        if (cleanedText && cleanedText.includes('|')) {
                            cleanedText = cleanedText.split('|')[0].trim();
                        }
                        $('#barcode_scanner').val(cleanedText);

                        html5QrCode.stop().then((ignore) => {
                            $('#reader').hide();
                            isCameraOpen = false;
                            $('#btn_camera_scan').html('<i class="ri ri-camera-line me-1"></i> CAMERA');

                            var e = $.Event("keypress");
                            e.which = 13;
                            $('#barcode_scanner').trigger(e);
                        }).catch((err) => {
                            console.error("Failed to stop camera after scan:", err);
                        });
                    },
                    (errorMessage) => {}
                ).then(() => {
                    isCameraOpen = true;
                    $(this).html('<i class="ri ri-close-line me-1"></i> CLOSE CAMERA');
                }).catch((err) => {
                    console.error("Error starting camera", err);
                    $('#scan_alert').removeClass('alert-success').addClass('alert-danger').show();
                    $('#scan_msg').html(
                        '<strong>Error:</strong> Could not start camera. Please ensure camera permissions are granted.'
                        );
                    $('#reader').hide();
                });
            }

            $(function() {
                $('#btn_add_extra_item').click(function() {
                    if (window.isInvoiceLocked) {
                        Swal.fire('Error',
                            'Cannot modify items. Invoice is locked (E-invoice generated, LR booked or dispatched).',
                            'error');
                        return;
                    }
                    $('#extra_item_select').val(null).trigger('change');
                    $('#extra_item_qty').val('');
                    $('#extra_item_available_qty_text').text('');
                    $('#extraItemsModal').modal('show');
                });

                $('#extra_item_select').select2({
                    dropdownParent: $('#extraItemsModal'),
                    placeholder: 'Search by Art No, SKU, Color...',
                    allowClear: true,
                    ajax: {
                        url: "{{ url('sales_invoices/finished-goods-stock') }}",
                        dataType: 'json',
                        delay: 250,
                        data: function(params) {
                            return {
                                q: params.term
                            };
                        },
                        processResults: function(data) {
                            return {
                                results: data.results
                            };
                        },
                        cache: true
                    }
                }).on('select2:select', function(e) {
                    var data = e.params.data;
                    $('#extra_item_qty').attr('max', data.available_qty);
                    $('#extra_item_available_qty_text').text('Available Stock: ' + data
                        .available_qty);
                });

                $('#btn_confirm_extra_item').click(function() {
                    var data = $('#extra_item_select').select2('data')[0];
                    if (!data) {
                        Swal.fire('Error', 'Please select a finished good.', 'error');
                        return;
                    }
                    var qty = parseFloat($('#extra_item_qty').val());
                    if (!qty || qty <= 0) {
                        Swal.fire('Error', 'Please enter a valid quantity.', 'error');
                        return;
                    }
                    if (qty > data.available_qty) {
                        Swal.fire('Error', 'Quantity exceeds available stock (' + data
                            .available_qty + ').', 'error');
                        return;
                    }

                    var matchedItem = {
                        brand_name: 'Extra Finished Good',
                        item_name: data.art_no,
                        sleeve: data.sleeve_type,
                        sku: data.sku,
                        stock_entry_item_id: data.id,
                        api_color: data.color_name,
                        color_name: data.color_name,
                        color_id: data.color_id,
                        art_no: data.art_no,
                        uom_code: 'PCS',
                        uom_id: 1,
                        size_id: data.size,
                        size_name: data.size,
                        stock_qty: data.available_qty,
                        mrp: data.mrp,
                        rate: data.price,
                        is_extra: 1
                    };

                    addInvoiceItem(matchedItem, qty, null);
                    $('#extraItemsModal').modal('hide');
                });
            });
        });
        // Open Order Logic
        $('#btn_toggle_open_order').on('click', function() {
            $('#open_order_section').toggle();
        });

        if ($('#open_order_barcode_scanner').length) {
            $('#open_order_barcode_scanner').autocomplete({
                source: function(request, response) {
                    let codeToSearch = request.term;
                    if (codeToSearch) {
                        codeToSearch = codeToSearch.split('|')[0].trim();
                    }
                    $.getJSON("{{ url('sales_orders/search-stock-items') }}", {
                        term: codeToSearch,
                        store_id: window.getSelectedStoreIds().join(','),
                        brand_id: $('#brand_id').val(),
                        include_merged: 1
                    }, function(data) {
                        const results = Array.isArray(data) ? data : [];
                        if (request.term && results.length === 0) {
                            response([{
                                label: 'Barcode not found',
                                value: '',
                                noResult: true
                            }]);
                            return;
                        }
                        response(results);
                    });
                },
                minLength: 1,
                focus: function(event, ui) {
                    event.preventDefault();
                    return false;
                },
                select: function(event, ui) {
                    let $this = $(this);
                    if (ui.item && ui.item.noResult) {
                        event.preventDefault();
                        return false;
                    }
                    if (ui.item && ui.item.balance <= 0) {
                        Swal.fire({
                            icon: 'warning',
                            title: 'Out of Stock',
                            text: 'This item is out of stock and cannot be selected.',
                            timer: 2000,
                            showConfirmButton: false
                        });
                        event.preventDefault();
                        return false;
                    }

                    if (ui.item) {
                        // Clear the input synchronously to prevent text from lingering
                        $('#open_order_barcode_scanner').val('');
                        if ($('#open_order_barcode_scanner').data('ui-autocomplete')) {
                            $('#open_order_barcode_scanner').autocomplete('close');
                        }

                        let sleeveParam = ui.item.sleeve_type ?
                            `&sleeve_type=${encodeURIComponent(ui.item.sleeve_type)}` : '';
                        let sizeParam = ui.item.size ? `&size=${encodeURIComponent(ui.item.size)}` : '';
                        let itemCodeParam = ui.item.id ? `&item_code=${encodeURIComponent(ui.item.id)}` : '';
                        let artNoParam = ui.item.art_no ? `&art_no=${encodeURIComponent(ui.item.art_no)}` : '';
                        let storeIdVal = window.getSelectedStoreIds().join(',');
                        let storeParam = storeIdVal ? `&store_id=${encodeURIComponent(storeIdVal)}` : '';
                        let brandIdVal = $('#brand_id').val();
                        let brandParam = brandIdVal ? `&brand_id=${encodeURIComponent(brandIdVal)}&include_merged=1` : '';
                        $.ajax({
                            url: `{{ url('get-finished-item-stock') }}?code=${encodeURIComponent(ui.item.value)}${sleeveParam}${sizeParam}${itemCodeParam}${artNoParam}${storeParam}${brandParam}`,
                            type: 'GET',
                            success: function(res) {
                                if (res.success) {
                                    handleOpenOrderScan(res);
                                    $('#open_order_barcode_scanner').val('');
                                    setTimeout(function() {
                                        $('#open_order_barcode_scanner').val('').focus();
                                    }, 300);
                                } else {
                                    Swal.fire({
                                        icon: 'error',
                                        title: 'Item Not Found',
                                        text: 'Item not found or out of stock.',
                                        timer: 2000
                                    });
                                    setTimeout(function() {
                                        $('#open_order_barcode_scanner').focus();
                                    }, 150);
                                }
                            },
                            error: function() {
                                Swal.fire({
                                    icon: 'error',
                                    title: 'Error',
                                    text: 'Failed to fetch item details.',
                                    timer: 2000
                                });
                                setTimeout(function() {
                                    $('#open_order_barcode_scanner').focus();
                                }, 150);
                            }
                        });
                    }
                    event.preventDefault();
                    return false;
                }
            }).autocomplete("instance")._renderItem = function(ul, item) {
                if (item.noResult) {
                    return $("<li>")
                        .append(`<div class="ui-menu-item-wrapper text-danger fw-bold">Barcode not found</div>`)
                        .appendTo(ul);
                }

                // Calculate stock status
                let balance = parseFloat(item.balance) || 0;
                let outOfStock = balance <= 0;

                let skuInfo = item.sku ? ` | SKU: ${item.sku}` : '';
                let stockHtml = outOfStock ?
                    `<span class="search-item-balance text-center text-danger fw-bold" style="top: auto; bottom: 4px; right: 12px; transform: none; padding: 2px 8px; font-size: 0.78em; line-height: 1.2;">Stock: ${balance.toFixed(2)}<br>OUT OF STOCK</span>` :
                    `<span class="search-item-balance text-center" style="top: auto; bottom: 4px; right: 12px; transform: none; padding: 2px 8px; font-size: 0.78em; line-height: 1.2;">Stock: ${balance.toFixed(2)}</span>`;

                let $li = $("<li>").append(`<div class="ui-menu-item-wrapper open-order-search-item">
                    <span class="search-item-title">${item.label}</span>
                    ${stockHtml}
                    <div class="search-item-info">
                        Art No: ${item.art_no || '-'} ${skuInfo} | Price: ₹${parseFloat(item.price).toFixed(2)}
                    </div>
                </div>`).appendTo(ul);

                if (outOfStock) {
                    $li.addClass('ui-state-disabled');
                    $li.css('opacity', '0.6');
                    item.disabled = true;
                }
                return $li;
            };
        }

        $('#open_order_barcode_scanner').on('keypress', function(e) {
            if (e.which === 13) {
                e.preventDefault();
                let val = $(this).val();
                if (val) {
                    // Clear the input synchronously to prevent text from lingering
                    $('#open_order_barcode_scanner').val('');
                    if ($('#open_order_barcode_scanner').data('ui-autocomplete')) {
                        $('#open_order_barcode_scanner').autocomplete('close');
                    }

                    let codeToSearch = val.split('|')[0].trim();
                    let storeIdVal = window.getSelectedStoreIds().join(',');
                    let storeParam = storeIdVal ? `&store_id=${encodeURIComponent(storeIdVal)}` : '';
                    let brandIdVal = $('#brand_id').val();
                    let brandParam = brandIdVal ? `&brand_id=${encodeURIComponent(brandIdVal)}&include_merged=1` : '';
                    $.ajax({
                        url: `{{ url('get-finished-item-stock') }}?code=${encodeURIComponent(codeToSearch)}${storeParam}${brandParam}`,
                        type: 'GET',
                        success: function(res) {
                            if (res.success) {
                                handleOpenOrderScan(res);
                                $('#open_order_barcode_scanner').val('');
                                if ($('#open_order_barcode_scanner').data('ui-autocomplete')) {
                                    $('#open_order_barcode_scanner').autocomplete('close');
                                }
                                setTimeout(function() {
                                    $('#open_order_barcode_scanner').val('').focus();
                                }, 300);
                            } else {
                                Swal.fire({
                                    icon: 'error',
                                    title: 'Item Not Found',
                                    text: 'Item not found or out of stock.',
                                    timer: 2000
                                });
                                $('#open_order_barcode_scanner').focus();
                            }
                        },
                        error: function() {
                            Swal.fire({
                                icon: 'error',
                                title: 'Error',
                                text: 'Failed to fetch item details.',
                                timer: 2000
                            });
                            $('#open_order_barcode_scanner').focus();
                        }
                    });
                }
            }
        });

        function handleOpenOrderScan(res) {
            let $existing = $('#open-order-item-rows .item-row').filter(function() {
                return $(this).find('.sku-input').val() == (res.sku || '') &&
                    $(this).find('.size-input').val() == (res.size || '') &&
                    $(this).find('.color-id-input').val() == (res.color_id || '') &&
                    $(this).find('input[name*="[sleeve_type]"]').val() == (res.sleeve_type || '') &&
                    $(this).find('.art-no-input').val() == (res.art_no || '') &&
                    $(this).find('.stock-entry-item-id').val() == (res.stock_entry_item_id || '');
            }).first();

            if ($existing.length) {
                let $qty = $existing.find('.qty-input');
                let newQty = parseFloat($qty.val()) + 1;
                $qty.val(newQty).trigger('input');
                return;
            }

            let index = parseInt($('#openOrderItemIndex').val()) || 0;
            let displayName = res.finished_item_code || res.brand_name || res.item_name || res.sku || '';

            let isMissingPrice = (res.is_price_from_master === false || res.price_converted_from_mrp);
            if (isMissingPrice) {
                Swal.fire({
                    icon: 'error',
                    title: 'Item Price Missing',
                    text: `Art No '${res.art_no || ''}' does not exist in Item Prices table. Please add this Art No in Item Prices first.`,
                });
                $('#open_order_barcode_scanner').val('').focus();
                return;
            }

            let mrpVal = parseFloat(res.mrp || 0);
            let priceVal = parseFloat(res.price || 0);
            if (priceVal <= 0 && mrpVal > 0) {
                priceVal = Math.round(mrpVal / 1.5);
            }
            let mrp = mrpVal.toFixed(2);
            let price = priceVal.toFixed(2);
            let qty = 1;
            let amount = (qty * priceVal).toFixed(2);

            let size = res.size === null ? "" : res.size;
            let sizeStock = res.size_stock || {};
            let storeStockMap = res.store_stock || null;
            let balance = (storeStockMap && res.store_id && storeStockMap[String(res.store_id)] !== undefined)
                ? storeStockMap[String(res.store_id)]
                : (res.balance !== undefined ? res.balance : (sizeStock[size] || 0));

            let rowHtml = `
            <tr class="item-row">
                <td>
                    <div class="form-floating form-floating-outline">
                        <input type="text" class="form-control" value="${displayName}" readonly tabindex="-1">
                        <label>Stock Item*</label>
                    </div>
                    <input type="hidden" name="items[open_${index}][stock_entry_item_id]" class="stock-entry-item-id" value="${res.stock_entry_item_id || ''}">
                    ${window.buildItemStoreSelectHtml(`items[open_${index}][store_id]`, res.store_id || '', res.store_stock || null)}
                    <input type="hidden" name="items[open_${index}][item_id]" value="${res.item_id || ''}">
                    <input type="hidden" name="items[open_${index}][brand_cat_id]" value="${res.brand_cat_id || ''}">
                    <input type="hidden" name="items[open_${index}][is_extra]" value="1">
                    <input type="hidden" name="items[open_${index}][hsn_sac]" class="hsn-sac" value="${res.hsn_sac || $('#hsn_sac').val() || '62053000'}">
                </td>
                <td>
                    <div class="form-floating form-floating-outline">
                        <input type="text" name="items[open_${index}][sku]" class="form-control sku-input" value="${res.sku || ''}" readonly tabindex="-1">
                    </div>
                </td>
                <td>
                    <div class="form-floating form-floating-outline">
                        <input type="text" name="items[open_${index}][api_color]" class="form-control" value="${res.color_name || ''}">
                        <input type="hidden" name="items[open_${index}][color_id]" class="color-id-input" value="${res.color_id || ''}">
                        <input type="hidden" name="items[open_${index}][color_name]" value="${res.color_name || ''}">
                    </div>
                </td>
                <td>
                    <div class="form-floating form-floating-outline">
                        <input type="text" name="items[open_${index}][sleeve_type]" class="form-control" value="${res.sleeve_type || ''}" readonly tabindex="-1">
                    </div>
                </td>
                <td>
                    <div class="form-floating form-floating-outline">
                        <input type="text" name="items[open_${index}][art_no]" class="form-control art-no-input" value="${res.art_no || ''}" readonly tabindex="-1">
                    </div>
                </td>
                <td>
                    <div class="form-floating form-floating-outline">
                        <input type="text" class="form-control" value="PCS" readonly tabindex="-1">
                        <input type="hidden" name="items[open_${index}][uom_id]" value="PCS">
                        <input type="hidden" name="items[open_${index}][uom_code]" value="PCS">
                        <label>UOM</label>
                    </div>
                </td>
                <td>
                    <div class="form-floating form-floating-outline">
                        <input type="text" name="items[open_${index}][size_name]" class="form-control size-input" value="${res.size || ''}" readonly tabindex="-1">
                        <input type="hidden" name="items[open_${index}][size]" value="${res.size || ''}">
                    </div>
                </td>
                <td>
                    <div class="form-floating form-floating-outline">
                        <input type="number" name="items[open_${index}][quantity]" class="form-control qty-input open-qty" value="${qty}" data-original-qty="${qty}" data-stock="${Math.max(0, parseFloat(balance))}" min="0">
                    </div>
                    <div class="stock-info-wrapper mt-1">
                        <small class="stock-label text-muted">Stock: <span class="available-stock-display">${Math.max(0, parseFloat(balance)).toFixed(2)}</span></small>
                        <div class="text-danger small stock-error-msg" style="display: none; font-weight: 500;">Exceeds stock!</div>
                    </div>
                </td>
                <td>
                    <div class="form-floating form-floating-outline">
                        <input type="number" name="items[open_${index}][mrp]" class="form-control mrp-input" value="${mrp}" min="0" tabindex="-1" readonly>
                    </div>
                </td>
                <td>
                    <div class="form-floating form-floating-outline">
                        <input type="number" name="items[open_${index}][rate]" class="form-control rate-input open-rate" value="${price}" step="0.01" min="0" readonly>
                    </div>
                </td>
                <td>
                    <div class="form-floating form-floating-outline">
                        <input type="text" name="items[open_${index}][amount]" class="form-control amount-input amount open-amount" value="${amount}" readonly tabindex="-1">
                    </div>
                </td>
                <td>
                    <button type="button" class="btn btn-danger btn-sm open_delete_row"><i class="ri ri-delete-bin-line"></i></button>
                </td>
            </tr>`;

            $('#open-order-item-rows tbody').append(rowHtml);
            if (typeof window.updateOpenOrderIndices === 'function') {
                window.updateOpenOrderIndices();
            } else if (typeof updateOpenOrderIndices === 'function') {
                updateOpenOrderIndices();
            }
            if (typeof window.calculateTotals === 'function') {
                window.calculateTotals();
            } else if (typeof calculateTotals === 'function') {
                calculateTotals();
            }
            if (typeof window.applyOpenOrderArtNoFilter === 'function') {
                window.applyOpenOrderArtNoFilter();
            } else if (typeof applyOpenOrderArtNoFilter === 'function') {
                applyOpenOrderArtNoFilter();
            }
        }

        $(document).on('input', '.open-qty, .open-rate', function() {
            let $row = $(this).closest('.item-row');
            let qtyInput = $row.find('.open-qty');
            let qty = parseFloat(qtyInput.val()) || 0;
            let originalQty = parseFloat(qtyInput.attr('data-original-qty')) || 0;
            let rate = parseFloat($row.find('.open-rate').val()) || 0;
            let available = parseFloat($row.find('.available-stock-display').text()) || 0;
            let maxAllowedStock = Math.max(available, originalQty);

            // if (qty > available) { // old line
            if (qty > maxAllowedStock) { // new line
                qtyInput.addClass('is-invalid');
                $row.find('.stock-error-msg').show();
            } else {
                qtyInput.removeClass('is-invalid');
                $row.find('.stock-error-msg').hide();
            }

            $row.find('.open-amount').val((qty * rate).toFixed(2));
            if (typeof window.calculateTotals === 'function') window.calculateTotals();
        });

        $(document).on('input change', '.qty, .rate, .open-qty, .open-rate', function() {
            var row = $(this).closest('.item-row');
            var qtyInput = row.find('.qty, .open-qty');
            var qtyVal = qtyInput.val();
            var rateInput = row.find('.rate, .open-rate');
            var rateVal = rateInput.val();
            var amountInput = row.find('.amount, .open-amount');
            if (rateVal === '' || rateVal === null || rateVal === undefined || qtyVal === '' || qtyVal === null) {
                amountInput.val('');
            } else {
                var qty = parseFloat(qtyVal) || 0;
                var rate = parseFloat(rateVal) || 0;
                amountInput.val((qty * rate).toFixed(2));
            }
            calculateTotals();
        });


        $(document).on('click', '.open_delete_row', function() {
            $(this).closest('.item-row').remove();
            if (typeof window.updateOpenOrderIndices === 'function') {
                window.updateOpenOrderIndices();
            } else if (typeof updateOpenOrderIndices === 'function') {
                updateOpenOrderIndices();
            }
            if (typeof window.calculateTotals === 'function') {
                window.calculateTotals();
            } else if (typeof calculateTotals === 'function') {
                calculateTotals();
            }
        });

        let openOrderHtml5QrCode = null;
        let isOpenOrderCameraOpen = false;

        $('#btn_open_order_camera_scan').click(function() {
            if (isOpenOrderCameraOpen && openOrderHtml5QrCode) {
                openOrderHtml5QrCode.stop().then((ignore) => {
                    $('#open_order_reader').hide();
                    isOpenOrderCameraOpen = false;
                    $(this).html('<i class="ri ri-camera-line me-1"></i> CAMERA');
                    $('#open_order_barcode_scanner').focus();
                }).catch((err) => {
                    console.error("Failed to stop camera:", err);
                });
            } else {
                $('#open_order_reader').show();
                openOrderHtml5QrCode = new Html5Qrcode("open_order_reader");

                openOrderHtml5QrCode.start({
                        facingMode: "environment"
                    }, {
                        fps: 10,
                        qrbox: {
                            width: 250,
                            height: 100
                        },
                        aspectRatio: 1.0
                    },
                    (decodedText, decodedResult) => {
                        let cleanedText = decodedText;
                        if (cleanedText && cleanedText.includes('|')) {
                            cleanedText = cleanedText.split('|')[0].trim();
                        }
                        $('#open_order_barcode_scanner').val(cleanedText);

                        openOrderHtml5QrCode.stop().then((ignore) => {
                            $('#open_order_reader').hide();
                            isOpenOrderCameraOpen = false;
                            $('#btn_open_order_camera_scan').html(
                                '<i class="ri ri-camera-line me-1"></i> CAMERA');

                            var e = $.Event("keypress");
                            e.which = 13;
                            $('#open_order_barcode_scanner').trigger(e);
                        }).catch((err) => {
                            console.error("Failed to stop camera after scan:", err);
                        });
                    },
                    (errorMessage) => {}
                ).then(() => {
                    isOpenOrderCameraOpen = true;
                    $(this).html('<i class="ri ri-close-line me-1"></i> CLOSE CAMERA');
                }).catch((err) => {
                    console.error("Error starting camera", err);
                    $('#open_order_scan_alert').removeClass('alert-success').addClass('alert-danger')
                .show();
                    $('#open_order_scan_msg').html(
                        '<strong>Error:</strong> Could not start camera. Please ensure camera permissions are granted.'
                        );
                    $('#open_order_reader').hide();
                });
            }
        });

        window.getSelectedStoreIds = function() {
            var val = $('#store_id').val();
            if (Array.isArray(val)) {
                return val.map(String).filter(Boolean);
            }
            return val ? [String(val)] : [];
        };

        window.getSelectedStoreText = function() {
            return $('#store_id option:selected').map(function() {
                return ($(this).text() || '').trim();
            }).get().join(', ').toUpperCase();
        };

        window.buildItemStoreSelectHtml = function(inputName, preferredStoreId, storeStockMap) {
            let selectedOpts = $('#store_id option:selected').map(function() {
                return { id: String($(this).val()), text: $(this).text().trim() };
            }).get();
            let hasStockMap = storeStockMap && typeof storeStockMap === 'object' && Object.keys(storeStockMap).length > 0;
            let chosenId = preferredStoreId ? String(preferredStoreId) : (selectedOpts[0] ? selectedOpts[0].id : '');
            if (hasStockMap) {
                let firstWithStock = selectedOpts.find(o => parseFloat(storeStockMap[o.id] ?? 0) > 0);
                if ((!chosenId || parseFloat(storeStockMap[chosenId] ?? 0) <= 0) && firstWithStock) {
                    chosenId = firstWithStock.id;
                }
            } else if (selectedOpts.length && !selectedOpts.some(o => o.id === chosenId)) {
                chosenId = selectedOpts[0].id;
            }
            let anyPositive = hasStockMap && selectedOpts.some(o => parseFloat(storeStockMap[o.id] ?? 0) > 0);
            let optionsHtml = selectedOpts.map(o => {
                if (hasStockMap) {
                    let sQty = parseFloat(storeStockMap[o.id] ?? 0);
                    let isDisabled = anyPositive && sQty <= 0 ? 'disabled' : '';
                    return `<option value="${o.id}" data-stock="${sQty}" ${o.id === chosenId ? 'selected' : ''} ${isDisabled}>${o.text} (${sQty})</option>`;
                }
                return `<option value="${o.id}" ${o.id === chosenId ? 'selected' : ''}>${o.text}</option>`;
            }).join('');
            let hideStyle = selectedOpts.length > 1 ? '' : 'display:none;';
            let stockAttr = hasStockMap ? `data-store-stock='${JSON.stringify(storeStockMap)}'` : '';
            return `<select name="${inputName}" class="form-select form-select-sm mt-1 item-store-select" ${stockAttr} style="${hideStyle}">${optionsHtml}</select>`;
        };

        $(document).on('change', '.item-store-select', function() {
            let $sel = $(this);
            let $opt = $sel.find('option:selected');
            let stockAttr = $opt.attr('data-stock');
            if (stockAttr !== undefined && stockAttr !== '') {
                let newStock = parseFloat(stockAttr) || 0;
                let $row = $sel.closest('tr');
                $row.find('.available-stock-display').text(newStock.toFixed(2));
                $row.find('.qty-input, .qty').attr('data-stock', newStock).trigger('input');
            }
        });

        window.syncAllItemStoreSelects = function() {
            let selectedOpts = $('#store_id option:selected').map(function() {
                return { id: String($(this).val()), text: $(this).text().trim() };
            }).get();
            $('.item-store-select').each(function() {
                let $sel = $(this);
                let prevVal = String($sel.val() || '');
                let storeStockMap = null;
                let rawStockAttr = $sel.attr('data-store-stock');
                if (rawStockAttr) {
                    try {
                        let parsed = JSON.parse(rawStockAttr);
                        if (parsed && typeof parsed === 'object' && Object.keys(parsed).length > 0) {
                            storeStockMap = parsed;
                        }
                    } catch (e) {}
                }
                if (!storeStockMap) {
                    let fallbackMap = {};
                    let foundAny = false;
                    $sel.find('option').each(function() {
                        let st = $(this).attr('data-stock');
                        if (st !== undefined && st !== '') {
                            fallbackMap[String($(this).val())] = parseFloat(st) || 0;
                            foundAny = true;
                        }
                    });
                    if (foundAny) storeStockMap = fallbackMap;
                }

                let hasStockMap = storeStockMap && Object.keys(storeStockMap).length > 0;
                let anyPositive = hasStockMap && selectedOpts.some(o => parseFloat(storeStockMap[o.id] ?? 0) > 0);
                let chosenId = selectedOpts.some(o => o.id === prevVal) ? prevVal : (selectedOpts[0] ? selectedOpts[0].id : '');
                if (hasStockMap && (!chosenId || parseFloat(storeStockMap[chosenId] ?? 0) <= 0)) {
                    let firstWithStock = selectedOpts.find(o => parseFloat(storeStockMap[o.id] ?? 0) > 0);
                    if (firstWithStock) chosenId = firstWithStock.id;
                }

                $sel.empty();
                selectedOpts.forEach(function(o) {
                    if (hasStockMap) {
                        let sQty = parseFloat(storeStockMap[o.id] ?? 0);
                        let $opt = $(`<option value="${o.id}" data-stock="${sQty}">${o.text} (${sQty})</option>`);
                        if (o.id === chosenId) $opt.prop('selected', true);
                        if (anyPositive && sQty <= 0) $opt.prop('disabled', true);
                        $sel.append($opt);
                    } else {
                        $sel.append(new Option(o.text, o.id, o.id === chosenId, o.id === chosenId));
                    }
                });
                if (chosenId) {
                    $sel.val(chosenId);
                }
                if (selectedOpts.length > 1) {
                    $sel.show();
                } else {
                    $sel.hide();
                }
            });
        };

        let originalBrandId = "{{ isset($invoice) ? $invoice->brand_id : '' }}";
        let originalStoreId = "{{ isset($invoice) ? $invoice->store_id : '' }}";
        let originalStoreIds = @json(isset($invoice) ? $invoice->effective_store_ids : []);
        let originalInvNo = "{{ isset($invoice) ? $invoice->inv_no : '' }}";
        let originalInvDate = "{{ isset($invoice) ? $invoice->inv_date->format('d-m-Y') : '' }}";

        const allStoreOptionsCache = $('#store_id option').map(function() {
            return {
                id: $(this).val(),
                text: $(this).text(),
                group: $(this).attr('data-group') || 'fg'
            };
        }).get();

        function filterStoreOptionsByGroup(group, preselectIds) {
            let $select = $('#store_id');
            let targetIds = Array.isArray(preselectIds) ? preselectIds.map(String) : [];
            $select.empty();
            let groupOpts = allStoreOptionsCache.filter(opt => opt.group === group);
            // Append preselected options first in exact priority order, then remaining options
            targetIds.forEach(function(tid) {
                let opt = groupOpts.find(o => String(o.id) === tid);
                if (opt) {
                    let $opt = new Option(opt.text, opt.id, true, true);
                    $($opt).attr('data-group', opt.group);
                    $select.append($opt);
                }
            });
            groupOpts.forEach(function(opt) {
                if (!targetIds.includes(String(opt.id))) {
                    let $opt = new Option(opt.text, opt.id, false, false);
                    $($opt).attr('data-group', opt.group);
                    $select.append($opt);
                }
            });
            if ($select.val() === null || $select.val().length === 0) {
                let firstVal = $select.find('option:first').val();
                if (group === 'fg' && $select.find('option[value="3"]').length) {
                    firstVal = '3';
                }
                if (firstVal) {
                    $select.val([firstVal]);
                }
            }
            $select.trigger('change.select2');
            let curIds = window.getSelectedStoreIds();
            $('#primary_store_id').val(curIds[0] || '');
        }

        function getFinancialYearStart(dateStr) {
            if (!dateStr) return null;
            let parts = dateStr.split('-');
            let year, month;
            if (parts[0].length === 4) {
                year = parseInt(parts[0]);
                month = parseInt(parts[1]);
            } else {
                year = parseInt(parts[2]);
                month = parseInt(parts[1]);
            }
            return (month >= 4) ? year : (year - 1);
        }

        $('#inv_no').on('input', function() {
            $('#is_manual_inv_no').val('1');
        });

        let invoiceNoAjaxRequest = null;

        function updateInvoiceNo() {
            if (invoiceNoAjaxRequest && invoiceNoAjaxRequest.readyState !== 4) {
                invoiceNoAjaxRequest.abort();
                invoiceNoAjaxRequest = null;
            }

            let storeIds = window.getSelectedStoreIds();
            let storeId = storeIds[0] || '';
            let brandId = $('#brand_id').val();
            let invDate = $('input[name="inv_date"]').val();
            let storeText = window.getSelectedStoreText();

            let isRM = ($('input[name="store_category_group"]:checked').val() === 'rm')
                || (storeText.includes('FABRIC') || storeText.includes('ACCESSORIES') || storeText.includes('SCRAP') || storeText.includes('DHOTI') || storeIds.includes('1') || storeIds.includes('2') || storeIds.includes('16'));
            if (isRM) {
                if (!invDate) {
                    $('#inv_no').val('');
                    return;
                }
            } else {
                if (!brandId || !invDate) {
                    $('#inv_no').val('');
                    return;
                }
            }

            if (originalInvNo && ((isRM && storeIds.includes(String(originalStoreId))) || (!isRM && brandId == originalBrandId)) && getFinancialYearStart(invDate) === getFinancialYearStart(originalInvDate)) {
                $('#inv_no').val(originalInvNo);
                return;
            }

            invoiceNoAjaxRequest = $.ajax({
                url: '{{ url('sales_invoices/get_next_invoice_no') }}',
                method: 'GET',
                data: {
                    store_id: storeId,
                    store_ids: storeIds,
                    store_name: storeText,
                    brand_id: brandId,
                    inv_date: invDate
                },
                success: function(response) {
                    if (response.success) {
                        $('#inv_no').val(response.inv_no);
                        $('#is_manual_inv_no').val('0');
                    } else {
                        console.error(response.message);
                    }
                },
                error: function(xhr, status) {
                    if (status !== 'abort') {
                        console.error('AJAX error fetching invoice number');
                    }
                }
            });
        }

        window.availableStoreStockItems = [];

        function initStoreStockAutocomplete() {
            let $input = $('#store_stock_search_input');
            if (!$input.length) return;

            if ($input.hasClass('ui-autocomplete-input')) {
                $input.autocomplete('destroy');
            }

            $input.autocomplete({
                minLength: 1,
                source: function(request, response) {
                    let term = (request.term || '').toLowerCase().trim();
                    let items = window.availableStoreStockItems || [];
                    if (!term) {
                        response([]);
                        return;
                    }

                    let filtered = items.filter(function(it) {
                        let nameMatch = (it.item_name || '').toLowerCase().indexOf(term) !== -1;
                        let artMatch = (it.art_no || '').toLowerCase().indexOf(term) !== -1;
                        let codeMatch = (it.raw_material_code || '').toLowerCase().indexOf(term) !== -1;
                        let styleMatch = (it.style_name || '').toLowerCase().indexOf(term) !== -1;
                        return nameMatch || artMatch || codeMatch || styleMatch;
                    });

                    if (filtered.length === 0) {
                        response([{
                            label: 'No matching stock items found in this store',
                            value: '',
                            noResult: true
                        }]);
                        return;
                    }

                    response(filtered.slice(0, 30).map(function(it) {
                        return {
                            label: it.display_label,
                            value: it.item_name,
                            rawItem: it
                        };
                    }));
                },
                focus: function(event, ui) {
                    return false;
                },
                select: function(event, ui) {
                    event.preventDefault();
                    if (ui.item && !ui.item.noResult && ui.item.rawItem) {
                        addRawMaterialToInvoice(ui.item.rawItem);
                        $(this).val('');
                    }
                    return false;
                }
            }).autocomplete("instance")._renderItem = function(ul, item) {
                if (item.noResult) {
                    return $("<li>")
                        .append(`<div class="p-2 text-muted text-center small">${item.label}</div>`)
                        .appendTo(ul);
                }
                let raw = item.rawItem;
                let storeIds = window.getSelectedStoreIds();
                let storeText = window.getSelectedStoreText();
                let isScrap = (storeIds.length === 1 && (storeIds.includes('15') || storeText.includes('SCRAP')));
                let styleBadge = (raw.style_name && (raw.store_id == 1 || storeIds.includes('1'))) ? `<span class="badge bg-label-info ms-1 small" style="font-size: 11px;">Style: ${raw.style_name}</span>` : '';
                let storeBadge = (storeIds.length > 1 && raw.store_name) ? `<span class="badge bg-label-primary ms-1 small" style="font-size: 11px;">${raw.store_name}</span>` : '';
                let hasArt = !isScrap && raw.art_no && raw.art_no !== '-' && raw.art_no.trim() !== '';
                let artBadge = hasArt ? `<span class="badge bg-label-secondary ms-1 small" style="font-size: 11px;">Art: ${raw.art_no}</span>` : '';
                let html = `
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <strong class="text-dark">${raw.item_name || 'Raw Material'}</strong>
                            ${storeBadge}
                            ${styleBadge}
                            ${artBadge}
                        </div>
                        <div class="text-end ms-3">
                            <span class="badge bg-label-success small" style="font-size: 11px;">Avail: ${raw.available_qty} ${raw.uom_code || raw.uom_name || 'PCS'}</span>
                            <span class="fw-bold text-primary ms-1">₹${parseFloat(raw.rate || 0).toFixed(2)}</span>
                        </div>
                    </div>`;
                return $("<li>").append(html).appendTo(ul);
            };

            $input.off('focus.stock_ac click.stock_ac');
        }

        function loadStoreStockItems(storeIdsInput) {
            let storeIds = Array.isArray(storeIdsInput) ? storeIdsInput : window.getSelectedStoreIds();
            let storeText = window.getSelectedStoreText();
            let isAllowed = ($('input[name="store_category_group"]:checked').val() === 'rm')
                || (storeText.includes('FABRIC') || storeText.includes('ACCESSORIES') || storeText.includes('SCRAP') || storeText.includes('DHOTI') || storeIds.includes('1') || storeIds.includes('2') || storeIds.includes('16'));
            if (!storeIds.length || !isAllowed) {
                window.availableStoreStockItems = [];
                return;
            }
            $.ajax({
                url: '{{ url('sales_invoices/get-store-stock-items') }}',
                method: 'GET',
                data: { store_id: storeIds[0], store_ids: storeIds, store_name: storeText },
                success: function(response) {
                    if (response.success) {
                        window.availableStoreStockItems = response.data || [];
                        initStoreStockAutocomplete();
                    }
                }
            });
        }

        function addRawMaterialToInvoice(matchedItem) {
            if (!matchedItem) return;

            let existingRow = null;
            $('#item-rows tr.item-row').each(function() {
                if ($(this).find('.stock-entry-item-id').val() == matchedItem.stock_entry_item_id) {
                    existingRow = $(this);
                }
            });

            if (existingRow) {
                let qtyInput = existingRow.find('.qty');
                let currentQty = parseFloat(qtyInput.val()) || 0;
                let maxStock = parseFloat(matchedItem.available_qty) || 999999;

                if (currentQty + 1 > maxStock) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Stock Exceeded',
                        text: 'Cannot add more. Available stock is ' + maxStock,
                        timer: 2000,
                        showConfirmButton: false
                    });
                    return;
                }

                qtyInput.val(currentQty + 1).trigger('input');
            } else {
                let index = $('#item-rows .item-row').length;
                if (index === 1 && $('#item-rows .item-row td').attr('colspan')) {
                    $('#item-rows').empty();
                    index = 0;
                }

                let storeIds = window.getSelectedStoreIds();
                let itemStoreId = matchedItem.store_id || storeIds[0] || '';
                let hasFabric = storeIds.includes('1');
                let onlyScrap = (storeIds.length === 1 && (storeIds.includes('15') || window.getSelectedStoreText().includes('SCRAP')));
                let storeTag = (storeIds.length > 1 && matchedItem.store_name) ? `<span class="badge bg-label-primary ms-1" style="font-size: 10px;">${matchedItem.store_name}</span>` : '';
                let rateVal = parseFloat(matchedItem.rate || 0);
                let html = `
                <tr class="item-row rm-item-row">
                    <td class="s-no text-center">${index + 1}</td>
                    <td>
                        <div class="fw-bold text-dark">${matchedItem.item_name || 'Raw Material'} ${storeTag}</div>
                        <input type="hidden" class="invoice-item-db-id" name="items[${index}][id]" value="">
                        <input type="hidden" name="items[${index}][stock_entry_item_id]" class="stock-entry-item-id" value="${matchedItem.stock_entry_item_id}">
                        <input type="hidden" name="items[${index}][store_id]" class="item-store-id" value="${itemStoreId}">
                        <input type="hidden" name="items[${index}][item_name]" class="item-name" value="${matchedItem.item_name || ''}">
                        <input type="hidden" name="items[${index}][brand_name]" class="brand-name" value="${matchedItem.item_name || ''}">
                        <input type="hidden" name="items[${index}][stock_qty]" class="stock-qty" value="${matchedItem.available_qty}">
                    </td>
                    <td class="rm-style-col" style="${hasFabric ? '' : 'display: none;'}">
                        <span class="style-text">${matchedItem.style_name || '-'}</span>
                        <input type="hidden" name="items[${index}][style_id]" class="style-id" value="${matchedItem.style_id || ''}">
                        <input type="hidden" name="items[${index}][style_name]" class="style-name" value="${matchedItem.style_name || ''}">
                    </td>
                    <td class="rm-art-col" style="${onlyScrap ? 'display: none;' : ''}">
                        <span class="art-no-text">${matchedItem.art_no || '-'}</span>
                        <input type="hidden" name="items[${index}][art_no]" class="art-no" value="${matchedItem.art_no || ''}">
                    </td>
                    <td>
                        <span class="uom-text">${matchedItem.uom_code || matchedItem.uom_name || 'PCS'}</span>
                        <input type="hidden" name="items[${index}][uom_id]" class="uom-id" value="${matchedItem.uom_id || ''}">
                        <input type="hidden" name="items[${index}][uom_code]" class="uom-code" value="${matchedItem.uom_code || matchedItem.uom_name || 'PCS'}">
                    </td>
                    <td>
                        <div class="form-floating form-floating-outline">
                            <input type="text" class="form-control hsn-sac" name="items[${index}][hsn_sac]" value="${matchedItem.hsn_sac || ''}" placeholder="HSN Code">
                            <label>HSN Code *</label>
                        </div>
                    </td>
                    <td>
                        <div class="form-floating form-floating-outline">
                            <input type="number" min="0.01" step="any" class="form-control qty" name="items[${index}][quantity]" value="1" data-original-qty="1" data-stock="${matchedItem.available_qty}" placeholder="Qty">
                            <label>Qty *</label>
                        </div>
                        <div class="qty-error text-danger small" style="display:none;"></div>
                        <small class="text-muted d-block" style="font-weight: 500;">Stock: ${matchedItem.available_qty}</small>
                    </td>
                    <td>
                        <div class="form-floating form-floating-outline">
                            <input type="number" min="0.01" step="any" class="form-control rate" name="items[${index}][rate]" value="${rateVal}" placeholder="Price">
                            <label>Price *</label>
                        </div>
                    </td>
                    <td>
                        <div class="form-floating form-floating-outline">
                            <input type="text" class="form-control amount" name="items[${index}][amount]" value="${rateVal.toFixed(2)}" placeholder="Amount" readonly>
                            <label>Amount *</label>
                        </div>
                    </td>
                    <td>
                        <button type="button" class="btn btn-sm btn-danger remove-item"><i class="ri ri-delete-bin-line"></i></button>
                    </td>
                </tr>`;

                $('#item-rows').append(html);
                updateSerialNumbers();
                calculateTotals();
            }
        }

        function applyStoreMode(isInit) {
            let storeIds = window.getSelectedStoreIds();
            let storeText = window.getSelectedStoreText();
            let activeGroup = $('input[name="store_category_group"]:checked').val();
            let isRM = (activeGroup === 'rm') || (storeText.includes('FABRIC') || storeText.includes('ACCESSORIES') || storeText.includes('SCRAP') || storeText.includes('DHOTI') || storeIds.includes('1') || storeIds.includes('2') || storeIds.includes('16'));
            let isOnlyScrap = (storeIds.length === 1 && (storeText.includes('SCRAP') || storeIds.includes('15')));
            let isFabric = storeText.includes('FABRIC') || storeIds.includes('1');

            if (isRM) {
                $('#agent_container').hide();
                if (!isInit) {
                    $('#agent_id').val('').trigger('change.select2');
                }
            } else {
                $('#agent_container').show();
            }

            if (isRM) {
                $('#hsn_container').hide();
                $('#brand_container').hide();
                $('#so_container').hide();
                $('#brand_required_star').hide();
                $('#so_required_star').hide();
                $('#barcode_scan_section').hide();
                $('#btn_toggle_open_order').hide();
                $('#open_order_section').hide();
                $('#art_no_filter_container').hide();
                $('#fg_table_header').hide();
                $('#rm_table_header').show();
                $('#store_stock_search_section').show();
                $('#delivery_order_show_fields_section').hide();
                $('#show_mrp_container').hide();

                if (isFabric) {
                    $('.rm-style-col').show();
                } else {
                    $('.rm-style-col').hide();
                }

                if (isOnlyScrap) {
                    $('.rm-art-col').hide();
                } else {
                    $('.rm-art-col').show();
                }

                loadStoreStockItems(storeIds);
                updateInvoiceNo();
            } else {
                $('#hsn_container').show();
                $('#brand_container').show();
                $('#so_container').show();
                $('#brand_required_star').show();
                $('#so_required_star').show();
                $('#barcode_scan_section').show();
                $('#btn_toggle_open_order').show();
                $('#art_no_filter_container').show();
                $('#rm_table_header').hide();
                $('#fg_table_header').show();
                $('#store_stock_search_section').hide();
                $('#delivery_order_show_fields_section').show();
                $('#show_mrp_container').show();

                let currentHsn = $('#hsn_sac').val();
                if (!currentHsn) {
                    $('#hsn_sac').val('62053000');
                }

                updateInvoiceNo();
            }
        }

        let previousStoreIsRM = ($('input[name="store_category_group"]:checked').val() === 'rm');

        filterStoreOptionsByGroup(
            previousStoreIsRM ? 'rm' : 'fg',
            @json($selectedStoreIds)
        );

        $('input[name="store_category_group"]').on('change', function() {
            let newGroup = $(this).val();
            filterStoreOptionsByGroup(newGroup, []);
            $('#store_id').trigger('change');
        });

        $('#store_id').on('select2:select', function(e) {
            var element = e.params.data.element;
            var $element = $(element);
            $element.detach();
            $(this).append($element);
            $(this).trigger('change.select2');
        });

        $('#store_id').on('change', function() {
            let storeIds = window.getSelectedStoreIds();
            $('#primary_store_id').val(storeIds[0] || '');
            let storeText = window.getSelectedStoreText();
            let isRM = ($('input[name="store_category_group"]:checked').val() === 'rm')
                || (storeText.includes('FABRIC') || storeText.includes('ACCESSORIES') || storeText.includes('SCRAP') || storeText.includes('DHOTI') || storeIds.includes('1') || storeIds.includes('2') || storeIds.includes('16'));

            // Only clear items when switching between Finished Goods and Raw Material / Scrap groups
            if (isRM !== previousStoreIsRM) {
                $('#item-rows').empty();
                $('#open-order-item-rows tbody').empty();
                $('#store_stock_search_input').val('');
                $('#barcode_scanner').val('');
                $('#rm_item_details_total_qty').text('0.00');
                $('#item_details_total_qty').text('0.00');
                if (isRM) {
                    $('#brand_id').val('').trigger('change.select2');
                    $('#so_ids').val([]).trigger('change.select2');
                    $('#agent_id').val('').trigger('change.select2');
                }
            }

            if (!isRM && typeof window.loadCustomerSalesOrders === 'function') {
                window.loadCustomerSalesOrders(true);
            }

            previousStoreIsRM = isRM;

            if (typeof calculateTotals === 'function') {
                calculateTotals();
            }

            if (typeof window.syncAllItemStoreSelects === 'function') {
                window.syncAllItemStoreSelects();
            }

            applyStoreMode(false);
        });

        $('#brand_id').on('change', function() {
            updateInvoiceNo();
            if (typeof window.loadCustomerSalesOrders === 'function') {
                window.loadCustomerSalesOrders(false);
            }
        });

        $('input[name="inv_date"]').on('change input', function() {
            updateInvoiceNo();
        });

        applyStoreMode(true);
        if (typeof calculateTotals === 'function') {
            calculateTotals();
        }

        $(function() {
            if (window.isInvoiceLocked) {

                $('form.common-form input, form.common-form select, form.common-form textarea').each(function() {
                    var $el = $(this);
                    var nameAttr = $el.attr('name');

                    if ($el.attr('type') === 'hidden' && (nameAttr === '_token' || nameAttr ===
                        '_method')) {
                        return;
                    }
                    if ($el.attr('type') === 'submit' || $el.is('button') || $el.hasClass('btn')) {
                        return;
                    }

                    if ($el.is('select')) {
                        $el.prop('disabled', true);
                        if ($el.hasClass('select2-hidden-accessible')) {
                            $el.select2({
                                width: '100%',
                                dropdownParent: $('body')
                            });
                        }
                    } else if ($el.attr('type') === 'checkbox' || $el.attr('type') === 'radio' || $el.attr(
                            'type') === 'file' || $el.hasClass('flatpickr-input') || $el.hasClass(
                            'date-picker') || nameAttr === 'inv_date' || nameAttr === 'due_date') {
                        $el.prop('disabled', true);
                        if ($el.hasClass('flatpickr-input') || $el.hasClass('date-picker') || nameAttr ===
                            'inv_date' || nameAttr === 'due_date') {
                            $el.css('pointer-events', 'none');
                        }
                    } else {
                        $el.prop('readonly', true);
                    }
                });

                $('input').each(function() {
                    if (this._flatpickr) {
                        this._flatpickr.destroy();
                    }
                });

                  $('#btn_add_extra_item, #open_camera, #open_order_camera, .remove-item, form.common-form button[type="submit"], form.common-form input[type="submit"]').hide();
            }

            $('form.common-form').on('submit', function() {
                $(this).find('select, input, textarea').prop('disabled', false);
            });
        });
    </script>
@endsection

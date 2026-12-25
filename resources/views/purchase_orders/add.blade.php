@extends('layouts.common')
@section('title', ($purchaseOrder ? 'Edit' : 'Add') . ' Purchase Order - ' . env('WEBSITE_NAME'))
@section('content')
<style>
    .po_store_category + .select2-container {
        pointer-events: none;
        opacity: 0.85;
    }
    .po_store_category + .select2-container .select2-selection {
        background-color: #f5f5f9 !important;
        cursor: not-allowed !important;
    }
</style>

<div class="container-xxl section-padding">
    <div class="row">
        <div class="col-lg-12">
            @include('flash_messages')
            {{-- @if ($errors->any())
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <strong>Validation / Save Errors:</strong>
                    <ul class="mb-0 mt-1">
                        @foreach ($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif --}}
        </div>
        <div class="col-lg-12">
            <form action="{{ $purchaseOrder ? url('purchase_orders/add/' . $purchaseOrder->id) : url('purchase_orders/add') }}" method="POST" enctype="multipart/form-data" class="common-form" autocomplete="off" novalidate>
                @csrf
                <div class="card mb-4">
                    <div class="card-body">
                        <div class="card-header-box">
                            <h4>{{ $purchaseOrder ? 'Edit' : 'Add' }} Purchase Order</h4>
                        </div>
                        <div class="row g-4">
                            <div class="col-md-6 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control @error('po_number') is-invalid @enderror" id="po_number" name="po_number" placeholder="Enter PO Number" value="{{ old('po_number', $purchaseOrder->po_number ?? $nextPoNumber ?? '') }}" readonly>
                                    <label for="po_number">PO Number <span class="text-danger">*</span></label>
                                </div>
                                @error('po_number')
                                    <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-md-6 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control po_date @error('po_date') is-invalid @enderror" id="po_date" name="po_date" autocomplete="off" placeholder="Enter PO Date" value="{{ old('po_date', $purchaseOrder ? $purchaseOrder->po_date->format('d-m-Y') : '') }}" />
                                    <label for="po_date">PO Date <span class="text-danger">*</span></label>
                                </div>
                                @error('po_date')
                                    <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-md-6 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <select id="purchase_commission_agent_id" name="purchase_commission_agent_id"
                                        class="select2 form-select @error('purchase_commission_agent_id') is-invalid @enderror" data-placeholder="Select Purchase Commission Agent">
                                        <option value="" {{ old('purchase_commission_agent_id', $purchaseOrder->purchase_commission_agent_id ?? '') == '' ? 'selected' : '' }}>Select Purchase Commission Agent</option>
                                        @foreach($purchaseCommissionAgents as $agent)
                                            <option value="{{ $agent->id }}" {{ old('purchase_commission_agent_id', $purchaseOrder->purchase_commission_agent_id ?? '') == $agent->id ? 'selected' : '' }}>{{ $agent->name }} ({{ $agent->code }})</option>
                                        @endforeach
                                    </select>
                                    <label for="purchase_commission_agent_id">Purchase Commission Agent</label>
                                </div>
                                @error('purchase_commission_agent_id')
                                    <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-md-6 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <input type="number" class="form-control @error('commission') is-invalid @enderror" id="commission" name="commission" step="0.01" placeholder="Enter Commission (%)" value="{{ old('commission', $purchaseOrder->commission ?? '') }}" min="0">
                                    <label for="commission">Commission (%)</label>
                                </div>
                                <div id="commission-error" class="text-danger mt-1 small d-none"></div>
                                @error('commission')
                                    <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-md-6 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <select id="supplier_id" name="supplier_id" class="select2 form-select @error('supplier_id') is-invalid @enderror" data-placeholder="Select Supplier">
                                        <option value="">Select Supplier</option>
                                        @foreach($suppliers as $supplier)
                                            <option value="{{ $supplier->id }}" data-state-id="{{ $supplier->state_id }}"  data-payment-terms="{{ $supplier->payment_terms ?? '' }}" data-store-id="{{ $supplier->store_id ?? '' }}" data-igst="{{ $supplier->igst_percent ?? 0 }}" data-cgst="{{ $supplier->cgst_percent ?? 0 }}" data-sgst="{{ $supplier->sgst_percent ?? 0 }}" {{ old('supplier_id', $purchaseOrder->supplier_id ?? '') == $supplier->id ? 'selected' : '' }}>{{ $supplier->name }} ({{ $supplier->code }})
                                            </option>
                                        @endforeach
                                    </select>
                                    <label for="supplier_id">Supplier <span class="text-danger">*</span></label>
                                </div>
                                @error('supplier_id')
                                    <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-md-6 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control @error('reference_no') is-invalid @enderror" id="reference_no" name="reference_no" placeholder="Enter Reference No" value="{{ old('reference_no', $purchaseOrder->reference_no ?? '') }}">
                                    <label for="reference_no">Reference No <span class="text-danger">*</span></label>
                                </div>
                                @error('reference_no')
                                    <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-md-6 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control reference_date @error('reference_date') is-invalid @enderror" id="reference_date" name="reference_date" autocomplete="off" placeholder="Enter Reference Date" value="{{ old('reference_date', $purchaseOrder ? optional($purchaseOrder->reference_date)->format('d-m-Y') : '') }}" />
                                    <label for="reference_date">Reference / Order Date <span class="text-danger">*</span></label>
                                </div>
                                @error('reference_date')
                                    <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-md-6 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control due_date @error('due_date') is-invalid @enderror" id="due_date" name="due_date" autocomplete="off" placeholder="Enter Due Date" value="{{ old('due_date', $purchaseOrder ? $purchaseOrder->due_date->format('d-m-Y') : '') }}" />
                                    <label for="due_date">Due Date <span class="text-danger">*</span></label>
                                </div>
                                @error('due_date')
                                    <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-md-6 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <select id="store_type_id" class="select2 form-select @error('store_type_id') is-invalid @enderror" disabled data-placeholder="Select Store Type">
                                        <option value="">Select Store Type</option>
                                        @foreach($storeTypes as $storeType)
                                            <option value="{{ $storeType->id }}" {{ old('store_type_id', $purchaseOrder->store_type_id ?? '') == $storeType->id ? 'selected' : '' }}>{{ $storeType->store_type_name }}</option>
                                        @endforeach
                                    </select>
                                    <input type="hidden" name="store_type_id" id="store_type_id_hidden" value="{{ old('store_type_id', $purchaseOrder->store_type_id ?? '') }}">
                                    <label for="store_type_id">Store Type <span class="text-danger">*</span></label>
                                </div>
                                @error('store_type_id')
                                    <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-md-6 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <select id="order_type" name="order_type" class="select2 form-select @error('order_type') is-invalid @enderror" data-placeholder="Select Order Type">
                                        <option value="">Select Order Type</option>
                                        @foreach(['Core Order', 'Repeat Order', 'New Order', 'Sample Order', 'Urgent Order'] as $type)
                                            <option value="{{ $type }}" {{ old('order_type', $purchaseOrder->order_type ?? '') == $type ? 'selected' : '' }}>{{ $type }}</option>
                                        @endforeach
                                    </select>
                                    <label for="order_type">Order Type <span class="text-danger">*</span></label>
                                </div>
                                @error('order_type')
                                    <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                    </div>
                </div>
                <div class="card mb-4">
                    <div class="card-body">
                        <div class="card-header-box d-flex justify-content-between align-items-center">
                            <h4>Item Details</h4>
                            <small class="text-muted fw-medium">Note: <kbd>ALT</kbd> + <kbd>A</kbd> &rarr; Add New Row</small>
                        </div>
                        @error('items')
                            <div class="alert alert-danger mt-2">{{ $message }}</div>
                        @enderror
                        <div id="item-rows" class="table-responsive text-nowrap">
                            <input type="hidden" id="itemIndex" value="{{ $purchaseOrder?->items?->count() ?? 1 }}">
                            <table class="table align-middle">
                                <thead class="table-primary">
                                    <tr>
                                        <th style="min-width: 200px;">Store Category *</th>
                                        <th style="min-width: 200px;" class="th-brand">Brand *</th>
                                        <th style="min-width: 200px;">Raw Material *</th>
                                        <th style="min-width: 150px;" class="th-style">Style</th>
                                        <th style="min-width: 150px;" class="th-fabric-width">Fabric Width</th>
                                        <th style="min-width: 150px;" class="th-fabric-type">Fabric Type</th>
                                        <th style="min-width: 180px;">Supplier Design Name</th>
                                        <th style="min-width: 150px;" class="th-color">Color</th>
                                        <th style="min-width: 100px;">UOM *</th>
                                        <th style="min-width: 150px;">Qty *</th>
                                        <th style="min-width: 150px;">Rate</th>
                                        <th class="th-gst th-cgst d-none" style="min-width: 100px;">CGST %</th>
                                        <th class="th-gst th-cgst d-none" style="min-width: 100px;">CGST Amt</th>
                                        <th class="th-gst th-sgst d-none" style="min-width: 100px;">SGST %</th>
                                        <th class="th-gst th-sgst d-none" style="min-width: 100px;">SGST Amt</th>
                                        <th class="th-gst th-igst d-none" style="min-width: 100px;">IGST %</th>
                                        <th class="th-gst th-igst d-none" style="min-width: 100px;">IGST Amt</th>
                                        <th style="min-width: 120px;">Amount</th>
                                        <th style="min-width: 150px;">Remarks</th>
                                        <th style="min-width: 200px;">File</th>
                                        <th style="min-width: 50px;">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @if(old('items'))
                                        @foreach(old('items') as $index => $item)
                                            <tr class="item-row">
                                                <td>
                                                    <select class="select2 form-select po_store_category @error('items.' . $index . '.store_category_id') is-invalid @enderror" name="items[{{ $index }}][store_category_id]" data-placeholder="Select Store Category">
                                                        <option value="">Select Store Category</option>
                                                        @foreach($storeCategories as $category)
                                                            <option value="{{ $category->id }}" {{ $item['store_category_id'] == $category->id ? 'selected' : '' }}>{{ $category->category_name }}({{ $category->code }})
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                    @error('items.' . $index . '.store_category_id')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td class="td-brand">
                                                    @php
                                                        $rowCatId = $item['store_category_id'] ?? null;
                                                        $rowBrands = $rowCatId ? $brands->filter(fn($b) => $b->storeCategories->contains('id', $rowCatId)) : $brands;
                                                        if (isset($item['brand_id']) && $item['brand_id']) {
                                                            $selBrand = $brands->firstWhere('id', $item['brand_id']);
                                                            if ($selBrand && !$rowBrands->contains('id', $selBrand->id)) {
                                                                $rowBrands = $rowBrands->push($selBrand);
                                                            }
                                                        }
                                                    @endphp
                                                    <select class="select2 form-select brand @error('items.' . $index . '.brand_id') is-invalid @enderror" name="items[{{ $index }}][brand_id]" {{ $index > 0 ? 'disabled' : '' }} data-placeholder="Select Brand">
                                                        <option value="">Select Brand</option>
                                                        @foreach($rowBrands as $brand)
                                                            <option value="{{ $brand->id }}" {{ ($item['brand_id'] ?? '') == $brand->id ? 'selected' : '' }}>{{ $brand->brand_name }} ({{ $brand->code }})</option>
                                                        @endforeach
                                                    </select>
                                                    <input type="hidden" name="items[{{ $index }}][brand_id]" class="brand_hidden" value="{{ $item['brand_id'] ?? '' }}" {{ $index == 0 ? 'disabled' : '' }}>
                                                    @error('items.' . $index . '.brand_id')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td>
                                                    @php
                                                        $selectedCatId = $item['store_category_id'] ?? null;
                                                        $categoryMaterials = $selectedCatId ? \App\Models\RawMaterial::where('store_category_id', $selectedCatId)->where('status', 'Active')->get() : collect();
                                                        if (isset($item['raw_material_id']) && $item['raw_material_id']) {
                                                            $selectedMat = \App\Models\RawMaterial::find($item['raw_material_id']);
                                                            if ($selectedMat && !$categoryMaterials->contains('id', $selectedMat->id)) {
                                                                $categoryMaterials->push($selectedMat);
                                                            }
                                                        }
                                                    @endphp
                                                    <select class="select2 form-select material @error('items.' . $index . '.raw_material_id') is-invalid @enderror" name="items[{{ $index }}][raw_material_id]" data-placeholder="Select Raw Material">
                                                        <option value="">Select Raw Material</option>
                                                        @foreach($categoryMaterials as $mat)
                                                            <option value="{{ $mat->id }}" data-uom-id="{{ $mat->uom_id }}" {{ (isset($item['raw_material_id']) && $item['raw_material_id'] == $mat->id) ? 'selected' : '' }}>
                                                                {{ $mat->name }} ({{ $mat->code }})
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                    @error('items.' . $index . '.raw_material_id')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td class="td-style">
                                                    <select class="select2 form-select style @error('items.' . $index . '.style_id') is-invalid @enderror" name="items[{{ $index }}][style_id]" data-placeholder="Select Style">
                                                        <option value="">Select Style</option>
                                                        @foreach($styles as $style)
                                                            <option value="{{ $style->id }}" {{ ($item['style_id'] ?? '') == $style->id ? 'selected' : '' }}>{{ $style->style_name }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                    <span class="hyphen d-none">-</span>
                                                    @error('items.' . $index . '.style_id')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td class="td-fabric-width">
                                                    <select class="select2 form-select fabric_width @error('items.' . $index . '.fabric_width_id') is-invalid @enderror" name="items[{{ $index }}][fabric_width_id]" data-placeholder="Select Width">
                                                        <option value="">Select Width</option>
                                                        @foreach($fabricSizes as $fabricSize)
                                                            <option value="{{ $fabricSize->id }}" {{ (isset($item['fabric_width_id']) && $item['fabric_width_id'] !== '') ? ($item['fabric_width_id'] == $fabricSize->id ? 'selected' : '') : (trim((string)$fabricSize->width) === '58' ? 'selected' : '') }}>{{ $fabricSize->width }}</option>
                                                        @endforeach
                                                    </select>
                                                    <span class="hyphen d-none">-</span>
                                                    @error('items.' . $index . '.fabric_width_id')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td class="td-fabric-type">
                                                    <select class="select2 form-select fabric_type @error('items.' . $index . '.fabric_type_id') is-invalid @enderror" name="items[{{ $index }}][fabric_type_id]" data-placeholder="Select Fabric Type">
                                                        <option value="">Select Fabric Type</option>
                                                        @foreach($fabricTypes as $fabricType)
                                                            <option value="{{ $fabricType->id }}" {{ ($item['fabric_type_id'] ?? '') == $fabricType->id ? 'selected' : '' }}>{{ $fabricType->fabric_type }}</option>
                                                        @endforeach
                                                    </select>
                                                    <span class="hyphen d-none">-</span>
                                                    @error('items.' . $index . '.fabric_type_id')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td>
                                                    <input type="text" class="form-control supplier_design_name @error('items.' . $index . '.supplier_design_name') is-invalid @enderror" name="items[{{ $index }}][supplier_design_name]" value="{{ $item['supplier_design_name'] ?? '' }}" placeholder="Enter Supplier Design Name">
                                                    @error('items.' . $index . '.supplier_design_name')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td class="td-color">
                                                    <select class="select2 form-select color @error('items.' . $index . '.color_id') is-invalid @enderror" name="items[{{ $index }}][color_id]" data-placeholder="Select Color">
                                                        <option value="">Select Color</option>
                                                        @foreach($colors as $color)
                                                            <option value="{{ $color->id }}" {{ ($item['color_id'] ?? '') == $color->id ? 'selected' : '' }}>{{ $color->color_name }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                    @error('items.' . $index . '.color_id')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td>
                                                    <select class="select2 form-select uom @error('items.' . $index . '.uom_id') is-invalid @enderror" name="items[{{ $index }}][uom_id]" disabled data-placeholder="Select UOM">
                                                        <option value="">Select UOM</option>
                                                        @foreach($uoms as $uom)
                                                            <option value="{{ $uom->id }}" {{ ($item['uom_id'] ?? '') == $uom->id ? 'selected' : '' }}>{{ $uom->uom_code }}</option>
                                                        @endforeach
                                                    </select>
                                                    <input type="hidden" name="items[{{ $index }}][uom_id]"
                                                        value="{{ $item['uom_id'] ?? '' }}" class="uom_hidden">
                                                    @error('items.' . $index . '.uom_id')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td>
                                                    <input type="number" class="form-control quantity @error('items.' . $index . '.quantity') is-invalid @enderror" name="items[{{ $index }}][quantity]" step="0.01" value="{{ $item['quantity'] ?? '' }}" min="0">
                                                    @error('items.' . $index . '.quantity')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td>
                                                    <input type="number" class="form-control rate @error('items.' . $index . '.rate') is-invalid @enderror" name="items[{{ $index }}][rate]" step="any" min="0" value="{{ $item['rate'] ?? '' }}">
                                                    @error('items.' . $index . '.rate')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td class="td-gst td-cgst d-none">
                                                    <input type="number" class="form-control cgst_percent text-end @error('items.' . $index . '.cgst_percent') is-invalid @enderror" name="items[{{ $index }}][cgst_percent]" step="0.01" min="0" value="{{ $item['cgst_percent'] ?? 0 }}">
                                                    @error('items.' . $index . '.cgst_percent')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td class="td-gst td-cgst d-none">
                                                    <input type="number" class="form-control cgst_amount text-end" name="items[{{ $index }}][cgst_amount]" step="0.01" min="0" value="{{ $item['cgst_amount'] ?? 0 }}" readonly>
                                                </td>
                                                <td class="td-gst td-sgst d-none">
                                                    <input type="number" class="form-control sgst_percent text-end @error('items.' . $index . '.sgst_percent') is-invalid @enderror" name="items[{{ $index }}][sgst_percent]" step="0.01" min="0" value="{{ $item['sgst_percent'] ?? 0 }}">
                                                    @error('items.' . $index . '.sgst_percent')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td class="td-gst td-sgst d-none">
                                                    <input type="number" class="form-control sgst_amount text-end" name="items[{{ $index }}][sgst_amount]" step="0.01" min="0" value="{{ $item['sgst_amount'] ?? 0 }}" readonly>
                                                </td>
                                                <td class="td-gst td-igst d-none">
                                                    <input type="number" class="form-control igst_percent text-end @error('items.' . $index . '.igst_percent') is-invalid @enderror" name="items[{{ $index }}][igst_percent]" step="0.01" min="0" value="{{ $item['igst_percent'] ?? 0 }}">
                                                    @error('items.' . $index . '.igst_percent')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td class="td-gst td-igst d-none">
                                                    <input type="number" class="form-control igst_amount text-end" name="items[{{ $index }}][igst_amount]" step="0.01" min="0" value="{{ $item['igst_amount'] ?? 0 }}" readonly>
                                                </td>
                                                <td>
                                                    <input type="number" class="form-control amount" name="items[{{ $index }}][amount]" step="0.01" min="0" value="{{ ($item['quantity'] ?? 0) * ($item['rate'] ?? 0) }}">
                                                </td>
                                                <td>
                                                    <textarea class="form-control remarks @error('items.' . $index . '.remarks') is-invalid @enderror" name="items[{{ $index }}][remarks]" style="height: 58px;">{{ $item['remarks'] ?? '' }}</textarea>
                                                    @error('items.' . $index . '.remarks')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td>
                                                    <input type="file" class="form-control file-input @error('items.' . $index . '.attached_file') is-invalid @enderror" name="items[{{ $index }}][attached_file]" accept=".jpg,.jpeg,.png,.webp">
                                                    <input type="hidden" name="items[{{ $index }}][existing_file]" value="{{ $item['existing_file'] ?? '' }}">
                                                    <div class="mt-2 preview-container"></div>
                                                    @error('items.' . $index . '.attached_file')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td>
                                                    @if($loop->first)
                                                        <button type="button" class="btn btn-primary add_item"><i class="ri ri-add-line"></i></button>
                                                    @else
                                                        <button type="button" class="btn btn-danger delete_item"><i class="ri ri-delete-bin-line"></i></button>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    @elseif($purchaseOrder && $purchaseOrder->items->count() > 0)
                                        @foreach($purchaseOrder->items as $index => $item)
                                            <tr class="item-row">
                                                <td>
                                                    <select class="select2 form-select po_store_category @error('items.' . $index . '.store_category_id') is-invalid @enderror" name="items[{{ $index }}][store_category_id]" data-placeholder="Select Store Category">
                                                        <option value="">Select Store Category</option>
                                                        @foreach($storeCategories as $category)
                                                            <option value="{{ $category->id }}" {{ $item->store_category_id == $category->id ? 'selected' : '' }}>
                                                                {{ $category->category_name }}({{ $category->code }})
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                    @error('items.' . $index . '.store_category_id')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td class="td-brand">
                                                    @php
                                                        $rowCatId = $item->store_category_id ?? null;
                                                        $rowBrands = $rowCatId ? $brands->filter(fn($b) => $b->storeCategories->contains('id', $rowCatId)) : $brands;
                                                        if ($item->brand_id) {
                                                            $selBrand = $brands->firstWhere('id', $item->brand_id);
                                                            if ($selBrand && !$rowBrands->contains('id', $selBrand->id)) {
                                                                $rowBrands = $rowBrands->push($selBrand);
                                                            }
                                                        }
                                                    @endphp
                                                    <select class="select2 form-select brand @error('items.' . $index . '.brand_id') is-invalid @enderror" name="items[{{ $index }}][brand_id]" {{ $index > 0 ? 'disabled' : '' }} data-placeholder="Select Brand">
                                                        <option value="">Select Brand</option>
                                                        @foreach($rowBrands as $brand)
                                                            <option value="{{ $brand->id }}" {{ ($item->brand_id ?? '') == $brand->id ? 'selected' : '' }}>{{ $brand->brand_name }} ({{ $brand->code }})
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                    <input type="hidden" name="items[{{ $index }}][brand_id]" class="brand_hidden" value="{{ $item->brand_id ?? '' }}" {{ $index == 0 ? 'disabled' : '' }}>
                                                    @error('items.' . $index . '.brand_id')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td>
                                                    @php
                                                        $selectedCatId = $item->store_category_id ?? null;
                                                        $categoryMaterials = $selectedCatId ? \App\Models\RawMaterial::where('store_category_id', $selectedCatId)->where('status', 'Active')->get() : collect();
                                                        if ($item->rawMaterial && !$categoryMaterials->contains('id', $item->raw_material_id)) {
                                                            $categoryMaterials->push($item->rawMaterial);
                                                        }
                                                    @endphp
                                                    <select class="select2 form-select material @error('items.' . $index . '.raw_material_id') is-invalid @enderror" name="items[{{ $index }}][raw_material_id]" data-placeholder="Select Raw Material">
                                                        <option value="">Select Raw Material</option>
                                                        @foreach($categoryMaterials as $mat)
                                                            <option value="{{ $mat->id }}" data-uom-id="{{ $mat->uom_id }}" {{ $item->raw_material_id == $mat->id ? 'selected' : '' }}>
                                                                {{ $mat->name }} ({{ $mat->code }})
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                    @error('items.' . $index . '.raw_material_id')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td class="td-style">
                                                    <select class="select2 form-select style @error('items.' . $index . '.style_id') is-invalid @enderror" name="items[{{ $index }}][style_id]" data-placeholder="Select Style">
                                                        <option value="">Select Style</option>
                                                        @foreach($styles as $style)
                                                            <option value="{{ $style->id }}" {{ $item->style_id == $style->id ? 'selected' : '' }}>{{ $style->style_name }}</option>
                                                        @endforeach
                                                    </select>
                                                    <span class="hyphen d-none">-</span>
                                                    @error('items.' . $index . '.style_id')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td class="td-fabric-width">
                                                    <select class="select2 form-select fabric_width @error('items.' . $index . '.fabric_width_id') is-invalid @enderror" name="items[{{ $index }}][fabric_width_id]" data-placeholder="Select Width">
                                                        <option value="">Select Width</option>
                                                        @foreach($fabricSizes as $fabricSize)
                                                            <option value="{{ $fabricSize->id }}" {{ ($item->fabric_width_id ?? '') == $fabricSize->id ? 'selected' : '' }}>{{ $fabricSize->width }}</option>
                                                        @endforeach
                                                    </select>
                                                    <span class="hyphen d-none">-</span>
                                                    @error('items.' . $index . '.fabric_width_id')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td class="td-fabric-type">
                                                    <select class="select2 form-select fabric_type @error('items.' . $index . '.fabric_type_id') is-invalid @enderror" name="items[{{ $index }}][fabric_type_id]" data-placeholder="Select Fabric Type">
                                                        <option value="">Select Fabric Type</option>
                                                        @foreach($fabricTypes as $fabricType)
                                                            <option value="{{ $fabricType->id }}" {{ ($item->fabric_type_id ?? '') == $fabricType->id ? 'selected' : '' }}>{{ $fabricType->fabric_type }}</option>
                                                        @endforeach
                                                    </select>
                                                    <span class="hyphen d-none">-</span>
                                                    @error('items.' . $index . '.fabric_type_id')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td>
                                                    <input type="text" class="form-control supplier_design_name @error('items.' . $index . '.supplier_design_name') is-invalid @enderror" name="items[{{ $index }}][supplier_design_name]" value="{{ $item->supplier_design_name }}" placeholder="Enter Supplier Design Name">
                                                    @error('items.' . $index . '.supplier_design_name')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td class="td-color">
                                                    <select class="select2 form-select color @error('items.' . $index . '.color_id') is-invalid @enderror" name="items[{{ $index }}][color_id]" data-placeholder="Select Color">
                                                        <option value="">Select Color</option>
                                                        @foreach($colors as $color)
                                                            <option value="{{ $color->id }}" {{ $item->color_id == $color->id ? 'selected' : '' }}>{{ $color->color_name }}</option>
                                                        @endforeach
                                                    </select>
                                                    @error('items.' . $index . '.color_id')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td>
                                                    <select class="select2 form-select uom @error('items.' . $index . '.uom_id') is-invalid @enderror" disabled data-placeholder="Select UOM">
                                                        @foreach($uoms as $uom)
                                                            <option value="{{ $uom->id }}" {{ $item->uom_id == $uom->id ? 'selected' : '' }}>{{ $uom->uom_code }}</option>
                                                        @endforeach
                                                    </select>
                                                    <input type="hidden" name="items[{{ $index }}][uom_id]" value="{{ $item->uom_id }}" class="uom_hidden">
                                                    @error('items.' . $index . '.uom_id')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td>
                                                    <input type="number" class="form-control quantity @error('items.' . $index . '.quantity') is-invalid @enderror" name="items[{{ $index }}][quantity]" step="0.01" min="0" value="{{ $item->quantity }}">
                                                    @error('items.' . $index . '.quantity')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td>
                                                    <input type="number" class="form-control rate @error('items.' . $index . '.rate') is-invalid @enderror" name="items[{{ $index }}][rate]" step="any" min="0" value="{{ $item->rate }}">
                                                    @error('items.' . $index . '.rate')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td class="td-gst td-cgst d-none">
                                                    <input type="number" class="form-control cgst_percent text-end @error('items.' . $index . '.cgst_percent') is-invalid @enderror" name="items[{{ $index }}][cgst_percent]" step="0.01" min="0" value="{{ $item->cgst_percent }}">
                                                    @error('items.' . $index . '.cgst_percent')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td class="td-gst td-cgst d-none">
                                                    <input type="number" class="form-control cgst_amount text-end" name="items[{{ $index }}][cgst_amount]" step="0.01" min="0" value="{{ $item->cgst_amount }}" readonly>
                                                </td>
                                                <td class="td-gst td-sgst d-none">
                                                    <input type="number" class="form-control sgst_percent text-end @error('items.' . $index . '.sgst_percent') is-invalid @enderror" name="items[{{ $index }}][sgst_percent]" step="0.01" min="0" value="{{ $item->sgst_percent }}">
                                                    @error('items.' . $index . '.sgst_percent')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td class="td-gst td-sgst d-none">
                                                    <input type="number" class="form-control sgst_amount text-end" name="items[{{ $index }}][sgst_amount]" step="0.01" min="0" value="{{ $item->sgst_amount }}" readonly>
                                                </td>
                                                <td class="td-gst td-igst d-none">
                                                    <input type="number" class="form-control igst_percent text-end @error('items.' . $index . '.igst_percent') is-invalid @enderror" name="items[{{ $index }}][igst_percent]" step="0.01" min="0" value="{{ $item->igst_percent }}">
                                                    @error('items.' . $index . '.igst_percent')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td class="td-gst td-igst d-none">
                                                    <input type="number" class="form-control igst_amount text-end" name="items[{{ $index }}][igst_amount]" step="0.01" min="0" value="{{ $item->igst_amount }}" readonly>
                                                </td>
                                                <td>
                                                    <input type="number" class="form-control amount" name="items[{{ $index }}][amount]" step="0.01" min="0" value="{{ $item->amount }}">
                                                </td>
                                                <td>
                                                    <textarea class="form-control remarks @error('items.' . $index . '.remarks') is-invalid @enderror" name="items[{{ $index }}][remarks]">{{ $item->remarks }}</textarea>
                                                    @error('items.' . $index . '.remarks')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td>
                                                    <input type="file" class="form-control file-input @error('items.' . $index . '.attached_file') is-invalid @enderror" name="items[{{ $index }}][attached_file]" accept=".jpg,.jpeg,.png,.webp">
                                                    <input type="hidden" name="items[{{ $index }}][existing_file]" value="{{ $item->attached_file }}">
                                                    <div class="mt-2 preview-container">
                                                        @if($item->attached_file)
                                                            @php
                                                                $extension = pathinfo($item->attached_file, PATHINFO_EXTENSION);
                                                                $isImage = in_array(strtolower($extension), ['jpg', 'jpeg', 'png', 'webp', 'gif']);
                                                                $fileUrl = url('uploads/purchase_orders/' . $item->attached_file);
                                                            @endphp
                                                            <div class="attachment-thumb bg-white position-relative"
                                                                title="{{ $item->attached_file }}">
                                                                @if($isImage)
                                                                    <img src="{{ $fileUrl }}" class="preview-thumb view-image"  data-image="{{ $fileUrl }}" style="width:50px;height:50px;object-fit:cover;border-radius:8px;cursor:pointer;border:1px solid #ddd;" alt="Attachment">
                                                                @else
                                                                    <a href="{{ $fileUrl }}" target="_blank" class="d-flex flex-column align-items-center justify-content-center bg-light rounded text-decoration-none shadow-none text-primary p-2 border" style="width: 50px; height: 50px;"><i class="ri ri-file-text-line fs-2"></i><span class="badge bg-primary text-white mt-1" style="font-size: 10px;">{{ strtoupper($extension) }}</span>
                                                                    </a>
                                                                @endif
                                                            </div>
                                                        @endif
                                                    </div>
                                                    @error('items.' . $index . '.attached_file')
                                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td>
                                                    @if($loop->first)
                                                        <button type="button" class="btn btn-primary add_item"><i class="ri ri-add-line"></i></button>
                                                    @else
                                                        <button type="button" class="btn btn-danger delete_item"><i class="ri ri-delete-bin-line"></i></button>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    @else
                                        <tr class="item-row">
                                            <td>
                                                <select class="select2 form-select po_store_category" name="items[0][store_category_id]" data-placeholder="Select Store Category">
                                                    <option value="">Select Store Category</option>
                                                    @foreach($storeCategories as $category)
                                                        <option value="{{ $category->id }}">{{ $category->category_name }}({{ $category->code }})
                                                        </option>
                                                    @endforeach
                                                </select>
                                            </td>
                                            <td class="td-brand">
                                                @php
                                                    $defaultCatId = old('store_type_id', $purchaseOrder->store_type_id ?? '');
                                                    $defaultBrands = $defaultCatId ? $brands->filter(fn($b) => $b->storeCategories->contains('id', $defaultCatId)) : $brands;
                                                @endphp
                                                <select class="select2 form-select brand" name="items[0][brand_id]" data-placeholder="Select Brand">
                                                    <option value="">Select Brand</option>
                                                    @foreach($defaultBrands as $brand)
                                                        <option value="{{ $brand->id }}">{{ $brand->brand_name }} ({{ $brand->code }})</option>
                                                    @endforeach
                                                </select>
                                                <input type="hidden" name="items[0][brand_id]" class="brand_hidden" value="" disabled>
                                            </td>
                                            <td>
                                                <select class="select2 form-select material" name="items[0][raw_material_id]" data-placeholder="Select Raw Material">
                                                    <option value="">Select Raw Material</option>
                                                </select>
                                            </td>
                                            <td class="td-style">
                                                <select class="select2 form-select style" name="items[0][style_id]" data-placeholder="Select Style">
                                                    <option value="">Select Style</option>
                                                    @foreach($styles as $style)
                                                        <option value="{{ $style->id }}">{{ $style->style_name }}</option>
                                                    @endforeach
                                                </select>
                                                <span class="hyphen d-none">-</span>
                                            </td>
                                            <td class="td-fabric-width">
                                                <select class="select2 form-select fabric_width" name="items[0][fabric_width_id]" data-placeholder="Select Width">
                                                    <option value="">Select Width</option>
                                                    @foreach($fabricSizes as $fabricSize)
                                                        <option value="{{ $fabricSize->id }}" {{ trim((string)$fabricSize->width) === '58' || trim((string)$fabricSize->id) === '58' ? 'selected' : '' }}>{{ $fabricSize->width }}</option>
                                                    @endforeach
                                                </select>
                                                <span class="hyphen d-none">-</span>
                                            </td>
                                            <td class="td-fabric-type">
                                                <select class="select2 form-select fabric_type" name="items[0][fabric_type_id]" data-placeholder="Select Fabric Type">
                                                    <option value="">Select Fabric Type</option>
                                                    @foreach($fabricTypes as $fabricType)
                                                        <option value="{{ $fabricType->id }}">{{ $fabricType->fabric_type }}</option>
                                                    @endforeach
                                                </select>
                                                <span class="hyphen d-none">-</span>
                                            </td>
                                            <td>
                                                <input type="text" class="form-control supplier_design_name" name="items[0][supplier_design_name]" placeholder="Enter Supplier Design Name">
                                            </td>
                                            <td class="td-color">
                                                <select class="select2 form-select color" name="items[0][color_id]" data-placeholder="Select Color">
                                                    <option value="">Select Color</option>
                                                    @foreach($colors as $color)
                                                        <option value="{{ $color->id }}">{{ $color->color_name }}</option>
                                                    @endforeach
                                                </select>
                                            </td>
                                            <td>
                                                <select class="select2 form-select uom" name="items[0][uom_id]" disabled data-placeholder="Select UOM">
                                                    <option value="">Select UOM</option>
                                                    @foreach($uoms as $uom)
                                                        <option value="{{ $uom->id }}">{{ $uom->uom_code }}</option>
                                                    @endforeach
                                                </select>
                                                <input type="hidden" name="items[0][uom_id]" value="" class="uom_hidden">
                                            </td>
                                            <td>
                                                <input type="number" class="form-control quantity" name="items[0][quantity]" step="0.01" placeholder="Enter Quantity" min="0">
                                            </td>
                                            <td>
                                                <input type="number" class="form-control rate" name="items[0][rate]" step="any" min="0" placeholder="Enter Rate">
                                            </td>
                                            <td class="td-gst td-cgst d-none">
                                                <input type="number" class="form-control cgst_percent text-end @error('items.0.cgst_percent') is-invalid @enderror" name="items[0][cgst_percent]" step="0.01" min="0" value="">
                                                @error('items.0.cgst_percent')
                                                    <div class="text-danger small mt-1">{{ $message }}</div>
                                                @enderror
                                            </td>
                                            <td class="td-gst td-cgst d-none">
                                                <input type="number" class="form-control cgst_amount text-end" name="items[0][cgst_amount]" step="0.01" min="0" value="" readonly>
                                            </td>
                                            <td class="td-gst td-sgst d-none">
                                                <input type="number" class="form-control sgst_percent text-end @error('items.0.sgst_percent') is-invalid @enderror" name="items[0][sgst_percent]" step="0.01" min="0" value="">
                                                @error('items.0.sgst_percent')
                                                    <div class="text-danger small mt-1">{{ $message }}</div>
                                                @enderror
                                            </td>
                                            <td class="td-gst td-sgst d-none">
                                                <input type="number" class="form-control sgst_amount text-end" name="items[0][sgst_amount]" step="0.01" min="0" value="" readonly>
                                            </td>
                                            <td class="td-gst td-igst d-none">
                                                <input type="number" class="form-control igst_percent text-end @error('items.0.igst_percent') is-invalid @enderror" name="items[0][igst_percent]" step="0.01" min="0" value="">
                                                @error('items.0.igst_percent')
                                                    <div class="text-danger small mt-1">{{ $message }}</div>
                                                @enderror
                                            </td>
                                            <td class="td-gst td-igst d-none">
                                                <input type="number" class="form-control igst_amount text-end" name="items[0][igst_amount]" step="0.01" min="0" value="" readonly>
                                            </td>
                                            <td>
                                                <input type="number" class="form-control amount" name="items[0][amount]" step="0.01" min="0" placeholder="Amount">
                                            </td>
                                            <td>
                                                <textarea class="form-control remarks" name="items[0][remarks]" style="height: 58px;" placeholder="Enter Remarks"></textarea>
                                            </td>
                                            <td>
                                                <input type="file" class="form-control file-input" name="items[0][attached_file]" accept=".jpg,.jpeg,.png,.webp">
                                                <input type="hidden" name="items[0][existing_file]" value="">
                                                <div class="mt-2 preview-container"></div>
                                            </td>
                                            <td>
                                                <button type="button" class="btn btn-primary add_item">
                                                    <i class="ri ri-add-line"></i>
                                                </button>
                                            </td>
                                        </tr>
                                    @endif
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="row g-4">
                    <div class="col-lg-6">
                        <div class="card">
                            <div class="card-body">
                                <div class="card-header-box">
                                    <h4>Additional Information</h4>
                                </div>
                                <div class="row g-4">
                                    <div class="col-12">
                                        @php
                                            $currentStatus = old('status', $purchaseOrder->status ?? 'Draft');
                                            $disabledStatuses = match ($currentStatus) {
                                            'Approved' => ['Draft'],
                                            'Dispatched' => ['Draft', 'Approved'],
                                            'Received' => ['Draft', 'Approved', 'Dispatched'],
                                            default => [],
                                            };
                                        @endphp
                                        <div class="form-floating form-floating-outline">
                                            <select id="status" name="status"
                                                class="select2 form-select @error('status') is-invalid @enderror"
                                                data-placeholder="Select Status">
                                                <option value="">Select Status</option>
                                                @foreach(['Draft', 'Approved', 'Dispatched', 'Received'] as $status)
                                                    <option value="{{ $status }}" {{ $currentStatus === $status ? 'selected' : '' }} {{ in_array($status, $disabledStatuses) ? 'disabled' : '' }}>{{ $status }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            <label for="status">Status <span class="text-danger">*</span></label>
                                        </div>
                                        @error('status')
                                            <div class="text-danger mt-1">{{ $message }}</div>
                                        @enderror
                                    </div>
                                    <div class="col-12">
                                        <div class="form-floating form-floating-outline">
                                            <textarea class="form-control @error('payment_terms') is-invalid @enderror" id="payment_terms" name="payment_terms" placeholder="Enter Payment Terms">{{ old('payment_terms', $purchaseOrder->payment_terms ?? '') }}</textarea>
                                            <label for="payment_terms">Payment Terms</label>
                                        </div>
                                        @error('payment_terms')
                                            <div class="text-danger mt-1">{{ $message }}</div>
                                        @enderror
                                    </div>
                                    <div class="col-12">
                                        <div class="form-floating form-floating-outline">
                                            <textarea name="remarks" id="remarks" class="form-control @error('remarks') is-invalid @enderror" placeholder="Enter Remarks">{{ old('remarks', $purchaseOrder->remarks ?? '') }}</textarea>
                                            <label for="remarks">Remarks</label>
                                            @error('remarks')
                                                <div class="text-danger mt-1">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                    <div class="col-12">
                                        <div class="form-floating form-floating-outline text-black">
                                            <input type="file" class="form-control @error('additional_attachments.*') is-invalid @enderror" id="additional_attachments" name="additional_attachments[]" multiple accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.webp">
                                            <label for="additional_attachments">Additional Attachments (Max 5)</label>
                                            @error('additional_attachments')
                                                <div class="text-danger mt-1 small">{{ $message }}</div>
                                            @enderror
                                            @error('additional_attachments.*')
                                                <div class="text-danger mt-1 small">{{ $message }}</div>
                                            @enderror
                                            <div id="attachment-list" class="mt-3 d-flex flex-wrap gap-3">
                                                @if($purchaseOrder && $purchaseOrder->additional_attachments)
                                                    @php
                                                        $attachments = is_array($purchaseOrder->additional_attachments) ? $purchaseOrder->additional_attachments : [$purchaseOrder->additional_attachments];
                                                    @endphp
                                                    @foreach($attachments as $attachment)
                                                        @php
                                                            $extension = strtolower(pathinfo($attachment, PATHINFO_EXTENSION));
                                                            $isImage = in_array($extension, ['jpg', 'jpeg', 'png', 'webp']);
                                                            $fileUrl = url('uploads/purchase_orders/' . $attachment);
                                                        @endphp
                                                        <div class="attachment-item position-relative border rounded p-1 bg-white shadow-sm" style="width: 100px; height: 100px;" title="{{ $attachment }}">
                                                            @if($isImage)
                                                                <img src="{{ $fileUrl }}" class="w-100 h-100 object-fit-cover rounded cursor-pointer view-image" data-image="{{ $fileUrl }}" alt="Attachment">
                                                            @else
                                                                <a href="{{ $fileUrl }}" target="_blank" class="w-100 h-100 d-flex flex-column align-items-center justify-content-center bg-light rounded text-decoration-none shadow-none text-primary"> <i class="ri ri-file-text-line fs-2"></i><span class="badge bg-primary text-white mt-1" style="font-size: 10px;">{{ strtoupper($extension) }}</span>
                                                                </a>
                                                            @endif
                                                            <button type="button" class="btn btn-danger btn-xs position-absolute top-0 end-0 m-1 rounded-circle p-0 d-flex align-items-center justify-content-center remove-existing-attachment" style="width: 20px; height: 20px; border: 2px solid white; line-height: 1;"><i class="ri ri-close-line fs-6"></i>
                                                            </button>
                                                            <input type="hidden" name="existing_additional_attachments[]" value="{{ $attachment }}">
                                                        </div>
                                                    @endforeach
                                                @endif
                                            </div>
                                            <small class="text-muted d-block mt-2">Max file size: 2MB per file.
                                                Supported: JPG, PNG, WEBP, PDF, DOC, DOCX</small>
                                        </div>
                                    </div>
                                    <div class="col-12">
                                        <div class="border-top pt-4 mt-2">
                                            <h6 class="fw-bold mb-2">Show in Purchase Order PDF</h6>
                                            @php
                                                $poFieldOptions = [
                                                    'store_category' => 'Show Store Category',
                                                    'brand' => 'Show Brand',
                                                    'raw_material' => 'Show Raw Material',
                                                    'style' => 'Show Style',
                                                    'fabric_width' => 'Show Fabric Width',
                                                    'fabric_type' => 'Show Fabric Type',
                                                    'supplier_design' => 'Show Supplier Design',
                                                    'color' => 'Show Color',
                                                    'uom' => 'Show UOM',
                                                    'quantity' => 'Show Quantity',
                                                    'rate' => 'Show Rate',
                                                    'tax' => 'Show Tax (GST/IGST)',
                                                    'amount' => 'Show Amount',
                                                    'image' => 'Show Image',
                                                    'discount' => 'Show Discount',
                                                    'subtotal' => 'Show Sub Total',
                                                    'grandtotal' => 'Show Grand Total',
                                                ];
                                                $defaultShowFields = array_keys($poFieldOptions);
                                                $selectedShowFields = old(
                                                    'show_fields',
                                                    (isset($purchaseOrder) && is_array($purchaseOrder->show_fields))
                                                        ? $purchaseOrder->show_fields
                                                        : $defaultShowFields
                                                );
                                            @endphp
                                            <div class="row g-2">
                                                @foreach($poFieldOptions as $fieldKey => $fieldLabel)
                                                    <div class="col-md-6 col-lg-4 show-field-wrap show-field-{{ $fieldKey }}">
                                                        <div class="form-check">
                                                            <input class="form-check-input" type="checkbox" id="show_{{ $fieldKey }}" name="show_fields[]" value="{{ $fieldKey }}" {{ in_array($fieldKey, $selectedShowFields) ? 'checked' : '' }}>
                                                            <label class="form-check-label" for="show_{{ $fieldKey }}">{{ $fieldLabel }}</label>
                                                        </div>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="card">
                            <div class="card-body">
                                <div class="card-header-box">
                                    <h4>Tax Summary</h4>
                                </div>
                                <div class="row g-4">
                                    <div class="col-12">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <label for="total_qty" class="fw-medium">Total Qty:</label>
                                            <input type="text" class="form-control-plaintext text-end w-50 fw-bold" id="total_qty" name="total_qty" value="{{ old('total_qty', $purchaseOrder->total_qty ?? '') }}" readonly>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center">
                                            <label for="sub_total" class="fw-medium">Sub Total:</label>
                                            <input type="text" class="form-control-plaintext text-end w-50 fw-bold" id="sub_total" name="sub_total" value="{{ old('sub_total', $purchaseOrder->sub_total ?? '') }}" readonly>
                                        </div>
                                        <div class="mb-2">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <label class="fw-medium">Discount:</label>
                                                <div class="input-group input-group-sm" style="width:120px;">
                                                    <input type="number" class="form-control form-control-sm text-end @error('discount_percent') is-invalid @enderror" id="discount_percent" name="discount_percent" step="0.01" value="{{ old('discount_percent', $purchaseOrder->discount_percent ?? 0) }}" min="0">
                                                    <span class="input-group-text px-1">%</span>
                                                </div>
                                            </div>
                                            @error('discount_percent')
                                                <div class="text-danger text-end mt-1 small">
                                                    {{ $message }}
                                                </div>
                                            @enderror
                                            <div class="text-end mt-1">
                                                <input type="text" class="form-control-plaintext form-control-sm text-end py-0" id="discount_amount" name="discount_amount" value="{{ old('discount_amount', $purchaseOrder->discount_amount ?? '') }}" readonly>
                                            </div>
                                        </div>
                                        <div class="mb-2 d-none" id="commission_row">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <label class="fw-medium">Commission Amount:</label>
                                                <div class="text-end">
                                                    <span id="commission_amount_display" class="fw-bold">0.00</span>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center border-top pt-2">
                                            <label for="taxable_amount" class="fw-medium">Net Amount (Before Tax):</label>
                                            <input type="text" id="taxable_amount" name="taxable_amount" class="form-control-plaintext text-end w-50 fw-bold" value="{{ old('taxable_amount', $purchaseOrder->taxable_amount ?? '') }}" readonly>
                                        </div>
                                        <div id="negative_net_warning" class="alert alert-warning text-dark py-1 px-2 mb-1 d-none" style="font-size: 12px;">
                                            <i class="ri ri-error-warning-line me-1"></i>
                                            <span id="negative_net_warning_text"></span>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center">
                                            <label class="fw-medium">Other State:</label>
                                            <div>
                                                <div class="form-check form-check-inline">
                                                    <input class="form-check-input @error('other_state') is-invalid @enderror" type="radio" name="other_state" id="other_state_yes" value="yes" {{ old('other_state', $purchaseOrder && $purchaseOrder->other_state ? 'yes' : 'no') == 'yes' ? 'checked' : '' }} onclick="return false;">
                                                    <label class="form-check-label" for="other_state_yes">Yes</label>
                                                </div>
                                                <div class="form-check form-check-inline">
                                                    <input class="form-check-input @error('other_state') is-invalid @enderror" type="radio" name="other_state" id="other_state_no" value="no" {{ old('other_state', $purchaseOrder && $purchaseOrder->other_state ? 'yes' : 'no') == 'no' ? 'checked' : '' }} onclick="return false;">
                                                    <label class="form-check-label" for="other_state_no">No</label>
                                                </div>
                                            </div>
                                        </div>
                                        <input type="hidden" name="round_off_type" id="round_off_type" value="{{ old('round_off_type', $purchaseOrder->round_off_type ?? 'Add') }}">
                                        <div class="igst-field tax-percent-input {{ old('other_state', $purchaseOrder && $purchaseOrder->other_state ? 'yes' : 'no') == 'yes' ? '' : 'd-none' }}">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <label for="igst_percent" class="fw-medium">IGST :</label>
                                                <div class="input-group input-group-sm" style="width:120px;">
                                                    <input type="number" class="form-control form-control-sm text-end @error('igst_percent') is-invalid @enderror" id="igst_percent" name="igst_percent" step="0.01" value="{{ old('igst_percent', $purchaseOrder->igst_percent ?? (!empty($web_settings->igst) ? $web_settings->igst : '')) }}" min="0">
                                                    <span class="input-group-text px-1">%</span>
                                                </div>
                                            </div>
                                            @error('igst_percent')
                                                <div class="text-danger text-end mt-1 small">
                                                    {{ $message }}
                                                </div>
                                            @enderror
                                        </div>
                                        <div class="igst-field {{ old('other_state', $purchaseOrder && $purchaseOrder->other_state ? 'yes' : 'no') == 'yes' ? '' : 'd-none' }} mt-1">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <label class="fw-medium">IGST Amount:</label>
                                                <input type="text" class="form-control-plaintext text-end w-50" id="summary_igst_amount" readonly>
                                            </div>
                                        </div>
                                        <div class="cgst-field tax-percent-input {{ old('other_state', $purchaseOrder && $purchaseOrder->other_state ? 'yes' : 'no') == 'no' ? '' : 'd-none' }}">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <label for="cgst_percent" class="fw-medium">CGST :</label>
                                                <div class="input-group input-group-sm" style="width:120px;">
                                                    <input type="number" class="form-control form-control-sm text-end @error('cgst_percent') is-invalid @enderror" id="cgst_percent" name="cgst_percent" step="0.01" value="{{ old('cgst_percent', $purchaseOrder->cgst_percent ?? (!empty($web_settings->cgst) ? $web_settings->cgst : '')) }}" min="0">
                                                    <span class="input-group-text px-1">%</span>
                                                </div>
                                            </div>
                                            @error('cgst_percent')
                                                <div class="text-danger text-end mt-1 small">
                                                    {{ $message }}
                                                </div>
                                            @enderror
                                        </div>
                                        <div class="cgst-field {{ old('other_state', $purchaseOrder && $purchaseOrder->other_state ? 'yes' : 'no') == 'no' ? '' : 'd-none' }} mt-1">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <label class="fw-medium">CGST Amount:</label>
                                                <input type="text" class="form-control-plaintext text-end w-50" id="summary_cgst_amount" readonly>
                                            </div>
                                        </div>
                                        <div class="sgst-field tax-percent-input {{ old('other_state', $purchaseOrder && $purchaseOrder->other_state ? 'yes' : 'no') == 'no' ? '' : 'd-none' }} mt-2">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <label for="sgst_percent" class="fw-medium">SGST :</label>
                                                <div class="input-group input-group-sm" style="width:120px;">
                                                    <input type="number" class="form-control form-control-sm text-end @error('sgst_percent') is-invalid @enderror" id="sgst_percent" name="sgst_percent" step="0.01" value="{{ old('sgst_percent', $purchaseOrder->sgst_percent ?? (!empty($web_settings->sgst) ? $web_settings->sgst : '')) }}" min="0">
                                                    <span class="input-group-text px-1">%</span>
                                                </div>
                                            </div>
                                            @error('sgst_percent')
                                                <div class="text-danger text-end mt-1 small">
                                                    {{ $message }}
                                                </div>
                                            @enderror
                                        </div>
                                        <div class="sgst-field {{ old('other_state', $purchaseOrder && $purchaseOrder->other_state ? 'yes' : 'no') == 'no' ? '' : 'd-none' }} mt-1">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <label class="fw-medium">SGST Amount:</label>
                                                <input type="text" class="form-control-plaintext text-end w-50" id="summary_sgst_amount" readonly>
                                            </div>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center">
                                            <label for="tax_amount" class="fw-medium">Tax Amount:</label>
                                            <input type="text" class="form-control-plaintext text-end w-50" id="tax_amount" name="tax_amount" value="{{ old('tax_amount', $purchaseOrder->tax_amount ?? '') }}" readonly>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center">
                                            <label class="fw-medium">Round Off:</label>
                                            <div class="d-flex align-items-center">
                                                <div class="form-check form-check-inline me-2">
                                                    <input class="form-check-input" type="radio" name="round_off_type" id="round_off_add" value="Add" {{ old('round_off_type', $purchaseOrder->round_off_type ?? 'Add') == 'Add' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="round_off_add">Add</label>
                                                </div>
                                                <div class="form-check form-check-inline me-2">
                                                    <input class="form-check-input" type="radio" name="round_off_type" id="round_off_less" value="Less" {{ old('round_off_type', $purchaseOrder->round_off_type ?? 'Add') == 'Less' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="round_off_less">Less</label>
                                                </div>
                                                <input type="number" class="form-control form-control-sm text-end @error('round_off') is-invalid @enderror" style="width: 100px;" id="round_off" name="round_off" step="0.01" min="0" max="99.99" value="{{ old('round_off', $purchaseOrder->round_off ?? '') }}" autocomplete="off">
                                            </div>
                                        </div>
                                        @error('round_off')
                                            <div class="text-danger text-end mt-1 small">{{ $message }}</div>
                                        @enderror
                                        <div class="d-flex justify-content-between align-items-center border-top pt-2 mt-2">
                                            <label for="total_amount" class="fw-bold fs-5">Total Amount:</label>
                                            <input type="text" class="form-control-plaintext text-end w-50 fw-bold fs-5 text-primary" id="total_amount" name="total_amount" value="{{ old('total_amount', $purchaseOrder->total_amount ?? '') }}" readonly>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-lg-12 text-end mt-4">
                                    <button type="submit" class="btn btn-primary">Submit</button>
                                    <a href="{{ url('purchase_orders') }}" class="btn btn-secondary">Cancel</a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
<style>
   .cgst_amount[readonly],
.sgst_amount[readonly],
.igst_amount[readonly] {
    background-color: #efefef !important;
    opacity: 1;
    cursor: not-allowed;
}
.select2-container--default.select2-container--disabled .select2-selection--single,
.select2-container--default.select2-container--disabled .select2-selection--multiple {
    background-color: transparent !important;
}
.select2-container--disabled .select2-selection {
    background-color: #efefef !important;
    cursor: not-allowed !important;
}
</style>
@endsection

@section('scripts')
    <script>
        $(document).ready(function () {
            let itemIndex = Number($('#itemIndex').val());
            $(document).on('click', '.add_item', function () {
                let selected = $('#supplier_id').find('option:selected');
                let supplierCgst = parseFloat(selected.data('cgst')) || parseFloat("{{ $web_settings->cgst ?? 0 }}") || 0;
                let supplierSgst = parseFloat(selected.data('sgst')) || parseFloat("{{ $web_settings->sgst ?? 0 }}") || 0;
                let supplierIgst = parseFloat(selected.data('igst')) || parseFloat("{{ $web_settings->igst ?? 0 }}") || 0;
                let rowHtml = `
                <tr class="item-row">
                    <td>
                        <select class="select2 form-select po_store_category" name="items[${itemIndex}][store_category_id]" data-placeholder="Select Store Category">
                            <option value="">Select Store Category</option>
                            @foreach($storeCategories as $category)
                                <option value="{{ $category->id }}">{{ $category->category_name }}({{ $category->code }})</option>
                            @endforeach
                        </select>
                    </td>
                    <td class="td-brand">
                        <select class="select2 form-select brand" name="items[${itemIndex}][brand_id]" disabled data-placeholder="Select Brand">
                            <option value="">Select Brand</option>
                            @foreach($brands as $brand)
                                <option value="{{ $brand->id }}">{{ $brand->brand_name }} ({{ $brand->code }})</option>
                            @endforeach
                        </select>
                        <input type="hidden" name="items[${itemIndex}][brand_id]" class="brand_hidden" value="">
                    </td>
                    <td>
                        <select class="select2 form-select material" name="items[${itemIndex}][raw_material_id]" data-placeholder="Select Raw Material">
                            <option value="">Select Raw Material</option>
                        </select>
                    </td>
                    <td class="td-style">
                        <select class="select2 form-select style" name="items[${itemIndex}][style_id]" data-placeholder="Select Style">
                            <option value="">Select Style</option>
                            @foreach($styles as $style)
                                <option value="{{ $style->id }}">{{ $style->style_name }}</option>
                            @endforeach
                        </select>
                        <span class="hyphen d-none">-</span>
                    </td>
                    <td class="td-fabric-width">
                        <select class="select2 form-select fabric_width" name="items[${itemIndex}][fabric_width_id]" data-placeholder="Select Width">
                            <option value="">Select Width</option>
                            @foreach($fabricSizes as $fabricSize)
                                <option value="{{ $fabricSize->id }}" {{ trim((string)$fabricSize->width) === '58' || trim((string)$fabricSize->id) === '58' ? 'selected' : '' }}>{{ $fabricSize->width }}</option>
                            @endforeach
                        </select>
                        <span class="hyphen d-none">-</span>
                    </td>
                    <td class="td-fabric-type">
                        <select class="select2 form-select fabric_type" name="items[${itemIndex}][fabric_type_id]" data-placeholder="Select Fabric Type">
                            <option value="">Select Fabric Type</option>
                            @foreach($fabricTypes as $fabricType)
                                <option value="{{ $fabricType->id }}">{{ $fabricType->fabric_type }}</option>
                            @endforeach
                        </select>
                        <span class="hyphen d-none">-</span>
                    </td>
                    <td>
                        <input type="text" class="form-control supplier_design_name" name="items[${itemIndex}][supplier_design_name]" placeholder="Enter Supplier Design Name">
                    </td>
                    <td class="td-color">
                        <select class="select2 form-select color" name="items[${itemIndex}][color_id]" data-placeholder="Select Color">
                            <option value="">Select Color</option>
                            @foreach($colors as $color)
                                <option value="{{ $color->id }}">{{ $color->color_name }}</option>
                            @endforeach
                        </select>
                    </td>
                    <td>
                        <select class="select2 form-select uom" name="items[${itemIndex}][uom_id]" disabled data-placeholder="Select UOM">
                            <option value="">Select UOM</option>
                            @foreach($uoms as $uom)
                                <option value="{{ $uom->id }}">{{ $uom->uom_code }}</option>
                            @endforeach
                        </select>
                        <input type="hidden" name="items[${itemIndex}][uom_id]" value="" class="uom_hidden">
                    </td>
                    <td>
                        <input type="number" class="form-control quantity" name="items[${itemIndex}][quantity]" step="0.01" placeholder="Enter Quantity" min="0">
                    </td>
                    <td>
                        <input type="number" class="form-control rate" name="items[${itemIndex}][rate]" step="any" min="0" placeholder="Enter Rate">
                    </td>
                    <td class="td-gst td-cgst d-none">
                        <input type="number" class="form-control cgst_percent text-end" name="items[${itemIndex}][cgst_percent]" step="0.01" min="0" value="${supplierCgst}">
                    </td>
                    <td class="td-gst td-cgst d-none">
                        <input type="number" class="form-control cgst_amount text-end" name="items[${itemIndex}][cgst_amount]" step="0.01" min="0" value="" readonly>
                    </td>
                    <td class="td-gst td-sgst d-none">
                        <input type="number" class="form-control sgst_percent text-end" name="items[${itemIndex}][sgst_percent]" step="0.01" min="0" value="${supplierSgst}">
                    </td>
                    <td class="td-gst td-sgst d-none">
                        <input type="number" class="form-control sgst_amount text-end" name="items[${itemIndex}][sgst_amount]" step="0.01" min="0" value="" readonly>
                    </td>
                    <td class="td-gst td-igst d-none">
                        <input type="number" class="form-control igst_percent text-end" name="items[${itemIndex}][igst_percent]" step="0.01" min="0" value="${supplierIgst}">
                    </td>
                    <td class="td-gst td-igst d-none">
                        <input type="number" class="form-control igst_amount text-end" name="items[${itemIndex}][igst_amount]" step="0.01" min="0" value="" readonly>
                    </td>
                    <td>
                        <input type="number" class="form-control amount" name="items[${itemIndex}][amount]" step="0.01" min="0" placeholder="Amount">
                    </td>
                    <td>
                        <textarea class="form-control remarks" name="items[${itemIndex}][remarks]" style="height: 58px;" placeholder="Enter Remarks"></textarea>
                    </td>
                    <td>
                        <input type="file" class="form-control file-input" name="items[${itemIndex}][attached_file]" accept=".jpg,.jpeg,.png,.webp">
                        <input type="hidden" name="items[${itemIndex}][existing_file]" value="">
                        <div class="mt-2 preview-container"></div>
                    </td>
                    <td>
                        <button type="button" class="btn btn-danger delete_item">
                            <i class="ri ri-delete-bin-line"></i>
                        </button>
                    </td>
                </tr>`;
                
                let firstRowBrandVal = $('#item-rows tbody tr:first').find('.brand').val() || $('#item-rows tbody tr:first').find('.brand_hidden').val();
                let firstRowWidthVal = $('#item-rows tbody tr:first').find('.fabric_width').val();

                $('#item-rows tbody').append(rowHtml);

                let lastRow = $('#item-rows tbody tr:last');
                if (firstRowBrandVal) {
                    lastRow.find('.brand').val(firstRowBrandVal);
                    lastRow.find('.brand_hidden').val(firstRowBrandVal);
                }
                lastRow.find('.brand').prop('disabled', true);
                lastRow.find('.brand_hidden').prop('disabled', false);

                if (firstRowWidthVal) {
                    lastRow.find('.fabric_width').val(firstRowWidthVal);
                }

                initSelect2Fields();
                
                let storeTypeId = $('#store_type_id').val();
                if (storeTypeId) {
                    let resolvedCatId = resolveStoreCategoryId(storeTypeId, lastRow.find('.po_store_category'));
                    if (resolvedCatId) {
                        lastRow.find('.po_store_category').val(resolvedCatId).trigger('change.select2').trigger('change');
                    }
                }
        
                itemIndex++;
                toggleTaxDivs();
                calculateTotals();
            });

            function initSelect2Fields(context = document) {
                $(context).find('.select2').each(function () {
                    if ($(this).hasClass('select2-hidden-accessible')) {
                        $(this).select2('destroy');
                    }

                    $(this).select2({
                        dropdownParent: $(this).closest('.card-body').length ? $(this).closest('.card-body') : $('body'),
                        width: '100%'
                    });
                });
            }

            $(document).on('select2:opening', '.po_store_category', function (e) {
                e.preventDefault();
            });

            $(document).on('change', '.po_store_category', function () {
                let category_id = $(this).val();
                let row = $(this).closest('tr');
                if (typeof toggleTaxDivs === 'function') {
                    toggleTaxDivs();
                }
                let materialSelect = row.find('.material');
                let currentMaterialId = materialSelect.val();
                let brandSelect = row.find('.brand');
                let currentBrandId = brandSelect.val() || row.find('.brand_hidden').val();

                if (materialSelect.hasClass("select2-hidden-accessible")) {
                    materialSelect.select2('destroy');
                }

                materialSelect.empty().append('<option value="">Select Raw Material</option>');

                if (brandSelect.hasClass("select2-hidden-accessible")) {
                    brandSelect.select2('destroy');
                }

                brandSelect.empty().append('<option value="">Select Brand</option>');

                if (!category_id) {
                    materialSelect.select2({
                        dropdownParent: materialSelect.parent(),
                        placeholder: materialSelect.data('placeholder'),
                        width: '100%'
                    });
                    brandSelect.select2({
                        dropdownParent: brandSelect.closest('.card-body').length ? brandSelect.closest('.card-body') : $('body'),
                        placeholder: brandSelect.data('placeholder'),
                        width: '100%'
                    });
                    return;
                }

                $.ajax({
                    url: APP_URL + '/get-materials-by-category/' + category_id,
                    type: 'GET',
                    success: function (response) {
                        let materialsHtml = '<option value="">Select Raw Material</option>';
                        if (response.materials?.length) {
                            response.materials.forEach(material => {
                                let materialName = material.name;
                                if (typeof materialName === 'object' && materialName !== null) {
                                    materialName = materialName.en || materialName.value || Object.values(materialName)[0] || JSON.stringify(materialName);
                                }
                                let isSelected = (currentMaterialId == material.id) ? 'selected' : '';
                                materialsHtml += `<option value="${material.id}" data-uom-id="${material.uom_id}" ${isSelected}>${materialName} (${material.code})</option>`;
                            });
                        } else {
                            materialsHtml += '<option value="">No materials found</option>';
                        }

                        materialSelect.html(materialsHtml);
                        materialSelect.select2({
                            dropdownParent: materialSelect.parent(),
                            placeholder: materialSelect.data('placeholder'),
                            width: '100%'
                        });
                        
                        if (currentMaterialId && materialSelect.val() == currentMaterialId) {
                            materialSelect.trigger('change');
                        }

                    },
                    error: function () {
                        materialSelect.html('<option value="">Select Raw Material</option>').select2({
                            dropdownParent: materialSelect.parent(),
                            width: '100%'
                        });
                    }
                });

                $.ajax({
                    url: APP_URL + '/get-brands-by-category/' + category_id,
                    type: 'GET',
                    success: function (response) {
                        let brandsHtml = '<option value="">Select Brand</option>';
                        let matchedBrand = false;
                        if (response.brands?.length) {
                            response.brands.forEach(b => {
                                let isSelected = (currentBrandId == b.id);
                                if (isSelected) matchedBrand = true;
                                brandsHtml += `<option value="${b.id}" ${isSelected ? 'selected' : ''}>${b.brand_name} (${b.code})</option>`;
                            });
                        } else {
                            brandsHtml += '<option value="">No brands found</option>';
                        }

                        brandSelect.html(brandsHtml);
                        brandSelect.select2({
                            dropdownParent: brandSelect.closest('.card-body').length ? brandSelect.closest('.card-body') : $('body'),
                            placeholder: brandSelect.data('placeholder'),
                            width: '100%'
                        });

                        if (matchedBrand) {
                            brandSelect.val(currentBrandId);
                            row.find('.brand_hidden').val(currentBrandId);
                        } else {
                            brandSelect.val('');
                            row.find('.brand_hidden').val('');
                        }

                        if (row.is(':first-child')) {
                            let firstVal = brandSelect.val();
                            $('#item-rows tbody tr:first .brand_hidden').val(firstVal);
                            $('#item-rows tbody tr:not(:first)').each(function () {
                                $(this).find('.brand').html(brandsHtml);
                                $(this).find('.brand').val(firstVal).trigger('change.select2');
                                $(this).find('.brand_hidden').val(firstVal);
                            });
                        }
                    },
                    error: function () {
                        brandSelect.html('<option value="">Select Brand</option>').select2({
                            dropdownParent: brandSelect.closest('.card-body').length ? brandSelect.closest('.card-body') : $('body'),
                            width: '100%'
                        });
                    }
                });
            });

            $(document).on('change', '.material', function () {
                let uom_id = $(this).find(':selected').data('uom-id');
                if (uom_id) {
                    let row = $(this).closest('tr');
                    row.find('.uom').val(uom_id).trigger('change');
                    row.find('.uom_hidden').val(uom_id);
                } else {
                    let row = $(this).closest('tr');
                    row.find('.uom').val('').trigger('change');
                    row.find('.uom_hidden').val('');
                }

            });

            $(document).on('click', '.delete_item', function () {
                if ($('#item-rows tbody tr').length > 1) {
                    let isFirstRow = $(this).closest('tr').is(':first-child');
                    $(this).closest('tr').remove();
                    if (isFirstRow) {
                        updateBrandRowStates();
                    }
                    calculateTotals();

                } else {
                    alert('At least one item is required');
                }
            });
        
            $(document).on('change', '#item-rows tbody tr:first .brand', function () {
                let brandId = $(this).val();
                $('#item-rows tbody tr:first .brand_hidden').val(brandId);
                $('#item-rows tbody tr:not(:first)').each(function () {
                    let rowBrand = $(this).find('.brand');
                    rowBrand.val(brandId).trigger('change.select2');
                    $(this).find('.brand_hidden').val(brandId);
                });
            });

            function updateBrandRowStates() {
                let rows = $('#item-rows tbody tr');
                if (!rows.length) return;

                let firstBrandVal = rows.first().find('.brand').val() || rows.first().find('.brand_hidden').val();

                rows.each(function (index) {
                    let brandSelect = $(this).find('.brand');
                    let brandHidden = $(this).find('.brand_hidden');

                    if (index === 0) {
                        brandSelect.prop('disabled', false);
                        brandHidden.prop('disabled', true);

                        if (brandSelect.hasClass('select2-hidden-accessible')) {
                            brandSelect.select2('destroy');
                            brandSelect.select2({
                                dropdownParent: brandSelect.closest('.card-body').length ? brandSelect.closest('.card-body') : $('body'),
                                width: '100%'
                            });
                        }
                    } else {
                        if (firstBrandVal) {
                            brandSelect.val(firstBrandVal).trigger('change.select2');
                            brandHidden.val(firstBrandVal);
                        }
                        brandSelect.prop('disabled', true);
                        brandHidden.prop('disabled', false);

                        if (brandSelect.hasClass('select2-hidden-accessible')) {
                            brandSelect.select2('destroy');
                            brandSelect.select2({
                                dropdownParent: brandSelect.closest('.card-body').length ? brandSelect.closest('.card-body') : $('body'),
                                width: '100%'
                            });
                        }
                    }
                });
            }

            $(document).on('input', '.cgst_percent', function () {
                let row = $(this).closest('tr');
                row.find('.sgst_percent').val($(this).val());
            });

            $(document).on('input', '.sgst_percent', function () {
                let row = $(this).closest('tr');
                row.find('.cgst_percent').val($(this).val());
            });

            $(document).on('input', '#cgst_percent', function () {
                $('#sgst_percent').val($(this).val());
            });

            $(document).on('input', '#sgst_percent', function () {
                $('#cgst_percent').val($(this).val());
            });

            $(document).on('input', '.quantity, .rate, .cgst_percent, .sgst_percent, .igst_percent', function () {
                let row = $(this).closest('tr');
                let isAccessories = $('#store_type_id').val() == 2 || $('#store_type_id').val() == 15;
                let qty = parseFloat(row.find('.quantity').val()) || 0;
                let rate = parseFloat(row.find('.rate').val()) || 0;

                let amountVal = (qty * rate).toFixed(2);
                row.find('.amount').val(amountVal > 0 ? amountVal : '');
                calculateTotals();
            });

            $(document).on('input', '.amount', function () {
                let row = $(this).closest('tr');


                let amount = parseFloat($(this).val()) || 0;
                let qty = parseFloat(row.find('.quantity').val()) || 0;

                if (qty > 0) {
                    let rate = amount / qty;
                    row.find('.rate').val(rate.toFixed(4));
                } else {
                    row.find('.rate').val('');
                }
                calculateTotals();
            });

            $(document).on('keypress', '#discount_percent, #commission, #cgst_percent, #sgst_percent, #igst_percent, .cgst_percent, .sgst_percent, .igst_percent, .quantity, .rate', function (e) {
                if (e.which === 45 || e.which === 43) {
                    e.preventDefault();
                }
            });
            $(document).on('paste', '#discount_percent, #commission, #cgst_percent, #sgst_percent, #igst_percent, .cgst_percent, .sgst_percent, .igst_percent', function (e) {
                let pasteData = e.originalEvent.clipboardData.getData('text');
                if (parseFloat(pasteData) < 0) {
                    e.preventDefault();
                }
            });
            $('form.common-form').on('submit', function (e) {
                calculateTotals();

                $('#store_type_id_hidden').val($('#store_type_id').val());

                let firstBrandVal = $('#item-rows tbody tr:first').find('.brand').val() || $('#item-rows tbody tr:first').find('.brand_hidden').val();
                $('#item-rows tbody tr').each(function (index) {
                    if (index === 0) {
                        $(this).find('.brand').prop('disabled', false);
                        $(this).find('.brand_hidden').prop('disabled', true);
                    } else {
                        if (firstBrandVal) {
                            $(this).find('.brand').val(firstBrandVal);
                            $(this).find('.brand_hidden').val(firstBrandVal);
                        }
                        $(this).find('.brand').prop('disabled', true);
                        $(this).find('.brand_hidden').prop('disabled', false);
                    }
                });
                let discountPercent = parseFloat($('#discount_percent').val()) || 0;
                let commissionPercent = parseFloat($('#commission').val()) || 0;

                let status = $('#status').val();
                let totalAmount = parseFloat($('#total_amount').val()) || 0;
                if (status === 'Approved' && totalAmount <= 0) {
                    e.preventDefault();
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            icon: 'warning',
                            title: 'Validation Error',
                            text: 'Grand total must be greater than 0 to approve this purchase order.',
                            confirmButtonColor: '#8c57ff'
                        });
                    } else {
                        alert('Grand total must be greater than 0 to approve this purchase order.');
                    }
                    return false;
                }
            });

            $('#discount_percent').on('input', function () {
                calculateTotals();
            });


            $(document).on('input', '#discount_percent, #igst_percent, #cgst_percent, #sgst_percent, #round_off, input[name="commission"]', function () {
                calculateTotals();
            });

            $(document).on('change', 'input[name="round_off_type"]', function () {
                calculateTotals();
            });

            $(document).on('change', 'input[name="other_state"]', function () {
                toggleTaxDivs();
                calculateTotals();
            });

            function round2(val) {
                return Math.round((Number(val) + Number.EPSILON) * 100) / 100;
            }

            function format2(val) {
                return round2(val).toFixed(2);
            }

            function calculateTotals() {
                let subTotal = 0;
                let totalQty = 0;
                
                let storeTypeId = $('#store_type_id').val();
                let isAccessories = storeTypeId == 2 || storeTypeId == 15;
                let otherState = $('input[name="other_state"]:checked').val();
                let orderIgst = parseFloat($('#igst_percent').val()) || 0;
                let orderCgst = parseFloat($('#cgst_percent').val()) || 0;
                let orderSgst = parseFloat($('#sgst_percent').val()) || 0;
                let itemsTaxTotal = 0;
                let totalRowCgst = 0;
                let totalRowSgst = 0;
                let totalRowIgst = 0;

                $('.item-row').each(function () {
                    let qty = parseFloat($(this).find('.quantity').val()) || 0;
                    let rate = parseFloat($(this).find('.rate').val()) || 0;
                    let amount = (qty > 0 && rate > 0) ? round2(qty * rate) : (parseFloat($(this).find('.amount').val()) || 0);
                    
                    if (qty > 0 && rate > 0) {
                        $(this).find('.amount').val(format2(amount));
                    }
                    
                    if (isAccessories) {
                        if (otherState === 'yes') {
                            let itemIgstPercent = parseFloat($(this).find('.igst_percent').val()) || 0;
                            let igstAmount = round2((amount * itemIgstPercent) / 100);
                            $(this).find('.igst_amount').val(format2(igstAmount));
                            itemsTaxTotal += igstAmount;
                            totalRowIgst += igstAmount;
                        } else {
                            let itemCgstPercent = parseFloat($(this).find('.cgst_percent').val()) || 0;
                            let itemSgstPercent = parseFloat($(this).find('.sgst_percent').val()) || 0;
                            let cgstAmount = round2((amount * itemCgstPercent) / 100);
                            let sgstAmount = round2((amount * itemSgstPercent) / 100);
                            $(this).find('.cgst_amount').val(format2(cgstAmount));
                            $(this).find('.sgst_amount').val(format2(sgstAmount));
                            itemsTaxTotal += round2(cgstAmount + sgstAmount);
                            totalRowCgst += cgstAmount;
                            totalRowSgst += sgstAmount;
                        }
                    }
                    
                    subTotal = round2(subTotal + amount);
                    totalQty += qty;
                });

                $('#total_qty').val(format2(totalQty));
                $('#sub_total').val(format2(subTotal));

                let commissionPercent = parseFloat($('input[name="commission"]').val()) || 0;
                let commissionAmount = 0;
                if (commissionPercent > 0) {
                    commissionAmount = round2((subTotal * commissionPercent) / 100);
                    $('#commission_amount_display').text(format2(commissionAmount));
                    $('#commission_row').removeClass('d-none');
                } else {
                    $('#commission_row').addClass('d-none');
                    $('#commission_amount_display').text('0.00');
                }

                let discountPercent = parseFloat($('#discount_percent').val()) || 0;
                let discountAmount = round2((subTotal * discountPercent) / 100);
                $('#discount_amount').val(format2(discountAmount));

                let taxableAmount = round2(subTotal - discountAmount - commissionAmount);
                let displayTaxableAmount = taxableAmount >= 0 ? taxableAmount : 0;

                $('#taxable_amount').val(format2(displayTaxableAmount));

                // Show warning if net amount is negative
                if (taxableAmount < 0 && subTotal > 0 && (discountAmount > 0 || commissionAmount > 0)) {
                    let reasons = [];
                    if (discountAmount > 0 && commissionAmount > 0) {
                        reasons.push('Discount (₹' + format2(discountAmount) + ')');
                        reasons.push('Commission (₹' + format2(commissionAmount) + ')');
                    } else if (discountAmount > 0) {
                        reasons.push('Discount (₹' + format2(discountAmount) + ')');
                    } else if (commissionAmount > 0) {
                        reasons.push('Commission (₹' + format2(commissionAmount) + ')');
                    }
                    let warningText = '';
                    if (taxableAmount < 0) {
                        warningText = 'Net Amount is negative (₹' + format2(taxableAmount) + '). ' + reasons.join(' + ') + ' exceeds Sub Total (₹' + format2(subTotal) + '). Showing 0.00.';
                    } else {
                        warningText = 'Net Amount is 0.00. ' + reasons.join(' + ') + ' equals Sub Total (₹' + format2(subTotal) + '). Tax and Grand Total will be 0.00.';
                    }
                    $('#negative_net_warning_text').text(warningText);
                    $('#negative_net_warning').removeClass('d-none');
                    $('#taxable_amount').addClass('text-danger');
                    $('button[type="submit"]').prop('disabled', true);
                } else {
                    $('#negative_net_warning').addClass('d-none');
                    $('#taxable_amount').removeClass('text-danger');
                    $('button[type="submit"]').prop('disabled', false);
                }

                let taxAmount = 0;
                let cgstAmountDisplay = 0;
                let sgstAmountDisplay = 0;
                let igstAmountDisplay = 0;
                
                if (taxableAmount >= 0) {
                    if (isAccessories) {
                        if (otherState === 'yes') {
                            igstAmountDisplay = round2(totalRowIgst);
                            taxAmount = igstAmountDisplay;
                        } else {
                            cgstAmountDisplay = round2(totalRowCgst);
                            sgstAmountDisplay = round2(totalRowSgst);
                            taxAmount = round2(cgstAmountDisplay + sgstAmountDisplay);
                        }
                    } else {
                        if (otherState === 'yes') {
                            let igstPercent = parseFloat($('#igst_percent').val()) || 0;
                            igstAmountDisplay = round2((displayTaxableAmount * igstPercent) / 100);
                            taxAmount = igstAmountDisplay;
                        } else {
                            let cgstPercent = parseFloat($('#cgst_percent').val()) || 0;
                            let sgstPercent = parseFloat($('#sgst_percent').val()) || 0;
                            cgstAmountDisplay = round2((displayTaxableAmount * cgstPercent) / 100);
                            sgstAmountDisplay = round2((displayTaxableAmount * sgstPercent) / 100);
                            taxAmount = round2(cgstAmountDisplay + sgstAmountDisplay);
                        }
                    }
                }

                $('#summary_cgst_amount').val(format2(cgstAmountDisplay));
                $('#summary_sgst_amount').val(format2(sgstAmountDisplay));
                $('#summary_igst_amount').val(format2(igstAmountDisplay));
                $('#tax_amount').val(format2(taxAmount));

                let totalBeforeRoundOff = round2(displayTaxableAmount + taxAmount);

                let roundOffAmount = parseFloat($('#round_off').val()) || 0;
                let roundOffType = $('input[name="round_off_type"]:checked').val();
                let finalTotal = 0;

                if (roundOffType === 'Add') {
                    finalTotal = round2(totalBeforeRoundOff + roundOffAmount);
                } else {
                    finalTotal = round2(totalBeforeRoundOff - roundOffAmount);
                }

                if (finalTotal < 0) {
                    finalTotal = 0;
                }

                $('#total_amount').val(format2(finalTotal));

            }

            function toggleTaxDivs() {
                let otherState = $('input[name="other_state"]:checked').val();
                let storeTypeId = String($('#store_type_id').val() || $('#store_type_id_hidden').val() || '');
                let rowCatId = String($('.po_store_category').first().val() || '');
                let effectiveTypeId = storeTypeId || rowCatId;
                let isMaintenance = effectiveTypeId === '15';
                let isAccessories = !isMaintenance && (effectiveTypeId === '2' || rowCatId === '2');
                let showItemGst = isAccessories || isMaintenance;

                // Column & PDF-checkbox visibility based on Store Type
                if (isMaintenance) {
                    $('.th-brand, .td-brand, .th-fabric-width, .td-fabric-width, .th-style, .td-style, .th-color, .td-color').addClass('d-none');
                    $('.th-fabric-type, .td-fabric-type').removeClass('d-none');
                    $('.show-field-brand, .show-field-style, .show-field-fabric_width, .show-field-color').addClass('d-none').find('input[type="checkbox"]').prop('checked', false);
                    $('.show-field-fabric_type').removeClass('d-none').find('input[type="checkbox"]').prop('checked', true);
                } else if (isAccessories) {
                    $('.th-brand, .td-brand').removeClass('d-none');
                    $('.th-fabric-width, .td-fabric-width, .th-style, .td-style, .th-fabric-type, .td-fabric-type, .th-color, .td-color').addClass('d-none');
                    $('.show-field-brand').removeClass('d-none').find('input[type="checkbox"]').prop('checked', true);
                    $('.show-field-style, .show-field-fabric_width, .show-field-fabric_type, .show-field-color').addClass('d-none').find('input[type="checkbox"]').prop('checked', false);
                } else {
                    $('.th-brand, .td-brand, .th-fabric-width, .td-fabric-width, .th-style, .td-style, .th-fabric-type, .td-fabric-type, .th-color, .td-color').removeClass('d-none');
                    $('.show-field-brand, .show-field-style, .show-field-fabric_width, .show-field-fabric_type, .show-field-color').removeClass('d-none').find('input[type="checkbox"]').prop('checked', true);
                }

                if (otherState === 'yes') {
                    $('.igst-field').removeClass('d-none');
                    $('.cgst-field, .sgst-field').addClass('d-none');
                    if (showItemGst) {
                        $('.th-igst, .td-igst').removeClass('d-none');
                        $('.th-cgst, .th-sgst, .td-cgst, .td-sgst').addClass('d-none');
                        $('.tax-percent-input').addClass('d-none');
                    } else {
                        $('.th-igst, .td-igst, .th-cgst, .th-sgst, .td-cgst, .td-sgst').addClass('d-none');
                        $('.tax-percent-input.igst-field').removeClass('d-none');
                    }
                } else {
                    $('.igst-field').addClass('d-none');
                    $('.cgst-field, .sgst-field').removeClass('d-none');
                    if (showItemGst) {
                        $('.th-igst, .td-igst').addClass('d-none');
                        $('.th-cgst, .th-sgst, .td-cgst, .td-sgst').removeClass('d-none');
                        $('.tax-percent-input').addClass('d-none');
                    } else {
                        $('.th-igst, .td-igst, .th-cgst, .th-sgst, .td-cgst, .td-sgst').addClass('d-none');
                        $('.tax-percent-input.cgst-field, .tax-percent-input.sgst-field').removeClass('d-none');
                    }
                }
            }

            $(document).on('change', '#supplier_id', function () {
                let selected = $(this).find(':selected');
                let supplierStateId = selected.data('state-id');
                let paymentTerms = selected.data('payment-terms');
                let companyStateId = "{{ $web_settings->state_id ?? '' }}";

                let supplierIgst = parseFloat(selected.data('igst')) || 0;
                let supplierCgst = parseFloat(selected.data('cgst')) || 0;
                let supplierSgst = parseFloat(selected.data('sgst')) || 0;

                if (paymentTerms !== undefined) {
                    $('#payment_terms').val(paymentTerms);
                }

                let storeTypeId = selected.data('store-id');
                if (storeTypeId) {
                    $('#store_type_id').val(storeTypeId).trigger('change.select2').trigger('change');
                    $('#store_type_id_hidden').val(storeTypeId);
                } else {
                    $('#store_type_id').val('').trigger('change.select2').trigger('change');
                    $('#store_type_id_hidden').val('');
                }

                if (supplierStateId && companyStateId) {
                    if (supplierStateId == companyStateId) {
                        $('#other_state_no').prop('checked', true).trigger('change');
                        
                        let cgst = supplierCgst > 0 ? supplierCgst : "{{ $web_settings->cgst ?? 0 }}";
                        let sgst = supplierSgst > 0 ? supplierSgst : "{{ $web_settings->sgst ?? 0 }}";
                        
                        $('#cgst_percent').val(cgst);
                        $('#sgst_percent').val(sgst);
                        $('#igst_percent').val(0);
                        
                        $('.cgst_percent').val(cgst);
                        $('.sgst_percent').val(sgst);
                        $('.igst_percent').val('');
                    } else {
                        $('#other_state_yes').prop('checked', true).trigger('change');
                        
                        let igst = supplierIgst > 0 ? supplierIgst : "{{ $web_settings->igst ?? 0 }}";
                        
                        $('#igst_percent').val(igst);
                        $('#cgst_percent').val(0);
                        $('#sgst_percent').val(0);
                        
                        $('.igst_percent').val(igst);
                        $('.cgst_percent').val('');
                        $('.sgst_percent').val('');
                    }
                    calculateTotals();
                }
            });
            let attachmentsDataTransfer = new DataTransfer();

            $(document).on('click', '.remove-existing-attachment', function () {
                let $item = $(this).closest('.attachment-item');
                if ($item.hasClass('new-attachment-preview')) {
                    let fileName = $item.attr('title');
                    let fileInput = document.getElementById('additional_attachments');
                    if (fileInput && fileInput.files) {
                        let dt = new DataTransfer();
                        for (let i = 0; i < fileInput.files.length; i++) {
                            if (fileInput.files[i].name !== fileName) {
                                dt.items.add(fileInput.files[i]);
                            }
                        }
                        fileInput.files = dt.files;
                        attachmentsDataTransfer = dt;
                    }
                }
                $item.remove();
            });

            $(document).on('change', '.file-input', function () {
                let file = this.files[0];
                let $container = $(this).siblings('.preview-container');

                $container.empty();

                if (file) {
                    const reader = new FileReader();
                    const isImage = file.type.startsWith('image/');
                    const extension = file.name.split('.').pop().toUpperCase();
                    const fileUrl = URL.createObjectURL(file);

                    const previewHtml = `<div class="attachment-thumb border rounded p-1 bg-white shadow-sm position-relative" style="width: 100px; height: 100px;" title="${file.name}">
                                            <div class="w-100 h-100 d-flex flex-column align-items-center justify-content-center bg-light rounded overflow-hidden js-loading">
                                                <div class="spinner-border spinner-border-sm text-primary" role="status"></div>
                                            </div>
                                        </div>`;

                    $container.html(previewHtml);

                    if (isImage) {
                        reader.onload = function (e) {
                            $container.html(`
                                                <div class="attachment-thumb bg-white position-relative">
                                                    <img src="${e.target.result}" class="preview-thumb view-image" data-image="${e.target.result}" style="width:50px;height:=50px;object-fit:cover;border-radius:8px;cursor:pointer;border:1px solid #ddd;" alt="Preview">
                                                </div>
                                            `);
                        };
                        reader.readAsDataURL(file);
                    } else {
                        $container.html(`
                                        <div class="attachment-thumb bg-white position-relative">
                                            <a href="${fileUrl}" target="_blank" class="d-flex flex-column align-items-center justify-content-center bg-light rounded text-decoration-none shadow-none text-primary p-2 border" style="width: 50px; height: 50px;">
                                                <i class="ri ri-file-text-line fs-2"></i>
                                                <span class="badge bg-primary text-white mt-1" style="font-size: 10px;">${extension}</span>
                                            </a>
                                        </div>
                                    `);
                    }
                }
            });

            $('#additional_attachments').on('change', function () {
                let existingServerCount = $('.attachment-item').not('.new-attachment-preview').length;
                let newFiles = this.files;
                
                if (newFiles.length === 0) return;

                let total = existingServerCount + attachmentsDataTransfer.items.length + newFiles.length;

                if (total > 5) {
                    alert('You can only upload a maximum of 5 attachments in total.');
                    this.files = attachmentsDataTransfer.files;
                    return;
                }

                for (let i = 0; i < newFiles.length; i++) {
                    attachmentsDataTransfer.items.add(newFiles[i]);
                }
                
                this.files = attachmentsDataTransfer.files;

                $('.new-attachment-preview').remove();

                Array.from(this.files).forEach((file, index) => {
                    const reader = new FileReader();
                    const isImage = file.type.startsWith('image/');
                    const extension = file.name.split('.').pop().toUpperCase();
                    const fileUrl = URL.createObjectURL(file);

                    const previewId = `preview-${index}`;
                    const previewHtml = `<div id="${previewId}" class="attachment-item new-attachment-preview position-relative border rounded bg-white shadow-sm mb-2" title="${file.name}">
                                            <div class="d-flex align-items-center p-2">
                                                <div class="spinner-border spinner-border-sm text-primary" role="status"></div>
                                            </div>
                                        </div>`;

                    $('#attachment-list').append(previewHtml);

                    if (isImage) {
                        reader.onload = function (e) {
                            $(`#${previewId}`).html(`
                                <div class="d-flex align-items-center p-2">
                                    <img src="${e.target.result}" class="view-image" data-image="${e.target.result}" style="width:50px; height:50px; object-fit:cover; border-radius:8px; border:1px solid #ddd; cursor:pointer;" alt="Preview">
                                    <button type="button" class="btn btn-sm btn-link text-danger ms-2 remove-existing-attachment p-0">
                                        <i class="ri ri-close-line"></i>
                                    </button>
                                </div>
                            `);
                        };
                        reader.readAsDataURL(file);
                    } else {
                        $(`#${previewId}`).html(`
                            <div class="d-flex align-items-center p-2">
                                <a href="${fileUrl}" target="_blank" class="text-decoration-none text-primary d-flex align-items-center">
                                    <i class="ri ri-file-text-line fs-3 me-2"></i>
                                    <span class="badge bg-primary text-white">${extension}</span>
                                </a>
                                <button type="button" class="btn btn-sm btn-link text-danger ms-2 remove-existing-attachment p-0">
                                    <i class="ri ri-close-line"></i>
                                </button>
                            </div>
                        `);
                    }
                });
            });

            function resolveStoreCategoryId(storeTypeId, $catSelect) {
                if (!storeTypeId || !$catSelect || !$catSelect.length) return '';
                let storeName = ($('#store_type_id option:selected').text() || '').trim().toUpperCase();
                let cleanStoreName = storeName.replace(/\bSTORE\b/g, '').trim();
                let prefix = cleanStoreName.length >= 5 ? cleanStoreName.substring(0, 5) : '';
                let matchedVal = '';
                $catSelect.find('option').each(function () {
                    let optVal = $(this).val();
                    if (!optVal) return;
                    let optText = ($(this).text() || '').trim().toUpperCase();
                    if (
                        optText === storeName ||
                        (cleanStoreName && optText.indexOf(cleanStoreName) !== -1) ||
                        (prefix && optText.indexOf(prefix) !== -1)
                    ) {
                        matchedVal = optVal;
                        return false;
                    }
                });
                if (matchedVal) return matchedVal;
                if ($catSelect.find('option[value="' + storeTypeId + '"]').length > 0) {
                    return storeTypeId;
                }
                return '';
            }

            $(document).on('change', '#store_type_id', function() {
                let storeTypeId = $(this).val();
                $('#store_type_id_hidden').val(storeTypeId);
                if (storeTypeId) {
                    let resolvedCatId = resolveStoreCategoryId(storeTypeId, $('.po_store_category').first());
                    if (resolvedCatId) {
                        $('.po_store_category').val(resolvedCatId).trigger('change.select2').trigger('change');
                    } else {
                        $('.po_store_category').val('').trigger('change.select2').trigger('change');
                    }
                } else {
                    $('.po_store_category').val('').trigger('change.select2').trigger('change');
                }
                toggleTaxDivs();
                calculateTotals();
            });

            $('#purchase_commission_agent_id').on('change', function() {
                if ($(this).val()) {
                    $('#commission').prop('required', true);
                    let label = $('label[for="commission"]');
                    if (label.find('.text-danger').length === 0) {
                        label.append('<span class="text-danger"> *</span>');
                    }
                } else {
                    $('#commission').prop('required', false);
                    $('label[for="commission"]').find('.text-danger').remove();
                }
            });
            if ($('#purchase_commission_agent_id').length) {
                $('#purchase_commission_agent_id').trigger('change');
            }

            $('#commission').on('input', function() {
                if (parseFloat($(this).val()) > 0) {
                    $('#purchase_commission_agent_id').prop('required', true);
                    let label = $('label[for="purchase_commission_agent_id"]');
                    if (label.find('.text-danger').length === 0) {
                        label.append('<span class="text-danger"> *</span>');
                    }
                } else {
                    $('#purchase_commission_agent_id').prop('required', false);
                    $('label[for="purchase_commission_agent_id"]').find('.text-danger').remove();
                }
            });
            if ($('#commission').length) {
                $('#commission').trigger('input');
            }

            initSelect2Fields();
            toggleTaxDivs();
            calculateTotals();
            updateBrandRowStates();
            setTimeout(function() {
                toggleTaxDivs();
                calculateTotals();
            }, 300);

            setTimeout(function() {
                const refPicker = document.querySelector("#reference_date")?._flatpickr;
                const duePicker = document.querySelector("#due_date")?._flatpickr;
                
                if (refPicker && duePicker) {
                    const originalOnChange = refPicker.config.onChange;
                    refPicker.set('onChange', function(selectedDates, dateStr, instance) {
                        if (typeof originalOnChange === 'function') {
                            originalOnChange(selectedDates, dateStr, instance);
                        }
                        duePicker.set('minDate', dateStr);
                        
                        const currentDueDate = duePicker.selectedDates[0];
                        if (currentDueDate && selectedDates[0] && currentDueDate < selectedDates[0]) {
                            duePicker.clear();
                        }
                    });
                    
                    if (refPicker.selectedDates.length > 0) {
                        duePicker.set('minDate', refPicker.input.value);
                    }
                }
            }, 1000);

            // Alt + A shortcut to add new item row and focus
            $(document).on('keydown', function (e) {
                if (e.altKey && (e.key === 'a' || e.key === 'A')) {
                    e.preventDefault();
                    $('.add_item').first().trigger('click');
                    setTimeout(function () {
                        let $tableContainer = $('#item-rows');
                        if ($tableContainer.length) {
                            $tableContainer.animate({ scrollLeft: 0 }, 150);
                        }
                        let $lastRow = $('#item-rows tbody tr:last');
                        if ($lastRow.length) {
                            let $catSelect = $lastRow.find('.po_store_category');
                            if ($catSelect.length) {
                                $catSelect.select2('open');
                            }
                        }
                    }, 150);
                }
            });
        });
    </script>
@endsection
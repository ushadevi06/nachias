@extends('layouts.common')
@section('title', 'Add Swatch - ' . env('WEBSITE_NAME'))
@section('content')

<div class="container-xxl section-padding">
    <div class="row">
        <div class="col-lg-12">
            @include('flash_messages')
        </div>
        <div class="col-lg-12">
            <form action="{{ isset($swatch) && $swatch ? url('swatches/add/' . $swatch->id) : url('swatches/add') }}" method="POST" enctype="multipart/form-data" class="common-form" id="swatchForm" autocomplete="off" novalidate>
                @csrf

                {{-- COMMON HEADER CARD --}}
                <div class="card mb-4">
                    <div class="card-body">
                        <div class="card-header-box">
                            <h4>{{ isset($swatch) && $swatch ? 'Edit Swatch (' . $swatch->swatch_no . ')' : 'Add Swatch' }}</h4>
                        </div>
                        <div class="row g-4">
                            {{-- Season Code --}}
                            <div class="col-md-6 col-xl-3">
                                <div class="form-floating form-floating-outline">
                                    <select id="season_code" name="season_code" class="select2 form-select @error('season_code') is-invalid @enderror" data-placeholder="Select Season">
                                        <option value="">Select Season</option>
                                        @if(isset($seasons))
                                            @foreach($seasons as $season)
                                                <option value="{{ $season->season_code }}" {{ (old('season_code', $swatch->season_code ?? '')) == $season->season_code ? 'selected' : '' }}>
                                                    {{ $season->season_code }}{{ !empty($season->name) ? ' – ' . $season->name : '' }}
                                                </option>
                                            @endforeach
                                        @endif
                                    </select>
                                    <label for="season_code">Season Code <span class="text-danger">*</span></label>
                                </div>
                                @error('season_code')
                                    <div class="text-danger small mt-0">{{ $message }}</div>
                                @enderror
                            </div>

                            {{-- Brand --}}
                            <div class="col-md-6 col-xl-3">
                                <div class="form-floating form-floating-outline">
                                    <select id="brand_id" name="brand_id" class="select2 form-select @error('brand_id') is-invalid @enderror" data-placeholder="Select Brand">
                                        <option value="">Select Brand</option>
                                        @if(isset($brands))
                                            @foreach($brands as $brand)
                                                <option value="{{ $brand->id }}" {{ (old('brand_id', $swatch->brand_id ?? '')) == $brand->id ? 'selected' : '' }}>
                                                    {{ $brand->brand_name }} ({{ $brand->code }})
                                                </option>
                                            @endforeach
                                        @else
                                            <option value="1">CASINO FORMAL (CF)</option>
                                            <option value="2" selected>CASINO WHITE (CW)</option>
                                            <option value="3">CASINO BRAVO (CB)</option>
                                            <option value="4">CASINO DEAL (CDW)</option>
                                            <option value="5">DHOTIS (DTS)</option>
                                        @endif
                                    </select>
                                    <label for="brand_id">Brand <span class="text-danger">*</span></label>
                                </div>
                                @error('brand_id')
                                    <div class="text-danger small mt-0">{{ $message }}</div>
                                @enderror
                            </div>

                            {{-- Issued By --}}
                            <div class="col-md-6 col-xl-3">
                                <div class="form-floating form-floating-outline">
                                    <select id="issued_by" name="issued_by" class="select2 form-select @error('issued_by') is-invalid @enderror" data-placeholder="Select Issuer">
                                        <option value="">Select Issuer</option>
                                        @if(isset($users))
                                            @foreach($users as $user)
                                                <option value="{{ $user->id }}" {{ (old('issued_by', $swatch->issued_by ?? auth()->id())) == $user->id ? 'selected' : '' }}>
                                                    {{ $user->name }}{{ !empty($user->emp_id) ? ' (' . $user->emp_id . ')' : '' }}
                                                </option>
                                            @endforeach
                                        @else
                                            <option value="{{ auth()->id() ?? 1 }}" selected>{{ auth()->user()->name ?? 'Admin User' }}</option>
                                        @endif
                                    </select>
                                    <label for="issued_by">Issued By <span class="text-danger">*</span></label>
                                </div>
                                @error('issued_by')
                                    <div class="text-danger small mt-0">{{ $message }}</div>
                                @enderror
                            </div>

                            {{-- Assigned Sales Executive (Optional) --}}
                            <div class="col-md-6 col-xl-3">
                                <div class="form-floating form-floating-outline">
                                    <select id="received_by" name="received_by" class="select2 form-select @error('received_by') is-invalid @enderror" data-placeholder="Select Sales Executive">
                                        <option value="">Select Sales Executive</option>
                                        @if(isset($users))
                                            @foreach($users as $user)
                                                <option value="{{ $user->id }}" {{ (old('received_by', $swatch->received_by ?? '')) == $user->id ? 'selected' : '' }}>
                                                    {{ $user->name }}{{ !empty($user->emp_id) ? ' (' . $user->emp_id . ')' : '' }}
                                                </option>
                                            @endforeach
                                        @else
                                            <option value="1">Sivaraman</option>
                                            <option value="2">Ramesh</option>
                                            <option value="3">Karthik</option>
                                            <option value="4">Senthil</option>
                                        @endif
                                    </select>
                                    <label for="received_by">Assigned Sales Executive</label>
                                </div>
                                @error('received_by')
                                    <div class="text-danger small mt-0">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ITEM DETAILS TABLE CARD (PURCHASE ORDER ADD PAGE STYLE) --}}
                <div class="card mb-4">
                    <div class="card-body">
                        <div class="card-header-box">
                            <h4>Item Details</h4>
                        </div>
                        @error('items')
                            <div class="alert alert-danger mt-2">{{ $message }}</div>
                        @enderror

                        @php
                            $renderItems = old('items') ?? (isset($swatch) && $swatch && $swatch->items->count() > 0 ? $swatch->items->toArray() : [
                                [
                                    'art_no' => '',
                                    'style_id' => '',
                                    'mrp' => '',
                                    'size_ratio_id' => '',
                                    'sleeve' => 'F/s & H/s',
                                    'material_name' => '',
                                    'no_of_swatches' => 1,
                                    'no_of_sample_shirts' => 1,
                                    'fabric_stock' => '',
                                    'fabric_consumption' => '1.200',
                                    'est_shirts' => '',
                                ]
                            ]);
                        @endphp

                        <div id="item-rows" class="table-responsive text-nowrap">
                            <input type="hidden" id="itemIndex" value="{{ count($renderItems) }}">
                            <table class="table align-middle">
                                <thead class="table-primary">
                                    <tr>
                                        <th style="min-width: 180px;">Art No *</th>
                                        <th style="min-width: 160px;">Style *</th>
                                        <th style="min-width: 140px;">MRP (₹) *</th>
                                        <th style="min-width: 200px;">Sizes *</th>
                                        <th style="min-width: 150px;">Sleeve *</th>
                                        <th style="min-width: 200px;">Material Name *</th>
                                        <th style="min-width: 130px;">No. of Swatches *</th>
                                        <th style="min-width: 130px;">No. of Sample Shirt *</th>
                                        <th style="min-width: 150px;">Fabric Stocks (Mtrs)</th>
                                        <th style="min-width: 150px;">Consumption / Shirt (Mtrs)</th>
                                        <th style="min-width: 150px;">Est. Shirt Qty (Auto)</th>
                                        <th style="min-width: 240px;">File Upload</th>
                                        <th style="min-width: 60px;">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($renderItems as $index => $item)
                                        <tr class="item-row" data-index="{{ $index }}">
                                            {{-- Art No --}}
                                            <td>
                                                <input type="text" class="form-control art_no @error('items.' . $index . '.art_no') is-invalid @enderror" name="items[{{ $index }}][art_no]" value="{{ $item['art_no'] ?? '' }}" placeholder="Enter Art No" autocomplete="off">
                                                @error('items.' . $index . '.art_no')
                                                    <div class="text-danger small mt-0">{{ $message }}</div>
                                                @enderror
                                                <div class="mrp-status small text-muted" style="font-size: 11px;"></div>
                                            </td>

                                            {{-- Style Dropdown --}}
                                            <td>
                                                <select class="select2 form-select style @error('items.' . $index . '.style_id') is-invalid @enderror" name="items[{{ $index }}][style_id]" data-placeholder="Select Style">
                                                    <option value="">Select Style</option>
                                                    @if(isset($styles))
                                                        @foreach($styles as $style)
                                                            <option value="{{ $style->id }}" {{ ($item['style_id'] ?? '') == $style->id ? 'selected' : '' }}>{{ $style->style_name }}</option>
                                                        @endforeach
                                                    @else
                                                        <option value="1">PLAIN</option>
                                                        <option value="2">PRINT</option>
                                                        <option value="3">CHECKED</option>
                                                        <option value="4">STRIPED</option>
                                                        <option value="7">WHITE</option>
                                                    @endif
                                                </select>
                                                @error('items.' . $index . '.style_id')
                                                    <div class="text-danger small mt-0">{{ $message }}</div>
                                                @enderror
                                            </td>

                                            {{-- MRP --}}
                                            <td>
                                                <input type="number" step="0.01" class="form-control mrp @error('items.' . $index . '.mrp') is-invalid @enderror" name="items[{{ $index }}][mrp]" value="{{ $item['mrp'] ?? '' }}" placeholder="0.00">
                                                @error('items.' . $index . '.mrp')
                                                    <div class="text-danger small mt-0">{{ $message }}</div>
                                                @enderror
                                            </td>

                                            {{-- Sizes (Size Ratio Master) --}}
                                            <td>
                                                <select class="select2 form-select size_ratio @error('items.' . $index . '.size_ratio_id') is-invalid @enderror" name="items[{{ $index }}][size_ratio_id]" data-placeholder="Select Sizes">
                                                    <option value="">Select Sizes</option>
                                                    @if(isset($sizeRatios))
                                                        @foreach($sizeRatios as $ratio)
                                                            <option value="{{ $ratio->id }}" {{ ($item['size_ratio_id'] ?? '') == $ratio->id ? 'selected' : '' }}>
                                                                {{ $ratio->size }}{{ !empty($ratio->ratio) ? ' (' . $ratio->ratio . ')' : '' }}
                                                            </option>
                                                        @endforeach
                                                    @else
                                                        <option value="1">38,40,42,44,46 (5,6,5,6,5)</option>
                                                        <option value="2">38,40,42,44 (6,5,4,4)</option>
                                                        <option value="3">40,42,44,46 (9,8,8,9)</option>
                                                        <option value="7">38,40,42 (2,5,5)</option>
                                                    @endif
                                                </select>
                                                @error('items.' . $index . '.size_ratio_id')
                                                    <div class="text-danger small mt-0">{{ $message }}</div>
                                                @enderror
                                            </td>

                                            {{-- Sleeve Dropdown --}}
                                            <td>
                                                <select class="select2 form-select sleeve @error('items.' . $index . '.sleeve') is-invalid @enderror" name="items[{{ $index }}][sleeve]" data-placeholder="Select Sleeve">
                                                    <option value="F/s" {{ ($item['sleeve'] ?? '') == 'F/s' ? 'selected' : '' }}>F/s</option>
                                                    <option value="H/s" {{ ($item['sleeve'] ?? '') == 'H/s' ? 'selected' : '' }}>H/s</option>
                                                    <option value="F/s & H/s" {{ ($item['sleeve'] ?? 'F/s & H/s') == 'F/s & H/s' ? 'selected' : '' }}>F/s & H/s</option>
                                                </select>
                                                @error('items.' . $index . '.sleeve')
                                                    <div class="text-danger small mt-0">{{ $message }}</div>
                                                @enderror
                                            </td>

                                            {{-- Material Name Dropdown (from Material Master) --}}
                                            <td>
                                                <select class="select2 form-select material_name @error('items.' . $index . '.material_name') is-invalid @enderror" name="items[{{ $index }}][material_name]" data-placeholder="Select Material">
                                                    <option value="">Select Material</option>
                                                    @if(isset($materials))
                                                        @foreach($materials as $material)
                                                            <option value="{{ $material->name }}" {{ ($item['material_name'] ?? '') == $material->name ? 'selected' : '' }}>
                                                                {{ $material->name }}{{ !empty($material->code) ? ' (' . $material->code . ')' : '' }}
                                                            </option>
                                                        @endforeach
                                                    @endif
                                                </select>
                                                @error('items.' . $index . '.material_name')
                                                    <div class="text-danger small mt-0">{{ $message }}</div>
                                                @enderror
                                            </td>

                                            {{-- No. of Swatches --}}
                                            <td>
                                                <input type="number" min="0" class="form-control no_of_swatches @error('items.' . $index . '.no_of_swatches') is-invalid @enderror" name="items[{{ $index }}][no_of_swatches]" value="{{ $item['no_of_swatches'] ?? 1 }}" placeholder="Qty">
                                                @error('items.' . $index . '.no_of_swatches')
                                                    <div class="text-danger small mt-0">{{ $message }}</div>
                                                @enderror
                                            </td>

                                            {{-- No. of Sample Shirt --}}
                                            <td>
                                                <input type="number" min="0" class="form-control no_of_sample_shirts @error('items.' . $index . '.no_of_sample_shirts') is-invalid @enderror" name="items[{{ $index }}][no_of_sample_shirts]" value="{{ $item['no_of_sample_shirts'] ?? 1 }}" placeholder="Qty">
                                                @error('items.' . $index . '.no_of_sample_shirts')
                                                    <div class="text-danger small mt-0">{{ $message }}</div>
                                                @enderror
                                            </td>

                                            {{-- Fabric Stocks --}}
                                            <td>
                                                <input type="number" step="0.01" min="0" class="form-control fabric_stock @error('items.' . $index . '.fabric_stock') is-invalid @enderror" name="items[{{ $index }}][fabric_stock]" value="{{ $item['fabric_stock'] ?? '' }}" placeholder="Mtrs">
                                                @error('items.' . $index . '.fabric_stock')
                                                    <div class="text-danger small mt-0">{{ $message }}</div>
                                                @enderror
                                            </td>

                                            {{-- Consumption per Shirt --}}
                                            <td>
                                                <input type="number" step="0.001" min="0.001" class="form-control fabric_consumption @error('items.' . $index . '.fabric_consumption') is-invalid @enderror" name="items[{{ $index }}][fabric_consumption]" value="{{ $item['fabric_consumption'] ?? '1.200' }}" placeholder="Consumption">
                                                @error('items.' . $index . '.fabric_consumption')
                                                    <div class="text-danger small mt-0">{{ $message }}</div>
                                                @enderror
                                            </td>

                                            {{-- Est. Shirt Qty (Auto) --}}
                                            <td>
                                                <input type="text" class="form-control est_shirts" name="items[{{ $index }}][est_shirts]" value="{{ $item['est_shirts'] ?? '' }}" placeholder="0 pcs" readonly style="background-color: #f8f9fa; font-weight: 600;">
                                            </td>

                                            {{-- File Upload --}}
                                            <td>
                                                <input type="file" class="form-control form-control-sm @error('items.' . $index . '.files.*') is-invalid @enderror" name="items[{{ $index }}][files][]" accept="image/*,.pdf,.doc,.docx">
                                                @error('items.' . $index . '.files.*')
                                                    <div class="text-danger small mt-0">{{ $message }}</div>
                                                @enderror
                                            </td>

                                            {{-- Action --}}
                                            <td>
                                                @if($loop->first)
                                                    <button type="button" class="btn btn-primary add_item" title="Add Row">
                                                        <i class="ri ri-add-line"></i>
                                                    </button>
                                                @else
                                                    <button type="button" class="btn btn-danger delete_item" title="Delete Row">
                                                        <i class="ri ri-delete-bin-line"></i>
                                                    </button>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        {{-- Footer Buttons --}}
                        <div class="col-lg-12 text-end mt-4">
                            <button type="submit" class="btn btn-primary">Submit</button>
                            <a href="{{ url('swatches') }}" class="btn btn-secondary">Cancel</a>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    $(document).ready(function () {
        let itemIndex = Number($('#itemIndex').val()) || 1;

        // Helper to initialize Select2
        function initSelect2(context) {
            if (typeof $.fn.select2 !== 'undefined') {
                $(context).find('.select2').each(function () {
                    if (!$(this).hasClass('select2-hidden-accessible')) {
                        $(this).select2({
                            width: '100%',
                            placeholder: $(this).data('placeholder') || 'Select'
                        });
                    }
                });
            }
        }

        // Initialize Select2 on document ready
        initSelect2(document);

        // Calculate Estimated Shirt Quantity
        function calculateEstShirts($row) {
            let stock = parseFloat($row.find('.fabric_stock').val()) || 0;
            let cons = parseFloat($row.find('.fabric_consumption').val()) || 0;

            if (stock > 0 && cons > 0) {
                let est = Math.floor(stock / cons);
                $row.find('.est_shirts').val(est.toLocaleString('en-IN') + ' pcs');
            } else {
                $row.find('.est_shirts').val('0 pcs');
            }
        }

        // Initial calculation for existing rows
        $('#item-rows tbody tr.item-row').each(function () {
            calculateEstShirts($(this));
        });

        // Calculation events
        $(document).on('input', '.fabric_stock, .fabric_consumption', function () {
            let $row = $(this).closest('tr.item-row');
            calculateEstShirts($row);
        });

        // Art No Lookup for 36 Full Size MRP
        let debounceTimer = null;
        $(document).on('input change', '.art_no', function () {
            let $input = $(this);
            let $row = $input.closest('tr.item-row');
            let artNo = $input.val().trim();
            let $status = $row.find('.mrp-status');
            let $mrp = $row.find('.mrp');

            clearTimeout(debounceTimer);

            if (!artNo) {
                $status.html('');
                return;
            }

            $status.html('<span class="text-primary"><i class="ri ri-loader-4-line spin"></i> Checking...</span>');

            debounceTimer = setTimeout(function () {
                $.ajax({
                    url: "{{ route('swatches.getArtPrice') }}",
                    type: "GET",
                    data: { art_no: artNo },
                    dataType: "json",
                    success: function (data) {
                        if (data && data.found) {
                            $mrp.val(data.mrp);
                            $status.html('<span class="text-success"><i class="ri ri-check-line"></i> ₹' + data.mrp + '</span>');
                            $mrp.addClass('bg-success-subtle');
                            setTimeout(() => $mrp.removeClass('bg-success-subtle'), 1000);
                        } else {
                            $status.html('<span class="text-warning">Not found in prices</span>');
                        }
                    },
                    error: function () {
                        $status.html('<span class="text-muted">Lookup failed</span>');
                    }
                });
            }, 350);
        });

        // Reflect First Row No. of Swatches and No. of Sample Shirts to Following Rows
        $(document).on('input change', '#item-rows tbody tr.item-row:first .no_of_swatches', function () {
            let val = $(this).val();
            $('#item-rows tbody tr.item-row:not(:first) .no_of_swatches').val(val);
        });

        $(document).on('input change', '#item-rows tbody tr.item-row:first .no_of_sample_shirts', function () {
            let val = $(this).val();
            $('#item-rows tbody tr.item-row:not(:first) .no_of_sample_shirts').val(val);
        });

        // Live In-Form Duplicate Checking (Art No + Style)
        function checkDuplicateRows() {
            let seen = {};
            $('#item-rows tbody tr.item-row').each(function(idx) {
                let $row = $(this);
                let artNo = $row.find('.art_no').val().trim().toUpperCase();
                let styleId = $row.find('.style').val();
                let $artCell = $row.find('.art_no').parent();
                let $dupMsg = $artCell.find('.dup-warning');

                if (artNo && styleId) {
                    let key = artNo + '_' + styleId;
                    if (seen[key] !== undefined) {
                        let prevRow = seen[key] + 1;
                        if (!$dupMsg.length) {
                            $artCell.append('<div class="dup-warning text-danger small mt-0">Duplicate: already added in Row #' + prevRow + '</div>');
                        } else {
                            $dupMsg.text('Duplicate: already added in Row #' + prevRow).show();
                        }
                        $row.find('.art_no').addClass('is-invalid');
                    } else {
                        seen[key] = idx;
                        if ($dupMsg.length) {
                            $dupMsg.hide();
                        }
                        if (!$artCell.find('.text-danger:not(.dup-warning)').length) {
                            $row.find('.art_no').removeClass('is-invalid');
                        }
                    }
                } else {
                    if ($dupMsg.length) {
                        $dupMsg.hide();
                    }
                }
            });
        }

        $(document).on('input change', '.art_no, .style', function () {
            checkDuplicateRows();
        });

        // Add Row (Add Item)
        $(document).on('click', '.add_item', function () {
            let defaultSwatches = $('#item-rows tbody tr.item-row:first .no_of_swatches').val();
            if (defaultSwatches === undefined || defaultSwatches === '') defaultSwatches = 1;
            let defaultSampleShirts = $('#item-rows tbody tr.item-row:first .no_of_sample_shirts').val();
            if (defaultSampleShirts === undefined || defaultSampleShirts === '') defaultSampleShirts = 1;

            let rowHtml = `
            <tr class="item-row" data-index="${itemIndex}">
                {{-- Art No --}}
                <td>
                    <input type="text" class="form-control art_no" name="items[${itemIndex}][art_no]" placeholder="Enter Art No" autocomplete="off">
                    <div class="mrp-status small text-muted mt-1" style="font-size: 11px;"></div>
                </td>

                {{-- Style Dropdown --}}
                <td>
                    <select class="select2 form-select style" name="items[${itemIndex}][style_id]" data-placeholder="Select Style">
                        <option value="">Select Style</option>
                        @if(isset($styles))
                            @foreach($styles as $style)
                                <option value="{{ $style->id }}">{{ $style->style_name }}</option>
                            @endforeach
                        @else
                            <option value="1">PLAIN</option>
                            <option value="2">PRINT</option>
                            <option value="3">CHECKED</option>
                            <option value="4">STRIPED</option>
                            <option value="7">WHITE</option>
                        @endif
                    </select>
                </td>

                {{-- MRP --}}
                <td>
                    <input type="number" step="0.01" class="form-control mrp" name="items[${itemIndex}][mrp]" placeholder="0.00">
                </td>

                {{-- Sizes (Size Ratio Master) --}}
                <td>
                    <select class="select2 form-select size_ratio" name="items[${itemIndex}][size_ratio_id]" data-placeholder="Select Sizes">
                        <option value="">Select Sizes</option>
                        @if(isset($sizeRatios))
                            @foreach($sizeRatios as $ratio)
                                <option value="{{ $ratio->id }}">
                                    {{ $ratio->size }}{{ !empty($ratio->ratio) ? ' (' . $ratio->ratio . ')' : '' }}
                                </option>
                            @endforeach
                        @else
                            <option value="1">38,40,42,44,46 (5,6,5,6,5)</option>
                            <option value="2">38,40,42,44 (6,5,4,4)</option>
                            <option value="3">40,42,44,46 (9,8,8,9)</option>
                            <option value="7">38,40,42 (2,5,5)</option>
                        @endif
                    </select>
                </td>

                {{-- Sleeve Dropdown --}}
                <td>
                    <select class="select2 form-select sleeve" name="items[${itemIndex}][sleeve]" data-placeholder="Select Sleeve">
                        <option value="F/s">F/s</option>
                        <option value="H/s">H/s</option>
                        <option value="F/s & H/s" selected>F/s & H/s</option>
                    </select>
                </td>

                {{-- Material Name Dropdown (from Material Master) --}}
                <td>
                    <select class="select2 form-select material_name" name="items[${itemIndex}][material_name]" data-placeholder="Select Material">
                        <option value="">Select Material</option>
                        @if(isset($materials))
                            @foreach($materials as $material)
                                <option value="{{ $material->name }}">{{ $material->name }}{{ !empty($material->code) ? ' (' . $material->code . ')' : '' }}</option>
                            @endforeach
                        @endif
                    </select>
                </td>

                {{-- No. of Swatches --}}
                <td>
                    <input type="number" min="0" class="form-control no_of_swatches" name="items[${itemIndex}][no_of_swatches]" value="${defaultSwatches}" placeholder="Qty">
                </td>

                {{-- No. of Sample Shirt --}}
                <td>
                    <input type="number" min="0" class="form-control no_of_sample_shirts" name="items[${itemIndex}][no_of_sample_shirts]" value="${defaultSampleShirts}" placeholder="Qty">
                </td>

                {{-- Fabric Stocks --}}
                <td>
                    <input type="number" step="0.01" min="0" class="form-control fabric_stock" name="items[${itemIndex}][fabric_stock]" placeholder="Mtrs">
                </td>

                {{-- Consumption per Shirt --}}
                <td>
                    <input type="number" step="0.001" min="0.001" class="form-control fabric_consumption" name="items[${itemIndex}][fabric_consumption]" value="1.200" placeholder="Consumption">
                </td>

                {{-- Est. Shirt Qty (Auto) --}}
                <td>
                    <input type="text" class="form-control est_shirts" name="items[${itemIndex}][est_shirts]" placeholder="0 pcs" readonly style="background-color: #f8f9fa; font-weight: 600;">
                </td>

                {{-- File Upload --}}
                <td>
                    <input type="file" class="form-control form-control-sm" name="items[${itemIndex}][files][]" accept="image/*,.pdf,.doc,.docx">
                </td>

                {{-- Action --}}
                <td>
                    <button type="button" class="btn btn-danger delete_item" title="Delete Row">
                        <i class="ri ri-delete-bin-line"></i>
                    </button>
                </td>
            </tr>`;

            $('#item-rows tbody').append(rowHtml);
            let $newRow = $('#item-rows tbody tr:last');
            initSelect2($newRow);
            itemIndex++;
            $('#itemIndex').val(itemIndex);
        });

        // Delete Row
        $(document).on('click', '.delete_item', function () {
            $(this).closest('tr.item-row').remove();
            checkDuplicateRows();
        });
    });
</script>

<style>
    .spin {
        animation: spin 1s linear infinite;
        display: inline-block;
    }
    @keyframes spin {
        0% { transform: rotate(0deg); }
        100% { transform: rotate(360deg); }
    }
    .table td, .table th {
        vertical-align: top;
    }
    .btn-xs {
        padding: 0.15rem 0.4rem;
        font-size: 0.75rem;
        line-height: 1.2;
        border-radius: 0.25rem;
    }
    .text-danger.small {
        margin-top: 0 !important;
        padding-top: 2px;
        line-height: 1.2;
        font-size: 11px;
    }
</style>
@endsection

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
                            <div class="col-md-4 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <select id="season_code" name="season_code" class="select2 form-select @error('season_code') is-invalid @enderror" data-placeholder="Select Season">
                                        <option value="">Select Season</option>
                                        @if(isset($seasons))
                                            @foreach($seasons as $season)
                                                <option value="{{ $season->season_code }}" {{ (old('season_code', $swatch->season_code ?? '')) == $season->season_code ? 'selected' : '' }}>
                                                    {{ $season->swatch_name }}{{ !empty($season->season_code) ? ' - ' . $season->season_code : '' }}{{ !empty($season->name) ? ' (' . $season->name . ')' : '' }}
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
                            <div class="col-md-4 col-xl-4">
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

                            {{-- Issued By (Readonly) --}}
                            @php
                                $selectedIssuerId = old('issued_by', $swatch->issued_by ?? auth()->id());
                                $issuerLabel = auth()->user()->name ?? 'Admin User';
                                if (isset($users)) {
                                    $matchedIssuer = $users->firstWhere('id', $selectedIssuerId);
                                    if ($matchedIssuer) {
                                        $issuerLabel = $matchedIssuer->name . (!empty($matchedIssuer->emp_id) ? ' (' . $matchedIssuer->emp_id . ')' : '');
                                    }
                                }
                            @endphp
                            <div class="col-md-4 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <input type="hidden" name="issued_by" id="issued_by" value="{{ $selectedIssuerId }}">
                                    <input type="text" class="form-control @error('issued_by') is-invalid @enderror" id="issued_by_display" value="{{ $issuerLabel }}" readonly style="background-color: #f8f9fa;">
                                    <label for="issued_by_display">Issued By <span class="text-danger">*</span></label>
                                </div>
                                @error('issued_by')
                                    <div class="text-danger small mt-0">{{ $message }}</div>
                                @enderror
                            </div>

                            {{-- Assigned Sales Executive (Hidden) --}}
                            <div class="col-md-6 col-xl-3 d-none">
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
                                        <th class="est-shirts-th" style="min-width: 150px;">Est. Shirt Qty (Auto)</th>
                                        <th style="min-width: 240px;">File Upload</th>
                                        <th style="min-width: 60px;">Action</th>
                                    </tr>
                                </thead>
                                <tbody id="swatch-items-tbody">
                                    @foreach($renderItems as $index => $item)
                                        <tr class="item-row" data-index="{{ $index }}" data-initial-variants='@json($item['variant_qtys'] ?? [])'>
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
                                                            <option value="{{ $ratio->id }}" data-sizes="{{ $ratio->size }}" {{ ($item['size_ratio_id'] ?? '') == $ratio->id ? 'selected' : '' }}>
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
                                                    <button type="button" class="btn btn-primary add_item" title="Add Row (Ctrl+A)">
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

        // Initialize saved variant quantities per row
        $('#swatch-items-tbody > tr.item-row').each(function () {
            let initial = $(this).attr('data-initial-variants');
            try {
                let parsed = initial ? JSON.parse(initial) : {};
                $(this).data('variantValues', (parsed && typeof parsed === 'object' && !Array.isArray(parsed)) ? parsed : {});
            } catch (e) {
                $(this).data('variantValues', {});
            }
        });

        function getRowVariantConfig($row) {
            let sizeStr = $row.find('.size_ratio option:selected').attr('data-sizes') || '';
            let sizes = String(sizeStr).split(',').map(s => s.trim()).filter(Boolean);
            let sleeve = $row.find('.sleeve').val() || '';

            let sleeveList = [];
            if (sleeve === 'F/s') {
                sleeveList = ['F/S'];
            } else if (sleeve === 'H/s') {
                sleeveList = ['H/S'];
            } else if (sleeve === 'F/s & H/s') {
                sleeveList = ['F/S', 'H/S'];
            }

            return { sizes, sleeveList };
        }

        function updateVariantRowTotal($variantRow, estOverride = null) {
            if (!$variantRow || !$variantRow.length) return;
            let $parentRow = $variantRow.prev('tr.item-row');
            let est = estOverride !== null ? estOverride : getEstShirtsCount($parentRow);
            let total = 0;
            $variantRow.find('.variant-qty-input').each(function () {
                let v = parseInt($(this).val(), 10);
                if (!isNaN(v) && v > 0) total += v;
            });
            let $badge = $variantRow.find('.variant-total-badge');
            if (est > 0) {
                $badge.text(`Total: ${total} / ${est} pcs`);
                if (total === est) {
                    $badge.removeClass('bg-label-primary bg-label-danger').addClass('bg-label-success');
                } else {
                    $badge.removeClass('bg-label-primary bg-label-success').addClass('bg-label-danger');
                }
            } else {
                $badge.text(`Total: ${total} pcs`)
                    .removeClass('bg-label-success bg-label-danger').addClass('bg-label-primary');
            }
        }

        function distributeRemainder($inputs, totalToSplit) {
            let count = $inputs.length;
            if (count === 0) return;
            let safeTotal = Math.max(0, parseInt(totalToSplit, 10) || 0);
            let base = Math.floor(safeTotal / count);
            let rem = safeTotal % count;
            $inputs.each(function (i) {
                let v = base + (i < rem ? 1 : 0);
                $(this).val(v);
                let $row = $(this).closest('tr.variant-grid-row').prev('tr.item-row');
                let savedMap = $row.data('variantValues') || {};
                savedMap[$(this).attr('data-variant-key')] = String(v);
                $row.data('variantValues', savedMap);
            });
        }

        function autoSplitVariantQtys($row, forceReset = false) {
            let $variantRow = $row.next('tr.variant-grid-row');
            if (!$variantRow.length) return;
            let est = getEstShirtsCount($row);
            let $inputs = $variantRow.find('.variant-qty-input');
            if (!$inputs.length) return;

            if (forceReset) {
                $inputs.removeAttr('data-user-edited');
            }

            let hasAnyValue = false;
            $inputs.each(function () {
                if ($(this).val() !== '' && parseInt($(this).val(), 10) > 0) {
                    hasAnyValue = true;
                }
            });

            if (forceReset || (!hasAnyValue && est > 0)) {
                distributeRemainder($inputs, est);
            }
            updateVariantRowTotal($variantRow, est);
        }

        function renderRowVariantGrid($row, forceSplit = false) {
            let rowIdx = $row.attr('data-index');
            let savedMap = $row.data('variantValues') || {};
            let $existingSubRow = $row.next('tr.variant-grid-row');

            // Snapshot any currently typed values before re-rendering
            if ($existingSubRow.length) {
                $existingSubRow.find('.variant-qty-input').each(function () {
                    let k = $(this).attr('data-variant-key');
                    if (k) {
                        savedMap[k] = $(this).val();
                    }
                });
                $row.data('variantValues', savedMap);
                $existingSubRow.remove();
            }

            let { sizes, sleeveList } = getRowVariantConfig($row);
            if (!sizes.length || !sleeveList.length) {
                $row.removeClass('has-variant-grid');
                return;
            }
            $row.addClass('has-variant-grid');

            let headerCells = sizes.map(sz => `<th class="text-center py-2 px-3" style="min-width: 115px; font-size: 13px; font-weight: 600;">${sz}</th>`).join('');
            let bodyRows = sleeveList.map(function (slv) {
                let cells = sizes.map(function (sz) {
                    let key = sz + '_' + slv;
                    let val = (savedMap[key] !== undefined && savedMap[key] !== null) ? savedMap[key] : '';
                    return `<td class="p-2">
                        <input type="number" min="0" class="form-control text-center variant-qty-input" data-variant-key="${key}" name="items[${rowIdx}][variant_qtys][${key}]" value="${val}" placeholder="0" style="width: 105px; margin: 0 auto; font-size: 14px;">
                    </td>`;
                }).join('');
                return `<tr>
                    <td class="fw-semibold text-nowrap px-3 py-2" style="width: 95px; font-size: 13px; color: #5d596c; background-color: #f8f7fa;">${slv}</td>
                    ${cells}
                </tr>`;
            }).join('');

            let subRowHtml = `
                <tr class="variant-grid-row" data-parent-index="${rowIdx}">
                    <td colspan="13" class="variant-grid-cell">
                        <div class="variant-box">
                            <div class="d-flex align-items-center justify-content-between gap-4 mb-2">
                                <span class="fw-semibold small text-primary d-flex align-items-center">
                                    <i class="ri ri-corner-down-right-line me-1"></i> Size &amp; Sleeve Qty Breakdown
                                </span>
                                <span class="badge bg-label-primary variant-total-badge">Total: 0 pcs</span>
                            </div>
                            <table class="table table-sm table-bordered mb-0 bg-white align-middle variant-matrix-table">
                                <thead class="table-light">
                                    <tr>
                                        <th class="px-3 py-2" style="font-size: 13px; font-weight: 600;">Sleeve</th>
                                        ${headerCells}
                                    </tr>
                                </thead>
                                <tbody>
                                    ${bodyRows}
                                </tbody>
                            </table>
                        </div>
                    </td>
                </tr>`;

            $row.after(subRowHtml);
            autoSplitVariantQtys($row, forceSplit);
            alignVariantBoxesToScroll();
        }

        function alignVariantBoxesToScroll() {
            let $container = $('#item-rows');
            let $table = $container.children('table');
            let $estTh = $table.find('thead th.est-shirts-th');
            if (!$container.length || !$estTh.length) return;

            let scrollLeft = $container.scrollLeft() || 0;
            let estLeft = $estTh[0].offsetLeft;
            let tableWidth = $table.outerWidth() || 0;

            $container.find('.variant-box').each(function () {
                let boxWidth = $(this).outerWidth() || 0;
                let maxLeft = Math.max(16, tableWidth - boxWidth - 16);
                let targetLeft = Math.min(estLeft, maxLeft, Math.max(16, scrollLeft + 16));
                $(this).css('margin-left', targetLeft + 'px');
            });
        }

        $('#item-rows').on('scroll', alignVariantBoxesToScroll);
        $(window).on('resize', alignVariantBoxesToScroll);

        function syncAllVariantGrids() {
            $('#swatch-items-tbody > tr.item-row').each(function () {
                renderRowVariantGrid($(this), false);
            });
        }

        // Initial grid sync and change listeners
        syncAllVariantGrids();
        $(document).on('change', '.size_ratio, .sleeve', function () {
            renderRowVariantGrid($(this).closest('tr.item-row'), true);
        });
        $(document).on('input', '.variant-qty-input', function () {
            let $input = $(this);
            let $variantRow = $input.closest('tr.variant-grid-row');
            let $parentRow = $variantRow.prev('tr.item-row');
            let est = getEstShirtsCount($parentRow);
            let $allInputs = $variantRow.find('.variant-qty-input');

            let val = parseInt($input.val(), 10);
            if (isNaN(val) || val < 0) val = 0;

            $input.attr('data-user-edited', '1');

            if (est > 0) {
                let $otherUnedited = $allInputs.not($input).filter(function () {
                    return $(this).attr('data-user-edited') !== '1';
                });

                if ($otherUnedited.length > 0) {
                    let otherEditedSum = 0;
                    $allInputs.not($input).filter('[data-user-edited="1"]').each(function () {
                        otherEditedSum += Math.max(0, parseInt($(this).val(), 10) || 0);
                    });
                    let maxAllowed = Math.max(0, est - otherEditedSum);
                    if (val > maxAllowed) {
                        val = maxAllowed;
                        $input.val(val);
                    }
                    let rem = Math.max(0, est - otherEditedSum - val);
                    distributeRemainder($otherUnedited, rem);
                } else {
                    if (val > est) {
                        val = est;
                        $input.val(val);
                    }
                    let rem = Math.max(0, est - val);
                    distributeRemainder($allInputs.not($input), rem);
                }
            }

            let savedMap = $parentRow.data('variantValues') || {};
            savedMap[$input.attr('data-variant-key')] = String(val);
            $parentRow.data('variantValues', savedMap);

            updateVariantRowTotal($variantRow, est);
        });

        // Shortcut Ctrl + A to Add Row
        $(document).on('keydown', function (e) {
            if ((e.ctrlKey || e.metaKey) && !e.shiftKey && !e.altKey && e.key.toLowerCase() === 'a') {
                e.preventDefault();
                $('.add_item:first').trigger('click');
            }
        });

        // Calculate Estimated Shirt Quantity
        function getEstShirtsCount($row) {
            let stock = parseFloat($row.find('.fabric_stock').val()) || 0;
            let cons = parseFloat($row.find('.fabric_consumption').val()) || 0;
            return (stock > 0 && cons > 0) ? Math.floor(stock / cons) : 0;
        }

        function calculateEstShirts($row, shouldSplit = false) {
            let est = getEstShirtsCount($row);
            $row.find('.est_shirts').val(est.toLocaleString('en-IN') + ' pcs');
            $row.data('estShirts', est);
            if (shouldSplit) {
                autoSplitVariantQtys($row, true);
            } else {
                updateVariantRowTotal($row.next('tr.variant-grid-row'), est);
            }
        }

        // Initial calculation for existing rows
        $('#swatch-items-tbody > tr.item-row').each(function () {
            calculateEstShirts($(this), false);
        });

        // Calculation events
        $(document).on('input', '.fabric_stock, .fabric_consumption', function () {
            let $row = $(this).closest('tr.item-row');
            calculateEstShirts($row, true);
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
        $(document).on('input change', '#swatch-items-tbody > tr.item-row:first .no_of_swatches', function () {
            let val = $(this).val();
            $('#swatch-items-tbody > tr.item-row:not(:first) .no_of_swatches').val(val);
        });

        $(document).on('input change', '#swatch-items-tbody > tr.item-row:first .no_of_sample_shirts', function () {
            let val = $(this).val();
            $('#swatch-items-tbody > tr.item-row:not(:first) .no_of_sample_shirts').val(val);
        });

        // Live In-Form Duplicate Checking (Art No + Style)
        function checkDuplicateRows() {
            let seen = {};
            $('#swatch-items-tbody > tr.item-row').each(function(idx) {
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
            let defaultSwatches = $('#swatch-items-tbody > tr.item-row:first .no_of_swatches').val();
            if (defaultSwatches === undefined || defaultSwatches === '') defaultSwatches = 1;
            let defaultSampleShirts = $('#swatch-items-tbody > tr.item-row:first .no_of_sample_shirts').val();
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
                                <option value="{{ $ratio->id }}" data-sizes="{{ $ratio->size }}">
                                    {{ $ratio->size }}{{ !empty($ratio->ratio) ? ' (' . $ratio->ratio . ')' : '' }}
                                </option>
                            @endforeach
                        @else
                            <option value="1" data-sizes="38,40,42,44,46">38,40,42,44,46 (5,6,5,6,5)</option>
                            <option value="2" data-sizes="38,40,42,44">38,40,42,44 (6,5,4,4)</option>
                            <option value="3" data-sizes="40,42,44,46">40,42,44,46 (9,8,8,9)</option>
                            <option value="7" data-sizes="38,40,42">38,40,42 (2,5,5)</option>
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

            $('#swatch-items-tbody').append(rowHtml);
            let $newRow = $('#swatch-items-tbody > tr.item-row:last');
            $newRow.data('variantValues', {});
            initSelect2($newRow);
            renderRowVariantGrid($newRow);
            itemIndex++;
            $('#itemIndex').val(itemIndex);
        });

        // Delete Row
        $(document).on('click', '.delete_item', function () {
            let $row = $(this).closest('tr.item-row');
            $row.next('tr.variant-grid-row').remove();
            $row.remove();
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
    tr.item-row.has-variant-grid > td {
        border-bottom: 0 !important;
        padding-bottom: 0.5rem !important;
        background-color: #faf9fd;
    }
    tr.item-row.has-variant-grid > td:first-child,
    tr.variant-grid-row > td.variant-grid-cell {
        border-left: 3px solid #7367f0 !important;
    }
    tr.variant-grid-row > td.variant-grid-cell {
        border-top: 0 !important;
        padding: 0 0 0.9rem 0 !important;
        background-color: #faf9fd;
    }
    .variant-box {
        display: inline-block;
        min-width: 760px;
        width: fit-content;
        background-color: #ffffff;
        border: 1px solid #e4e1ee;
        border-radius: 0.5rem;
        padding: 1rem 1.35rem;
        box-shadow: 0 1px 3px rgba(115, 103, 240, 0.06);
    }
    .variant-matrix-table {
        width: 100% !important;
        margin-bottom: 0;
    }
    .variant-matrix-table th,
    .variant-matrix-table td {
        vertical-align: middle !important;
        border-color: #ebe9f1 !important;
    }
</style>
@endsection
